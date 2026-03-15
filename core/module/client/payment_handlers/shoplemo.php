<?php
$shoplemo = new \Shoplemo\Config();
                $shoplemo->setAPIKey($extra["apiKey"]);
                $shoplemo->setSecretKey($extra["apiSecret"]);
                $shoplemo->setServiceBaseUrl('https://payment.shoplemo.com'); 
             
                $request = new \Shoplemo\Paywith\CreditCard($shoplemo);
                $request->setUserEmail($user["email"]);
                $request->setCustomParams(json_encode(['payment_code' => $paymentCode,'client_id' => $user["client_id"]])); 
                
                $basket = new \Shoplemo\Model\Basket;
                $basket->setTotalPrice($amount_fee*100);
                $item1  = new \Shoplemo\Model\BasketItem;
                $item1->setName($amount.' TL Bakiye Ekleme');
                $item1->setPrice($amount_fee*100);
                $item1->setType(\Shoplemo\Model\BasketItem::DIGITAL);
                $item1->setQuantity(1);  
                $basket->addItem($item1);
                
                $request->setBasket($basket);
                
                $request->setRedirectUrl(site_url()); 
                
                if($request->execute()){
                    $responseShoplemo =  json_decode($request->getResponse(),true); 
                    $responseShoplemoUrl = $responseShoplemo["url"];
                    
                    $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip ");
                    $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount_fee, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP()));
                    if ($insert):
                        $success = 1;
                        $successText = $languageArray["error.addfunds.online.success"];
                        $payment_url  = $responseShoplemoUrl;
                        unset($_SESSION["data"]);
                    else:
                        $error    = 1;
                        $errorText= $languageArray["error.addfunds.online.fail"];
                    endif;
                }else{
                    $error    = 1;
                    $errorText= $languageArray["error.addfunds.online.fail"];
                }