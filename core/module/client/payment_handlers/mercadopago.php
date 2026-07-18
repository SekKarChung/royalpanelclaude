<?php

try {
    $access_token = $extra["access_token"];
    $is_demo = $extra["is_demo"];
    $dollar_rate = $extra["dollar_rate"];
    $pay_amount = $amount * $dollar_rate;

    $curl = curl_init();
    $preferenceData = [
        "items" => [
            [
                "id" => $paymentCode,
                "title" => "Add funds",
                "description" => "Add funds from " . $user["email"],
                "quantity" => 1,
                "currency_id" => "BRL",
                "unit_price" => $pay_amount,
            ],
        ],
        "payer" => [
            "email" => $user["email"],
        ],
        "back_urls" => [
            "success" => site_url(""),
            "pending" => "",
            "failure" => site_url("addfunds"),
        ],
        "notification_url" => site_url("payment/mercadopago"),
        "auto_return" => "approved",
    ];
    $httpHeader = ["Content-Type: application/json"];

    $url =
        "https://api.mercadopago.com/checkout/preferences?access_token=" .
        $access_token;
    $opts = [
        CURLOPT_URL => $url,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => json_encode($preferenceData, true),
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $httpHeader,
    ];
    curl_setopt_array($curl, $opts);
    $response = curl_exec($curl);
    $result = json_decode($response, true);
    $err = curl_error($curl);
    curl_close($curl);

    if (@$result["init_point"]) {
        $insert = $conn->prepare(
            "INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra",
        );
        $insert->execute([
            "c_id" => $user["client_id"],
            "amount" => $amount,
            "code" => $paymentCode,
            "method" => $method_id,
            "mode" => "Otomatik",
            "date" => date("Y.m.d H:i:s"),
            "ip" => GetIP(),
            "extra" => $paymentCode,
        ]);

        $url = $result[($is_demo ? "sandbox_" : "") . "init_point"];
        header("Location:" . $url);
        exit();
    }
    header("Location:" . site_url("addfunds"));
    exit();
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") .
            " [MercadoPago] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
