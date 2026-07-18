<?php
/**
 * API Endpoint Performance Benchmark
 *
 * Tests the client-facing API endpoints:
 * - action=balance (simple SELECT)
 * - action=services (multi-table JOIN)
 * - action=status (single row lookup)
 * - action=add (INSERT + UPDATE + duplicate check)
 *
 * Usage:
 *   php tests/load_testing/benchmark_api.php
 * Requires: PHP server running, test user with API key
 */

declare(strict_types=1);

require_once __DIR__ . "/LoadTestFramework.php";

$baseUrl = "http://127.0.0.1:8080";
$framework = new LoadTestFramework($baseUrl);
$results = [];

// ---- Setup: Create test user ----
$root = dirname(__DIR__, 2);
$config = require $root . "/int/config.php";

try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
        $config["db"]["user"],
        $config["db"]["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
} catch (Exception $e) {
    die("DB error: {$e->getMessage()}\n");
}

$testUser = "perf_api_" . bin2hex(random_bytes(4));
$apiKey = bin2hex(random_bytes(16));

$conn->prepare(
    "INSERT INTO clients SET first_name='Perf', last_name='API', username=:un, email=:em, password=:pw, balance=5000, register_date=NOW(), apikey=:ak, timezone='0', coustm_rate=0"
)->execute([
    "un" => $testUser,
    "em" => $testUser . "@test.local",
    "pw" => md5(sha1(md5("APIPass123!"))),
    "ak" => $apiKey,
]);
$userId = $conn->lastInsertId();
echo "Created test user: {$testUser} (API key: {$apiKey})\n";

// Get a service for order testing
$svc = $conn->query(
    "SELECT s.service_id, s.service_min, s.service_max, s.service_name,
            s.service_type, s.service_package, s.category_id, s.service_api,
            s.service_secret, c.category_type, c.category_secret
     FROM services s
     INNER JOIN categories c ON c.category_id = s.category_id
     WHERE s.service_type = '2'
     LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

if (!$svc) {
    echo "WARNING: No standard services found. Creating a basic service.\n";
    $catId = $conn->query("SELECT category_id FROM categories LIMIT 1")->fetchColumn();
    if (!$catId) {
        echo "ERROR: No categories exist. Cannot create test service.\n";
        exit(1);
    }
    $conn->prepare("INSERT INTO services SET service_name='Load Test Svc', category_id=:cid, service_type='2', service_min=10, service_max=10000, service_price=0.50, service_api=0")->execute(["cid" => $catId]);
    $svc = $conn->query("SELECT s.*, c.category_type, c.category_secret FROM services s INNER JOIN categories c ON c.category_id=s.category_id WHERE s.service_id=LAST_INSERT_ID()")->fetch(PDO::FETCH_ASSOC);
}

$serviceId = $svc["service_id"];
$orderId = null; // Will be set after first order

echo "\n======================================================================\n";
echo "  API ENDPOINT BENCHMARK\n";
echo "======================================================================\n\n";

/**
 * Benchmark an API call.
 */
function benchmarkApi(
    LoadTestFramework $fw,
    string $label,
    string $apiKey,
    array $params,
    int $repeats = 5,
): array {
    $times = [];
    $httpCodes = [];
    $bodySizes = [];

    for ($i = 0; $i < $repeats; $i++) {
        $params["key"] = $apiKey;
        $url = $fw->getBaseUrl() . "/api/v2";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($params),
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $start = microtime(true);
        $resp = curl_exec($ch);
        $time = (microtime(true) - $start) * 1000;
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $size = strlen($resp);
        curl_close($ch);

        $times[] = round($time, 2);
        $httpCodes[] = $httpCode;
        $bodySizes[] = $size;

        if ($i < $repeats - 1) usleep(200000);
    }

    return [
        "action" => $label,
        "repeats" => $repeats,
        "avg_ms" => round(array_sum($times) / count($times), 1),
        "min_ms" => round(min($times), 1),
        "max_ms" => round(max($times), 1),
        "p95_ms" => LoadTestFramework::percentile($times, 95),
        "avg_size_bytes" => round(array_sum($bodySizes) / count($bodySizes)),
        "http_codes" => $httpCodes,
    ];
}

// 1. Balance Check
echo "  Testing action=balance...\n";
$results[] = benchmarkApi($framework, "balance", $apiKey, [
    "action" => "balance",
], 5);

// 2. Services List
echo "  Testing action=services...\n";
$results[] = benchmarkApi($framework, "services", $apiKey, [
    "action" => "services",
], 5);

// 3. Order Status (will work once we place an order)
echo "  Testing action=status (before order)...\n";
$results[] = benchmarkApi($framework, "status", $apiKey, [
    "action" => "status",
    "order" => "999999",
], 3);

// 4. Place Order (action=add)
// Use a unique link to avoid duplicate detection
$uniqueLink = "https://example.com/api_bench/" . bin2hex(random_bytes(8));
echo "  Testing action=add (order placement)...\n";
$results[] = benchmarkApi($framework, "add", $apiKey, [
    "action" => "add",
    "service" => $serviceId,
    "quantity" => 50,
    "link" => $uniqueLink,
], 3);

// 5. Order Status (after placing order - should find the order)
echo "  Testing action=status (after order)...\n";
$results[] = benchmarkApi($framework, "status", $apiKey, [
    "action" => "status",
    "order" => "0", // Will return empty but tests the query path
], 3);

// ---- RESULTS ----
echo "\n--- API BENCHMARK RESULTS ---\n";
echo str_pad("Action", 25) . " " . str_pad("Avg(ms)", 10) . " " .
     str_pad("P95(ms)", 10) . " " . str_pad("Min(ms)", 10) . " " .
     str_pad("Max(ms)", 10) . " " . str_pad("Size(B)", 10) . " " . "HTTP\n";
echo str_repeat("-", 85) . "\n";

foreach ($results as $r) {
    printf(
        "  %-23s %8.0f %8.0f %8.0f %8.0f %8d %s\n",
        $r["action"],
        $r["avg_ms"],
        $r["p95_ms"],
        $r["min_ms"],
        $r["max_ms"],
        $r["avg_size_bytes"],
        max($r["http_codes"]),
    );
}

// Save results
LoadTestFramework::saveJson([
    "timestamp" => date("Y-m-d H:i:s"),
    "test_user" => $testUser,
    "api_key" => $apiKey,
    "results" => $results,
], __DIR__ . "/results/api_benchmark.json");
echo "\nResults saved.\n";

// Cleanup - remove test user and any orders created
$conn->prepare("DELETE FROM orders WHERE client_id=?")->execute([$userId]);
$conn->prepare("DELETE FROM client_report WHERE client_id=?")->execute([$userId]);
$conn->prepare("DELETE FROM clients WHERE client_id=?")->execute([$userId]);
echo "Test user and data cleaned up.\n";
