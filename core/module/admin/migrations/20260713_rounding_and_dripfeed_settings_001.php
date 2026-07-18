<?php
/**
 * Add configurable display precision and a global drip-feed interval floor.
 */
function migration_20260713_rounding_and_dripfeed_settings_001(PDO $conn): void
{
    $columns = [];
    foreach ($conn->query("SHOW COLUMNS FROM settings") as $column) {
        $columns[(string) $column["Field"]] = true;
    }

    if (!isset($columns["user_balance_precision"])) {
        $conn->exec(
            "ALTER TABLE settings ADD COLUMN user_balance_precision TINYINT UNSIGNED NOT NULL DEFAULT 2",
        );
    }
    if (!isset($columns["rate_rounding_precision"])) {
        $conn->exec(
            "ALTER TABLE settings ADD COLUMN rate_rounding_precision TINYINT UNSIGNED NOT NULL DEFAULT 4",
        );
    }
    if (!isset($columns["minimum_dripfeed_interval"])) {
        $conn->exec(
            "ALTER TABLE settings ADD COLUMN minimum_dripfeed_interval INT UNSIGNED NOT NULL DEFAULT 1",
        );
    }
}
