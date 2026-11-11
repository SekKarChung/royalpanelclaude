<?php
require __DIR__ . '/../../tools/migration_inventory_lib.php';
$root = realpath(__DIR__ . '/../..');
$registryUnderTest = require $root . '/core/module/admin/migrations/migration_registry.php';
$analysisConfig = str_replace("\r\n", "\n", file_get_contents($root . '/phpstan.neon'));
foreach (array_keys($registryUnderTest) as $registeredFile) {
    if (!str_contains($analysisConfig, 'core/module/admin/migrations/' . $registeredFile . "\n")) throw new RuntimeException('Registered migration missing from PHPStan: ' . $registeredFile);
}
$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'royalpanel_inventory_' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create isolated inventory fixture');
$files = ['registered.php', 'manual.sql', 'helper.php', 'legacy.php', 'new.php'];
try {
    foreach (array_slice($files, 0, 4) as $file) file_put_contents($dir . DIRECTORY_SEPARATOR . $file, 'fixture');
    $registry = ['registered.php' => []];
    $inventory = ['manual_review' => ['manual.sql'], 'support' => ['helper.php'], 'superseded' => ['legacy.php' => 'registered.php']];
    if (migrationInventoryProblems($dir, $registry, $inventory) !== []) throw new RuntimeException('Valid inventory rejected');
    $inventory['superseded']['legacy.php'] = 'missing.php';
    if (!in_array('Unregistered replacement for: legacy.php', migrationInventoryProblems($dir, $registry, $inventory), true)) throw new RuntimeException('Missing replacement was not detected');
    $inventory['superseded']['legacy.php'] = 'registered.php';
    file_put_contents($dir . DIRECTORY_SEPARATOR . 'new.php', 'fixture');
    if (!in_array('Unclassified migration file: new.php', migrationInventoryProblems($dir, $registry, $inventory), true)) throw new RuntimeException('Unclassified migration was missed');
    $inventory['support'][] = 'manual.sql';
    $inventory['support'][] = '../outside.php';
    $problems = migrationInventoryProblems($dir, $registry, $inventory);
    if (!in_array('Multiple classifications: manual.sql', $problems, true) || !in_array('Invalid filename in support', $problems, true)) throw new RuntimeException('Invalid classifications were missed');
    unlink($dir . DIRECTORY_SEPARATOR . 'registered.php');
    if (!in_array('Missing classified file: registered.php', migrationInventoryProblems($dir, $registry, $inventory), true)) throw new RuntimeException('Missing migration was missed');
    echo "Migration inventory checks passed\n";
} finally {
    foreach ($files as $file) if (is_file($dir . DIRECTORY_SEPARATOR . $file)) unlink($dir . DIRECTORY_SEPARATOR . $file);
    rmdir($dir);
}
