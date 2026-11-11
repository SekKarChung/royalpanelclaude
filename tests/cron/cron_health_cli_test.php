<?php
declare(strict_types=1);
$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rp_health_cli_' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create test runtime');
$previous = getenv('CRON_RUNTIME_DIR');
$script = realpath(__DIR__ . '/../../tools/cron_health.php');
function cronHealthExit(string $script): int {
    $proc = proc_open([PHP_BINARY, $script], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot run cron health check');
    fclose($pipes[0]); stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return proc_close($proc);
}
try {
    putenv('CRON_RUNTIME_DIR=' . $dir);
    if (cronHealthExit($script) === 0) throw new RuntimeException('Missing state passed');
    $schedule = require __DIR__ . '/../../core/lib/cron_schedule.php';
    $state = [];
    foreach ($schedule['jobs'] as $job) $state[$job['file']] = ['last_run' => time(), 'last_status' => 200, 'last_success' => true];
    file_put_contents($dir . '/.cron_manager_state.json', json_encode($state));
    if (cronHealthExit($script) !== 0) throw new RuntimeException('Healthy state failed');
    $first = array_key_first($state); $state[$first]['last_success'] = false;
    file_put_contents($dir . '/.cron_manager_state.json', json_encode($state));
    if (cronHealthExit($script) === 0) throw new RuntimeException('Failed job passed');
    echo "Cron health CLI checks passed\n";
} finally {
    if ($previous === false) putenv('CRON_RUNTIME_DIR'); else putenv('CRON_RUNTIME_DIR=' . $previous);
    @unlink($dir . '/.cron_manager_state.json');
    @rmdir($dir);
}
