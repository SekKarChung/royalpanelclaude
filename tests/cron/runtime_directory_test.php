<?php
declare(strict_types=1);
$path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rp_cron_runtime_' . bin2hex(random_bytes(8));
if (!mkdir($path, 0700)) throw new RuntimeException('Cannot create test runtime');
$previous = getenv('CRON_RUNTIME_DIR');
$proc = null;
try {
    putenv('CRON_RUNTIME_DIR=' . $path);
    putenv('APP_ENV=development');
    define('CRON_MANAGER_TESTING', true);
    require __DIR__ . '/../../core/module/client/cron/cron_manager.php';
    require_once __DIR__ . '/../../core/module/client/cron/cron_lock.php';
    require_once __DIR__ . '/../../core/lib/cron_health.php';
    if ($STATE_FILE !== realpath($path) . '/.cron_manager_state.json') throw new RuntimeException('Manager uses the wrong state directory');
    $now = time();
    save_state(['fixture.php' => ['last_run' => $now, 'last_status' => 200, 'last_success' => true]]);
    $config = ['timeout' => 1, 'job_delay' => 0, 'monitor_grace' => 1, 'jobs' => [['file' => 'fixture.php', 'interval' => 60]]];
    if (cronStateHealth(cronRuntimeDirectory($PROJECT_ROOT) . '/.cron_manager_state.json', $now, 600, $config)['Cron Health']['status'] !== 'PASS') throw new RuntimeException('Health did not read shared state');
    $helper = realpath(__DIR__ . '/../../core/module/client/cron/cron_lock.php');
    $code = 'require $argv[1]; $lock = new CronLock("test_shared"); echo $lock->acquire() ? "locked\n" : "failed\n"; fflush(STDOUT); fgets(STDIN);';
    $proc = proc_open([PHP_BINARY, '-r', $code, $helper], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc) || trim((string) fgets($pipes[1])) !== 'locked') throw new RuntimeException('Child did not acquire shared lock');
    $lock = new CronLock('test_shared');
    if ($lock->acquire()) throw new RuntimeException('A second process acquired the shared lock');
    fwrite($pipes[0], "release\n"); fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($proc) !== 0) throw new RuntimeException('Lock holder failed');
    $proc = null;
    if (!$lock->acquire()) throw new RuntimeException('Released shared lock was not available');
    if (!$lock->acquire()) throw new RuntimeException('Reacquiring an owned lock failed');
    $proc = proc_open([PHP_BINARY, '-r', $code, $helper], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc) || trim((string) fgets($pipes[1])) !== 'failed') throw new RuntimeException('Reacquiring released exclusion');
    fwrite($pipes[0], "release\n"); fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($proc) !== 0) throw new RuntimeException('Competing lock test failed');
    $proc = null;
    $lock->release();
    $proc = proc_open([PHP_BINARY, '-d', 'disable_functions=posix_kill,shell_exec', '-r', $code, $helper], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc) || trim((string) fgets($pipes[1])) !== 'locked') throw new RuntimeException('Second lock holder failed');
    if ($lock->acquire()) throw new RuntimeException('Held lock was ignored');
    proc_terminate($proc);
    foreach ($pipes as $pipe) fclose($pipe);
    proc_close($proc); $proc = null;
    if (!$lock->acquire()) throw new RuntimeException('Lock was not released after holder exited');
    $lock->release();
    foreach (['relative-path', '', $path . DIRECTORY_SEPARATOR . 'missing'] as $invalid) {
        putenv('CRON_RUNTIME_DIR=' . $invalid);
        try { cronRuntimeDirectory($PROJECT_ROOT); throw new RuntimeException('Invalid path was accepted'); }
        catch (RuntimeException $e) { if ($e->getMessage() !== 'CRON_RUNTIME_DIR must be an existing absolute directory') throw $e; }
    }
    putenv('CRON_RUNTIME_DIR');
    if (cronRuntimeDirectory($PROJECT_ROOT) !== $PROJECT_ROOT) throw new RuntimeException('Default runtime path changed');
    echo "Shared cron runtime path and locking checks passed\n";
} finally {
    if (is_resource($proc)) { proc_terminate($proc); foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe); proc_close($proc); }
    if ($previous === false) putenv('CRON_RUNTIME_DIR'); else putenv('CRON_RUNTIME_DIR=' . $previous);
    @unlink($path . '/.cron_manager_state.json');
    @unlink($path . '/.cron_locks/test_shared.lock');
    @rmdir($path . '/.cron_locks');
    @rmdir($path);
}
