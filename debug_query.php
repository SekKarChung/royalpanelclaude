<?php
$db = [
    'host' => 'localhost',
    'name' => 'chung_royalpanel',
    'user' => 'root',
    'pass' => '',
    'charset' => 'utf8mb4'
];

try {
    $dsn = "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    
    // Check order 42456 details
    $order = $conn->query("SELECT order_id, subscriptions_type, api_orderid, subscriptions_status, last_check FROM orders WHERE order_id = 42456")->fetch();
    
    echo "Order #42456 Details:\n";
    echo "  subscriptions_type: " . $order['subscriptions_type'] . " (should be 2)\n";
    echo "  api_orderid: " . $order['api_orderid'] . " (should NOT be 0)\n";
    echo "  subscriptions_status: " . $order['subscriptions_status'] . " (should be 'active' or 'paused')\n";
    echo "  last_check: " . $order['last_check'] . "\n";
    echo "  Current time: " . date('Y-m-d H:i:s') . "\n";
    
    // Check if it matches the query
    $matches = $order['subscriptions_type'] == 2 
        && $order['api_orderid'] != 0 
        && in_array($order['subscriptions_status'], ['active', 'paused']);
        
    echo "\nMatches WHERE clause: " . ($matches ? "YES" : "NO") . "\n";
    
    // Also check service_api join
    $joinCheck = $conn->query("
        SELECT orders.order_id, services.service_id, services.service_api, service_api.id as api_id
        FROM orders
        INNER JOIN services ON services.service_id = orders.service_id
        INNER JOIN service_api ON service_api.id = services.service_api
        WHERE orders.order_id = 42456
    ")->fetch();
    
    if ($joinCheck) {
        echo "\nJOIN Check: OK\n";
        echo "  service_id: " . $joinCheck['service_id'] . "\n";
        echo "  service_api: " . $joinCheck['service_api'] . "\n";
        echo "  api_id: " . $joinCheck['api_id'] . "\n";
    } else {
        echo "\nJOIN Check: FAILED - Service or API not found\n";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
