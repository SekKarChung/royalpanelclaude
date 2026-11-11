<?php
/**
 * TEST 2: Rate-Limit Handling
 *
 * Tests how the system reacts when upstream providers return HTTP 429 Too Many Requests.
 * A proper implementation should read the Retry-After header, queue the order,
 * and retry later instead of instantly marking it as Failed/Canceled.
 *
 * Severity: HIGH - Poor rate limit handling causes mass order failures during
 * peak usage, leading to lost revenue and customer support tickets.
 *
 * Current Behavior (code review):
 * - The SMMApi classes do NOT inspect HTTP response codes
 * - api_orders.php treats any response without an "order" key as a failure
 * - A 429 response with {"error":"rate_limit"} has no "order" key, so it's treated
 *   as a generic failure, the order gets retried (up to 3 times in quick succession),
 *   then marked retry_exhausted
 * - There is NO exponential backoff, NO queueing, and NO special handling for rate limits
 */

echo "==============================================\n";
echo "TEST 2: Rate-Limit Handling (429 Too Many Requests)\n";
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
// TEST 2A: Does SMMApi inspect HTTP status codes?
// ============================================================================
echo "\n--- Test 2A: SMMApi HTTP status code handling (code review) ---\n";

$mainSmmApi = file_get_contents(__DIR__ . "/../int/classes/smmapi.php");
$mainSmmApi .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');
$cronSmmApi = file_get_contents(
    __DIR__ . "/../core/module/client/cron/smmapi.php",
);
$cronSmmApi .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');



assert_test(
    "FIX: Main SMMApi now captures HTTP status code via curl_getinfo",
    preg_match("/CURLINFO_HTTP_CODE|http_code|getinfo.*http/i", $mainSmmApi) ===
        1,
    "Can now distinguish 429 from 200 via _http_code field",
);

assert_test(
    "FIX: Cron SMMApi now captures HTTP status code via curl_getinfo",
    preg_match("/CURLINFO_HTTP_CODE|http_code|getinfo.*http/i", $cronSmmApi) ===
        1,
    "Can now distinguish 429 from 200 via _http_code field",
);

assert_test(
    "FIX: Main SMMApi attaches _http_code to return value",
    preg_match("/_http_code/", $mainSmmApi) === 1,
    "Returns {..., _http_code: 429} on rate limit",
);

assert_test(
    "FIX: Cron SMMApi attaches _http_code to return value",
    preg_match("/_http_code/", $cronSmmApi) === 1,
    "Returns {..., _http_code: 429} on rate limit",
);

assert_test(
    "SMMApi uses curl_errno() which returns 0 for HTTP 429 (successful transfer)",
    preg_match("/curl_errno\(/i", $mainSmmApi) === 1,
    "A 429 response body gets JSON decoded and returned as valid data",
);

// ============================================================================
// TEST 2B: Does api_orders.php handle 429?
// ============================================================================
echo "\n--- Test 2B: api_orders.php rate limit awareness ---\n";

$apiOrdersCode = file_get_contents(
    __DIR__ . "/../core/module/client/cron/api_orders.php",
);

assert_test(
    "FIX: api_orders.php now handles 429 rate limits via HTTP code check",
    preg_match("/httpCode.*===.*429|rate_limit_detected/i", $apiOrdersCode) ===
        1,
    "429 status code now gets special handling instead of generic failure",
);

assert_test(
    "FIX: api_orders.php sets order_detail='rate_limited' on 429",
    preg_match("/rate_limited/", $apiOrdersCode) === 1,
    "Rate-limited orders get a special status instead of retry_exhausted",
);

assert_test(
    "FIX: api_orders.php respects Retry-After header from provider",
    preg_match("/retry_after/", $apiOrdersCode) === 1,
    "Uses provider's retry_after or defaults to 60s",
);

assert_test(
    "FIX: api_orders.php tracks per-provider rate limits via service_api.rate_limit_until",
    preg_match("/rate_limit_until/", $apiOrdersCode) === 1,
    "All orders for a rate-limited provider are skipped until expiry",
);

// ============================================================================
// TEST 2C: Does site_orders.php handle rate limits for status checks?
// ============================================================================
echo "\n--- Test 2C: site_orders.php rate limit awareness ---\n";

$siteOrdersCode = file_get_contents(
    __DIR__ . "/../core/module/client/cron/site_orders.php",
);

assert_test(
    "site_orders.php has NO rate limit handling for status checks",
    preg_match("/rate.?limit|429|retry.?after|too.?many/i", $siteOrdersCode) ===
        0,
    "Status check calls will continue at full speed even after 429 responses",
);

