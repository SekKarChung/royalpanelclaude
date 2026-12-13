<?php
/** A missing timestamp must never renew an old password reset or verification link. */
function authExpiryColumn(PDO $conn, string $table): ?array
{
    $q = $conn->prepare("SELECT DATA_TYPE, COLUMN_DEFAULT, EXTRA, DATETIME_PRECISION
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='created_at'");
    $q->execute([$table]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function authExpiryDefaultValid(?array $column): bool
{
    return $column !== null && in_array($column['DATA_TYPE'], ['timestamp', 'datetime'], true)
        && preg_match('/^current_timestamp(?:\(\d*\))?$/iD', (string)$column['COLUMN_DEFAULT']) === 1
        && !str_contains(strtolower($column['EXTRA']), 'on update');
}

function authExpiryReady(PDO $conn): bool
{
    foreach (['reset_log', 'verify_log'] as $table) {
        if (!authExpiryDefaultValid(authExpiryColumn($conn, $table))) return false;
    }
    return true;
}

function migration_20261109_auth_token_expiry_001(PDO $conn): void
{
    foreach (['reset_log', 'verify_log'] as $table) {
        $column = authExpiryColumn($conn, $table);
        if (authExpiryDefaultValid($column)) continue;
        if ($column === null) {
            // Set the default only after existing rows have received NULL.
            $conn->exec("ALTER TABLE $table ADD COLUMN created_at DATETIME NULL DEFAULT NULL");
        } elseif ($column['DATA_TYPE'] !== 'datetime' || (int)$column['DATETIME_PRECISION'] !== 0
            || !in_array($column['COLUMN_DEFAULT'], [null, 'NULL'], true) || $column['EXTRA'] !== '') {
            throw new RuntimeException("Inspect unexpected $table.created_at definition before migration.");
        }
        // Also repairs an interrupted migration, without modifying historical values.
        $conn->exec("ALTER TABLE $table MODIFY COLUMN created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP");
    }
    echo "[OK] auth token timestamps available\n";
}
