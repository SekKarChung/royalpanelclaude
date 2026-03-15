<?php

$title = "";
  //unset($_SESSION["kashier_code"]);
  
$title .= $languageArray["addfunds.title"];

if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
    Header("Location:".site_url('logout'));
}

if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail')); 
    }
    endif;
    
 
$payment_url = null;

// Clear persisted add funds amount on non-POST requests (e.g., currency change/page reload)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_SESSION['data']['payment_amount'])) {
        unset($_SESSION['data']['payment_amount']);
    }
}

if(isset($_SESSION["khalti_code"]) && $_SESSION["khalti_code"]){
    $khalti_code = $_SESSION["khalti_code"];
    unset($_SESSION["khalti_code"]);
}    
$PaytmQR = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
$PaytmQR->execute(array("id" => 14));
$PaytmQR = $PaytmQR->fetch(PDO::FETCH_ASSOC);
$PaytmQRimg = json_decode($PaytmQR['method_extras'], true);
$PaytmQRimage = $PaytmQRimg["merchant_key"];
$paymentsList = $conn->prepare("SELECT * FROM payment_methods WHERE method_type=:type && id!=:id ORDER BY method_line ASC ");
$paymentsList-> execute(array("type"=>2,"id"=>7 ));
$paymentsList = $paymentsList->fetchAll(PDO::FETCH_ASSOC);

foreach ($paymentsList as $index => $payment) {
    $extra = json_decode($payment["method_extras"],true);
    $methodList[$index]["method_name"] = $extra["name"];
     $methodList[$index]["content"] = @$extra["content"];
    $methodList[$index]["id"] = $payment["id"];
}

if(isset($_POST["paytmqr_orderid"]) && $_POST["paytmqr_orderid"] !="" ){
            $paytmqr_orderid = $_POST["paytmqr_orderid"];
        }
  $payments = $conn->prepare("SELECT * FROM payments INNER JOIN payment_methods WHERE payments.payment_method  = payment_methods.id && payments.client_id=:c_id && payments.payment_status =:status  ORDER BY payments.payment_id DESC LIMIT 5");
  $payments->execute(array("c_id" => $user["client_id"], "status" => 3));
  $payments = $payments->fetchAll(PDO::FETCH_ASSOC);
  $lastPaymentsList = [];
  foreach ($payments as $paymentt) {
        $createdRaw = $paymentt["payment_create_date"] ?? "";
        $createdAt = $createdRaw;
        if (!empty($createdRaw)) {
            $dt = DateTime::createFromFormat('Y.m.d H:i:s', $createdRaw);
            if (!$dt) {
                $dt = DateTime::createFromFormat('Y-m-d H:i:s', $createdRaw);
            }
            if (!$dt) {
                $dt = @new DateTime($createdRaw);
            }
            if ($dt instanceof DateTime) {
                $createdAt = $dt->format('Y-m-d H:i:s');
            }
        }
        $lastPaymentsList[] = [
                "id"=> $paymentt["payment_id"] ?? "",
                "payment_method"=> $paymentt["method_name"] ?? "",
                "amount"=> $paymentt["payment_amount"] ?? "",
                "created_at"=> $createdAt
            ];
    }


$bankPayment  = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
$bankPayment-> execute(array("id"=>7 ));
$bankPayment = $bankPayment->fetch(PDO::FETCH_ASSOC);

$bankList   = $conn->prepare("SELECT * FROM bank_accounts");
$bankList -> execute(array( ));
$bankList   = $bankList->fetchAll(PDO::FETCH_ASSOC);

