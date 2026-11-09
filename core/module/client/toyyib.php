<?php
require_once __DIR__ . '/../../lib/payment_gateway_verify.php';

$isServerCallback = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $_POST + $_GET;

$orderId = isset($input['order_id']) && is_scalar($input['order_id']) ? trim((string) $input['order_id']) : '';
$billCode = isset($input['billcode']) && is_scalar($input['billcode']) ? trim((string) $input['billcode']) : '';
$orderId = preg_match('/\A[A-Za-z0-9-]{4,80}\z/', $orderId) ? $orderId : '';
$billCode = preg_match('/\A[A-Za-z0-9_-]{4,64}\z/', $billCode) ? $billCode : '';

$outcome = paymentSettleToyyib($conn, $orderId, $billCode, is_array($settings ?? null) ? $settings : []);

if ($isServerCallback) {
    if ($outcome === 'error') {
        http_response_code(503);
        header('Retry-After: 300');
        exit('retry');
    }
    http_response_code(200);
    exit('OK');
}

header('Location: ' . site_url('addfunds'));
exit();
