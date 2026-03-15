<?php

$weepay['Auth'] = array(
            'bayiId'=>$extra["bayi_id"],
            'apiKey'=>$extra["api_key"],
            'secretKey'=>$extra["secret_key"]);   
            
            $weepay['Data'] = array('paidPrice' => $amount_fee,
            'orderId' => $paymentCode,
            'locale' =>  "tr",
            'ipAddress' => GetIP(),
            'callBackUrl' => site_url("payment/weepay?token=".$paymentCode),
            'outSourceId' => $paymentCode,
            'description' => "Bakiye yükleme",
            'currency' => $extra["currency"]);	
         $weepay["Customer"] = array(
            'customerId' => $user["client_id"],
            'customerName' => $user["username"],
            'customerSurname' => $user["username"],
            'gsmNumber' => $user["telephone"],
            'email' => $user["email"],
            'identityNumber' => "11111111111",
            'city' => "Istanbul",
            'country' => 'Türkiye'
         );
         $weepay['BillingAddress'] = array(
           'contactName' => "SMMPanel",
           'address' => '123 sokak Istanbul bahçelievler',
           'city' => "Istanbul",
           'country' => 'Türkiye'
         );
    
         $weepay["Products"][1] = array(
              'productId' => "123123",
           'name' => 'bakiye',
           'productPrice' => $amount_fee,
           'itemType' => 'VIRTUAL'      
          );
         
            $data = json_encode($weepay); 
         
            
            $ch=curl_init();
            curl_setopt($ch, CURLOPT_URL, "https://api.weepay.co/Payment/PaymentCreate");
            curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-type: application/json"));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_POST, 1) ;
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            $result = @curl_exec($ch);                
            $responseWeepay = json_decode($result);
            curl_close($ch);
                     
                   if($responseWeepay->errorCode !== 999){
                       $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip ");
                       $insert-> execute(array("c_id"=>$user['client_id'],"amount"=>$amount_fee,"code"=>$paymentCode,"method"=>$method_id,"mode"=>"Otomatik","date"=>date("Y.m.d H:i:s"),"ip"=>GetIP() ));
                       unset($_SESSION["data"]);
                       echo $responseWeepay->CheckoutFormData;
                       
                       if(weepayMobile()){
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">
   <div id="weePay-checkout-form" class="responsive"></div>'; 
    die;
   }else{
    echo '<div id="weePay-checkout-form" class="popup"></div>'; 
   }
                       echo '<div id="weePay-checkout-form" class="popup"></div>';
                  
                   }else{
                       $error    = 1;
                       $errorText= $languageArray["error.addfunds.online.fail"];
                   }