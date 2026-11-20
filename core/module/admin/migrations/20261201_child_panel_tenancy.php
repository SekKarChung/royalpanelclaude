<?php
/**
 * Child-panel tenancy: provisioning state on child_panels, imported average
 * time on services, and the ticket-forwarding ledger used by child panels.
 * Every panel database (main and child) carries the same schema.
 */
function childPanelTenancyColumns(): array
{
    return [
        'child_panels' => [
            'panel_db_name' => 'VARCHAR(64) NULL DEFAULT NULL',
            'panel_db_user' => 'VARCHAR(32) NULL DEFAULT NULL',
            'panel_db_pass' => 'TEXT NULL DEFAULT NULL',
            'panel_expires_at' => 'DATETIME NULL DEFAULT NULL',
            'panel_provisioned_at' => 'DATETIME NULL DEFAULT NULL',
            'panel_provision_attempts' => 'INT(11) NOT NULL DEFAULT 0',
            'panel_provision_error' => 'VARCHAR(255) NULL DEFAULT NULL',
        ],
        'services' => [
            'service_avg_seconds' => 'INT(11) NULL DEFAULT NULL',
        ],
    ];
}
function childPanelTenancyColumnExists(PDO $conn, string $table, string $column): bool
{
    $q = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:t AND COLUMN_NAME=:c');
    $q->execute(['t' => $table, 'c' => $column]);
    return (bool) $q->fetchColumn();
}
function childPanelTenancyReady(PDO $conn): bool
{
    foreach (childPanelTenancyColumns() as $table => $columns) {
        foreach ($columns as $column => $definition) {
            if (!childPanelTenancyColumnExists($conn, $table, $column)) return false;
        }
    }
    foreach (['ticket_id', 'parent_ticket_id', 'state', 'last_parent_reply_id', 'last_local_reply_id', 'attempts', 'last_error'] as $column) {
        if (!childPanelTenancyColumnExists($conn, 'ticket_forwards', $column)) return false;
    }
    $q = $conn->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='child_panels' AND INDEX_NAME='uq_child_panels_db_name' AND NON_UNIQUE=0");
    return (int) $q->fetchColumn() === 1;
}
function migration_20261201_child_panel_tenancy(PDO $conn): void
{
    foreach (childPanelTenancyColumns() as $table => $columns) {
        foreach ($columns as $column => $definition) {
            if (!childPanelTenancyColumnExists($conn, $table, $column)) {
                $conn->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        }
    }
    $hasIndex = (int) $conn->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='child_panels' AND INDEX_NAME='uq_child_panels_db_name'")->fetchColumn();
    if ($hasIndex === 0) $conn->exec('CREATE UNIQUE INDEX uq_child_panels_db_name ON child_panels (panel_db_name)');
    $conn->exec("CREATE TABLE IF NOT EXISTS `ticket_forwards` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `ticket_id` int(11) NOT NULL,
        `parent_ticket_id` int(11) DEFAULT NULL,
        `state` varchar(16) NOT NULL DEFAULT 'queued',
        `request_type` varchar(16) NOT NULL,
        `parent_order_ids` text NOT NULL,
        `last_parent_reply_id` int(11) NOT NULL DEFAULT 0,
        `last_local_reply_id` int(11) NOT NULL DEFAULT 0,
        `attempts` int(11) NOT NULL DEFAULT 0,
        `last_error` varchar(255) DEFAULT NULL,
        `created_at` datetime NOT NULL,
        `updated_at` datetime NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_ticket_forwards_ticket` (`ticket_id`),
        KEY `idx_ticket_forwards_state` (`state`,`updated_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!childPanelTenancyReady($conn)) throw new RuntimeException('Child-panel tenancy migration postcondition failed.');
}
