<?php
/**
 * SECURITY WARNING — DO NOT ENABLE IN PRODUCTION
 * This handler trusts callback status/reference without signature verification
 * and has no reliable idempotency barrier. Must remain disabled until:
 *   - Server-to-server callback verification is implemented
 *   - Immutable amount/currency checks are added
 *   - Unique gateway transaction constraint is in place
 *   - Single atomic credit transaction is used
 */
try {
    $error = 0;
    $errorText = "";

    session_start();

    $MERCHANT_KEY = $extra["public_key"];
    $SALT = md5(rand(1, 999999));

    $PAYU_BASE_URL = "https://checkout.flutterwave.com/v3/hosted/pay";
    $famount = $amount;
    $posted = [
        "public_key" => $MERCHANT_KEY,
        "tx_ref" => substr(hash("sha256", mt_rand() . microtime()), 0, 20),
        "amount" => $famount,
        "productinfo" => "Add Funds",
        "firstname" => $user["first_name"],
        "email" => $user["email"],
        "phone" => $user["phone"],
        "redirect_url" => site_url("flutter"),
    ];

    // Hash Sequence

    $hashSequence =
        "public_key|tx_ref|amount|productinfo|firstname|email|udf1|udf2|udf3|udf4|udf5|udf6|udf7|udf8|udf9|udf10";

    $hashVarsSeq = explode("|", $hashSequence);
    $hash_string = "";

    foreach ($hashVarsSeq as $hash_var) {
        $hash_string .= isset($posted[$hash_var]) ? $posted[$hash_var] : "";
        $hash_string .= "|";
    }

    $hash_string .= $SALT;
    $hash = strtolower(hash("sha512", $hash_string));

    $posted["hash"] = $hash;

    $abusaleh = md5(rand(1, 999999));
    $_SESSION["AMT"] = $amount;
    $order_id = $posted["tx_ref"];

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
    <form action="https://checkout.flutterwave.com/v3/hosted/pay" method="post" name="flutterform" id="pay">
      <input type="hidden" name="public_key" value="' .
        $posted["public_key"] .
        '" />
      <input type="hidden" name="customer[email]" value="' .
        $posted["email"] .
        '" />
      <input type="hidden" name="customer[phone_number]" value="' .
        $posted["phone"] .
        '" />
      <input type="hidden" name="customer[name]" value="' .
        $posted["name"] .
        '" />
      <input type="hidden" name="tx_ref" value="' .
        $posted["tx_ref"] .
        '" />
      <input type="hidden" name="amount" value="' .
        $posted["amount"] .
        '" />
      <input type="hidden" name="currency" value="' .
        $extra["currency"] .
        '" />
      <input type="hidden" name="meta[token]" value="' .
        $abusaleh .
        '" />
      <input type="hidden" name="redirect_url" value="' .
        $posted["redirect_url"] .
        '" />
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
        date("[Y-m-d H:i:s]") .
            " [FLUTTERWAVE] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
