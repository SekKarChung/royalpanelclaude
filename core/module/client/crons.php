<?php

// Scheduled jobs must only be started by a local CLI scheduler.
if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit('Forbidden');
}

foreach ( glob(__DIR__.'/cron/*.php') as $cron ) {
  require $cron;
}
