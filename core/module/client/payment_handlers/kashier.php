<?php

try {
    $api_key = $extra["api_key"];
    $merchant_id = $extra["merchant_id"];
    $is_demo = $extra["is_demo"];
    $data_mode = $is_demo ? "test" : "live";

    $currency = "EGP";

    $paid_amount = $amount;
    $amount = $amount * ($extra["dollar_rate"] ?? 1);

    $path =
        "/?payment=" .
        $merchant_id .
        "." .
        $paymentCode .
        "." .
        $amount .
        "." .
        $currency;
    $hash = hash_hmac("sha256", $path, $api_key, false);

    $test = $is_demo ? "test-" : "";
    $response =
        '<script id="kashier-iFrame" src="https://' .
        $test .
        'iframe.kashier.io/js/kashier-checkout.js" data-amount="' .
        $amount .
        '" data-hash="' .
        $hash .
        '" data-currency="' .
        $currency .
        '" data-orderId="' .
        $paymentCode .
        '" data-merchantId="' .
        $merchant_id .
        '" data-merchantRedirect="' .
        urlencode(site_url("payment/kashier")) .
        '" data-serverWebhook="' .
        urlencode(site_url("payment/kashier")) .
        '"  data-store="Wixout" data-type="external" data-mode="' .
        $data_mode .
        '"  data-display="ar"><\/script>';

    $insert = $conn->prepare(
        "INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra",
    );
    $insert->execute([
        "c_id" => $user["client_id"],
        "amount" => $paid_amount,
        "code" => $paymentCode,
        "method" => $method_id,
        "mode" => "Otomatik",
        "date" => date("Y.m.d H:i:s"),
        "ip" => GetIP(),
        "extra" => $paymentCode,
    ]);

    $_SESSION["kashier_code"] = $response;
    //echo $response;
    header("Location: " . site_url("addfunds"));
    exit();
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [Kashier] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
