<?php
declare(strict_types=1);
/** BROWSER_SCRAPER_ENABLED=0 removes only browser-scraper jobs, for the scheduler and its health check alike. */
require __DIR__ . '/../../core/lib/cron_health.php';
$schedulePath = __DIR__ . '/../../core/lib/cron_schedule.php';
$files = static fn(array $schedule): array => array_column($schedule['jobs'], 'file');

putenv('BROWSER_SCRAPER_ENABLED');
$default = require $schedulePath;
if (!in_array('local_auto_orders.php', $files($default), true)) throw new RuntimeException('Scraper job missing by default');

foreach (['0', 'false', 'OFF', ' no '] as $value) {
    putenv('BROWSER_SCRAPER_ENABLED=' . $value);
    $off = require $schedulePath;
    if (in_array('local_auto_orders.php', $files($off), true)) throw new RuntimeException("Scraper job kept for '{$value}'");
    if (count($off['jobs']) !== count($default['jobs']) - 1) throw new RuntimeException('Other jobs were removed');
    if ($off['jobs'] !== array_values($off['jobs'])) throw new RuntimeException('Job list is not a list');
}
putenv('BROWSER_SCRAPER_ENABLED=1');
if (!in_array('local_auto_orders.php', $files(require $schedulePath), true)) throw new RuntimeException('Scraper job dropped when enabled');

// With the job off, a state file without it must not be reported as missing.
putenv('BROWSER_SCRAPER_ENABLED=0');
$off = require $schedulePath;
$now = time();
$state = [];
foreach ($off['jobs'] as $job) $state[$job['file']] = ['last_run' => $now - 5, 'last_status' => 200, 'last_success' => true];
$path = tempnam(sys_get_temp_dir(), 'rp_scraper_toggle_');
try {
    file_put_contents($path, json_encode($state));
    $health = cronStateHealth($path, $now);
    if (($health['Cron Health']['status'] ?? '') !== 'PASS' || isset($health['Cron Missing Jobs'])) {
        throw new RuntimeException('Disabled scraper job reported as missing: ' . json_encode($health));
    }
} finally {
    @unlink($path);
    putenv('BROWSER_SCRAPER_ENABLED');
}
echo "Browser scraper toggle checks passed\n";
