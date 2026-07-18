<?php
/**
 * Log File Growth Monitor
 *
 * Records log file sizes before and after load tests
 * to detect excessive logging that could impact performance.
 *
 * Usage:
 *   php tests/load_testing/monitor_logs.php --snapshot
 *   php tests/load_testing/monitor_logs.php --diff
 */

declare(strict_types=1);

$logDir = dirname(__DIR__, 2) . "/logs";
$snapshotFile = __DIR__ . "/results/log_snapshot.json";

/**
 * Take a snapshot of all log file sizes.
 */
function takeSnapshot(string $logDir): array
{
    if (!is_dir($logDir)) {
        echo "Log directory not found: {$logDir}\n";
        return [];
    }

    $snapshot = [
        "timestamp" => date("Y-m-d H:i:s"),
        "files" => [],
        "total_bytes" => 0,
    ];

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($logDir, RecursiveDirectoryIterator::SKIP_DOTS),
    );

    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === "log") {
            $size = $file->getSize();
            $snapshot["files"][$file->getFilename()] = [
                "path" => $file->getPathname(),
                "size_bytes" => $size,
                "size_mb" => round($size / 1048576, 2),
            ];
            $snapshot["total_bytes"] += $size;
        }
    }

    $snapshot["total_mb"] = round($snapshot["total_bytes"] / 1048576, 2);
    return $snapshot;
}

/**
 * Compare two snapshots and report differences.
 */
function diffSnapshots(array $before, array $after): void
{
    echo "\n=== Log Growth Report ===\n";
    echo "Before: {$before["timestamp"]}\n";
    echo "After:  {$after["timestamp"]}\n\n";

    $totalGrowth = $after["total_bytes"] - $before["total_bytes"];
    $totalGrowthMb = round($totalGrowth / 1048576, 2);
    echo "Total log size before: {$before["total_mb"]} MB\n";
    echo "Total log size after:  {$after["total_mb"]} MB\n";
    echo "Growth: {$totalGrowthMb} MB\n\n";

    $allFiles = array_unique(array_merge(
        array_keys($before["files"]),
        array_keys($after["files"]),
    ));

    echo str_pad("File", 40) . " " . str_pad("Before(MB)", 12) . " " .
         str_pad("After(MB)", 12) . " " . str_pad("Growth(MB)", 12) . " " . "Status\n";
    echo str_repeat("-", 80) . "\n";

    $warnings = [];
    foreach ($allFiles as $filename) {
        $beforeSize = $before["files"][$filename]["size_bytes"] ?? 0;
        $afterSize = $after["files"][$filename]["size_bytes"] ?? 0;
        $growth = $afterSize - $beforeSize;
        $growthMb = round($growth / 1048576, 3);

        // Skip files that were deleted (negative growth)
        if ($growth == 0) continue;

        $status = "OK";
        if ($growthMb > 10) {
            $status = "HIGH";
            $warnings[] = "WARNING: {$filename} grew by {$growthMb} MB — check log rotation";
        } elseif ($growthMb > 100) {
            $status = "CRITICAL";
            $warnings[] = "CRITICAL: {$filename} grew by {$growthMb} MB — log rotation needed!";
        }

        printf(
            "  %-38s %10.3f %10.3f %11.3f %s\n",
            $filename,
            $beforeSize / 1048576,
            $afterSize / 1048576,
            $growthMb,
            $status,
        );
    }

    echo "\nTotal growth: {$totalGrowthMb} MB\n";

    if (!empty($warnings)) {
        echo "\n" . implode("\n", $warnings) . "\n";
    }

    if ($totalGrowthMb > 100) {
        echo "\nISSUE: Log growth exceeded 100MB. Consider:\n";
        echo "  - Setting APP_DEBUG=false during load tests\n";
        echo "  - Increasing log rotation threshold in core/lib/debug.php\n";
        echo "  - Reducing Logger::query() calls (disabled by APP_DEBUG)\n";
    } elseif ($totalGrowthMb > 10) {
        echo "\nNOTE: Log growth is moderate (10-100MB). Review if acceptable.\n";
    } else {
        echo "\nOK: Log growth is within acceptable limits.\n";
    }
}

// ---- CLI Entry Point ----
$action = $argv[1] ?? "--help";

switch ($action) {
    case "--snapshot":
        $snapshot = takeSnapshot($logDir);
        file_put_contents($snapshotFile, json_encode($snapshot, JSON_PRETTY_PRINT));
        echo "Snapshot saved: {$snapshotFile}\n";
        echo "Total log size: {$snapshot["total_mb"]} MB\n";
        break;

    case "--diff":
        if (!is_file($snapshotFile)) {
            echo "No snapshot found. Run with --snapshot first.\n";
            exit(1);
        }
        $before = json_decode(file_get_contents($snapshotFile), true);
        $after = takeSnapshot($logDir);
        diffSnapshots($before, $after);
        break;

    default:
        echo "Usage: php monitor_logs.php <action>\n";
        echo "  --snapshot    Take a snapshot of current log sizes\n";
        echo "  --diff        Compare current log sizes with snapshot\n";
        exit(0);
}
