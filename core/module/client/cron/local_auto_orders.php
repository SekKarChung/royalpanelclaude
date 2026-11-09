<?php
// /core/module/client/cron/local_auto_orders.php

header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

// Load Config
$main_config = require_once __DIR__ . "/../../../../int/config.php";

// Security check
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

$db_config = $main_config["db"];

// DB Connection
try {
    $dsn =
        "mysql:host={$db_config["host"]};dbname={$db_config["name"]};charset=" .
        ($db_config["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db_config["user"], $db_config["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit("DB connect failed");
}

// --- APPLY ADMIN TIMEZONE SETTING ---
// The admin /settings/general page sets site_timezone (offset in seconds).
// We must apply it so date() uses the correct timezone for child orders.
try {
    $tzStmt = $conn->prepare(
        "SELECT site_timezone FROM settings WHERE id = 1 LIMIT 1",
    );
    $tzStmt->execute();
    $siteTzOffset = $tzStmt->fetchColumn();
    if (
        $siteTzOffset !== null &&
        $siteTzOffset !== false &&
        $siteTzOffset !== ""
    ) {
        $timezone_identifiers = DateTimeZone::listIdentifiers();
        $timezone_set = false;
        foreach ($timezone_identifiers as $identifier) {
            $dtz = new DateTimeZone($identifier);
            $dt = new DateTime("now", $dtz);
            if ($dtz->getOffset($dt) == (int) $siteTzOffset) {
                date_default_timezone_set($identifier);
                $timezone_set = true;
                break;
            }
        }
        if (!$timezone_set) {
            date_default_timezone_set("Asia/Kolkata");
        }
    } else {
        date_default_timezone_set("Asia/Kolkata");
    }
} catch (Exception $e) {
    date_default_timezone_set("Asia/Kolkata");
}

// --- SINGLE-INSTANCE LOCK (prevents concurrent cron runs) ---
// Stale-lock takeover: if a previous cron hung with the lock, detect it via
// (a) owner PID no longer alive, or (b) lock file older than LOCK_STALE_AFTER.
// If stale, forcibly kill the owning process tree and reclaim the lock so a
// new cron tick can proceed. Prevents the entire subscription pipeline from
// stalling when proc_close() blocks on AdsPower/Chromium grandchildren.
$lockFile = __DIR__ . "/../../../../.local_auto_orders.lock";
$LOCK_STALE_AFTER = 270; // seconds (~3x HARD_RUNTIME)

if (!function_exists("_loc_is_pid_alive")) {
    function _loc_is_pid_alive($pid)
    {
        $pid = (int) $pid;
        if ($pid <= 0) {
            return false;
        }
        if (stripos(PHP_OS, "WIN") === 0) {
            $out = @shell_exec("tasklist /FI \"PID eq {$pid}\" /NH 2>NUL");
            return is_string($out) && strpos($out, (string) $pid) !== false;
        }
        return @posix_kill($pid, 0) === true;
    }
}
if (!function_exists("_loc_kill_tree")) {
    function _loc_kill_tree($pid)
    {
        $pid = (int) $pid;
        if ($pid <= 0) {
            return;
        }
        if (stripos(PHP_OS, "WIN") === 0) {
            @shell_exec("taskkill /F /T /PID {$pid} 2>NUL");
        } else {
            @shell_exec("kill -9 {$pid} 2>/dev/null");
        }
    }
}

$lockFp = null;
for ($lockAttempt = 0; $lockAttempt < 2; $lockAttempt++) {
    $lockFp = @fopen($lockFile, "c+");
    if (!$lockFp) {
        break;
    }
    if (@flock($lockFp, LOCK_EX | LOCK_NB)) {
        // Acquired. Record our own PID for future takeover checks.
        @ftruncate($lockFp, 0);
        @rewind($lockFp);
        @fwrite($lockFp, (string) getmypid());
        @fflush($lockFp);
        break;
    }
    // Lock is held by someone else. Check if they are stale.
    $holderPid = 0;
    $raw = @file_get_contents($lockFile);
    if ($raw !== false) {
        $holderPid = (int) trim($raw);
    }
    $lockAge = 0;
    $lockMtime = @filemtime($lockFile);
    if ($lockMtime !== false) {
        $lockAge = time() - $lockMtime;
    }
    $holderAlive = $holderPid > 0 ? _loc_is_pid_alive($holderPid) : false;
    $isStale = !$holderAlive || $lockAge > $LOCK_STALE_AFTER;
    if (!$isStale) {
        @fclose($lockFp);
        exit("Another cron instance is already running.");
    }
    // Stale. Kill the owning process tree (if still alive) and retry.
    if ($holderAlive && $holderPid > 0) {
        _loc_kill_tree($holderPid);
        // Give the OS a moment to release file handles.
        usleep(500 * 1000);
    }
    @fclose($lockFp);
    $lockFp = null;
    // Loop will reopen and retry flock once.
}
if (!$lockFp) {
    exit("Another cron instance is already running.");
}
// Lock is held in $lockFp; it will auto-release when script ends

// --- F6: STARTUP SWEEPER FOR STALE SCRAPER PROCESSES ---
// Goal: before starting a fresh tick, detect and kill any leftover
// python/php processes from a previously-hung run that may still be holding
// onto AdsPower CDP sockets, network handles, or DB connections.
//
// Strategy (Windows): enumerate PIDs whose command line references one of
// our known scraper entry points (_batch_scraper.py, ig_browser_scraper.py,
// local_auto_orders.php) AND whose start time is older than
// HARD_RUNTIME * 3 seconds. Anything that old can only be a zombie since
// the per-tick deadline is HARD_RUNTIME. Then taskkill /F /T that PID.
//
// Our own PID is always excluded.
if (!function_exists("_loc_startup_sweeper")) {
    function _loc_startup_sweeper($my_pid, $stale_after_seconds)
    {
        $my_pid = (int) $my_pid;
        $killed = [];
        if (stripos(PHP_OS, "WIN") !== 0) {
            // POSIX path: best-effort via pgrep -f; skip if pgrep not present.
            $patterns = [
                "_batch_scraper.py",
                "ig_browser_scraper.py",
                "local_auto_orders.php",
            ];
            foreach ($patterns as $pat) {
                $out = @shell_exec(
                    "pgrep -f " . escapeshellarg($pat) . " 2>/dev/null",
                );
                if (!$out) {
                    continue;
                }
                foreach (preg_split("/\r?\n/", trim($out)) as $pidLine) {
                    $pid = (int) trim($pidLine);
                    if ($pid <= 0 || $pid === $my_pid) {
                        continue;
                    }
                    // Check age via ps -o etimes= (seconds since start).
                    $age_raw = @shell_exec(
                        "ps -o etimes= -p {$pid} 2>/dev/null",
                    );
                    $age = (int) trim((string) $age_raw);
                    if ($age > $stale_after_seconds) {
                        @shell_exec("kill -9 {$pid} 2>/dev/null");
                        $killed[] = $pid;
                    }
                }
            }
            return $killed;
        }
        // Windows: use WMIC to get PID + CommandLine + CreationDate for
        // python.exe and php.exe, filter by substring, compare age.
        // WMIC CreationDate format: YYYYMMDDhhmmss.ffffff+TZ
        $now_ts = time();
        foreach (["python.exe", "php.exe", "pythonw.exe"] as $imageName) {
            $cmd = "wmic process where \"name='{$imageName}'\" get ProcessId,CommandLine,CreationDate /format:csv 2>NUL";
            $out = @shell_exec($cmd);
            if (!$out) {
                continue;
            }
            foreach (preg_split("/\r?\n/", $out) as $line) {
                $line = trim($line);
                if ($line === "" || stripos($line, "Node") === 0) {
                    continue;
                }
                // CSV: Node,CommandLine,CreationDate,ProcessId
                $parts = str_getcsv($line);
                if (count($parts) < 4) {
                    continue;
                }
                $cmdline = (string) $parts[1];
                $created = (string) $parts[2];
                $pid = (int) $parts[3];
                if ($pid <= 0 || $pid === $my_pid) {
                    continue;
                }
                // Filter to scraper-related processes only.
                $is_ours =
                    stripos($cmdline, "_batch_scraper.py") !== false ||
                    stripos($cmdline, "ig_browser_scraper.py") !== false ||
                    stripos($cmdline, "local_auto_orders.php") !== false ||
                    stripos($cmdline, "scrape_insta") !== false;
                if (!$is_ours) {
                    continue;
                }
                // Parse CreationDate (first 14 chars = YmdHis local).
                $age = 999999;
                if (strlen($created) >= 14) {
                    $y = (int) substr($created, 0, 4);
                    $mo = (int) substr($created, 4, 2);
                    $d = (int) substr($created, 6, 2);
                    $h = (int) substr($created, 8, 2);
                    $mi = (int) substr($created, 10, 2);
                    $s = (int) substr($created, 12, 2);
                    $ts = @mktime($h, $mi, $s, $mo, $d, $y);
                    if ($ts !== false) {
                        $age = $now_ts - $ts;
                    }
                }
                if ($age > $stale_after_seconds) {
                    @shell_exec("taskkill /F /T /PID {$pid} 2>NUL");
                    $killed[] = $pid;
                }
            }
        }
        return $killed;
    }
}
// Stale threshold = 3x HARD_RUNTIME (set below to 90). Use literal 270 here
// since $HARD_RUNTIME is declared after the ACK section.
$__swept = _loc_startup_sweeper(getmypid(), 270);
if (!empty($__swept)) {
    @file_put_contents(
        __DIR__ . "/../../../../logs/debug_cron_local_subs.log",
        date("Y-m-d H:i:s") .
            " - [LOCAL_SUBS] F6 startup sweeper killed stale PIDs: " .
            implode(",", $__swept) .
            "\n",
        FILE_APPEND,
    );
}

// --- F5: EMPTY-SCRAPE BACKOFF HELPERS ---
// When an order returns 0 posts for N consecutive cron ticks, push its
// last_check far enough into the future that the main SELECT's
// `last_check < NOW() - INTERVAL 2 MINUTE` filter skips it.
// Schedule: 1-2 empties = default 2m, 3rd = 15m, 4th = 30m, 5th+ = 60m.
// Counter is persisted in order_extras via a prefix marker to avoid
// clobbering any existing content (error messages, etc.).
if (!function_exists("_loc_get_empty_count")) {
    function _loc_get_empty_count($extras)
    {
        $extras = (string) $extras;
        if ($extras === "") {
            return 0;
        }
        if (preg_match("/^__loc_empty=(\d+)(?:\r?\n|$)/", $extras, $m)) {
            return (int) $m[1];
        }
        return 0;
    }
}
if (!function_exists("_loc_set_empty_count")) {
    function _loc_set_empty_count($extras, $n)
    {
        $extras = (string) $extras;
        // Strip any existing marker first.
        $extras = preg_replace("/^__loc_empty=\d+(?:\r?\n)?/", "", $extras);
        $n = max(0, (int) $n);
        if ($n <= 0) {
            return $extras;
        }
        return "__loc_empty={$n}\n" . $extras;
    }
}
if (!function_exists("_loc_backoff_minutes_for")) {
    function _loc_backoff_minutes_for($empty_count)
    {
        $n = (int) $empty_count;
        if ($n < 3) {
            return 0;
        } // default cron cadence applies
        if ($n == 3) {
            return 15;
        }
        if ($n == 4) {
            return 30;
        }
        return 60; // capped
    }
}

// Fast ACK
echo "OK\n";
if (function_exists("fastcgi_finish_request")) {
    fastcgi_finish_request();
} else {
    @ob_flush();
    @flush();
}

// Initialize centralized logging
require_once __DIR__ . "/../../../../core/lib/debug.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting local_auto_orders");

$HARD_RUNTIME = 90; // B10: raised to accommodate parallel scraper dispatch
$deadline = microtime(true) + $HARD_RUNTIME;

// --- LOGGING ---
if (!function_exists("debug_cron_log")) {
    function debug_cron_log($message, $data = [])
    {
        $logFile = __DIR__ . "/../../../../logs/debug_cron_local_subs.log";
        $entry = date("Y-m-d H:i:s") . " - [LOCAL_SUBS] " . $message . "\n";
        if (!empty($data)) {
            $entry .= print_r($data, true) . "\n";
        }
        $entry .= "--------------------------------------------------\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

// --- SCRAPER FUNCTIONS ---

// Configure settings in int/config.php:
// 'scraper_proxy' => 'http://user:pass@host:port'  (optional)
// 'rapidapi_key' => 'your-rapidapi-key'  (for Instagram scraping - RECOMMENDED)

$SCRAPER_PROXY = $main_config["scraper_proxy"] ?? "";

// Also check database settings for proxy (admin configurable)
try {
    $proxyStmt = $conn->prepare(
        "SELECT scraper_proxy FROM settings WHERE id = 1 LIMIT 1",
    );
    $proxyStmt->execute();
    $dbProxy = $proxyStmt->fetchColumn();
    if (!empty($dbProxy)) {
        $SCRAPER_PROXY = $dbProxy;
    }
} catch (Exception $e) {
    // Ignore if table/column missing
}
// $RAPIDAPI_KEY removed (B9): loaded but never used anywhere in this file.

// ── Global anti-detection state ──
// Per-process cookie jar for session persistence across requests
$_SCRAPER_COOKIE_JARS = [];

// Global fingerprint rotator — generates a new random browser fingerprint each call
function _scraper_random_fingerprint()
{
    // 18 diverse Chrome user agents (versions 120-127, Win/Mac/Linux)
    $userAgents = [
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36",
        "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/127.0.0.0 Safari/537.36",
        "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:127.0) Gecko/20100101 Firefox/127.0",
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:126.0) Gecko/20100101 Firefox/126.0",
        "Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:127.0) Gecko/20100101 Firefox/127.0",
        "Mozilla/5.0 (X11; Linux i686; rv:126.0) Gecko/20100101 Firefox/126.0",
    ];

    // Rotate Accept-Language (weighted regional dialects)
    $languages = [
        "en-US,en;q=0.9,fr;q=0.8",
        "en-GB,en;q=0.9,de;q=0.7",
        "en-US,en;q=0.9,es;q=0.8",
        "en-CA,en;q=0.9,fr-CA;q=0.7",
        "en-US,en;q=0.9",
        "en;q=0.9,en-US;q=0.8",
    ];

    // Random Sec-Ch-Ua platform hints (matches browser fingerprint)
    $chromeVersions = ["124", "125", "126", "127"];
    $cv = $chromeVersions[array_rand($chromeVersions)];

    // Random viewport width (realistic desktop resolutions)
    $viewportWidths = ["1280", "1366", "1440", "1536", "1920", "2560"];
    $vw = $viewportWidths[array_rand($viewportWidths)];

    return [
        "user_agent" => $userAgents[array_rand($userAgents)],
        "accept_language" => $languages[array_rand($languages)],
        "sec_ch_ua" =>
            '"Chromium";v="' .
            $cv .
            '", "Not=A?Brand";v="99", "Google Chrome";v="' .
            $cv .
            '"',
        "sec_ch_ua_platform" => mt_rand(0, 1) ? '"Windows"' : '"macOS"',
        "viewport_width" => $vw,
    ];
}

function fetch_url($url, $extra_headers = [])
{
    global $SCRAPER_PROXY, $_SCRAPER_COOKIE_JARS;

    $fp = _scraper_random_fingerprint();

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_ENCODING, "");
    curl_setopt($ch, CURLOPT_USERAGENT, $fp["user_agent"]);

    // Mimic real browser header ordering and structure
    $headers = [
        "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.7",
        "Accept-Language: " . $fp["accept_language"],
        "Cache-Control: max-age=0",
        "Sec-Ch-Ua: " . $fp["sec_ch_ua"],
        "Sec-Ch-Ua-Mobile: ?0",
        "Sec-Ch-Ua-Platform: " . $fp["sec_ch_ua_platform"],
        "Sec-Fetch-Dest: document",
        "Sec-Fetch-Mode: navigate",
        "Sec-Fetch-Site: none",
        "Sec-Fetch-User: ?1",
        "Upgrade-Insecure-Requests: 1",
        "DNT: 1",
    ];

    if (!empty($extra_headers)) {
        $headers = array_merge($headers, $extra_headers);
    }

    // Randomly shuffle non-essential headers to break fingerprint pattern
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    // Use proxy if configured
    if (!empty($SCRAPER_PROXY)) {
        curl_setopt($ch, CURLOPT_PROXY, $SCRAPER_PROXY);
    }

    $data = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        debug_cron_log("Curl error fetching $url: $err");
        return ["html" => "", "code" => 0, "error" => $err];
    }

    debug_cron_log("Fetched $url - HTTP $http_code - Bytes: " . strlen($data));
    if (strlen($data) > 0 && $http_code != 200) {
        debug_cron_log("Response snippet: " . substr($data, 0, 300));
    }

    return ["html" => $data, "code" => $http_code, "error" => null];
}

