<?php

try {
    $error = 0;
    $errorText = "";

    $m_orderid = md5(rand(1, 999999));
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
        "extra" => $m_orderid,
    ]);

    $m_shop = $extra["m_shop"];

    $m_amount = number_format($amount, 2, ".", "");
    $m_curr = "USD";
    $m_desc = base64_encode("Payment for Order #" . $m_orderid);
    $m_key = $extra["client_secret"];

    // Generate the signature for the payment
    $arHash = [$m_shop, $m_orderid, $m_amount, $m_curr, $m_desc, $m_key];
    $sign = strtoupper(hash("sha256", implode(":", $arHash)));

    // Set up the form for the payment
    echo '
<form method="post" name="payuForm" id="pay" action="https://payeer.com/merchant/">
  <input type="hidden" name="m_shop" value="' .
        $m_shop .
        '">
  <input type="hidden" name="m_orderid" value="' .
        $m_orderid .
        '">
  <input type="hidden" name="m_amount" value="' .
        $m_amount .
        '">
  <input type="hidden" name="m_curr" value="' .
        $m_curr .
        '">
  <input type="hidden" name="m_desc" value="' .
        $m_desc .
        '">
  <input type="hidden" name="m_sign" value="' .
        $sign .
        '">
             <script type="text/javascript">
                document.getElementById("pay").submit();
              </script>
</form>
';
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [PAYEER] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
