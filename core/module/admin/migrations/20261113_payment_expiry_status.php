<?php
require_once __DIR__ . '/index_cleanup_helpers.php';

function migration_20261113_payment_expiry_status(PDO $conn): void
{
    if (paymentStatusReady($conn)) return;
    $column = paymentStatusDefinition($conn);
    if ($column === null || strtolower($column['COLUMN_TYPE']) !== "enum('1','2','3')"
        || $column['IS_NULLABLE'] !== 'NO' || trim((string) $column['COLUMN_DEFAULT'], "'") !== '1'
        || $column['EXTRA'] !== '' || $column['COLUMN_COMMENT'] !== '') {
        throw new RuntimeException('Payment status column has an unexpected definition; inspect it before retrying.');
    }
    $charset = (string) $column['CHARACTER_SET_NAME'];
    $collation = (string) $column['COLLATION_NAME'];
    if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $charset) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $collation)) {
        throw new RuntimeException('Payment status character set or collation is invalid.');
    }
    $invalid = (int) $conn->query("SELECT COUNT(*) FROM payments WHERE payment_status NOT IN ('1','2','3') OR payment_status IS NULL")->fetchColumn();
    if ($invalid !== 0) throw new RuntimeException('Unexpected payment statuses require reconciliation before migration.');
    $conn->exec("ALTER TABLE payments MODIFY payment_status ENUM('1','2','3','4') CHARACTER SET `{$charset}` COLLATE `{$collation}` NOT NULL DEFAULT '1'");
    if (!paymentStatusReady($conn)) throw new RuntimeException('Payment status migration postcondition failed.');
}
