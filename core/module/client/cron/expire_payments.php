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
    // Allow standalone execution from cron_manager via HTTP or CLI.
    // S-CRON-09: minimal cron bootstrap — do NOT require int/int.php: it builds
    // Twig without the autoloader and fatals before this job can run.
    $projectRoot = realpath(__DIR__ . "/../../../../");
    if (!is_file($projectRoot . "/int/config.php")) {
        die("Config not found\n");
    }
    define("PATH", $projectRoot);
    $config = require $projectRoot . "/int/config.php";

    // SECURITY: Validate cron secret key for standalone HTTP access.
    if (php_sapi_name() !== "cli") {
        if (
            empty($_GET["key"]) ||
            !hash_equals((string) ($config["cron_secret_key"] ?? ""), (string) $_GET["key"])
        ) {
            http_response_code(401);
            exit("Unauthorized access");
        }
    }

    require_once $projectRoot . "/core/lib/debug.php";
    require_once $projectRoot . "/core/lib/Database.php";

    Logger::init(["enabled" => true, "log_level" => "INFO"]);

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
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // The job reads settings.payment_expire_hours; load the row without the web bootstrap.
    $settings = $conn->query("SELECT * FROM settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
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
    $now = date("Y-m-d H:i:s");

    // S-CRON-09: snapshot rows before expiring them so support can reconcile a late
    // genuine gateway success (paymentFail() no longer blocks a later success via
    // payment_delivery=2, so an expired row can still be paid out-of-band).
    $candidates = $conn->prepare(
        "SELECT payment_id, payment_method, payment_gateway_txn_id, payment_amount,
                payment_extra, payment_note, payment_gateway_object_id, payment_create_date
           FROM payments
          WHERE payment_status = 1
            AND payment_delivery = 1
            AND payment_create_date < DATE_SUB(:now2, INTERVAL :hours HOUR)
          LIMIT 5000",
    );
    $candidates->execute(["now2" => $now, "hours" => $expireHours]);
    $expiringPayments = $candidates->fetchAll(PDO::FETCH_ASSOC);

    // Ask the gateway first: a customer may have paid while the browser never returned.
    // 'completed' => credited now, never expire. 'error' => gateway unreachable, retry next run
    // (but expire anyway once the row is older than 7 days). 'review' => never
    // auto-expire ambiguous/partial payments. 'unpaid'/'unsupported' => expire.
    require_once __DIR__ . "/../../../lib/payment_reconcile.php";
    $expireOne = $conn->prepare(
        "UPDATE payments
         SET payment_status = 4,
             payment_delivery = 2,
             payment_update_date = :now
         WHERE payment_id = :id
           AND payment_status = 1
           AND payment_delivery = 1",
    );
    $count = 0;
    $deferred = 0;
    $credited = 0;
    $expiredRows = [];
    foreach ($expiringPayments as $candidate) {
        $outcome = paymentReconcile($conn, $candidate, is_array($settings ?? null) ? $settings : []);
        if ($outcome === "completed") {
            $credited++;
            continue;
        }
        $olderThanSevenDays = strtotime((string) $candidate["payment_create_date"]) < time() - 7 * 86400;
        if ($outcome === "review" || ($outcome === "error" && !$olderThanSevenDays)) {
            $deferred++;
            continue;
        }
        $expireOne->execute(["now" => $now, "id" => (int) $candidate["payment_id"]]);
        if ($expireOne->rowCount() === 1) {
            $count++;
            $expiredRows[] = $candidate;
        }
    }
    $expiringPayments = $expiredRows;
    expire_payments_log("Reconcile: credited={$credited} deferred={$deferred}");

    expire_payments_log("Expired {$count} pending payment(s)");

    // Log each expired row so a later gateway success can be reconciled by support.
    foreach ($expiringPayments as $expiredPayment) {
        if (class_exists("Logger", false)) {
            Logger::cron("Expired pending payment (reconcile if gateway captured)", [
                "payment_id" => (int) $expiredPayment["payment_id"],
                "method" => (string) $expiredPayment["payment_method"],
                "gateway_txn_id" => (string) $expiredPayment["payment_gateway_txn_id"],
                "amount" => $expiredPayment["payment_amount"],
            ]);
        }
    }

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
