<?php
require_once __DIR__ . '/portable_schema_helpers.php';
/**
 * Go-Live Performance Indexes Migration
 * Adds composite indexes for commonly-queried tables to improve page load performance.
 *
 * Usage: php core/module/admin/migrations/golive_performance_001.php
 */

// Bootstrap when run from CLI
if (!isset($conn)) {
    $config = require __DIR__ . '/../../../../int/config.php';
    require_once __DIR__ . '/../../../lib/Database.php';
    $conn = new LoggedPDO(
        "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset={$config['db']['charset']}",
        $config['db']['user'],
        $config['db']['pass']
    );
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $cliMode = true;
}

// [table, index, columns]; an index that already exists is skipped.
$indexes = [
    // Speeds up services listing filtered by type and category
    ['services', 'idx_services_visible', 'service_type, category_id'],

    // Speeds up client order history and active order queries
    ['orders', 'idx_orders_client_active', 'client_id, order_status, dripfeed_status'],

    // Speeds up payment history queries for a specific client
    ['payments', 'idx_payments_client', 'client_id, payment_status'],

    // Speeds up menu rendering queries
    ['menu', 'idx_menu_tag', 'tag, menu_order'],
];

$success = 0;
$failed = 0;

foreach ($indexes as [$table, $index, $columns]) {
    $sql = "$table.$index ($columns)";
    try {
        migrationAddIndex($conn, $table, $index, $columns);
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
