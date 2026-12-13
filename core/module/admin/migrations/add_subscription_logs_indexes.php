<?php
require_once __DIR__ . '/portable_schema_helpers.php';
/**
 * Migration: Add indexes on subscription_logs and orders for subscription queries
 */

try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Index for subscription_logs queries (used by admin controller and cron)
    try {
        $conn->exec("ALTER TABLE `subscription_logs` ADD INDEX `idx_subscription_id` (`subscription_id`)");
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate key name') === false) {
            throw $e;
        }
    }

    try {
        $conn->exec("ALTER TABLE `subscription_logs` ADD INDEX `idx_subscription_post` (`subscription_id`, `post_url`(191))");
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate key name') === false) {
            throw $e;
        }
    }

    // Index for orders subscription queries (used by admin controller)
    try {
        $conn->exec("ALTER TABLE `orders` ADD INDEX `idx_subscriptions_parentid` (`subscriptions_parentid`)");
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate key name') === false) {
            throw $e;
        }
    }

    // Index for subscription status queries (used by cron)
    try {
        $conn->exec("ALTER TABLE `orders` ADD INDEX `idx_subscriptions_type_status` (`subscriptions_type`, `subscriptions_status`)");
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate key name') === false) {
            throw $e;
        }
    }

    // Formerly add_subscription_logs_index.sql (MariaDB-only ADD INDEX IF NOT EXISTS).
    migrationAddIndex($conn, 'subscription_logs', 'idx_sub_id_type', '`subscription_id`, `post_type`');
    migrationAddIndex($conn, 'subscription_logs', 'idx_sub_id_url', '`subscription_id`, `post_url`(191)');

    error_log("Migration: Subscription indexes created successfully.");

} catch (Throwable $e) {
    error_log("Migration failed: " . $e->getMessage());
}

// Verify subscription_logs table exists and has correct structure
try {
    $stmt = $conn->query("DESCRIBE subscription_logs");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $required = ['id', 'subscription_id', 'post_url', 'post_type', 'created_at'];
    $missing = array_diff($required, $columns);

    if (!empty($missing)) {
        // Create the table if it doesn't exist or is missing columns
        $conn->exec("
            CREATE TABLE IF NOT EXISTS `subscription_logs` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `subscription_id` int(11) NOT NULL DEFAULT '0',
                `post_url` varchar(500) NOT NULL DEFAULT '',
                `post_type` enum('old','new') NOT NULL DEFAULT 'new',
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_subscription_id` (`subscription_id`),
                KEY `idx_subscription_post` (`subscription_id`, `post_url`(191))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        error_log("Created subscription_logs table with columns: " . implode(', ', $required));
    }
} catch (PDOException $e) {
    error_log("subscription_logs check failed: " . $e->getMessage());
}
