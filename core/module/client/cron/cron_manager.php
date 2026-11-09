<?php
/**
 * RoyalPanel Unified Cron Manager
 * Runs all cron jobs with proper intervals, logging, and health monitoring.
 *
 * Usage (CLI): php cron_manager.php
 * Usage (Web):  Access via browser for status dashboard
 */

// Detect if running via CLI or web
$isCli = PHP_SAPI === "cli" || PHP_SAPI === "phpdbg";

// --- CONFIG ---
$BASE_URL = null; // Auto-detected below
$CRON_DIR = __DIR__;
$PROJECT_ROOT = realpath($CRON_DIR . "/../../../../");

// Load main config to get cron_secret_key
$configPath = $PROJECT_ROOT . "/int/config.php";
if (!is_file($configPath)) {
    die("Config not found at: $configPath\n");
}
$mainConfig = require $configPath;
$secretKey = $mainConfig["cron_secret_key"] ?? "";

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
$CRON_JOBS = [
    // High frequency - orders
    [
        "name" => "Scheduled Orders",
        "file" => "scheduled_orders.php",
        "interval" => 60,
        "priority" => 1,
    ],
    [
        "name" => "API Orders",
        "file" => "api_orders.php",
        "interval" => 60,
        "priority" => 2,
    ],
    [
        "name" => "Site Orders",
        "file" => "site_orders.php",
        "interval" => 60,
        "priority" => 3,
    ],
    [
        "name" => "Dripfeed",
        "file" => "dripfeed.php",
        "interval" => 60,
        "priority" => 4,
    ],

    // Subscriptions (the critical ones)
    [
        "name" => "Local Auto Orders",
        "file" => "local_auto_orders.php",
        "interval" => 120,
        "priority" => 5,
    ],
    [
        "name" => "Check Subs Status",
        "file" => "check_subs_status.php",
        "interval" => 300,
        "priority" => 6,
    ],
    [
        "name" => "Site Subscriptions",
        "file" => "site_subscriptions.php",
        "interval" => 300,
        "priority" => 7,
    ],
    [
        "name" => "API Subscriptions",
        "file" => "api_subscriptions.php",
        "interval" => 300,
        "priority" => 8,
    ],

    // Maintenance
    [
        "name" => "Refill",
        "file" => "refill.php",
        "interval" => 300,
        "priority" => 9,
    ],
    [
        "name" => "Cancel Orders",
        "file" => "cancelOrders_cron.php",
        "interval" => 300,
        "priority" => 10,
    ],
    [
        "name" => "Balance Alert",
        "file" => "balance_alert.php",
        "interval" => 600,
        "priority" => 11,
    ],
    [
        "name" => "Expire Payments",
        "file" => "expire_payments.php",
        "interval" => 1800,
        "priority" => 12,
    ],

    // Low frequency - sync
    [
        "name" => "Providers",
        "file" => "providers.php",
        "interval" => 1800,
        "priority" => 13,
    ],
    [
        "name" => "Sync",
        "file" => "sync.php",
        "interval" => 1800,
        "priority" => 14,
    ],
    [
        "name" => "Currency Update",
        "file" => "currency_update.php",
        "interval" => 3600,
        "priority" => 15,
    ],

    // Maintenance - log pruning
    [
        "name" => "Log Prune",
        "file" => "log_prune.php",
        "interval" => 86400, // Once per day
        "priority" => 20,
    ],
];

$LOG_FILE = $PROJECT_ROOT . "/logs/cron_manager.log";
$STATE_FILE = $PROJECT_ROOT . "/.cron_manager_state.json";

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
    file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT));
    rename($tmp, $STATE_FILE);
}

