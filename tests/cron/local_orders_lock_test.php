<?php
declare(strict_types=1);
require __DIR__ . '/../../core/module/client/cron/local_orders_lock.php';
$path = tempnam(sys_get_temp_dir(), 'rp_lock_');
$helper = realpath(__DIR__ . '/../../core/module/client/cron/local_orders_lock.php');
$code = 'require $argv[1]; $lock = acquireLocalOrdersLock($argv[2]); echo $lock === false ? "failed\\n" : "locked\\n"; fflush(STDOUT); fgets(STDIN);';
$proc = proc_open([PHP_BINARY, '-r', $code, $helper, $path], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
if (!is_resource($proc)) throw new RuntimeException('Unable to start lock holder');
try {
    if (trim((string) fgets($pipes[1])) !== 'locked') throw new RuntimeException('Child did not acquire lock');
    // A stale timestamp cannot override a live file lock.
    touch($path, time() - 3600);
    if (acquireLocalOrdersLock($path) !== false) throw new RuntimeException('Second instance acquired live lock');
    fwrite($pipes[0], "release\n"); fclose($pipes[0]);
    if (proc_close_after_pipes($proc, $pipes) !== 0) throw new RuntimeException('Child failed');
    $proc = null;
    $lock = acquireLocalOrdersLock($path);
    if ($lock === false) throw new RuntimeException('Released lock could not be reacquired');
    fclose($lock);
    echo "Local orders lock excludes live holders and recovers after exit\n";
} finally {
    if (is_resource($proc)) { @fclose($pipes[0]); @fclose($pipes[1]); @fclose($pipes[2]); proc_terminate($proc); proc_close($proc); }
    @unlink($path);
}
function proc_close_after_pipes($proc, array $pipes): int {
    fclose($pipes[1]); fclose($pipes[2]); return proc_close($proc);
}