// Instagram Browser RPA Scraper using Playwright
function fetch_instagram_api($username, $min_posts = 50, $feed_type = "posts")
{
    global $SCRAPER_PROXY;

    $pythonPath =
        getenv("LOCALAPPDATA") . "\\Programs\\Python\\Python314\\python.exe";
    $scriptPath = __DIR__ . "/../../../../core/lib/ig_browser_scraper.py";

    if (!file_exists($pythonPath)) {
        // Fallback: try system python
        $pythonPath = "python";
    }
    if (!file_exists($scriptPath)) {
        debug_cron_log("Browser scraper script not found: $scriptPath");
        return ["posts" => [], "code" => 0, "error" => "script_not_found"];
    }

    $cmd =
        escapeshellarg($pythonPath) .
        " " .
        escapeshellarg($scriptPath) .
        " " .
        escapeshellarg($username);
    $cmd .=
        " " . escapeshellarg(!empty($SCRAPER_PROXY) ? $SCRAPER_PROXY : "none");
    $cmd .= " " . escapeshellarg((string) $min_posts);
    $cmd .= " " . escapeshellarg((string) $feed_type);

    debug_cron_log(
        "Browser RPA scraping: $username (min_posts: $min_posts, feed_type: $feed_type)" .
            ($SCRAPER_PROXY ? " (via proxy)" : ""),
    );

    $output = shell_exec($cmd . " 2>&1");
    if (empty($output)) {
        debug_cron_log("Browser RPA: no output from script");
        return ["posts" => [], "code" => 0, "error" => "no_output"];
    }

    $data = json_decode($output, true);
    if (!is_array($data)) {
        debug_cron_log(
            "Browser RPA: invalid JSON output: " . substr($output, 0, 300),
        );
        return ["posts" => [], "code" => 0, "error" => "invalid_json"];
    }

    $posts = $data["posts"] ?? [];
    $code = $data["code"] ?? 0;
    $error = $data["error"] ?? null;

    debug_cron_log(
        "Browser RPA found " .
            count($posts) .
            " posts" .
            ($error ? " (error: $error)" : ""),
    );
    return ["posts" => $posts, "code" => $code, "error" => $error];
}

function fetch_tiktok_api($username, $min_posts = 50)
{
    global $SCRAPER_PROXY;

    $pythonPath =
        getenv("LOCALAPPDATA") . "\\Programs\\Python\\Python314\\python.exe";
    $scriptPath = __DIR__ . "/../../../../core/lib/tiktok_browser_scraper.py";

    if (!file_exists($pythonPath)) {
        $pythonPath = "python";
    }
    if (!file_exists($scriptPath)) {
        debug_cron_log("TikTok scraper script not found: $scriptPath");
        return ["posts" => [], "code" => 0, "error" => "script_not_found"];
    }

    $cmd =
        escapeshellarg($pythonPath) .
        " " .
        escapeshellarg($scriptPath) .
        " " .
        escapeshellarg($username);
    $cmd .=
        " " . escapeshellarg(!empty($SCRAPER_PROXY) ? $SCRAPER_PROXY : "none");
    $cmd .= " " . escapeshellarg((string) $min_posts);

    debug_cron_log(
        "TikTok Browser RPA scraping: $username (min_posts: $min_posts)" .
            ($SCRAPER_PROXY ? " (via proxy)" : ""),
    );

    // Only capture stdout (JSON); stderr goes to tiktok_scraper.log
    $output = shell_exec($cmd);
    if (empty($output)) {
        // Check log file for diagnostic info
        $logFile = __DIR__ . "/../../../../logs/tiktok_scraper.log";
        $logTail = file_exists($logFile)
            ? substr(file_get_contents($logFile), -500)
            : "none";
        debug_cron_log(
            "TikTok Browser RPA: no output from script. Log tail: " . $logTail,
        );
        return ["posts" => [], "code" => 0, "error" => "no_output"];
    }

    $output = trim($output);
    $data = json_decode($output, true);
    if (!is_array($data)) {
        debug_cron_log(
            "TikTok Browser RPA: invalid JSON output: " .
                substr($output, 0, 300),
        );
        return ["posts" => [], "code" => 0, "error" => "invalid_json"];
    }

    $posts = $data["posts"] ?? [];
    $code = $data["code"] ?? 0;
    $error = $data["error"] ?? null;

    debug_cron_log(
        "TikTok Browser RPA found " .
            count($posts) .
            " posts" .
            ($error ? " (error: $error)" : ""),
    );
    return ["posts" => $posts, "code" => $code, "error" => $error];
}

