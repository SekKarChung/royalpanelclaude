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

$statement = $conn->prepare('SELECT payments.*, clients.balance AS client_balance_current, payment_methods.method_extras FROM payments INNER JOIN clients ON clients.client_id = payments.client_id INNER JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_extra = :extra LIMIT 1');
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
    $log_message = date('[Y-m-d H:i:s]') . " Senangpay Callback Error: Hash mismatch for order_id=" . $orderId . ". Provided=" . $hash . " Computed=" . $computedHash . "\n";
    error_log($log_message, 3, $log_file);
    // Do not proceed
    header('location:' . site_url('addfunds'));
    exit();
}

// Status must be success
if ((string)$statusId !== '1') {
    // Mark as failed safely
    $updateFail = $conn->prepare('UPDATE payments SET payment_status=:status, payment_delivery=:delivery, payment_note=:note WHERE payment_id=:id');
    $updateFail->execute([
        'status'   => 2,
        'delivery' => 2,
        'note'     => json_encode([
            'gateway' => 'senangpay',
            'status_id' => $statusId,
            'order_id' => $orderId,
            'transaction_id' => $transactionId,
            'msg' => $msg,
            'amount' => $amountParam,
        ], JSON_UNESCAPED_SLASHES),
        'id'       => $payment['payment_id'],
    ]);
    header('location:' . site_url('addfunds'));
    exit();
}

// Amount validation – compare against expected gross (amount + fee%)
$feePercent = (isset($extras['fee']) && is_numeric($extras['fee'])) ? (float)$extras['fee'] : 0.0;
$expectedGross = round((float)$payment['payment_amount'] + ((float)$payment['payment_amount'] * $feePercent / 100), 2);

if ($amountParam !== '') {
    $amountReceived = (float)$amountParam;
    if (abs($amountReceived - $expectedGross) > 0.01) {
        // Flag as fraud and do not credit
        $conn->prepare('UPDATE payments SET fraud_risk=1, payment_status=:status, payment_note=:note WHERE payment_id=:id')->execute([
            'status' => 2,
            'note'   => json_encode([
                'gateway' => 'senangpay',
                'reason' => 'amount_mismatch',
                'expected_gross' => $expectedGross,
                'received' => $amountReceived,
            ], JSON_UNESCAPED_SLASHES),
            'id'     => $payment['payment_id'],
        ]);
        $log_message = date('[Y-m-d H:i:s]') . " Senangpay Fraud Blocked: Amount mismatch for order_id=" . $orderId . " expected=" . $expectedGross . " got=" . $amountReceived . "\n";
        error_log($log_message, 3, $log_file);
        header('location:' . site_url('addfunds'));
        exit();
    }
}

// Idempotent completion with DB transaction
try {
    $conn->beginTransaction();

    // Re-check status to avoid race
    $recheck = $conn->prepare('SELECT payment_status FROM payments WHERE payment_id=:id FOR UPDATE');
    $recheck->execute(['id' => $payment['payment_id']]);
    $current = $recheck->fetch(PDO::FETCH_ASSOC);
    if ($current && (int)$current['payment_status'] === 3) {
        $conn->commit();
        header('location:' . site_url('addfunds'));
        exit();
    }

    // Save gateway transaction id (unique)
    $callbackSnapshot = [
        'gateway' => 'senangpay',
        'status_id' => $statusId,
        'order_id' => $orderId,
        'transaction_id' => $transactionId,
        'msg' => $msg,
        'amount' => $amountParam,
    ];

    $clientBalanceBefore = (float)$payment['client_balance_current'];
    $newBalance          = $clientBalanceBefore + (float)$payment['payment_amount'];

    $update = $conn->prepare('UPDATE payments SET client_balance=:balance, payment_status=:status, payment_delivery=:delivery, payment_note=:note, payment_gateway_txn_id=:txn_id, payment_update_date=:update_date, payment_mode=:mode WHERE payment_id=:id');
    $update->execute([
        'balance'     => $clientBalanceBefore,
        'status'      => 3,
        'delivery'    => 2,
        'note'        => json_encode($callbackSnapshot, JSON_UNESCAPED_SLASHES),
        'txn_id'      => $transactionId,
        'update_date' => date('Y-m-d H:i:s'),
        'mode'        => 'Otomatik',
        'id'          => $payment['payment_id'],
    ]);

    $balanceUpdate = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id');
    $balanceUpdate->execute([
        'balance' => $newBalance,
        'id'      => $payment['client_id'],
    ]);

    $conn->commit();
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    $log_message = date('[Y-m-d H:i:s]') . " Senangpay Callback Error: Exception=" . $e->getMessage() . " order_id=" . $orderId . "\n";
    error_log($log_message, 3, $log_file);
}

header('location:' . site_url('addfunds'));
exit();


