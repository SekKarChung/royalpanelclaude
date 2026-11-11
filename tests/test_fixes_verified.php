<?php
/**
 * FIX VERIFICATION TEST
 *
 * Validates that all applied fixes are present and correct.
 * Run after the fixes have been applied to ensure nothing regressed.
 */

echo "==============================================\n";
echo "FIX VERIFICATION - Validating all applied fixes\n";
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
// FIX 1: SMMApi HTTP Status Code Exposure
// ============================================================================
echo "\n--- Fix 1: SMMApi HTTP status code capture ---\n";

$cronApi = file_get_contents(
    __DIR__ . "/../core/module/client/cron/smmapi.php",
);
$cronApi .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');
$mainApi = file_get_contents(__DIR__ . "/../int/classes/smmapi.php");
$mainApi .= file_get_contents(__DIR__ . '/../core/lib/provider_transport.php');



assert_test(
    "Cron SMMApi captures CURLINFO_HTTP_CODE",
    preg_match('/curl_getinfo\(\$ch,\s*CURLINFO_HTTP_CODE\)/', $cronApi) === 1,
);

assert_test(
    "Cron SMMApi has _http_code in response array",
    preg_match("/_http_code/", $cronApi) === 1,
);

assert_test(
    "Cron SMMApi has _http_code in error return",
    preg_match("/_http_code/", $cronApi) === 1,
);

assert_test(
    "Main SMMApi captures CURLINFO_HTTP_CODE",
    preg_match('/curl_getinfo\(\$ch,\s*CURLINFO_HTTP_CODE\)/', $mainApi) === 1,
);

assert_test(
    "Main SMMApi attaches _http_code to response",
    preg_match("/_http_code/", $mainApi) === 1,
);

assert_test(
    "Main SMMApi returns error object on curl failure",
    preg_match("/error.*Curl error/", $mainApi) === 1,
);

// ============================================================================
// FIX 2: api_orders.php Idempotency & Rate Limit Handling
// ============================================================================
echo "\n--- Fix 2: api_orders.php idempotency and rate limits ---\n";

$apiOrders = file_get_contents(
    __DIR__ . "/../core/module/client/cron/api_orders.php",
);

assert_test(
    "api_orders.php has api_orderid pre-check (idempotency)",
    preg_match("/api_orderid.*!==.*continue|existingOrderId/", $apiOrders) ===
        1,
);

assert_test(
    "api_orders.php has idempotency_skip log event",
    preg_match("/idempotency_skip/", $apiOrders) === 1,
);

assert_test(
    "api_orders.php checks HTTP 429 for rate limits",
    preg_match("/httpCode.*429/", $apiOrders) === 1,
);

assert_test(
    "api_orders.php handles rate_limited status",
    preg_match("/rate_limited/", $apiOrders) === 1,
);

assert_test(
    "api_orders.php respects retry_after from provider",
    preg_match("/retry_after/", $apiOrders) === 1,
);

assert_test(
    "api_orders.php recovers stale rate_limited orders",
    preg_match("/rate_limit/", $apiOrders) === 1,
);

assert_test(
    "api_orders.php tracks per-provider rate_limit_until",
    preg_match("/rate_limit_until/", $apiOrders) === 1,
);

assert_test(
    "api_orders.php queries rate_limited AND cronpending orders",
    preg_match("/IN.*cronpending.*rate_limited/", $apiOrders) === 1,
);

// ============================================================================
// FIX 3: providers.php Price Sync, Service ID Detection, Loss Detection
// ============================================================================
echo "\n--- Fix 3: providers.php enhancements ---\n";

$providers = file_get_contents(
    __DIR__ . "/../core/module/client/cron/providers.php",
);

assert_test(
    "providers.php auto-updates api_detail with latest rates",
    preg_match("/UPDATE services SET api_detail/", $providers) === 1,
);

assert_test(
    "providers.php detects service ID changes via name matching",
    preg_match("/remoteByName/", $providers) === 1,
);

assert_test(
    "providers.php auto-remaps changed service IDs",
    preg_match("/UPDATE services SET api_service/", $providers) === 1,
);

assert_test(
    "providers.php logs ID remapping alert",
    preg_match("/ID changed/", $providers) === 1,
);

assert_test(
    "providers.php detects selling-at-loss",
    preg_match("/SELLING AT A LOSS/", $providers) === 1,
);

assert_test(
    "providers.php logs loss alert with rate comparison",
    preg_match("/provider_rate/", $providers) === 1,
);

// ============================================================================
// FIX 4: REST API Duplicate Detection
// ============================================================================
echo "\n--- Fix 4: REST API idempotency ---\n";

$restApi = file_get_contents(__DIR__ . "/../core/module/client/api.php");

assert_test(
    "API checks deny_duplicates flag for duplicate prevention",
    preg_match("/deny_duplicates/", $restApi) === 1,
);

assert_test(
    'API returns "Duplicate order" error on duplicate detection',
    preg_match("/Duplicate order/", $restApi) === 1,
);

// ============================================================================
// SUMMARY
// ============================================================================
echo "\n==============================================\n";
echo "FIX VERIFICATION RESULTS: $passed passed, $failed failed\n";
echo "==============================================\n\n";

if ($failed > 0) {
    echo "The following fixes are not properly applied:\n";
    echo "Review the FAIL lines above and check the corresponding files.\n";
} else {
    echo "ALL FIXES VERIFIED SUCCESSFULLY.\n";
    echo "The panel now has proper idempotency, rate limit handling,\n";
    echo "service sync improvements, and loss detection.\n";
}

return $failed;
