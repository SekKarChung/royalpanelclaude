<?php
header('Content-Type: application/json');

// CSRF validation
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid CSRF token']);
    exit;
}

// Validate inputs
$method_ids = isset($_POST['method_ids']) ? $_POST['method_ids'] : [];
$bulk_action = isset($_POST['bulk_action']) ? trim($_POST['bulk_action']) : '';

if (!is_array($method_ids) || empty($method_ids)) {
    echo json_encode(['s' => 'error', 'm' => 'No payment methods selected']);
    exit;
}

// Sanitize IDs
$method_ids = array_map('intval', $method_ids);
$method_ids = array_filter($method_ids, function($id) { return $id > 0; });

if (empty($method_ids)) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid payment method IDs']);
    exit;
}

// Validate action
$valid_actions = ['activate', 'deactivate', 'hide', 'show'];
if (!in_array($bulk_action, $valid_actions)) {
    echo json_encode(['s' => 'error', 'm' => 'Invalid bulk action']);
    exit;
}

// Determine SQL update based on action
$updates = [];
switch ($bulk_action) {
    case 'activate':
        $updates = ['method_type' => 2];
        break;
    case 'deactivate':
        $updates = ['method_type' => 1];
        break;
    case 'hide':
        $updates = ['method_visible' => 0];
        break;
    case 'show':
        $updates = ['method_visible' => 1];
        break;
}

if (empty($updates)) {
    echo json_encode(['s' => 'error', 'm' => 'No updates specified']);
    exit;
}

// Build SET clause
$set_parts = [];
$params = [];
foreach ($updates as $field => $value) {
    $set_parts[] = "$field = :$field";
    $params[":$field"] = $value;
}

// Build WHERE clause with placeholders
$placeholders = [];
foreach ($method_ids as $index => $id) {
    $placeholder = ":id_" . $index;
    $placeholders[] = $placeholder;
    $params[$placeholder] = $id;
}

$set_clause = implode(', ', $set_parts);
$where_clause = "id IN (" . implode(', ', $placeholders) . ") AND LOWER(method_get) <> 'perfectmoney'";

// Execute update
try {
    $conn->beginTransaction();

    $sql = "UPDATE payment_methods SET $set_clause WHERE $where_clause";
    $stmt = $conn->prepare($sql);
    $ok = $stmt->execute($params);

    if ($ok) {
        // Only insert audit log if table exists
        try {
            // Log bulk action
            $log_sql = "INSERT INTO payment_method_audit (method_id, admin_id, action, changes, ip_address) VALUES ";
            $log_values = [];
            $log_params = [];

            foreach ($method_ids as $index => $id) {
                $log_values[] = "(:method_id_$index, :admin_id_$index, :action_$index, :changes_$index, :ip_$index)";
                $log_params[":method_id_$index"] = $id;
                $log_params[":admin_id_$index"] = isset($user['id']) ? $user['id'] : 0;
                $log_params[":action_$index"] = $bulk_action;
                $log_params[":changes_$index"] = json_encode($updates);
                $log_params[":ip_$index"] = $_SERVER['REMOTE_ADDR'];
            }

            $log_stmt = $conn->prepare($log_sql . implode(', ', $log_values));
            $log_stmt->execute($log_params);
        } catch (Exception $e) {
            // Audit log failure should not rollback the main update
            error_log("Audit log failed: " . $e->getMessage());
        }

        $conn->commit();
        echo json_encode(['s' => 'success', 'm' => 'Bulk action completed successfully', 'count' => count($method_ids)]);
    } else {
        $conn->rollBack();
        echo json_encode(['s' => 'error', 'm' => 'Failed to update payment methods']);
    }
} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode(['s' => 'error', 'm' => 'Error: ' . $e->getMessage()]);
}
?>
