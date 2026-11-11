<?php
require_once __DIR__ . '/index_cleanup_helpers.php';

function migration_20261113_client_price_integrity(PDO $conn): void
{
    if (!clientPriceKeyColumnsReady($conn)) throw new RuntimeException('Client price key columns are missing or nullable; inspect them before retrying.');
    if (!indexDefinition($conn, 'clients_price', 'uq_clients_price_client_service')) {
        $duplicates = (int) $conn->query('SELECT COUNT(*) FROM (SELECT client_id, service_id FROM clients_price GROUP BY client_id, service_id HAVING COUNT(*) > 1) duplicates')->fetchColumn();
        if ($duplicates) throw new RuntimeException('Duplicate client prices require reconciliation before creating the unique index.');
        $conn->exec('ALTER TABLE clients_price ADD UNIQUE KEY uq_clients_price_client_service (client_id, service_id)');
    }
    if (!indexMatches($conn, 'clients_price', 'uq_clients_price_client_service', ['client_id','service_id'], true)) throw new RuntimeException('Client price index has an unexpected definition; inspect it before retrying.');
}
