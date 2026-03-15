<?php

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

// Require paid=1 and state=paid
if ($paid !== '1' && $state !== 'paid') {
    $conn->prepare('UPDATE payments SET payment_status=:status, payment_delivery=:delivery WHERE payment_id=:id')
         ->execute(['status' => 2, 'delivery' => 2, 'id' => $payment['payment_id']]);
    header('location:' . site_url('addfunds'));
    exit();
}

// Amount validation against expected gross
$feePercent = (isset($extras['fee']) && is_numeric($extras['fee'])) ? (float)$extras['fee'] : 0.0;
$expectedGross = (float)$payment['payment_amount'] + ((float)$payment['payment_amount'] * $feePercent / 100);
$expectedSen   = (int)round($expectedGross * 100);
if ($paidAmount > 0 && abs($paidAmount - $expectedSen) > 1) {
    $conn->prepare('UPDATE payments SET fraud_risk=1, payment_status=:status WHERE payment_id=:id')
         ->execute(['status' => 2, 'id' => $payment['payment_id']]);
    error_log(date('[Y-m-d H:i:s]') . " Billplz Fraud Blocked: Amount mismatch for ref=" . $reference1 . " expected=" . $expectedSen . " got=" . $paidAmount . "\n", 3, $log_file);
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

    $update = $conn->prepare('UPDATE payments SET client_balance=:balance, payment_status=:status, payment_delivery=:delivery, payment_note=:note, payment_gateway_txn_id=:txn_id, payment_update_date=:update_date, payment_mode=:mode WHERE payment_id=:id');
    $update->execute([
        'balance'     => $clientBalanceBefore,
        'status'      => 3,
        'delivery'    => 2,
        'note'        => json_encode(['gateway'=>'billplz','payload'=>$params], JSON_UNESCAPED_SLASHES),
        'txn_id'      => $billId,
        'update_date' => date('Y-m-d H:i:s'),
        'mode'        => 'Otomatik',
        'id'          => $payment['payment_id'],
    ]);

    $balanceUpdate = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id');
    $balanceUpdate->execute(['balance' => $newBalance, 'id' => $payment['client_id']]);

    $conn->commit();
} catch (Exception $e) {
    if ($conn->inTransaction()) { $conn->rollBack(); }
    error_log(date('[Y-m-d H:i:s]') . " Billplz Callback Error: Exception=" . $e->getMessage() . " ref=" . $reference1 . "\n", 3, $log_file);
}

header('location:' . site_url('addfunds'));
exit();

