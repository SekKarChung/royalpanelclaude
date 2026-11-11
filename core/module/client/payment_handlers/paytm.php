<?php
require_once __DIR__ . "/../../../lib/paytm/encdec_paytm.php";

try {
    $checkSum = "";
    $paramList = [];

    $icid = md5(rand(1, 999999));
    $getcur = $extra["currency"];

    /*$lastcur = isset($currentcur->error) ? defined($getcur.'_') ? constant($getcur.'_') : die('There\'s a problem with currency. Please contact with admin.') : $currentcur->rates->$getcur;*/

    $ptm_amount = str_replace(",", ".", $amount_fee);

    $paramList["MID"] = $extra["merchant_mid"];
    $paramList["ORDER_ID"] = $icid;
    $paramList["CUST_ID"] = $user["client_id"];
    $paramList["EMAIL"] = $user["email"];
    $paramList["INDUSTRY_TYPE_ID"] = "Retail";
    $paramList["CHANNEL_ID"] = "WEB";
    $paramList["TXN_AMOUNT"] = number_format($ptm_amount, 2, ".", "");
    $paramList["WEBSITE"] = $extra["merchant_website"];
    $paramList["CALLBACK_URL"] = site_url("payment/paytm");

    $checkSum = getChecksumFromArray($paramList, $extra["merchant_key"]);

    unset($_SESSION["data"]);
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

    $successText = $languageArray["error.addfunds.online.success"];

    echo '<form method="post" action="https://securegw.paytm.in/theia/processTransaction" name="f1">
                    <table border="1">
                        <tbody>';
    foreach ($paramList as $name => $value) {
        echo '<input type="hidden" name="' .
            $name .
            '" value="' .
            $value .
            '">';
    }
    echo '<input type="hidden" name="CHECKSUMHASH" value="' .
        $checkSum .
        '">
                        </tbody>
                    </table>
                    <script type="text/javascript">
                        document.f1.submit();
                    </script>
                </form>';
    exit();
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(
        date("[Y-m-d H:i:s]") . " [PAYTM] Error: " . $e->getMessage() . "\n",
        3,
        __DIR__ . "/../../../../error_log.txt",
    );
}