if( $_POST && isset($_POST["payment_bank"]) ):

    foreach ($_POST as $key => $value):
        $_SESSION["data"][$key]  = $value;
    endforeach;

    $bank     = htmlentities($_POST["payment_bank"]);
    $amount   = htmlentities($_POST["payment_bank_amount"]);
    $gonderen = htmlentities($_POST["payment_gonderen"]);
    $payment_file = $_FILES["payment_bank_image"];
    $method_id= 7;
     if ($_FILES["payment_bank_image"] && ($_FILES["payment_bank_image"]["type"] == "image/jpeg" || $_FILES["payment_bank_image"]["type"] == "image/jpg" || $_FILES["payment_bank_image"]["type"] == "image/png" || $_FILES["payment_bank_image"]["type"] == "image/gif")):
        $image_name = $_FILES["payment_bank_image"]["name"];
        $uzanti = substr($image_name, -4, 4);
        $payment_bank_image = "images/bank_payments/" . md5(rand(10, 999)) . ".png";
        $upload_image = move_uploaded_file($_FILES["payment_bank_image"]["tmp_name"], $payment_bank_image);
        $_POST['payment_bank_image'] = $payment_bank_image;    
    endif;
    $extras   = json_encode($_POST);

    if( open_bankpayment($user["client_id"]) == 2  ){
        unset($_SESSION["data"]);
        $error    = 1;
        $errorText= $languageArray["error.addfunds.bank.limit"];
    }elseif( empty($bank) ){
        $error    = 1;
        $errorText= $languageArray["error.addfunds.bank.account"];
    }elseif( !is_numeric($amount) ){
        $error    = 1;
        $errorText=  $languageArray["error.addfunds.bank.amount"];
    }elseif( empty($gonderen) ){
        $error    = 1;
        $errorText=  $languageArray["error.addfunds.bank.sender"];
    }
     elseif (empty($payment_file)){
        $error    = 1;
        $errorText=  $languageArray["error.addfunds.bank.payment_bank_image"];
    }
    else{

       $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_method=:method, payment_create_date=:date, payment_ip=:ip, payment_extra=:extras, payment_bank=:bank, payment_mode=:mode ");
        $insert->execute(array("c_id"=>$user["client_id"],"amount"=>$amount,"method"=>$method_id,"date"=>date("Y-m-d H:i:s"),"ip"=>GetIP(),"extras"=>$extras,"bank"=>$bank,"mode"=>"Otomatik" ));
        if( $insert ){
            unset($_SESSION["data"]);
            $success    = 1;
            $successText= $languageArray["error.addfunds.bank.success"];
            if( $settings["alert_newbankpayment"] == 2 ):
                if( $settings["alert_type"] == 3 ):   $sendmail = 1; $sendsms  = 1; elseif( $settings["alert_type"] == 2 ): $sendmail = 1; $sendsms=0; elseif( $settings["alert_type"] == 1 ): $sendmail=0; $sendsms  = 1; endif;
                if( $sendsms ):
                    SMSUser($settings["admin_telephone"],"New bank payment request received. Request ID #".$conn->lastInsertId().".");
                endif;
                if( $sendmail ):
                    sendMail(["subject"=>"New Bank Payment Request","body"=>"A new bank payment request has been submitted. Request ID #".$conn->lastInsertId().".","mail"=>$settings["admin_mail"]]);
                endif;
            endif;
        }else{
            $error    = 1;
            $errorText= $languageArray["error.addfunds.bank.fail"];
        }
    }

elseif( $_POST && $_POST["payment_type"] ):

    foreach ($_POST as $key => $value):
        $_SESSION["data"][$key]  = $value;
    endforeach;


    if(!$user["first_name"]):
        $user["first_name"] = "Ad Soyad";
    endif;    

    if(!$user["telephone"]):
        $user["telephone"] = "05555555555";
    endif;    

    $method_id= $_POST["payment_type"];
    $amount   = (float) htmlentities($_POST["payment_amount"]);

    $extras   = json_encode($_POST);
    $method   = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
    $method -> execute(array("id"=>$method_id));
    $method   = $method->fetch(PDO::FETCH_ASSOC);
    $extra    = json_decode($method["method_extras"],true);
    $paymentCode  = time();
    $fee = (isset($extra["fee"]) && is_numeric($extra["fee"])) ? (float)$extra["fee"] : 0;
    $amount_fee   = ($amount+($amount*$fee/100)); // Komisyonlu tutar

    $error = null;
    if( empty($method_id) ){
        $error    = 1;
        $errorText= $languageArray["error.addfunds.online.method"];
    }elseif( !is_numeric($amount) ){
        $error    = 1;
        $errorText= $languageArray["error.addfunds.online.amount"];
    }elseif( $amount < $method["method_min"] ){
        $error    = 1;
        $errorText= str_replace("{min}", $method["method_min"] . " " . $currency['symbol'], $languageArray["error.addfunds.online.min"]);
    }elseif( $amount > $method["method_max"] && $method["method_max"] != 0 ){
        $error    = 1;
        $errorText= str_replace("{max}", $method["method_max"] . " " . $currency['symbol'], $languageArray["error.addfunds.online.max"]);
    }
    
    if(!$error){
        if( $method_id == 1):
            require __DIR__ . '/payment_handlers/paytr.php';
        elseif( $method_id == 2 ):
            require __DIR__ . '/payment_handlers/paytr_havale.php';
        elseif( $method_id == 3 ):
            require __DIR__ . '/payment_handlers/paywant.php';
        elseif( $method_id == 4 ):
            require __DIR__ . '/payment_handlers/shopier.php';
        elseif( $method_id == 5 ):
            require __DIR__ . '/payment_handlers/shoplemo.php';
        elseif ($method_id == 6):
            require __DIR__ . '/payment_handlers/coinpayments.php';

        elseif ($method_id == 9):
            require __DIR__ . '/payment_handlers/2checkout.php';
         elseif ($method_id == 10):
            require __DIR__ . '/payment_handlers/cardlink.php';
    elseif ($method_id == 11):
        require __DIR__ . '/payment_handlers/paypal.php';

          elseif ($method_id == 12):
                require __DIR__ . '/payment_handlers/paytm.php';
        
       elseif($method_id == 13):
           require __DIR__ . '/payment_handlers/weepay.php';
elseif ($method_id == 14):      
            require __DIR__ . '/payment_handlers/paytmqr.php';
     elseif ($method_id == 18):
                    require __DIR__ . '/payment_handlers/perfectmoney.php';       		   
          elseif($method_id == 20):
              require __DIR__ . '/payment_handlers/opay.php';
          elseif($method_id == 27):
        require __DIR__ . '/payment_handlers/thawani.php';
    elseif ($method_id == 28):
        require __DIR__ . '/payment_handlers/youcan.php';
    elseif ($method_id == 29):
        require __DIR__ . '/payment_handlers/esewa.php';
    elseif ($method_id == 22):
                    require __DIR__ . '/payment_handlers/webmoney.php';
elseif($method_id == 23):
       require __DIR__ . '/payment_handlers/kashier.php';
elseif($method_id == 30):
       require __DIR__ . '/payment_handlers/khalti.php'; 
       elseif ($method_id == 41):
        require __DIR__ . '/payment_handlers/gbprimepay.php';
        elseif($method_id == 42):
require __DIR__ . '/payment_handlers/payeer.php';
        elseif ($method_id == 38):
require __DIR__ . '/payment_handlers/payumoney.php';
         elseif ($method_id == 31):
require __DIR__ . '/payment_handlers/flutterwave.php';
                 elseif ($method_id == 40):
            require __DIR__ . '/payment_handlers/toyyibpay.php';
        elseif ($method_id == 43):
            require __DIR__ . '/payment_handlers/senangpay.php';
        elseif ($method_id == 44):
            require __DIR__ . '/payment_handlers/billplz.php';
        elseif ($method_id == 45):
            require __DIR__ . '/payment_handlers/curlec.php';
        elseif ($method_id == 46):
            require __DIR__ . '/payment_handlers/fiuu.php';
elseif ($method_id == 35):
 require __DIR__ . '/payment_handlers/mollie.php';
                  elseif($method_id == 36):
                require __DIR__ . '/payment_handlers/mercadopago.php';
      
      
      
      
      
      
       
       
       
       
       
       
       
       
       
       
       
       
       
       
    elseif ($method_id == 24):
include 'coinbase.php';
$amount = (double)$amount;

 $key=$extra['api_key'];

 $data = (object)array(
				"uid" 		    => $user['client_id'],
				"key" 		    => $key,
				"email" 		=> $user['email'],
				"amount" 		=> $amount,
				"name" 		    => 'SmmScript.Shop',
				"currency" 		=> 'USD',
				"description" 	=> 'Add Funds In Bitcoin',
				"redirect_url" 	=>site_url('cbase'),
				"cancel" 	=>site_url('addfunds'),
			);	
$result = create($data);
      $insert                       = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
        $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $result->txn_id));
