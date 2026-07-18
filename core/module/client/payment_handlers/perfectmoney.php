<?php

try {
    $error = 0;
    $errorText = "";

    $amount = (float) $amount;

    $client_id = $extra["usd"];

    // $users = session('user_current_info');
    $order_id = strtotime(NOW);
    $perfectmoney = [
        "PAYEE_ACCOUNT" => $client_id,
        "PAYEE_NAME" => $extra["merchant_website"],
        "PAYMENT_UNITS" => "USD",
        "STATUS_URL" => site_url("payment/perfectmoney"),
        "PAYMENT_URL" => site_url("payment/perfectmoney"),
        "NOPAYMENT_URL" => site_url("payment/perfectmoney"),
        "BAGGAGE_FIELDS" => "IDENT",
        "ORDER_NUM" => $order_id,
        "PAYMENT_ID" => strtotime(NOW),
        "CUST_NUM" => "USERID" . rand(10000, 99999999),
        "memo" => "Balance recharge - " . $user["email"],
    ];
    $tnx_id = $perfectmoney["PAYMENT_ID"];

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
        "extra" => $tnx_id,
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
                            <form method="post" action="https://perfectmoney.is/api/step1.asp" id="redirection_form">
                              <input type="hidden" name="PAYMENT_AMOUNT" value="' .
        $amount .
        '">
                              <input type="hidden" name="PAYEE_ACCOUNT" value="' .
        $perfectmoney["PAYEE_ACCOUNT"] .
        '">
                              <input type="hidden" name="PAYEE_NAME" value="' .
        $perfectmoney["PAYEE_NAME"] .
        '">
                              <input type="hidden" name="PAYMENT_UNITS" value="' .
        $perfectmoney["PAYMENT_UNITS"] .
        '">
                              <input type="hidden" name="STATUS_URL" value="' .
        $perfectmoney["STATUS_URL"] .
        '">
                              <input type="hidden" name="PAYMENT_URL" value="' .
        $perfectmoney["PAYMENT_URL"] .
        '">
                              <input type="hidden" name="NOPAYMENT_URL" value="' .
        $perfectmoney["NOPAYMENT_URL"] .
        '">
                              <input type="hidden" name="BAGGAGE_FIELDS" value="' .
        $perfectmoney["BAGGAGE_FIELDS"] .
        '">
                              <input type="hidden" name="ORDER_NUM" value="' .
        $perfectmoney["ORDER_NUM"] .
        '">
                              <input type="hidden" name="CUST_NUM" value="' .
        $perfectmoney["CUST_NUM"] .
        '">
                              <input type="hidden" name="PAYMENT_ID" value="' .
        $perfectmoney["PAYMENT_ID"] .
        '">
                              <input type="hidden" name="PAYMENT_URL_METHOD" value="POST">
                              <input type="hidden" name="NOPAYMENT_URL_METHOD" value="POST">
                              <input type="hidden" name="SUGGESTED_MEMO" value="' .
        $perfectmoney["memo"] .
        '">
                              <script type="text/javascript">
                                document.getElementById("redirection_form").submit();
                              </script>
                            </form>
                          </div>
                        </div>';
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") .
            " [PERFECTMONEY] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
