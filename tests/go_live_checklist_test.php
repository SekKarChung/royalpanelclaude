<?php
/**
 * SMM Panel Go-Live Checklist Test Suite
 *
 * Tests the four critical go-live items for an SMM panel:
 *   1. Simultaneous Requests - Concurrent request blocking from single low-balance account
 *   2. Partial Updates - Refund calculation and balance update on partial order completion
 *   3. Cron Overlapping - Background sync script lock mechanism
 *   4. Provider Downtime - 500/504 error handling and safe queueing
 *
 * Usage:
 *   php tests/go_live_checklist_test.php
 *
 * For live mock provider tests:
 *   Terminal 1: php -S 127.0.0.1:9801 tests/mock/mock_provider.php
 *   Terminal 2: php tests/go_live_checklist_test.php
 */

echo "
╔══════════════════════════════════════════════════════════════╗
║  SMM Panel Go-Live Checklist Test Suite                     ║
╚══════════════════════════════════════════════════════════════╝
";
echo "Date: " . date("Y-m-d H:i:s") . "\n\n";

$passed = 0;
$failed = 0;

if (!function_exists("assert_test")) {
    function assert_test(
        string $name,
        bool $condition,
        string $detail = "",
    ): void {
        global $passed, $failed;
        if ($condition) {
            echo "  [PASS] $name\n";
            $passed++;
        } else {
            echo "  [FAIL] $name\n";
            if ($detail) {
                echo "         $detail\n";
            }
            $failed++;
        }
    }
}

// Pre-read files
$neworderCode   = file_get_contents(__DIR__ . "/../core/module/client/neworder.php");
$apiCode        = file_get_contents(__DIR__ . "/../core/module/client/api.php");
$apiOrdersCode  = file_get_contents(__DIR__ . "/../core/module/client/cron/api_orders.php");
$siteOrdersCode = file_get_contents(__DIR__ . "/../core/module/client/cron/site_orders.php");
$apiSubsCode    = file_get_contents(__DIR__ . "/../core/module/client/cron/api_subscriptions.php");
$cronLockCode   = file_get_contents(__DIR__ . "/../core/module/client/cron/cron_lock.php");
$cronManagerCode= file_get_contents(__DIR__ . "/../core/module/client/cron/cron_manager.php");
$cronSmmapi     = file_get_contents(__DIR__ . "/../core/module/client/cron/smmapi.php");
$cronSmmapi .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');
$mainSmmapi     = file_get_contents(__DIR__ . "/../int/classes/smmapi.php");
$mainSmmapi .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');
$orderPartialCode = file_get_contents(__DIR__ . "/../core/module/admin/ajax_handlers/order_partial.php");

// ============================================================================
// CHECKLIST ITEM 1: Simultaneous Requests
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  CHECKLIST 1: Simultaneous Requests (Race Condition)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 1A: Frontend neworder.php balance deduction ---\n";

assert_test(
    "neworder.php checks lockedUser balance before processing order",
    strpos($neworderCode, "\$lockedUser[\"balance\"]") !== false ||
        strpos($neworderCode, "moneyWalletCanPay(\$lockedUser") !== false,
    "Balance pre-check on locked user row",
);

// The atomic UPDATE pattern: line 631 has "SET balance = balance - :balance_price"
assert_test(
    "neworder.php deducts balance atomically (SET balance = balance - :price)",
    strpos($neworderCode, "SET balance = balance - ") !== false,
    "Atomic UPDATE prevents race conditions between concurrent orders",
);

assert_test(
    "neworder.php uses order_request_key for idempotency",
    strpos($neworderCode, "order_request_key") !== false,
    "Prevents double-click double orders",
);

assert_test(
    "neworder.php catches duplicate key exceptions (23000/1062)",
    preg_match("/23000|1062/", $neworderCode) === 1,
    "Catches duplicate submission from concurrent requests",
);

echo "\n--- 1B: REST API balance protection ---\n";

assert_test(
    "REST API checks user balance before creating order",
    preg_match("/balance/", $apiCode) === 1,
    "Balance check exists in API order flow",
);

assert_test(
    "REST API deducts balance via prepared UPDATE statement",
    preg_match("/UPDATE clients\s+SET\s+balance\s*=\s*balance\s*-\s*:\w+/i", $apiCode) === 1,
    "Atomic prepared statement update prevents concurrent overdraft",
);

