<?php
/**
 * Enhanced Single-User Performance Benchmark
 *
 * Measures load time, DB query count, query time, slow queries, and page size
 * for every page in the SMM panel. Uses X-Bench headers for DB instrumentation.
 *
 * Rebuild of full_performance_benchmark.php with enhanced metrics.
 *
 * Usage:
 *   php tests/load_testing/benchmark_single.php
 * Requires: PHP server running on http://127.0.0.1:8080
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

$testUser = "perf_bench_" . bin2hex(random_bytes(4));
$conn->prepare(
    "INSERT INTO clients SET first_name='Perf', last_name='Bench', username=:un, email=:em, password=:pw, balance=1000, register_date=NOW(), apikey=:ak, timezone='0'"
)->execute([
    "un" => $testUser,
    "em" => $testUser . "@test.local",
    "pw" => md5(sha1(md5("BenchPass123!"))),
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
echo "Created test user: {$testUser}\n";

// Login
$sessionCookie = $framework->getSessionCookie($testUser, "BenchPass123!");
if (!$sessionCookie) {
    echo "WARNING: Could not log in. Auth-required pages will show redirects.\n";
}

echo "\n======================================================================\n";
echo "  SINGLE-USER PERFORMANCE BENCHMARK (Instrumented with X-Bench)\n";
echo "======================================================================\n\n";

// ---- PUBLIC PAGES ----
echo "--- PUBLIC PAGES ---\n";
$publicPages = [
    "/" => "Home Page",
    "/auth/login" => "Login Page",
    "/auth/signup" => "Signup Page",
    "/auth/resetpassword" => "Reset Password",
    "/blog" => "Blog",
    "/terms" => "Terms",
];

foreach ($publicPages as $path => $label) {
    $r = $framework->benchmarkRepeated($path, "", 3);
    $r["label"] = $label;
    $results[] = $r;
}
LoadTestFramework::printResultsTable(array_slice($results, -count($publicPages)), "PUBLIC PAGES");

// ---- AUTHENTICATED FRONTEND PAGES ----
echo "\n--- AUTHENTICATED FRONTEND ---\n";
$authPages = [
    "/" => "Dashboard",
    "/services" => "Services",
    "/neworder" => "New Order",
    "/orders" => "Orders",
    "/addfunds" => "Add Funds",
    "/account" => "Account",
    "/tickets" => "Tickets",
    "/affiliates" => "Affiliates",
    "/massorder" => "Mass Order",
    "/transferfunds" => "Transfers",
    "/subscriptions" => "Subscriptions",
    "/dripfeeds" => "Dripfeeds",
    "/refill" => "Refill",
    "/api" => "API Docs",
    "/funds-load-history" => "Funds History",
    "/kupon" => "Coupons",
];

foreach ($authPages as $path => $label) {
    $r = $framework->benchmarkRepeated($path, $sessionCookie, 3);
    $r["label"] = $label;
    $results[] = $r;
}
LoadTestFramework::printResultsTable(array_slice($results, -count($authPages)), "AUTHENTICATED FRONTEND");

// ---- ADMIN BACKEND PAGES ----
echo "\n--- ADMIN BACKEND ---\n";
$adminPages = [
    "/admin" => "Dashboard",
    "/admin/clients" => "Clients",
    "/admin/orders" => "Orders",
    "/admin/services" => "Services",
    "/admin/payments" => "Payments",
    "/admin/settings" => "Settings",
    "/admin/tickets" => "Tickets",
    "/admin/subscriptions" => "Subscriptions",
    "/admin/dripfeeds" => "Dripfeeds",
    "/admin/reports" => "Reports",
    "/admin/appearance" => "Appearance",
    "/admin/broadcasts" => "Broadcasts",
    "/admin/child-panels" => "Child Panels",
    "/admin/manager" => "Manager",
    "/admin/account" => "Account",
    "/admin/logs" => "Logs",
    "/admin/kuponlar" => "Coupons",
    "/admin/refill" => "Refill",
    "/admin/tasks" => "Tasks",
    "/admin/update-prices" => "Update Prices",
    "/admin/cron-sync" => "Cron Sync",
    "/admin/provider_logs" => "Provider Logs",
    "/admin/guard_logs" => "Guard Logs",
    "/admin/smmpanel_code" => "SMM Code",
];

foreach ($adminPages as $path => $label) {
    $r = $framework->benchmarkRepeated($path, $sessionCookie, 3);
    $r["label"] = $label;
    $results[] = $r;
}
LoadTestFramework::printResultsTable(array_slice($results, -count($adminPages)), "ADMIN BACKEND");

// ---- CRON ENDPOINTS ----
echo "\n--- CRON ENDPOINTS ---\n";
$cronPages = [
    "/core/module/client/cron/api_orders.php?key={$config["cron_secret_key"]}" => "API Orders",
    "/core/module/client/cron/dripfeed.php?key={$config["cron_secret_key"]}" => "Dripfeed",
    "/core/module/client/cron/refill.php?key={$config["cron_secret_key"]}" => "Refill",
    "/core/module/client/cron/providers.php?key={$config["cron_secret_key"]}" => "Providers",
    "/core/module/client/cron/sync.php?key={$config["cron_secret_key"]}" => "Sync",
    "/core/module/client/cron/expire_payments.php?key={$config["cron_secret_key"]}" => "Expire Payments",
    "/core/module/client/cron/balance_alert.php?key={$config["cron_secret_key"]}" => "Balance Alert",
];

foreach ($cronPages as $path => $label) {
    $r = $framework->benchmarkRepeated($path, "", 3);
    $r["label"] = $label;
    $results[] = $r;
}
LoadTestFramework::printResultsTable(array_slice($results, -count($cronPages)), "CRON ENDPOINTS");

// ---- SUMMARY ----
echo "\n======================================================================\n";
echo "  PERFORMANCE SUMMARY\n";
echo "======================================================================\n";

// Grade
$fast = count(array_filter($results, fn($r) => $r["avg_ms"] < 1000));
$medium = count(array_filter($results, fn($r) => $r["avg_ms"] >= 1000 && $r["avg_ms"] < 3000));
$slow = count(array_filter($results, fn($r) => $r["avg_ms"] >= 3000));
$avgAll = round(array_sum(array_column($results, "avg_ms")) / count($results), 1);

echo "\n  Total pages: " . count($results) . "\n";
echo "  Fast    (< 1 sec):  {$fast}\n";
echo "  Medium  (1-3 sec):  {$medium}\n";
echo "  Slow    (> 3 sec):  {$slow}\n";
echo "  Average load time:  {$avgAll} ms\n\n";

// Top 10 slowest
usort($results, fn($a, $b) => $b["avg_ms"] - $a["avg_ms"]);
echo "--- TOP 10 SLOWEST PAGES ---\n";
foreach (array_slice($results, 0, 10) as $i => $r) {
    $icon = $r["avg_ms"] < 1000 ? " " : ($r["avg_ms"] < 3000 ? "~" : "!");
    printf("  %2d. %-30s %s %6d ms  %5s KB  %3s queries\n",
        $i + 1, $r["label"] ?? $r["path"], $icon,
        (int) $r["avg_ms"],
        $r["avg_size_kb"],
        $r["avg_queries"] ?? "-"
    );
}

// Top 10 by query count
usort($results, fn($a, $b) => ($b["avg_queries"] ?? 0) - ($a["avg_queries"] ?? 0));
echo "\n--- TOP 10 BY QUERY COUNT ---\n";
foreach (array_slice($results, 0, 10) as $i => $r) {
    if ($r["avg_queries"] === null) continue;
    printf("  %2d. %-30s %3s queries  %6d ms\n",
        $i + 1, $r["label"] ?? $r["path"],
        $r["avg_queries"],
        (int) $r["avg_ms"]
    );
}

// Overall grade
$totalSlow = count(array_filter($results, fn($r) => $r["avg_ms"] >= 3000));
if ($totalSlow === 0 && $avgAll < 500) {
    echo "\nGRADE: EXCELLENT — All pages under 500ms average\n";
} elseif ($totalSlow === 0) {
    echo "\nGRADE: GOOD — No slow pages\n";
} elseif ($totalSlow <= 3) {
    echo "\nGRADE: ACCEPTABLE — {$totalSlow} slow pages, consider optimization\n";
} else {
    echo "\nGRADE: NEEDS OPTIMIZATION — {$totalSlow} slow pages found\n";
}

// ---- SAVE RESULTS ----
$outputFile = __DIR__ . "/results/baseline.json";
$saveData = [
    "timestamp" => date("Y-m-d H:i:s"),
    "test_user" => $testUser,
    "total_pages" => count($results),
    "fast" => $fast,
    "medium" => $medium,
    "slow" => $slow,
    "average_ms" => $avgAll,
    "results" => [],
];
// Strip raw results to keep file manageable
foreach ($results as $r) {
    $entry = $r;
    unset($entry["raw_results"]);
    $saveData["results"][] = $entry;
}

LoadTestFramework::saveJson($saveData, $outputFile);
echo "\nResults saved to: {$outputFile}\n";

// Cleanup test user
$conn->prepare("DELETE FROM clients WHERE username=?")->execute([$testUser]);
echo "Test user cleaned up.\n";

echo "\n======================================================================\n";
