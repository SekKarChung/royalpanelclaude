<?php

try {
    // $icid = md5(rand(1,999999));
    $icid = $paymentCode;
    $getcur = $extra["currency"];
    $lastcur = 1;
    $tc_amount = str_replace(",", ".", $amount_fee);
    $params = [
        "sid" => $icid,
        "mode" => "cardlink",
        "li_0_name" => "Add Balance",
        "li_0_price" => number_format($tc_amount * $lastcur, 2, ".", ""),
    ];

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

    $amount = htmlentities($_POST["payment_amount"]);
    $extras = json_encode($_POST);
    $method = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
    $method->execute(["id" => $method_id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method["method_extras"], true);

    $key = $extra["private_key"];
    $shop_id = $extra["shop_id"];

    $headers = ["Accept: application/json", "Authorization: Bearer $key"];

    $payment_amount = $amount + ($amount * $extra["fee"]) / 100;

    $post_vals = [
        "amount" => $payment_amount,
        "description" => "Payment " . $paymentCode,
        "order_id" => $paymentCode,
        "type" => "normal",
        "shop_id" => $shop_id,
        "currency_in" => "USD",
    ];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://cardlink.link/api/v1/bill/create");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_vals);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $result = @curl_exec($ch);
    if (curl_errno($ch)) {
        die("PAYTR IFRAME connection error. err:" . curl_error($ch));
    }

    curl_close($ch);
    $result = json_decode($result, 1);

    if (@$result["link_page_url"]) {
        header("Location:" . $result["link_page_url"]);
    }
    exit();
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [Cardlink] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
