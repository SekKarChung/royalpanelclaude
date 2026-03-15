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

// Optional: S2S payment fetch before crediting (recommended)
$verified = false;
if (!empty($razorpayPaymentId) && !empty($keySecret) && !empty($extras['api_key'])) {
    $ch = curl_init('https://api.razorpay.com/v1/payments/' . urlencode($razorpayPaymentId));
    curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    curl_setopt($ch, CURLOPT_USERPWD, $extras['api_key'] . ':' . $keySecret);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code === 200) {
        $j = json_decode($resp, true);
        if (is_array($j) && ($j['status'] ?? '') === 'captured' && ($j['currency'] ?? '') === 'MYR') {
            $verified = true;
            $paidAmount = (int)($j['amount'] ?? 0); // in paise/sen
            $feePercent = (isset($extras['fee']) && is_numeric($extras['fee'])) ? (float)$extras['fee'] : 0.0;
            $expectedGross = (float)$payment['payment_amount'] + ((float)$payment['payment_amount'] * $feePercent / 100);
            $expectedSen   = (int)round($expectedGross * 100);
            if (abs($paidAmount - $expectedSen) > 1) {
                $verified = false;
                $conn->prepare('UPDATE payments SET fraud_risk=1, payment_status=:status WHERE payment_id=:id')
                     ->execute(['status' => 2, 'id' => $payment['payment_id']]);
            }
        }
    }
}

if (!$verified) {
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
        'note'        => json_encode(['gateway'=>'curlec','payload'=>$params], JSON_UNESCAPED_SLASHES),
        'txn_id'      => $razorpayPaymentId,
        'update_date' => date('Y-m-d H:i:s'),
        'mode'        => 'Otomatik',
        'id'          => $payment['payment_id'],
    ]);

    $balanceUpdate = $conn->prepare('UPDATE clients SET balance=:balance WHERE client_id=:id');
    $balanceUpdate->execute(['balance' => $newBalance, 'id' => $payment['client_id']]);

    $conn->commit();
} catch (Exception $e) {
    if ($conn->inTransaction()) { $conn->rollBack(); }
    error_log(date('[Y-m-d H:i:s]') . " Curlec Callback Error: Exception=" . $e->getMessage() . " ref=" . $ref . "\n", 3, $log_file);
}

header('location:' . site_url('addfunds'));
exit();
