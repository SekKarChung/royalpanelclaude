<?php
/**
 * Log Prune Cron Job
 *
 * Automated log file rotation and pruning.
 * Run daily via cron_manager.php to prevent disk space exhaustion.
 *
 * Prunes:
 *   - Rotated log files older than 30 days
 *   - Truncates oversized log files (>50MB) to the last 25%
 *   - Optionally gzips before deletion for audit trail
 *
 * Configuration:
 *   Retention period and size limits can be adjusted in core/lib/log_rotation.php
 *
 * Add to cron_manager.php's CRON_JOBS array:
 *
 *   [
 *       "name" => "Log Prune",
 *       "file" => "log_prune.php",
 *       "interval" => 86400, // Once per day
 *       "priority" => 20,
 *   ],
 */

$startTime = microtime(true);

// Load the logging infrastructure if available
$debugPath = __DIR__ . '/../../../../core/lib/debug.php';
if (is_file($debugPath)) {
    require_once $debugPath;
    if (class_exists('Logger', false)) {
        Logger::init(['enabled' => true, 'log_level' => 'INFO']);
    }
}

// Authenticate
$configPath = __DIR__ . '/../../../../int/config.php';
if (is_file($configPath)) {
    $cfg = require $configPath;
    $cronKey = $cfg['cron_secret_key'] ?? '';
    if (empty($_GET['key']) || $_GET['key'] !== $cronKey) {
        http_response_code(401);
        exit("Unauthorized\n");
    }
}

// Run log rotation with execute flag
$rotationScript = __DIR__ . '/../../../../core/lib/log_rotation.php';
if (is_file($rotationScript)) {
    // Capture output
    ob_start();
    // We'll pass --execute via argv by creating a sub-process call
    $phpBin = PHP_BINARY;
    $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($rotationScript) . ' --execute 2>&1';
    $output = shell_exec($cmd);
    ob_end_clean();

    $duration = round(microtime(true) - $startTime, 3);

    if ($output) {
        echo "Log Prune completed in {$duration}s\n";
        echo $output;

        if (class_exists('Logger', false)) {
            Logger::cron("Log prune completed", [
                'duration' => $duration,
                'output' => substr($output, 0, 500),
            ]);
        }
    }
} else {
    echo "Log rotation script not found at: {$rotationScript}\n";
    http_response_code(500);
    exit(1);
}

echo "OK\n";
