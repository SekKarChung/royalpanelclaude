-- Database Index Migration for Log Table Bloat Prevention
-- Run this SQL on your RoyalPanel database
--
-- SMM panels generate massive amounts of data in log tables.
-- Without proper indexes, once your logs hit 100,000+ rows,
-- the admin dashboard, user history page, and reports will grind to a halt.
--
-- Usage:
--   mysql -u root -p chung_royalpanel < add_log_table_indexes.sql
--   OR run from PHPMyAdmin

-- ============================================================================
-- 1. ORDERS TABLE INDEXES
-- ============================================================================

-- order_create: Used by reports.php for daily/monthly aggregation queries
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_create` (`order_create`);

-- client_id: Used by admin/orders.php and client/orders.php for user-specific queries
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_client` (`client_id`);

-- Composite: (order_detail(50), last_error, order_status)
-- Used by api_orders.php cron to find queued orders
-- Note: order_detail is TEXT, so prefix(50) is needed
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_detail_error_status` (`order_detail`(50), `last_error`, `order_status`);

-- Composite: (dripfeed, subscriptions_type)
-- Used by admin/orders.php counter and listing queries
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_dripfeed_substype` (`dripfeed`, `subscriptions_type`);

-- Composite: (service_id, dripfeed, subscriptions_type)
-- Used by admin/orders.php per-service counter queries
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_service_dripfeed_sub` (`service_id`, `dripfeed`, `subscriptions_type`);

-- Composite: (order_create, order_status)
-- Used by reports.php for day/month aggregation with status filter
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_create_status` (`order_create`, `order_status`);

-- Composite: (order_create, client_id)
-- Used by reports.php for user-specific date range queries
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_create_client` (`order_create`, `client_id`);

-- ============================================================================
-- 2. CLIENT_REPORT TABLE INDEXES
-- ============================================================================

-- client_id: Used by admin/logs.php for user-specific log queries
ALTER TABLE `client_report`
  ADD INDEX IF NOT EXISTS `idx_report_client` (`client_id`);

-- action: Used by admin/logs.php for searching by action type
ALTER TABLE `client_report`
  ADD INDEX IF NOT EXISTS `idx_report_action` (`action`(100));

-- report_date: Used by admin/manager.php for monthly/daily aggregation
ALTER TABLE `client_report`
  ADD INDEX IF NOT EXISTS `idx_report_date` (`report_date`);

-- Composite: (client_id, report_date)
-- Used by admin/logs.php when filtering by user + date range
ALTER TABLE `client_report`
  ADD INDEX IF NOT EXISTS `idx_report_client_date` (`client_id`, `report_date`);

-- ============================================================================
-- 3. GUARD_LOG TABLE INDEXES
-- ============================================================================

-- client_id: Used by admin/guard_logs.php JOIN queries
ALTER TABLE `guard_log`
  ADD INDEX IF NOT EXISTS `idx_guard_client` (`client_id`);

-- date: Used for date-range filtering on guard logs
ALTER TABLE `guard_log`
  ADD INDEX IF NOT EXISTS `idx_guard_date` (`date`);

-- ============================================================================
-- 4. SERVICEAPI_ALERT TABLE INDEXES
-- ============================================================================

-- service_id: Used by admin/provider_logs.php for provider-specific alerts
ALTER TABLE `serviceapi_alert`
  ADD INDEX IF NOT EXISTS `idx_alert_service` (`service_id`);

-- servicealert_date: Used for date-range filtering on provider alerts
ALTER TABLE `serviceapi_alert`
  ADD INDEX IF NOT EXISTS `idx_alert_date` (`servicealert_date`);

-- ============================================================================
-- 5. SUBSCRIPTION_LOGS TABLE INDEXES
-- ============================================================================

-- subscription_id: Used by cron and admin controllers for subscription log lookups
-- Note: Also ensure the existing composite indexes exist
ALTER TABLE `subscription_logs`
  ADD INDEX IF NOT EXISTS `idx_sublog_subscription_id` (`subscription_id`);

-- created_at: Used for date-range pruning of old subscription logs
ALTER TABLE `subscription_logs`
  ADD INDEX IF NOT EXISTS `idx_sublog_created` (`created_at`);

-- ============================================================================
-- 6. PAYMENTS TABLE INDEXES
-- ============================================================================

-- payment_create_date: Used by reports.php for payment aggregation
ALTER TABLE `payments`
  ADD INDEX IF NOT EXISTS `idx_payments_create_date` (`payment_create_date`);

-- client_id: Used for user-specific payment queries
ALTER TABLE `payments`
  ADD INDEX IF NOT EXISTS `idx_payments_client` (`client_id`);

-- ============================================================================
-- VERIFICATION QUERIES (run after migration)
-- ============================================================================

-- Run these to verify indexes were created:
-- SHOW INDEX FROM orders;
-- SHOW INDEX FROM client_report;
-- SHOW INDEX FROM guard_log;
-- SHOW INDEX FROM serviceapi_alert;
-- SHOW INDEX FROM subscription_logs;
-- SHOW INDEX FROM payments;
