<?php

try {
    $error = 0;
    $errorText = "";

    $amount = (float) $amount;

    $web_id = $extra["purse"];

    // $users = session('user_current_info');
    $order_id = rand(11111111, 99999999);
    $webmoney = [
        "amount" => $amount,
        "email" => $user["email"],
        "web_id" => $web_id,
        "result_url" => site_url("payment/webmoney"),
        "success_url" => site_url(),
        "cancel_url" => site_url("addfunds"),
        //'cancel_url'     => site_url('payment/webmoney'),
        "order_id" => $order_id,
        "memo" => "Balance recharge - " . $user["email"],
    ];
    //  var_dump($cashmaal);
    //  exit();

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
        "extra" => $order_id,
    ]);
    $success = 1;
    $successText =
        "Your payment was initiated successfully, you are being redirected..";

    echo '<div class="dimmer active" style="min-height: 400px;">
      <div class="loader"></div>
      <div class="dimmer-content">
        <center><h2>Please do not refresh this page</h2></center>
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" style="margin:auto;background:#fff;display:block;" width="200px" height="200px" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid">
          <circle cx="50" cy="50" r="32" stroke-width="8" stroke="#e15b64" stroke-dasharray="50.26548245743669 50.26548245743669" fill="none" stroke-linecap="round">
            <animateTransform attributeName="transform" type="rotate" dur="1s" repeatCount="indefinite" keyTimes="0;1" values="0 50 50;360 50 50"></animateTransform>
          </circle>
          <circle cx="50" cy="50" r="23" stroke-width="8" stroke="#f8b26a" stroke-dasharray="36.12831551628262 36.12831551628262" stroke-dashoffset="36.12831551628262" fill="none" stroke-linecap="round">
            <animateTransform attributeName="transform" type="rotate" dur="1s" repeatCount="indefinite" keyTimes="0;1" values="0 50 50;-360 50 50"></animateTransform>
          </circle>
        </svg>
        <form id=pay name=pay method="POST" action="https://merchant.wmtransfer.com/lmi/payment.asp">
            <input type="hidden" name="LMI_PAYMENT_AMOUNT" value="' .
        $amount .
        '">
            <input type="hidden" name="LMI_PAYMENT_DESC" value="' .
        $webmoney["memo"] .
        '">
            <input type="hidden" name="LMI_PAYMENT_NO" value="' .
        $order_id .
        '">
            <input type="hidden" name="LMI_PAYEE_PURSE" value="' .
        $web_id .
        '">
            <input type="hidden" name="LMI_SIM_MODE" value="0">

            <input type="hidden" name="LMI_RESULT_URL" value="' .
        $webmoney["result_url"] .
        '">
            <input type="hidden" name="LMI_SUCCESS_URL" value="' .
        $webmoney["success_url"] .
        '">
            <input type="hidden" name="LMI_SUCCESS_METHOD" value="1">
            <input type="hidden" name="LMI_FAIL_URL" value="' .
        $webmoney["cancel_url"] .
        '">
            <input type="hidden" name="LMI_FAIL_METHOD" value="2">

            <input type="hidden" name="FIELD_1" value="' .
        $user["client_id"] .
        '">
            <input type="hidden" name="FIELD_2" value="' .
        $order_id .
        '">


          <script type="text/javascript">
            document.getElementById("pay").submit();
          </script>
        </form>
      </div>
    </div>';
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [WEBMONEY] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
