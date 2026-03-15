<?php
// /core/module/client/cron/cancelOrders_cron.php

/* ---------- quick HEAD handler (cron-job.org probes) ---------- */
header('Content-Type: text/plain');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    echo "OK\n";
    exit;
}

/* ---------- load config ---------- */
$main_config = require_once __DIR__ . '/../../../../int/config.php';
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

/* ---------- DB connect ---------- */
$db = $main_config['db'];
try {
    $dsn  = "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit(1);
}

/* ---------- fast ACK so cron-job.org returns immediately ---------- */
echo "OK\n";
if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } else { @ob_flush(); @flush(); }

/* ---------- set-based updates (no PHP loops) ---------- */
try {
    // 1) pending task -> canceled if order is canceled/cancel
    $sqlCanceled = "
        UPDATE tasks t
        JOIN orders o ON o.order_id = t.order_id
        SET t.task_status = 'canceled'
        WHERE t.task_status = 'pending'
          AND o.order_status IN ('canceled','cancel')
    ";
    $aff1 = $conn->exec($sqlCanceled);

    // 2) pending task -> partial if order is partial
    $sqlPartial = "
        UPDATE tasks t
        JOIN orders o ON o.order_id = t.order_id
        SET t.task_status = 'partial'
        WHERE t.task_status = 'pending'
          AND o.order_status = 'partial'
    ";
    $aff2 = $conn->exec($sqlPartial);

} catch (Throwable $e) {
    // keep silent for the cron; try again next run
}