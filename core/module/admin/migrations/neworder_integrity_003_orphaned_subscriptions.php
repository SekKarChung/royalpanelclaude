<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$mode = $argv[1] ?? "--check";
if (!in_array($mode, ["--check", "--apply"], true)) {
    fwrite(STDERR, "Usage: php neworder_integrity_003_orphaned_subscriptions.php [--check|--apply]\n");
    exit(2);
}

$config = require __DIR__ . "/../../../../int/config.php";
$db = $config["db"];
$conn = new PDO(
    "mysql:host={$db["host"]};dbname={$db["name"]};charset=" . ($db["charset"] ?? "utf8mb4"),
    $db["user"],
    $db["pass"],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ],
);

// This repair credits real balances. Refuse legacy floating-point or lower
// precision schemas instead of silently rounding during the refund.
$moneySchema = (int) $conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND DATA_TYPE='decimal' AND NUMERIC_PRECISION=20 AND NUMERIC_SCALE=8 AND ((TABLE_NAME='orders' AND COLUMN_NAME='order_charge') OR (TABLE_NAME='clients' AND COLUMN_NAME IN ('balance','spent')))")->fetchColumn();
if ($moneySchema !== 3) {
    fwrite(STDERR, "Apply the DECIMAL(20,8) money migrations before reviewing refunds.\n");
    exit(1);
}

/**
 * These are child-dispatch-shaped rows that cannot run: their subscription
 * parent reference, provider order, delivery, target and post count are all
 * absent.  The predicates are deliberately strict so this migration cannot
 * cancel a valid standalone subscription or an order that has reached a
 * provider.
 */
$orphanSql = "
    SELECT o.order_id, o.client_id, o.order_charge
    FROM orders o
    INNER JOIN services s ON s.service_id = o.service_id
    WHERE s.service_package BETWEEN 11 AND 19
      AND o.subscriptions_type = '1'
      AND o.subscriptions_status = 'active'
      AND o.order_status = 'pending'
      AND o.order_error = '-'
      AND COALESCE(o.subscriptions_parentid, 0) = 0
      AND COALESCE(o.api_orderid, 0) = 0
      AND COALESCE(o.subscriptions_delivery, 0) = 0
      AND COALESCE(o.subscriptions_username, '') = ''
      AND COALESCE(o.subscriptions_posts, 0) = 0
      AND COALESCE(o.order_detail, '') = 'cron_auto'
    ORDER BY o.order_id";

$find = $conn->query($orphanSql);
$rows = $find->fetchAll();
$total = (string) $conn->query("SELECT CAST(COALESCE(SUM(order_charge), 0) AS CHAR) FROM ({$orphanSql}) AS eligible_orders")->fetchColumn();
echo "Verified orphaned subscription child orders: " . count($rows) . "\n";
echo "Refund total: {$total}\n";

if ($mode === "--check") {
    exit($rows === [] ? 0 : 1);
}

if ($rows === []) {
    echo "neworder_integrity_003_orphaned_subscriptions: COMPLETE\n";
    exit(0);
}

$conn->beginTransaction();
try {
    // Lock and re-read inside the transaction so a concurrently changed order
    // cannot be canceled or refunded by this maintenance operation.
    $lockedRows = $conn->query($orphanSql . " FOR UPDATE")->fetchAll();
    if ($lockedRows !== $rows) {
        throw new RuntimeException("Eligible orphan order set changed; no changes were made.");
    }

    $cancel = $conn->prepare(
        "UPDATE orders
         SET order_status = 'canceled',
             subscriptions_status = 'canceled',
             order_error = 'orphaned_subscription_parent_missing',
             order_detail = 'orphaned_subscription_parent_missing',
             order_completed_at = NOW(),
             last_check = NOW()
         WHERE order_id = :order_id
           AND order_status = 'pending'
           AND subscriptions_status = 'active'
           AND COALESCE(subscriptions_parentid, 0) = 0
           AND COALESCE(api_orderid, 0) = 0
           AND COALESCE(subscriptions_delivery, 0) = 0"
    );
    $ordersByClient = [];
    foreach ($lockedRows as $row) {
        $cancel->execute(["order_id" => (int) $row["order_id"]]);
        if ($cancel->rowCount() !== 1) {
            throw new RuntimeException("Order #{$row["order_id"]} changed during cancellation.");
        }
        $clientId = (int) $row["client_id"];
        if ($row['order_charge'] === null || !preg_match('/\A\d+(?:\.\d{1,8})?\z/', (string) $row['order_charge'])) {
            throw new RuntimeException("Order #{$row['order_id']} has an invalid refund amount.");
        }
        $ordersByClient[$clientId][] = (int) $row["order_id"];
    }
    ksort($ordersByClient, SORT_NUMERIC);

    $refundClient = $conn->prepare(
        "UPDATE clients
         SET balance = balance + CAST(:balance_refund AS DECIMAL(20,8)),
             spent = GREATEST(0, spent - CAST(:spent_refund AS DECIMAL(20,8)))
         WHERE client_id = :client_id"
    );
    $audit = $conn->prepare(
        "INSERT INTO client_report (client_id, action, report_ip, report_date)
         VALUES (:client_id, :action, '127.0.0.1', NOW())"
    );
    foreach ($ordersByClient as $clientId => $orderIds) {
        $clientLock = $conn->prepare('SELECT client_id FROM clients WHERE client_id = :client_id FOR UPDATE');
        $clientLock->execute(['client_id' => $clientId]);
        if (!$clientLock->fetchColumn()) throw new RuntimeException("Refund client #{$clientId} does not exist.");
        // Sum exact DECIMAL values in the database, never through PHP floats.
        $sum = $conn->prepare('SELECT CAST(SUM(order_charge) AS CHAR) FROM orders WHERE client_id = :client_id AND order_id IN (' . implode(',', $orderIds) . ')');
        $sum->execute(['client_id' => $clientId]);
        $amount = (string) $sum->fetchColumn();
        if (!preg_match('/\A\d{1,12}(?:\.\d{1,8})?\z/', $amount)) throw new RuntimeException("Refund total for client #{$clientId} exceeds supported precision.");
        $overflow = $conn->prepare("SELECT balance + CAST(:amount AS DECIMAL(20,8)) > CAST('999999999999.99999999' AS DECIMAL(20,8)) FROM clients WHERE client_id = :client_id");
        $overflow->execute(['amount' => $amount, 'client_id' => $clientId]);
        if ((int) $overflow->fetchColumn() === 1) throw new RuntimeException("Refund would exceed client #{$clientId}'s balance limit.");
        $refundClient->execute([
            "balance_refund" => $amount,
            "spent_refund" => $amount,
            "client_id" => $clientId,
        ]);
        $audit->execute([
            "client_id" => $clientId,
            "action" => "Canceled orphaned subscription child orders #" . implode(",", $orderIds) . "; refunded {$amount}.",
        ]);
        if ($audit->rowCount() !== 1) {
            throw new RuntimeException("Refund audit insert failed for client #{$clientId}.");
        }
    }

    $conn->commit();
    echo "Canceled " . count($lockedRows) . " orphaned orders and refunded {$total}.\n";
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    fwrite(STDERR, "Migration failed: {$e->getMessage()}\n");
    exit(1);
}

echo "neworder_integrity_003_orphaned_subscriptions: COMPLETE\n";
