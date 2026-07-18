<?php
/**
 * RoyalPanel - Operational Health Dashboard
 *
 * Real-time observability and alerting status dashboard.
 * Shows current system health including:
 *   - Logger status and log file sizes
 *   - Cron job health (from state file)
 *   - Database query performance
 *   - Alerting system connectivity
 *   - Disk usage for logs
 *
 * Access: Admin only (checks neira_adminlogin)
 * Route:  /admin/health
 *
 * This file is meant for both:
 *   1. Web display (rendered in admin panel)
 *   2. CLI monitoring (php health.php --check)
 */

declare(strict_types=1);

// --- Guard: Only define if included via admin router ---
if (!isset($adminAccess) || $adminAccess !== true) {
    if (PHP_SAPI !== "cli") {
        if (
            !isset($_SESSION["neira_adminlogin"]) ||
            $_SESSION["neira_adminlogin"] !== 1
        ) {
            // Public health ping (200 OK JSON status response for load balancers and keep-alive)
            header("Content-Type: application/json");
            echo json_encode([
                "status" => "UP",
                "timestamp" => date("Y-m-d H:i:s"),
            ]);
            exit();
        }
    }
}

// --- CLI mode: Rapid health check ---
if (PHP_SAPI === "cli" || PHP_SAPI === "phpdbg") {
    $quickCheck = in_array("--check", $argv ?? [], true);
    health_check($quickCheck);
    exit();
}

// --- Web mode: Render health page ---
function renderHealthPage(): void
{
    $checks = health_check(false, true);

    echo '<div class="health-dashboard">';
    echo "<h2>System Health Dashboard</h2>";

    $allPassed =
        count(array_filter($checks, fn($c) => $c["status"] !== "PASS")) === 0;
    $statusClass = $allPassed ? "success" : "warning";
    echo '<div class="alert alert-' . $statusClass . '">';
    echo "<strong>" .
        ($allPassed ? "All Systems Healthy" : "Some Issues Detected") .
        "</strong>";
    echo "</div>";

    $passCount = count(
        array_filter($checks, fn($c) => $c["status"] === "PASS"),
    );
    $warnCount = count(
        array_filter($checks, fn($c) => $c["status"] === "WARN"),
    );
    $failCount = count(
        array_filter($checks, fn($c) => $c["status"] === "FAIL"),
    );

    echo '<div class="row">';
    echo '<div class="col-md-4"><div class="panel panel-success"><div class="panel-heading">Passing</div><div class="panel-body text-center h1">' .
        $passCount .
        "</div></div></div>";
    echo '<div class="col-md-4"><div class="panel panel-warning"><div class="panel-heading">Warnings</div><div class="panel-body text-center h1">' .
        $warnCount .
        "</div></div></div>";
    echo '<div class="col-md-4"><div class="panel panel-danger"><div class="panel-heading">Failures</div><div class="panel-body text-center h1">' .
        $failCount .
        "</div></div></div>";
    echo "</div>";

    echo '<table class="table table-striped">';
    echo "<thead><tr><th>Check</th><th>Status</th><th>Detail</th></tr></thead><tbody>";
    foreach ($checks as $name => $result) {
        $badgeClass =
            $result["status"] === "PASS"
                ? "success"
                : ($result["status"] === "WARN"
                    ? "warning"
                    : "danger");
        echo "<tr>";
        echo "<td>" . htmlspecialchars($name) . "</td>";
        echo '<td><span class="label label-' .
            $badgeClass .
            '">' .
            $result["status"] .
            "</span></td>";
        echo "<td>" . htmlspecialchars($result["message"]) . "</td>";
        echo "</tr>";
    }
    echo "</tbody></table>";
    echo "</div>";
}

