<?php
/**
 * Go-Live Performance Indexes Migration
 * Adds composite indexes for commonly-queried tables to improve page load performance.
 *
 * Usage: php core/module/admin/migrations/golive_performance_001.php
 * Or run the SQL directly via phpMyAdmin/CLI.
 */

// Bootstrap when run from CLI
if (!isset($conn)) {
    $config = require __DIR__ . '/../../../int/config.php';
    require_once __DIR__ . '/../../../lib/Database.php';
    $conn = new LoggedPDO(
        "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset={$config['db']['charset']}",
        $config['db']['user'],
        $config['db']['pass']
    );
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cliMode = true;
}

$indexes = [
    // Speeds up services listing filtered by type and category
    "CREATE INDEX IF NOT EXISTS idx_services_visible ON services(service_type, category_id)",

    // Speeds up client order history and active order queries
    "CREATE INDEX IF NOT EXISTS idx_orders_client_active ON orders(client_id, order_status, dripfeed_status)",

    // Speeds up payment history queries for a specific client
    "CREATE INDEX IF NOT EXISTS idx_payments_client ON payments(client_id, payment_status)",

    // Speeds up menu rendering queries
    "CREATE INDEX IF NOT EXISTS idx_menu_tag ON menu(tag, menu_order)",
];

$success = 0;
$failed = 0;

foreach ($indexes as $sql) {
    try {
        $conn->exec($sql);
        $success++;
        if (!empty($cliMode)) {
            echo "OK: $sql\n";
        }
    } catch (PDOException $e) {
        $failed++;
        if (!empty($cliMode)) {
            echo "FAIL: $sql — " . $e->getMessage() . "\n";
        }
    }
}

if (!empty($cliMode)) {
    echo "\nDone: $success succeeded, $failed failed.\n";
}
