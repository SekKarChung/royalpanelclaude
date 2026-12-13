<?php
require_once __DIR__ . '/portable_schema_helpers.php';
/**
 * Create payment_method_audit and add method_visible column/indexes
 */

try {
    migrationAddColumn($conn, 'payment_methods', 'method_visible', "TINYINT(1) NOT NULL DEFAULT 1");
    echo "[OK] method_visible column exists\n";
} catch (Exception $e) {
    echo "[WARN] method_visible: " . $e->getMessage() . "\n";
}

try {
    $sql = "CREATE TABLE IF NOT EXISTS payment_method_audit (
        id INT AUTO_INCREMENT PRIMARY KEY,
        method_id INT NOT NULL,
        admin_id INT DEFAULT 0,
        action VARCHAR(50) NOT NULL,
        changes TEXT,
        ip_address VARCHAR(45),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_method_id (method_id),
        INDEX idx_admin_id (admin_id),
        INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $conn->exec($sql);
    echo "[OK] payment_method_audit table created\n";
} catch (Exception $e) {
    echo "[WARN] audit table: " . $e->getMessage() . "\n";
}

try {
    migrationAddIndex($conn, 'payment_methods', 'idx_method_visible', '`method_visible`');
    echo "[OK] idx_method_visible index created\n";
} catch (Exception $e) {
    echo "[INFO] idx_method_visible: " . $e->getMessage() . "\n";
}

try {
    migrationAddIndex($conn, 'payment_methods', 'idx_method_type', '`method_type`');
    echo "[OK] idx_method_type index created\n";
} catch (Exception $e) {
    echo "[INFO] idx_method_type: " . $e->getMessage() . "\n";
}

try {
    migrationAddIndex($conn, 'payment_methods', 'idx_method_name', '`method_name`', true);
    echo "[OK] idx_method_name unique index created\n";
} catch (Exception $e) {
    echo "[INFO] idx_method_name: " . $e->getMessage() . "\n";
}
