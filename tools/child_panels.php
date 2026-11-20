<?php
/**
 * Child-panel maintenance (CLI, main panel environment).
 *
 *   php tools/child_panels.php list
 *   php tools/child_panels.php migrate --check
 *   php tools/child_panels.php migrate --apply
 *
 * "migrate" runs the registered migration runner against every installed
 * child-panel database. Run it on every release, right after migrating the
 * main database. It needs CHILD_PANEL_DB_ADMIN_USER / CHILD_PANEL_DB_ADMIN_PASS.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require_once __DIR__ . '/project_paths.php';
$root = royalpanelApplicationRoot();
require_once $root . '/core/lib/child_panel_provision.php';

$command = $argv[1] ?? '';
$flag = $argv[2] ?? '';
if (!in_array($command, ['list', 'migrate'], true) || ($command === 'migrate' && !in_array($flag, ['--check', '--apply'], true))) {
    fwrite(STDERR, "Usage: php tools/child_panels.php list | migrate --check | migrate --apply\n");
    exit(2);
}
try {
    foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $field) {
        if (getenv($field) === false || ($field !== 'DB_PASS' && getenv($field) === '')) throw new RuntimeException("{$field} must be set.");
    }
    $mainDb = ['host' => getenv('DB_HOST'), 'name' => getenv('DB_NAME'), 'user' => getenv('DB_USER'), 'pass' => getenv('DB_PASS')];
    $main = royalpanelTenantMainConnection($mainDb);
    $panels = $main->query('SELECT id, panel_domain, panel_status, panel_db_name, panel_expires_at FROM child_panels WHERE panel_db_name IS NOT NULL ORDER BY id')->fetchAll();

    if ($command === 'list') {
        foreach ($panels as $panel) {
            printf("#%d  %-40s %-9s %s  expires %s\n", $panel['id'], $panel['panel_domain'], $panel['panel_status'], $panel['panel_db_name'], $panel['panel_expires_at'] ?? '-');
        }
        echo count($panels) . " installed child panel(s)\n";
        exit(0);
    }

    if (!childPanelProvisionConfigured()) throw new RuntimeException('CHILD_PANEL_DB_ADMIN_USER and CHILD_PANEL_DB_ADMIN_PASS must be set.');
    $runner = $root . '/core/module/admin/migrations/run_migration_cli.php';
    $failed = 0;
    foreach ($panels as $panel) {
        if (!royalpanelTenantIdentifierIsSafe((string) $panel['panel_db_name'], 64)) {
            fwrite(STDERR, "#{$panel['id']}: unsafe database name, skipped\n");
            $failed++;
            continue;
        }
        $env = array_merge(getenv(), [
            'DB_NAME' => (string) $panel['panel_db_name'],
            'DB_USER' => (string) getenv('CHILD_PANEL_DB_ADMIN_USER'),
            'DB_PASS' => (string) getenv('CHILD_PANEL_DB_ADMIN_PASS'),
        ]);
        echo "== #{$panel['id']} {$panel['panel_domain']} ({$panel['panel_db_name']})\n";
        $process = proc_open([PHP_BINARY, $runner, $flag], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $root, $env);
        if (!is_resource($process)) { $failed++; continue; }
        fclose($pipes[0]);
        if (proc_close($process) !== 0) $failed++;
    }
    if ($failed > 0) {
        fwrite(STDERR, "{$failed} child panel(s) need attention.\n");
        exit(1);
    }
    echo "All child panels are up to date.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
