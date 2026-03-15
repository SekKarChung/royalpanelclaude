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
    
    // Reset order 42456 with a past last_check timestamp
    $conn->exec("UPDATE orders SET subscriptions_status = 'active', last_check = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE order_id = 42456");
    
    echo "Order #42456 set to active with past last_check. Will be picked up by cron.";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
