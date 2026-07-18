<?php
$merchant_id = $extra["merchant_id"];
$merchant_key = $extra["merchant_key"];
$merchant_salt = $extra["merchant_salt"];
$email = $user["email"];
$payment_amount = $amount_fee * 100;
$merchant_oid = $paymentCode;
$user_name = $user["first_name"];
$user_address = "Belirtilmemiş";
$user_phone = $user["telephone"];
$payment_type = "eft";
$user_ip = GetIP();
$timeout_limit = "360";
$debug_on = 1;
$test_mode = 0;
$no_installment = 0;
$max_installment = 0;
$hash_str =
    $merchant_id .
    $user_ip .
    $merchant_oid .
    $email .
    $payment_amount .
    $payment_type .
    $test_mode;
$paytr_token = base64_encode(
    hash_hmac("sha256", $hash_str . $merchant_salt, $merchant_key, true),
);
$post_vals = [
    "merchant_id" => $merchant_id,
    "user_ip" => $user_ip,
    "merchant_oid" => $merchant_oid,
    "email" => $email,
    "payment_amount" => $payment_amount,
    "payment_type" => $payment_type,
    "paytr_token" => $paytr_token,
    "debug_on" => $debug_on,
    "timeout_limit" => $timeout_limit,
    "test_mode" => $test_mode,
];
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/api/get-token");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($ch, CURLOPT_POST, 1);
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

try {
    if ($result["status"] == "success"):
        unset($_SESSION["data"]);
        $token = $result["token"];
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
        $success = 1;
        $successText = $languageArray["error.addfunds.online.success"];
        $payment_url = "https://www.paytr.com/odeme/api/" . $token;
        $_POST = $result;
    else:
        $error = 1;
        $errorText = $languageArray["error.addfunds.online.fail"];
    endif;
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") .
            " [PAYTR_HAVALE] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
