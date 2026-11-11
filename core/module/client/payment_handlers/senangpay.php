<?php

try {
    $merchantId = $extra["merchant_id"];
    $secretKey = $extra["secret_key"];
    $orderId = "SP-" . paymentGenerateCode();

    // Check for empty credentials
    if (empty($merchantId) || empty($secretKey)) {
        $error = 1;
        $errorText =
            "Senangpay configuration is incomplete. Please contact support.";
        Logger::error('Payment initiation failed', ['gateway' => 'senangpay', 'event' => 'configuration_missing'], 'app');
    } else {
        // Prepare parameters according to senangPay Open API
        $detail = "Balance_Top_Up";
        // A missing catalogue rate must never become an implicit 1:1 charge.
        $effectiveRate = paymentGatewayExchangeRate(
            $conn, (string) ($currency["name"] ?? ''), 'MYR', $extra["exchange_rate"] ?? null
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
            ["gateway" => "senangpay"],
        );

        $gatewayAmount = round((float) $pending["gateway_amount"], 2);
        $amountToCharge = number_format($gatewayAmount, 2, ".", "");
        $name = trim(
            ($user["first_name"] ?? "") . " " . ($user["last_name"] ?? ""),
        );
        $email = $user["email"];
        $phone = $user["telephone"];

        // Open API hash: md5(secret_key + detail + amount + order_id)
        $stringToHash = $secretKey . $detail . $amountToCharge . $orderId;
        $hashedString = md5($stringToHash);

        $redirectUrl = "https://app.senangpay.my/payment/" . rawurlencode((string) $merchantId);

        $redirectParams = [
            "detail" => $detail,
            "amount" => $amountToCharge,
            "order_id" => $orderId,
            "name" => $name,
            "email" => $email,
            "phone" => $phone,
            "hash" => $hashedString,
        ];

        // Create initial payment record
        // Already created via paymentCreatePending() above

        // Auto-post form to senangPay
        echo '<form id="senangpay-form" action="' .
            $redirectUrl .
            '" method="POST">';
        foreach ($redirectParams as $key => $value) {
            echo '<input type="hidden" name="' .
                htmlspecialchars($key, ENT_QUOTES, "UTF-8") .
                '" value="' .
                htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8") .
                '">';
        }
        echo '</form><script type="text/javascript">document.getElementById("senangpay-form").submit();</script>';
        exit();
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    Logger::error('Payment initiation failed', ['gateway' => 'senangpay', 'event' => 'initiation_error'], 'app');
}
