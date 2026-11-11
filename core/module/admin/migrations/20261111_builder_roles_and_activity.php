<?php
// Theme Builder roles (Phase 6.2) and activity log (Phase 6.3).
//
// clients.builder_role: NULL = owner (can publish, the default for every
// existing account); 'designer' = can edit and save privately, but cannot
// publish. Nothing changes for existing accounts.
//
// theme_builder_activity: one row per publish, revert or restore, with who did
// it and when. Written in the same transaction as the change it records.
// Safe to run more than once.

function migration_20261111_builder_roles_and_activity(PDO $conn): void
{
    $dbName = (string) $conn->query("SELECT DATABASE()")->fetchColumn();

    $check = $conn->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'builder_role'",
    );
    $check->execute(["db" => $dbName]);
    if ((int) $check->fetchColumn() === 0) {
        $conn->exec("ALTER TABLE clients ADD COLUMN builder_role VARCHAR(16) NULL DEFAULT NULL");
    }

    $conn->exec(
        "CREATE TABLE IF NOT EXISTS theme_builder_activity (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            theme_name VARCHAR(100) NOT NULL,
            page_slug VARCHAR(64) NULL,
            action VARCHAR(32) NOT NULL,
            client_id INT NULL,
            detail VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_builder_activity_theme_time (theme_name, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
}
