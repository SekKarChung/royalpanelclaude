<?php
$error = 1;
$errorText = 'Paytm QR payments are temporarily unavailable.';
return;
$amount = htmlentities($_POST["payment_amount"]);
require_once __DIR__ . "/../../../lib/paytm/encdec_paytm.php";

try {
    $icid = $paytmqr_orderid;
    //$icid = "ORDS57382437";

    $TXN_AMOUNT = $amount;

    $requestParamList = ["MID" => $extra["merchant_mid"], "ORDERID" => $icid];

    if (
        !countRow([
            "table" => "payments",
            "where" => [
                "client_id" => $user["client_id"],
                "payment_method" => 14,
                "payment_status" => 3,
                "payment_delivery" => 2,
                "payment_extra" => $icid,
            ],
        ]) &&
        !countRow([
            "table" => "payments",
            "where" => ["payment_extra" => $icid],
        ])
    ) {
        $responseParamList = getTxnStatusNew($requestParamList);

        if ($responseParamList["TXNAMOUNT"] == $amount) {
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
            $successText =
                "Your payment was initiated successfully, you are being redirected..";

            echo '<form method="post" action="' .
                site_url("paytmqr") .
                '" name="f1">
                            		<table border="1">
                            			<tbody>';
            foreach ($requestParamList as $name => $value) {
                echo '<input type="hidden" name="' .
                    $name .
                    '" value="' .
                    $value .
                    '">';
            }
            echo '</tbody>
                            			</table>
                            		<script type="text/javascript">
                            			document.f1.submit();
                            		</script>
                            	</form>';
        } else {
            $error = 1;
            $errorText = "Amount is invalid";
        }
    } else {
        $error = 1;
        $errorText = "This transaction id is already used";
    }
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [PAYTMQR] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
