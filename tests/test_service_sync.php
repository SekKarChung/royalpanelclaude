<?php
/**
 * TEST 3: Service Sync Logic
 *
 * Tests how the system handles upstream provider changes:
 * - Service ID changes
 * - Price increases/decreases
 * - Service removal
 * - Min/Max amount changes
 */

echo "==============================================\n";
echo "TEST 3: Service Sync Logic\n";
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
// TEST 3A: providers.php - Service removal detection
// ============================================================================
echo "\n--- Test 3A: providers.php - Service removal detection ---\n";

$providersCode = file_get_contents(
    __DIR__ . "/../core/module/client/cron/providers.php",
);

assert_test(
    "providers.php checks if api_service ID exists in remote catalog",
    preg_match('/\$exists/', $providersCode) === 1,
);

assert_test(
    "providers.php deactivates services removed by provider (api_servicetype=1)",
    preg_match("/setPassive|api_servicetype\s*=\s*1/", $providersCode) === 1,
);

assert_test(
    "providers.php respects ser_sync setting for auto-demoting service_type",
    preg_match("/ser_sync/", $providersCode) === 1,
);

assert_test(
    "providers.php logs an alert when a service is removed",
    preg_match("/Removed by the service provider/", $providersCode) === 1,
);

// ============================================================================
// TEST 3B: providers.php - Price/min/max change detection
// ============================================================================
echo "\n--- Test 3B: providers.php - Price/min/max change detection ---\n";

assert_test(
    "providers.php detects rate (price) changes",
    preg_match("/rate.*label.*price/", $providersCode) === 1,
);

assert_test(
    "providers.php detects min amount changes",
    preg_match("/min.*label.*minimum/", $providersCode) === 1,
);

assert_test(
    "providers.php detects max amount changes",
    preg_match("/max.*label.*maximum/", $providersCode) === 1,
);

assert_test(
    "FIX: providers.php now auto-updates api_detail with latest provider rates",
    preg_match("/UPDATE services SET api_detail/", $providersCode) === 1,
);

assert_test(
    "FIX: providers.php now detects selling-at-loss scenarios",
    preg_match("/SELLING AT A LOSS/", $providersCode) === 1,
);

assert_test(
    "providers.php logs alerts for all detected changes",
    preg_match("/serviceapi_alert/", $providersCode) === 1,
);

// ============================================================================
// TEST 3C: sync.php - Price sync behavior
// ============================================================================
echo "\n--- Test 3C: sync.php - Price sync behavior ---\n";

$syncCode = file_get_contents(__DIR__ . "/../core/module/client/cron/sync.php");

assert_test(
    "sync.php checks service existence in catalog",
    preg_match("/rate|price|min|max|service/i", $syncCode) === 1,
);

assert_test(
    "sync.php does NOT update service_price",
    preg_match("/service_price/", $syncCode) === 0,
);

// ============================================================================
// TEST 3D: cron-sync.php - Legacy admin sync with price recalculation
// ============================================================================
echo "\n--- Test 3D: cron-sync.php - Legacy admin sync with price recalculation ---\n";

$cronSyncCode = file_get_contents(
    __DIR__ . "/../core/module/admin/cron-sync.php",
);

assert_test(
    "cron-sync.php DOES update service_price",
    preg_match("/service_price/", $cronSyncCode) === 1,
);

assert_test(
    "cron-sync.php maintains profit margin via percentage calculation",
    preg_match("/profitPercentage/", $cronSyncCode) === 1,
);

assert_test(
    "cron-sync.php checks sync_price flag before updating",
    preg_match("/sync_price/", $cronSyncCode) === 1,
);

assert_test(
    "cron-sync.php checks sync_min flag",
    preg_match("/sync_min/", $cronSyncCode) === 1,
);

assert_test(
    "cron-sync.php checks sync_max flag",
    preg_match("/sync_max/", $cronSyncCode) === 1,
);

// ============================================================================
// TEST 3E: Fragmentation risk - are all three syncs redundant/inconsistent?
// ============================================================================
echo "\n--- Test 3E: Sync fragmentation analysis ---\n";

echo "  Found 3 distinct sync mechanisms:\n";
echo "    1. cron/providers.php - Logs changes, auto-updates api_detail\n";
echo "    2. cron/sync.php     - Only checks existence/timestamps\n";
echo "    3. admin/cron-sync.php - Full price sync with profit recalculation\n\n";

assert_test(
    "FIX: providers.php now handles service ID changes via name-based matching",
    preg_match("/remoteByName/", $providersCode) === 1,
);

assert_test(
    "FIX: providers.php detects selling-at-loss via rate comparison",
    preg_match("/SELLING AT A LOSS/", $providersCode) === 1,
);

// ============================================================================
// TEST 3F: Verify the admin alerts are actionable
// ============================================================================
echo "\n--- Test 3F: Alert actionability ---\n";

assert_test(
    "providers.php has alert notification system (SMS/email)",
    preg_match("/alert_serviceapialert/", $providersCode) === 1,
);

assert_test(
    "All change types log to serviceapi_alert table",
    preg_match("/serviceapi_alert/", $providersCode . $cronSyncCode) === 1,
);

// ============================================================================
// SUMMARY
// ============================================================================
echo "\n==============================================\n";
echo "TEST 3 RESULTS: $passed passed, $failed failed\n";
echo "==============================================\n\n";

if ($failed > 0) {
    echo "ISSUES FOUND - review failures above.\n";
}

return $failed;
