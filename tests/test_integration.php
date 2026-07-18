<?php
/**
 * INTEGRATION TEST - Full end-to-end test against mock provider
 *
 * This test requires the mock provider to be running:
 *   php -S 127.0.0.1:9801 tests/mock/mock_provider.php
 *
 * It simulates the full order lifecycle with failure scenarios:
 *   1. Normal order flow (baseline)
 *   2. Drop-Out scenario (timeout on first attempt)
 *   3. Rate-limited order
 *   4. Status check against slow provider
 *
 * Each test validates both the provider-side state AND the app's behavior.
 */

echo "==============================================\n";
echo "INTEGRATION TEST - End-to-End Provider Testing\n";
echo "==============================================\n\n";

$mockBase = 'http://127.0.0.1:9801';

// Check if mock is running
$fp = @fsockopen('127.0.0.1', 9801, $errno, $errstr, 2);
if (!$fp) {
    echo "[SKIP] Mock provider not running on port 9801.\n";
    echo "Start it with: php -S 127.0.0.1:9801 tests/mock/mock_provider.php\n";
    exit(0);
}
fclose($fp);

// Include the SMMApi classes
require_once __DIR__ . '/../int/classes/smmapi.php';
if (!class_exists('socialsmedia_api')) {
    require_once __DIR__ . '/../core/module/client/cron/smmapi.php';
}

$passed = 0;
$failed = 0;

function assert_test(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] $name\n";
        $passed++;
    } else {
        echo "  [FAIL] $name\n";
        if ($detail) echo "         $detail\n";
        $failed++;
    }
}

function reset_mock(): void {
    $stateFile = __DIR__ . '/mock/mock_state.json';
    if (is_file($stateFile)) {
        unlink($stateFile);
    }
}

// ============================================================================
// TEST I1: Normal order submission (baseline)
// ============================================================================
echo "\n--- I1: Normal order submission ---\n";
reset_mock();

$mainApi = new SMMApi();
$result = $mainApi->action([
    'key' => 'test_key',
    'action' => 'add',
    'service' => '101',
    'link' => 'https://instagram.com/testuser',
    'quantity' => '100',
], "$mockBase/api");

assert_test('Normal order returns object/array', $result !== false, 'Got: ' . var_export($result, true));
$resultArr = is_object($result) ? json_decode(json_encode($result), true) : $result;
assert_test('Normal order returns order ID', isset($resultArr['order']), 'Order ID: ' . ($resultArr['order'] ?? 'N/A'));
assert_test('Order ID is numeric', is_numeric($resultArr['order'] ?? null));

// Verify state on mock
$state = json_decode(file_get_contents(__DIR__ . '/mock/mock_state.json'), true);
assert_test('Provider recorded 1 order', ($state['total_orders_placed'] ?? 0) === 1);
assert_test('No duplicate orders recorded', ($state['duplicate_orders'] ?? 0) === 0);

// ============================================================================
// TEST I2: Drop-Out simulation - provider accepts but response times out
// ============================================================================
echo "\n--- I2: Drop-Out scenario (timeout) ---\n";
reset_mock();

// Set up drop_order mode: first call returns 504, second call succeeds
$stateFile = __DIR__ . '/mock/mock_state.json';
file_put_contents($stateFile, json_encode(['mode' => 'drop_order', 'drop_counter' => 0]));

// First call - simulate timeout
$result1 = $mainApi->action([
    'key' => 'test_key',
    'action' => 'add',
    'service' => '102',
    'link' => 'https://instagram.com/testuser2',
    'quantity' => '50',
], "$mockBase/api?mode=drop_order");

$state = json_decode(file_get_contents($stateFile), true);
$dropCounter = $state['drop_counter'] ?? 0;

echo "  Drop counter: $dropCounter\n";

// The Main SMMApi returns FALSE on curl error (connection issue)
// But for HTTP 504, cURL still returns content, so it might return the 504 body
assert_test(
    'First call: provider received the order (accepted before timeout)',
    ($state['total_orders_placed'] ?? 0) >= 1,
    'Provider processed it even though response was cut off'
);

// Second call - simulate what cron does on retry
$result2 = $mainApi->action([
    'key' => 'test_key',
    'action' => 'add',
    'service' => '102',
    'link' => 'https://instagram.com/testuser2',
    'quantity' => '50',
], "$mockBase/api?mode=drop_order");

$state = json_decode(file_get_contents($stateFile), true);

echo "  Provider total orders placed: " . ($state['total_orders_placed'] ?? 0) . "\n";
echo "  Provider duplicate orders: " . ($state['duplicate_orders'] ?? 0) . "\n";

// CRITICAL CHECK: The provider received the SAME order twice
assert_test(
    'CRITICAL: Provider received the same order TWICE (double-order vulnerability confirmed)',
    ($state['total_orders_placed'] ?? 0) >= 2,
    'Without idempotency, retrying a timed-out order creates a duplicate on the provider side'
);

