<?php
/**
 * Expire stale pending payments.
 * Runs as part of the unified cron manager.
 *
 * Logic:
 *   - Find payments WHERE payment_status=1 AND payment_delivery=1
 *     AND payment_create_date < NOW() - INTERVAL {hours} HOUR
 *   - Set payment_status=4 (expired), payment_delivery=2 (processed)
 *   - Do NOT modify clients.balance (pending payments never credited)
 *   - Log count of expired payments
 */

if (!defined("PATH")) {
    // Allow standalone execution from cron_manager via HTTP or CLI
    $projectRoot = realpath(__DIR__ . "/../../../../");
    if (!is_file($projectRoot . "/int/config.php")) {
        die("Config not found\n");
    }
    // SECURITY: Validate cron secret key for standalone HTTP access
    $expireConfig = require $projectRoot . "/int/config.php";
    // cli-server is still remotely reachable HTTP and must provide the key.
    if (php_sapi_name() !== "cli") {
        if (
            empty($_GET["key"]) ||
            $_GET["key"] !== $expireConfig["cron_secret_key"]
        ) {
            http_response_code(401);
            exit("Unauthorized access");
        }
    }
    require_once $projectRoot . "/int/config.php";

    // Pre-load Logger class before int.php tries to use it
    $debugPath = $projectRoot . "/core/lib/debug.php";
    if (is_file($debugPath)) {
        require_once $debugPath;
        if (class_exists("Logger", false)) {
            Logger::init(["enabled" => true, "log_level" => "INFO"]);
        }
    }

    require_once $projectRoot . "/int/int.php";
}

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    echo json_encode([
        "status" => "skipped",
        "processed" => 0,
        "message" => "Another expire-payments job is already running",
    ]) . PHP_EOL;
    exit(0);
}

$logFile =
    (defined("PATH") ? PATH : realpath(__DIR__ . "/../../../../")) .
    "/logs/cron.log";

function expire_payments_log($msg)
{
    global $logFile;
    $line = date("Y-m-d H:i:s") . " [expire_payments] " . $msg . PHP_EOL;
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

// Configurable threshold in hours (default 24)
$expireHours = 24;
if (
    isset($settings["payment_expire_hours"]) &&
    (int) $settings["payment_expire_hours"] > 0
) {
    $expireHours = (int) $settings["payment_expire_hours"];
}

expire_payments_log("Starting expire check (threshold: {$expireHours} hours)");

try {
    $stmt = $conn->prepare(
        "UPDATE payments
         SET payment_status = 4,
             payment_delivery = 2,
             payment_update_date = :now
         WHERE payment_status = 1
           AND payment_delivery = 1
           AND payment_create_date < DATE_SUB(:now2, INTERVAL :hours HOUR)",
    );
    $now = date("Y-m-d H:i:s");
    $stmt->execute([
        "now" => $now,
        "now2" => $now,
        "hours" => $expireHours,
    ]);
    $count = $stmt->rowCount();

    expire_payments_log("Expired {$count} pending payment(s)");

    // Emit structured JSON for cron_manager health reporting
    echo json_encode([
        "status" => "ok",
        "processed" => $count,
        "message" => "Expired {$count} pending payment(s)",
    ]) . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    expire_payments_log("ERROR: " . $e->getMessage());

    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
    ]) . PHP_EOL;
    exit(1);
}

expire_payments_log("Done");

// Fallback structured result (shouldn't normally reach here)
echo json_encode([
    "status" => "ok",
    "processed" => 0,
    "message" => "Expire payments completed",
]) . PHP_EOL;
exit(0);