// --- CRON EXECUTION ---
function call_cron(string $file, int $timeout = 120): array
{
    global $CRON_DIR, $secretKey;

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

    // Use the PROJECT_ROOT/.cron_locks to avoid Windows long-path issues
    $injectDir = $CRON_DIR . "/../../../../.cron_locks";
    $injectDir = realpath($injectDir) ?: __DIR__ . "/../../../../.cron_locks";
    if (!is_dir($injectDir)) {
        @mkdir($injectDir, 0777, true);
    }
    $injectFile = $injectDir . "/cron_key_" . getmypid() . ".php";
    file_put_contents(
        $injectFile,
        "<?php \$_GET['key'] = '" . addslashes($secretKey) . "'; ?>",
    );

    $phpBinary = PHP_BINARY;
    $cmd =
        escapeshellarg($phpBinary) .
        " -d auto_prepend_file=" .
        escapeshellarg($injectFile) .
        " " .
        escapeshellarg($filePath);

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

    $process = proc_open($cmd, $descriptorspec, $pipes);
    $stdout = "";
    $stderr = "";
    $exitCode = -1;

    if (is_resource($process)) {
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $running = true;
        while ($running && microtime(true) < $deadline) {
            usleep(100000);
            $running = proc_get_status($process)["running"];
        }
        if ($running) {
            @proc_terminate($process, 9);
            for ($i = 0; $i < 20 && proc_get_status($process)["running"]; $i++) {
                usleep(100000);
            }
            @proc_close($process);
            @unlink($stdoutFile);
            @unlink($stderrFile);
            @unlink($injectFile);
            return [
                "success" => false,
                "status" => 500,
                "duration" => round(microtime(true) - $start, 3),
                "response" => "Timed out after {$timeout}s (killed)",
            ];
        }
        $exitCode = proc_close($process);
        $stdout = (string) @file_get_contents($stdoutFile);
        $stderr = (string) @file_get_contents($stderrFile);
        @unlink($stdoutFile);
        @unlink($stderrFile);
    } else {
        @unlink($stdoutFile);
        @unlink($stderrFile);
        @unlink($injectFile);
        return [
            "success" => false,
            "status" => 500,
            "duration" => round(microtime(true) - $start, 3),
            "response" => "Failed to start process",
        ];
    }

    @unlink($injectFile);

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
        // Structured JSON: trust the declared status
        $isSuccess = ($jsonResult["status"] === "ok");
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

                    $result = call_cron($file, 180);

                    $state[$key] = [
                        "last_run" => $now,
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

                    save_state($state);
                    $ranAny = true;

                    // Small delay between cron jobs to not overwhelm the server
                    sleep(2);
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

// --- WEB MODE: Status Dashboard ---
header("Content-Type: text/html; charset=utf-8");
$state = load_state();
$now = time();
?>
<!DOCTYPE html>
<html>
<head>
    <title>RoyalPanel Cron Manager</title>
    <meta http-equiv="refresh" content="30">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; margin: 40px; background: #f5f7fa; }
        h1 { color: #2d3748; margin-bottom: 8px; }
        .subtitle { color: #718096; margin-bottom: 24px; }
        table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border-radius: 8px; overflow: hidden; }
        th { background: #4a5568; color: white; padding: 12px 16px; text-align: left; font-weight: 600; }
        td { padding: 12px 16px; border-bottom: 1px solid #e2e8f0; }
        tr:hover { background: #f7fafc; }
        .status-ok { color: #38a169; font-weight: 600; }
        .status-warn { color: #d69e2e; font-weight: 600; }
        .status-err { color: #e53e3e; font-weight: 600; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .badge-ok { background: #c6f6d5; color: #22543d; }
        .badge-warn { background: #fefcbf; color: #744210; }
        .badge-err { background: #fed7d7; color: #742a2a; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .stat-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .stat-value { font-size: 32px; font-weight: 700; color: #2d3748; }
        .stat-label { color: #718096; font-size: 14px; margin-top: 4px; }
        .refresh-info { text-align: right; color: #a0aec0; font-size: 12px; margin-top: 16px; }
    </style>
</head>
<body>
    <h1>RoyalPanel Cron Manager</h1>
    <p class="subtitle">Auto-refreshes every 30 seconds</p>

    <div class="stats">
        <?php
        $totalJobs = count($CRON_JOBS);
        $healthyJobs = 0;
        $staleJobs = 0;
        $failedJobs = 0;
        foreach ($CRON_JOBS as $job) {
            $key = $job["file"];
            $s = $state[$key] ?? [];
            $lastRun = $s["last_run"] ?? 0;
            $isSuccess = !empty($s["last_success"]);
            $isStale = $lastRun > 0 && $now - $lastRun > $job["interval"] * 3;
            if ($isSuccess && !$isStale) {
                $healthyJobs++;
            } elseif ($isStale) {
                $staleJobs++;
            }
            if (!$isSuccess && $lastRun > 0) {
                $failedJobs++;
            }
        }
        ?>
        <div class="stat-card">
            <div class="stat-value" style="color:#38a169"><?= $healthyJobs ?></div>
            <div class="stat-label">Healthy Jobs</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="color:#d69e2e"><?= $staleJobs ?></div>
            <div class="stat-label">Stale Jobs</div>
        </div>
        <div class="stat-card">
            <div class="stat-value" style="color:#e53e3e"><?= $failedJobs ?></div>
            <div class="stat-label">Failed Jobs</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $totalJobs ?></div>
            <div class="stat-label">Total Jobs</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Job</th>
                <th>Interval</th>
                <th>Last Run</th>
                <th>Status</th>
                <th>Duration</th>
                <th>Runs</th>
                <th>Response</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($CRON_JOBS as $job): ?>
                <?php
                $key = $job["file"];
                $s = $state[$key] ?? [];
                $lastRun = $s["last_run"] ?? 0;
                $lastStatus = $s["last_status"] ?? "-";
                $lastSuccess = $s["last_success"] ?? false;
                $lastDuration = $s["last_duration"] ?? 0;
                $runCount = $s["run_count"] ?? 0;
                $lastResponse = $s["last_response"] ?? "-";

                if ($lastRun > 0) {
                    $ago = $now - $lastRun;
                    if ($ago < 60) {
                        $timeAgo = "{$ago}s ago";
                    } elseif ($ago < 3600) {
                        $timeAgo = floor($ago / 60) . "m ago";
                    } else {
                        $timeAgo = floor($ago / 3600) . "h ago";
                    }
                } else {
                    $timeAgo = "Never";
                }

                $isStale = $lastRun > 0 && $ago > $job["interval"] * 3;
                $statusClass =
                    $lastRun === 0
                        ? "status-warn"
                        : ($lastSuccess && !$isStale
                            ? "status-ok"
                            : ($isStale
                                ? "status-warn"
                                : "status-err"));
                $badgeClass =
                    $lastRun === 0
                        ? "badge-warn"
                        : ($lastSuccess && !$isStale
                            ? "badge-ok"
                            : ($isStale
                                ? "badge-warn"
                                : "badge-err"));
                $statusText =
                    $lastRun === 0
                        ? "Pending"
                        : ($lastSuccess && !$isStale
                            ? "OK"
                            : ($isStale
                                ? "Stale"
                                : "Failed"));

                $intervalText =
                    $job["interval"] < 60
                        ? "{$job["interval"]}s"
                        : ($job["interval"] < 3600
                            ? floor($job["interval"] / 60) . "m"
                            : floor($job["interval"] / 3600) . "h");
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars(
                        $job["name"],
                    ) ?></strong><br><small style="color:#a0aec0"><?= htmlspecialchars(
    $job["file"],
) ?></small></td>
                    <td><?= $intervalText ?></td>
                    <td><?= $timeAgo ?></td>
                    <td><span class="badge <?= $badgeClass ?>"><?= $statusText ?></span></td>
                    <td><?= $lastDuration ? "{$lastDuration}s" : "-" ?></td>
                    <td><?= $runCount ?></td>
                    <td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= htmlspecialchars(
                        $lastResponse,
                    ) ?>"><?= htmlspecialchars($lastResponse) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <p class="refresh-info">Last updated: <?= date(
        "Y-m-d H:i:s",
    ) ?> | Refreshes in 30s</p>
</body>
</html>
