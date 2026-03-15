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
    
    // Check current status of subscription orders
    $order_ids = [42705, 42513, 42614, 42772];
    
    echo "Subscription Order Status Check:\n";
    echo "================================\n\n";
    
    foreach ($order_ids as $oid) {
        $stmt = $conn->prepare("SELECT order_id, subscriptions_status, subscriptions_posts, subscriptions_old_posts, 
            (SELECT COUNT(*) FROM orders WHERE subscriptions_parentid = :parent_id) as child_count
            FROM orders WHERE order_id = :oid");
        $stmt->execute(['oid' => $oid, 'parent_id' => $oid]);
        $order = $stmt->fetch();
        
        if ($order) {
            $expected = $order['subscriptions_posts'] + $order['subscriptions_old_posts'];
            echo "Order #{$order['order_id']}:\n";
            echo "  Status: {$order['subscriptions_status']}\n";
            echo "  Expected Posts: {$expected} (New:{$order['subscriptions_posts']} + Old:{$order['subscriptions_old_posts']})\n";
            echo "  Child Orders: {$order['child_count']}\n\n";
        }
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