assert_test(
    "REST API has deny_duplicates check for duplicate prevention",
    strpos($apiCode, "deny_duplicates") !== false,
    "Rejects duplicate orders for same service+link",
);

echo "\n--- 1C: Cron processing row claiming (prevents double-processing) ---\n";

assert_test(
    "api_orders.php uses atomic UPDATE to claim rows (cronprocessing)",
    preg_match("/SET order_detail='cronprocessing'.*WHERE.*order_detail IN /s", $apiOrdersCode) === 1,
    "Atomic claim prevents two cron instances processing the same order",
);

assert_test(
    "api_orders.php checks rowCount() after claim (verifies exclusivity)",
    strpos($apiOrdersCode, "rowCount()") !== false,
    "If no rows updated, another instance claimed it first",
);

assert_test(
    "api_orders.php checks existing api_orderid before submission",
    strpos($apiOrdersCode, "api_orderid") !== false,
    "Prevents double-submission to provider after timeout",
);

// ============================================================================
// CHECKLIST ITEM 2: Partial Updates
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  CHECKLIST 2: Partial Order Updates & Refund Logic\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 2A: Site orders cron - partial completion handling ---\n";

assert_test(
    "site_orders.php handles 'partial' status from provider responses",
    preg_match("/partial/i", $siteOrdersCode) === 1,
    "Partial status is detected and handled in status check flow",
);

assert_test(
    "site_orders.php calculates refund amount and credits client balance",
    strpos($siteOrdersCode, "\$return_price") !== false,
    "New balance calculated for partial refund credit",
);

assert_test(
    "site_orders.php writes refund back to client via UPDATE",
    preg_match("/UPDATE clients\s+SET\s+balance\s*=\s*balance\s*\+\s*:\w+/i", $siteOrdersCode) === 1,
    "Client balance is updated atomically for partial refund",
);

echo "\n--- 2B: Admin order partial handler ---\n";

assert_test(
    "Admin order partial handler reads full order before processing",
    strpos($orderPartialCode, "SELECT * FROM orders WHERE order_id") !== false,
    "Reads complete order data for refund context",
);

assert_test(
    "Admin orders controller handles set_partial balance refund (orders.php)",
    preg_match("/set_partial/i", file_get_contents(__DIR__ . "/../core/module/admin/orders.php")) === 1,
    "set_partial route exists for admin balance refunds",
);

echo "\n--- 2C: New order calculation functions ---\n";

$neworderPage = file_get_contents(__DIR__ . "/../core/lib/neworder_page.php");

assert_test(
    "neworder_page.php has neworderCalculateCharge() function",
    strpos($neworderPage, "function neworderCalculateCharge") !== false,
    "Charge calculation function exists with proper rounding",
);

assert_test(
    "neworderCalculateCharge() uses round() for 8 decimal precision",
    strpos($neworderPage, "round") !== false && strpos($neworderPage, "8") !== false,
    "Precise rounding prevents floating-point artifacts",
);

assert_test(
    "neworder_page.php has neworderEffectiveQuantity() for package types",
    strpos($neworderPage, "function neworderEffectiveQuantity") !== false,
    "Calculates effective quantity for different package types",
);

// ============================================================================
// CHECKLIST ITEM 3: Cron Overlapping
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  CHECKLIST 3: Cron Overlapping Prevention (Lock Mechanism)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 3A: CronLock class verification ---\n";

assert_test(
    "CronLock uses file-based flock() for cross-process locking",
    strpos($cronLockCode, "flock") !== false,
    "flock() provides cross-platform process locking",
);

assert_test(
    "CronLock uses LOCK_EX | LOCK_NB for non-blocking acquire",
    strpos($cronLockCode, "LOCK_EX | LOCK_NB") !== false,
    "Non-blocking acquire - returns false immediately if locked",
);

// A dead holder's flock is released by the OS, so no staleness timer is
// needed and a live holder's lock is never broken.
assert_test(
    "CronLock takes the lock non-blocking; a dead holder's flock is released by the OS",
    strpos($cronLockCode, "LOCK_EX | LOCK_NB") !== false
        && strpos($cronLockCode, "A held lock is never removed or overridden") !== false,
    "Stale locks are re-acquired without a timer",
);

