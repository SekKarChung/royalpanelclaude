<?php
$conn = new PDO('mysql:host=localhost;dbname=chung_royalpanel', 'root', '');
$r = $conn->query('SELECT order_id, subscriptions_status FROM orders WHERE order_id IN (42705, 42772, 42513, 42614)')->fetchAll();
foreach ($r as $row) {
    echo "Order #{$row['order_id']}: {$row['subscriptions_status']}\n";
}
