<?php
// Fail closed while this gateway's authenticated settlement is being remediated.
// A server callback receives a retryable response; no wallet state is changed.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    http_response_code(503);
    header('Retry-After: 300');
    exit('Payment processing temporarily unavailable');
}
header('Location: ' . site_url('addfunds'));
exit();


$title = "";
$title .= $languageArray["addfunds.title"];

$log_file = __DIR__ . '/../../error_log.txt';

// Billplz sends either redirect (GET) or callback (POST JSON / form). Support both.
$params = $_POST + $_GET;

$billId        = $params['id'] ?? '';
$paid          = isset($params['paid']) ? (string)$params['paid'] : '';
$state         = $params['state'] ?? '';
$paidAmount    = isset($params['paid_amount']) ? (int)$params['paid_amount'] : 0; // in sen
$reference1    = $params['reference_1'] ?? '';
$xSignature    = $params['x_signature'] ?? '';

if (empty($reference1)) {
    header('location:' . site_url('addfunds'));
    exit();
}

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_extra = :extra LIMIT 1');
$statement->execute(['extra' => $reference1]);
$payment = $statement->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    error_log(date('[Y-m-d H:i:s]') . " Billplz Callback Error: Payment not found for ref=" . $reference1 . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

if ((int)$payment['payment_status'] === 3) {
    header('location:' . site_url('addfunds'));
    exit();
}

$extras   = json_decode($payment['method_extras'], true);
$secret   = $extras['x_signature'] ?? '';

// Verify x-signature (v4): x_signature = HMAC-SHA256(secret, sorted query string). Fallback to v3 if needed.
$keys = ['amount','collection_id','due_at','email','id','mobile','name','paid_amount','paid_at','paid','state','url','reference_1','reference_2'];
$base = [];
foreach ($keys as $k) {
    if (isset($params[$k])) {
        $base[] = $k . $params[$k];
    }
}
$toSign = implode('|', $base);
$computed = hash_hmac('sha256', $toSign, $secret);
if (!empty($secret) && !hash_equals($computed, (string)$xSignature)) {
    error_log(date('[Y-m-d H:i:s]') . " Billplz Signature Mismatch for ref=" . $reference1 . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

// Require paid=1 or state=paid
if ($paid !== '1' && $state !== 'paid') {
    paymentFail($conn, (int) $payment['payment_id'], 'gateway_not_paid', $params);
    header('location:' . site_url('addfunds'));
    exit();
}

try {
    paymentComplete(
        $conn,
        (int) $payment['payment_id'],
        $billId,
        round($paidAmount / 100, 2),
        'MYR',
        ['gateway' => 'billplz', 'bill_id' => $billId],
        $settings
    );
} catch (Throwable $e) {
    error_log('Billplz completion failed for ' . $reference1 . ': ' . $e->getMessage());
}

header('location:' . site_url('addfunds'));
exit();
