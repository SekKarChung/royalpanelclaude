try {
$error = 0; $errorText = '';

$username = $extra["username"];
                $password = $extra["password"];
                $merchant_id = $extra["merchant_id"];
                $is_demo = $extra["is_demo"];
                $fee = $extra["fee"];
                $dollar_rate = $extra["dollar_rate"];


                  $url = 'https://'.($is_demo ? 'uat.' : '').'esewa.com.np/epay/main';


                $amount_fee   = $amount-($amount*$fee/100);

               $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
        $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount_fee, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $paymentCode));


     if($currency['name'] == 'NPR'){
             $amount = $_REQUEST['payment_amount'];
               $amount_fee   = ($amount-($amount*$fee/100));
       $fees = ($amount*$fee/100);
     }
     else{
       $amount_fee   = ($amount-($amount*$fee/100)) * $dollar_rate;
       $fees = ($amount*$fee/100) * $dollar_rate;

}
        $total_amount = $amount_fee + $fees;

        $success_url = site_url('payment/esewa').'?payment_id='.$paymentCode;

        echo'
        <div class="dimmer active" style="min-height: 400px;">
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
                          </div>
                        </div>

        <form  id="form" action="'.$url.'" method="POST">
            <input value="'.$total_amount.'" name="tAmt" type="hidden">
            <input value="'.$amount_fee.'" name="amt" type="hidden">
            <input value="'.$fees.'" name="txAmt" type="hidden">
            <input value="0" name="psc" type="hidden">
            <input value="0" name="pdc" type="hidden">
            <input value="'.$merchant_id.'" name="scd" type="hidden">
            <input value="'.$paymentCode.'" name="pid" type="hidden">
            <input value="'.$success_url.'" type="hidden" name="su">
            <input value="'.$success_url.'" type="hidden" name="fu">
            </form>

              <script type="text/javascript">
            document.getElementById("form").submit();
          </script>
';
} catch (Throwable $e) {
    $error = 1;
    $errorText = "Payment processing failed. Please try again later.";
    error_log(date('[Y-m-d H:i:s]') . " [ESEWA] Error: " . $e->getMessage() . "\n", 3, __DIR__ . '/../../../../error_log.txt');
}
