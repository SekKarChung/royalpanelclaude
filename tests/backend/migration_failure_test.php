<?php
require __DIR__ . '/bootstrap.php';
$db = backend_test_connection();
$filename = '20261109_cron_sync_request_001.php';
$runner = realpath(__DIR__ . '/../../core/module/admin/migrations/run_migration_cli.php');
$db->exec('RENAME TABLE settings TO synthetic_settings_hidden');
try {
    $delete = $db->prepare('DELETE FROM schema_migrations WHERE migration_name=:name'); $delete->execute(['name'=>$filename]);
    $p = proc_open([PHP_BINARY, $runner, '--apply', '--only=' . $filename], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    fclose($pipes[0]); $output=stream_get_contents($pipes[1]); $errors=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p);
    $q=$db->prepare('SELECT COUNT(*) FROM schema_migrations WHERE migration_name=:name'); $q->execute(['name'=>$filename]);
    if ($code === 0 || (int)$q->fetchColumn() !== 0) throw new RuntimeException('Failed migration was recorded');
    echo "Failed child produced no success record\n";
} finally {
    $db->exec('RENAME TABLE synthetic_settings_hidden TO settings');
    $q=$db->prepare('INSERT INTO schema_migrations (migration_name) VALUES (:name)'); $q->execute(['name'=>$filename]);
}