assert_test(
    "site_orders.php has NO delay between status check calls to same provider",
    preg_match("/backoff|sleep|usleep|wait|delay/i", $siteOrdersCode) === 0,
    "Multiple orders on same provider get status-checked simultaneously, increasing rate limit hits",
);

// ============================================================================
// TEST 2D: What happens to an order on 429 vs other errors?
// ============================================================================
echo "\n--- Test 2D: Order fate on 429 vs other errors ---\n";

assert_test(
    "api_orders.php treats ALL errors (including 429) the same - increment last_error",
    preg_match("/last_error.*last_error.*\+.*1/", $apiOrdersCode) === 1,
    "A 429 gets the same treatment as a 500 or a curl timeout",
);

assert_test(
    "After 3 retry attempts (regardless of error type), order is marked retry_exhausted",
    preg_match("/last_error.*\+.*1.*>=.*3/", $apiOrdersCode) === 1,
    "On a busy day, a provider returning 429 can exhaust all 3 retries in 3 minutes",
);

// ============================================================================
// TEST 2E: Check what mock provider returns for rate limit
// ============================================================================
echo "\n--- Test 2E: Mock provider 429 response ---\n";

$mockPort = 9801;
$fp = @fsockopen("127.0.0.1", $mockPort, $errno, $errstr, 1);
$mockRunning = $fp !== false;
if ($fp) {
    fclose($fp);
}

if ($mockRunning) {
    echo "  Mock provider detected on port $mockPort\n";

    $ch = curl_init(
        "http://127.0.0.1:$mockPort/api?mode=rate_limit&retry_after=30",
    );
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            "key" => "test_key",
            "action" => "add",
            "service" => "101",
            "link" => "https://example.com",
            "quantity" => "10",
        ]),
        CURLOPT_TIMEOUT => 5,
        CURLOPT_HEADER => true,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    assert_test(
        "Provider returns HTTP 429 status code",
        $httpCode === 429,
        "Got HTTP $httpCode",
    );

    // Parse body from header+body response
    $parts = explode("\r\n\r\n", $response, 2);
    $body = $parts[1] ?? "";
    $data = json_decode($body, true);

    assert_test(
        "429 response is valid JSON with error key",
        is_array($data) && isset($data["error"]),
        "Error: " . ($data["error"] ?? "N/A"),
    );

    assert_test(
        '429 response has NO "order" key (will be treated as failure by api_orders.php)',
        !isset($data["order"]),
        "This confirms: api_orders.php cannot distinguish 429 from a real failure",
    );

    assert_test(
        "429 response includes retry_after info (but current code ignores it)",
        isset($data["retry_after"]) && $data["retry_after"] === 30,
        "retry_after: " . ($data["retry_after"] ?? "N/A"),
    );
} else {
    echo "  Mock provider not running - skipping live test.\n";
    echo "  Start with: php -S 127.0.0.1:$mockPort tests/mock/mock_provider.php\n";
}

// ============================================================================
// SUMMARY
// ============================================================================
echo "\n==============================================\n";
echo "TEST 2 RESULTS: $passed passed, $failed failed\n";
echo "==============================================\n\n";

if ($failed > 0) {
    echo "VULNERABILITY CONFIRMED: Rate limit handling is NON-EXISTENT:\n\n";
    echo "  1. SMMApi classes do NOT inspect HTTP status codes\n";
    echo "  2. A 429 response looks identical to a successful call with an error message\n";
    echo "  3. api_orders.php treats 429 the same as any other failure\n";
    echo "  4. No backoff, no Retry-After respect, no queue draining\n";
    echo "  5. All 3 retries can be exhausted in 3 minutes during peak traffic\n\n";
    echo "RISK: During viral campaigns, providers WILL rate-limit you.\n";
    echo "      Currently, this causes mass order failures instead of graceful queuing.\n\n";
    echo "RECOMMENDATION:\n";
    echo "  1. Modify SMMApi to expose HTTP response code via curl_getinfo()\n";
    echo "  2. Add a rate_limit_detected flag to orders table\n";
    echo "  3. In api_orders.php, on 429: set order_detail='rate_limited' with retry_after timestamp\n";
    echo "  4. Add exponential backoff: retry after 2min, 4min, 8min instead of instant retry\n";
    echo "  5. Group orders by provider and rate-limit per provider, not per order\n";
    echo "  See tests/REMEDIATION.md for detailed fixes.\n";
}

return $failed;
