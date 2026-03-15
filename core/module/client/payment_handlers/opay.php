<?php
               $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
        $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $paymentCode));
        
                $public_key = $extra["public_key"];
                $merchant_id = $extra["merchant_id"];
                $is_demo = $extra["is_demo"];
                
        
                
                $dollar_rate = $extra["dollar_rate"];
                $opay_amount = $amount *  $dollar_rate * 100;
                
                if( $is_demo == 1){
                $url = 'https://sandboxapi.opaycheckout.com/api/v1/international/cashier/create';
                }
                else{
                      $url = 'https://api.opaycheckout.com/api/v1/international/cashier/create';
                }
                
                $data = [
            'country' => 'EG',
            'reference' => $paymentCode,
            'amount' => [
                "total"=> $opay_amount,
                "currency"=> 'EGP',
            ],
            'returnUrl' => site_url(),
            'callbackUrl'=> site_url('payment/opay'),
            'cancelUrl' => site_url('addfunds'),
            'expireAt' => 30,
            'productList' => [
                [
                    "productId"=> '1',
                    "name"=> 'Add funds',
                    "description"=> 'Add funds',
                    "price"=> $opay_amount,
                    "quantity"=>1
                ]
            ]
        ];
        
        $data2 = (string) json_encode($data,JSON_UNESCAPED_SLASHES);
        
        $data =  json_encode($data);
        
        $header = ['Content-Type:application/json', 'Authorization:Bearer '. $public_key, 'MerchantId:'.$merchant_id];
     
                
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
            
            /*echo $result;
            exit;*/
         $result = json_decode($result,true);
         
         
         if(@$result['code'] == "00000"){
             $url = $result['data']['cashierUrl'];
              header("Location:" .  $url);
             exit;
         }
          
          header("Location:" .  site_url('addfunds'));
             exit;