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
    
    // Reset orders 42705 (and others recently created) back to active for re-processing
    $order_ids = [42705, 42513, 42614, 42772];
    
    foreach ($order_ids as $oid) {
        $conn->exec("UPDATE orders SET subscriptions_status = 'active', last_check = '2024-01-01 00:00:00' WHERE order_id = $oid");
        echo "Reset order #$oid to active.\n";
    }
    
    echo "\nThese orders will now be processed by the cron to create child orders and charge users.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
