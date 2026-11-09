<?php

$title = "";
$title .= $languageArray["addfunds.title"];

$log_file = __DIR__ . '/../../error_log.txt';

$params = $_POST + $_GET;
$refNo     = $params['RefNo'] ?? '';
$amountStr = $params['Amount'] ?? '';
$currency  = $params['Currency'] ?? '';
$transId   = $params['TransId'] ?? '';
$signature = $params['Signature'] ?? '';
$remark    = $params['Remark'] ?? '';

if (empty($refNo)) {
    header('location:' . site_url('addfunds'));
    exit();
}

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_method = 46 AND payments.payment_extra = :extra LIMIT 1');
$statement->execute(['extra' => $refNo]);
$payment = $statement->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    error_log(date('[Y-m-d H:i:s]') . " Fiuu Callback Error: Payment not found for ref=" . $refNo . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

if ((int)$payment['payment_status'] === 3) {
    header('location:' . site_url('addfunds'));
    exit();
}

$extras = json_decode($payment['method_extras'], true);
$merchantKey = $extras['merchant_key'] ?? '';
$merchantCode = $extras['merchant_code'] ?? '';

// Verify signature: base64(sha256(MerchantKey + MerchantCode + PaymentId + RefNo + Amount + Currency + Status))
$paymentId = $params['PaymentId'] ?? '';
$status    = $params['Status'] ?? '';
$signSource = $merchantKey . $merchantCode . $paymentId . $refNo . $amountStr . $currency . $status;
$computed = base64_encode(hash('sha256', $signSource, true));
if (!hash_equals($computed, (string)$signature)) {
    error_log(date('[Y-m-d H:i:s]') . " Fiuu Signature Mismatch for ref=" . $refNo . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

if ((string)$status !== '1') {
    paymentFail($conn, (int) $payment['payment_id'], 'gateway_failed', $params);
    header('location:' . site_url('addfunds'));
    exit();
}

try {
    paymentComplete(
        $conn,
        (int) $payment['payment_id'],
        $transId,
        (float) $amountStr,
        $currency,
        [
            'gateway' => 'fiuu',
            'reference' => $refNo,
            'transaction_id' => $transId,
            'status' => $status,
        ],
        $settings
    );
} catch (Throwable $e) {
    error_log('Fiuu completion failed for ' . $refNo . ': ' . $e->getMessage());
}

header('location:' . site_url('addfunds'));
exit();
