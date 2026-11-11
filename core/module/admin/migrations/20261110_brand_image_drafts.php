<?php
// Adds pending logo and favicon paths to the Theme Builder brand settings rows.
//
// A draft row with a NULL path means "no image change waiting". A non-NULL path
// is the logo or favicon saved as a private change, which only goes live when
// the brand is published (the storefront still reads the settings row).
// Safe to run more than once. Changes nothing when the columns already exist.

function migration_20261110_brand_image_drafts(PDO $conn): void
{
    $columns = [
        "brand_logo_draft" => "VARCHAR(255) NULL",
        "brand_favicon_draft" => "VARCHAR(255) NULL",
    ];
    $dbName = (string) $conn->query("SELECT DATABASE()")->fetchColumn();
    foreach ($columns as $name => $definition) {
        $check = $conn->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = :db
               AND TABLE_NAME = 'theme_builder_theme_settings'
               AND COLUMN_NAME = :col",
        );
        $check->execute(["db" => $dbName, "col" => $name]);
        if ((int) $check->fetchColumn() === 0) {
            $conn->exec(
                "ALTER TABLE theme_builder_theme_settings ADD COLUMN `" . $name . "` " . $definition,
            );
        }
    }
}
