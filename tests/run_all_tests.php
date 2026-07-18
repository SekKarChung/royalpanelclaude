<?php
/**
 * RoyalPanel - Third-Party API Resiliency & Idempotency Test Suite
 *
 * This test suite validates how your SMM panel handles upstream provider failures.
 * It performs code review analysis and live tests against a mock provider server.
 *
 * Tests:
 *   1. Drop-Out / Double-Order - Timeout during order submission
 *   2. Rate-Limit Handling     - 429 Too Many Requests
 *   3. Service Sync Logic      - Price/ID/removal changes
 *
 * Usage:
 *   php tests/run_all_tests.php
 *
 * For live tests against mock provider:
 *   Terminal 1: php -S 127.0.0.1:9801 tests/mock/mock_provider.php
 *   Terminal 2: php tests/run_all_tests.php
 */

echo "
╔══════════════════════════════════════════════════════════════╗
║  RoyalPanel Third-Party API Resiliency & Idempotency Tests  ║
╚══════════════════════════════════════════════════════════════╝
";
echo "Date: " . date("Y-m-d H:i:s") . "\n";
echo "PHP Version: " . PHP_VERSION . "\n";
echo "Memory Limit: " . ini_get("memory_limit") . "\n";
echo str_repeat("-", 60) . "\n\n";

// Check if mock provider is running
$mockPort = 9801;
$fp = @fsockopen("127.0.0.1", $mockPort, $errno, $errstr, 1);
$mockRunning = $fp !== false;
if ($fp) {
    fclose($fp);
}

if ($mockRunning) {
    echo "[INFO] Mock provider detected on port $mockPort - live tests enabled\n\n";
    // Reset mock state
    $stateFile = __DIR__ . "/mock/mock_state.json";
    if (is_file($stateFile)) {
        unlink($stateFile);
        echo "[INFO] Mock state reset\n\n";
    }
} else {
    echo "[INFO] Mock provider NOT detected on port $mockPort\n";
    echo "[INFO] Start it with: php -S 127.0.0.1:$mockPort tests/mock/mock_provider.php\n";
    echo "[INFO] Only code review tests will run for rate limit checks\n\n";
}

// Note: Tests use code review analysis (no live cURL calls to unreachable hosts)

$totalPassed = 0;
$totalFailed = 0;
$allResults = [];

// ============================================================================
// FIX VERIFICATION (always runs - code review only)
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  FIX VERIFICATION - Validating all applied fixes\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$resultFix = require __DIR__ . "/test_fixes_verified.php";
$allResults["Fix Verification"] = $resultFix;
if ($resultFix === 0) {
    echo "\n✓ Fix Verification: ALL FIXES CONFIRMED\n";
} else {
    $totalFailed += $resultFix;
    echo "\n✗ Fix Verification: $resultFix checks FAILED\n";
}
echo "\n";

// ============================================================================
// TEST 1: Drop-Out / Double-Order
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  TEST 1: Drop-Out / Double-Order Vulnerability\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$result1 = require __DIR__ . "/test_dropout.php";
$allResults["Drop-Out / Double-Order"] = $result1;
if ($result1 === 0) {
    echo "\n✓ Drop-Out test: PASSED (no vulnerabilities found)\n";
} else {
    $totalFailed += $result1;
    echo "\n✗ Drop-Out test: $result1 assertions FAILED (vulnerabilities found)\n";
}
echo "\n";

// ============================================================================
// TEST 2: Rate-Limit Handling
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  TEST 2: Rate-Limit Handling (429)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Reset mock state for this test
if ($mockRunning) {
    $stateFile = __DIR__ . "/mock/mock_state.json";
    file_put_contents($stateFile, json_encode(["mode" => "rate_limit"]));
}

$result2 = require __DIR__ . "/test_rate_limit.php";
$allResults["Rate-Limit Handling"] = $result2;
if ($result2 === 0) {
    echo "\n✓ Rate-Limit test: PASSED (no vulnerabilities found)\n";
} else {
    $totalFailed += $result2;
    echo "\n✗ Rate-Limit test: $result2 assertions FAILED (vulnerabilities found)\n";
}
echo "\n";

// ============================================================================
// TEST 3: Service Sync Logic
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  TEST 3: Service Sync Logic\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$result3 = require __DIR__ . "/test_service_sync.php";
$allResults["Service Sync Logic"] = $result3;
if ($result3 === 0) {
    echo "\n✓ Service Sync test: PASSED (no vulnerabilities found)\n";
} else {
    $totalFailed += $result3;
    echo "\n✗ Service Sync test: $result3 assertions FAILED (vulnerabilities found)\n";
}
echo "\n";

// ============================================================================
// TEST 4: Log Table Bloat & Maintenance
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  TEST 4: Log Table Bloat & Maintenance\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$result4 = require __DIR__ . "/log_table_bloat_maintenance_test.php";
$allResults["Log Table Bloat & Maintenance"] = $result4;
if ($result4 === 0) {
    echo "\n✓ Log Table Bloat & Maintenance: PASSED\n";
} else {
    $totalFailed += $result4;
    echo "\n✗ Log Table Bloat & Maintenance: $result4 checks FAILED\n";
}
echo "\n";

// ============================================================================
// TEST 5: Go-Live Checklist
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  TEST 5: SMM Panel Go-Live Checklist\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$result5 = require __DIR__ . "/go_live_checklist_test.php";
$allResults["Go-Live Checklist"] = $result5;
if ($result5 === 0) {
    echo "\n✓ Go-Live Checklist: PASSED (panel ready for deployment)\n";
} else {
    $totalFailed += $result5;
    echo "\n✗ Go-Live Checklist: $result5 checks FAILED\n";
}
echo "\n";

// ============================================================================
// FINAL SUMMARY
// ============================================================================
echo "══════════════════════════════════════════════════════════\n";
echo "  FINAL SUMMARY\n";
echo "══════════════════════════════════════════════════════════\n\n";

$totalTests = 0;
foreach ($allResults as $name => $failCount) {
    $status = $failCount === 0 ? "✓ PASS" : "✗ FAIL";
    echo "  $status - $name\n";
    $totalTests++;
}

echo "\n";
echo "  Tests Run: " . count($allResults) . " test suites\n";
echo "  Total Failures: $totalFailed assertions failed\n";
echo "\n";

if ($totalFailed > 0) {
    echo "  ⚠ VULNERABILITIES DETECTED - Review the individual test output above.\n";
    echo "  See the RECOMMENDATION sections at the end of each test file for fixes.\n";
} else {
    echo "  ✓ All tests passed. Your panel is resilient.\n";
}

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  To test against a live mock provider:                  ║\n";
echo "║  Terminal 1: php -S 127.0.0.1:9801 tests/mock/mock_provider.php ║\n";
echo "║  Terminal 2: php tests/run_all_tests.php                 ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n";

// A release gate must fail at the process level when any suite fails.  The
// previous runner printed failures but still exited with code 0, which let CI
// and deployment scripts treat a failed verification as a successful build.
exit($totalFailed === 0 ? 0 : 1);
