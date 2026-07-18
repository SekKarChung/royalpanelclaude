<?php
/**
 * Migration Runner for SMM Panel New Modules
 * Add user_levels, service_updates, invoice setting columns, and module definitions
 */

echo "Starting migration...\n";

// 1. Create user_levels table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS user_levels (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        min_spent DECIMAL(15, 4) NOT NULL DEFAULT 0.0000,
        discount_percent DECIMAL(5, 2) NOT NULL DEFAULT 0.00
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "[OK] user_levels table created.\n";
} catch (Exception $e) {
    echo "[WARN] user_levels table: " . $e->getMessage() . "\n";
}

// 2. Create service_updates table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS service_updates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        service_id INT NOT NULL,
        service_name VARCHAR(255) NOT NULL,
        action_type VARCHAR(50) NOT NULL,
        old_value VARCHAR(255) DEFAULT NULL,
        new_value VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "[OK] service_updates table created.\n";
} catch (Exception $e) {
    echo "[WARN] service_updates table: " . $e->getMessage() . "\n";
}

// 3. Add invoice columns to settings
try {
    $conn->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS invoice_prefix VARCHAR(50) DEFAULT 'INV-'");
    $conn->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS invoice_company_name VARCHAR(255) DEFAULT ''");
    $conn->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS invoice_company_address TEXT DEFAULT NULL");
    $conn->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS invoice_item_description VARCHAR(255) DEFAULT 'Deposit to account balance via {method_name}'");
    $conn->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS invoice_logo VARCHAR(255) DEFAULT NULL");
    echo "[OK] invoice columns added to settings.\n";
} catch (Exception $e) {
    echo "[WARN] invoice columns: " . $e->getMessage() . "\n";
}

// 3b. Add company column to clients
try {
    $conn->exec("ALTER TABLE clients ADD COLUMN IF NOT EXISTS company VARCHAR(255) DEFAULT NULL");
    echo "[OK] company column added to clients.\n";
} catch (Exception $e) {
    echo "[WARN] company column: " . $e->getMessage() . "\n";
}

// 4. Insert module rows
try {
    $insertModules = $conn->prepare("INSERT IGNORE INTO modules (id, name, description, ajax_name, status, mod_sec) VALUES
        (7, 'User level system', 'Offers benefits to your clients according to the amount they spend on your panel.', 'module_level', 1, 1),
        (8, 'Updates', 'Auto-publishing of records that inform about updates on services.', 'module_updates', 1, 1),
        (9, 'Assignment', 'Allows to assign tickets to staff accounts.', '', 1, 1),
        (10, 'Google sign in', 'Allows users to use Google for quick sign-up and sign-in if their account email matches the email address from Google.', 'module_google_signin', 1, 1),
        (11, 'Payment invoices', 'Automatically generates invoices for user payments and makes them available for download. Users can access and download their invoices directly from their accounts.', 'module_invoices', 1, 1)
    ");
    $insertModules->execute();
    echo "[OK] modules inserted.\n";
} catch (Exception $e) {
    echo "[WARN] modules insertion: " . $e->getMessage() . "\n";
}

// 5. Populate initial level if empty
try {
    $checkLevels = $conn->query("SELECT COUNT(*) FROM user_levels")->fetchColumn();
    if ((int)$checkLevels === 0) {
        $conn->exec("INSERT INTO user_levels (name, min_spent, discount_percent) VALUES
            ('Bronze', 0.0000, 0.00),
            ('Silver', 100.0000, 2.00),
            ('Gold', 500.0000, 5.00),
            ('VIP', 1000.0000, 10.00)
        ");
        echo "[OK] Initial user levels populated.\n";
    }
} catch (Exception $e) {
    echo "[WARN] levels population: " . $e->getMessage() . "\n";
}

echo "\n[MIGRATION COMPLETE]\n";
