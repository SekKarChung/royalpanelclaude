<?php
/**
 * S-RT-02: add settings.ser_sync_request, the manual "queue a provider sync
 * pass now" flag written by /admin/cron-sync and consumed by the provider sync
 * cron jobs (core/module/client/cron/providers.php + sync.php).
 *
 * Idempotent: only adds the column when it is missing.
 */
function migration_20261109_cron_sync_request_001(PDO $conn): void
{
    $columns = [];
    foreach ($conn->query("SHOW COLUMNS FROM settings") as $column) {
        $columns[(string) $column["Field"]] = true;
    }

    if (!isset($columns["ser_sync_request"])) {
        $conn->exec(
            "ALTER TABLE settings ADD COLUMN ser_sync_request TINYINT NOT NULL DEFAULT 0",
        );
    }
}
