<?php

/*   ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);*/

try {
    require_once __DIR__ . "/../../../lib/mollie/vendor/autoload.php";

    $api_key = $extra["api_key"];

    $fee = $extra["fee"];

    $amount_fee = $amount - ($amount * $fee) / 100;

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

    $paid_amount = number_format((float) $amount, 2, ".", "");

    $mollie = new \Mollie\Api\MollieApiClient();
    $mollie->setApiKey($api_key);

    $payment = $mollie->payments->create([
        "amount" => [
            "currency" => "USD",
            "value" => "$paid_amount",
        ],
        "description" => "Add balance",
        "redirectUrl" => site_url(""),
        "webhookUrl" => site_url("payment/mollie"),
        "metadata" => [
            "order_id" => $paymentCode,
        ],
    ]);

    if ($payment->getCheckoutUrl()) {
        header("Location: " . $payment->getCheckoutUrl(), true, 303);
        exit();
    }

    header("Location:" . site_url("addfunds"));
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [Mollie] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
