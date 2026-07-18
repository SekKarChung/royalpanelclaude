<?php

$extraConf = json_decode($method["method_extras"], true);
$merchantCode = $extraConf["merchant_code"] ?? "";
$merchantKey = $extraConf["merchant_key"] ?? "";
$log_file = __DIR__ . "/../../../../error_log.txt";

try {
    if (empty($merchantCode) || empty($merchantKey)) {
        $error = 1;
        $errorText =
            "Fiuu configuration is incomplete. Please contact support.";
        error_log(
            date("[Y-m-d H:i:s]") .
                " Fiuu Error: Missing merchant code or key\n",
            3,
            $log_file,
        );
    } else {
        $orderId = "FIUU-" . paymentGenerateCode();

        // Compute conversion to MYR
        $effectiveRate = 1.0;
        if (
            isset($extraConf["exchange_rate"]) &&
            (float) $extraConf["exchange_rate"] > 0
        ) {
            $effectiveRate = (float) $extraConf["exchange_rate"];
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
            ["gateway" => "fiuu"],
        );

        $gatewayAmount = round((float) $pending["gateway_amount"], 2);
        $amountStr = number_format($gatewayAmount, 2, ".", "");
        $currencyCode = "MYR";
        $prodDesc = "Balance Top Up";
        $userName = trim(
            ($user["first_name"] ?? "") . " " . ($user["last_name"] ?? ""),
        );
        $email = $user["email"];
        $phone = $user["telephone"];
        $responseURL = site_url("fiuu");
        $backendURL = site_url("fiuu");

        // Signature (SHA256 of MerchantKey + MerchantCode + RefNo + Amount + Currency)
        $signSource =
            $merchantKey .
            $merchantCode .
            $orderId .
            $amountStr .
            $currencyCode;
        $signature = base64_encode(hash("sha256", $signSource, true));

        // Gateway URL
        $gatewayUrl = "https://payment.ipay88.com.my/epayment/entry.asp";

        // Auto-post form
        echo '<form id="fiuu-form" action="' . $gatewayUrl . '" method="POST">';
        echo '<input type="hidden" name="MerchantCode" value="' .
            htmlspecialchars($merchantCode) .
            '">';
        echo '<input type="hidden" name="PaymentId" value="">';
        echo '<input type="hidden" name="RefNo" value="' .
            htmlspecialchars($orderId) .
            '">';
        echo '<input type="hidden" name="Amount" value="' .
            htmlspecialchars($amountStr) .
            '">';
        echo '<input type="hidden" name="Currency" value="' .
            $currencyCode .
            '">';
        echo '<input type="hidden" name="ProdDesc" value="' .
            htmlspecialchars($prodDesc) .
            '">';
        echo '<input type="hidden" name="UserName" value="' .
            htmlspecialchars($userName) .
            '">';
        echo '<input type="hidden" name="UserEmail" value="' .
            htmlspecialchars($email) .
            '">';
        echo '<input type="hidden" name="UserContact" value="' .
            htmlspecialchars($phone) .
            '">';
        echo '<input type="hidden" name="ResponseURL" value="' .
            htmlspecialchars($responseURL) .
            '">';
        echo '<input type="hidden" name="BackendURL" value="' .
            htmlspecialchars($backendURL) .
            '">';
        echo '<input type="hidden" name="SignatureType" value="SHA256">';
        echo '<input type="hidden" name="Signature" value="' .
            htmlspecialchars($signature) .
            '">';
        echo '<input type="hidden" name="Lang" value="UTF-8">';
        echo '<input type="hidden" name="Remark" value="">';
        echo '</form><script type="text/javascript">document.getElementById("fiuu-form").submit();</script>';
        exit();
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [Fiuu] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
