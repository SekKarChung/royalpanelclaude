<?php
/** Run the sequential financial simulations against a disposable fixture database. */
declare(strict_types=1);
$root = dirname(__DIR__, 2);
$app = is_file($root . '/RoyalPanel_1462026/db/schema.sql') ? $root . '/RoyalPanel_1462026' : $root;
foreach (['DB_HOST', 'DB_USER', 'DB_PASS'] as $field) {
    if (getenv($field) === false) throw new RuntimeException($field . ' must be explicitly configured');
}
$host = (string) getenv('DB_HOST');
if (strpbrk($host, ";\r\n") !== false) throw new RuntimeException('Invalid database host');
$server = new PDO('mysql:host=' . $host . ';charset=utf8mb4', (string)getenv('DB_USER'), (string)getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$name = 'royalpanel_backend_test_finance_' . bin2hex(random_bytes(6));
$previousName = getenv('DB_NAME');
$created = false;
function runFixtureCommand(array $command, string $cwd): string {
    $process = proc_open($command, [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['redirect',1]], $pipes, $cwd);
    if (!is_resource($process)) throw new RuntimeException('Could not start fixture command');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    if (proc_close($process) !== 0) throw new RuntimeException("Fixture command failed:\n" . $output);
    return $output;
}
function fixtureRow(PDO $db, string $table, array $values): int {
    foreach ($db->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $field = $column['Field']; $type = $column['Type'];
        if (array_key_exists($field, $values) || str_contains($column['Extra'], 'auto_increment') || $column['Null'] === 'YES' || $column['Default'] !== null) continue;
        if (str_starts_with($type, 'enum(')) { preg_match("/enum\('([^']*)'/", $type, $match); $values[$field] = $match[1]; }
        elseif (preg_match('/date|time/', $type)) $values[$field] = date('Y-m-d H:i:s');
        elseif (preg_match('/int|double|float|decimal/', $type)) $values[$field] = 0;
        else $values[$field] = '';
    }
    $keys = array_keys($values);
    $stmt = $db->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $keys) . '`) VALUES (' . implode(',', array_fill(0, count($keys), '?')) . ')');
    $stmt->execute(array_values($values));
    return (int)$db->lastInsertId();
}
try {
    $server->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4'); $created = true;
    putenv('DB_NAME=' . $name);
    $db = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4', (string)getenv('DB_USER'), (string)getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec(file_get_contents($app . '/db/schema.sql'));
    runFixtureCommand([PHP_BINARY, $app . '/core/module/admin/migrations/run_migration_cli.php', '--apply'], $app);
    require_once $app . '/core/module/admin/migrations/20261117_import_jobs.php';
    if (!importJobsReady($db)) throw new RuntimeException('Import job schema missing');
    $db->exec("INSERT INTO import_jobs (provider_id, status) VALUES (1, 'running')");
    migration_20261117_import_jobs($db);
    if ((int)$db->query('SELECT COUNT(*) FROM import_jobs')->fetchColumn() !== 1) throw new RuntimeException('Import job migration changed existing data');
    $db->exec('ALTER TABLE import_jobs DROP COLUMN last_processed_index');
    if (importJobsReady($db)) throw new RuntimeException('Incomplete import job schema accepted');
    try { migration_20261117_import_jobs($db); throw new LogicException('Incomplete table accepted'); } catch (RuntimeException $expected) {}
    $db->exec('ALTER TABLE import_jobs ADD COLUMN last_processed_index INT NOT NULL DEFAULT 0');
    if (!importJobsReady($db)) throw new RuntimeException('Restored import job schema rejected');
    echo "Import job migration checks passed\n";
    require_once $app . '/core/module/admin/migrations/20261118_optional_modules.php';
    if (!optionalModulesReady($db)) throw new RuntimeException('Optional module definitions missing');
    if ((int)$db->query('SELECT COUNT(*) FROM modules WHERE id BETWEEN 7 AND 14 AND status=1')->fetchColumn() !== 8) throw new RuntimeException('Optional modules were enabled unexpectedly');
    $db->exec('UPDATE modules SET status=2 WHERE id=14');
    migration_20261118_optional_modules($db);
    if ((int)$db->query('SELECT status FROM modules WHERE id=14')->fetchColumn() !== 2) throw new RuntimeException('Existing module status changed');
    $db->exec("UPDATE modules SET name='Conflicting module' WHERE id=14");
    if (optionalModulesReady($db)) throw new RuntimeException('Conflicting module accepted');
    try { migration_20261118_optional_modules($db); throw new LogicException('Conflicting module overwritten'); } catch (RuntimeException $expected) {}
    $db->exec("UPDATE modules SET name='Mass Order Formatter' WHERE id=14");
    echo "Optional module migration checks passed\n";
    require_once $app . '/core/lib/admin_module_status.php';
    fixtureRow($db, 'settings', ['id'=>1]);
    $db->exec('UPDATE settings SET panel_selling=1, free_balance=1, cache=1, guard_system_status=1 WHERE id=1');
    require_once $app . '/core/module/admin/migrations/20261119_core_modules.php';
    migration_20261119_core_modules($db);
    updateAdminModuleStatus($db, 10, 2, 42, '127.0.0.1');
    if ((int)$db->query('SELECT google FROM settings WHERE id=1')->fetchColumn() !== 2 || (int)$db->query('SELECT status FROM modules WHERE id=10')->fetchColumn() !== 2) throw new RuntimeException('Module settings were not synchronized');
    updateAdminModuleStatus($db, 10, 2, 42, '127.0.0.1');
    $lastAudit = $db->query('SELECT module_name, old_status, new_status FROM module_audit ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if ($lastAudit['module_name'] !== 'Google sign in' || (int)$lastAudit['old_status'] !== 2 || (int)$lastAudit['new_status'] !== 2) throw new RuntimeException('Module audit recorded an incorrect previous status');
    try { updateAdminModuleStatus($db, 9999, 1, 42, null); throw new LogicException('Unknown module accepted'); } catch (InvalidArgumentException $expected) {}
    $db->exec('RENAME TABLE module_audit TO module_audit_fixture_hidden');
    try {
        try { updateAdminModuleStatus($db, 10, 1, 42, null); throw new LogicException('Missing audit table accepted'); } catch (PDOException $expected) {}
    } finally { $db->exec('RENAME TABLE module_audit_fixture_hidden TO module_audit'); }
    if ((int)$db->query('SELECT google FROM settings WHERE id=1')->fetchColumn() !== 2 || (int)$db->query('SELECT status FROM modules WHERE id=10')->fetchColumn() !== 2) throw new RuntimeException('Module update did not roll back');
    echo "Module status transaction checks passed\n";
    runFixtureCommand([PHP_BINARY, $app . '/core/module/admin/migrations/run_migration_cli.php', '--check'], $app);
    runFixtureCommand([PHP_BINARY, $root . '/tools/schema_check.php'], $app);
    $category = fixtureRow($db, 'categories', ['category_name'=>'Synthetic race', 'name_lang'=>'{}', 'category_line'=>0, 'category_type'=>'2', 'category_secret'=>'2']);
    fixtureRow($db, 'services', ['category_id'=>$category, 'service_name'=>'Synthetic race', 'service_type'=>'2', 'service_secret'=>'2', 'service_package'=>'1', 'service_price'=>5000, 'service_min'=>1, 'service_max'=>1000, 'api_detail'=>'{}']);
    $output = runFixtureCommand([PHP_BINARY, $root . '/tests/financial_race_conditions_test.php'], $app);
    echo $output;
    if (!str_contains($output, 'Race reproduced: 5 orders') || !str_contains($output, 'Atomic pattern limited to 1 order(s)') || str_contains($output, 'SKIP: No suitable public service')) throw new RuntimeException('Financial simulations did not run as expected');
} finally {
    if ($previousName === false) putenv('DB_NAME'); else putenv('DB_NAME=' . $previousName);
    if ($created) $server->exec('DROP DATABASE `' . $name . '`');
}
