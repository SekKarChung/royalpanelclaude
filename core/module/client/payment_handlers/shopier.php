<?php
try {
    if ($extra["processing_fee"]):
        $amount_fee = $amount_fee + 0.49;
    endif;
    $form_data = [
        "website_index" => $extra["website_index"],
        "apikey" => $extra["apiKey"],
        "apisecret" => $extra["apiSecret"],
        "item_name" => "Balance Addition",
        "order_id" => $paymentCode,
        "buyer_name" => $user["name"],
        "buyer_surname" => " ",
        "buyer_email" => $user["email"],
        "buyer_phone" => $user["telephone"],
        "city" => "NA",
        "billing_address" => "NA",
        "ucret" => $amount_fee,
    ];
    print_r(generate_shopier_form(json_decode(json_encode($form_data))));
    if ($_SESSION["data"]["payment_shopier"] == true):
        $insert = $conn->prepare(
            "INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip ",
        );
        $insert->execute([
            "c_id" => $user["client_id"],
            "amount" => $amount,
            "code" => $paymentCode,
            "method" => $method_id,
            "mode" => "Otomatik",
            "date" => date("Y.m.d H:i:s"),
            "ip" => GetIP(),
        ]);
        $success = 1;
        $successText = $languageArray["error.addfunds.online.success"];
        $payment_url = $response;
        unset($_SESSION["data"]);
    else:
        $error = 1;
        $errorText = $languageArray["error.addfunds.online.fail"];
    endif;
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [SHOPIER] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
