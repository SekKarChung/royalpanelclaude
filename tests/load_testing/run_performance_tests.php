<?php
/**
 * Run-All Performance Tests Orchestrator
 *
 * Master script that runs all performance/load tests in order:
 * 1. Verify prerequisites
 * 2. Seed test data
 * 3. Single-user baseline benchmark
 * 4. AJAX endpoint benchmark
 * 5. API endpoint benchmark
 * 6. k6 concurrent load scenarios
 * 7. Playwright browser rendering tests
 * 8. Generate unified report
 * 9. Cleanup test data
 *
 * Usage:
 *   php tests/load_testing/run_performance_tests.php
 *   npm run test:perf:all
 */

declare(strict_types=1);

echo "
╔══════════════════════════════════════════════════════════════╗
║     RoyalPanel Performance & Load Test Suite                ║
╚══════════════════════════════════════════════════════════════╝
";
echo "Date: " . date("Y-m-d H:i:s") . "\n";
echo "PHP Version: " . PHP_VERSION . "\n";
echo "Memory Limit: " . ini_get("memory_limit") . "\n";
echo str_repeat("-", 60) . "\n\n";

$baseUrl = "http://127.0.0.1:8080";
$testDir = __DIR__;
$resultsDir = $testDir . "/results";
$startTime = microtime(true);
$results = [];

// Ensure results directory
if (!is_dir($resultsDir)) {
    mkdir($resultsDir, 0777, true);
}

// ============================================================
// STEP 0: Verify Prerequisites
// ============================================================
echo "━━━ STEP 0: Verifying Prerequisites ━━━\n";

// Check PHP server
$ch = curl_init($baseUrl . "/");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    echo "[ERROR] PHP server not running on {$baseUrl}\n";
    echo "  Start with: php -S 127.0.0.1:8080\n";
    echo "  Or run:     .\\start_royalpanel.ps1\n";
    exit(1);
}
echo "[OK] PHP server running on {$baseUrl}\n";

// Check MySQL
try {
    $root = dirname(__DIR__, 2);
    $config = require $root . "/int/config.php";
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
        $config["db"]["user"],
        $config["db"]["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    echo "[OK] MySQL connection verified\n";
} catch (Exception $e) {
    echo "[ERROR] MySQL connection failed: {$e->getMessage()}\n";
    exit(1);
}

// Check X-Bench headers
$ch = curl_init($baseUrl . "/?_bench=1");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 5]);
$resp = curl_exec($ch);
$hasBench = stripos($resp, "X-Bench-Query-Count") !== false;
curl_close($ch);

if (!$hasBench) {
    echo "[WARN] X-Bench headers not found. DB metrics will be unavailable.\n";
    echo "  Check that index.php was modified with the benchmark header code.\n";
} else {
    echo "[OK] X-Bench instrumentation headers detected\n";
}

echo "\n";

