<?php

$title = "";
$title .= $languageArray["addfunds.title"];

$log_file = __DIR__ . '/../../error_log.txt';

$params = $_POST + $_GET;
$razorpayPaymentId = $params['razorpay_payment_id'] ?? '';
$razorpayOrderId   = $params['razorpay_order_id'] ?? '';
$razorpaySignature = $params['razorpay_signature'] ?? '';
$referenceId       = $params['reference_id'] ?? '';

$ref = $referenceId ?: ($razorpayOrderId ?: '');
if (empty($ref)) {
    header('location:' . site_url('addfunds'));
    exit();
}

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_extra = :extra LIMIT 1');
$statement->execute(['extra' => $ref]);
$payment = $statement->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    error_log(date('[Y-m-d H:i:s]') . " Curlec Callback Error: Payment not found for ref=" . $ref . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

if ((int)$payment['payment_status'] === 3) {
    header('location:' . site_url('addfunds'));
    exit();
}

$extras  = json_decode($payment['method_extras'], true);
$keySecret = $extras['secret'] ?? '';

// If signature params present, verify
if (!empty($razorpayPaymentId) && !empty($razorpaySignature)) {
    $data = $razorpayOrderId . '|' . $razorpayPaymentId;
    $computed = hash_hmac('sha256', $data, $keySecret);
    if (!hash_equals($computed, $razorpaySignature)) {
        error_log(date('[Y-m-d H:i:s]') . " Curlec Signature Mismatch for ref=" . $ref . "\n", 3, $log_file);
        header('location:' . site_url('addfunds'));
        exit();
    }
}

// Server-side payment verification (required)
$apiKey = $extras['api_key'] ?? '';
if (empty($apiKey) || empty($keySecret)) {
    error_log(date('[Y-m-d H:i:s]') . " Curlec Callback Error: Missing API credentials for ref=" . $ref . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

$ch = curl_init('https://api.razorpay.com/v1/payments/' . urlencode($razorpayPaymentId ?: $ref));
curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
curl_setopt($ch, CURLOPT_USERPWD, $apiKey . ':' . $keySecret);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 20);
$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code !== 200) {
    error_log(date('[Y-m-d H:i:s]') . " Curlec API Error: HTTP " . $code . " for ref=" . $ref . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

$j = json_decode($resp, true);
if (!is_array($j) || ($j['status'] ?? '') !== 'captured') {
    paymentFail($conn, (int) $payment['payment_id'], 'not_captured', [
        'gateway' => 'curlec',
        'status' => $j['status'] ?? 'unknown',
    ]);
    header('location:' . site_url('addfunds'));
    exit();
}

try {
    paymentComplete(
        $conn,
        (int) $payment['payment_id'],
        $razorpayPaymentId ?: ($j['id'] ?? ''),
        round(((int) $j['amount']) / 100, 2),
        (string) $j['currency'],
        [
            'gateway' => 'curlec',
            'payment_id' => $razorpayPaymentId ?: ($j['id'] ?? ''),
            'order_id' => $razorpayOrderId,
        ],
        $settings
    );
} catch (Throwable $e) {
    error_log('Curlec completion failed for ' . $ref . ': ' . $e->getMessage());
}

header('location:' . site_url('addfunds'));
exit();
