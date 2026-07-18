-- Database migration for Resiliency & Idempotency fixes
-- Run this SQL on your RoyalPanel database

-- 1. Add rate_limit_until column to service_api table
-- This stores when a provider's rate limit expires, preventing
-- the cron from hammering a rate-limited provider.
ALTER TABLE service_api
  ADD COLUMN IF NOT EXISTS rate_limit_until DATETIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS rate_limit_retry_after INT DEFAULT 0;

-- 2. Add index for rate limit queries
ALTER TABLE service_api
  ADD INDEX IF NOT EXISTS idx_rate_limit_until (rate_limit_until);

-- 3. Create service_updates table for traceable service action history
CREATE TABLE IF NOT EXISTS service_updates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    service_name VARCHAR(255) NOT NULL DEFAULT '',
    action_type VARCHAR(50) NOT NULL,
    old_value VARCHAR(255) DEFAULT NULL,
    new_value VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Update existing orders that are stuck in retry_exhausted due to rate limits
-- to allow them to be retried (only do this after confirming with your team)
-- UPDATE orders SET last_error = 2, order_detail = 'cronpending'
-- WHERE order_detail = 'retry_exhausted'
--   AND order_error LIKE '%rate_limit%'
--   AND last_error > 0;
