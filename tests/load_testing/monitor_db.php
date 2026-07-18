<?php
/**
 * MySQL Connection Pool Monitor
 *
 * Polls MySQL connection status during load tests to detect:
 * - Connection pool exhaustion
 * - Query lock contention
 * - Max connections threshold warnings
 *
 * Usage: Run as background process during load tests:
 *   php tests/load_testing/monitor_db.php
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$config = require $root . "/int/config.php";

$outputFile = __DIR__ . "/results/db_pool_usage.json";
$intervalSec = 2;
$maxRuntimeSec = 3600; // 1 hour max

echo "=== MySQL Connection Pool Monitor ===\n";
echo "Output: {$outputFile}\n";
echo "Polling interval: {$intervalSec}s\n\n";

try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
        $config["db"]["user"],
        $config["db"]["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
} catch (Exception $e) {
    die("DB connection failed: {$e->getMessage()}\n");
}

// Get max_connections
$maxConns = (int) $conn->query("SHOW VARIABLES LIKE 'max_connections'")->fetchColumn(1) ?: 151;
echo "MySQL max_connections: {$maxConns}\n\n";

$samples = [];
$startTime = time();
$warnings = [];

while (time() - $startTime < $maxRuntimeSec) {
    $sample = [
        "timestamp" => date("Y-m-d H:i:s"),
        "unix_time" => microtime(true),
    ];

    try {
        // Threads connected
        $stmt = $conn->query("SHOW STATUS LIKE 'Threads_connected'");
        $sample["threads_connected"] = (int) $stmt->fetchColumn(1);

        // Threads running (active queries)
        $stmt = $conn->query("SHOW STATUS LIKE 'Threads_running'");
        $sample["threads_running"] = (int) $stmt->fetchColumn(1);

        // Threads created (connection churn indicator)
        $stmt = $conn->query("SHOW STATUS LIKE 'Threads_created'");
        $sample["threads_created"] = (int) $stmt->fetchColumn(1);

        // Connections usage % (excluding reserved connections)
        $sample["connections_pct"] = round(
            ($sample["threads_connected"] / $maxConns) * 100,
            1,
        );

        // Slow queries
        $stmt = $conn->query("SHOW STATUS LIKE 'Slow_queries'");
        $sample["slow_queries_total"] = (int) $stmt->fetchColumn(1);

        // Aborted connections (bad sign)
        $stmt = $conn->query("SHOW STATUS LIKE 'Aborted_connects'");
        $sample["aborted_connects"] = (int) $stmt->fetchColumn(1);

        // Process list (running/locked queries)
        $processes = $conn->query("SHOW FULL PROCESSLIST")->fetchAll(PDO::FETCH_ASSOC);
        $sample["total_processes"] = count($processes);
        $sample["active_queries"] = 0;
        $sample["locked_queries"] = 0;
        $sample["sleeping_connections"] = 0;
        foreach ($processes as $p) {
            $cmd = $p["Command"] ?? "";
            $state = $p["State"] ?? "";
            if ($cmd === "Query" && $state !== "") {
                $sample["active_queries"]++;
            }
            if (stripos($state, "lock") !== false) {
                $sample["locked_queries"]++;
            }
            if ($cmd === "Sleep") {
                $sample["sleeping_connections"]++;
            }
        }

        // Warning thresholds
        if ($sample["connections_pct"] > 80) {
            $warnings[] = "WARNING: Connections at {$sample["connections_pct"]}% of max ({$sample["threads_connected"]}/{$maxConns})";
            echo date("H:i:s") . " WARNING: Connections at {$sample["connections_pct"]}% ({$sample["threads_connected"]}/{$maxConns})\n";
        }
        if ($sample["locked_queries"] > 0) {
            $warnings[] = "WARNING: {$sample["locked_queries"]} locked queries detected";
            echo date("H:i:s") . " WARNING: {$sample["locked_queries"]} locked queries\n";
        }

        $samples[] = $sample;

        // Write incremental results
        $data = [
            "max_connections" => $maxConns,
            "total_samples" => count($samples),
            "warnings" => $warnings,
            "latest" => $sample,
            "samples" => $samples,
        ];
        file_put_contents(
            $outputFile,
            json_encode($data, JSON_PRETTY_PRINT),
        );
    } catch (Exception $e) {
        echo date("H:i:s") . " ERROR polling: {$e->getMessage()}\n";
    }

    sleep($intervalSec);
}

// Final summary
echo "\n=== Monitor Complete ===\n";
echo "Total samples: " . count($samples) . "\n";
$peakConns = max(array_column($samples, "threads_connected"));
echo "Peak connections: {$peakConns} / {$maxConns} max\n";
echo "Total warnings: " . count($warnings) . "\n";
echo "Output: {$outputFile}\n";
