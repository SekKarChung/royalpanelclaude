<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
function migration_20261109_gateway_binding_003(PDO $conn): void
{
    if (!gatewaySnapshotColumnsReady($conn, true)) throw new RuntimeException('Gateway snapshot columns have unexpected definitions; inspect them before retrying.');
    $definitions = [
        'payment_gateway_object_id' => 'VARCHAR(255) NULL',
        'payment_credit_base' => 'DECIMAL(20,8) NULL',
        'payment_bonus_base' => 'DECIMAL(20,8) NULL',
        'payment_base_currency' => 'CHAR(3) NULL',
        'payment_expected_minor' => 'BIGINT UNSIGNED NULL',
    ];
    $check = $conn->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME=:name");
    foreach ($definitions as $name => $definition) {
        $check->execute(['name' => $name]);
        if (!$check->fetchColumn()) $conn->exec("ALTER TABLE payments ADD COLUMN `{$name}` {$definition}");
    }
    $index = $conn->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND INDEX_NAME='uq_payment_gateway_object'")->fetchColumn();
    if (!$index) {
        $duplicates = $conn->query('SELECT COUNT(*) FROM (SELECT payment_method, payment_gateway_object_id FROM payments WHERE payment_gateway_object_id IS NOT NULL GROUP BY payment_method, payment_gateway_object_id HAVING COUNT(*)>1) duplicates')->fetchColumn();
        if ((int) $duplicates) throw new RuntimeException('Duplicate gateway bindings require reconciliation.');
        $conn->exec('CREATE UNIQUE INDEX uq_payment_gateway_object ON payments(payment_method, payment_gateway_object_id)');
    }
    if (!indexMatches($conn, 'payments', 'uq_payment_gateway_object', ['payment_method', 'payment_gateway_object_id'], true)) {
        throw new RuntimeException('Gateway binding index has an unexpected definition; inspect and repair it before retrying.');
    }
}
