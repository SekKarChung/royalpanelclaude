<?php
declare(strict_types=1);
define('CRON_MANAGER_TESTING', true);
require __DIR__ . '/../../core/module/client/cron/cron_manager.php';
$result = call_cron('api_orders.php', 30);
if (!$result['success']) { fwrite(STDERR, 'Cron manager reported failure: ' . $result['response']); exit(1); }
echo "Cron manager executed provider job\n";
