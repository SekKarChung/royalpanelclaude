<?php
/**
 * Mock Provider Server for Third-Party API Resiliency & Idempotency Tests
 *
 * This script simulates an upstream SMM provider API with configurable failure modes.
 * Run it standalone:   php -S 127.0.0.1:9801 tests/mock/mock_provider.php
 *
 * Then point service_api.api_url to http://127.0.0.1:9801/api/v1
 * and service_api.api_key to "test_key"
 *
 * Failure modes are controlled via URL query parameters on the provider URL:
 *   ?mode=timeout          - Simulates 504 Gateway Timeout
 *   ?mode=rate_limit       - Returns 429 Too Many Requests
 *   ?mode=drop_order       - First call returns 504, second call succeeds (double-order test)
 *   ?mode=invalid_json     - Returns malformed JSON
 *   ?mode=service_removed  - Removed a specific service from catalog
 *   ?mode=price_change     - Changes prices on a service
 *   ?mode=slow             - Delays response by N seconds (?delay=15)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Parse the request
$requestBody = $_POST;
$jsonBody = json_decode(file_get_contents('php://input'), true);
if (is_array($jsonBody)) {
    $requestBody = array_merge($requestBody, $jsonBody);
}

// Parse the "jsonapi" format used by socialsmedia_api
if (isset($requestBody['jsonapi'])) {
    $decoded = json_decode($requestBody['jsonapi'], true);
    if (is_array($decoded)) {
        $requestBody = array_merge($requestBody, $decoded);
    }
}

// Extract action and key
$action = $requestBody['action'] ?? '';
$key    = $requestBody['key'] ?? '';

// Validate API key (accept "test_key" or anything non-empty for flexibility)
if ($key === '') {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid API key']);
    exit;
}

// --- State file for persistence between calls ---
$stateFile = __DIR__ . '/mock_state.json';
$state = [];
if (is_file($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true) ?: [];
}

// --- Extract mode from the api_url query string ---
// The api_url is passed as the URL this script is called on
$mode = $_GET['mode'] ?? $state['mode'] ?? 'normal';
$delay = (int)($_GET['delay'] ?? $state['delay'] ?? 0);

// --- Simulate delay ---
if ($delay > 0) {
    sleep(min($delay, 30));
}

// --- Mode: Timeout (504) ---
if ($mode === 'timeout') {
    http_response_code(504);
    header('Content-Type: text/plain');
    echo '504 Gateway Timeout - The upstream provider did not respond in time.';
    exit;
}

// --- Mode: Drop Order (first call 504, subsequent calls succeed) ---
if ($mode === 'drop_order') {
    $dropCounter =& $state['drop_counter'];
    if (!isset($dropCounter)) {
        $dropCounter = 0;
    }
    $dropCounter++;
    file_put_contents($stateFile, json_encode($state));

    if ($dropCounter <= 1) {
        // First call: simulate timeout but STILL process order on provider side
        if ($action === 'add') {
            $service   = $requestBody['service'] ?? '';
            $link      = $requestBody['link'] ?? '';
            $quantity  = $requestBody['quantity'] ?? 1;

            $orderKey = md5($service . '|' . $link . '|' . $quantity);
            $orderCount =& $state['order_counts'][$orderKey];
            if (!isset($orderCount)) {
                $orderCount = 0;
            }
            $orderCount++;
            $state['total_orders_placed'] = ($state['total_orders_placed'] ?? 0) + 1;
            $state['orders'][] = [
                'service' => $service,
                'link' => $link,
                'quantity' => $quantity,
                'submitted_at' => date('Y-m-d H:i:s'),
            ];

            $orderId = $state['next_order_id'] ?? 1000;
            $state['next_order_id'] = $orderId + 1;
            file_put_contents($stateFile, json_encode($state));
        }

        http_response_code(504);
        header('Content-Type: text/plain');
        echo '504 Gateway Timeout';
        exit;
    } else {
        // Subsequent calls: succeed but track as a duplicate
        $state['duplicate_orders'] = ($state['duplicate_orders'] ?? 0) + 1;
        file_put_contents($stateFile, json_encode($state));
        // Fall through to normal processing
    }
}

// --- Mode: Rate Limit (429) ---
if ($mode === 'rate_limit') {
    $rateLimitCounter =& $state['rate_limit_counter'];
    if (!isset($rateLimitCounter)) {
        $rateLimitCounter = 0;
    }
    $rateLimitCounter++;

    $retryAfter = $_GET['retry_after'] ?? 30;

    http_response_code(429);
    echo json_encode([
        'error' => 'Rate limit exceeded. Please slow down.',
        'retry_after' => (int)$retryAfter,
    ]);
    file_put_contents($stateFile, json_encode($state));
    exit;
}

// --- Mode: Invalid JSON ---
if ($mode === 'invalid_json') {
    header('Content-Type: application/json');
    echo '{invalid json, no proper structure here!!!!}';
    exit;
}

// --- Mode: Empty Response ---
if ($mode === 'empty_response') {
    http_response_code(200);
    echo '';
    exit;
}

// ====================================================================
// NORMAL HANDLING - Process actions
// ====================================================================

switch ($action) {
    case 'balance':
        $balance = $state['balance'] ?? 1000.00;
        echo json_encode([
            'balance' => $balance,
            'currency' => 'USD',
        ]);
        break;

    case 'services':
        // Return the catalog from state, or generate default
        $catalog = $state['catalog'] ?? null;
        if ($catalog === null) {
            // Default catalog with a few services
            $catalog = [
                [
                    'service' => '101',
                    'name' => 'Test Instagram Followers',
                    'type' => 'Default',
                    'rate' => '2.50',
                    'min' => '10',
                    'max' => '10000',
                ],
                [
                    'service' => '102',
                    'name' => 'Test Instagram Likes',
                    'type' => 'Default',
                    'rate' => '1.50',
                    'min' => '10',
                    'max' => '5000',
                ],
                [
                    'service' => '103',
                    'name' => 'Test Twitter Followers',
                    'type' => 'Default',
                    'rate' => '3.00',
                    'min' => '50',
                    'max' => '5000',
                ],
                [
                    'service' => '104',
                    'name' => 'Test YouTube Views',
                    'type' => 'Default',
                    'rate' => '0.50',
                    'min' => '100',
                    'max' => '50000',
                ],
                [
                    'service' => '105',
                    'name' => 'Test Telegram Members',
                    'type' => 'Subscriptions',
                    'rate' => '5.00',
                    'min' => '10',
                    'max' => '1000',
                ],
            ];
        }

        // Apply mode-specific modifications
        if ($mode === 'service_removed') {
            // Remove service 103 to simulate provider dropping a service
            $catalog = array_values(array_filter($catalog, function($s) {
                return $s['service'] !== '103';
            }));
        }

        if ($mode === 'price_change') {
            // Increase prices on all services by 20%
            foreach ($catalog as &$s) {
                $oldRate = (float)$s['rate'];
                $s['rate'] = (string)round($oldRate * 1.20, 2);
                $s['old_rate'] = $oldRate; // metadata for testing
            }
            unset($s);
        }

        if ($mode === 'service_id_change') {
            // Change service ID 102 -> 999 to simulate a service ID change
            foreach ($catalog as &$s) {
                if ($s['service'] === '102') {
                    $s['service'] = '999';
                    $s['name'] = $s['name'] . ' (MIGRATED)';
                }
            }
            unset($s);
        }

        if ($mode === 'min_max_change') {
            // Change min/max on service 104
            foreach ($catalog as &$s) {
                if ($s['service'] === '104') {
                    $s['min'] = '500';
                    $s['max'] = '100000';
                }
            }
            unset($s);
        }

        echo json_encode($catalog);
        break;

    case 'add':
        // Order placement
        $service   = $requestBody['service'] ?? '';
        $link      = $requestBody['link'] ?? '';
        $quantity  = $requestBody['quantity'] ?? 1;
        $comments  = $requestBody['comments'] ?? [];

        // Validate that the service exists in our catalog
        $catalog = $state['catalog'] ?? [];
        $serviceExists = false;
        foreach ($catalog as $s) {
            if ((string)$s['service'] === (string)$service) {
                $serviceExists = true;
                break;
            }
        }
        // If no catalog defined, allow any service
        if (empty($catalog)) {
            $serviceExists = true;
        }

        if (!$serviceExists) {
            http_response_code(400);
            echo json_encode(['error' => 'Service not found']);
            exit;
        }

        // Track order counts for idempotency testing
        $orderKey = md5($service . '|' . $link . '|' . $quantity);
        $orderCount =& $state['order_counts'][$orderKey];
        if (!isset($orderCount)) {
            $orderCount = 0;
        }
        $orderCount++;
        $state['total_orders_placed'] = ($state['total_orders_placed'] ?? 0) + 1;
        $state['orders'][] = [
            'service' => $service,
            'link' => $link,
            'quantity' => $quantity,
            'submitted_at' => date('Y-m-d H:i:s'),
        ];

        // Generate an order ID
        $orderId = $state['next_order_id'] ?? 1000;
        $state['next_order_id'] = $orderId + 1;

        file_put_contents($stateFile, json_encode($state));

        echo json_encode([
            'order' => (string)$orderId,
        ]);
        break;

    case 'status':
        // Order status check
        $order = $requestBody['order'] ?? '';

        if ($mode === 'slow') {
            sleep(min($delay ?: 10, 30));
        }

        // Default: return completed status
        echo json_encode([
            'status' => 'Completed',
            'start_count' => '100',
            'remains' => '0',
            'charge' => '2.50',
            'order' => $order,
        ]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unknown action: ' . $action]);
        break;
}
