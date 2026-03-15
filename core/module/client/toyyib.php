<?php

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
    $update = $conn->prepare('UPDATE payments SET payment_status=:status, payment_delivery=:delivery, payment_note=:note WHERE payment_id=:id');
    $update->execute([
        'status' => 2,
        'delivery' => 1,
        'note' => json_encode($callbackSnapshot, JSON_UNESCAPED_SLASHES),
        'id' => $payment['payment_id'],
    ]);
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

$callbackSnapshot['verified'] = $verified;

$baseAmount = (float) $payment['payment_amount'];
if ($verified && isset($verificationData['billpaymentAmount']) && $exchangeRate > 0) {
    $gatewayPaid = (float) $verificationData['billpaymentAmount'];
    $calculated = $exchangeRate ? round($gatewayPaid / $exchangeRate, 2) : $baseAmount;
    if ($calculated > 0) {
        $baseAmount = $calculated;
    }
}

$netAmount = $baseAmount;
if ($feePercent > 0) {
    $netAmount -= ($baseAmount * $feePercent / 100);
}

if ($netAmount < 0) {
    $netAmount = 0;
}

$payment_bonus = $conn->prepare('SELECT * FROM payments_bonus WHERE bonus_method=:method && bonus_from<=:from ORDER BY bonus_from DESC LIMIT 1');
$payment_bonus->execute(['method' => $payment['payment_method'], 'from' => $baseAmount]);
$paymentBonusRow = $payment_bonus->fetch(PDO::FETCH_ASSOC);

if ($paymentBonusRow) {
    $netAmount += ($netAmount * $paymentBonusRow['bonus_amount'] / 100);
}

$callbackSnapshot['net_amount'] = $netAmount;

$clientBalanceBefore = isset($payment['client_balance_current']) ? (float) $payment['client_balance_current'] : 0;
$payment['balance'] = $clientBalanceBefore;

$conn->beginTransaction();

$update = $conn->prepare('UPDATE payments SET client_balance=:balance, payment_amount=:amount, payment_status=:status, payment_delivery=:delivery, payment_note=:note, payment_gateway_txn_id=:txn_id, payment_mode=:mode WHERE payment_id=:id');
$updateResult = $update->execute([
    'balance' => $clientBalanceBefore,
    'amount' => $netAmount,
    'status' => 3,
    'delivery' => 2,
    'note' => json_encode($callbackSnapshot, JSON_UNESCAPED_SLASHES),
    'txn_id' => $callbackSnapshot['transaction_id'],
    'mode' => 'Otomatik',
    'id' => $payment['payment_id'],
]);

$balanceUpdate = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id');
$balanceResult = $balanceUpdate->execute([
    'balance' => $clientBalanceBefore + $netAmount,
    'id' => $payment['client_id'],
]);

$report = $conn->prepare('INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date');
$reportMessage = 'New ' . $netAmount . ' ' . $settings["currency"] . ' payment has been made with ' . $payment['method_name'];
if ($paymentBonusRow) {
    $reportMessage .= ' and included %' . $paymentBonusRow['bonus_amount'] . ' bonus.';
}
$reportResult = $report->execute([
    'c_id' => $payment['client_id'],
    'action' => $reportMessage,
    'ip' => GetIP(),
    'date' => date('Y-m-d H:i:s'),
]);

if ($updateResult && $balanceResult && $reportResult) {
    $conn->commit();
    referralCommission($payment, $baseAmount, $payment['payment_method']);
    header('location:' . site_url('addfunds'));
    echo 'OK';
} else {
    $conn->rollBack();
    header('location:' . site_url('addfunds'));
    echo 'NO';
}

session_unset();
?>