// Even if second call succeeded
$result2Arr = is_object($result2) ? json_decode(json_encode($result2), true) : $result2;
if (isset($result2Arr['order'])) {
    echo "  Second call got order ID: " . $result2Arr['order'] . "\n";
}

// ============================================================================
// TEST I3: Rate limit simulation
// ============================================================================
echo "\n--- I3: Rate limit handling ---\n";
reset_mock();

// Set up rate_limit mode
file_put_contents($stateFile, json_encode(['mode' => 'rate_limit']));

// Call the API
$result = $mainApi->action([
    'key' => 'test_key',
    'action' => 'add',
    'service' => '101',
    'link' => 'https://instagram.com/ratelimit_test',
    'quantity' => '10',
], "$mockBase/api?mode=rate_limit&retry_after=30");

$state = json_decode(file_get_contents($stateFile), true);

assert_test(
    'Rate limited: provider received 1 call attempt',
    ($state['rate_limit_counter'] ?? 0) >= 1,
    'Counter: ' . ($state['rate_limit_counter'] ?? 0)
);

if (is_object($result) || is_array($result)) {
    $resultArr = is_object($result) ? json_decode(json_encode($result), true) : $result;
    assert_test(
        'Rate limit returns error, not order',
        !isset($resultArr['order']) && isset($resultArr['error']),
        'Error: ' . ($resultArr['error'] ?? 'N/A')
    );
    assert_test(
        'Rate limit response includes retry_after',
        isset($resultArr['retry_after']),
        'retry_after: ' . ($resultArr['retry_after'] ?? 'N/A')
    );
}

// ============================================================================
// TEST I4: Service catalog sync - price change
// ============================================================================
echo "\n--- I4: Service catalog sync - price change detection ---\n";
reset_mock();

// Request services with price_change mode
$result = $mainApi->action([
    'key' => 'test_key',
    'action' => 'services',
], "$mockBase/api?mode=price_change");

if (is_array($result) || is_object($result)) {
    $services = json_decode(json_encode($result), true) ?: [];
    echo "  Provider returned " . count($services) . " services with +20% prices\n";

    foreach ($services as $s) {
        echo "    Service {$s['service']}: {$s['name']} @ \${$s['rate']}" . (isset($s['old_rate']) ? " (was \${$s['old_rate']})" : "") . "\n";
    }

    assert_test(
        'Provider returned price-increased catalog',
        count($services) > 0 && isset($services[0]['rate']),
        'Rate: ' . $services[0]['rate']
    );
}

// ============================================================================
// TEST I5: Service catalog sync - service removed
// ============================================================================
echo "\n--- I5: Service catalog sync - service removed ---\n";
reset_mock();

$result = $mainApi->action([
    'key' => 'test_key',
    'action' => 'services',
], "$mockBase/api?mode=service_removed");

if (is_array($result) || is_object($result)) {
    $services = json_decode(json_encode($result), true) ?: [];
    $serviceIds = array_map(function($s) { return $s['service'] ?? ''; }, $services);

    assert_test(
        'Service 103 (Twitter Followers) has been removed from catalog',
        !in_array('103', $serviceIds),
        'Remaining services: ' . implode(', ', $serviceIds)
    );

    assert_test(
        'Services 101, 102, 104, 105 still present',
        in_array('101', $serviceIds) && in_array('102', $serviceIds) &&
        in_array('104', $serviceIds) && in_array('105', $serviceIds),
        'Found: ' . implode(', ', $serviceIds)
    );
}

// ============================================================================
// TEST I6: Service catalog sync - service ID change
// ============================================================================
echo "\n--- I6: Service catalog sync - service ID changed ---\n";
reset_mock();

$result = $mainApi->action([
    'key' => 'test_key',
    'action' => 'services',
], "$mockBase/api?mode=service_id_change");

if (is_array($result) || is_object($result)) {
    $services = json_decode(json_encode($result), true) ?: [];
    $serviceIds = array_map(function($s) { return $s['service'] ?? ''; }, $services);

    assert_test(
        'Service 102 (Instagram Likes) changed to ID 999',
        in_array('999', $serviceIds) && !in_array('102', $serviceIds),
        'Service IDs: ' . implode(', ', $serviceIds)
    );

    // Find the renamed service
    foreach ($services as $s) {
        if ($s['service'] === '999') {
            assert_test(
                'Renamed service has (MIGRATED) suffix',
                strpos($s['name'], 'MIGRATED') !== false,
                'Name: ' . $s['name']
            );
            break;
        }
    }
}

// ============================================================================
// SUMMARY
// ============================================================================
echo "\n==============================================\n";
echo "INTEGRATION TEST RESULTS: $passed passed, $failed failed\n";
echo "==============================================\n\n";

if ($failed > 0) {
    echo "VULNERABILITIES CONFIRMED via live mock provider testing.\n";
    echo "Review the recommendations in each test file for fixes.\n";
}

return $failed;