$_SESSION['TID'] = $result->txn_id;
$pay_url=$result->redirect_url;
header("location: $pay_url"); 
       


elseif ($method_id == 26):


$stripe_secret_key = $extra['stripe_secret_key'];
$fee = $extra['fee'];
$currency = $extra['currency'];

require_once __DIR__ . '/../../lib/stripe/stripe-php/init.php';

\Stripe\Stripe::setApiKey($stripe_secret_key); 


 $amount_fee   = $amount-($amount*$fee/100);

try{
    $checkout_session = \Stripe\Checkout\Session::create([ 
            'line_items' => [[ 
              'price_data' => [ 
                    'product_data' => [ 
                        'name' => "Charge balance"
                    ], 
                    'unit_amount' =>$amount * 100, 
                    'currency' => $currency, 
                ], 
                'quantity' => 1
            ]], 
            'mode' => 'payment', 
          'success_url' => site_url('payment/stripe').'?session_id={CHECKOUT_SESSION_ID}',
          'cancel_url' => site_url('addfunds'),
]);


   $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
        $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount_fee, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $checkout_session->id));

$redirect_url = $checkout_session->url;
    $success = 1;
                            $successText = "Your payment was initiated successfully, you are being redirected..";
                			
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
                       
                              <script type="text/javascript">
                              window.location.replace("'.$redirect_url.'");
                              </script>
                          </div>
                        </div>';
                        
}
catch (\Exception $e){
    echo $e;
}

    exit;
    

elseif( $method_id == 16 ):
    if(in_array($amount, array(1,5,10,15,20,25,30,40,50,60,70,80,90,100))) {
        $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, papara_amount=:p_amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip ");
        $insert-> execute(array("c_id"=>$user['client_id'],"amount"=>$amount,"p_amount"=>$amount_fee,"code"=>$paymentCode,"method"=>$method_id,"mode"=>"Otomatik","date"=>date("Y.m.d H:i:s"),"ip"=>GetIP() ));
    	
    	if( $insert ):
            $success = 1;
            $successText= $languageArray["error.addfunds.online.success"];
            $arr = array(
                1 => "https://scaru.lemonsqueezy.com/checkout/buy/dc755205-596e-4194-b9c9-a7eaa2c74a14"
            );
            $payment_url  = $arr[$amount];
            unset($_SESSION["data"]);
        else:
            $error = 1;
            $errorText= $languageArray["error.addfunds.online.fail"];
        endif;
    } else {
        $error = 1;
        $errorText= "error number";
    }
            
           endif;
        
}
endif;



if( $payment_url ):
    echo '<script>setTimeout(function(){window.location="'.$payment_url.'"},1000)</script>';
endif;
 

 