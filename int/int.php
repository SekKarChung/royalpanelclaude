<?php

// --- Reverse-proxy trust: only accept proxy headers from trusted sources ---
function royalpanel_is_trusted_proxy(): bool {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $remoteAddr = $_SERVER["REMOTE_ADDR"] ?? "";
    if ($remoteAddr === "") {
        return $cache = false;
    }
    $trusted = getenv("TRUSTED_PROXIES");
    if ($trusted === false || $trusted === "") {
        return $cache = false; // explicit opt-in only
    }
    foreach (explode(",", $trusted) as $cidr) {
        $cidr = trim($cidr);
        if ($cidr === "") continue;
        if (strpos($cidr, "/") === false) {
            if ($remoteAddr === $cidr) return $cache = true;
            continue;
        }
        [$subnet, $bits] = explode("/", $cidr);
        $bits = (int) $bits;
        $remoteLong = ip2long($remoteAddr);
        $subnetLong = ip2long($subnet);
        if ($bits > 0 && $bits <= 32 && $remoteLong !== false && $subnetLong !== false) {
            $mask = -1 << (32 - $bits);
            if (($remoteLong & $mask) === ($subnetLong & $mask)) {
                return $cache = true;
            }
        }
    }
    return $cache = false;
}

// Determine HTTPS only from trusted sources
$isTrustedProxy = royalpanel_is_trusted_proxy();
$isHttps = (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] === "on") ||
           ($isTrustedProxy && isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");

function royalpanel_setcookie(string $name, string $value, int $expiry = 0): void {
    global $isHttps;
    if (PHP_VERSION_ID >= 70300) {
        setcookie($name, $value, [
            'expires' => $expiry,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict'
        ]);
    } else {
        $secureFlag = $isHttps ? "; Secure" : "";
        setcookie($name, $value, $expiry, '/; HttpOnly; SameSite=Strict' . $secureFlag, '', false, true);
    }
}

function royalpanel_get_client_ip(): string {
    if (royalpanel_is_trusted_proxy()) {
        if (!empty($_SERVER["HTTP_CF_CONNECTING_IP"])
            && filter_var($_SERVER["HTTP_CF_CONNECTING_IP"], FILTER_VALIDATE_IP) !== false) {
            return $_SERVER["HTTP_CF_CONNECTING_IP"];
        }
        if (!empty($_SERVER["HTTP_X_FORWARDED_FOR"])) {
            $ips = array_values(array_filter(array_map("trim", explode(",", $_SERVER["HTTP_X_FORWARDED_FOR"]))));
            // right-most address is the one appended by our proxy
            $candidate = $ips ? end($ips) : "";
            if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }
        if (!empty($_SERVER["HTTP_X_REAL_IP"])
            && filter_var($_SERVER["HTTP_X_REAL_IP"], FILTER_VALIDATE_IP) !== false) {
            return $_SERVER["HTTP_X_REAL_IP"];
        }
    }
    return $_SERVER["REMOTE_ADDR"] ?? "unknown";
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        "lifetime" => 10800, // 3 hours
        "path" => "/",
        "domain" => "",
        "secure" => $isHttps,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

// Implement session timeout mechanism (3 hours of inactivity)
if (
    isset($_SESSION["LAST_ACTIVITY"]) &&
    time() - $_SESSION["LAST_ACTIVITY"] > 10800
) {
    // last request was more than 3 hours ago
    session_unset();
    session_destroy();

    // Clear cookies to prevent auto-login via "Remember Me"
    if (isset($_COOKIE["u_id"])) {
        royalpanel_setcookie("u_id", "", time() - 3600);
        unset($_COOKIE["u_id"]);
    }
    if (isset($_COOKIE["u_remember"])) {
        royalpanel_setcookie("u_remember", "", time() - 3600);
        unset($_COOKIE["u_remember"]);
    }
    if (isset($_COOKIE["u_password"])) {
        royalpanel_setcookie("u_password", "", time() - 3600);
        unset($_COOKIE["u_password"]);
    }
    if (isset($_COOKIE["u_login"])) {
        royalpanel_setcookie("u_login", "", time() - 3600);
        unset($_COOKIE["u_login"]);
    }
}
$_SESSION["LAST_ACTIVITY"] = time();

// --- Global CSRF token initialization ---
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

ob_start();

// --- Security Response Headers ---
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

foreach (glob(__DIR__ . "/include/*.php") as $include) {
    require $include;
}

$config = require __DIR__ . "/config.php";

// ------------------------------------------------------------------
// Initialize Centralized Logger & apply debug config
// ------------------------------------------------------------------
$debugConfig = $config["debug"] ?? [];
Logger::init($debugConfig);

error_reporting(E_ALL);
$displayErrors = (bool) ($debugConfig["display_errors"] ?? false);
ini_set("display_errors", $displayErrors ? "1" : "0");
ini_set("display_startup_errors", $displayErrors ? "1" : "0");
ini_set("log_errors", "1");

// Still log errors to file as a fallback
ini_set("log_errors", 1);
ini_set("error_log", __DIR__ . "/../logs/php_errors.log");

// ------------------------------------------------------------------
// Database connection with query logging wrapper
// ------------------------------------------------------------------
require_once __DIR__ . "/../core/lib/Database.php";

try {
    $conn = new LoggedPDO(
        "mysql:host=" .
            $config["db"]["host"] .
            ";dbname=" .
            $config["db"]["name"] .
            ";charset=" .
            $config["db"]["charset"],
        $config["db"]["user"],
        $config["db"]["pass"],
    );
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Exception $e) {
    Logger::error(
        "Database connection failed",
        ["error" => $e->getMessage()],
        "db",
    );
    http_response_code(500);
    die(
        "Database connection failed: " .
        (($debugConfig["display_errors"] ?? false)
            ? $e->getMessage()
            : "Please check your database configuration")
    );
}

// Keep SQL NOW() aligned with the configured business timezone.
$conn->exec("SET time_zone = '" . date('P') . "'");

if (
    !isset($_SESSION["neira_userlogin"]) &&
    isset($_COOKIE["u_id"], $_COOKIE["u_remember"], $_COOKIE["u_login"])
):
    // SECURITY: validate the remember token against its SHA-256 hash stored server-side.
    // The comparison below is constant-time (hash_equals) and the token must be unexpired.
    $rememberId = (int) $_COOKIE["u_id"];
    $row = $conn->prepare(
        "SELECT * FROM clients
          WHERE client_id = :id AND client_type != 1"
    );
    $row->execute(["id" => $rememberId]);
    $row = $row->fetch(PDO::FETCH_ASSOC);
    if (
        $row &&
        !empty($row["remember_token_hash"]) &&
        !empty($row["remember_token_expires"]) &&
        hash_equals(
            (string) $row["remember_token_hash"],
            hash("sha256", (string) $_COOKIE["u_remember"])
        ) &&
        strtotime((string) $row["remember_token_expires"]) > time()
    ) {
        $access = json_decode($row["access"] ?? "[]", true);
        // Administrators must always sign in explicitly (OTP / admin session flags).
        if (empty($access["admin_access"])) {
            session_regenerate_id(true);
            $_SESSION["neira_userlogin"] = 1;
            $_SESSION["neira_userid"] = $row["client_id"];
            $_SESSION["auth_version"] = (int) $row["auth_version"];
        }
    }
endif;

$settings = $conn->prepare("SELECT * FROM settings WHERE id=:id");
$settings->execute(["id" => 1]);
$settings = $settings->fetch(PDO::FETCH_ASSOC);

if (isset($_GET["preview_theme"])) {
    // SECURITY: Validate theme against database to prevent path traversal
    $requestedTheme = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET["preview_theme"]);
    $themeCheck = $conn->prepare("SELECT COUNT(*) FROM themes WHERE theme_dirname = :t");
    $themeCheck->execute(["t" => $requestedTheme]);
    if ((int)$themeCheck->fetchColumn() > 0) {
        $settings["site_theme"] = $requestedTheme;
    }
} elseif (isset($_SESSION["theme"])) {
    $sessionTheme = preg_replace('/[^a-zA-Z0-9_-]/', '', $_SESSION["theme"]);
    $themeCheck = $conn->prepare("SELECT COUNT(*) FROM themes WHERE theme_dirname = :t");
    $themeCheck->execute(["t" => $sessionTheme]);
    if ((int)$themeCheck->fetchColumn() > 0) {
        $settings["site_theme"] = $sessionTheme;
    }
}

define("THEME", $settings["site_theme"]);

$twigCacheDir = __DIR__ . "/../core/temp/cache";
if (!is_dir($twigCacheDir)) {
    @mkdir($twigCacheDir, 0775, true);
}
$twigCache = false;
if (is_dir($twigCacheDir) && is_writable($twigCacheDir)) {
    $twigCache = $twigCacheDir;
} else {
    Logger::error("Twig cache directory is not writable; falling back to no-cache", ["dir" => $twigCacheDir], "app");
}
$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . "/../core/temp/client/" . THEME);
$twig = new \Twig\Environment($loader, [
    "debug" => false,
    "cache" => $twigCache,
    "auto_reload" => true,
]);
if (!isset($twig->getExtensions()["Twig\Extension\DebugExtension"])) {
    $twig->addExtension(new \Twig\Extension\DebugExtension());
}

