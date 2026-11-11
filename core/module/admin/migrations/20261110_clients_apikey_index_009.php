<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
/** Index clients.apikey (a TEXT column) with a 40-character prefix so API calls stop scanning clients. */
function migration_20261110_clients_apikey_index_009(PDO $conn): void
{
    $exists = (int) $conn->query(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND INDEX_NAME = 'idx_clients_apikey'"
    )->fetchColumn();
    if (!$exists) {
        $conn->exec('ALTER TABLE clients ADD KEY idx_clients_apikey (apikey(40))');
    }
    if (!indexMatches($conn, 'clients', 'idx_clients_apikey', ['apikey'], false, [40])) {
        throw new RuntimeException('API key index has an unexpected definition; inspect and repair it before retrying.');
    }
}
