<?php
/**
 * SECURITY WARNING — DO NOT ENABLE IN PRODUCTION
 * This handler calculates a hash but does not compare it and accepts the
 * callback-supplied salt. Must remain disabled until:
 *   - Hash comparison is implemented and verified
 *   - Salt is server-generated, not callback-supplied
 *   - Unique gateway transaction constraint is in place
 */

try {
    $error = 0;
    $errorText = "";

    $MERCHANT_KEY = $extra["merchant_key"];
    $SALT = $extra["salt"];

    $PAYU_BASE_URL = "https://secure.payu.in"; // LIVE mode
    // $PAYU_BASE_URL = "https://test.payu.in"; // TEST mode
    $famount = $amount;
    $posted = [
        "key" => $MERCHANT_KEY,
        "txnid" => substr(hash("sha256", mt_rand() . microtime()), 0, 20),
        "amount" => $famount,
        "productinfo" => "Recharge",
        "firstname" => $user["first_name"],
        "email" => $user["email"],
        "phone" => $user["phone"],
        "surl" => site_url("payumoney"),
        "furl" => site_url("addfunds"),
        "service_provider" => "payu_paisa", // <================= DONT send this in TEST mode
    ];

    // Hash Sequence

    $hashSequence =
        "key|txnid|amount|productinfo|firstname|email|udf1|udf2|udf3|udf4|udf5|udf6|udf7|udf8|udf9|udf10";

    $hashVarsSeq = explode("|", $hashSequence);
    $hash_string = "";

    foreach ($hashVarsSeq as $hash_var) {
        $hash_string .= isset($posted[$hash_var]) ? $posted[$hash_var] : "";
        $hash_string .= "|";
    }

    $hash_string .= $SALT;
    $hash = strtolower(hash("sha512", $hash_string));

    $posted["hash"] = $hash;
    $action = $PAYU_BASE_URL . "/_payment";

    $order_id = $posted["txnid"];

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

    // Redirects to PayUMoney
    // $payumoney->initializePurchase($params)->send();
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
             <form action="' .
        $action .
        '" method="post" name="payuForm" id="pay">
            <input type="hidden" name="key"         value="' .
        $posted["key"] .
        '" />
            <input type="hidden" name="hash"        value="' .
        $posted["hash"] .
        '" />
            <input type="hidden" name="txnid"       value="' .
        $posted["txnid"] .
        '" />
            <input type="hidden" name="amount"      value="' .
        $posted["amount"] .
        '" />
            <input type="hidden" name="productinfo" value="' .
        $posted["productinfo"] .
        '" />
            <input type="hidden" name="firstname"   value="' .
        $posted["firstname"] .
        '" />
            <input type="hidden" name="email"       value="' .
        $posted["email"] .
        '" />
            <input type="hidden" name="phone"       value="' .
        $posted["phone"] .
        '" />
            <input type="hidden" name="surl"        value="' .
        $posted["surl"] .
        '" />
            <input type="hidden" name="furl"        value="' .
        $posted["furl"] .
        '" />

            <input type="hidden" name="service_provider" value="' .
        $posted["service_provider"] .
        '" size="68" />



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
            " [PAYUMONEY] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
