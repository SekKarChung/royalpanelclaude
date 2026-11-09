<?php

$title = "";
$title .= $languageArray["addfunds.title"];

$log_file = __DIR__ . '/../../error_log.txt';

$params = $_POST + $_GET;
$razorpayPaymentId = (string) ($params['razorpay_payment_id'] ?? '');
$razorpaySignature = (string) ($params['razorpay_signature'] ?? '');
$referenceId       = (string) ($params['razorpay_payment_link_reference_id'] ?? '');
$linkId            = (string) ($params['razorpay_payment_link_id'] ?? '');
$linkStatus        = (string) ($params['razorpay_payment_link_status'] ?? '');

if ($referenceId === '' || $linkId === '') {
    header('location:' . site_url('addfunds'));
    exit();
}
$ref = $referenceId;

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_method = 45 AND payments.payment_extra = :extra LIMIT 1');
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

// The payment-link callback always carries a signature; a request without one is never settled.
if ($razorpayPaymentId === '' || $razorpaySignature === '') {
    header('location:' . site_url('addfunds'));
    exit();
}
$data = $linkId . '|' . $referenceId . '|' . $linkStatus . '|' . $razorpayPaymentId;
$computed = hash_hmac('sha256', $data, $keySecret);
if (!hash_equals($computed, $razorpaySignature)) {
    error_log(date('[Y-m-d H:i:s]') . " Curlec Signature Mismatch for ref=" . $ref . "\n", 3, $log_file);
    http_response_code(403);
    exit('Invalid signature');
}

// Only a paid payment link may credit balance.
if (strtolower($linkStatus) !== 'paid') {
    header('location:' . site_url('addfunds'));
    exit();
}

// Server-side payment verification (required)
$apiKey = $extras['api_key'] ?? '';
if (empty($apiKey) || empty($keySecret)) {
    error_log(date('[Y-m-d H:i:s]') . " Curlec Callback Error: Missing API credentials for ref=" . $ref . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

$ch = curl_init('https://api.razorpay.com/v1/payments/' . urlencode($razorpayPaymentId));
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
            'payment_link_id' => $linkId,
            'payment_link_reference_id' => $referenceId,
        ],
        $settings
    );
} catch (Throwable $e) {
    error_log('Curlec completion failed for ' . $ref . ': ' . $e->getMessage());
}

header('location:' . site_url('addfunds'));
exit();
