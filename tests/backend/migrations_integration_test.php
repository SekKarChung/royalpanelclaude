<?php
require __DIR__ . '/bootstrap.php';
$db = backend_test_connection();
if ((int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn() !== 0) {
    throw new RuntimeException('Fixture database must be empty.');
}
$fixture = file_get_contents(__DIR__ . '/migration_fixture.sql');
foreach (explode(';', $fixture) as $statement) if (trim($statement) !== '') $db->exec($statement);
$runner = realpath(__DIR__ . '/../../core/module/admin/migrations/run_migration_cli.php');
function runMigration(array $arguments): int {
    global $runner;
    $proc = proc_open(array_merge([PHP_BINARY, $runner], $arguments), [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start runner');
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($proc); echo $out, $err; return $code;
}
if (runMigration(['--check']) !== 1) throw new RuntimeException('Check should report missing schema');
if ((int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'")->fetchColumn() !== 0) throw new RuntimeException('Check mutated schema');
if (runMigration(['--apply']) !== 0 || runMigration(['--apply']) !== 0 || runMigration(['--check']) !== 0) throw new RuntimeException('Migration runner failed');
$row = $db->query('SELECT password, balance, remember_token_hash, remember_token_expires, auth_version FROM clients')->fetch();
if ($row['password'] !== 'synthetic-hash' || $row['balance'] !== '123.45678901' || $row['remember_token_hash'] !== null || $row['remember_token_expires'] !== null || (int) $row['auth_version'] !== 1) throw new RuntimeException('Client data changed unexpectedly');
if ($db->query("SELECT created_at FROM reset_log WHERE token='synthetic-historical'")->fetchColumn() !== null) throw new RuntimeException('Historical reset token was timestamped');
$db->exec("INSERT INTO reset_log (client_id, token, type) VALUES (1, 'synthetic-new', 1)");
if (!$db->query("SELECT created_at FROM reset_log WHERE token='synthetic-new'")->fetchColumn()) throw new RuntimeException('New reset token missing timestamp');
if ((int)$db->query("SELECT method_visible FROM payment_methods WHERE method_get='2checkout'")->fetchColumn() !== 0) throw new RuntimeException('2Checkout remains visible');
echo "Migration integration checks passed\n";
