<?php

$extraConf = json_decode($method['method_extras'], true);
$apiKey       = $extraConf['api_key'] ?? '';
$collectionId = $extraConf['collection_id'] ?? '';
$xSignature   = $extraConf['x_signature'] ?? '';
$baseUrl      = 'https://www.billplz.com';
$log_file     = __DIR__ . '/../../../../error_log.txt';

if (empty($apiKey) || empty($collectionId)) {
    $error = 1;
    $errorText = 'Billplz configuration is incomplete. Please contact support.';
    error_log(date('[Y-m-d H:i:s]') . " Billplz Error: Missing API Key or Collection ID\n", 3, $log_file);
} else {
    $billOrderId = 'BP-' . time() . '-' . $user['client_id'];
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
    $amountCents = (int)round($gatewayAmount * 100); // Billplz amount in sen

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
        'extra'  => $billOrderId
    ]);

    if ($insert) {
        $payload = [
            'collection_id' => $collectionId,
            'email'         => $user['email'],
            'name'          => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
            'amount'        => $amountCents,
            'callback_url'  => site_url('billplz'),
            'redirect_url'  => site_url('billplz'),
            'reference_1_label' => 'Order',
            'reference_1'       => $billOrderId,
            'description'       => 'Balance Top Up',
        ];

        $ch = curl_init($baseUrl . '/api/v3/bills');
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, $apiKey . ':');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json'
        ]);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) ? curl_error($ch) : null;
        curl_close($ch);

        $json = json_decode($response, true);
        if ($httpcode === 200 && is_array($json) && !empty($json['url'])) {
            header('Location: ' . $json['url']);
            exit();
        } else {
            $error = 1;
            if ($httpcode === 401) {
                $errorText = 'Billplz credentials rejected (401). Please verify API Key and Collection ID.';
            } else {
                $errorText = 'Could not create Billplz bill. Please try again later.';
            }
            error_log(date('[Y-m-d H:i:s]') . " Billplz API Error: HTTP " . $httpcode . " | cURL: " . $curlError . " | collection_id=" . $collectionId . " | Response: " . $response . "\n", 3, $log_file);
        }
    } else {
        $error = 1;
        $errorText = 'Could not create payment record.';
        error_log(date('[Y-m-d H:i:s]') . " Billplz DB Error: Could not create payment record.\n", 3, $log_file);
    }
}