// Decoration Settings
try {
    $decorationSettings = $conn
        ->query("SELECT * FROM decoration WHERE id=1")
        ->fetch(PDO::FETCH_ASSOC);
    if ($decorationSettings) {
        // Ensure is_active is an integer to avoid Twig/JS falsy issues with "0"
        $decorationSettings["is_active"] =
            (int) $decorationSettings["is_active"];
        $twig->addGlobal("decoration", $decorationSettings);
    }
} catch (Exception $e) {
    // Ignore if table doesn't exist yet
}

// Guard against undefined session keys and missing user record
if (!isset($_SESSION["neira_userid"]) || !isset($_SESSION["neira_userlogin"])) {
    $user = false;
} else {
    $user = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
    $user->execute(["id" => $_SESSION["neira_userid"]]);
    $user = $user->fetch(PDO::FETCH_ASSOC);
    if ($user !== false && ((int) $user['client_type'] === 1
        || (int) ($_SESSION['auth_version'] ?? 0) < 1
        || (int) ($_SESSION['auth_version'] ?? 0) !== (int) ($user['auth_version'] ?? 0))) {
        unset($_SESSION['neira_userid'], $_SESSION['neira_userlogin'], $_SESSION['neira_adminlogin'], $_SESSION['otp_verified'], $_SESSION['admin_impersonation']);
        $user = false;
    }
    if ($user !== false) {
        $user["auth"] = $_SESSION["neira_userlogin"];
        $user["access"] = json_decode($user["access"] ?? "[]", true);
    }
}

