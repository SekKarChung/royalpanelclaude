<?php
// Broadcast Tracking Endpoint
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

$action = $_REQUEST['action'] ?? '';
$broadcast_id = $_REQUEST['id'] ?? 0;

if(empty($action) || empty($broadcast_id)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
}

$table_name = "notifications_popup";

try {
    if($action == 'view') {
        // Increment view count
        $stmt = $conn->prepare("UPDATE `$table_name` SET view_count = view_count + 1 WHERE id = :id");
        $stmt->execute(['id' => $broadcast_id]);
        
    } elseif($action == 'click') {
        // Increment click count
        $stmt = $conn->prepare("UPDATE `$table_name` SET click_count = click_count + 1 WHERE id = :id");
        $stmt->execute(['id' => $broadcast_id]);
        
    } elseif($action == 'dismiss') {
        // Increment dismiss count
        $stmt = $conn->prepare("UPDATE `$table_name` SET dismiss_count = dismiss_count + 1 WHERE id = :id");
        $stmt->execute(['id' => $broadcast_id]);
    }
    
    echo json_encode(['success' => true]);
    
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

exit();
?>
