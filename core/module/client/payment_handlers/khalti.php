<?php

try {
    $dollar_rate = $extra["dollar_rate"];
    $public_key = $extra["public_key"];

    $amount_fee = $amount - ($amount * $fee) / 100;

    $amount = $amount * $dollar_rate * 100;

    if ($currency["name"] == "RS") {
        $amount = htmlentities($_POST["payment_amount"]) * 100;
    }

    $callback_url =
        site_url("payment/khalti") .
        "?payment_id=" .
        $paymentCode .
        "&amount=" .
        $amount;
    $response =
        '
       <script src="https://khalti.s3.ap-south-1.amazonaws.com/KPG/dist/2020.12.17.0.0.0/khalti-checkout.iffe.js"></script>
       <script>
        var config = {
            // replace the publicKey with yours
            "publicKey": "' .
        $public_key .
        '",
            "productIdentity": "' .
        $paymentCode .
        '",
            "productName": "' .
        $paymentCode .
        '",
            "productUrl": "' .
        site_url("/" . $paymentCode) .
        '",
            "paymentPreference": [
                "KHALTI",
                "EBANKING",
                "MOBILE_BANKING",
                "CONNECT_IPS",
                "SCT",
                ],
            "eventHandler": {
                onSuccess (payload) {
                    // hit merchant api for initiating verfication
                    console.log(payload);
                    window.location = "' .
        $callback_url .
        '&token="+payload.token;
                },
                onError (error) {
                    console.log(error);
                },
                onClose () {
                    console.log("widget is closing");
                }
            }
        };

        var checkout = new KhaltiCheckout(config);
        checkout.show({amount: ' .
        $amount .
        '});

    </script>';

    $insert = $conn->prepare(
        "INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra",
    );
    $insert->execute([
        "c_id" => $user["client_id"],
        "amount" => $amount_fee,
        "code" => $paymentCode,
        "method" => $method_id,
        "mode" => "Otomatik",
        "date" => date("Y.m.d H:i:s"),
        "ip" => GetIP(),
        "extra" => $paymentCode,
    ]);

    $_SESSION["khalti_code"] = $response;

    header("Location: " . site_url("addfunds"));
    exit();
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [Khalti] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
