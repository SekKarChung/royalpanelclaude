<?php
/** Add display precision and the global drip-feed interval floor. */
function roundingSettingsDefinitions(PDO $conn): array
{
    $q = $conn->query("SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings' AND COLUMN_NAME IN ('user_balance_precision','rate_rounding_precision','minimum_dripfeed_interval')");
    $columns = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $column) $columns[$column['COLUMN_NAME']] = $column;
    return $columns;
}
function roundingSettingsReady(PDO $conn, bool $allowMissing = false): bool
{
    $columns = roundingSettingsDefinitions($conn);
    foreach (['user_balance_precision' => ['tinyint', '2'], 'rate_rounding_precision' => ['tinyint', '4'], 'minimum_dripfeed_interval' => ['int', '1']] as $name => [$type, $default]) {
        if (!isset($columns[$name])) { if ($allowMissing) continue; return false; }
        $column = $columns[$name];
        if (strtolower($column['DATA_TYPE']) !== $type || !str_contains(strtolower($column['COLUMN_TYPE']), 'unsigned') || $column['IS_NULLABLE'] !== 'NO' || trim((string)$column['COLUMN_DEFAULT'], "'") !== $default) return false;
    }
    return true;
}
function migration_20260713_rounding_and_dripfeed_settings_001(PDO $conn): void
{
    if (!roundingSettingsReady($conn, true)) throw new RuntimeException('Settings precision or drip-feed columns have unexpected definitions; inspect them before retrying.');
    $columns = roundingSettingsDefinitions($conn);
    foreach (['user_balance_precision' => 'TINYINT UNSIGNED NOT NULL DEFAULT 2', 'rate_rounding_precision' => 'TINYINT UNSIGNED NOT NULL DEFAULT 4', 'minimum_dripfeed_interval' => 'INT UNSIGNED NOT NULL DEFAULT 1'] as $name => $definition) {
        if (!isset($columns[$name])) $conn->exec("ALTER TABLE settings ADD COLUMN `{$name}` {$definition}");
    }
    if (!roundingSettingsReady($conn)) throw new RuntimeException('Settings migration postcondition failed.');
}
