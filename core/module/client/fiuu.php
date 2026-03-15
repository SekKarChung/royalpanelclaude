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

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_extra = :extra LIMIT 1');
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
    $conn->prepare('UPDATE payments SET payment_status=:status, payment_delivery=:delivery WHERE payment_id=:id')
         ->execute(['status' => 2, 'delivery' => 2, 'id' => $payment['payment_id']]);
    header('location:' . site_url('addfunds'));
    exit();
}

// Amount validation
$feePercent = (isset($extras['fee']) && is_numeric($extras['fee'])) ? (float)$extras['fee'] : 0.0;
$expectedGross = (float)$payment['payment_amount'] + ((float)$payment['payment_amount'] * $feePercent / 100);
$expectedStr   = number_format($expectedGross, 2, '.', '');
if ($currency !== 'MYR' || $amountStr !== $expectedStr) {
    $conn->prepare('UPDATE payments SET fraud_risk=1, payment_status=:status WHERE payment_id=:id')
         ->execute(['status' => 2, 'id' => $payment['payment_id']]);
    error_log(date('[Y-m-d H:i:s]') . " Fiuu Fraud Blocked: Amount mismatch for ref=" . $refNo . " expected=" . $expectedStr . " got=" . $amountStr . "\n", 3, $log_file);
    header('location:' . site_url('addfunds'));
    exit();
}

try {
    $conn->beginTransaction();

    $recheck = $conn->prepare('SELECT payment_status FROM payments WHERE payment_id=:id FOR UPDATE');
    $recheck->execute(['id' => $payment['payment_id']]);
    $current = $recheck->fetch(PDO::FETCH_ASSOC);
    if ($current && (int)$current['payment_status'] === 3) {
        $conn->commit();
        header('location:' . site_url('addfunds'));
        exit();
    }

    $clientBalanceBefore = (float)$payment['client_balance_current'];
    $newBalance          = $clientBalanceBefore + (float)$payment['payment_amount'];

    $update = $conn->prepare('UPDATE payments SET client_balance=:balance, payment_status=:status, payment_delivery=:delivery, payment_note=:note, payment_gateway_txn_id=:txn_id, payment_update_date=:update_date WHERE payment_id=:id');
    $update->execute([
        'balance'     => $clientBalanceBefore,
        'status'      => 3,
        'delivery'    => 2,
        'note'        => json_encode(['gateway'=>'fiuu','payload'=>$params], JSON_UNESCAPED_SLASHES),
        'txn_id'      => $transId,
        'update_date' => date('Y-m-d H:i:s'),
        'id'          => $payment['payment_id'],
    ]);

    $balanceUpdate = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id');
    $balanceUpdate->execute(['balance' => $newBalance, 'id' => $payment['client_id']]);

    $conn->commit();
} catch (Exception $e) {
    if ($conn->inTransaction()) { $conn->rollBack(); }
    error_log(date('[Y-m-d H:i:s]') . " Fiuu Callback Error: Exception=" . $e->getMessage() . " ref=" . $refNo . "\n", 3, $log_file);
}

header('location:' . site_url('addfunds'));
exit();

