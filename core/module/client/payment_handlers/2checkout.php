<?php

try {
    require_once __DIR__ .
        "/../../../lib/2checkout/2checkout-php/lib/Twocheckout.php";
    Twocheckout::privateKey($extra["private_key"]);
    Twocheckout::sellerId($extra["seller_id"]);

    // If you want to turn off SSL verification (Please don't do this in your production environment)
    Twocheckout::verifySSL(true); // TLS verification enabled

    // To use your sandbox account set sandbox to true
    Twocheckout::sandbox(false);

    // All methods return an Array by default or you can set the format to 'json' to get a JSON response.
    Twocheckout::format("json");

    $icid = md5(rand(1, 999999));
    $getcur = $extra["currency"];
    $lastcur = 1;
    $tc_amount = str_replace(",", ".", $amount_fee);
    $params = [
        "sid" => $icid,
        "mode" => "2CO",
        "li_0_name" => "Add Balance",
        "li_0_price" => number_format($tc_amount * $lastcur, 2, ".", ""),
    ];

    unset($_SESSION["data"]);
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
        "extra" => $icid,
    ]);
    $success = 1;
    $successText = $languageArray["error.addfunds.online.success"];
    Twocheckout_Charge::form($params, "auto");
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") .
            " [2Checkout] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
