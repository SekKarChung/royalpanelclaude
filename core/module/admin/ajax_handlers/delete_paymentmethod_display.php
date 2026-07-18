<?php
// Soft-hide a payment method from the payment-methods page while keeping it in DB

header('Content-Type: application/json');

// Strict CSRF validation
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid CSRF token']);
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($id <= 0) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid method id']);
    exit;
}

// Check if method exists
$check = $conn->prepare("SELECT id, method_name FROM payment_methods WHERE id = :id");
$check->execute(['id' => $id]);
if (!$check->fetch()) {
    echo json_encode(['s' => 'error', 'm' => 'Payment method not found']);
    exit;
}

// When hiding a payment method from the UI, only update method_visible, not method_type
$stmt = $conn->prepare("UPDATE payment_methods SET method_visible = 0 WHERE id = :id");
$ok = $stmt->execute(['id' => $id]);

if ($ok) {
    // Log the hide action - wrap in try-catch to not block the main operation
    try {
        $log_stmt = $conn->prepare("INSERT INTO payment_method_audit (method_id, admin_id, action, changes, ip_address) VALUES (:method_id, :admin_id, :action, :changes, :ip)");
        $log_stmt->execute([
            'method_id' => $id,
            'admin_id' => isset($user['id']) ? $user['id'] : 0,
            'action' => 'hide',
            'changes' => json_encode(['visible' => 0]),
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
    } catch (Exception $e) {
        error_log("Hide audit log failed: " . $e->getMessage());
    }

    echo json_encode(['s' => 'success', 'm' => 'Payment method hidden from view', 'r' => null]);
} else {
    echo json_encode(['s' => 'error', 'm' => 'Operation failed']);
}
?>
