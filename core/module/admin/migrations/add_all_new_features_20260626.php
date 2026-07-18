<?php
/**
 * Database migration for SMM panel expansion features
 */
header('Content-Type: text/plain');

echo "Starting core features migration...\n";

// Helper functions for MySQL 8.0 / MariaDB cross-compatibility
if (!function_exists('columnExists')) {
function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table
          AND COLUMN_NAME = :column
    ");
    $stmt->execute(["table" => $table, "column" => $column]);
    return (int)$stmt->fetchColumn() > 0;
}
}
if (!function_exists('indexExists')) {
function indexExists(PDO $conn, string $table, string $index): bool {
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table
          AND INDEX_NAME = :index
    ");
    $stmt->execute(["table" => $table, "index" => $index]);
    return (int)$stmt->fetchColumn() > 0;
}
}

// 1. Create client_favorites table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS client_favorites (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id INT NOT NULL,
        service_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_client_service (client_id, service_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "[OK] client_favorites table verified.\n";
} catch (Exception $e) {
    echo "[WARN] client_favorites: " . $e->getMessage() . "\n";
}

// 2. Create ticket_attachments table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS ticket_attachments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL,
        reply_id INT DEFAULT 0,
        file_path VARCHAR(255) NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "[OK] ticket_attachments table verified.\n";
} catch (Exception $e) {
    echo "[WARN] ticket_attachments: " . $e->getMessage() . "\n";
}

// 3. Create admin_logs table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS admin_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        action VARCHAR(255) NOT NULL,
        detail TEXT,
        ip_address VARCHAR(45) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "[OK] admin_logs table verified.\n";
} catch (Exception $e) {
    echo "[WARN] admin_logs: " . $e->getMessage() . "\n";
}

// 4. Create pricing_rules table (category_id = NULL represents a global/all-category rule)
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS pricing_rules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider_id INT NOT NULL,
        category_id INT DEFAULT NULL,
        markup_percent DECIMAL(5,2) DEFAULT 0.00,
        fixed_markup DECIMAL(10,4) DEFAULT 0.0000,
        UNIQUE KEY uq_provider_category (provider_id, category_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "[OK] pricing_rules table verified.\n";
} catch (Exception $e) {
    echo "[WARN] pricing_rules: " . $e->getMessage() . "\n";
}

// 5. Create referral_payouts table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS referral_payouts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id INT NOT NULL,
        amount DECIMAL(15,4) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        paid_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "[OK] referral_payouts table verified.\n";
} catch (Exception $e) {
    echo "[WARN] referral_payouts: " . $e->getMessage() . "\n";
}

// 6. Create rate_limits table
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS rate_limits (
        ip_address VARCHAR(45) PRIMARY KEY,
        request_count INT DEFAULT 1,
        last_request TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    echo "[OK] rate_limits table verified.\n";
} catch (Exception $e) {
    echo "[WARN] rate_limits: " . $e->getMessage() . "\n";
}

// 7. Add min_balance column to service_api
try {
    if (!columnExists($conn, 'service_api', 'min_balance')) {
        $conn->exec("ALTER TABLE service_api ADD COLUMN min_balance DECIMAL(15,4) DEFAULT 0.0000;");
        echo "[OK] service_api.min_balance added.\n";
    } else {
        echo "[INFO] service_api.min_balance already exists.\n";
    }
} catch (Exception $e) {
    echo "[WARN] service_api.min_balance: " . $e->getMessage() . "\n";
}

// 7b. Add api_alert column to service_api (single-send guard for balance alerts)
try {
    if (!columnExists($conn, 'service_api', 'api_alert')) {
        $conn->exec("ALTER TABLE service_api ADD COLUMN api_alert TINYINT(1) DEFAULT 2;");
        echo "[OK] service_api.api_alert added.\n";
    } else {
        echo "[INFO] service_api.api_alert already exists.\n";
    }
} catch (Exception $e) {
    echo "[WARN] service_api.api_alert: " . $e->getMessage() . "\n";
}

// 8. Add twofa_secret column to clients
try {
    if (!columnExists($conn, 'clients', 'twofa_secret')) {
        $conn->exec("ALTER TABLE clients ADD COLUMN twofa_secret VARCHAR(255) DEFAULT NULL;");
        echo "[OK] clients.twofa_secret added.\n";
    } else {
        echo "[INFO] clients.twofa_secret already exists.\n";
    }
} catch (Exception $e) {
    echo "[WARN] clients.twofa_secret: " . $e->getMessage() . "\n";
}

// 9. Optimize query indexes
try {
    if (!indexExists($conn, 'orders', 'idx_orders_client_status')) {
        $conn->exec("ALTER TABLE orders ADD INDEX idx_orders_client_status (client_id, order_status);");
    }
    if (!indexExists($conn, 'client_report', 'idx_report_client_date')) {
        $conn->exec("ALTER TABLE client_report ADD INDEX idx_report_client_date (client_id, report_date);");
    }
    if (!indexExists($conn, 'tickets', 'idx_tickets_client_new')) {
        $conn->exec("ALTER TABLE tickets ADD INDEX idx_tickets_client_new (client_id, support_new);");
    }
    echo "[OK] performance indexes verified.\n";
} catch (Exception $e) {
    echo "[WARN] indexes optimization: " . $e->getMessage() . "\n";
}

echo "\n[MIGRATION RUN COMPLETE]\n";
