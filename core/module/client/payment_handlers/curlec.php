<?php

$extraConf = json_decode($method['method_extras'], true);
$keyId      = $extraConf['api_key'] ?? '';
$keySecret  = $extraConf['secret'] ?? '';
$merchantId = $extraConf['merchant_id'] ?? '';
$log_file   = __DIR__ . '/../../../../error_log.txt';

if (empty($keyId) || empty($keySecret)) {
    $error = 1;
    $errorText = 'Curlec configuration is incomplete. Please contact support.';
    error_log(date('[Y-m-d H:i:s]') . " Curlec Error: Missing Key ID or Key Secret\n", 3, $log_file);
} else {
    $orderId     = 'CRLC-' . time() . '-' . $user['client_id'];
    // Compute conversion to MYR
    $effectiveRate = 1.0;
    if (isset($extraConf['exchange_rate']) && (float)$extraConf['exchange_rate'] > 0) {
        $effectiveRate = (float)$extraConf['exchange_rate'];
    } else {
        $fromCode = isset($currency['name']) ? $currency['name'] : (function_exists('abcus') ? abcus('id', $settings['site_currency'], 'name') : 'MYR');
        $toCode = 'MYR';
        if ($fromCode !== $toCode && function_exists('abcus')) {
            $fromInv = (float) abcus('name', $fromCode, 'inverse_value');
            $toInv = (float) abcus('name', $toCode, 'inverse_value');
            if ($fromInv > 0 && $toInv > 0) {
                $effectiveRate = $fromInv / $toInv;
            }
        }
    }
    $gatewayAmount = round($amount_fee * $effectiveRate, 2);
    $amountCents = (int)round($gatewayAmount * 100); // MYR in sen

    // Create initial payment record
    $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
    $insert->execute([
        'c_id'   => $user['client_id'],
        'amount' => $amount,
        'code'   => $paymentCode,
        'method' => $method_id,
        'mode'   => 'Otomatik',
        'date'   => date('Y.m.d H:i:s'),
        'ip'     => GetIP(),
        'extra'  => $orderId
    ]);

    if ($insert) {
        $payload = [
            'amount'       => $amountCents,
            'currency'     => 'MYR',
            'accept_partial' => false,
            'reference_id' => $orderId,
            'description'  => 'Balance Top Up',
            'customer'     => [
                'name'    => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
                'email'   => $user['email'],
                'contact' => $user['telephone']
            ],
            'notify' => ['email' => true, 'sms' => true],
            'callback_url'   => site_url('curlec'),
            'callback_method'=> 'get'
        ];

        $ch = curl_init('https://api.razorpay.com/v1/payment_links');
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, $keyId . ':' . $keySecret);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) ? curl_error($ch) : null;
        curl_close($ch);

        $json = json_decode($response, true);
        if ($httpcode === 200 && is_array($json) && !empty($json['short_url'])) {
            header('Location: ' . $json['short_url']);
            exit();
        } else {
            $error = 1;
            $errorText = 'Could not create Curlec payment link. Please try again later.';
            error_log(date('[Y-m-d H:i:s]') . " Curlec API Error: HTTP " . $httpcode . " | cURL: " . $curlError . " | Response: " . $response . "\n", 3, $log_file);
        }
    } else {
        $error = 1;
        $errorText = 'Could not create payment record.';
        error_log(date('[Y-m-d H:i:s]') . " Curlec DB Error: Could not create payment record.\n", 3, $log_file);
    }
}
