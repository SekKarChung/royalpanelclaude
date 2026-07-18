<?php
header('Content-Type: application/json');

// CSRF validation
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid CSRF token']);
    exit;
}

// Validate input
$list = isset($_POST["methods"]) ? $_POST["methods"] : [];
if (!is_array($list)) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid data format']);
    exit;
}

try {
    $conn->beginTransaction();
    foreach ($list as $method) {
        if (!isset($method["id"]) || !isset($method["line"])) continue;
        $id = (int)$method["id"];
        $line = (int)$method["line"];
        if ($id <= 0) continue;

        $update = $conn->prepare("UPDATE payment_methods SET method_line=:line WHERE id=:id");
        $update->execute(["id" => $id, "line" => $line]);
    }
    $conn->commit();
    echo json_encode(['s' => 'success', 'm' => 'Order updated']);
} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode(['s' => 'error', 'm' => 'Failed to update order']);
}