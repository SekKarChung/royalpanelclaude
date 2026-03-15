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
    
    // Reset order 42456 to active status
    $conn->exec("UPDATE orders SET subscriptions_status = 'active', last_check = NULL WHERE order_id = 42456");
    
    echo "Order #42456 reset to active status. Cron will re-sync.";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
