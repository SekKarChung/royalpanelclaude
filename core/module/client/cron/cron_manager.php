<?php
/**
 * RoyalPanel Unified Cron Manager
 * Runs all cron jobs with proper intervals, logging, and health monitoring.
 *
 * Usage: php cron_manager.php (command line only)
 * Job health: php tools/cron_health.php
 */

$isCli = PHP_SAPI === "cli" || PHP_SAPI === "phpdbg";
// Command line only. The old web status page had no authentication.
if (!$isCli) {
    http_response_code(404);
    exit;
}

// --- CONFIG ---
$BASE_URL = null; // Auto-detected below
$CRON_DIR = __DIR__;
$PROJECT_ROOT = realpath($CRON_DIR . "/../../../../");
require_once $PROJECT_ROOT . '/core/lib/cron_runtime.php';
$CRON_RUNTIME_DIR = cronRuntimeDirectory($PROJECT_ROOT);

// Load the runtime configuration.
$configPath = $PROJECT_ROOT . "/int/config.php";
if (!is_file($configPath)) {
    die("Config not found at: $configPath\n");
}
$mainConfig = require $configPath;

// Auto-detect base URL from config or request
if (!empty($mainConfig["site_url"] ?? "")) {
    $BASE_URL = rtrim($mainConfig["site_url"], "/");
} elseif (!empty($_SERVER["HTTP_HOST"])) {
    $protocol =
        !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"
            ? "https"
            : "http";
    $BASE_URL = "$protocol://" . $_SERVER["HTTP_HOST"];
} else {
    $BASE_URL = "http://127.0.0.1:8005";
}

// Define all cron jobs with their intervals (in seconds)
$cronSchedule = require $PROJECT_ROOT . '/core/lib/cron_schedule.php';
$CRON_JOBS = $cronSchedule['jobs'];

$LOG_FILE = $PROJECT_ROOT . "/logs/cron_manager.log";
$STATE_FILE = $CRON_RUNTIME_DIR . "/.cron_manager_state.json";

// --- LOGGING ---
function cm_log(string $msg): void
{
    global $LOG_FILE, $isCli;
    $line = date("Y-m-d H:i:s") . " - [CRON_MGR] $msg" . PHP_EOL;
    file_put_contents($LOG_FILE, $line, FILE_APPEND | LOCK_EX);
    if ($isCli) {
        echo $line;
    }
    // Also log via centralized Logger
    if (class_exists("Logger", false)) {
        Logger::cron($msg);
    }
}

