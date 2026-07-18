<?php
declare(strict_types=1);

$mode = $argv[1] ?? "--check";
if (!in_array($mode, ["--check", "--apply"], true)) {
    fwrite(STDERR, "Usage: php neworder_idempotency_001.php [--check|--apply]\n");
    exit(2);
}
$apply = $mode === "--apply";

$config = require __DIR__ . "/../../../../int/config.php";
$db = $config["db"];
$conn = new PDO(
    "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4"),
    $db["user"],
    $db["pass"],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

$hasColumn = false;
$columnCheck = $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'orders'
       AND COLUMN_NAME = 'order_request_key'"
);
if ((int) $columnCheck->fetchColumn() === 0) {
    if (!$apply) {
        echo "MISSING column: orders.order_request_key\n";
    } else {
        $conn->exec(
            "ALTER TABLE orders
             ADD COLUMN order_request_key CHAR(64) NULL AFTER client_id"
        );
        echo "Created column: order_request_key\n";
        $hasColumn = true;
    }
} else {
    echo "OK column: orders.order_request_key\n";
    $hasColumn = true;
}

$hasIndex = false;
$indexCheck = $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'orders'
       AND INDEX_NAME = 'uq_orders_client_request_key'"
);
if ((int) $indexCheck->fetchColumn() === 0) {
    if (!$apply) {
        echo "MISSING index: uq_orders_client_request_key\n";
    } else {
        $conn->exec(
            "CREATE UNIQUE INDEX uq_orders_client_request_key
             ON orders (client_id, order_request_key)"
        );
        echo "Created index: uq_orders_client_request_key\n";
        $hasIndex = true;
    }
} else {
    echo "OK index: uq_orders_client_request_key\n";
    $hasIndex = true;
}

if (!$apply && (!$hasColumn || !$hasIndex)) {
    exit(1);
}
echo "neworder_idempotency_001: COMPLETE\n";
