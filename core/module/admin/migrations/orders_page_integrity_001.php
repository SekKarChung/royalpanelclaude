<?php
declare(strict_types=1);

$config = require __DIR__ . '/../../../../int/config.php';
$db = $config['db'];
$conn = new PDO(
    "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4'),
    $db['user'],
    $db['pass'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

// Check and add order_completed_at column
$colCheck = $conn->query("
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'order_completed_at'
");
if ((int) $colCheck->fetchColumn() === 0) {
    $conn->exec("ALTER TABLE orders ADD COLUMN order_completed_at DATETIME NULL AFTER order_create");
    echo "Created column: order_completed_at\n";
} else {
    echo "Column order_completed_at already exists\n";
}

// Check and add idx_orders_client_status_id
$idxCheck = $conn->query("
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'idx_orders_client_status_id'
");
if ((int) $idxCheck->fetchColumn() === 0) {
    $conn->exec("CREATE INDEX idx_orders_client_status_id ON orders (client_id, order_status, order_id)");
    echo "Created index: idx_orders_client_status_id\n";
} else {
    echo "Index idx_orders_client_status_id already exists\n";
}

// Check and add idx_refill_client_order_status
$idxCheck = $conn->query("
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'refill_status'
      AND INDEX_NAME = 'idx_refill_client_order_status'
");
if ((int) $idxCheck->fetchColumn() === 0) {
    $conn->exec("CREATE INDEX idx_refill_client_order_status ON refill_status (client_id, order_id, refill_status, id)");
    echo "Created index: idx_refill_client_order_status\n";
} else {
    echo "Index idx_refill_client_order_status already exists\n";
}

// Check and add idx_tasks_client_order_type_status
$idxCheck = $conn->query("
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tasks'
      AND INDEX_NAME = 'idx_tasks_client_order_type_status'
");
if ((int) $idxCheck->fetchColumn() === 0) {
    $conn->exec("CREATE INDEX idx_tasks_client_order_type_status ON tasks (client_id, order_id, task_type, task_status)");
    echo "Created index: idx_tasks_client_order_type_status\n";
} else {
    echo "Index idx_tasks_client_order_type_status already exists\n";
}

// Backfill completion timestamps
$backfilled = $conn->exec("
    UPDATE orders
    SET order_completed_at = CASE
        WHEN last_check >= order_create THEN last_check
        ELSE order_create
    END
    WHERE order_status = 'completed'
      AND order_completed_at IS NULL
");
echo "Backfilled completion timestamps: {$backfilled} rows\n";

echo "orders_page_integrity_001: COMPLETE\n";
