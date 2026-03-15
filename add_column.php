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
    
    // Add the subscriptions_parentid column
    $conn->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS subscriptions_parentid INT DEFAULT NULL AFTER subscriptions_expiry");
    
    echo "Column added successfully!";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
