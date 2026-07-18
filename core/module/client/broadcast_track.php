<?php
// Broadcast Tracking Endpoint
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

$action = $_REQUEST['action'] ?? '';
$broadcast_id = (int)($_REQUEST['id'] ?? 0);

if(empty($action) || empty($broadcast_id)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
}

$allowed_actions = ['view', 'click', 'dismiss'];
if (!in_array($action, $allowed_actions, true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit();
}

// Session-based deduplication: one event per (broadcast_id, action) per session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$session_key = 'broadcast_track_' . $broadcast_id . '_' . $action;
if (!empty($_SESSION[$session_key])) {
    echo json_encode(['success' => true, 'deduplicated' => true]);
    exit();
}

// Rate-limit: refuse rapid repeat increments (cooldown per broadcast per IP)
$rate_key = 'broadcast_rate_' . $broadcast_id;
$now = time();
$cooldown = 5; // 5-second cooldown
if (!empty($_SESSION[$rate_key]) && ($now - $_SESSION[$rate_key]) < $cooldown) {
    echo json_encode(['success' => true, 'rate_limited' => true]);
    exit();
}
$_SESSION[$rate_key] = $now;

$table_name = "notifications_popup";

try {
    if($action == 'view') {
        $stmt = $conn->prepare("UPDATE `$table_name` SET view_count = view_count + 1 WHERE id = :id");
        $stmt->execute(['id' => $broadcast_id]);
    } elseif($action == 'click') {
        $stmt = $conn->prepare("UPDATE `$table_name` SET click_count = click_count + 1 WHERE id = :id");
        $stmt->execute(['id' => $broadcast_id]);
    } elseif($action == 'dismiss') {
        $stmt = $conn->prepare("UPDATE `$table_name` SET dismiss_count = dismiss_count + 1 WHERE id = :id");
        $stmt->execute(['id' => $broadcast_id]);
    }

    // Mark session as having recorded this event
    $_SESSION[$session_key] = true;

    echo json_encode(['success' => true]);

} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

exit();
?>
