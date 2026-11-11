<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require_once __DIR__ . '/project_paths.php';
require_once royalpanelApplicationRoot() . '/core/lib/cron_runtime.php';
require_once royalpanelApplicationRoot() . '/core/lib/cron_health.php';
try {
    $root = royalpanelApplicationRoot();
    $checks = cronStateHealth(cronRuntimeDirectory($root) . '/.cron_manager_state.json', time());
    foreach ($checks as $name => $check) {
        if (($check['status'] ?? 'FAIL') !== 'PASS') {
            fwrite(STDERR, $name . ': ' . ($check['message'] ?? 'unavailable') . "\n");
            exit(1);
        }
    }
    echo "Cron health passed\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Cron health failed: " . $e->getMessage() . "\n");
    exit(1);
}
