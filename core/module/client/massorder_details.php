<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo "No details available.";
    exit;
}
$id = $_GET['id'];
if (!isset($_SESSION['massorder_details'][$id])) {
    echo "No details available.";
    exit;
}
$order_details = $_SESSION['massorder_details'][$id];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Order Details</title>
    <style>
        body {
            background-color: #fff;
            color: #000;
            font-family: 'Inter', sans-serif;
            padding: 20px;
        }
        pre {
            background: #f4f4f4;
            padding: 10px;
            border-radius: 4px;
        }
        a {
            color: #7c3aed;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>

    <h3>Submitted Order Details</h3>
    <pre>
<?php
foreach ($order_details as $detail) {
    // Format: service_id | url | quantity - message
    echo htmlspecialchars((string)$detail['service_id'], ENT_QUOTES, 'UTF-8') . " | " . htmlspecialchars((string)$detail['url'], ENT_QUOTES, 'UTF-8') . " | " . htmlspecialchars((string)$detail['quantity'], ENT_QUOTES, 'UTF-8') . " - " . htmlspecialchars((string)$detail['message'], ENT_QUOTES, 'UTF-8') . "\n";
}
?>
    </pre>

</body>
</html>
