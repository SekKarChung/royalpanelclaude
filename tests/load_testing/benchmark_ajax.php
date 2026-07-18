<?php
/**
 * AJAX Endpoint Performance Benchmark
 *
 * Tests critical AJAX endpoints under single-user conditions:
 * - services_list (category browsing)
 * - service_detail
 * - service_search
 * - service_price
 *
 * Usage:
 *   php tests/load_testing/benchmark_ajax.php
 * Requires: PHP server running, test user with valid session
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

$testUser = "perf_ajax_" . bin2hex(random_bytes(4));
$conn->prepare(
    "INSERT INTO clients SET first_name='Perf', last_name='Ajax', username=:un, email=:em, password=:pw, balance=1000, register_date=NOW(), apikey=:ak, timezone='0'"
)->execute([
    "un" => $testUser,
    "em" => $testUser . "@test.local",
    "pw" => md5(sha1(md5("AjaxPass123!"))),
    "ak" => bin2hex(random_bytes(16)),
]);
$userId = $conn->lastInsertId();
$conn->prepare("UPDATE clients SET access=:acc WHERE client_id=:id")->execute([
    "acc" => json_encode([
        "admin_access" => true, "users" => true, "orders" => true,
        "services" => true, "payments" => true, "tickets" => true,
        "subscriptions" => true, "dripfeed" => true, "reports" => true,
        "settings" => true,
    ]),
    "id" => $userId,
]);

// Get a service and category for testing
$svc = $conn->query("SELECT service_id, category_id FROM services LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$serviceId = $svc ? $svc["service_id"] : 1;
$categoryId = $svc ? $svc["category_id"] : 1;

echo "Created test user: {$testUser}\n";

// Login and get CSRF token
$sessionCookie = $framework->getSessionCookie($testUser, "AjaxPass123!");
if (!$sessionCookie) {
    echo "ERROR: Login failed. Cannot proceed.\n";
    $conn->prepare("DELETE FROM clients WHERE username=?")->execute([$testUser]);
    exit(1);
}

// Need to also get CSRF token for AJAX requests
// Access neworder with session cookie, following redirects
$ch = curl_init($baseUrl . "/neworder");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIE => $sessionCookie,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 3,
    CURLOPT_TIMEOUT => 10,
]);
$body = curl_exec($ch);
$neworderHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($neworderHttp !== 200) {
    echo "WARNING: neworder returned HTTP {$neworderHttp} (session may have failed)\n";
}

preg_match('/name="csrf_token" value="([^"]+)"/', $body, $m);
$csrfToken = $m[1] ?? "";

// Fallback: try login page for CSRF
if (!$csrfToken) {
    $ch = curl_init($baseUrl . "/auth/login");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    $loginBody = curl_exec($ch);
    curl_close($ch);
    preg_match('/name="csrf_token" value="([^"]+)"/', $loginBody, $m);
    $csrfToken = $m[1] ?? "";
}
if (!$csrfToken) {
    echo "ERROR: Could not extract CSRF token.\n";
    $conn->prepare("DELETE FROM clients WHERE username=?")->execute([$testUser]);
    exit(1);
}

echo "\n======================================================================\n";
echo "  AJAX ENDPOINT BENCHMARK\n";
echo "======================================================================\n\n";

/**
 * Benchmark an AJAX POST endpoint.
 */
function benchmarkAjax(
    LoadTestFramework $fw,
    string $action,
    array $postData,
    string $cookie,
    string $csrfToken,
    int $repeats = 5,
): array {
    $times = [];
    $queryCounts = [];
    $httpCodes = [];
    $errors = [];

    for ($i = 0; $i < $repeats; $i++) {
        $postData["csrf_token"] = $csrfToken;
        $url = $fw->getBaseUrl() . "/ajax_data?_bench=1";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($postData),
            CURLOPT_COOKIE => $cookie,
            CURLOPT_TIMEOUT => 15,
        ]);

        // Capture X-Bench headers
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
        $time = (microtime(true) - $start) * 1000;
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $times[] = round($time, 2);
        $queryCounts[] = isset($benchHeaders["Query-Count"]) ? (int) $benchHeaders["Query-Count"] : null;
        $httpCodes[] = $httpCode;

        if ($httpCode >= 400) {
            $errors[] = "HTTP {$httpCode}";
        }

        // Small delay between requests
        if ($i < $repeats - 1) usleep(200000); // 200ms
    }

    return [
        "action" => $action,
        "repeats" => $repeats,
        "avg_ms" => round(array_sum($times) / count($times), 1),
        "min_ms" => round(min($times), 1),
        "max_ms" => round(max($times), 1),
        "p95_ms" => LoadTestFramework::percentile($times, 95),
        "avg_queries" => !empty(array_filter($queryCounts, fn($v) => $v !== null))
            ? round(array_sum(array_filter($queryCounts, fn($v) => $v !== null)) / count(array_filter($queryCounts, fn($v) => $v !== null)), 1)
            : null,
        "http_codes" => $httpCodes,
        "errors" => $errors,
    ];
}

// Test 1: services_list with category
echo "  Testing services_list...\n";
$results[] = benchmarkAjax($framework, "services_list", [
    "action" => "services_list",
    "category" => $categoryId,
], $sessionCookie, $csrfToken);

// Test 2: service_detail
echo "  Testing service_detail...\n";
$results[] = benchmarkAjax($framework, "service_detail", [
    "action" => "service_detail",
    "service" => $serviceId,
], $sessionCookie, $csrfToken);

// Test 3: service_search
echo "  Testing service_search...\n";
$results[] = benchmarkAjax($framework, "service_search", [
    "action" => "service_search",
    "search" => "test",
], $sessionCookie, $csrfToken);

// Test 4: service_price
echo "  Testing service_price...\n";
$results[] = benchmarkAjax($framework, "service_price", [
    "action" => "service_price",
    "service" => $serviceId,
    "quantity" => 100,
], $sessionCookie, $csrfToken);

// ---- RESULTS ----
echo "\n--- AJAX BENCHMARK RESULTS ---\n";
echo str_pad("Action", 25) . " " . str_pad("Avg(ms)", 10) . " " .
     str_pad("P95(ms)", 10) . " " . str_pad("Min(ms)", 10) . " " .
     str_pad("Max(ms)", 10) . " " . str_pad("Queries", 10) . " " . "Errors\n";
echo str_repeat("-", 85) . "\n";

foreach ($results as $r) {
    $errStr = !empty($r["errors"]) ? implode(", ", $r["errors"]) : "0";
    printf(
        "  %-23s %8.0f %8.0f %8.0f %8.0f %8s %s\n",
        $r["action"],
        $r["avg_ms"],
        $r["p95_ms"],
        $r["min_ms"],
        $r["max_ms"],
        $r["avg_queries"] ?? "-",
        $errStr,
    );
}

// Save results
LoadTestFramework::saveJson([
    "timestamp" => date("Y-m-d H:i:s"),
    "test_user" => $testUser,
    "results" => $results,
], __DIR__ . "/results/ajax_benchmark.json");
echo "\nResults saved.\n";

// Cleanup
$conn->prepare("DELETE FROM clients WHERE username=?")->execute([$testUser]);
echo "Test user cleaned up.\n";
