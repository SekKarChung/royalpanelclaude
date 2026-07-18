-- Add module audit trail for tracking module enable/disable actions
CREATE TABLE IF NOT EXISTS `module_audit` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `module_id` INT NOT NULL,
  `module_name` VARCHAR(255) NOT NULL,
  `action` ENUM('enabled', 'disabled', 'settings_updated') NOT NULL,
  `admin_id` INT NOT NULL DEFAULT 0,
  `ip_address` VARCHAR(45),
  `old_status` TINYINT DEFAULT NULL,
  `new_status` TINYINT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_module_id` (`module_id`),
  INDEX `idx_admin_id` (`admin_id`),
  INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
