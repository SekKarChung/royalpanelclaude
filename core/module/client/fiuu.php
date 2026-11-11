<?php
// Disabled unless explicitly configured after merchant sandbox acceptance.
$mode = getenv('FIUU_NOTIFICATION_MODE');
if (!in_array($mode, ['sandbox', 'production'], true)) {
    http_response_code(503);
    header('Retry-After: 3600');
    exit('Payment callback temporarily unavailable');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}
if (!isset($_POST['nbcb']) || !is_string($_POST['nbcb']) || !in_array($_POST['nbcb'], ['1', '2'], true)) {
    http_response_code(400);
    exit('Invalid notification type');
}
require_once __DIR__ . '/../../lib/payment_gateway_verify.php';
try {
    $outcome = paymentSettleFiuu($conn, $_POST, is_array($settings ?? null) ? $settings : [], $mode === 'sandbox');
    $reply = fiuuNotificationResponse($outcome, $_POST);
} catch (Throwable $e) {
    $reply = ['status' => 503, 'body' => 'Notification temporarily unavailable'];
}
http_response_code($reply['status']);
header('Content-Type: text/plain; charset=UTF-8');
if ($reply['status'] === 503) header('Retry-After: 300');
echo $reply['body'];
exit();
