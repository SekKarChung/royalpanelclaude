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

// Authenticate (fail closed: never run the destructive rotation without auth).
$configPath = __DIR__ . '/../../../../int/config.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "log_prune: config missing\n");
    http_response_code(500);
    exit(1);
}
$cfg = require $configPath;
$cronKey = (string) ($cfg['cron_secret_key'] ?? '');
if (empty($_GET['key']) || !hash_equals($cronKey, (string) $_GET['key'])) {
    http_response_code(401);
    exit("Unauthorized\n");
}

// Run log rotation with execute flag
$rotationScript = __DIR__ . '/../../../../core/lib/log_rotation.php';
if (is_file($rotationScript)) {
    // Capture output
    ob_start();
    // We'll pass --execute via argv by creating a sub-process call
    // Argument list, no shell (same as cron_manager.php); stderr is merged into the output.
    $output = false;
    $exitCode = 1;
    if (function_exists('proc_open')) {
        $pipes = [];
        $proc = proc_open([PHP_BINARY, $rotationScript, '--execute'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $exitCode = proc_close($proc);
        }
    }
    ob_end_clean();
    if ($output === false || $exitCode !== 0 || trim((string) $output) === "") {
        fwrite(STDERR, "log_prune: rotation failed or proc_open disabled\n");
        http_response_code(500);
        exit(1);
    }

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

// S-RT-01: bound serviceapi_alert growth in batches (never OPTIMIZE from the cron).
try {
    $dbCfg = $cfg['db'];
    $alertConn = new PDO(
        "mysql:host=" . $dbCfg['host'] . ";dbname=" . $dbCfg['name'] . ";charset=" . ($dbCfg['charset'] ?? 'utf8mb4'),
        $dbCfg['user'],
        $dbCfg['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $deletedTotal = 0;
    $pruneStmt = $alertConn->prepare(
        "DELETE FROM serviceapi_alert WHERE servicealert_date < DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 50000",
    );
    for ($batch = 0; $batch < 4; $batch++) {
        $pruneStmt->execute();
        $deleted = $pruneStmt->rowCount();
        $deletedTotal += $deleted;
        if ($deleted < 50000) {
            break;
        }
    }
    echo "serviceapi_alert rows pruned: {$deletedTotal}\n";
    if (class_exists('Logger', false)) {
        Logger::cron("serviceapi_alert prune completed", ['deleted' => $deletedTotal]);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "log_prune: serviceapi_alert prune failed: " . $e->getMessage() . "\n");
    if (class_exists('Logger', false)) {
        Logger::cron("serviceapi_alert prune failed", ['error' => $e->getMessage()]);
    }
}

// Bound rate_limits growth: rows idle for a day no longer affect any decision.
try {
    $alertConn->exec("DELETE FROM request_buckets WHERE expires_at < UNIX_TIMESTAMP() LIMIT 50000");
    $alertConn->exec("DELETE FROM rate_limits WHERE last_request < DATE_SUB(NOW(), INTERVAL 1 DAY) LIMIT 50000");
} catch (Throwable $e) {
    fwrite(STDERR, "log_prune: rate_limits prune failed: " . $e->getMessage() . "\n");
}

echo "OK\n";
