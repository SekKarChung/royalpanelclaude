<?php
/**
 * Every migration script must run on MySQL 8 as well as MariaDB.
 * MySQL 8 rejects ALTER TABLE ... ADD/DROP COLUMN|INDEX IF [NOT] EXISTS and
 * CREATE INDEX IF NOT EXISTS (MariaDB extensions); use
 * portable_schema_helpers.php instead. Offline. Run:
 *   php tests/backend/portable_migration_syntax_test.php
 */
declare(strict_types=1);

$dir = __DIR__ . '/../../core/module/admin/migrations';
$pattern = '/\b(?:ADD|DROP|MODIFY|CHANGE)\s+(?:COLUMN|INDEX|KEY|UNIQUE(?:\s+(?:INDEX|KEY))?|CONSTRAINT|FOREIGN\s+KEY)\s+IF\s+(?:NOT\s+)?EXISTS\b|\bCREATE\s+(?:UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\b|\bDROP\s+INDEX\s+IF\s+EXISTS\b/i';
$failures = 0;
$checked = 0;
foreach (glob($dir . '/*.{php,sql}', GLOB_BRACE) ?: [] as $file) {
    $checked++;
    foreach (preg_split('/\R/', (string) file_get_contents($file)) as $i => $line) {
        $trimmed = ltrim($line);
        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        if (preg_match($pattern, $line)) {
            echo 'FAIL  ' . basename($file) . ':' . ($i + 1) . '  MariaDB-only syntax: ' . trim($line) . "\n";
            $failures++;
        }
    }
}

require_once $dir . '/portable_schema_helpers.php';
foreach (['ok_name', 'orders'] as $name) {
    if (migrationIdentifier($name) !== "`{$name}`") { echo "FAIL  identifier {$name}\n"; $failures++; }
}
foreach (['bad`name', 'a b', '', str_repeat('x', 65)] as $name) {
    try {
        migrationIdentifier($name);
        echo "FAIL  identifier accepted: {$name}\n";
        $failures++;
    } catch (InvalidArgumentException $e) {
    }
}

echo $failures === 0 ? "PASS  {$checked} migration files use MySQL 8-compatible syntax\n" : "{$failures} problem(s)\n";
exit($failures === 0 ? 0 : 1);
