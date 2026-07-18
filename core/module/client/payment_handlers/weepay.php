<?php

try {
    $weepay["Auth"] = [
        "bayiId" => $extra["bayi_id"],
        "apiKey" => $extra["api_key"],
        "secretKey" => $extra["secret_key"],
    ];

    $weepay["Data"] = [
        "paidPrice" => $amount_fee,
        "orderId" => $paymentCode,
        "locale" => "en",
        "ipAddress" => GetIP(),
        "callBackUrl" => site_url("payment/weepay?token=" . $paymentCode),
        "outSourceId" => $paymentCode,
        "description" => "Balance upload",
        "currency" => $extra["currency"],
    ];
    $weepay["Customer"] = [
        "customerId" => $user["client_id"],
        "customerName" => $user["username"],
        "customerSurname" => $user["username"],
        "gsmNumber" => $user["telephone"],
        "email" => $user["email"],
        "identityNumber" => "11111111111",
        "city" => "Istanbul",
        "country" => "Turkey",
    ];
    $weepay["BillingAddress"] = [
        "contactName" => "SMMPanel",
        "address" => "123 sokak Istanbul bahçelievler",
        "city" => "Istanbul",
        "country" => "Turkey",
    ];

    $weepay["Products"][1] = [
        "productId" => "123123",
        "name" => "balance",
        "productPrice" => $amount_fee,
        "itemType" => "VIRTUAL",
    ];

    $data = json_encode($weepay);

    $ch = curl_init();
    curl_setopt(
        $ch,
        CURLOPT_URL,
        "https://api.weepay.co/Payment/PaymentCreate",
    );
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $result = @curl_exec($ch);
    $responseWeepay = json_decode($result);
    curl_close($ch);

    if ($responseWeepay->errorCode !== 999) {
        $insert = $conn->prepare(
            "INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip ",
        );
        $insert->execute([
            "c_id" => $user["client_id"],
            "amount" => $amount_fee,
            "code" => $paymentCode,
            "method" => $method_id,
            "mode" => "Otomatik",
            "date" => date("Y.m.d H:i:s"),
            "ip" => GetIP(),
        ]);
        unset($_SESSION["data"]);
        echo $responseWeepay->CheckoutFormData;

        if (weepayMobile()) {
            echo '<meta name="viewport" content="width=device-width, initial-scale=1">
   <div id="weePay-checkout-form" class="responsive"></div>';
            die();
        } else {
            echo '<div id="weePay-checkout-form" class="popup"></div>';
        }
        echo '<div id="weePay-checkout-form" class="popup"></div>';
    } else {
        $error = 1;
        $errorText = $languageArray["error.addfunds.online.fail"];
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [WEEPAY] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
