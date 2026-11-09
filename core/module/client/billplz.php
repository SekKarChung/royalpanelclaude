<?php
require_once __DIR__ . '/../../lib/payment_gateway_verify.php';

$isServerCallback = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

$billId = '';
if (isset($_POST['id']) && is_scalar($_POST['id'])) {
    $billId = (string) $_POST['id'];
} elseif (isset($_GET['billplz']) && is_array($_GET['billplz']) && isset($_GET['billplz']['id']) && is_scalar($_GET['billplz']['id'])) {
    $billId = (string) $_GET['billplz']['id'];
} elseif (isset($_GET['id']) && is_scalar($_GET['id'])) {
    $billId = (string) $_GET['id'];
}
$billId = preg_match('/\A[A-Za-z0-9_-]{4,64}\z/', $billId) ? $billId : '';

$outcome = $billId === '' ? 'unknown_bill' : paymentSettleBillplz($conn, $billId, is_array($settings ?? null) ? $settings : []);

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