function get_instagram_posts($username, $min_posts = 50, $feed_type = "posts")
{
    $username = trim($username, "/@");
    // Extract just Instagram handle from full URLs like https://www.instagram.com/haokai60/
    if (preg_match("#instagram\.com/([^/?]+)#i", $username, $m)) {
        $username = $m[1];
    }
    debug_cron_log(
        "Scraping IG for: $username (need at least $min_posts posts, feed_type=$feed_type)",
    );
    $posts = [];

    // ===== METHOD 1: Browser RPA (Playwright - MOST RELIABLE) =====
    debug_cron_log("Method 1: Browser RPA scraping...");
    usleep(mt_rand(300000, 600000));
    $apiResult = fetch_instagram_api($username, $min_posts, $feed_type);

    if ($apiResult["code"] == 200 && !empty($apiResult["posts"])) {
        debug_cron_log(
            "SUCCESS: Browser RPA returned " .
                count($apiResult["posts"]) .
                " posts",
        );
        return $apiResult["posts"];
    }

    // For 'reels' feed_type the HTML fallback scrapers below produce /p/<code>/
    // URLs (they cannot reliably distinguish reels from posts). Returning those
    // would misclassify the permalink; we bail out here instead so the caller
    // treats this tick as no-posts and retries next cycle.
    if ($feed_type === "reels") {
        debug_cron_log(
            "FAILED: Reels feed requires AdsPower browser; skipping HTML fallbacks.",
        );
        return [];
    }

    // ===== METHOD 2: Try Gramhir (enhanced) =====
    debug_cron_log("Method 2: Trying Gramhir...");
    $gramhir_url = "https://gramhir.com/profile/" . urlencode($username);
    $result = fetch_url($gramhir_url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // B1: fallback scrapers lack per-post timestamps. Default to 0 so old/new
        // classifier treats them as OLD (safe) rather than NEW via time().
        // P1: data-id attribute
        if (
            preg_match_all(
                '/data-id="([A-Za-z0-9_-]{10,})"/',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Gramhir P1 data-id: " . count($m[1]));
        }
        // P2: /p/XXXXX/
        if (
            empty($posts) &&
            preg_match_all("#/p/([A-Za-z0-9_-]{8,15})/#", $result["html"], $m)
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Gramhir P2 /p/: " . count($m[1]));
        }
        // P3: shortcode JSON
        if (
            empty($posts) &&
            preg_match_all(
                '/"shortcode"\s*:\s*"([A-Za-z0-9_-]{8,15})"/',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Gramhir P3 shortcode: " . count($m[1]));
        }
        if (!empty($posts)) {
            debug_cron_log("Gramhir found " . count($posts) . " posts");
            return $posts;
        }
    } // ===== METHOD 3: Pixwox (enhanced) =====
    debug_cron_log("Method 3: Trying Pixwox...");
    usleep(500000);
    $pixwox_url =
        "https://www.pixwox.com/profile/" . urlencode($username) . "/";
    $result = fetch_url($pixwox_url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // B1: default time=0 so posts classify as OLD when real timestamp unavailable.
        // P1: href .../post/XXXXX/
        if (
            preg_match_all(
                '#href\s*=\s*"[^"]*/post/([A-Za-z0-9_-]+)/?"#',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Pixwox P1 post/: " . count($m[1]));
        }
        // P2: /p/XXXXX/
        if (
            empty($posts) &&
            preg_match_all("#/p/([A-Za-z0-9_-]{8,15})/#", $result["html"], $m)
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Pixwox P2 /p/: " . count($m[1]));
        }
        // P3: shortcode JSON
        if (
            empty($posts) &&
            preg_match_all(
                '/"shortcode"\s*:\s*"([A-Za-z0-9_-]{8,15})"/',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Pixwox P3 shortcode: " . count($m[1]));
        }
        if (!empty($posts)) {
            debug_cron_log("Pixwox found " . count($posts) . " posts");
            return $posts;
        }
    } // ===== METHOD 4: Dumpor (enhanced patterns) =====
    debug_cron_log("Method 4: Trying Dumpor...");
    usleep(500000);
    $dumpor_url = "https://dumpor.com/v/" . urlencode($username);
    $result = fetch_url($dumpor_url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // B1: default time=0 so posts classify as OLD when real timestamp unavailable.
        // P1: data-code attribute
        if (
            preg_match_all(
                '#data-code\s*=\s*"([A-Za-z0-9_-]{8,15})"#',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Dumpor P1 data-code: " . count($m[1]));
        }
        // P2: General /p/XXXXX/
        if (
            empty($posts) &&
            preg_match_all("#/p/([A-Za-z0-9_-]{8,15})/#", $result["html"], $m)
        ) {
            $exclude = [
                "accounts",
                "explore",
                "directory",
                "about",
                "legal",
                "press",
                "api",
                "business",
                "blog",
                "developer",
                "help",
            ];
            $filtered = array_filter($m[1], function ($c) use ($exclude) {
                return !in_array(strtolower($c), $exclude);
            });
            foreach (array_unique($filtered ?: $m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Dumpor P2 /p/: " . count($m[1]));
        }
        // P3: shortcode JSON
        if (
            empty($posts) &&
            preg_match_all(
                '/"shortcode"\s*:\s*"([A-Za-z0-9_-]{8,15})"/',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Dumpor P3 shortcode: " . count($m[1]));
        }
        // P4: href with post URL
        if (
            empty($posts) &&
            preg_match_all(
                '#href\s*=\s*"[^"]*/p/([A-Za-z0-9_-]{8,15})[^"]*"#',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Dumpor P4 href/p/: " . count($m[1]));
        }
        if (!empty($posts)) {
            debug_cron_log("Dumpor found " . count($posts) . " posts");
            return $posts;
        }
    } // ===== METHOD 5: Picuki (enhanced) =====
    debug_cron_log("Method 5: Trying Picuki...");
    usleep(500000);
    $picuki_url = "https://www.picuki.com/profile/" . urlencode($username);
    $result = fetch_url($picuki_url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // B1: default time=0 so posts classify as OLD when real timestamp unavailable.
        // P1: picuki.com/media/XXXXX
        if (
            preg_match_all(
                "#picuki\.com/media/([A-Za-z0-9_-]{8,15})#",
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Picuki P1 media/: " . count($m[1]));
        }
        // P2: /p/XXXXX/
        if (
            empty($posts) &&
            preg_match_all("#/p/([A-Za-z0-9_-]{8,15})/#", $result["html"], $m)
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Picuki P2 /p/: " . count($m[1]));
        }
        // P3: shortcode JSON
        if (
            empty($posts) &&
            preg_match_all(
                '/"shortcode"\s*:\s*"([A-Za-z0-9_-]{8,15})"/',
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Picuki P3 shortcode: " . count($m[1]));
        }
        // P4: /media/XXXXX generic
        if (
            empty($posts) &&
            preg_match_all(
                "#/media/([A-Za-z0-9_-]{8,15})#",
                $result["html"],
                $m,
            )
        ) {
            foreach (array_unique($m[1]) as $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.instagram.com/p/$code/",
                    "time" => 0,
                ];
            }
            debug_cron_log("Picuki P4 media/: " . count($m[1]));
        }
        if (!empty($posts)) {
            debug_cron_log("Picuki found " . count($posts) . " posts");
            return $posts;
        }
    }

    // No posts found from any method
    debug_cron_log(
        "FAILED: No posts found from any method. Browser RPA and all fallback scrapers failed.",
    );

    // Deduplicate
    $unique = [];
    foreach ($posts as $p) {
        $unique[$p["id"]] = $p;
    }

    debug_cron_log("Total unique IG posts: " . count($unique));
    return array_values($unique);
}

function get_threads_posts($username)
{
    $username = trim($username, "/@");
    // Extract just Threads handle from full URLs
    if (preg_match("#threads\.net/([^/?]+)#i", $username, $m)) {
        $username = $m[1];
    }
    debug_cron_log("Scraping Threads for: $username");
    $posts = [];

    $url = "https://www.threads.net/@" . urlencode($username);
    $result = fetch_url($url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // Try multiple patterns
        // Extract datetime attributes from post elements
        preg_match_all(
            '/datetime="([^"]+)"/',
            $result["html"],
            $threads_ts_matches,
        );
        if (
            preg_match_all(
                '/href="\/@[^\/]+\/post\/([^"\/?]+)"/',
                $result["html"],
                $matches,
            )
        ) {
            foreach (array_unique($matches[1]) as $i => $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.threads.net/@$username/post/$code",
                    // Extract datetime attribute if available from post element
                    "time" =>
                        strtotime($threads_ts_matches[1][$i] ?? "now") ?:
                        time(),
                ];
            }
        }
        // Alt pattern for thread IDs
        if (
            empty($posts) &&
            preg_match_all(
                '/"code"\s*:\s*"([a-zA-Z0-9_-]+)"/',
                $result["html"],
                $matches2,
            )
        ) {
            foreach (array_unique($matches2[1]) as $i => $code) {
                $posts[] = [
                    "id" => $code,
                    "url" => "https://www.threads.net/@$username/post/$code",
                    // Extract datetime attribute if available
                    "time" =>
                        strtotime($threads_ts_matches[1][$i] ?? "now") ?:
                        time(),
                ];
            }
        }
    }

    debug_cron_log("Threads posts found: " . count($posts));
    return $posts;
}

function fetch_telegram_api($username, $min_posts = 50)
{
    global $SCRAPER_PROXY;

    $pythonPath =
        getenv("LOCALAPPDATA") . "\\Programs\\Python\\Python314\\python.exe";
    $scriptPath = __DIR__ . "/../../../../core/lib/telegram_browser_scraper.py";

    if (!file_exists($pythonPath)) {
        $pythonPath = "python";
    }
    if (!file_exists($scriptPath)) {
        debug_cron_log("Telegram scraper script not found: $scriptPath");
        return ["posts" => [], "code" => 0, "error" => "script_not_found"];
    }

    $cmd =
        escapeshellarg($pythonPath) .
        " " .
        escapeshellarg($scriptPath) .
        " " .
        escapeshellarg($username);
    $cmd .=
        " " . escapeshellarg(!empty($SCRAPER_PROXY) ? $SCRAPER_PROXY : "none");
    $cmd .= " " . escapeshellarg((string) $min_posts);

    debug_cron_log(
        "Telegram Browser RPA scraping: $username (min_posts: $min_posts)" .
            ($SCRAPER_PROXY ? " (via proxy)" : ""),
    );

    $output = shell_exec($cmd);
    if (empty($output)) {
        $logFile = __DIR__ . "/../../../../logs/telegram_scraper.log";
        $logTail = file_exists($logFile)
            ? substr(file_get_contents($logFile), -500)
            : "none";
        debug_cron_log(
            "Telegram Browser RPA: no output from script. Log tail: " .
                $logTail,
        );
        return ["posts" => [], "code" => 0, "error" => "no_output"];
    }

    $output = trim($output);
    $data = json_decode($output, true);
    if (!is_array($data)) {
        debug_cron_log(
            "Telegram Browser RPA: invalid JSON output: " .
                substr($output, 0, 300),
        );
        return ["posts" => [], "code" => 0, "error" => "invalid_json"];
    }

    $posts = $data["posts"] ?? [];
    $code = $data["code"] ?? 0;
    $error = $data["error"] ?? null;
    $reached_start = !empty($data["reached_start"]);

    debug_cron_log(
        "Telegram Browser RPA found " .
            count($posts) .
            " posts" .
            ($error ? " (error: $error)" : "") .
            ($reached_start ? " (reached_start)" : ""),
    );
    return [
        "posts" => $posts,
        "code" => $code,
        "error" => $error,
        "reached_start" => $reached_start,
    ];
}

function get_telegram_posts($username, $min_posts = 50)
{
    $username = str_replace(
        ["@", "t.me/", "https://", "http://"],
        "",
        $username,
    );
    $username = trim($username, "/");
    debug_cron_log("Scraping Telegram for: $username");

    // Method 1: Browser RPA (AdsPower - most reliable)
    $apiResult = fetch_telegram_api($username, $min_posts);
    if ($apiResult["code"] == 200 && !empty($apiResult["posts"])) {
        debug_cron_log(
            "SUCCESS: Telegram Browser RPA returned " .
                count($apiResult["posts"]) .
                " posts" .
                (!empty($apiResult["reached_start"]) ? " (reached_start)" : ""),
        );
        return $apiResult["posts"];
    }

    // Method 2: HTTP fallback (fast, no browser needed)
    debug_cron_log("Method 2: HTTP fallback scraping...");
    $posts = [];
    $url = "https://t.me/s/" . urlencode($username);
    $result = fetch_url($url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // B2: use array_values(array_unique(...)) so $i is a sequential index that
        // aligns with $tg_ts_matches; original array_unique keeps original keys
        // which caused timestamp/post mismatches when duplicates appeared.
        preg_match_all(
            '/<time datetime="([^"]+)"/',
            $result["html"],
            $tg_ts_matches,
        );
        if (
            preg_match_all('/data-post="([^"]+)"/', $result["html"], $matches)
        ) {
            foreach (array_values(array_unique($matches[1])) as $i => $pid) {
                $posts[] = [
                    "id" => $pid,
                    "url" => "https://t.me/" . $pid,
                    "time" =>
                        strtotime($tg_ts_matches[1][$i] ?? "now") ?: time(),
                ];
            }
        }
        if (
            empty($posts) &&
            preg_match_all(
                '/tgme_widget_message[^>]+data-post="([^"]+)"/',
                $result["html"],
                $matches2,
            )
        ) {
            foreach (array_values(array_unique($matches2[1])) as $i => $pid) {
                $posts[] = [
                    "id" => $pid,
                    "url" => "https://t.me/" . $pid,
                    "time" =>
                        strtotime($tg_ts_matches[1][$i] ?? "now") ?: time(),
                ];
            }
        }
    }

    debug_cron_log("Telegram HTTP fallback found " . count($posts) . " posts");
    return $posts;
}

function get_vk_posts($username)
{
    $username = trim($username, "/");
    debug_cron_log("Scraping VK for: $username");
    $posts = [];

    $url = "https://vk.com/" . urlencode($username);
    $result = fetch_url($url);

    if ($result["code"] == 200 && !empty($result["html"])) {
        // B2: array_values() reindex fixes timestamp misalignment on dup post IDs.
        // Pattern 1: data-post-id
        // Extract VK post timestamp from data-post-time attribute
        preg_match_all(
            '/data-post-time="(\d+)"/',
            $result["html"],
            $vk_ts_matches,
        );
        if (
            preg_match_all(
                '/data-post-id="([^"]+)"/',
                $result["html"],
                $matches,
            )
        ) {
            foreach (array_values(array_unique($matches[1])) as $i => $pid) {
                $posts[] = [
                    "id" => $pid,
                    "url" => "https://vk.com/wall" . $pid,
                    // VK post timestamp from data-post-time attribute
                    "time" => (int) ($vk_ts_matches[1][$i] ?? time()),
                ];
            }
        }
        // Pattern 2: wall_post_id
        if (
            empty($posts) &&
            preg_match_all(
                '/wall_post_id["\s:]+([0-9_-]+)/',
                $result["html"],
                $matches2,
            )
        ) {
            foreach (array_values(array_unique($matches2[1])) as $i => $pid) {
                $posts[] = [
                    "id" => $pid,
                    "url" => "https://vk.com/wall" . $pid,
                    // VK post timestamp from data-post-time attribute
                    "time" => (int) ($vk_ts_matches[1][$i] ?? time()),
                ];
            }
        }
    }

    debug_cron_log("VK posts found: " . count($posts));
    return $posts;
}

function get_tiktok_posts($username, $min_posts = 50)
{
    $username = trim($username, "/@");
    // Extract just TikTok handle from full URLs like https://www.tiktok.com/@kcziai
    if (preg_match("#tiktok\.com/@?([^/?]+)#i", $username, $m)) {
        $username = $m[1];
    }
    debug_cron_log(
        "Scraping TikTok for: $username (need at least $min_posts posts)",
    );

    // Method 1: Browser RPA (AdsPower - MOST RELIABLE, uses logged-in account)
    debug_cron_log("Method 1: TikTok Browser RPA scraping...");
    $apiResult = fetch_tiktok_api($username, $min_posts);

    if ($apiResult["code"] == 200 && !empty($apiResult["posts"])) {
        debug_cron_log(
            "SUCCESS: TikTok Browser RPA returned " .
                count($apiResult["posts"]) .
                " posts",
        );
        return $apiResult["posts"];
    }

    // B3: HTTP fallback - unauthenticated tiktok.com profile page often still
    // exposes videoId entries in the embedded ytInitialData-style JSON even when
    // the full SPA is WAF-gated. It is best-effort; when it fires we set time=0
    // so posts classify safely as OLD (consistent with YouTube fallback).
    debug_cron_log("Method 2: TikTok HTTP fallback scraping...");
    $posts = [];
    $url = "https://www.tiktok.com/@" . urlencode($username);
    $result = fetch_url($url);
    if ($result["code"] == 200 && !empty($result["html"])) {
        $html = $result["html"];
        $ids = [];
        // Pattern A: /video/<19-digit-id> in hrefs (authoritative)
        if (preg_match_all("#/video/(\d{15,25})#", $html, $vm)) {
            $ids = array_values(array_unique($vm[1]));
        }
        // Pattern B: embedded JSON "id":"<19-digit>"
        if (
            empty($ids) &&
            preg_match_all('/"id"\s*:\s*"(\d{15,25})"/', $html, $jm)
        ) {
            $ids = array_values(array_unique($jm[1]));
        }
        // Safety cap: limit to 60 unique IDs to avoid sidebar/trending bleed.
        if (count($ids) > 60) {
            $ids = array_slice($ids, 0, 60);
        }
        foreach ($ids as $vid) {
            $posts[] = [
                "id" => $vid,
                "url" => "https://www.tiktok.com/@{$username}/video/{$vid}",
                "time" => 0,
            ];
        }
    }

    if (!empty($posts)) {
        debug_cron_log(
            "TikTok HTTP fallback found " . count($posts) . " posts",
        );
        return $posts;
    }

    debug_cron_log(
        "FAILED: No posts found from TikTok Browser RPA or HTTP fallback.",
    );
    return [];
}

function fetch_youtube_api($username, $min_posts = 50, $feed_type = "videos")
{
    global $SCRAPER_PROXY;

    $pythonPath =
        getenv("LOCALAPPDATA") . "\\Programs\\Python\\Python314\\python.exe";
    $scriptPath = __DIR__ . "/../../../../core/lib/yt_browser_scraper.py";

    if (!file_exists($pythonPath)) {
        $pythonPath = "python";
    }
    if (!file_exists($scriptPath)) {
        debug_cron_log("YouTube scraper script not found: $scriptPath");
        return ["posts" => [], "code" => 0, "error" => "script_not_found"];
    }

    // Normalize feed_type to only accept 'videos' or 'shorts'
    $feed_type = in_array(
        strtolower((string) $feed_type),
        ["shorts", "videos"],
        true,
    )
        ? strtolower($feed_type)
        : "videos";

    $cmd =
        escapeshellarg($pythonPath) .
        " " .
        escapeshellarg($scriptPath) .
        " " .
        escapeshellarg($username);
    $cmd .=
        " " . escapeshellarg(!empty($SCRAPER_PROXY) ? $SCRAPER_PROXY : "none");
    $cmd .= " " . escapeshellarg((string) $min_posts);
    $cmd .= " " . escapeshellarg($feed_type);

    debug_cron_log(
        "YouTube Browser RPA scraping: $username (feed=$feed_type, min_posts: $min_posts)" .
            ($SCRAPER_PROXY ? " (via proxy)" : ""),
    );

    $output = shell_exec($cmd);
    if (empty($output)) {
        $logFile = __DIR__ . "/../../../../logs/youtube_scraper.log";
        $logTail = file_exists($logFile)
            ? substr(file_get_contents($logFile), -500)
            : "none";
        debug_cron_log(
            "YouTube Browser RPA: no output from script. Log tail: " . $logTail,
        );
        return ["posts" => [], "code" => 0, "error" => "no_output"];
    }

    $output = trim($output);
    $data = json_decode($output, true);
    if (!is_array($data)) {
        debug_cron_log(
            "YouTube Browser RPA: invalid JSON output: " .
                substr($output, 0, 300),
        );
        return ["posts" => [], "code" => 0, "error" => "invalid_json"];
    }

    $posts = $data["posts"] ?? [];
    $code = $data["code"] ?? 0;
    $error = $data["error"] ?? null;

    debug_cron_log(
        "YouTube Browser RPA found " .
            count($posts) .
            " posts (feed=$feed_type)" .
            ($error ? " (error: $error)" : ""),
    );
    return ["posts" => $posts, "code" => $code, "error" => $error];
}

function get_youtube_posts($username, $min_posts = 50)
{
    $username = trim($username, "/@");
    // Extract just YouTube handle from full URLs
    if (
        preg_match("#youtube\.com/(?:c/|channel/|@)?([^/?]+)#i", $username, $m)
    ) {
        $username = $m[1];
    }
    debug_cron_log("Scraping YouTube for: $username");
    $posts = [];

    // Method 1: Browser RPA (AdsPower - MOST RELIABLE, uses logged-in account)
    debug_cron_log("Method 1: YouTube Browser RPA scraping...");
    $apiResult = fetch_youtube_api($username, $min_posts);
    if ($apiResult["code"] == 200 && !empty($apiResult["posts"])) {
        debug_cron_log(
            "SUCCESS: YouTube Browser RPA returned " .
                count($apiResult["posts"]) .
                " posts",
        );
        return $apiResult["posts"];
    }

    // Method 2: Try HTTP fallback (RSS feed or videos page)
    debug_cron_log("Method 2: HTTP fallback scraping...");

    // Method 1: Try RSS feed first (most reliable, works for channel IDs)
    if (strpos($username, "UC") === 0 && strlen($username) >= 24) {
        debug_cron_log("Using channel ID RSS feed");
        $url =
            "https://www.youtube.com/feeds/videos.xml?channel_id=" .
            urlencode($username);
        $result = fetch_url($url);

        if ($result["code"] == 200 && !empty($result["html"])) {
            // RSS feed contains <yt:videoId>VIDEO_ID</yt:videoId> and <published> timestamps
            preg_match_all(
                "/<yt:videoId>([^<]+)<\/yt:videoId>/",
                $result["html"],
                $yt_vid_matches,
            );
            preg_match_all(
                "/<published>([^<]+)<\/published>/",
                $result["html"],
                $yt_pub_matches,
            );
            foreach ($yt_vid_matches[1] as $i => $vid) {
                $posts[] = [
                    "id" => $vid,
                    "url" => "https://www.youtube.com/watch?v=$vid",
                    // YouTube RSS feed has <published> element
                    "time" =>
                        strtotime($yt_pub_matches[1][$i] ?? "now") ?: time(),
                ];
            }
        }
    }

    // Method 2: Try videos page
    if (empty($posts)) {
        debug_cron_log("Trying videos page");
        $url = "https://www.youtube.com/@" . urlencode($username) . "/videos";
        $result = fetch_url($url);

        if ($result["code"] == 200 && !empty($result["html"])) {
            // Extract datetime attributes for timestamps
            preg_match_all(
                '/datetime="([^"]+)"/',
                $result["html"],
                $yt_html_ts,
            );
            // JSON embedded in page: "videoId":"XXXXX"
            if (
                preg_match_all(
                    '/"videoId"\s*:\s*"([a-zA-Z0-9_-]{11})"/',
                    $result["html"],
                    $matches,
                )
            ) {
                // B2: array_values() reindex so $i aligns with $yt_html_ts.
                foreach (
                    array_values(array_unique($matches[1]))
                    as $i => $vid
                ) {
                    $posts[] = [
                        "id" => $vid,
                        "url" => "https://www.youtube.com/watch?v=$vid",
                        // YouTube page has datetime attributes; if missing, default to
                        // epoch 0 (very old) so the post is safely classified as OLD.
                        // NEVER use time() here - that would falsely flag the post as
                        // NEW (posted after subscription).
                        "time" => !empty($yt_html_ts[1][$i])
                            ? (strtotime($yt_html_ts[1][$i]) ?:
                            0)
                            : 0,
                    ];
                }
            }
        }
    }

    // Method 3: Channel page
    if (empty($posts)) {
        debug_cron_log("Trying channel page");
        $url = "https://www.youtube.com/c/" . urlencode($username) . "/videos";
        $result = fetch_url($url);

        if ($result["code"] == 200 && !empty($result["html"])) {
            // Extract datetime attributes for timestamps
            preg_match_all(
                '/datetime="([^"]+)"/',
                $result["html"],
                $yt_html_ts,
            );
            if (
                preg_match_all(
                    '/"videoId"\s*:\s*"([a-zA-Z0-9_-]{11})"/',
                    $result["html"],
                    $matches,
                )
            ) {
                // B2: array_values() reindex so $i aligns with $yt_html_ts.
                foreach (
                    array_values(array_unique($matches[1]))
                    as $i => $vid
                ) {
                    $posts[] = [
                        "id" => $vid,
                        "url" => "https://www.youtube.com/watch?v=$vid",
                        // YouTube page has datetime attributes; if missing, default to
                        // epoch 0 (very old) so the post is safely classified as OLD.
                        // NEVER use time() here - that would falsely flag the post as
                        // NEW (posted after subscription).
                        "time" => !empty($yt_html_ts[1][$i])
                            ? (strtotime($yt_html_ts[1][$i]) ?:
                            0)
                            : 0,
                    ];
                }
            }
        }
    }

    // Deduplicate
    $unique = [];
    foreach ($posts as $p) {
        $unique[$p["id"]] = $p;
    }

    debug_cron_log("YouTube posts found: " . count($unique));
    return array_values($unique);
}

function get_youtube_shorts_posts($username, $min_posts = 50)
{
    $username = trim($username, "/@");
    // Extract just YouTube handle from full URLs (supports /shorts, /videos, /features, /, raw handle)
    if (
        preg_match("#youtube\.com/(?:c/|channel/|@)?([^/?]+)#i", $username, $m)
    ) {
        $username = $m[1];
    }
    debug_cron_log("Scraping YouTube Shorts for: $username");
    $posts = [];

    // Method 1: Browser RPA (AdsPower, logged-in) - navigates to /@<user>/shorts
    debug_cron_log("Method 1: YouTube Shorts Browser RPA scraping...");
    $apiResult = fetch_youtube_api($username, $min_posts, "shorts");
    if ($apiResult["code"] == 200 && !empty($apiResult["posts"])) {
        debug_cron_log(
            "SUCCESS: YouTube Shorts Browser RPA returned " .
                count($apiResult["posts"]) .
                " posts",
        );
        return $apiResult["posts"];
    }

    // Method 2: HTTP fallback targeting the /shorts tab
    debug_cron_log("Method 2: HTTP fallback shorts page scraping...");
    $url = "https://www.youtube.com/@" . urlencode($username) . "/shorts";
    $result = fetch_url($url);
    if ($result["code"] == 200 && !empty($result["html"])) {
        // B4: cap at 60 unique IDs to avoid pulling recommended/sidebar shorts.
        // Shorts IDs appear as '/shorts/<id>' in href and in ytInitialData JSON.
        // 11-char IDs preceded by /shorts/ are the most reliable anchor.
        preg_match_all("#/shorts/([a-zA-Z0-9_-]{11})#", $result["html"], $sm);
        $ids = !empty($sm[1]) ? array_values(array_unique($sm[1])) : [];
        // Secondary pattern: JSON videoId near shortsLockupViewModel / reelItemRenderer.
        if (
            empty($ids) &&
            preg_match_all(
                '/"videoId"\s*:\s*"([a-zA-Z0-9_-]{11})"/',
                $result["html"],
                $jm,
            )
        ) {
            $ids = array_values(array_unique($jm[1]));
        }
        if (count($ids) > 60) {
            $ids = array_slice($ids, 0, 60);
        }
        // Extract datetime attributes (rarely present for shorts); fall back to 0 when absent
        // so posts are safely classified as OLD, never falsely as NEW.
        preg_match_all('/datetime="([^"]+)"/', $result["html"], $yt_html_ts);
        foreach ($ids as $i => $vid) {
            $posts[] = [
                "id" => $vid,
                "url" => "https://www.youtube.com/shorts/$vid",
                "time" => !empty($yt_html_ts[1][$i])
                    ? (strtotime($yt_html_ts[1][$i]) ?:
                    0)
                    : 0,
                "kind" => "short",
            ];
        }
    }

    // Deduplicate by video id
    $unique = [];
    foreach ($posts as $p) {
        $unique[$p["id"]] = $p;
    }

    debug_cron_log("YouTube Shorts posts found: " . count($unique));
    return array_values($unique);
}

function get_posts_by_package($package, $username, $min_posts = 50)
{
    switch ((int) $package) {
        case 11: // IG posts (Likes/Comments/Saves/Impressions)
            return get_instagram_posts($username, $min_posts, "posts");
        case 12: // IG reels (Reel Views)
            return get_instagram_posts($username, $min_posts, "reels");
        case 13: // Threads
            return get_threads_posts($username);
        case 14: // Telegram
            return get_telegram_posts($username, $min_posts);
        case 16: // YT Shorts - uses /@<user>/shorts tab
            return get_youtube_shorts_posts($username, $min_posts);
        case 15: // YT
        case 17:
            return get_youtube_posts($username, $min_posts);
        case 18: // VK
            return get_vk_posts($username);
        case 19: // TikTok
            return get_tiktok_posts($username, $min_posts);
        default:
            return [];
    }
}

/**
 * Map a package id to its platform bucket for parallel dispatch.
 * Returns one of: 'ig', 'telegram', 'tiktok', 'youtube', or '' (handle inline).
 */
function platform_bucket_for_package($package)
{
    switch ((int) $package) {
        case 11:
        case 12:
            return "ig";
        case 14:
            return "telegram";
        case 19:
            return "tiktok";
        case 15:
        case 16:
        case 17:
            return "youtube";
        default:
            // Threads (13), VK (18), etc. stay synchronous (fast HTTP only).
            return "";
    }
}

/**
 * Map a package id to the YouTube feed_type (for bucket=youtube only).
 */
function youtube_feed_type_for_package($package)
{
    return (int) $package === 16 ? "shorts" : "videos";
}

/**
 * Map a package id to the Instagram feed_type (for bucket=ig only).
 * Package 12 = Instagram Auto (Reel Views) -> 'reels' tab and clips-only filter.
 * Package 11 = Instagram Auto (Likes/Comments/Saves/Impressions) -> regular posts.
 */
function instagram_feed_type_for_package($package)
{
    return (int) $package === 12 ? "reels" : "posts";
}

/**
 * Launch one _batch_scraper.py process per platform in parallel and return
 * an associative array [sub_id => posts_array] covering every sub that had a
 * bucketable package. Subs in non-bucketable packages are NOT in the map and
 * the caller must fall back to synchronous get_posts_by_package().
 *
 * $jobs_spec structure:
 *   [ sub_id => ['username' => ..., 'package' => ..., 'min_posts' => ...], ... ]
 */
function scrape_posts_parallel(array $jobs_spec, int $wall_clock_budget = 75)
{
    if (empty($jobs_spec)) {
        return [];
    }

    $batch_script = __DIR__ . "/../../../../core/lib/_batch_scraper.py";
    if (!file_exists($batch_script)) {
        debug_cron_log("Parallel scraper: batch script missing: $batch_script");
        return [];
    }

    $pythonPath =
        getenv("LOCALAPPDATA") . "\\Programs\\Python\\Python314\\python.exe";
    if (!file_exists($pythonPath)) {
        $pythonPath = "python";
    }

    // --- Group jobs by platform bucket ---
    $buckets = ["ig" => [], "telegram" => [], "tiktok" => [], "youtube" => []];
    foreach ($jobs_spec as $sub_id => $spec) {
        $bucket = platform_bucket_for_package($spec["package"] ?? 0);
        if ($bucket === "") {
            continue;
        } // skip non-parallel packages
        $job = [
            "sub_id" => (int) $sub_id,
            "username" => (string) ($spec["username"] ?? ""),
            "min_posts" => (int) ($spec["min_posts"] ?? 50),
        ];
        if ($bucket === "youtube") {
            $job["feed_type"] = youtube_feed_type_for_package(
                $spec["package"] ?? 0,
            );
        } elseif ($bucket === "ig") {
            $job["feed_type"] = instagram_feed_type_for_package(
                $spec["package"] ?? 0,
            );
        }
        $buckets[$bucket][] = $job;
    }

    // --- Spawn one proc_open per non-empty bucket ---
    $procs = [];
    foreach ($buckets as $bucket => $jobs) {
        if (empty($jobs)) {
            continue;
        }
        $descriptor = [
            0 => ["pipe", "r"], // stdin: JSON payload
            1 => ["pipe", "w"], // stdout: result lines
            2 => ["pipe", "w"], // stderr: diagnostics
        ];
        $cmd =
            escapeshellarg($pythonPath) .
            " " .
            escapeshellarg($batch_script) .
            " " .
            escapeshellarg($bucket);
        $proc = @proc_open($cmd, $descriptor, $pipes);
        if (!is_resource($proc)) {
            debug_cron_log(
                "Parallel scraper: proc_open failed for bucket=$bucket",
            );
            continue;
        }
        // Write the jobs JSON and close stdin so Python can start processing.
        @fwrite($pipes[0], json_encode($jobs));
        @fclose($pipes[0]);
        // Make stdout / stderr non-blocking so stream_select works cleanly.
        @stream_set_blocking($pipes[1], false);
        @stream_set_blocking($pipes[2], false);
        $procs[$bucket] = [
            "proc" => $proc,
            "stdout" => $pipes[1],
            "stderr" => $pipes[2],
            "buf_out" => "",
            "buf_err" => "",
            "jobs_n" => count($jobs),
        ];
        debug_cron_log(
            "Parallel scraper: launched bucket=$bucket with " .
                count($jobs) .
                " jobs",
        );
    }

    if (empty($procs)) {
        return [];
    }

    // --- Drain all stdouts concurrently via stream_select ---
    $results = [];
    $started = microtime(true);
    while (!empty($procs)) {
        if (microtime(true) - $started > $wall_clock_budget) {
            debug_cron_log(
                "Parallel scraper: wall-clock budget ({$wall_clock_budget}s) exceeded, terminating remaining buckets: " .
                    implode(",", array_keys($procs)),
            );
            break;
        }
        $read = [];
        $write = null;
        $except = null;
        foreach ($procs as $bucket => $info) {
            $read["{$bucket}_out"] = $info["stdout"];
            $read["{$bucket}_err"] = $info["stderr"];
        }
        if (empty($read)) {
            break;
        }
        $n = @stream_select($read, $write, $except, 2);
        if ($n === false) {
            debug_cron_log("Parallel scraper: stream_select failed");
            break;
        }
        if ($n === 0) {
            // Timer tick: check whether any process has finished with empty pipes
            foreach ($procs as $bucket => $info) {
                $status = proc_get_status($info["proc"]);
                $eof_out = feof($info["stdout"]);
                $eof_err = feof($info["stderr"]);
                if (!$status["running"] && $eof_out && $eof_err) {
                    _pr_finalize_proc($bucket, $info, $results);
                    unset($procs[$bucket]);
                }
            }
            continue;
        }
        foreach ($read as $key => $stream) {
            if (strpos($key, "_out") !== false) {
                $bucket = substr($key, 0, -4);
                if (!isset($procs[$bucket])) {
                    continue;
                }
                $chunk = @fread($stream, 65536);
                if ($chunk === false || $chunk === "") {
                    continue;
                }
                $procs[$bucket]["buf_out"] .= $chunk;
                // Consume complete lines
                while (
                    ($nl = strpos($procs[$bucket]["buf_out"], "\n")) !== false
                ) {
                    $line = substr($procs[$bucket]["buf_out"], 0, $nl);
                    $procs[$bucket]["buf_out"] = substr(
                        $procs[$bucket]["buf_out"],
                        $nl + 1,
                    );
                    $line = trim($line);
                    if ($line === "") {
                        continue;
                    }
                    $decoded = json_decode($line, true);
                    if (
                        !is_array($decoded) ||
                        !isset($decoded["sub_id"], $decoded["result"])
                    ) {
                        debug_cron_log(
                            "Parallel scraper: bad line from bucket=$bucket: " .
                                substr($line, 0, 200),
                        );
                        continue;
                    }
                    $sid = (int) $decoded["sub_id"];
                    $res = $decoded["result"];
                    $results[$sid] = is_array($res["posts"] ?? null)
                        ? $res["posts"]
                        : [];
                    if (!empty($res["error"])) {
                        debug_cron_log(
                            "Parallel scraper: bucket=$bucket sub_id=$sid error=" .
                                $res["error"],
                        );
                    }
                }
            } elseif (strpos($key, "_err") !== false) {
                $bucket = substr($key, 0, -4);
                if (!isset($procs[$bucket])) {
                    continue;
                }
                $chunk = @fread($stream, 65536);
                if ($chunk === false || $chunk === "") {
                    continue;
                }
                $procs[$bucket]["buf_err"] .= $chunk;
            }
        }
        // Harvest finished procs
        foreach ($procs as $bucket => $info) {
            $status = proc_get_status($info["proc"]);
            if (
                !$status["running"] &&
                feof($info["stdout"]) &&
                feof($info["stderr"])
            ) {
                _pr_finalize_proc($bucket, $info, $results);
                unset($procs[$bucket]);
            }
        }
    }

    // Force-close anything still running (budget exceeded).
    // CRITICAL: on Windows, proc_terminate() only kills the direct Python
    // child — any spawned Chromium/AdsPower grandchildren keep the pipes open
    // and make proc_close() block indefinitely, which caused the entire cron
    // to hang and stall the subscription pipeline. We therefore:
    //   1. Kill the ENTIRE process tree via taskkill /F /T (POSIX: kill -9),
    //      so grandchildren are reaped and pipes close.
    //   2. Set pipes to non-blocking and drain briefly.
    //   3. Close handles. proc_close() should now return immediately since
    //      the process is truly dead.
    foreach ($procs as $bucket => $info) {
        $pid = 0;
        $status = @proc_get_status($info["proc"]);
        if (is_array($status) && !empty($status["pid"])) {
            $pid = (int) $status["pid"];
        }
        if ($pid > 0) {
            if (stripos(PHP_OS, "WIN") === 0) {
                @shell_exec("taskkill /F /T /PID {$pid} 2>NUL");
            } else {
                // Try to kill the process group first, then the PID.
                @shell_exec("kill -9 -{$pid} 2>/dev/null");
                @shell_exec("kill -9 {$pid} 2>/dev/null");
            }
        }
        @proc_terminate($info["proc"]);
        // Non-blocking drain of any remaining stderr so we can log it.
        @stream_set_blocking($info["stderr"], false);
        $tail_err = @stream_get_contents($info["stderr"]);
        if ($tail_err) {
            $info["buf_err"] .= $tail_err;
        }
        @fclose($info["stdout"]);
        @fclose($info["stderr"]);
        @proc_close($info["proc"]);
        if (!empty($info["buf_err"])) {
            debug_cron_log(
                "Parallel scraper: bucket=$bucket stderr tail: " .
                    substr($info["buf_err"], -400),
            );
        }
    }

    return $results;
}

/**
 * Helper: drain residual buffers of a finished proc, log diagnostics, close handles.
 * Mutates $results in place by reference.
 */
function _pr_finalize_proc($bucket, array $info, array &$results)
{
    // Drain any remaining bytes
    $tail_out = @stream_get_contents($info["stdout"]);
    if ($tail_out) {
        $info["buf_out"] .= $tail_out;
    }
    $tail_err = @stream_get_contents($info["stderr"]);
    if ($tail_err) {
        $info["buf_err"] .= $tail_err;
    }
    // Consume remaining complete lines
    foreach (preg_split("/\r?\n/", $info["buf_out"]) as $line) {
        $line = trim($line);
        if ($line === "") {
            continue;
        }
        $decoded = json_decode($line, true);
        if (
            !is_array($decoded) ||
            !isset($decoded["sub_id"], $decoded["result"])
        ) {
            continue;
        }
        $sid = (int) $decoded["sub_id"];
        $res = $decoded["result"];
        if (!isset($results[$sid])) {
            $results[$sid] = is_array($res["posts"] ?? null)
                ? $res["posts"]
                : [];
        }
    }
    if (!empty($info["buf_err"])) {
        debug_cron_log(
            "Parallel scraper: bucket=$bucket stderr tail: " .
                substr($info["buf_err"], -400),
        );
    }
    @fclose($info["stdout"]);
    @fclose($info["stderr"]);
    @proc_close($info["proc"]);
    debug_cron_log("Parallel scraper: bucket=$bucket finished");
}

// --- MAIN LOGIC ---

$conn->query(
    "UPDATE orders SET subscriptions_status = 'expired' WHERE subscriptions_type = 2 AND subscriptions_status = 'active' AND subscriptions_expiry IS NOT NULL AND subscriptions_expiry < NOW() AND subscriptions_expiry != '1970-01-01'",
);

$sql = "
    SELECT
        o.order_id, o.client_id, o.service_id, o.subscriptions_username,
        o.subscriptions_min, o.subscriptions_max, o.subscriptions_posts, o.subscriptions_old_posts,
        o.subscriptions_delay, o.subscriptions_delivery, o.subscriptions_expiry, o.order_create,
        o.order_detail, o.order_extras,
        s.service_package, s.service_api, s.api_service AS target_service_id,
        s.api_servicetype AS svc_api_servicetype,
        c.balance, c.spent
    FROM orders o
    JOIN services s ON s.service_id = o.service_id
    JOIN clients c ON c.client_id = o.client_id
    WHERE o.subscriptions_type = 2
      AND o.subscriptions_status IN ('active', 'limit')
      AND o.order_error = '-'
      AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
      AND (o.subscriptions_expiry IS NULL OR o.subscriptions_expiry > NOW() OR o.subscriptions_expiry = '1970-01-01')
      AND (o.api_orderid IS NULL OR o.api_orderid = 0 OR o.api_orderid = '')
      -- Do NOT pick up orders meant for api_subscriptions.php
      AND (o.order_detail IS NULL OR o.order_detail = '' OR o.order_detail NOT IN ('cronpending', 'cronprocessing'))
      -- Only process non-'Subscription reselling' types here
      -- 'Subscription reselling' is handled by api_subscriptions.php + check_subs_status.php
      -- '1' means service is passive/disabled - handled in loop
      AND (s.api_servicetype IS NULL OR s.api_servicetype = '' OR s.api_servicetype = '2' OR s.api_servicetype = 'Default' OR (s.api_servicetype NOT IN ('Subscription reselling', '1')))
      AND (
          (SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = o.order_id AND post_type = 'old') < COALESCE(o.subscriptions_old_posts, 0)
          OR
          (SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = o.order_id AND post_type = 'new') < COALESCE(o.subscriptions_posts, 0)
      )
      AND o.last_check < (NOW() - INTERVAL 2 MINUTE)
    -- Prioritize fast scrapers (Telegram/IG/Threads/VK before YouTube/TikTok)
    ORDER BY FIELD(s.service_package, 14, 11, 12, 13, 18, 15, 16, 17, 19), o.last_check ASC
    LIMIT 10
";

$stm = $conn->prepare($sql);
$stm->execute();
$subs = $stm->fetchAll();

debug_cron_log("Active Subscriptions Found: " . count($subs), $subs);

// Log the SQL query for debugging if no orders found
if (empty($subs)) {
    debug_cron_log("SQL QUERY: " . $sql);

    // Run a secondary diagnostic query to see what orders exist with type=2
    $diagStmt = $conn->prepare("
        SELECT o.order_id, o.subscriptions_type, o.subscriptions_status,
               o.subscriptions_username, o.subscriptions_delivery, o.order_error,
               o.order_detail, o.subscriptions_posts, o.subscriptions_old_posts,
               o.order_create, o.last_check, s.service_api, s.service_package,
               s.api_servicetype
        FROM orders o
        JOIN services s ON s.service_id = o.service_id
        WHERE o.subscriptions_type = 2
          AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
        ORDER BY o.order_id DESC
        LIMIT 20
    ");
    $diagStmt->execute();
    $diagOrders = $diagStmt->fetchAll();
    debug_cron_log(
        "DIAGNOSTIC: Last 20 orders with subscriptions_type=2:",
        $diagOrders,
    );

    // Count by status
    $statusCountStmt = $conn->prepare("
        SELECT subscriptions_status, COUNT(*) as cnt
        FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)
        GROUP BY subscriptions_status
    ");
    $statusCountStmt->execute();
    $statusCounts = $statusCountStmt->fetchAll();
    debug_cron_log("DIAGNOSTIC: Subscription orders by status:", $statusCounts);

    // Check if any orders have service_api = 0 but are subscriptions
    $apiCheckStmt = $conn->prepare("
        SELECT COUNT(*) as cnt
        FROM orders o
        JOIN services s ON s.service_id = o.service_id
        WHERE o.subscriptions_type = 2
          AND s.service_api = 0
          AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
    ");
    $apiCheckStmt->execute();
    $apiCheck = $apiCheckStmt->fetchColumn();
    debug_cron_log(
        "DIAGNOSTIC: Subscriptions with service_api=0: " . $apiCheck,
    );
}

// If no orders found with order_error='-', try a secondary query for orders
// that have errors stored in order_extras (from previous failed API attempts)
// This catches orders that got stuck before the retry logic fix
if (empty($subs)) {
    debug_cron_log(
        "No fresh orders. Checking for stuck orders with errors in order_extras...",
    );

    $stuckSql = "
        SELECT
            o.order_id, o.client_id, o.service_id, o.subscriptions_username,
            o.subscriptions_min, o.subscriptions_max, o.subscriptions_posts, o.subscriptions_old_posts,
            o.subscriptions_delay, o.subscriptions_delivery, o.subscriptions_expiry, o.order_create,
            o.order_detail, o.order_extras,
            s.service_package, s.service_api, s.api_service AS target_service_id,
            s.api_servicetype AS svc_api_servicetype,
            c.balance, c.spent
        FROM orders o
        JOIN services s ON s.service_id = o.service_id
        JOIN clients c ON c.client_id = o.client_id
        WHERE o.subscriptions_type = 2
          AND o.subscriptions_status IN ('active', 'limit')
          AND o.order_error != '-'
          AND (o.order_extras IS NOT NULL AND o.order_extras != '')
          AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
          AND (o.subscriptions_expiry IS NULL OR o.subscriptions_expiry > NOW() OR o.subscriptions_expiry = '1970-01-01')
          AND (o.api_orderid IS NULL OR o.api_orderid = 0 OR o.api_orderid = '')
          AND (o.order_detail IS NULL OR o.order_detail = '' OR o.order_detail NOT IN ('cronpending', 'cronprocessing'))
          AND (s.api_servicetype IS NULL OR s.api_servicetype = '' OR s.api_servicetype = '2' OR s.api_servicetype = 'Default' OR (s.api_servicetype NOT IN ('Subscription reselling', '1')))
          AND o.last_check < (NOW() - INTERVAL 2 MINUTE)
        ORDER BY FIELD(s.service_package, 14, 11, 12, 13, 18, 15, 16, 17, 19), o.last_check ASC
        LIMIT 10
    ";

    $stuckStm = $conn->prepare($stuckSql);
    $stuckStm->execute();
    $stuckSubs = $stuckStm->fetchAll();

    if (!empty($stuckSubs)) {
        debug_cron_log(
            "Found " .
                count($stuckSubs) .
                " stuck orders with errors. Resetting order_error to '-' and processing...",
        );
        foreach ($stuckSubs as $stuckSub) {
            // Reset order_error to '-' so it can be processed normally
            $conn
                ->prepare(
                    "UPDATE orders SET order_error = '-', last_error = 0 WHERE order_id = :id",
                )
                ->execute(["id" => $stuckSub["order_id"]]);
        }
        // Now re-run the main query
        $stm->execute();
        $subs = $stm->fetchAll();
        debug_cron_log(
            "After reset: " .
                count($subs) .
                " subscriptions ready for processing.",
        );
    } else {
        debug_cron_log("No stuck orders found either.");
    }
}

if (!$subs) {
    exit();
}

try {
    $checkLog = $conn->prepare(
        "SELECT id FROM subscription_logs WHERE subscription_id = :sub_id AND post_url = :url LIMIT 1",
    );
    $checkLogCount = $conn->prepare(
        "SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = :sub_id",
    );
    $logInsert = $conn->prepare(
        "INSERT INTO subscription_logs (subscription_id, post_url, post_type, created_at) VALUES (:sub_id, :url, :post_type, NOW())",
    );
    // Removed api_servicetype from INSERT as it likely doesn't exist in orders table
    $orderInsert = $conn->prepare("
        INSERT INTO orders SET
            order_error = '-', order_detail = 'cronpending', client_id = :cid, service_id = :sid,
            order_quantity = :qty, order_charge = :charge, order_url = :url,
            order_create = :created_at, last_check = :checked_at,
            order_status = 'pending', api_charge = 0, order_profit = 0,
            order_api = :api_id, api_serviceid = :api_sid,
            subscriptions_parentid = :parent_id,
            -- Use subscriptions_type = 1 so site_orders.php can process these child orders
            -- site_orders.php queries for subscriptions_type = 1
            subscriptions_type = 1,
            dripfeed = 1
    ");
    $updateSubOld = $conn->prepare("
        UPDATE orders
        SET subscriptions_delivery = subscriptions_delivery + 1,
            last_check = NOW()
        WHERE order_id = :oid
    ");
    $updateClient = $conn->prepare(
        "UPDATE clients SET balance = balance - :charge1, spent = spent + :charge2 WHERE client_id = :cid",
    );
    $updateCheck = $conn->prepare(
        "UPDATE orders SET last_check = NOW() WHERE order_id = :oid",
    );
    // F5: set last_check into the future + persist empty-scrape counter.
    $updateBackoff = $conn->prepare(
        "UPDATE orders SET last_check = DATE_ADD(NOW(), INTERVAL :mins MINUTE), order_extras = :extras WHERE order_id = :oid",
    );
    // F5: counter reset when a scrape actually returns posts. Only touches
    // order_extras if the marker is present (cheap no-op otherwise).
    $updateClearEmpty = $conn->prepare(
        "UPDATE orders SET order_extras = :extras WHERE order_id = :oid",
    );
} catch (Throwable $e) {
    debug_cron_log("Error preparing statements: " . $e->getMessage());
    exit();
}

// --- B6 + Task A: pre-compute per-sub min_posts and dispatch parallel scrapes ---
// Single aggregated query fetches old/new logged counts for every sub at once,
// so we can size min_posts to the REMAINING budget (not the full budget each
// tick). Then we batch-launch platform-specific scrapers in parallel.
$parallel_cache = [];
try {
    $pre_ids = [];
    foreach ($subs as $sub) {
        $pre_ids[] = (int) $sub["order_id"];
    }
    $pre_logged = [];
    if (!empty($pre_ids)) {
        $in_clause = implode(",", array_fill(0, count($pre_ids), "?"));
        $aggStmt = $conn->prepare(
            "SELECT subscription_id, " .
                "SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) AS old_logged, " .
                "SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) AS new_logged " .
                "FROM subscription_logs WHERE subscription_id IN ($in_clause) GROUP BY subscription_id",
        );
        $aggStmt->execute($pre_ids);
        foreach ($aggStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pre_logged[(int) $row["subscription_id"]] = [
                "old" => (int) $row["old_logged"],
                "new" => (int) $row["new_logged"],
            ];
        }
    }

    $jobs_spec = [];
    foreach ($subs as $sub) {
        $sid = (int) $sub["order_id"];
        $pkg = (int) $sub["service_package"];
        if (platform_bucket_for_package($pkg) === "") {
            continue;
        }
        $old_l = $pre_logged[$sid]["old"] ?? 0;
        $new_l = $pre_logged[$sid]["new"] ?? 0;
        $lim_old = (int) $sub["subscriptions_old_posts"];
        $lim_new = (int) $sub["subscriptions_posts"];
        $remaining = max(0, $lim_old - $old_l) + max(0, $lim_new - $new_l);
        // Buffer of 5 posts for classification flexibility; floor at 10 so the
        // scraper still has something to scroll when remaining == 0 (in which
        // case the sub is probably already done and will be finalized below).
        $min_posts_rem = max(10, $remaining + 5);
        $jobs_spec[$sid] = [
            "username" => trim((string) $sub["subscriptions_username"]),
            "package" => $pkg,
            "min_posts" => $min_posts_rem,
        ];
    }

    if (!empty($jobs_spec)) {
        $budget = max(30, (int) ($HARD_RUNTIME - 15));
        debug_cron_log(
            "Parallel scraper: dispatching " .
                count($jobs_spec) .
                " jobs (budget={$budget}s)",
        );
        $t0 = microtime(true);
        $parallel_cache = scrape_posts_parallel($jobs_spec, $budget);
        $t1 = microtime(true);
        debug_cron_log(
            "Parallel scraper: completed in " .
                round($t1 - $t0, 2) .
                "s, got results for " .
                count($parallel_cache) .
                "/" .
                count($jobs_spec) .
                " subs",
        );
    }
} catch (Throwable $e) {
    debug_cron_log(
        "Parallel scraper: dispatcher exception: " . $e->getMessage(),
    );
    $parallel_cache = [];
}

foreach ($subs as $sub) {
    if (microtime(true) > $deadline) {
        debug_cron_log("Deadline reached.");
        break;
    }

    $username = trim($sub["subscriptions_username"]);
    $package = $sub["service_package"];
    $subId = $sub["order_id"];
    $svcApiType = $sub["svc_api_servicetype"] ?? "";

    // Check if service is disabled (api_servicetype = '1')
    if ($svcApiType === "1" || $svcApiType === 1) {
        debug_cron_log(
            "Service is PASSIVE/DISABLED (api_servicetype=1). Canceling subscription #{$subId}",
        );
        $conn
            ->prepare(
                "UPDATE orders SET subscriptions_status='canceled', order_error='Service disabled', subscriptions_delivery=0, last_check=NOW() WHERE order_id=:id",
            )
            ->execute(["id" => $subId]);
        continue;
    }

    // Skip 'Subscription reselling' type - handled by API path
    if ($svcApiType === "Subscription reselling") {
        debug_cron_log(
            "Skipping subscription #{$subId}: api_servicetype='Subscription reselling' (handled by API path)",
        );
        $conn
            ->prepare("UPDATE orders SET last_check = NOW() WHERE order_id=:id")
            ->execute(["id" => $subId]);
        continue;
    }

    debug_cron_log(
        "Processing Sub ID: $subId, User: $username, Package: $package, ServiceType: $svcApiType",
    );

    // Enforce subscription delay between posts
    // B5: join via subscription_logs.created_at instead of url equality, which was
    // fragile against URL canonicalization (trailing slash, scheme, query).
    $delay_seconds = (int) ($sub["subscriptions_delay"] ?? 0);
    if ($delay_seconds > 0) {
        $lastOrderStmt = $conn->prepare("
            SELECT MAX(sl.created_at)
            FROM subscription_logs sl
            WHERE sl.subscription_id = :subid
        ");
        $lastOrderStmt->execute([
            "subid" => $subId,
        ]);
        $lastOrderTime = $lastOrderStmt->fetchColumn();
        if ($lastOrderTime) {
            $elapsed = time() - strtotime($lastOrderTime);
            if ($elapsed < $delay_seconds) {
                debug_cron_log(
                    "Delay not met for Sub $subId. Elapsed: {$elapsed}s, Required: {$delay_seconds}s. Skipping.",
                );
                $updateCheck->execute(["oid" => $sub["order_id"]]);
                continue;
            }
        }
    }

    $limit_old = (int) $sub["subscriptions_old_posts"];
    $limit_new = (int) $sub["subscriptions_posts"];

    // Task A: prefer the pre-dispatched parallel scrape result (keyed by sub
    // order_id). Only packages mapped through platform_bucket_for_package() are
    // bucketed; everything else (Threads=13, VK=18) falls back to the legacy
    // synchronous path for backward compatibility.
    if (array_key_exists((int) $sub["order_id"], $parallel_cache)) {
        $posts = $parallel_cache[(int) $sub["order_id"]];
        debug_cron_log(
            "Posts from parallel cache (sub_id=" .
                $sub["order_id"] .
                "): " .
                count($posts),
        );
    } else {
        // Calculate minimum posts needed (buffer of 10 for filtering flexibility)
        $min_posts = $limit_old + $limit_new + 10;
        $posts = get_posts_by_package($package, $username, $min_posts);
        debug_cron_log("Posts found (sync): " . count($posts), $posts);
    }

    if (empty($posts)) {
        // F5: track consecutive empty scrapes and apply exponential backoff.
        // This prevents a perpetually-failing order (e.g. AdsPower profile
        // logged out, profile is private, rate-limited) from hammering the
        // scraper every 2 minutes and stealing slots from healthy orders.
        $__prev_extras = (string) ($sub["order_extras"] ?? "");
        $__empty_n = _loc_get_empty_count($__prev_extras) + 1;
        $__mins = _loc_backoff_minutes_for($__empty_n);
        if ($__mins > 0) {
            $__new_extras = _loc_set_empty_count($__prev_extras, $__empty_n);
            $updateBackoff->execute([
                "mins" => $__mins,
                "extras" => $__new_extras,
                "oid" => $sub["order_id"],
            ]);
            debug_cron_log(
                "Sub {$subId}: empty-scrape #{$__empty_n}, backing off {$__mins} min",
            );
        } else {
            // Still under threshold: just persist the counter, keep normal cadence.
            $__new_extras = _loc_set_empty_count($__prev_extras, $__empty_n);
            $updateClearEmpty->execute([
                "extras" => $__new_extras,
                "oid" => $sub["order_id"],
            ]);
            $updateCheck->execute(["oid" => $sub["order_id"]]);
            debug_cron_log(
                "Sub {$subId}: empty-scrape #{$__empty_n} (no backoff yet)",
            );
        }
        continue;
    }

    // F5: scrape returned posts — reset the empty counter if it was set.
    $__prev_extras = (string) ($sub["order_extras"] ?? "");
    if (_loc_get_empty_count($__prev_extras) > 0) {
        $__cleared = _loc_set_empty_count($__prev_extras, 0);
        $updateClearEmpty->execute([
            "extras" => $__cleared,
            "oid" => $sub["order_id"],
        ]);
    }

    $processed_count = 0;
    $checkLogCount->execute(["sub_id" => $sub["order_id"]]);
    $total_logged = $checkLogCount->fetchColumn();

    debug_cron_log("Total logged so far: $total_logged");

    // Pre-fetch old/new counts once per subscription (NOT per post)
    $oldLoggedStmt = $conn->prepare(
        "SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = :sid AND post_type = 'old'",
    );
    $oldLoggedStmt->execute(["sid" => $sub["order_id"]]);
    $old_logged = (int) $oldLoggedStmt->fetchColumn();

    $newLoggedStmt = $conn->prepare(
        "SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = :sid AND post_type = 'new'",
    );
    $newLoggedStmt->execute(["sid" => $sub["order_id"]]);
    $new_logged = (int) $newLoggedStmt->fetchColumn();

    // Count how many old-type posts are actually available on the profile
    // (used for auto-complete when profile has fewer posts than requested)
    if (
        !empty($sub["order_detail"]) &&
        is_numeric($sub["order_detail"]) &&
        (int) $sub["order_detail"] > 1000000000
    ) {
        $order_create_ts_for_count = (int) $sub["order_detail"];
    } else {
        $serverTz = new DateTimeZone(date_default_timezone_get());
        $orderDt = new DateTime($sub["order_create"], $serverTz);
        $order_create_ts_for_count = $orderDt->getTimestamp();
    }
    $total_old_available = 0;
    foreach ($posts as $p) {
        $pt = isset($p["time"]) ? (int) $p["time"] : time();
        if ($pt <= $order_create_ts_for_count) {
            $total_old_available++;
        }
    }
    debug_cron_log(
        "Total old posts available on profile: $total_old_available (requested: $limit_old)",
    );

    foreach ($posts as $post) {
        $post_url = $post["url"];

        $checkLog->execute(["sub_id" => $sub["order_id"], "url" => $post_url]);
        if ($checkLog->fetch()) {
            continue;
        }

        // Determine if this post is OLD (before subscription) or NEW (after subscription)
        // Instagram's taken_at is always UTC.
        // order_detail stores the UTC epoch when the subscription was created (timezone-safe).
        // Fallback to order_create (server-local) for legacy subscriptions.
        $post_time = isset($post["time"]) ? (int) $post["time"] : time();

        if (
            !empty($sub["order_detail"]) &&
            is_numeric($sub["order_detail"]) &&
            (int) $sub["order_detail"] > 1000000000
        ) {
            $order_create_ts = (int) $sub["order_detail"]; // UTC epoch stored at creation
            $order_source = "order_detail_epoch";
        } else {
            $serverTz = new DateTimeZone(date_default_timezone_get());
            $orderDt = new DateTime($sub["order_create"], $serverTz);
            $order_create_ts = $orderDt->getTimestamp();
            $order_source = "order_create_strtotime";
        }

        $is_future_post = $post_time > $order_create_ts;

        debug_cron_log(
            "Post: $post_url | post_time=$post_time (" .
                gmdate("Y-m-d H:i:s", $post_time) .
                " UTC) | " .
                "order_create_ts=$order_create_ts (" .
                gmdate("Y-m-d H:i:s", $order_create_ts) .
                " UTC) [src=$order_source] | " .
                "is_future=" .
                ($is_future_post ? "YES" : "NO") .
                " | old_logged=$old_logged/$limit_old | new_logged=$new_logged/$limit_new",
        );

        $is_target = false;
        $post_type_label = "old";

        if (!$is_future_post && $old_logged < $limit_old) {
            // This is an old post and we still need old posts
            $is_target = true;
            $post_type_label = "old";
            debug_cron_log(
                "Targeting OLD post: $post_url (posted before subscription)",
            );
        } elseif ($is_future_post && $new_logged < $limit_new) {
            // This is a future/new post and we still need new posts
            $is_target = true;
            $post_type_label = "new";
            debug_cron_log(
                "Targeting NEW/FUTURE post: $post_url (posted after subscription)",
            );
        } elseif (!$is_future_post && $old_logged >= $limit_old) {
            debug_cron_log(
                "Old post limit reached ($old_logged/$limit_old). Skipping old post: $post_url",
            );
        } elseif ($is_future_post && $new_logged >= $limit_new) {
            debug_cron_log(
                "New post limit reached ($new_logged/$limit_new). Skipping new post: $post_url",
            );
        }

        if (!$is_target) {
            continue;
        }

        $qty = rand(
            (int) $sub["subscriptions_min"],
            (int) $sub["subscriptions_max"],
        );
        $target_sid = (int) $sub["target_service_id"];

        $svcStm = $conn->prepare(
            "SELECT service_id, service_name, service_price, service_min, service_max, service_api, api_servicetype FROM services WHERE service_id = :id",
        );
        $svcStm->execute(["id" => $sub["service_id"]]);
        $svcInfo = $svcStm->fetch();

        if (!$svcInfo) {
            debug_cron_log(
                "Service info not found for ID " . $sub["service_id"],
            );
            continue;
        }

        // Calculate charge: (service_price / 1000) * quantity
        // Retrieve custom client price if it exists, otherwise fall back to default service price
        $priceStmt = $conn->prepare("SELECT service_price FROM clients_price WHERE service_id = :s_id AND client_id = :c_id");
        $priceStmt->execute(["s_id" => $sub["service_id"], "c_id" => $sub["client_id"]]);
        $customPrice = $priceStmt->fetchColumn();

        $service_price_per_1000 = ($customPrice !== false && is_numeric($customPrice)) ? (float)$customPrice : (float)$svcInfo["service_price"];
        $charge = ($service_price_per_1000 / 1000) * $qty;

        // Apply User Level System Discount if active
        $levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
        $levelModuleQuery->execute();
        $levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);
        if ($levelModule && (int)$levelModule["status"] === 2) {
            $clientSpentQuery = $conn->prepare("SELECT spent FROM clients WHERE client_id = :cid LIMIT 1");
            $clientSpentQuery->execute(["cid" => $sub["client_id"]]);
            $clientSpent = (float)$clientSpentQuery->fetchColumn();

            $levelStmt = $conn->prepare("SELECT discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
            $levelStmt->execute(["spent" => $clientSpent]);
            $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
            if ($userLevel && (float)$userLevel["discount_percent"] > 0) {
                $charge = $charge * (1 - ((float)$userLevel["discount_percent"] / 100));
            }
        }

        // Ensure minimum charge of 0.01 to prevent zero-charge orders
        if ($charge < 0.01) {
            $charge = 0.01;
            debug_cron_log(
                "Charge floored to 0.01 for order (price_per_1000=$service_price_per_1000, qty=$qty)",
            );
        }

        if ($sub["balance"] < $charge) {
            debug_cron_log(
                "Insufficient balance for User " . $sub["client_id"],
            );
            continue;
        }

        try {
            $conn->beginTransaction();

            // Re-fetch balance inside transaction to prevent race conditions
            $balStmt = $conn->prepare(
                "SELECT balance, spent FROM clients WHERE client_id = :cid FOR UPDATE",
            );
            $balStmt->execute(["cid" => $sub["client_id"]]);
            $freshBal = $balStmt->fetch(PDO::FETCH_ASSOC);
            if (!$freshBal || (float) $freshBal["balance"] < $charge) {
                $conn->rollBack();
                debug_cron_log(
                    "Insufficient balance (fresh check) for User " .
                        $sub["client_id"] .
                        ". Balance: " .
                        ($freshBal["balance"] ?? 0) .
                        ", Charge: $charge",
                );
                continue;
            }
            $updateClient->execute([
                "charge1" => $charge,
                "charge2" => $charge,
                "cid" => $sub["client_id"],
            ]);

            $currentTs = date("Y-m-d H:i:s");
            // Determine API provider info for child order fulfillment
            // Use the service's API provider (service_api) and API service ID (api_service = target_service_id)
            // Even for non-'Subscription reselling' types, the service may have an API provider configured
            // Child orders will be sent to this API provider with the post URL
            $child_api_id = (int) $sub["service_api"];
            $child_api_sid = (int) $sub["target_service_id"];

            if ($child_api_id < 1) {
                debug_cron_log(
                    "WARNING: No API provider configured for child order fulfillment. Service ID: " .
                        $sub["service_id"],
                );
            }

            $orderInsert->execute([
                "cid" => $sub["client_id"],
                "sid" => $sub["service_id"],
                "qty" => $qty,
                "charge" => $charge,
                "url" => $post_url,
                "created_at" => $currentTs,
                "checked_at" => $currentTs,
                "api_id" => $child_api_id,
                "api_sid" => $child_api_sid,
                "parent_id" => $sub["order_id"],
            ]);

            debug_cron_log(
                "CHILD ORDER: api_id=$child_api_id, api_sid=$child_api_sid, url=$post_url, qty=$qty, charge=$charge",
            );

            $logInsert->execute([
                "sub_id" => $sub["order_id"],
                "url" => $post_url,
                "post_type" => $post_type_label,
            ]);

            // Increment delivery counter
            $updateSubOld->execute(["oid" => $sub["order_id"]]);

            // Check if both old and new limits are reached using subscription_logs
            $completeCheckStmt = $conn->prepare("
                SELECT
                    SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) as old_done,
                    SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) as new_done
                FROM subscription_logs
                WHERE subscription_id = :sid
            ");
            $completeCheckStmt->execute(["sid" => $sub["order_id"]]);
            $completeCounts = $completeCheckStmt->fetch(PDO::FETCH_ASSOC);
            $old_done = (int) ($completeCounts["old_done"] ?? 0);
            $new_done = (int) ($completeCounts["new_done"] ?? 0);

            // Mark completed when BOTH old and new limits are satisfied,
            // OR when all available old posts have been delivered (profile has fewer than requested).
            // G2: when the profile genuinely has fewer old posts than the target,
            // there is nothing more to scrape — complete immediately even if
            // the new-post quota isn't met yet (new posts may never appear).
            $old_requirement_met =
                $old_done >= $limit_old ||
                ($total_old_available < $limit_old &&
                    $old_done >= $total_old_available);
            $new_requirement_met = $new_done >= $limit_new;
            $profile_exhausted =
                $total_old_available < $limit_old &&
                $old_done >= $total_old_available;
            if (
                $old_requirement_met &&
                ($new_requirement_met || $profile_exhausted)
            ) {
                $completeNowStmt = $conn->prepare(
                    "UPDATE orders SET subscriptions_status = 'completed', subscriptions_delivery = :delivery, last_check = NOW() WHERE order_id = :oid",
                );
                $completeNowStmt->execute([
                    "delivery" => $old_done + $new_done,
                    "oid" => $sub["order_id"],
                ]);
                $complete_reason =
                    $old_done >= $limit_old
                        ? "limits reached"
                        : "profile has only " .
                            $total_old_available .
                            " old posts";
                debug_cron_log(
                    "SUBSCRIPTION COMPLETED #{$sub["order_id"]} ($complete_reason): old={$old_done}/{$limit_old} new={$new_done}/{$limit_new}",
                );
            }

            $conn->commit();
            debug_cron_log(
                "Order created successfully for $post_url. Charge: $charge",
            );

            $sub["balance"] = (float) $freshBal["balance"] - $charge;
            $sub["spent"] = (float) $freshBal["spent"] + $charge;
            $processed_count++;
            $total_logged++;
            if ($post_type_label === "old") {
                $old_logged++;
            } else {
                $new_logged++;
            }
        } catch (Throwable $e) {
            $conn->rollBack();
            debug_cron_log("Error creating order: " . $e->getMessage());
        }
    }

    if ($processed_count === 0) {
        // Re-check from subscription_logs for accurate counts
        $finalCheckStmt = $conn->prepare("
            SELECT
                SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) as old_done,
                SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) as new_done
            FROM subscription_logs
            WHERE subscription_id = :sid
        ");
        $finalCheckStmt->execute(["sid" => $sub["order_id"]]);
        $finalCounts = $finalCheckStmt->fetch(PDO::FETCH_ASSOC);
        $final_old = (int) ($finalCounts["old_done"] ?? 0);
        $final_new = (int) ($finalCounts["new_done"] ?? 0);

        // If both old and new post limits are reached, force completion
        // Also complete if profile has fewer old posts than requested and all were delivered
        // G2: waive new requirement when profile is exhausted
        $final_old_met =
            $final_old >= $limit_old ||
            ($total_old_available < $limit_old &&
                $final_old >= $total_old_available);
        $final_new_met = $final_new >= $limit_new;
        $final_exhausted =
            $total_old_available < $limit_old &&
            $final_old >= $total_old_available;
        if ($final_old_met && ($final_new_met || $final_exhausted)) {
            $completeStmt = $conn->prepare(
                "UPDATE orders SET subscriptions_status = 'completed', subscriptions_delivery = :delivery, last_check = NOW() WHERE order_id = :oid",
            );
            $completeStmt->execute([
                "delivery" => $final_old + $final_new,
                "oid" => $sub["order_id"],
            ]);
            $complete_reason =
                $final_old >= $limit_old
                    ? "limits reached"
                    : "profile has only " . $total_old_available . " old posts";
            debug_cron_log(
                "Auto-completed subscription $subId ($complete_reason): old=$final_old/$limit_old, new=$final_new/$limit_new",
            );
        } else {
            // Also update subscriptions_delivery from actual log counts for consistency
            $deliveryFix = $conn->prepare(
                "UPDATE orders SET subscriptions_delivery = :delivery, last_check = NOW() WHERE order_id = :oid",
            );
            $deliveryFix->execute([
                "delivery" => $final_old + $final_new,
                "oid" => $sub["order_id"],
            ]);
            debug_cron_log(
                "Subscription $subId still active (old: $final_old/$limit_old, new: $final_new/$limit_new). Delivered set to " .
                    ($final_old + $final_new),
            );
        }
    }

    // AdsPower API calls are naturally spaced by the processing time of each subscription
    // (~5-15s per sub). No artificial sleep needed; the Python rate limiter handles edge cases.
}

Logger::cron("Local auto orders completed");
