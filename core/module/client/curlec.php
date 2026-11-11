<?php
require_once __DIR__ . '/../../lib/payment_gateway_verify.php';

// Payment-link returns use GET. Do not combine untrusted POST and query data.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Method not allowed');
}
$outcome = paymentSettleCurlec($conn, $_GET, is_array($settings ?? null) ? $settings : []);
if (in_array($outcome, ['invalid', 'unknown_payment'], true)) {
    http_response_code(403);
    exit('Invalid payment callback');
}
if ($outcome === 'unbound') {
    http_response_code(409);
    exit('Payment requires reconciliation');
}
if ($outcome === 'error') {
    http_response_code(503);
    header('Retry-After: 300');
    exit('Payment verification temporarily unavailable');
}
header('Location: ' . site_url('addfunds'));
exit();
