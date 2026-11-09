<?php
/**
 * S-AUTH-05 — auth token expiry support.
 *
 * reset_log / verify_log previously had no timestamp column, so password-reset and
 * e-mail/SMS verification links never expired. This migration adds `created_at` so
 * the controllers can enforce a 60-minute TTL.
 *
 * Runner: core/module/admin/migrations/run_migration_cli.php (function-name convention).
 */
function migration_20261109_auth_token_expiry_001(PDO $conn): void
{
    $tables = ["reset_log", "verify_log"];
    foreach ($tables as $table) {
        $stmt = $conn->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:tbl AND COLUMN_NAME='created_at'"
        );
        $stmt->execute(["tbl" => $table]);
        if ($stmt->fetchColumn() === false) {
            $conn->exec("ALTER TABLE `{$table}` ADD COLUMN created_at DATETIME NULL DEFAULT NULL");
            $conn->exec("ALTER TABLE `{$table}` ALTER COLUMN created_at SET DEFAULT CURRENT_TIMESTAMP");
        }
    }
    echo "[OK] auth token timestamps available\n";
}
