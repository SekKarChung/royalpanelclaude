<?php
// /core/module/client/cron/cancelOrders_cron.php

/* ---------- quick HEAD handler (cron-job.org probes) ---------- */
header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

/* ---------- load config ---------- */
$main_config = require_once __DIR__ . "/../../../../int/config.php";
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

/* ---------- DB connect ---------- */
$db = $main_config["db"];
try {
    $dsn =
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db["user"], $db["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit(1);
}

/* ---------- fast ACK so cron-job.org returns immediately ---------- */
echo "OK\n";
if (function_exists("fastcgi_finish_request")) {
    fastcgi_finish_request();
} else {
    @ob_flush();
    @flush();
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/debug.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting cancelOrders_cron");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

/* ---------- set-based updates (no PHP loops) ---------- */
$aff1 = 0;
$aff2 = 0;
try {
    // 1) pending task -> canceled if order is canceled/cancel
    $sqlCanceled = "
        UPDATE tasks t
        JOIN orders o ON o.order_id = t.order_id
        SET t.task_status = 'canceled'
        WHERE t.task_status = 'pending'
          AND t.task_type = '1'
          AND o.order_status IN ('canceled','cancel')
    ";
    $aff1 = $conn->exec($sqlCanceled);

    // 2) pending task -> partial if order is partial
    $sqlPartial = "
        UPDATE tasks t
        JOIN orders o ON o.order_id = t.order_id
        SET t.task_status = 'partial'
        WHERE t.task_status = 'pending'
          AND t.task_type = '1'
          AND o.order_status = 'partial'
    ";
    $aff2 = $conn->exec($sqlPartial);
} catch (Throwable $e) {
    // keep silent for the cron; try again next run
}

$aff3 = 0;
try {
    $sqlCompleted = "
        UPDATE tasks t
        INNER JOIN orders o ON o.order_id = t.order_id
        SET t.task_status = 'failed'
        WHERE t.task_status = 'pending'
          AND t.task_type = '1'
          AND o.order_status = 'completed'
    ";
    $aff3 = $conn->exec($sqlCompleted);
} catch (Throwable $e) {
}

Logger::cron("Cancel orders completed", [
    "canceled" => $aff1,
    "partial" => $aff2,
    "completed_before_cancel" => $aff3,
]);
