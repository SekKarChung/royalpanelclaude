<?php
require_once __DIR__ . '/index_cleanup_helpers.php';

function migration_20261113_order_request_integrity(PDO $conn): void
{
    $exists = (int) $conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='order_request_key'")->fetchColumn();
    if (!$exists) $conn->exec('ALTER TABLE orders ADD COLUMN order_request_key CHAR(64) NULL AFTER client_id');
    if (!orderRequestColumnsReady($conn)) throw new RuntimeException('Order request key or client ID column has an unexpected definition; inspect it before retrying.');
    if (!indexDefinition($conn, 'orders', 'uq_orders_client_request_key')) {
        $duplicates = (int) $conn->query('SELECT COUNT(*) FROM (SELECT client_id, order_request_key FROM orders WHERE order_request_key IS NOT NULL GROUP BY client_id, order_request_key HAVING COUNT(*) > 1) duplicates')->fetchColumn();
        if ($duplicates) throw new RuntimeException('Duplicate order request keys require reconciliation before creating the unique index.');
        $conn->exec('ALTER TABLE orders ADD UNIQUE KEY uq_orders_client_request_key (client_id, order_request_key)');
    }
    if (!indexMatches($conn, 'orders', 'uq_orders_client_request_key', ['client_id','order_request_key'], true)) throw new RuntimeException('Order request index has an unexpected definition; inspect it before retrying.');
}
