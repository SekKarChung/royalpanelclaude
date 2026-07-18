<?php
declare(strict_types=1);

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
$total = array_sum(array_map(static fn(array $row): float => (float) $row["order_charge"], $rows));
echo "Verified orphaned subscription child orders: " . count($rows) . "\n";
echo "Refund total: " . number_format($total, 6, ".", "") . "\n";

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
    if (count($lockedRows) !== count($rows)) {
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
    $refundsByClient = [];
    $orderIds = [];
    foreach ($lockedRows as $row) {
        $cancel->execute(["order_id" => (int) $row["order_id"]]);
        if ($cancel->rowCount() !== 1) {
            throw new RuntimeException("Order #{$row["order_id"]} changed during cancellation.");
        }
        $clientId = (int) $row["client_id"];
        $refundsByClient[$clientId] = ($refundsByClient[$clientId] ?? 0.0) + (float) $row["order_charge"];
        $orderIds[] = (int) $row["order_id"];
    }

    $refundClient = $conn->prepare(
        "UPDATE clients
         SET balance = balance + :balance_refund,
             spent = GREATEST(0, spent - :spent_refund)
         WHERE client_id = :client_id"
    );
    $audit = $conn->prepare(
        "INSERT INTO client_report (client_id, action, report_ip, report_date)
         VALUES (:client_id, :action, '127.0.0.1', NOW())"
    );
    foreach ($refundsByClient as $clientId => $refund) {
        $amount = number_format($refund, 6, ".", "");
        $refundClient->execute([
            "balance_refund" => $amount,
            "spent_refund" => $amount,
            "client_id" => $clientId,
        ]);
        if ($refundClient->rowCount() !== 1) {
            throw new RuntimeException("Refund update failed for client #{$clientId}.");
        }
        $audit->execute([
            "client_id" => $clientId,
            "action" => "Canceled orphaned subscription child orders #" . implode(",", $orderIds) . "; refunded {$amount}.",
        ]);
        if ($audit->rowCount() !== 1) {
            throw new RuntimeException("Refund audit insert failed for client #{$clientId}.");
        }
    }

    $conn->commit();
    echo "Canceled " . count($lockedRows) . " orphaned orders and refunded " . number_format($total, 6, ".", "") . ".\n";
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    fwrite(STDERR, "Migration failed: {$e->getMessage()}\n");
    exit(1);
}

echo "neworder_integrity_003_orphaned_subscriptions: COMPLETE\n";
