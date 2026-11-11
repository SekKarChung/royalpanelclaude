<?php
/** Install the provider import audit table without changing existing job data. */
require_once __DIR__ . '/index_cleanup_helpers.php';

function importJobsReady(PDO $conn): bool
{
    $required = ['id', 'provider_id', 'admin_id', 'status', 'total_services', 'success_count', 'error_count', 'skipped_count', 'last_processed_index', 'error_summary', 'started_at', 'completed_at', 'created_at'];
    $q = $conn->query("SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='import_jobs'");
    $columns = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $column) $columns[$column['COLUMN_NAME']] = strtolower($column['COLUMN_TYPE']);
    foreach ($required as $name) if (!isset($columns[$name])) return false;
    if ($columns['status'] !== "enum('pending','running','completed','failed','rolled_back')") return false;
    $engine = $conn->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='import_jobs' AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
    return is_string($engine) && strcasecmp($engine, 'InnoDB') === 0
        && indexMatches($conn, 'import_jobs', 'PRIMARY', ['id'], true)
        && indexMatches($conn, 'import_jobs', 'idx_provider_id', ['provider_id'], false)
        && indexMatches($conn, 'import_jobs', 'idx_status', ['status'], false)
        && indexMatches($conn, 'import_jobs', 'idx_created_at', ['created_at'], false);
}

function migration_20261117_import_jobs(PDO $conn): void
{
    $conn->exec("CREATE TABLE IF NOT EXISTS `import_jobs` (
      `id` INT AUTO_INCREMENT PRIMARY KEY,
      `provider_id` INT NOT NULL,
      `admin_id` INT NOT NULL DEFAULT 0,
      `status` ENUM('pending','running','completed','failed','rolled_back') NOT NULL DEFAULT 'pending',
      `total_services` INT NOT NULL DEFAULT 0,
      `success_count` INT NOT NULL DEFAULT 0,
      `error_count` INT NOT NULL DEFAULT 0,
      `skipped_count` INT NOT NULL DEFAULT 0,
      `last_processed_index` INT NOT NULL DEFAULT 0,
      `error_summary` TEXT,
      `started_at` TIMESTAMP NULL,
      `completed_at` TIMESTAMP NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX `idx_provider_id` (`provider_id`),
      INDEX `idx_status` (`status`),
      INDEX `idx_created_at` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!importJobsReady($conn)) throw new RuntimeException('Existing import_jobs table differs from the supported schema; inspect it before retrying.');
}
