<?php

$title = "";
$title .= $languageArray["addfunds.title"];

$statusId       = isset($_GET['status_id']) ? (string) $_GET['status_id'] : '';
$orderId        = isset($_GET['order_id']) ? preg_replace('/[^A-Za-z0-9\-]/', '', (string) $_GET['order_id']) : '';
$transactionId  = isset($_GET['transaction_id']) ? trim((string) $_GET['transaction_id']) : '';
$msg            = isset($_GET['msg']) ? (string) $_GET['msg'] : '';
$hash           = isset($_GET['hash']) ? (string) $_GET['hash'] : '';
$amountParam    = isset($_GET['amount']) ? (string) $_GET['amount'] : (isset($_GET['amount_paid']) ? (string) $_GET['amount_paid'] : '');

$log_file = __DIR__ . '/../../error_log.txt';

if (empty($orderId)) {
    header('location:' . site_url('addfunds'));
    exit();
}

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_method = 43 AND payments.payment_extra = :extra LIMIT 1');
$statement->execute(['extra' => $orderId]);
$payment = $statement->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    $log_message = date('[Y-m-d H:i:s]') . " Senangpay Callback Error: Payment not found for order_id=" . $orderId . "\n";
    error_log($log_message, 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

if ((int)$payment['payment_status'] === 3) {
    header('location:' . site_url('addfunds'));
    exit();
}

$extras     = json_decode($payment['method_extras'], true);
$secretKey  = isset($extras['secret_key']) ? $extras['secret_key'] : '';
$merchantId = isset($extras['merchant_id']) ? $extras['merchant_id'] : '';

// Strict hash verification (per SenangPay guide for Open API/Merchant Hosted return)
$computedHash = md5($secretKey . $statusId . $orderId . $transactionId . $msg);
if (strcasecmp($hash, $computedHash) !== 0) {
    error_log(date('[Y-m-d H:i:s]') . " Senangpay Callback Error: Hash mismatch for order_id=" . $orderId . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

// Status must be success
if ((string)$statusId !== '1') {
    paymentFail($conn, (int) $payment['payment_id'], 'gateway_failed', $_GET);
    header('location:' . site_url('addfunds'));
    exit();
}

try {
    paymentComplete(
        $conn,
        (int) $payment['payment_id'],
        $transactionId,
        // The return URL carries no amount; the amount was fixed by the signed request at initiation.
        // Replace with the amount from SenangPay's order-status API once that endpoint is confirmed
        // in the SenangPay documentation and a sandbox fixture exists.
        (float) $payment['payment_gateway_amount'],
        'MYR',
        [
            'gateway' => 'senangpay',
            'status_id' => $statusId,
            'order_id' => $orderId,
            'transaction_id' => $transactionId,
            'message' => $msg,
        ],
        $settings
    );
} catch (Throwable $e) {
    Logger::error(
        "SenangPay completion failed",
        [
            "payment_id" => (int) $payment['payment_id'],
            "order_id" => $orderId,
            "error" => $e->getMessage(),
        ],
        "payment"
    );
}

header('location:' . site_url('addfunds'));
exit();