// Admins should never be forced through frontend mail/sms verification
if ($user !== false && !empty($user["access"]["admin_access"])) {
    $user["mail_verify"] = 2;
    $user["sms_verify"] = 2;
}

// IP-Based Token-bucket rate limiting (Skipped for logged-in Administrators)
$isAdmin = ($user !== false && !empty($user["access"]["admin_access"]));
$clientIp = royalpanel_get_client_ip();
$driver = getenv('RATE_LIMIT_DRIVER') ?: ($config['rate_limit_driver'] ?? 'database');

$rateLimitPath = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$rateLimitSegment = strtolower((string) strtok($rateLimitPath, '/'));
$rateLimitExempt = in_array($rateLimitSegment, ['payment', 'toyyib', 'billplz', 'senangpay', 'curlec', 'fiuu'], true);
$rateLimitBurst = $rateLimitSegment === 'api' ? 600 : 60;
if (!$isAdmin && !$rateLimitExempt && $clientIp !== "unknown" && $driver !== 'none' && $driver !== 'proxy') {
    if ($driver === 'redis' && class_exists('Redis')) {
        try {
            $redis = new Redis();
            $redis->connect('127.0.0.1', 6379, 0.5); // 0.5s timeout
            $key = "rate_limit:" . $clientIp;
            $current = $redis->get($key);
            if ($current === false) {
                $redis->set($key, 1, 60); // TTL 60s
            } else {
                $newCount = (int)$current + 1;
                if ($newCount > $rateLimitBurst) {
                    @file_put_contents(__DIR__ . "/../logs/rate_limit_debug.log", date('[Y-m-d H:i:s]') . " RATE-LIMIT (REDIS): BLOCKED ip={$clientIp} count={$newCount}\n", FILE_APPEND);
                    http_response_code(429);
                    die("Too many requests. Please slow down.");
                }
                $redis->incr($key);
            }
        } catch (Exception $e) {
            // Fail silently on Redis connection issues
        }
    } else {
        // Fallback to database
        if (!empty($conn)) {
            try {
                $checkLimit = $conn->prepare("
                    SELECT request_count, TIMESTAMPDIFF(SECOND, last_request, NOW()) as secs
                    FROM rate_limits
                    WHERE ip_address = :ip
                ");
                $checkLimit->execute(["ip" => $clientIp]);
                $rl = $checkLimit->fetch(PDO::FETCH_ASSOC);

                if ($rl) {
                    $secs = max(0, (int)$rl["secs"]);
                    $newCount = max(0, (int)$rl["request_count"] - ($secs * 2)); // Regenerate 2 tokens/sec
                    $newCount += 1;

                    if ($newCount > $rateLimitBurst) { // Burst capacity: 60 (600 for /api)
                        @file_put_contents(__DIR__ . "/../logs/rate_limit_debug.log", date('[Y-m-d H:i:s]') . " RATE-LIMIT (DB): BLOCKED ip={$clientIp} count={$newCount}\n", FILE_APPEND);
                        http_response_code(429);
                        die("Too many requests. Please slow down.");
                    }

                    $updLimit = $conn->prepare("UPDATE rate_limits SET request_count = :cnt, last_request = NOW() WHERE ip_address = :ip");
                    $updLimit->execute(["cnt" => $newCount, "ip" => $clientIp]);
                } else {
                    $insLimit = $conn->prepare("INSERT INTO rate_limits (ip_address, request_count) VALUES (:ip, 1)");
                    $insLimit->execute(["ip" => $clientIp]);
                    @file_put_contents(__DIR__ . "/../logs/rate_limit_debug.log", date('[Y-m-d H:i:s]') . " RATE-LIMIT (DB): FIRST request from ip={$clientIp}\n", FILE_APPEND);
                }
            } catch (Exception $e) {
                // Fail silently on database failure
            }
        }
    }
}

// Business timestamps use the configured application timezone.
if ($user !== false) {
    $user["u_balance"] = $user["balance"] ?? 0;
}

$currency = [];

$selectedCurrencyId = filter_var($_SESSION["curid"] ?? null, FILTER_VALIDATE_INT);
$currencyStmt = $conn->prepare("SELECT * FROM currency WHERE id=:id AND status='1' AND nouse='2' AND value>0 LIMIT 1");
if ($selectedCurrencyId) {
    $currencyStmt->execute(["id" => $selectedCurrencyId]);
    $currency = $currencyStmt->fetch(PDO::FETCH_ASSOC);
}
if (empty($currency)) {
    unset($_SESSION["curid"]);
    $currencyStmt->execute(["id" => (int) $settings["site_currency"]]);
    $currency = $currencyStmt->fetch(PDO::FETCH_ASSOC);
}
if (empty($currency)) {
    $currency = $conn->query("SELECT * FROM currency WHERE status='1' AND nouse='2' AND value>0 ORDER BY CASE WHEN `default`='1' THEN 0 ELSE 1 END, id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}
if (empty($currency)) {
    $currency = ['id'=>0, 'name'=>'USD', 'symbol'=>'$', 'value'=>1.0, 'inverse_value'=>1.0];
}

$currencies = $conn->prepare(
    'SELECT * FROM currency WHERE status=:status AND nouse=\'2\' AND value>0 ORDER BY CASE WHEN id=' . (int)$settings["site_currency"] . ' THEN 0 ELSE 1 END, sort_order ASC, name ASC',
);
$currencies->execute([
    "status" => 1,
]);
$currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);

foreach (glob(__DIR__ . "/scriptFunc/*.php") as $helper) {
    require $helper;
}

if ($user !== false) {
    $user["balance_display"] = balanceFormat(
        (float)($user["u_balance"] ?? 0) * (float)($currency["value"] ?? 1),
    );
}

foreach (glob(__DIR__ . "/classes/*.php") as $class) {
    require $class;
}

$timezones = require __DIR__ . "/../core/lib/timezones.php";
