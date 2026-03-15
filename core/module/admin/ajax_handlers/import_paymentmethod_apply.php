<?php
// Apply import: set selected payment methods to visible in view page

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

$ids = isset($_POST['ids']) ? $_POST['ids'] : [];
if (!is_array($ids) || empty($ids)) {
    echo json_encode(['s' => 'error', 'm' => 'No methods selected']);
    exit;
}

// Sanitize to integers unique
$ids = array_values(array_unique(array_map(function($v){ return (int)$v; }, $ids)));
if (empty($ids)) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid selection']);
    exit;
}

// Update visibility
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $conn->prepare("UPDATE payment_methods SET method_visible = 1 WHERE id IN ($placeholders)");
$ok = $stmt->execute($ids);

if ($ok) {
    echo json_encode(['s' => 'success', 'm' => 'Payment methods added to the page', 'r' => null]);
} else {
    echo json_encode(['s' => 'error', 'm' => 'Failed to update records']);
}


