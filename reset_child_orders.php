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
    
    // Delete existing child orders for subscription 42456
    $conn->exec("DELETE FROM orders WHERE subscriptions_parentid = 42456");
    echo "Deleted child orders for subscription 42456.\n";
    
    // Reset parent order to active so cron will pick it up
    $conn->exec("UPDATE orders SET subscriptions_status = 'active', last_check = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE order_id = 42456");
    echo "Reset order #42456 to active status. Cron will re-create child orders with new logic.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
