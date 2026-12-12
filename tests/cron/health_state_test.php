<?php
declare(strict_types=1);
require __DIR__ . '/../../core/lib/cron_health.php';
$path = tempnam(sys_get_temp_dir(), 'rp_cron_health_');
if ($path === false) throw new RuntimeException('Cannot create fixture');
$now = time();
$schedule = ['timeout' => 180, 'job_delay' => 2, 'monitor_grace' => 60, 'jobs' => [['file' => 'orders.php', 'interval' => 60]]];
try {
    unlink($path);
    if (cronStateHealth($path, $now, 600, $schedule)['Cron State']['status'] !== 'WARN') throw new RuntimeException('Missing state accepted');
    file_put_contents($path, '{invalid');
    if (cronStateHealth($path, $now, 600, $schedule)['Cron State']['status'] !== 'WARN') throw new RuntimeException('Invalid state accepted');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now - 30, 'last_status' => 200, 'last_success' => true]]));
    $health = cronStateHealth($path, $now, 600, $schedule);
    if ($health['Cron Health']['status'] !== 'PASS' || $health['Cron Freshness']['status'] !== 'PASS') throw new RuntimeException('Recent successful run not healthy');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now - 30, 'last_status' => 200, 'last_success' => true, 'child_failures' => ['7' => ['at' => $now - 30, 'response' => 'HTTP 500']]]]));
    $child = cronStateHealth($path, $now, 600, $schedule);
    if (($child['Cron Child Panel Failures']['status'] ?? '') !== 'WARN' || !str_contains($child['Cron Child Panel Failures']['message'], 'child panel #7')) throw new RuntimeException('Child panel failure was hidden');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now - 30, 'last_status' => 200, 'last_success' => true, 'child_failures' => []]]));
    if (isset(cronStateHealth($path, $now, 600, $schedule)['Cron Child Panel Failures'])) throw new RuntimeException('Cleared child panel failure still reported');
    touch($path, $now);
    $stale = cronStateHealth($path, $now + 601, 600, $schedule);
    if ($stale['Cron Health']['status'] !== 'WARN' || $stale['Cron Freshness']['status'] !== 'WARN') throw new RuntimeException('Stale run was reported healthy');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now - 700, 'last_finished' => $now - 10, 'last_status' => 200, 'last_success' => true]]));
    if (cronStateHealth($path, $now, 600, $schedule)['Cron Freshness']['status'] !== 'PASS') throw new RuntimeException('Recent completion was not recognized');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now, 'last_status' => 200, 'last_success' => false]]));
    if (cronStateHealth($path, $now, 600, $schedule)['Cron Health']['status'] !== 'WARN') throw new RuntimeException('Failed process reported healthy');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now, 'last_status' => 500, 'last_success' => true]]));
    if (cronStateHealth($path, $now, 600, $schedule)['Cron Health']['status'] !== 'WARN') throw new RuntimeException('Failed job status reported healthy');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now, 'last_status' => 200]]));
    if (cronStateHealth($path, $now, 600, $schedule)['Cron Health']['status'] !== 'WARN') throw new RuntimeException('Incomplete state reported healthy');
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now + 120, 'last_status' => 200, 'last_success' => true]]));
    if (cronStateHealth($path, $now, 600, $schedule)['Cron Health']['status'] !== 'WARN') throw new RuntimeException('Future state reported healthy');
    $schedule['jobs'][] = ['file' => 'payments.php', 'interval' => 1800];
    file_put_contents($path, json_encode(['orders.php' => ['last_run' => $now - 10, 'last_status' => 200, 'last_success' => true]]));
    $missing = cronStateHealth($path, $now, 600, $schedule);
    if ($missing['Cron Health']['status'] !== 'WARN' || !str_contains($missing['Cron Missing Jobs']['message'], 'payments.php')) throw new RuntimeException('Missing scheduled job was not detected');
    file_put_contents($path, json_encode([
        'orders.php' => ['last_run' => $now - 10, 'last_status' => 200, 'last_success' => true],
        'payments.php' => ['last_run' => $now - 3000, 'last_status' => 200, 'last_success' => true],
    ]));
    $overdue = cronStateHealth($path, $now, 600, $schedule);
    if ($overdue['Cron Freshness']['status'] !== 'PASS' || $overdue['Cron Health']['status'] !== 'WARN' || !str_contains($overdue['Cron Overdue Jobs']['message'], 'payments.php')) throw new RuntimeException('Overdue job was hidden by a recent job');
    $schedule['jobs'][] = ['file' => 'payments.php', 'interval' => 1800];
    if (cronStateHealth($path, $now, 600, $schedule)['Cron State']['status'] !== 'WARN') throw new RuntimeException('Duplicate schedule entry accepted');
    echo "Cron health freshness checks passed\n";
} finally {
    if (is_file($path)) unlink($path);
}
