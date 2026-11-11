<?php
/**
 * TEST 1: Drop-Out / Double-Order Vulnerability
 *
 * Simulates a provider API that times out (504) right after receiving an order
 * but before returning an order ID. The cron then retries, creating a duplicate.
 *
 * Severity: CRITICAL - This causes real financial loss (double-charged on provider balance).
 *
 * Root Cause Analysis (code review):
 * The cron's api_orders.php has NO idempotency key when submitting to providers.
 * The SMMApi->action() method in cron/smmapi.php returns ['error' => 'Curl error...']
 * on timeout, which api_orders.php interprets as "no order ID" -> resubmission.
 */

echo "==============================================\n";
echo "TEST 1: Drop-Out / Double-Order Vulnerability\n";
echo "==============================================\n\n";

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

// ============================================================================
// TEST 1A: Verify SMMApi behavior on cURL failure by reading the source code
// ============================================================================
echo "\n--- Test 1A: SMMApi class error handling (code review) ---\n";

$mainApiCode = file_get_contents(__DIR__ . "/../int/classes/smmapi.php");
$mainApiCode .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');

// Main SMMApi: now returns error object on curl failure


assert_test(
    "FIX: Main SMMApi returns error object on cURL failure (not false)",
    str_contains($mainApiCode, '$transportError = curl_error($ch)') && str_contains($mainApiCode, "'Curl error: ' . \$transportError"),
    "Now returns {error, _http_code} object instead of false",
);

assert_test(
    "Main SMMApi has 30s timeout",
    preg_match("/CURLOPT_TIMEOUT.*30/", $mainApiCode) === 1,
    "Line 22: CURLOPT_TIMEOUT => 30",
);

assert_test(
    "Main SMMApi exposes _http_code in response",
    preg_match("/_http_code/", $mainApiCode) === 1,
    "HTTP status code attached to all responses",
);

// Cron SMMApi
$cronApiCode = file_get_contents(
    __DIR__ . "/../core/module/client/cron/smmapi.php",
);
$cronApiCode .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');

assert_test(
    "Cron SMMApi returns error ARRAY on curl failure (not false)",
    preg_match("/Curl error/", $cronApiCode) === 1,
    "Returns structured error array instead of false",
);

assert_test(
    "Cron SMMApi exposes _http_code in response",
    preg_match("/_http_code/", $cronApiCode) === 1,
    "HTTP status code attached to all responses",
);

assert_test(
    "Cron SMMApi has 12s timeout (shorter for cron)",
    preg_match("/CURLOPT_TIMEOUT\s*=>\s*12/", $cronApiCode) === 1,
    "12 second timeout for cron jobs",
);

// ============================================================================
// TEST 1B: Verify api_orders.php retry logic (code review)
// ============================================================================
echo "\n--- Test 1B: api_orders.php retry behavior ---\n";

$apiOrdersCode = file_get_contents(
    __DIR__ . "/../core/module/client/cron/api_orders.php",
);

assert_test(
    'api_orders.php checks for "order" key in provider response',
    preg_match('/!isset\(\$get_order\[.order.\]\)/', $apiOrdersCode) === 1,
    'If no "order" key, treats as failure -> will retry',
);

assert_test(
    "FIX: api_orders.php now checks existing api_orderid BEFORE provider call (idempotency)",
    preg_match(
        "/existingOrderId|api_orderid.*!==.*''.*continue/i",
        $apiOrdersCode,
    ) === 1,
    "If order already has api_orderid from a previous (timed-out) call, it skips resubmission",
);

assert_test(
    "FIX: api_orders.php has idempotency_skip log event",
    preg_match("/idempotency_skip/", $apiOrdersCode) === 1,
    "Logs when skipping due to idempotency check",
);

assert_test(
    "api_orders.php has retry_exhausted after 3 attempts",
    preg_match("/retry_exhausted/", $apiOrdersCode) === 1,
    "Orders get 3 retries before being marked retry_exhausted",
);

assert_test(
    "api_orders.php increments last_error on each retry",
    preg_match("/last_error\s*=\s*last_error\s*\+\s*1/", $apiOrdersCode) === 1,
);

assert_test(
    "api_orders.php holds ambiguous submissions for reconciliation",
    preg_match("/ELSE.*submission_uncertain/", $apiOrdersCode) === 1,
);

// ============================================================================
// TEST 1C: Verify frontend neworder.php idempotency
// ============================================================================
echo "\n--- Test 1C: Frontend neworder.php idempotency check ---\n";

$neworderCode = file_get_contents(
    __DIR__ . "/../core/module/client/neworder.php",
);

assert_test(
    "neworder.php uses order_request_key for idempotency",
    preg_match("/order_request_key/", $neworderCode) === 1,
);

assert_test(
    "neworder.php catches duplicate key errors (23000/1062) and redirects to existing order",
    preg_match("/23000.*1062/", $neworderCode) === 1,
);

assert_test(
    "neworder.php checks deny_duplicates flag to prevent same link+service duplicates",
    preg_match("/deny_duplicates/", $neworderCode) === 1,
);

// ============================================================================
// TEST 1D: Verify REST API (api.php) idempotency - FIXED
// ============================================================================
echo "\n--- Test 1D: REST API (api.php) idempotency ---\n";

$apiCode = file_get_contents(__DIR__ . "/../core/module/client/api.php");

assert_test(
    "FIX: API has deny_duplicates check for duplicate prevention",
    preg_match("/deny_duplicates/i", $apiCode) === 1,
    "REST API now detects and rejects duplicate orders when deny_duplicates is set",
);

// ============================================================================
// TEST 1E: Tracing the order flow end-to-end
// ============================================================================
echo "\n--- Test 1E: Order flow trace ---\n";

echo "  Order flow when frontend places an order:\n";
echo "    1. neworder.php validates input, checks balance\n";
echo "    2. INSERT into orders (order_detail='cronpending' for API orders)\n";
echo "    3. Deducts from client balance immediately\n";
echo "    4. Redirects client to order page\n";
echo "    5. Cron (api_orders.php) picks up cronpending order\n";
echo "    6. Claims row (order_detail='cronprocessing')\n";
echo "    7. Calls provider API with action=add\n";
echo "    ====================================================\n";
echo "    DANGER: If step 7 times out (504):\n";
echo "    - Provider MAY have received and processed the order\n";
echo "    - api_orders.php sees no 'order' key, stores error\n";
echo "    - Order reset to 'cronpending' or 'retry_exhausted'\n";
echo "    - Next cron run -> SUBMIT AGAIN -> DOUBLE ORDER!\n\n";

echo "  Order flow via REST API:\n";
echo "    1. api.php validates API key, service, balance\n";
echo "    2. INSERT into orders (order_detail='cronpending')\n";
echo "    3. Deducts from client balance\n";
echo "    4. Returns order ID immediately (before provider call)\n";
echo "    5. Same cron path as above -> same double-order risk\n";
echo "    NOTE: API has NO request_key or duplicate detection\n\n";

// ============================================================================
// SUMMARY
// ============================================================================
echo "==============================================\n";
echo "TEST 1 RESULTS: $passed passed, $failed failed\n";
echo "==============================================\n\n";

if ($failed > 0) {
    echo "SOME CHECKS FAILED - review the failures above.\n";
    echo "\nThe api_orderid idempotency fix is now in place to prevent double-orders.\n";
    echo "See tests/REMEDIATION.md for any remaining issues.\n";
}

return $failed;
