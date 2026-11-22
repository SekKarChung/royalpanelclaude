<?php
// Broadcast Tracking Endpoint
header("Content-Type: application/json");
header("Cache-Control: no-store");

$action = is_string($_REQUEST['action'] ?? null) ? $_REQUEST['action'] : '';
$broadcast_id = (int)($_REQUEST['id'] ?? 0);

if ($action === '' || $broadcast_id <= 0) {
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

// Rate-limit rapid repeats of the same event. Keyed per action so that a view
// followed by a click a second later still records the click.
$rate_key = 'broadcast_rate_' . $broadcast_id . '_' . $action;
$now = time();
$cooldown = 5; // seconds
if (!empty($_SESSION[$rate_key]) && ($now - $_SESSION[$rate_key]) < $cooldown) {
    echo json_encode(['success' => true, 'rate_limited' => true]);
    exit();
}
$_SESSION[$rate_key] = $now;

$table_name = "notifications_popup";
$columns = ['view' => 'view_count', 'click' => 'click_count', 'dismiss' => 'dismiss_count'];
$column = $columns[$action];

try {
    // Only count events for broadcasts that are currently switched on.
    $stmt = $conn->prepare("UPDATE `$table_name` SET `$column` = `$column` + 1 WHERE id = :id AND status = '1'");
    $stmt->execute(['id' => $broadcast_id]);

    // Mark session as having recorded this event
    $_SESSION[$session_key] = true;

    echo json_encode(['success' => true]);

} catch (Throwable $e) {
    error_log('Broadcast tracking failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Tracking unavailable']);
}

exit();
