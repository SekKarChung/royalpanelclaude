<?php
// Soft-hide a payment method from the payment-methods page while keeping it in DB

header('Content-Type: application/json');

// CSRF basic check if provided
if (!empty($_POST['csrf_token']) && isset($_SESSION['csrf_token']) && $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid CSRF token']);
    exit;
}

// Ensure column method_visible exists
try {
    $conn->query("SELECT method_visible FROM payment_methods LIMIT 1");
} catch (Exception $e) {
    try { $conn->exec("ALTER TABLE payment_methods ADD COLUMN method_visible TINYINT(1) NOT NULL DEFAULT 1"); } catch (Exception $ignored) {}
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid method id']);
    exit;
}

// When hiding a payment method from the UI, also mark it inactive (method_type = 1)
$stmt = $conn->prepare("UPDATE payment_methods SET method_visible = 0, method_type = 1 WHERE id = :id");
$ok = $stmt->execute(['id' => $id]);

if ($ok) {
    echo json_encode(['s' => 'success', 'm' => 'Payment method hidden', 'r' => null]);
} else {
    echo json_encode(['s' => 'error', 'm' => 'Operation failed']);
}


