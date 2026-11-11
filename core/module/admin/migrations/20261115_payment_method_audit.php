<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
/** Create missing audit structures; never rewrite an existing audit history. */
function migration_20261115_payment_method_audit(PDO $conn): void
{
    if (!paymentMethodVisibilityReady($conn, true) || !paymentMethodAuditReady($conn, true)) throw new RuntimeException('Payment method visibility or audit schema is incompatible; review it before retrying.');
    $exists=(int)$conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_methods' AND COLUMN_NAME='method_visible'")->fetchColumn();
    if (!$exists) $conn->exec('ALTER TABLE payment_methods ADD COLUMN method_visible TINYINT(1) NOT NULL DEFAULT 1');
    $conn->exec("CREATE TABLE IF NOT EXISTS payment_method_audit (
        id INT NOT NULL AUTO_INCREMENT, method_id VARCHAR(50) NOT NULL COMMENT 'method_get value',
        admin_id INT NOT NULL, action VARCHAR(50) NOT NULL, changes TEXT NULL, ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id),
        KEY idx_method_id (method_id), KEY idx_admin_id (admin_id), KEY idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!paymentMethodVisibilityReady($conn) || !paymentMethodAuditReady($conn)) throw new RuntimeException('Payment method audit migration postcondition failed.');
}