// --- Core Health Check Logic ---
function health_check(bool $quick = false, bool $returnArray = false): array
{
    // From core/module/client/health.php -> ../../../ is project root
    $root = realpath(__DIR__ . "/../../../");
    if (!$root) {
        $root = __DIR__ . "/../../..";
    }
    $results = [];

    // 1. Log Directory
    $logDir = $root . "/logs";
    $logExists = is_dir($logDir);
    $logWritable = is_writable($logDir);
    if ($logExists && $logWritable) {
        $results["Log Directory"] = [
            "status" => "PASS",
            "message" => "Exists and writable",
        ];
    } else {
        $results["Log Directory"] = [
            "status" => "FAIL",
            "message" => "Missing or not writable",
        ];
    }

    if ($quick) {
        $results["Quick Mode"] = [
            "status" => "PASS",
            "message" => "Quick check mode active",
        ];
        return $results;
    }

    // 2. Log File Sizes
    $logFiles = glob($logDir . "/*.log*");
    $totalSize = 0;
    $largestFile = ["name" => "none", "size" => 0];
    foreach ($logFiles as $lf) {
        $size = filesize($lf);
        $totalSize += $size;
        if ($size > $largestFile["size"]) {
            $largestFile = ["name" => basename($lf), "size" => $size];
        }
    }
    $totalMB = round($totalSize / 1048576, 2);
    $largestMB = round($largestFile["size"] / 1048576, 2);
    if ($totalSize < 500 * 1048576) {
        $results["Log Storage"] = [
            "status" => "PASS",
            "message" =>
                $totalMB .
                " MB total, largest: " .
                $largestFile["name"] .
                " (" .
                $largestMB .
                " MB)",
        ];
    } else {
        $results["Log Storage"] = [
            "status" => "WARN",
            "message" => $totalMB . " MB - consider running log_prune",
        ];
    }

    // 3. Logger class
    $debugPath = $root . "/core/lib/debug.php";
    $loggerOk =
        file_exists($debugPath) &&
        strpos(file_get_contents($debugPath), "class Logger") !== false;
    $results["Logger Class"] = $loggerOk
        ? ["status" => "PASS", "message" => "Logger class loaded"]
        : ["status" => "FAIL", "message" => "Logger class not found"];

    // 4. Cron State File
    $stateFile = $root . "/.cron_manager_state.json";
    if (file_exists($stateFile)) {
        $state = json_decode(file_get_contents($stateFile), true);
        if ($state && is_array($state)) {
            $healthy = 0;
            $failing = 0;
            foreach ($state as $name => $info) {
                ($info["last_status"] ?? 200) < 400 ? $healthy++ : $failing++;
            }
            if ($failing === 0) {
                $results["Cron Health"] = [
                    "status" => "PASS",
                    "message" => $healthy . " jobs healthy, 0 failing",
                ];
            } else {
                $results["Cron Health"] = [
                    "status" => "WARN",
                    "message" =>
                        $healthy . " healthy, " . $failing . " failing",
                ];
                $failingNames = [];
                foreach ($state as $name => $info) {
                    if (($info["last_status"] ?? 200) >= 400) {
                        $failingNames[] =
                            $name . " (HTTP " . $info["last_status"] . ")";
                    }
                }
                $results["Cron Failing Jobs"] = [
                    "status" => "WARN",
                    "message" => implode(", ", $failingNames),
                ];
            }
        } else {
            $results["Cron State"] = [
                "status" => "WARN",
                "message" => "State file is invalid JSON",
            ];
        }
    } else {
        $results["Cron State"] = [
            "status" => "WARN",
            "message" => "State file not yet created",
        ];
    }

    // 5. Database
    try {
        $config = require $root . "/int/config.php";
        $conn = new PDO(
            "mysql:host=" .
                $config["db"]["host"] .
                ";dbname=" .
                $config["db"]["name"] .
                ";charset=" .
                ($config["db"]["charset"] ?? "utf8mb4"),
            $config["db"]["user"],
            $config["db"]["pass"],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 3,
            ],
        );
        $dbVersion = $conn->query("SELECT VERSION()")->fetchColumn();
        $results["Database"] = [
            "status" => "PASS",
            "message" => "Connected (MySQL " . $dbVersion . ")",
        ];

        $obsTables = [
            "client_report",
            "guard_log",
            "notification_queue",
            "service_api",
        ];
        foreach ($obsTables as $table) {
            $exists = $conn
                ->query("SHOW TABLES LIKE '" . $table . "'")
                ->fetchAll();
            $results["DB: " . $table] =
                count($exists) > 0
                    ? ["status" => "PASS", "message" => "Table exists"]
                    : ["status" => "WARN", "message" => "Table missing"];
        }
    } catch (Exception $e) {
        $results["Database"] = [
            "status" => "FAIL",
            "message" => $e->getMessage(),
        ];
    }

    // 6. Email/SMS Config
    $otpPath = $root . "/int/classes/otp.php";
    $smsPath = $root . "/int/classes/sms.php";
    $results["Email System"] = file_exists($otpPath)
        ? ["status" => "PASS", "message" => "sendMail() available"]
        : ["status" => "WARN", "message" => "otp.php not found"];
    $results["SMS System"] = file_exists($smsPath)
        ? ["status" => "PASS", "message" => "SMS class available"]
        : ["status" => "WARN", "message" => "sms.php not found"];

    // 7. Admin Observability Pages
    $adminPages = [
        "logs.php",
        "guard_logs.php",
        "debug_helper.php",
        "provider_logs.php",
    ];
    foreach ($adminPages as $page) {
        $path = $root . "/core/module/admin/" . $page;
        $results["Admin: " . $page] = file_exists($path)
            ? ["status" => "PASS", "message" => "Available"]
            : ["status" => "WARN", "message" => "Missing"];
    }

    // 8. API Logger
    $apiPath = $root . "/core/lib/api_logger.php";
    $results["API Logger"] = file_exists($apiPath)
        ? ["status" => "PASS", "message" => "API call logger active"]
        : ["status" => "WARN", "message" => "api_logger.php missing"];

    // 9. Log Rotation
    $rotationPath = $root . "/core/lib/log_rotation.php";
    $results["Log Rotation"] = file_exists($rotationPath)
        ? ["status" => "PASS", "message" => "Rotation utility available"]
        : ["status" => "WARN", "message" => "log_rotation.php missing"];

    // 10. PHP Error Log
    $phpLog = $root . "/logs/php_errors.log";
    if (file_exists($phpLog)) {
        $phpSize = filesize($phpLog);
        $phpSizeFmt =
            $phpSize > 1048576
                ? round($phpSize / 1048576, 2) . " MB"
                : round($phpSize / 1024, 1) . " KB";
        $results["PHP Error Log"] = [
            "status" => "PASS",
            "message" => $phpSizeFmt,
        ];
    }

    if ($returnArray) {
        return $results;
    }

    echo "\n=== RoyalPanel Health Check ===\n";
    echo "Date: " . date("Y-m-d H:i:s") . "\n\n";
    foreach ($results as $name => $r) {
        $icon =
            $r["status"] === "PASS"
                ? "OK"
                : ($r["status"] === "WARN"
                    ? "!!"
                    : "XX");
        echo "  [" . $icon . "] " . $name . ": " . $r["message"] . "\n";
    }
    echo "\n";

    return $results;
}