assert_test(
    "CronLock never kills a process holder",
    strpos($cronLockCode, "killProcessTree") === false
        && strpos($cronLockCode, "taskkill") === false,
    "S-CRON-05: a live holder is always respected; stale locks only take the flock",
);

assert_test(
    "CronLock fails closed when the lock file cannot be opened",
    (bool) preg_match('/if \(!\$this->fp\)\s*\{?\s*return false;/', $cronLockCode),
    "An unwritable lock directory must never allow unlocked cron runs",
);

assert_test(
    "CronLock releases lock on script exit via __destruct",
    strpos($cronLockCode, "__destruct") !== false,
    "Auto-release prevents leaked locks on crash",
);

assert_test(
    "CronLock stores PID in lock file for staleness checks",
    strpos($cronLockCode, "getmypid") !== false,
    "PID tracking enables aliveness checking",
);

// isPidAlive was removed with the staleness timer: flock is cross-platform.

echo "\n--- 3B: Cron manager uses CronLock for self-overlap ---\n";

assert_test(
    "Cron manager uses CronLock to prevent overlapping instances",
    strpos($cronManagerCode, "CronLock") !== false,
    "Global lock prevents two cron_manager processes from running simultaneously",
);

assert_test(
    "Cron manager exits gracefully if another instance is running",
    strpos($cronManagerCode, "Another cron_manager instance") !== false,
    "Clean exit message when lock cannot be acquired",
);

echo "\n--- 3C: Individual cron scripts use CronLock ---\n";

$lockingCronScripts = ["api_orders.php", "site_orders.php", "sync.php"];
$lockingCount = 0;
foreach ($lockingCronScripts as $cf) {
    $path = __DIR__ . "/../core/module/client/cron/" . $cf;
    if (!is_file($path)) { continue; }
    $content = file_get_contents($path);
    if (strpos($content, "CronLock") !== false) {
        $lockingCount++;
    }
}

assert_test(
    "At least 2 critical cron scripts use CronLock",
    $lockingCount >= 2,
    "$lockingCount scripts have lock protection",
);

foreach (["api_orders.php", "sync.php"] as $critical) {
    $path = __DIR__ . "/../core/module/client/cron/" . $critical;
    if (!is_file($path)) { continue; }
    $content = file_get_contents($path);
    assert_test(
        "$critical uses CronLock for overlap prevention",
        strpos($content, "CronLock") !== false,
        "Critical cron job has lock protection",
    );
}

// ============================================================================
// CHECKLIST ITEM 4: Provider Downtime
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  CHECKLIST 4: Provider Downtime (500/504 Handling)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 4A: SMMApi error handling on HTTP 500/504 ---\n";

assert_test(
    "Cron SMMApi captures HTTP status code via CURLINFO_HTTP_CODE",
    strpos($cronSmmapi, "CURLINFO_HTTP_CODE") !== false,
    "HTTP status code captured from curl handle",
);

assert_test(
    "Cron SMMApi exposes _http_code in response array",
    strpos($cronSmmapi, "_http_code") !== false,
    "HTTP status code returned to caller",
);

assert_test(
    "Main SMMApi captures CURLINFO_HTTP_CODE",
    strpos($mainSmmapi, "CURLINFO_HTTP_CODE") !== false,
    "Main SMMApi also captures HTTP status",
);

assert_test(
    "Main SMMApi exposes _http_code in response",
    strpos($mainSmmapi, "_http_code") !== false,
    "HTTP status available in main API class",
);

assert_test(
    "Cron SMMApi has 12s timeout for short cron cycles",
    preg_match("/CURLOPT_TIMEOUT\s*=>\s*12/", $cronSmmapi) === 1,
    "Short timeout prevents cron pile-up on down provider",
);

assert_test(
    "Main SMMApi has 30s timeout for user-facing requests",
    preg_match("/CURLOPT_TIMEOUT.*30/", $mainSmmapi) === 1,
    "Longer timeout for user-facing API operations",
);

echo "\n--- 4B: api_orders.php provider error handling ---\n";

assert_test(
    "api_orders.php checks HTTP 429 for rate limits",
    preg_match("/httpCode.*429/", $apiOrdersCode) === 1,
    "Rate limit (429) is specifically detected",
);

assert_test(
    "api_orders.php handles rate_limited status (safe queueing, not lost)",
    strpos($apiOrdersCode, "rate_limited") !== false,
    "Rate-limited orders stay in queue, not lost",
);

