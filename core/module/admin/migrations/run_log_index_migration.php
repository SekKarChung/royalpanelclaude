<?php
/**
 * Migration Runner for Log Table Bloat Prevention Indexes
 * Run with: php core/module/admin/migrations/run_log_index_migration.php
 */

$db_host = "localhost";
$db_name = "chung_royalpanel";
$db_user = "root";
$db_pass = "";

try {
    $conn = new PDO(
        "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );

    echo "Connected to database: $db_name\n\n";

    $migrations = [
        // ====================================================================
        // 1. ORDERS TABLE INDEXES
        // ====================================================================
        "orders: idx_orders_create (order_create)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_create` (`order_create`)",

        "orders: idx_orders_client (client_id)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_client` (`client_id`)",

        "orders: idx_orders_detail_error_status (order_detail(50), last_error, order_status)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_detail_error_status` (`order_detail`(50), `last_error`, `order_status`)",

        "orders: idx_orders_dripfeed_substype (dripfeed, subscriptions_type)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_dripfeed_substype` (`dripfeed`, `subscriptions_type`)",

        "orders: idx_orders_service_dripfeed_sub (service_id, dripfeed, subscriptions_type)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_service_dripfeed_sub` (`service_id`, `dripfeed`, `subscriptions_type`)",

        "orders: idx_orders_create_status (order_create, order_status)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_create_status` (`order_create`, `order_status`)",

        "orders: idx_orders_create_client (order_create, client_id)" =>
            "ALTER TABLE `orders` ADD INDEX IF NOT EXISTS `idx_orders_create_client` (`order_create`, `client_id`)",

        // ====================================================================
        // 2. CLIENT_REPORT TABLE INDEXES
        // ====================================================================
        "client_report: idx_report_client (client_id)" =>
            "ALTER TABLE `client_report` ADD INDEX IF NOT EXISTS `idx_report_client` (`client_id`)",

        "client_report: idx_report_action (action(100))" =>
            "ALTER TABLE `client_report` ADD INDEX IF NOT EXISTS `idx_report_action` (`action`(100))",

        "client_report: idx_report_date (report_date)" =>
            "ALTER TABLE `client_report` ADD INDEX IF NOT EXISTS `idx_report_date` (`report_date`)",

        "client_report: idx_report_client_date (client_id, report_date)" =>
            "ALTER TABLE `client_report` ADD INDEX IF NOT EXISTS `idx_report_client_date` (`client_id`, `report_date`)",

        // ====================================================================
        // 3. GUARD_LOG TABLE INDEXES
        // ====================================================================
        "guard_log: idx_guard_client (client_id)" =>
            "ALTER TABLE `guard_log` ADD INDEX IF NOT EXISTS `idx_guard_client` (`client_id`)",

        "guard_log: idx_guard_date (date)" =>
            "ALTER TABLE `guard_log` ADD INDEX IF NOT EXISTS `idx_guard_date` (`date`)",

        // ====================================================================
        // 4. SERVICEAPI_ALERT TABLE INDEXES
        // ====================================================================
        "serviceapi_alert: idx_alert_service (service_id)" =>
            "ALTER TABLE `serviceapi_alert` ADD INDEX IF NOT EXISTS `idx_alert_service` (`service_id`)",

        "serviceapi_alert: idx_alert_date (servicealert_date)" =>
            "ALTER TABLE `serviceapi_alert` ADD INDEX IF NOT EXISTS `idx_alert_date` (`servicealert_date`)",

        // ====================================================================
        // 5. SUBSCRIPTION_LOGS TABLE INDEXES
        // ====================================================================
        "subscription_logs: idx_sublog_subscription_id (subscription_id)" =>
            "ALTER TABLE `subscription_logs` ADD INDEX IF NOT EXISTS `idx_sublog_subscription_id` (`subscription_id`)",

        "subscription_logs: idx_sublog_created (created_at)" =>
            "ALTER TABLE `subscription_logs` ADD INDEX IF NOT EXISTS `idx_sublog_created` (`created_at`)",

        // ====================================================================
        // 6. PAYMENTS TABLE INDEXES
        // ====================================================================
        "payments: idx_payments_create_date (payment_create_date)" =>
            "ALTER TABLE `payments` ADD INDEX IF NOT EXISTS `idx_payments_create_date` (`payment_create_date`)",

        "payments: idx_payments_client (client_id)" =>
            "ALTER TABLE `payments` ADD INDEX IF NOT EXISTS `idx_payments_client` (`client_id`)",
    ];

    $success = 0;
    $skipped = 0;
    $errors = 0;

    foreach ($migrations as $label => $sql) {
        try {
            // Check if the table exists first
            $tableName = explode(":", $label)[0];
            $tableCheck = $conn->query("SHOW TABLES LIKE '$tableName'");
            if ($tableCheck->rowCount() === 0) {
                echo "[SKIP] $label - table '$tableName' does not exist\n";
                $skipped++;
                continue;
            }

            $conn->exec($sql);
            echo "[OK]   $label\n";
            $success++;
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), "Duplicate key name") !== false) {
                echo "[EXISTS] $label\n";
                $skipped++;
            } else {
                echo "[FAIL] $label - " . $e->getMessage() . "\n";
                $errors++;
            }
        }
    }

    echo "\n========================================\n";
    echo "Migration complete:\n";
    echo "  Created: $success\n";
    echo "  Skipped: $skipped\n";
    echo "  Errors:  $errors\n";
    echo "========================================\n";
} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage() . "\n";
    exit(1);
}
