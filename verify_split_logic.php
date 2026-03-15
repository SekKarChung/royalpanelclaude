<?php
require 'int/config.php';

// Mock User
$user = ['client_id' => 1]; // Assume client ID 1

// DB Connection
try {
    $dsn = "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    exit('DB connect failed: ' . $e->getMessage());
}

// Logic from orders.php
function getOrdersList($sub_id, $type, $conn, $user) {
    $parent = $conn->prepare("SELECT * FROM orders WHERE order_id = :oid");
    $parent->execute(['oid' => $sub_id]);
    $parentOrder = $parent->fetch(PDO::FETCH_ASSOC);

    $ordersList = [];

    if ($parentOrder) {
        $childs = $conn->prepare("SELECT * FROM orders_subscription_posts WHERE order_id = :oid ORDER BY CAST(remote_order_id AS UNSIGNED) ASC");
        $childs->execute(['oid' => $sub_id]);
        $all_childs = $childs->fetchAll(PDO::FETCH_ASSOC);

        $limit_old = (int)$parentOrder["subscriptions_old_posts"];
        $target_childs = [];

        if ($type == 'old') {
            $target_childs = array_slice($all_childs, 0, $limit_old);
        } elseif ($type == 'new') {
            $target_childs = array_slice($all_childs, $limit_old);
        }
        
        return $target_childs;
    }
    return [];
}

echo "Testing Order #42456\n";

$old = getOrdersList(42456, 'old', $conn, $user);
echo "Old Posts (Expected 2): " . count($old) . "\n";
foreach ($old as $c) echo " - ID: " . $c['remote_order_id'] . "\n";

$new = getOrdersList(42456, 'new', $conn, $user);
echo "New Posts (Expected 1): " . count($new) . "\n";
foreach ($new as $c) echo " - ID: " . $c['remote_order_id'] . "\n";
