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
    
    $order = $conn->query("SELECT order_id, subscriptions_type, api_orderid, subscriptions_status, last_check FROM orders WHERE order_id = 42456")->fetch();
    
    echo "Order #42456 state:\n";
    echo "  subscriptions_type: " . $order['subscriptions_type'] . "\n";
    echo "  api_orderid: " . $order['api_orderid'] . "\n";
    echo "  subscriptions_status: " . $order['subscriptions_status'] . "\n";
    echo "  last_check: " . $order['last_check'] . "\n";
    
    // Check if it matches the WHERE clause
    $matches = $order['subscriptions_type'] == 2 
        && $order['api_orderid'] != 0 
        && in_array($order['subscriptions_status'], ['active', 'paused']);
        
    echo "\nMatches WHERE clause: " . ($matches ? "YES" : "NO") . "\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
