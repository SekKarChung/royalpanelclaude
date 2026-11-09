<?php
try {
    $secret_key = isset($extra["secret_key"]) ? trim($extra["secret_key"]) : "";
    $category_code = isset($extra["category_code"])
        ? trim($extra["category_code"])
        : "";
    $exchange_rate =
        isset($extra["exchange_rate"]) && $extra["exchange_rate"] > 0
            ? (float) $extra["exchange_rate"]
            : 0;
    $sandbox_mode =
        !empty($extra["sandbox_mode"]) && (int) $extra["sandbox_mode"] === 1;

    if (empty($secret_key) || empty($category_code)) {
        $error = 1;
        $errorText = "ToyyibPay configuration is incomplete.";
    } else {
        $billExternalReferenceNo = "TYP-" . paymentGenerateCode();
        $billName =
            "Deposit - " .
            (isset($user["first_name"]) && $user["first_name"]
                ? $user["first_name"]
                : (isset($user["email"])
                    ? $user["email"]
                    : "Customer"));
        $billDescription =
            "Balance recharge - " .
            (isset($user["email"]) ? $user["email"] : $billName);

        // Determine conversion to MYR if no explicit exchange_rate configured
        $effectiveRate = 1.0;
        if ($exchange_rate > 0) {
            $effectiveRate = (float) $exchange_rate;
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

        // Create pending payment record BEFORE calling the gateway API
        $pending = paymentCreatePending(
            $conn,
            $user,
            $method,
            $amounts,
            (string) $currency["name"],
            "MYR",
            $effectiveRate,
            $billExternalReferenceNo,
            ["gateway" => "toyyibpay"],
        );

        $gatewayAmount = round((float) $pending["gateway_amount"], 2);
        $billAmount = (int) round($gatewayAmount * 100);

        if ($billAmount <= 0) {
            paymentFail($conn, $pending["payment_id"], "amount_too_low");
            $error = 1;
            $errorText = "Payment amount is too low for ToyyibPay.";
        } else {
            $payload = [
                "userSecretKey" => $secret_key,
                "categoryCode" => $category_code,
                "billName" => $billName,
                "billDescription" => $billDescription,
                "billPriceSetting" => 1,
                "billPayorInfo" => 0,
                "billAmount" => (string) $billAmount,
                "billReturnUrl" =>
                    site_url("toyyib") .
                    "?order_id=" .
                    $billExternalReferenceNo,
                "billCallbackUrl" => site_url("toyyib"),
                "billCurrency" => "MYR",
                "billExternalReferenceNo" => $billExternalReferenceNo,
                "billTo" => trim(
                    (isset($user["first_name"]) ? $user["first_name"] : "") .
                        " " .
                        (isset($user["last_name"]) ? $user["last_name"] : ""),
                ),
                "billEmail" => isset($user["email"]) ? $user["email"] : "",
                "billPhone" => isset($user["telephone"])
                    ? $user["telephone"]
                    : "",
                "billSplitPayment" => 0,
                "billSplitPaymentArgs" => "",
                "billPaymentChannel" => 0,
            ];

            $apiBase = $sandbox_mode
                ? "https://dev.toyyibpay.com"
                : "https://toyyibpay.com";
            $curl = curl_init();
            curl_setopt($curl, CURLOPT_POST, 1);
            curl_setopt(
                $curl,
                CURLOPT_URL,
                $apiBase . "/index.php/api/createBill",
            );
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($payload));
            curl_setopt($curl, CURLOPT_TIMEOUT, 30);
            $response = curl_exec($curl);
            $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $curlError = curl_errno($curl) ? curl_error($curl) : null;
            curl_close($curl);

            $result = json_decode($response, true);

            if (
                $httpcode !== 200 ||
                $curlError ||
                !is_array($result) ||
                empty($result[0]["BillCode"])
            ) {
                paymentFail(
                    $conn,
                    $pending["payment_id"],
                    "bill_creation_failed",
                    [
                        "http_code" => $httpcode,
                        "curl_error" => $curlError,
                    ],
                );
                $error = 1;
                $errorText =
                    "ToyyibPay could not create a bill. Please try again later.";
                error_log(
                    "ToyyibPay API Error: HTTP Code " .
                        $httpcode .
                        " | cURL Error: " .
                        $curlError .
                        " | API Response: " .
                        $response,
                );
            } else {
                $billCode = $result[0]["BillCode"];

                $bind = $conn->prepare(
                    "UPDATE payments SET payment_gateway_object_id = :bill WHERE payment_id = :id AND payment_gateway_object_id IS NULL",
                );
                $bind->execute([
                    "bill" => (string) $billCode,
                    "id" => (int) $pending["payment_id"],
                ]);

                // Update the pending payment record with the bill code
                $update = $conn->prepare(
                    "UPDATE payments SET payment_note=:note, payment_update_date=:date WHERE payment_id=:id",
                );
                $update->execute([
                    "note" => json_encode(
                        ["gateway" => "toyyibpay", "bill_code" => $billCode],
                        JSON_UNESCAPED_SLASHES,
                    ),
                    "date" => date("Y-m-d H:i:s"),
                    "id" => $pending["payment_id"],
                ]);

                $success = 1;
                $successText =
                    "Your payment was initiated successfully, you are being redirected..";
                $redirectUrl = rtrim($apiBase, "/") . "/" . $billCode;
                header("Location:" . $redirectUrl);
                exit();
            }
        }
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") .
            " [TOYYIBPAY] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
