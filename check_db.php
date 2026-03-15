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
    
    // Check for child orders in the orders table
    $stmt = $conn->prepare("SELECT order_id, api_orderid, order_status, subscriptions_parentid, order_create FROM orders WHERE subscriptions_parentid = :parent_id ORDER BY api_orderid ASC");
    $stmt->execute(['parent_id' => 42456]);
    $child_orders = $stmt->fetchAll();
    
    file_put_contents('debug_db_check.log', print_r([
        'child_orders_count' => count($child_orders),
        'child_orders' => $child_orders
    ], true));
    
    echo "Found " . count($child_orders) . " child orders in orders table for parent #42456\n";
    foreach ($child_orders as $order) {
        echo "  - Order ID: {$order['order_id']}, API ID: {$order['api_orderid']}, Status: {$order['order_status']}\n";
    }

} catch (Exception $e) {
    file_put_contents('debug_db_check.log', $e->getMessage());
    echo "Error: " . $e->getMessage();
}