// --- STATE MANAGEMENT ---
function load_state(): array
{
    global $STATE_FILE;
    if (is_file($STATE_FILE)) {
        $data = @file_get_contents($STATE_FILE);
        if ($data) {
            $decoded = @json_decode($data, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }
    return [];
}

function save_state(array $state): void
{
    global $STATE_FILE;
    $tmp = $STATE_FILE . ".tmp";
    $json = json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    if (file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)) throw new RuntimeException('Could not write complete cron state');
    if (!rename($tmp, $STATE_FILE)) throw new RuntimeException('Could not replace cron state');
}

// --- CRON EXECUTION ---
/**
 * Active, installed child panels. Each one gets its own run of every job that
 * is not scoped to the main panel. The list is refreshed at most once a minute.
 */
function cm_child_panels(array $mainDb): array
{
    static $cache = ["at" => 0, "ids" => []];
    if (time() - $cache["at"] < 60) {
        return $cache["ids"];
    }
    try {
        require_once __DIR__ . "/../../../lib/tenant.php";
        $pdo = royalpanelTenantMainConnection($mainDb);
        $ids = $pdo->query("SELECT id FROM child_panels WHERE panel_status = 'active' AND panel_db_name IS NOT NULL ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $cache = ["at" => time(), "ids" => array_map("intval", $ids)];
    } catch (Throwable $e) {
        // Keep serving the last known list; the main panel's jobs must not stop.
        $cache["at"] = time();
        cm_log("[WARN] Could not list child panels: " . $e->getMessage());
    }
    return $cache["ids"];
}

/** Environment for one child panel's job run: its id and its own lock directory. */
function cm_child_env(int $panelId, string $runtimeDir): ?array
{
    $dir = $runtimeDir . "/child_panels/" . $panelId;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return null;
    }
    return array_merge(getenv(), [
        "ROYALPANEL_TENANT_ID" => (string) $panelId,
        "CRON_RUNTIME_DIR" => $dir,
    ]);
}

function call_cron(string $file, int $timeout = 120, ?array $env = null): array
{
    global $CRON_DIR;

    $filePath = $CRON_DIR . "/" . $file;
    if (!is_file($filePath)) {
        return [
            "success" => false,
            "status" => 404,
            "duration" => 0,
            "response" => "File not found: $filePath",
        ];
    }

    $start = microtime(true);

    // Each CLI job loads config, which supplies its own CLI authorization.
    // An argument array bypasses the shell and avoids writing secrets to disk.
    $cmd = [PHP_BINARY, $filePath];

    // Use proc_open to capture exit code (shell_exec cannot).
    // Windows proc_open pipes ignore stream_set_blocking(), so redirect stdout/stderr
    // to temp files and poll proc_get_status(): this enforces the deadline and can
    // never deadlock on a full pipe (S-CRON-03).
    $stdoutFile = tempnam(sys_get_temp_dir(), "cronmgr_out_");
    $stderrFile = tempnam(sys_get_temp_dir(), "cronmgr_err_");
    $descriptorspec = [
        0 => ["pipe", "r"], // stdin
        1 => ["file", $stdoutFile, "w"], // stdout
        2 => ["file", $stderrFile, "w"], // stderr
    ];

    $process = proc_open($cmd, $descriptorspec, $pipes, null, $env);
    $stdout = "";
    $stderr = "";
    $exitCode = -1;

    if (is_resource($process)) {
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $running = true;
        $observedExitCode = null;
        while ($running && microtime(true) < $deadline) {
            usleep(100000);
            $processStatus = proc_get_status($process);
            $running = $processStatus["running"];
            if (!$running) $observedExitCode = $processStatus["exitcode"];
        }
        if ($running) {
            @proc_terminate($process, 9);
            for ($i = 0; $i < 20 && proc_get_status($process)["running"]; $i++) {
                usleep(100000);
            }
            @proc_close($process);
            @unlink($stdoutFile);
            @unlink($stderrFile);
            return [
                "success" => false,
                "status" => 500,
                "duration" => round(microtime(true) - $start, 3),
                "response" => "Timed out after {$timeout}s (killed)",
            ];
        }
        $closedExitCode = proc_close($process);
        // PHP 8.2 may return -1 after proc_get_status has reaped the child.
        $exitCode = $observedExitCode !== null && $observedExitCode >= 0 ? $observedExitCode : $closedExitCode;
        $stdout = (string) @file_get_contents($stdoutFile);
        $stderr = (string) @file_get_contents($stderrFile);
        @unlink($stdoutFile);
        @unlink($stderrFile);
    } else {
        @unlink($stdoutFile);
        @unlink($stderrFile);
        return [
            "success" => false,
            "status" => 500,
            "duration" => round(microtime(true) - $start, 3),
            "response" => "Failed to start process",
        ];
    }


    $duration = round(microtime(true) - $start, 3);
    $output = trim($stdout);

    // Try to parse structured JSON result from stdout
    $jsonResult = null;
    if (strlen($output) > 0) {
        $decoded = @json_decode($output, true);
        if (is_array($decoded) && isset($decoded["status"])) {
            $jsonResult = $decoded;
        }
    }

    // Determine success: prefer exit code and structured JSON over string scanning
    $isSuccess = false;
    $status = 500;
    $responseText = substr($output, 0, 500);

    if ($jsonResult !== null) {
        // Structured status cannot override an unsuccessful process exit.
        $isSuccess = ($exitCode === 0 && $jsonResult["status"] === "ok");
        $status = $isSuccess ? 200 : 500;
        $responseText = substr(json_encode($jsonResult), 0, 500);
    } elseif ($exitCode === 0 && strlen($output) > 0) {
        // Non-JSON but clean exit: verify the output does not actually report a failure.
        $isSuccess = !preg_match(
            '/(Unauthorized access|Config (missing|invalid)|DB (error|connect failed)|SMMApi missing|Fatal error|Uncaught)/i',
            $output . "\n" . $stderr,
        );
        $status = $isSuccess ? 200 : 500;
    } elseif ($exitCode !== 0) {
        // Non-zero exit code: definite failure
        $isSuccess = false;
        $status = 500;
        $responseText = substr($stderr ?: $stdout, 0, 500);
    } else {
        // Zero exit but empty output (e.g., job skipped, lock held)
        // Treat as success — the job may have legitimately had nothing to do
        $isSuccess = true;
        $status = 200;
        $responseText = $stdout ? substr($stdout, 0, 500) : "(no output)";
    }

    return [
        "success" => $isSuccess,
        "status" => $status,
        "duration" => $duration,
        "response" => $responseText,
    ];
}

// The test harness imports the scheduler functions without starting the loop.
if (PHP_SAPI === 'cli' && defined('CRON_MANAGER_TESTING') && CRON_MANAGER_TESTING === true) return;

// --- CLI MODE: Continuous Runner ---
if ($isCli) {
    cm_log("=== RoyalPanel Cron Manager Started ===");
    cm_log("Base URL: $BASE_URL");
    cm_log("Running " . count($CRON_JOBS) . " cron jobs");
    cm_log("Press Ctrl+C to stop");
    cm_log("");

    // ── Self-overlap prevention ──
    // If another cron_manager.php instance is already running, exit immediately.
    // Uses the reusable CronLock helper with stale-takeover.
    require_once __DIR__ . "/cron_lock.php";
    $managerLock = new CronLock("cron_manager");
    if (!$managerLock->acquire()) {
        cm_log(
            "[WARN] Another cron_manager instance is already running. Exiting.",
        );
        exit(0);
    }
    // Lock auto-releases on script exit via CronLock::__destruct()

    $state = load_state();
    $loopCount = 0;

    while (true) {
        try {
            $loopCount++;
            $now = time();
            $ranAny = false;

            foreach ($CRON_JOBS as $job) {
                $name = $job["name"];
                $file = $job["file"];
                $interval = $job["interval"];
                $key = $file;

                $lastRun = $state[$key]["last_run"] ?? 0;
                $nextRun = $lastRun + $interval;

                if ($now >= $nextRun) {
                    cm_log("[RUN] $name (every {$interval}s)");

                    $startedAt = time();
                    $result = call_cron($file, $job['timeout'] ?? $cronSchedule['timeout']);

                    $state[$key] = [
                        "last_run" => $startedAt,
                        "last_finished" => time(),
                        "last_status" => $result["status"],
                        "last_success" => $result["success"],
                        "last_duration" => $result["duration"],
                        "last_response" => $result["response"],
                        "run_count" => ($state[$key]["run_count"] ?? 0) + 1,
                    ];

                    if ($result["success"]) {
                        cm_log(
                            "[OK]  $name - {$result["duration"]}s - HTTP {$result["status"]}",
                        );
                        // Reset consecutive failure count on success
                        $state[$key]["consecutive_failures"] = 0;
                    } else {
                        cm_log(
                            "[ERR] $name - {$result["duration"]}s - HTTP {$result["status"]} - " .
                                $result["response"],
                        );
                        // Track consecutive failures for alerting
                        $consecutiveFailures = ($state[$key]["consecutive_failures"] ?? 0) + 1;
                        $state[$key]["consecutive_failures"] = $consecutiveFailures;
                        $lastAlertTime = $state[$key]["last_alert_time"] ?? 0;

                        // Alert on ≥3 consecutive failures, rate-limited to once per hour per job
                        if ($consecutiveFailures >= 3 && ($now - $lastAlertTime) >= 3600) {
                            $state[$key]["last_alert_time"] = $now;
                            $alertMsg = "Cron job '{$name}' has failed {$consecutiveFailures} consecutive times. Last response: " . substr($result["response"], 0, 200);
                            cm_log("[ALERT] {$alertMsg}");
                            if (class_exists("Logger")) {
                                Logger::error(
                                    "Cron job consecutive failure alert",
                                    [
                                        "job" => $name,
                                        "file" => $file,
                                        "consecutive_failures" => $consecutiveFailures,
                                        "last_response" => $result["response"],
                                        "duration" => $result["duration"],
                                    ],
                                    "cron",
                                );
                            }
                        }
                    }

                    // Run the same job for every active child panel. Failures are
                    // kept in the job's state (panel id => last failure) so health
                    // checks see them; a panel's entry clears when it succeeds.
                    $childFailures = [];
                    if (($job["scope"] ?? "all") !== "main") {
                        foreach (cm_child_panels($mainConfig["db"]) as $childPanelId) {
                            $childEnv = cm_child_env($childPanelId, $CRON_RUNTIME_DIR);
                            if ($childEnv === null) {
                                cm_log("[ERR] $name (child panel #$childPanelId) - cannot create runtime directory");
                                $childFailures[(string) $childPanelId] = ["at" => time(), "response" => "cannot create runtime directory"];
                                continue;
                            }
                            $childResult = call_cron($file, $job['timeout'] ?? $cronSchedule['timeout'], $childEnv);
                            if (!$childResult["success"]) {
                                cm_log(
                                    "[ERR] $name (child panel #$childPanelId) - {$childResult["duration"]}s - " .
                                        $childResult["response"],
                                );
                                $childFailures[(string) $childPanelId] = ["at" => time(), "response" => substr((string) $childResult["response"], 0, 200)];
                            }
                        }
                    }
                    $state[$key]["child_failures"] = $childFailures;

                    save_state($state);
                    $ranAny = true;

                    // Small delay between cron jobs to not overwhelm the server
                    sleep($cronSchedule['job_delay']);
                }
            }

            if (!$ranAny) {
                // Nothing to run, sleep until next check
                sleep(10);
            }

            // Periodic heartbeat every 60 loops (~10 minutes)
            if ($loopCount % 60 === 0) {
                cm_log("[HEARTBEAT] Manager alive. Loop #$loopCount");
            }
        } catch (Throwable $e) {
            cm_log("[FATAL] Loop exception: " . $e->getMessage());
            // Brief pause before retrying to avoid tight crash-loop
            sleep(30);
        }
    }
}
