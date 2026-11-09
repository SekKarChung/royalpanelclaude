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


$orderId = isset($_REQUEST['order_id']) ? trim($_REQUEST['order_id']) : '';
$statusId = isset($_REQUEST['status_id']) ? (string) $_REQUEST['status_id'] : '';
$billCode = isset($_REQUEST['billcode']) ? trim($_REQUEST['billcode']) : '';

if (empty($orderId)) {
    header('location:' . site_url('addfunds'));
    exit();
}

$statement = $conn->prepare('SELECT payments.payment_id, payments.client_id, payments.payment_amount, payments.payment_status, payments.payment_method, payments.payment_extra, payments.payment_note, payments.client_balance AS payment_record_balance, clients.balance AS client_balance_current, clients.referral, clients.first_name, clients.last_name, clients.email, payment_methods.method_name, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_extra = :extra LIMIT 1');
$statement->execute(['extra' => $orderId]);
$payment = $statement->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    header('location:' . site_url('addfunds'));
    exit();
}

if ((int) $payment['payment_status'] === 3) {
    header('location:' . site_url('addfunds'));
    exit();
}

$methodExtras = json_decode($payment['method_extras'], true);
$methodExtras = is_array($methodExtras) ? $methodExtras : [];

$secretKey = isset($methodExtras['secret_key']) ? trim($methodExtras['secret_key']) : '';
$feePercent = isset($methodExtras['fee']) ? (float) $methodExtras['fee'] : 0;
$exchangeRate = (isset($methodExtras['exchange_rate']) && $methodExtras['exchange_rate'] > 0) ? (float) $methodExtras['exchange_rate'] : 1;
$sandboxMode = !empty($methodExtras['sandbox_mode']) && (int) $methodExtras['sandbox_mode'] === 1;

$callbackSnapshot = [
    'status_id' => $statusId,
    'billcode' => $billCode,
    'order_id' => $orderId,
    'transaction_id' => isset($_REQUEST['transaction_id']) ? $_REQUEST['transaction_id'] : null,
    'amount' => isset($_REQUEST['amount']) ? $_REQUEST['amount'] : null,
];

if ($statusId !== '1') {
    paymentFail($conn, (int) $payment['payment_id'], 'gateway_failed', $callbackSnapshot);
    header('location:' . site_url('addfunds'));
    exit();
}

$verified = false;
$verificationData = null;

if (!empty($secretKey) && !empty($billCode)) {
    $verifyPayload = [
        'userSecretKey' => $secretKey,
        'billCode' => $billCode,
    ];
    $verifyCurl = curl_init();
    $baseUrl = $sandboxMode ? 'https://dev.toyyibpay.com' : 'https://toyyibpay.com';
    curl_setopt($verifyCurl, CURLOPT_URL, $baseUrl . '/index.php/api/getBillTransactions');
    curl_setopt($verifyCurl, CURLOPT_POST, 1);
    curl_setopt($verifyCurl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($verifyCurl, CURLOPT_POSTFIELDS, http_build_query($verifyPayload));
    curl_setopt($verifyCurl, CURLOPT_TIMEOUT, 30);
    $verifyResponse = curl_exec($verifyCurl);
    $verifyError = curl_errno($verifyCurl) ? curl_error($verifyCurl) : null;
    curl_close($verifyCurl);

    if (!$verifyError && $verifyResponse) {
        $decoded = json_decode($verifyResponse, true);
        if (is_array($decoded)) {
            foreach ($decoded as $row) {
                $rowBillCode = isset($row['billCode']) ? $row['billCode'] : null;
                $rowStatus = isset($row['billpaymentStatus']) ? (string) $row['billpaymentStatus'] : '';
                $rowExternal = isset($row['billExternalReferenceNo']) ? (string) $row['billExternalReferenceNo'] : '';
                if ($rowBillCode === $billCode && $rowStatus === '1' && $rowExternal === (string) $orderId) {
                    $verified = true;
                    $verificationData = $row;
                    break;
                }
            }
        }
    }
}

if (!$verified || !$verificationData) {
    error_log('ToyyibPay verification failed for ' . $orderId);
    header('Location:' . site_url('addfunds'));
    exit();
}

$gatewayTransactionId = (string) (
    $verificationData['billpaymentInvoiceNo'] ??
    $verificationData['billpaymentTransactionId'] ??
    $callbackSnapshot['transaction_id'] ??
    ''
);

if ($gatewayTransactionId === '') {
    error_log('ToyyibPay transaction ID missing for ' . $orderId);
    header('Location:' . site_url('addfunds'));
    exit();
}

paymentComplete(
    $conn,
    (int) $payment['payment_id'],
    $gatewayTransactionId,
    (float) $verificationData['billpaymentAmount'],
    'MYR',
    [
        'gateway' => 'toyyibpay',
        'bill_code' => $billCode,
        'order_id' => $orderId,
        'verification' => $verificationData,
    ],
    $settings
);

header('Location:' . site_url('addfunds'));
exit();
?>
