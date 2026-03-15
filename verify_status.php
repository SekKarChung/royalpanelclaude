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
    
    // Check current state
    $order = $conn->query("SELECT order_id, subscriptions_status, last_check FROM orders WHERE order_id = 42456")->fetch();
    echo "Before reset:\n";
    echo "  subscriptions_status: " . $order['subscriptions_status'] . "\n";
    echo "  last_check: " . $order['last_check'] . "\n\n";
    
    // Reset status to active and set past last_check
    $conn->exec("UPDATE orders SET subscriptions_status = 'active', last_check = '2024-01-01 00:00:00' WHERE order_id = 42456");
    
    // Verify the update
    $order = $conn->query("SELECT order_id, subscriptions_status, last_check FROM orders WHERE order_id = 42456")->fetch();
    echo "After reset:\n";
    echo "  subscriptions_status: " . $order['subscriptions_status'] . "\n";
    echo "  last_check: " . $order['last_check'] . "\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
