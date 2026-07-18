<?php

try {
    $merchantId = $extra["merchant_id"];
    $secretKey = $extra["secret_key"];
    $orderId = "SP-" . paymentGenerateCode();
    $log_file = __DIR__ . "/../../../../error_log.txt";

    // Check for empty credentials
    if (empty($merchantId) || empty($secretKey)) {
        $error = 1;
        $errorText =
            "Senangpay configuration is incomplete. Please contact support.";
        $log_message =
            date("[Y-m-d H:i:s]") .
            " Senangpay Error: Configuration is incomplete. Merchant ID or Secret Key is missing.\n";
        error_log($log_message, 3, $log_file);
    } else {
        // Prepare parameters according to senangPay Open API
        $detail = "Balance_Top_Up";
        // Determine conversion to MYR
        $effectiveRate = 1.0;
        if (
            isset($extra["exchange_rate"]) &&
            (float) $extra["exchange_rate"] > 0
        ) {
            $effectiveRate = (float) $extra["exchange_rate"];
        } else {
            $fromCode = isset($currency["name"])
                ? $currency["name"]
                : (function_exists("abcus")
                    ? abcus("id", $settings["site_currency"], "name")
                    : "MYR");
            $toCode = "MYR";
            if ($fromCode !== $toCode && function_exists("abcus")) {
                $fromInv = (float) abcus("name", $fromCode, "inverse_value");
                $toInv = (float) abcus("name", $toCode, "inverse_value");
                if ($fromInv > 0 && $toInv > 0) {
                    $effectiveRate = $fromInv / $toInv;
                }
            }
        }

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

        $redirectUrl = "https://app.senangpay.my/payment/" . $merchantId;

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
    error_log(
        date("[Y-m-d H:i:s]") .
            " [SENANGPAY] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
