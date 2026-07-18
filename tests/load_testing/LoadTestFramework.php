<?php
/**
 * LoadTestFramework - Reusable load testing utilities for RoyalPanel
 *
 * Provides:
 * - Session management (login with CSRF)
 * - Single-page benchmarking with X-Bench header capture
 * - Statistics aggregation (percentiles, averages)
 * - JSON/CSV result output
 *
 * Patterns reused from:
 *   - tests/performance_benchmark.php (login flow, user creation)
 *   - tests/full_performance_benchmark.php (page listing, benchmark structure)
 */

declare(strict_types=1);

class LoadTestFramework
{
    private string $baseUrl;
    private array $config;

    public function __construct(string $baseUrl = "http://127.0.0.1:8080")
    {
        $this->baseUrl = rtrim($baseUrl, "/");
        $this->config = [];
    }

    /**
     * Get a session cookie by logging in with CSRF token extraction.
     * Reuses pattern from performance_benchmark.php lines 52-90.
     */
    public function getSessionCookie(string $username, string $password): string
    {
        // First request: get login page to extract CSRF token
        $ch = curl_init($this->baseUrl . "/auth/login");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $resp = curl_exec($ch);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headers = substr($resp, 0, $headerSize);
        $body = substr($resp, $headerSize);

        // Extract session cookie
        preg_match("/Set-Cookie:\s*([^=]+=[^;]+)/mi", $headers, $cookieMatch);
        $sessionCookie = $cookieMatch[1] ?? "";

        // Extract CSRF token
        preg_match('/name="csrf_token" value="([^"]+)"/', $body, $tokenMatch);
        $csrfToken = $tokenMatch[1] ?? "";
        curl_close($ch);

        if (!$csrfToken) {
            return "";
        }

        // Second request: POST login with CSRF token
        $ch = curl_init($this->baseUrl . "/auth/login");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                "username" => $username,
                "password" => $password,
                "csrf_token" => $csrfToken,
            ]),
            CURLOPT_COOKIE => $sessionCookie,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $resp = curl_exec($ch);
        preg_match("/^Set-Cookie:\s*([^=]+=[^;]+)/mi", $resp, $m);
        $authCookie = $m[1] ?? $sessionCookie;
        curl_close($ch);

        return $authCookie;
    }

    /**
     * Benchmark a single page with X-Bench header capture.
     * Returns array with timing, size, HTTP code, and DB metrics.
     */
    public function benchmarkPage(
        string $path,
        string $cookie = "",
        int $timeout = 30,
    ): array {
        $url = $this->baseUrl . $path;
        $benchUrl = $url . (strpos($url, "?") === false ? "?_bench=1" : "&_bench=1");

        $ch = curl_init($benchUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
        ]);

        if ($cookie) {
            curl_setopt($ch, CURLOPT_COOKIE, $cookie);
        }

        // Capture X-Bench headers via HEADERFUNCTION
        $benchHeaders = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $header) use (&$benchHeaders) {
            $len = strlen($header);
            if (str_starts_with($header, "X-Bench-")) {
                $parts = explode(": ", $header, 2);
                if (count($parts) === 2) {
                    $key = str_replace("X-Bench-", "", trim($parts[0]));
                    $benchHeaders[$key] = trim($parts[1]);
                }
            }
            return $len;
        });

        $start = microtime(true);
        $resp = curl_exec($ch);
        $totalTime = microtime(true) - $start;

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $size = strlen($resp);
        $connectTime = curl_getinfo($ch, CURLINFO_CONNECT_TIME);
        $startTransferTime = curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME);
        curl_close($ch);

        return [
            "url" => $url,
            "http_code" => $httpCode,
            "total_time_ms" => round($totalTime * 1000, 2),
            "connect_time_ms" => round($connectTime * 1000, 2),
            "ttfb_ms" => round(($startTransferTime - $connectTime) * 1000, 2),
            "size_bytes" => $size,
            "size_kb" => round($size / 1024, 1),
            "query_count" => isset($benchHeaders["Query-Count"]) ? (int) $benchHeaders["Query-Count"] : null,
            "query_time_ms" => isset($benchHeaders["Query-Time"]) ? (float) $benchHeaders["Query-Time"] : null,
            "slow_queries" => isset($benchHeaders["Slow-Queries"]) ? json_decode($benchHeaders["Slow-Queries"], true) : [],
            "exec_time_ms" => isset($benchHeaders["Exec-Time"]) ? (float) $benchHeaders["Exec-Time"] : null,
            "bench_headers_raw" => $benchHeaders,
        ];
    }

    /**
     * Benchmark a page N times and return aggregated statistics.
     */
    public function benchmarkRepeated(
        string $path,
        string $cookie = "",
        int $repeats = 3,
        int $timeout = 30,
    ): array {
        $results = [];
        for ($i = 0; $i < $repeats; $i++) {
            $results[] = $this->benchmarkPage($path, $cookie, $timeout);
        }

        $times = array_column($results, "total_time_ms");
        $sizes = array_column($results, "size_bytes");
        $codes = array_column($results, "http_code");
        $queries = array_column($results, "query_count");
        $queryTimes = array_column($results, "query_time_ms");

        return [
            "path" => $path,
            "repeats" => $repeats,
            "avg_ms" => round(array_sum($times) / count($times), 1),
            "min_ms" => round(min($times), 1),
            "max_ms" => round(max($times), 1),
            "p50_ms" => self::percentile($times, 50),
            "p90_ms" => self::percentile($times, 90),
            "p95_ms" => self::percentile($times, 95),
            "p99_ms" => self::percentile($times, 99),
            "avg_size_kb" => round(array_sum($sizes) / count($sizes) / 1024, 1),
            "http_code" => max($codes),
            "avg_queries" => $queries[0] !== null ? round(array_sum(array_filter($queries, fn($v) => $v !== null)) / count(array_filter($queries, fn($v) => $v !== null)), 1) : null,
            "avg_query_time_ms" => $queryTimes[0] !== null ? round(array_sum(array_filter($queryTimes, fn($v) => $v !== null)) / count(array_filter($queryTimes, fn($v) => $v !== null)), 2) : null,
            "raw_results" => $results,
        ];
    }

    /**
     * Get the base URL.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    // ----------------------------------------------------------------
    // Static utility methods
    // ----------------------------------------------------------------

    /**
     * Calculate percentile from array of values.
     */
    public static function percentile(array $values, int $percentile): float
    {
        if (empty($values)) {
            return 0.0;
        }
        sort($values);
        $index = ceil(($percentile / 100) * count($values)) - 1;
        return round($values[max(0, (int) $index)], 1);
    }

    /**
     * Compute statistics for multiple benchmark results.
     */
    public static function computeStats(array $results): array
    {
        $times = array_column($results, "total_time_ms");
        return [
            "count" => count($results),
            "avg_ms" => round(array_sum($times) / count($times), 1),
            "min_ms" => round(min($times), 1),
            "max_ms" => round(max($times), 1),
            "p50_ms" => self::percentile($times, 50),
            "p90_ms" => self::percentile($times, 90),
            "p95_ms" => self::percentile($times, 95),
            "p99_ms" => self::percentile($times, 99),
            "stddev_ms" => self::stddev($times),
        ];
    }

    /**
     * Calculate standard deviation.
     */
    public static function stddev(array $values): float
    {
        $n = count($values);
        if ($n < 2) return 0.0;
        $mean = array_sum($values) / $n;
        $variance = 0.0;
        foreach ($values as $v) {
            $variance += ($v - $mean) ** 2;
        }
        return round(sqrt($variance / ($n - 1)), 2);
    }

    /**
     * Print a formatted benchmark results table.
     */
    public static function printResultsTable(array $results, string $title = "Results"): void
    {
        echo "\n--- {$title} ---\n";
        echo str_pad("Page", 30) . " " . str_pad("Avg(ms)", 10) . " " .
             str_pad("P95(ms)", 10) . " " . str_pad("Size(KB)", 10) . " " .
             str_pad("Queries", 10) . " " . str_pad("HTTP", 6) . "\n";
        echo str_repeat("-", 76) . "\n";

        foreach ($results as $r) {
            $label = isset($r["label"]) ? $r["label"] : $r["path"];
            $status = $r["http_code"] === 200 ? "OK" : (string) $r["http_code"];
            printf(
                "  %-28s %8.0f %8.0f %9s %8s %6s\n",
                mb_substr($label, 0, 28),
                $r["avg_ms"],
                $r["p95_ms"],
                $r["avg_size_kb"] . " KB",
                $r["avg_queries"] !== null ? (string) $r["avg_queries"] : "-",
                $status,
            );
        }
    }

    /**
     * Save results to JSON file.
     */
    public static function saveJson(array $data, string $filePath): void
    {
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents(
            $filePath,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Load results from JSON file.
     */
    public static function loadJson(string $filePath): ?array
    {
        if (!is_file($filePath)) {
            return null;
        }
        $data = json_decode(file_get_contents($filePath), true);
        return is_array($data) ? $data : null;
    }
}
