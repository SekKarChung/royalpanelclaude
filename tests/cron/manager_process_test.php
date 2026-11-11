<?php
declare(strict_types=1);
putenv('APP_ENV=development');
define('CRON_MANAGER_TESTING', true);
require __DIR__ . '/../../core/module/client/cron/cron_manager.php';
$path = tempnam(sys_get_temp_dir(), 'rp_cron_'); unlink($path); mkdir($path);
$CRON_DIR = $path;
$fixtures = [
    'ok.php' => '<?php echo json_encode(["status" => "ok"]); exit(0);',
    'lie.php' => '<?php echo json_encode(["status" => "ok"]); exit(3);',
    'error.php' => '<?php fwrite(STDERR, "synthetic failure"); exit(7);',
    'slow.php' => '<?php sleep(5); echo "late";',
    'auth.php' => '<?php $c=require $argv[1] ?? "";',
];
// Exercise CLI config and implicit authorization in a child, with the actual config path.
$config = var_export(realpath(__DIR__ . '/../../int/config.php'), true);
$fixtures['auth.php'] = '<?php $c = require ' . $config . '; echo hash_equals((string)$c["cron_secret_key"], (string)($_GET["key"] ?? "")) ? "authorized" : "Unauthorized access";';
try {
    $STATE_FILE = $path . DIRECTORY_SEPARATOR . 'state.json';
    save_state(['job' => ['last_run' => 123, 'last_status' => 200, 'last_success' => true]]);
    if ((load_state()['job']['last_run'] ?? null) !== 123) throw new RuntimeException('Cron state was not written and read');
    $STATE_FILE = $path . DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'state.json';
    set_error_handler(static function (): bool { return true; });
    try { save_state([]); throw new RuntimeException('Unwritable state path was accepted'); }
    catch (RuntimeException $e) { if ($e->getMessage() !== 'Could not write complete cron state') throw $e; }
    finally { restore_error_handler(); }
    foreach ($fixtures as $file=>$source) file_put_contents($path . DIRECTORY_SEPARATOR . $file, $source);
    $ok = call_cron('ok.php', 2);
    if (!$ok['success'] || $ok['status'] !== 200) throw new RuntimeException('Successful JSON job failed');
    $lie = call_cron('lie.php', 2);
    if ($lie['success'] || $lie['status'] !== 500) throw new RuntimeException('Nonzero job exit reported success');
    $error = call_cron('error.php', 2);
    if ($error['success'] || $error['status'] !== 500) throw new RuntimeException('Failed child reported success');
    $auth = call_cron('auth.php', 2);
    if (!$auth['success'] || $auth['response'] !== 'authorized') throw new RuntimeException('CLI cron authentication failed');
    $start = microtime(true); $slow = call_cron('slow.php', 1);
    if ($slow['success'] || microtime(true)-$start > 4) throw new RuntimeException('Timed-out child was not bounded');
    echo "Cron manager respects child exit status, CLI authentication and timeout\n";
} finally {
    foreach (array_keys($fixtures) as $file) @unlink($path . DIRECTORY_SEPARATOR . $file);
    @unlink($path . DIRECTORY_SEPARATOR . 'state.json');
    @rmdir($path);
}
