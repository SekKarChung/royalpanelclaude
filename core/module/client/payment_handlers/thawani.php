<?php

$public_key = $extra["publishable_key"];
                $secret_key = $extra["secret_key"];
                $is_demo = $extra["is_demo"];
                $dollar_rate = $extra["dollar_rate"];
                 $fee = $extra["fee"];
                
                $amount = $amount * $dollar_rate ;
                
      
                
                
                $amount_fee   = $amount-($amount*$fee/100);
         
               $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
        $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount_fee, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $paymentCode));
        
               
               
                $url = 'https://'.($is_demo ? 'uat.' : '').'checkout.thawani.om/api/v1/checkout/session';
                
                
                $thawani_amount = $amount * 1000;
                
                $data = [
            "client_reference_id"=> $paymentCode,
            "mode"=> "payment",
            "products"=> [
            [
            "name"=> "Add balance",
            "quantity"=> 1,
            "unit_amount"=> "$thawani_amount"
            ]
            ],
            "success_url"=> site_url('payment/thawani')."?payment_id=".$paymentCode,
            "cancel_url"=> site_url('payment/thawani')."?payment_id=".$paymentCode,
            "metadata"=> [
            "Customer name"=> $user['username'],
            "order id"=> $paymentCode
            ]
        ];
        
  
        $data =  json_encode($data);

        $header = ['Content-Type:application/json', 'thawani-api-key:'.$secret_key];
     
                
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        $response = curl_exec($ch);
        
        $httpStatusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error=curl_error($ch);
        curl_close($ch);
        if (200 != $httpStatusCode) {
            print_r("invalid httpstatus:{$httpStatusCode} ,response:$response,detail_error:" . $error, $httpStatusCode);
        }
                
                
         $result = $response?$response:null;
            
         $result = json_decode($result,true);

         
         if(@$result['data']['session_id']){
             $session_id = $result['data']['session_id'];
             $url = 'https://'.($is_demo ? 'uat.' : '').'checkout.thawani.om/pay/'.$session_id.'?key='.$public_key;
            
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
                              window.location.replace("'.$url.'");
                              </script>
                          </div>
                        </div>';
                        
             exit;
         }
          
          header("Location:" .  site_url('addfunds'));
             exit;