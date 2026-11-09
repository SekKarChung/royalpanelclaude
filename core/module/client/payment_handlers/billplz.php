<?php

$extraConf = json_decode($method["method_extras"], true);
$apiKey = $extraConf["api_key"] ?? "";
$collectionId = $extraConf["collection_id"] ?? "";
$xSignature = $extraConf["x_signature"] ?? "";
$baseUrl = "https://www.billplz.com";
$log_file = __DIR__ . "/../../../../error_log.txt";

try {
    if (empty($apiKey) || empty($collectionId)) {
        $error = 1;
        $errorText =
            "Billplz configuration is incomplete. Please contact support.";
        error_log(
            date("[Y-m-d H:i:s]") .
                " Billplz Error: Missing API Key or Collection ID\n",
            3,
            $log_file,
        );
    } else {
        $billOrderId = "BP-" . paymentGenerateCode();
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
            $billOrderId,
            ["gateway" => "billplz"],
        );

        $gatewayAmount = round((float) $pending["gateway_amount"], 2);
        $amountCents = (int) round($gatewayAmount * 100);

        $payload = [
            "collection_id" => $collectionId,
            "email" => $user["email"],
            "name" => trim(
                ($user["first_name"] ?? "") . " " . ($user["last_name"] ?? ""),
            ),
            "amount" => $amountCents,
            "callback_url" => site_url("billplz"),
            "redirect_url" => site_url("billplz"),
            "reference_1_label" => "Order",
            "reference_1" => $billOrderId,
            "description" => "Balance Top Up",
        ];

        $ch = curl_init($baseUrl . "/api/v3/bills");
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, $apiKey . ":");
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: application/x-www-form-urlencoded",
            "Accept: application/json",
        ]);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) ? curl_error($ch) : null;
        curl_close($ch);

        $json = json_decode($response, true);
        if ($httpcode === 200 && is_array($json) && !empty($json["url"]) && !empty($json["id"])) {
            $bind = $conn->prepare(
                "UPDATE payments SET payment_gateway_object_id = :bill WHERE payment_id = :id AND payment_gateway_object_id IS NULL",
            );
            $bind->execute([
                "bill" => (string) $json["id"],
                "id" => (int) $pending["payment_id"],
            ]);
            header("Location: " . $json["url"]);
            exit();
        } else {
            paymentFail($conn, $pending["payment_id"], "bill_creation_failed", [
                "http_code" => $httpcode,
            ]);

            $error = 1;
            if ($httpcode === 401) {
                $errorText =
                    "Billplz credentials rejected (401). Please verify API Key and Collection ID.";
            } else {
                $errorText =
                    "Could not create Billplz bill. Please try again later.";
            }
            error_log(
                date("[Y-m-d H:i:s]") .
                    " Billplz API Error: HTTP " .
                    $httpcode .
                    " | cURL: " .
                    $curlError .
                    " | collection_id=" .
                    $collectionId .
                    "\n",
                3,
                $log_file,
            );
        }
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [Billplz] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
