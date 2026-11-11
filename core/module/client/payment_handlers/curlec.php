<?php

$extraConf = json_decode($method["method_extras"], true);
$keyId = $extraConf["api_key"] ?? "";
$keySecret = $extraConf["secret"] ?? "";
$merchantId = $extraConf["merchant_id"] ?? "";

try {
    if (empty($keyId) || empty($keySecret)) {
        $error = 1;
        $errorText =
            "Curlec configuration is incomplete. Please contact support.";
        Logger::error('Payment initiation failed', ['gateway' => 'curlec', 'event' => 'configuration_missing'], 'app');
    } else {
        $orderId = "CRLC-" . paymentGenerateCode();
        // A missing catalogue rate must never become an implicit 1:1 charge.
        $effectiveRate = paymentGatewayExchangeRate(
            $conn, (string) ($currency["name"] ?? ''), 'MYR', $extraConf["exchange_rate"] ?? null
        );

        $pending = paymentCreatePending(
            $conn,
            $user,
            $method,
            $amounts,
            (string) $currency["name"],
            "MYR",
            $effectiveRate,
            $orderId,
            ["gateway" => "curlec"],
        );

        $gatewayAmount = round((float) $pending["gateway_amount"], 2);
        $amountCents = (int) round($gatewayAmount * 100);

        $payload = [
            "amount" => $amountCents,
            "currency" => "MYR",
            "accept_partial" => false,
            "reference_id" => $orderId,
            "description" => "Balance Top Up",
            "customer" => [
                "name" => trim(
                    ($user["first_name"] ?? "") .
                        " " .
                        ($user["last_name"] ?? ""),
                ),
                "email" => $user["email"],
                "contact" => $user["telephone"],
            ],
            "notes" => [
                "payment_id" => (string) $pending["payment_id"],
                "reference_id" => $orderId,
            ],
            "notify" => ["email" => true, "sms" => true],
            "callback_url" => site_url("curlec"),
            "callback_method" => "get",
        ];

        $ch = curl_init("https://api.razorpay.com/v1/payment_links");
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, $keyId . ":" . $keySecret);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: application/json",
            "Accept: application/json",
        ]);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) ? curl_error($ch) : null;
        curl_close($ch);

        $json = is_string($response) ? json_decode($response, true) : null;
        if (
            $httpcode === 200 &&
            is_array($json) &&
            !empty($json["short_url"]) &&
            isset($json["id"]) && is_string($json["id"]) &&
            preg_match('/\Aplink_[A-Za-z0-9]+\z/', $json["id"])
        ) {
            paymentBindGatewayObject($conn, (int) $pending['payment_id'], $json['id']);
            header("Location: " . $json["short_url"]);
            exit();
        } else {
            $error = 1;
            $errorText =
                "Could not create Curlec payment link. Please try again later.";
            // Mark the pending payment as failed so no misleading pending entry remains
            if (!empty($pending['payment_id'])) {
                paymentFail($conn, (int) $pending['payment_id'], 'Curlec gateway creation failed', [
                    'http_code' => $httpcode,
                    'curl_error' => $curlError,
                ]);
            }
            Logger::error('Payment initiation failed', ['gateway' => 'curlec', 'event' => 'provider_error', 'http_status' => (int) $httpcode], 'app');
        }
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    Logger::error('Payment initiation failed', ['gateway' => 'curlec', 'event' => 'initiation_error'], 'app');
}
