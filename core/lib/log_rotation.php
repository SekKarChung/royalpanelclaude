<?php
/**
 * Log Rotation & Pruning Utility
 *
 * Automated log file management for RoyalPanel.
 * Deletes/archives log files older than the configured retention period.
 *
 * Features:
 *   - Prunes rotated log files (e.g., errors.log.1.log) older than retention days
 *   - Archives or deletes primary log files when they exceed size thresholds
 *   - Optionally gzips logs before deletion for audit trail
 *   - Reports storage savings
 *
 * Usage (CLI):
 *   php core/lib/log_rotation.php                    # Dry run (shows what would be done)
 *   php core/lib/log_rotation.php --execute          # Actually prune logs
 *   php core/lib/log_rotation.php --retention=14     # Keep 14 days (default: 30)
 *   php core/lib/log_rotation.php --execute --gz     # Prune and gzip before delete
 *
 * Integration:
 *   Add as a cron job via cron_manager.php with interval=86400 (daily)
 */

declare(strict_types=1);

// --- Configuration ---
$LOG_DIR = realpath(__DIR__ . '/../../logs') ?: (__DIR__ . '/../../logs');
$RETENTION_DAYS = 30;         // Keep logs newer than this many days
$MAX_LOG_FILE_SIZE = 50 * 1024 * 1024; // 50MB - rotate if larger
$DRY_RUN = true;              // Set to false via --execute flag
$GZIP_BEFORE_DELETE = false;  // Set to true via --gz flag

// Parse CLI arguments
$args = $argv ?? [];
if (in_array('--execute', $args, true)) {
    $DRY_RUN = false;
}
if (in_array('--gz', $args, true)) {
    $GZIP_BEFORE_DELETE = true;
}
foreach ($args as $arg) {
    if (preg_match('/^--retention=(\d+)$/', $arg, $m)) {
        $RETENTION_DAYS = (int) $m[1];
    }
}

// --- Helpers ---
function formatBytes(int $bytes): string {
    if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

// --- Main ---
echo "RoyalPanel Log Rotation & Pruning Utility\n";
echo str_repeat('-', 50) . "\n";
echo "Log directory: {$LOG_DIR}\n";
echo "Retention:     {$RETENTION_DAYS} days\n";
echo "Dry run:       " . ($DRY_RUN ? 'YES' : 'NO') . "\n";
echo "Gzip before:   " . ($GZIP_BEFORE_DELETE ? 'YES' : 'NO') . "\n";
echo "Max file size: " . formatBytes($MAX_LOG_FILE_SIZE) . "\n";
echo str_repeat('-', 50) . "\n\n";

if (!is_dir($LOG_DIR)) {
    echo "ERROR: Log directory not found: {$LOG_DIR}\n";
    exit(1);
}

$cutoff = time() - ($RETENTION_DAYS * 86400);
$totalFreed = 0;
$filesProcessed = 0;
$filesSkipped = 0;

// Pattern 1: Rotated log files (e.g., errors.log.1.log, errors.log.2.log)
$rotatedFiles = glob($LOG_DIR . '/*.{log,log.*}', GLOB_BRACE);
foreach ($rotatedFiles as $filepath) {
    if (!is_file($filepath)) continue;

    $basename = basename($filepath);
    $mtime = filemtime($filepath);
    $size = filesize($filepath);

    // Skip if the file is a rotated copy (contains .N.log) and is recent
    if (preg_match('/\.\d+\.log$/', $basename)) {
        if ($mtime > $cutoff) {
            $filesSkipped++;
            continue; // Still within retention
        }

        // This rotated file is old enough to prune
        echo "  [PRUNE] {$basename} (" . formatBytes($size) . ", last modified " . date('Y-m-d', $mtime) . ")\n";

        if (!$DRY_RUN) {
            if ($GZIP_BEFORE_DELETE) {
                $gzPath = $filepath . '.gz';
                $gzData = gzencode(file_get_contents($filepath), 9);
                file_put_contents($gzPath, $gzData);
                echo "         Archived to {$basename}.gz\n";
            }
            unlink($filepath);
            $totalFreed += $size;
            $filesProcessed++;
        } else {
            $totalFreed += $size;
            $filesProcessed++;
        }
        continue;
    }

    // Pattern 2: Primary log files that exceed max size
    if ($size > $MAX_LOG_FILE_SIZE) {
        echo "  [OVER limit] {$basename} is " . formatBytes($size) . " (limit: " . formatBytes($MAX_LOG_FILE_SIZE) . ")\n";
        if (!$DRY_RUN) {
            // Rotate to the last 25% via a temp file + rename; never truncate the live log handle.
            $handle = fopen($filepath, 'r');
            if ($handle) {
                $keepBytes = (int)($size * 0.25);
                fseek($handle, -$keepBytes, SEEK_END);
                $tail = stream_get_contents($handle);
                fclose($handle);
                $tmpPath = $filepath . '.tmp';
                if ($tail === false || file_put_contents($tmpPath, $tail, LOCK_EX) === false || !rename($tmpPath, $filepath)) {
                    @unlink($tmpPath);
                    echo "         [ERROR] Could not rotate {$basename}; original left intact\n";
                } else {
                    clearstatcache(true, $filepath);
                    $newSize = filesize($filepath);
                    $saved = $size - $newSize;
                    $totalFreed += $saved;
                    echo "         Rotated to " . formatBytes($newSize) . " (saved " . formatBytes($saved) . ")\n";
                }
            }
            $filesProcessed++;
        } else {
            $totalFreed += $size;
            $filesProcessed++;
        }
    }

    // Pattern 3: Primary log files not modified recently (entire file stale)
    if ($mtime <= $cutoff && !preg_match('/\.\d+\.log$/', $basename)) {
        echo "  [STALE] {$basename} - last modified " . date('Y-m-d', $mtime) . " (older than {$RETENTION_DAYS} days)\n";
        if (!$DRY_RUN) {
            // Keep a 0-byte placeholder so the logger doesn't error
            if ($GZIP_BEFORE_DELETE) {
                $gzPath = $filepath . '.' . date('Ymd', $mtime) . '.log.gz';
                $gzData = gzencode(file_get_contents($filepath), 9);
                file_put_contents($gzPath, $gzData);
                echo "         Archived to " . basename($gzPath) . "\n";
            }
            // Truncate to zero length (keeps file handle valid)
            file_put_contents($filepath, '');
            $totalFreed += $size;
            $filesProcessed++;
        } else {
            $totalFreed += $size;
            $filesProcessed++;
        }
    }
}

echo "\n" . str_repeat('-', 50) . "\n";

if ($DRY_RUN) {
    echo "DRY RUN COMPLETE\n";
    echo "Would process: {$filesProcessed} files\n";
    echo "Would free:    " . formatBytes($totalFreed) . "\n";
    echo "Skipped:       {$filesSkipped} recent files\n\n";
    echo "To execute: php " . __FILE__ . " --execute\n";
    echo "To gzip first: php " . __FILE__ . " --execute --gz\n";
} else {
    echo "PRUNE COMPLETE\n";
    echo "Processed: {$filesProcessed} files\n";
    echo "Freed:     " . formatBytes($totalFreed) . "\n";
    echo "Skipped:   {$filesSkipped} recent files\n";
}

echo "\n";
