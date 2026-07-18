<?php
/**
 * SECURITY WARNING — DO NOT ENABLE IN PRODUCTION
 * This handler trusts posted result/reference without signature verification
 * and uses stale absolute balance logic. Must remain disabled until:
 *   - Server-to-server callback verification is implemented
 *   - Immutable amount/currency checks are added
 *   - Unique gateway transaction constraint is in place
 *   - Atomic balance updates (balance = balance +/- amount) are used
 */

try {
    $error = 0;
    $errorText = "";

    $stamp = date("Ymdhis");
    $ip = $_SERVER["REMOTE_ADDR"];
    $sku = "$stamp-$ip";
    $sku = str_replace(".", "", "$sku");
    $sku = str_replace("-", "", "$sku");
    $sku = str_replace(":", "", "$sku");
    $sku = substr($sku, 0, 15);

    $token = $extra["token"];
    $backgroundUrl = site_url("gbprimepay");

    $order_id = rand(11111111, 99999999);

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

    echo '
<form action="https://api.gbprimepay.com/v3/qrcode" method="POST" id="pay">
              <input type="hidden" name="token" value="' .
        $token .
        '">
  <input type="hidden" name="referenceNo"   value="' .
        $order_id .
        '">
  <input type="hidden" name="backgroundUrl" value="' .
        $backgroundUrl .
        '">
            <input type="hidden" name="amount"      value="' .
        $amount .
        '"/>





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
            " [GBPRIMEPAY] Error: " .
            $e->getMessage() .
            "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