// ============================================================
// STEP 1: Seed Test Data
// ============================================================
echo "━━━ STEP 1: Seeding Test Data ━━━\n";
$seedScript = $testDir . "/seed_data.php";
if (is_file($seedScript)) {
    passthru("php \"{$seedScript}\" 50");
    $results["seed_data"] = true;
} else {
    echo "[WARN] seed_data.php not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 2: Single-User Baseline
// ============================================================
echo "━━━ STEP 2: Single-User Baseline Benchmark ━━━\n";
$baselineScript = $testDir . "/benchmark_single.php";
if (is_file($baselineScript)) {
    $start = microtime(true);
    passthru("php \"{$baselineScript}\"");
    $elapsed = round(microtime(true) - $start, 1);
    echo "  [OK] Baseline completed in {$elapsed}s\n";
    $results["baseline"] = true;
} else {
    echo "[WARN] benchmark_single.php not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 3: AJAX Benchmark
// ============================================================
echo "━━━ STEP 3: AJAX Endpoint Benchmark ━━━\n";
$ajaxScript = $testDir . "/benchmark_ajax.php";
if (is_file($ajaxScript)) {
    $start = microtime(true);
    passthru("php \"{$ajaxScript}\"");
    $elapsed = round(microtime(true) - $start, 1);
    echo "  [OK] AJAX benchmark completed in {$elapsed}s\n";
    $results["ajax_benchmark"] = true;
} else {
    echo "[WARN] benchmark_ajax.php not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 4: API Benchmark
// ============================================================
echo "━━━ STEP 4: API Endpoint Benchmark ━━━\n";
$apiScript = $testDir . "/benchmark_api.php";
if (is_file($apiScript)) {
    $start = microtime(true);
    passthru("php \"{$apiScript}\"");
    $elapsed = round(microtime(true) - $start, 1);
    echo "  [OK] API benchmark completed in {$elapsed}s\n";
    $results["api_benchmark"] = true;
} else {
    echo "[WARN] benchmark_api.php not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 5: k6 Concurrent Load Scenarios
// ============================================================
echo "━━━ STEP 5: k6 Concurrent Load Testing ━━━\n";
$k6Runner = $testDir . "/run_k6_scenarios.ps1";
if (is_file($k6Runner)) {
    echo "[INFO] Starting k6 scenarios...\n";
    echo "[NOTE] This will take significant time (30-60 minutes for full suite).\n";
    echo "[NOTE] To run separately: powershell -File \"{$k6Runner}\"\n";
    echo "[INFO] Skipping in full suite — run manually or use: npm run test:perf:k6\n";

    // Ask if user wants to run k6 scenarios
    $results["k6_scenarios"] = "skipped";
} else {
    echo "[WARN] run_k6_scenarios.ps1 not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 6: Playwright Browser Tests
// ============================================================
echo "━━━ STEP 6: Playwright Browser Rendering Tests ━━━\n";
$projectRoot = dirname(__DIR__, 2);
$playwrightConfig = $projectRoot . "/tests/e2e/playwright.perf.config.js";
if (is_file($playwrightConfig)) {
    echo "[INFO] Running Playwright performance tests...\n";
    $start = microtime(true);
    // Check if npx playwright is available
    $whichPlaywright = trim(shell_exec("where playwright 2>nul") ?: "");
    if ($whichPlaywright || is_file($projectRoot . "/node_modules/.bin/playwright")) {
        $cmd = "cd \"{$projectRoot}\" && npx playwright test -c tests/e2e/playwright.perf.config.js 2>&1";
        $output = shell_exec($cmd);
        echo $output;
        $elapsed = round(microtime(true) - $start, 1);
        echo "  [OK] Playwright tests completed in {$elapsed}s\n";
        $results["playwright"] = true;
    } else {
        echo "[WARN] Playwright not installed. Run: npm install\n";
        echo "[INFO] Skipping — run separately: npm run test:perf:playwright\n";
        $results["playwright"] = "skipped";
    }
} else {
    echo "[WARN] playwright.perf.config.js not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 7: Generate Report
// ============================================================
echo "━━━ STEP 7: Generating Report ━━━\n";
$reportScript = $testDir . "/generate_report.php";
if (is_file($reportScript)) {
    passthru("php \"{$reportScript}\"");
    $results["report"] = true;
} else {
    echo "[WARN] generate_report.php not found — skipping\n";
}
echo "\n";

// ============================================================
// STEP 8: Cleanup
// ============================================================
echo "━━━ STEP 8: Cleaning Up Test Data ━━━\n";
if (is_file($seedScript)) {
    passthru("php \"{$seedScript}\" --cleanup");
}
echo "\n";

// ============================================================
// SUMMARY
// ============================================================
$totalTime = round(microtime(true) - $startTime, 1);
echo str_repeat("=", 60) . "\n";
echo "  PERFORMANCE TEST SUITE COMPLETE\n";
echo str_repeat("=", 60) . "\n\n";

echo "  Duration: {$totalTime}s\n";
echo "  Results directory: {$resultsDir}\n\n";

// List result files
$resultFiles = glob("{$resultsDir}/*.{json,csv,html}", GLOB_BRACE);
if (!empty($resultFiles)) {
    echo "  Generated files:\n";
    foreach ($resultFiles as $f) {
        $size = round(filesize($f) / 1024, 1);
        echo "    - " . basename($f) . " ({$size} KB)\n";
    }
}

echo "\n  Open the HTML report in a browser to view results.\n";
echo "\n" . str_repeat("=", 60) . "\n";

// Save run summary
$summary = [
    "timestamp" => date("Y-m-d H:i:s"),
    "duration_sec" => $totalTime,
    "php_version" => PHP_VERSION,
    "steps_completed" => $results,
    "files_generated" => array_map("basename", $resultFiles),
];
file_put_contents(
    $resultsDir . "/last_run.json",
    json_encode($summary, JSON_PRETTY_PRINT),
);
