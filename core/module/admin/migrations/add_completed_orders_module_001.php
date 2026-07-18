<?php
/**
 * Migration: Add Completed Orders module (ID 12)
 * Displays all completed orders with service details so customers
 * can verify which services are working fast and reliably.
 */

echo "Starting migration: add_completed_orders_module_001...\n";

// Insert module row
try {
    $insertModule = $conn->prepare("INSERT IGNORE INTO modules (id, name, description, ajax_name, status, mod_sec) VALUES
        (:id, :name, :desc, :ajax, :status, :sec)
    ");
    $insertModule->execute([
        "id" => 12,
        "name" => "Completed Orders",
        "desc" => "Displays all completed orders with service details so customers can verify and check which services are working fast and good.",
        "ajax" => "module_completed_orders",
        "status" => 1,
        "sec" => 1,
    ]);
    echo "[OK] Module ID 12 (Completed Orders) inserted.\n";
} catch (Exception $e) {
    echo "[WARN] Module insertion: " . $e->getMessage() . "\n";
}

// Add settings column for per-page configuration
try {
    $colCheck = $conn->query("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'settings'
          AND COLUMN_NAME = 'completed_orders_per_page'
    ");
    if ((int) $colCheck->fetchColumn() === 0) {
        $conn->exec("ALTER TABLE settings ADD COLUMN completed_orders_per_page INT NOT NULL DEFAULT 100");
        echo "[OK] Column completed_orders_per_page added to settings.\n";
    } else {
        echo "[OK] Column completed_orders_per_page already exists.\n";
    }
} catch (Exception $e) {
    echo "[WARN] Settings column: " . $e->getMessage() . "\n";
}

// Add index for completed orders lookup performance
try {
    $idxCheck = $conn->query("
        SELECT COUNT(*) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'orders'
          AND INDEX_NAME = 'idx_orders_status_create'
    ");
    if ((int) $idxCheck->fetchColumn() === 0) {
        $conn->exec("CREATE INDEX idx_orders_status_create ON orders (order_status, order_create)");
        echo "[OK] Index idx_orders_status_create created.\n";
    } else {
        echo "[OK] Index idx_orders_status_create already exists.\n";
    }
} catch (Exception $e) {
    echo "[WARN] Index creation: " . $e->getMessage() . "\n";
}

echo "[MIGRATION COMPLETE] add_completed_orders_module_001\n";
