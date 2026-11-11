<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
if (($argv[1] ?? '--check') !== '--check' || count($argv) > 2) { fwrite(STDERR, "Usage: php tools/migration_inventory.php [--check]\n"); exit(2); }
require_once __DIR__ . '/project_paths.php';
$dir = royalpanelApplicationRoot() . '/core/module/admin/migrations';
require_once __DIR__ . '/migration_inventory_lib.php';
$registry = require $dir . '/migration_registry.php';
$inventory = require $dir . '/migration_inventory.php';
$problems = migrationInventoryProblems($dir, $registry, $inventory);
if ($problems) {
    fwrite(STDERR, "MIGRATION INVENTORY FAILED:\n - " . implode("\n - ", $problems) . "\n");
    exit(1);
}
echo count($registry) . ' registered migrations; ' . count($inventory['superseded'] ?? []) . ' historical scripts superseded; ' . count($inventory['manual_review']) . " historical scripts require individual review and are not automatically executed.\n";
