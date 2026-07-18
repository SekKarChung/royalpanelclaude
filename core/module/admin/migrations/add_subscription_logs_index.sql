-- Improve subscription_logs query performance
-- subscription_id is used in almost every query against this table
ALTER TABLE `subscription_logs`
  ADD INDEX IF NOT EXISTS `idx_sub_id_type` (`subscription_id`, `post_type`),
  ADD INDEX IF NOT EXISTS `idx_sub_id_url` (`subscription_id`, `post_url`(191));