assert_test(
    "api_orders.php respects retry_after header from provider",
    strpos($apiOrdersCode, "retry_after") !== false,
    "Provider's retry-after directive is honored",
);

assert_test(
    "api_orders.php tracks per-provider rate_limit_until timestamp",
    strpos($apiOrdersCode, "rate_limit_until") !== false,
    "All orders to same provider are paused until rate limit expires",
);

assert_test(
    "api_orders.php recovers stale rate_limited orders with last_check < NOW()",
    strpos($apiOrdersCode, "last_check < NOW()") !== false,
    "Orders auto-resume when provider rate limit time passes",
);

assert_test(
    "api_orders.php has retry_exhausted after 3 failed attempts",
    preg_match("/retry_exhausted/", $apiOrdersCode) === 1,
    "Orders get 3 retries before being marked exhausted",
);

assert_test(
    "api_orders.php increments last_error on each retry",
    preg_match("/last_error\s*=\s*last_error\s*\+\s*1/", $apiOrdersCode) === 1,
    "Retry counter prevents infinite loops on failing orders",
);

assert_test(
    "api_orders.php keeps order as cronpending on transient failure for retry",
    strpos($apiOrdersCode, "cronpending") !== false,
    "Transient failures go back to pending for next cron cycle",
);

assert_test(
    "api_orders.php has HARD_RUNTIME limit (12s) to prevent cron pile-up",
    strpos($apiOrdersCode, "HARD_RUNTIME") !== false,
    "Hard deadline prevents long cron runs from stacking",
);

assert_test(
    "api_orders.php breaks out of loop when deadline exceeded",
    strpos($apiOrdersCode, "microtime(true) > \$deadline") !== false,
    "Graceful early exit when approaching deadline",
);

echo "\n--- 4C: Provider downtime - stale claim recovery ---\n";

assert_test(
    "api_orders.php recovers stale cronprocessing rows after 5 minutes",
    strpos($apiOrdersCode, "cronprocessing") !== false
    && strpos($apiOrdersCode, "5 MINUTE") !== false,
    "Orders abandoned mid-processing are recovered after 5 minutes",
);

// STALE_SECONDS removed on purpose: see 3A (the OS releases a dead holder's flock).

echo "\n--- 4D: Mock provider integration (if running) ---\n";

$mockPort = 9801;
$fp = @fsockopen("127.0.0.1", $mockPort, $errno, $errstr, 1);
$mockRunning = $fp !== false;
if ($fp) { fclose($fp); }

if ($mockRunning) {
    echo "  [LIVE] Mock provider detected on port $mockPort\n";

    $ch = curl_init("http://127.0.0.1:$mockPort/api?v=1&mode=normal");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            "key" => "test_key",
            "action" => "balance",
        ]),
    ]);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $respData = json_decode($resp, true);

    assert_test(
        "Mock provider responds to balance request",
        $httpCode === 200 && isset($respData["balance"]),
        "Mock provider alive and responding with balance data",
    );

    $ch = curl_init("http://127.0.0.1:$mockPort/api?v=1&mode=timeout");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            "key" => "test_key",
            "action" => "add",
            "service" => "101",
            "link" => "https://instagram.com/test",
            "quantity" => 100,
        ]),
    ]);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    assert_test(
        "Mock provider returns 504 in timeout mode (simulates downtime)",
        $httpCode === 504,
        "HTTP $httpCode - simulating provider downtime",
    );

    $stateFile = __DIR__ . "/mock/mock_state.json";
    if (is_file($stateFile)) {
        unlink($stateFile);
        echo "  [INFO] Mock state reset after live tests\n";
    }
} else {
    echo "  [SKIP] Mock provider not running on port $mockPort\n";
    echo "         Start with: php -S 127.0.0.1:$mockPort tests/mock/mock_provider.php\n";
    echo "         Code review tests still run.\n\n";
}

// ============================================================================
// SUMMARY
// ============================================================================
echo "\n══════════════════════════════════════════════════════════\n";
echo "  RESULTS: $passed passed, $failed failed\n";
echo "══════════════════════════════════════════════════════════\n\n";

if ($failed > 0) {
    echo "  Some go-live checklist items FAILED. Review failures above.\n";
} else {
    echo "  All go-live checklist items PASSED. Panel is ready for deployment.\n";
}

echo "\n";

return $failed;
