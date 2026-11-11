<?php


$amount = htmlentities($_POST["payment_amount"]);
        $extras = json_encode($_POST);
        $method = $conn->prepare("SELECT * FROM payment_methods WHERE id=:id ");
        $method->execute(array("id" => $method_id));
        $method = $method->fetch(PDO::FETCH_ASSOC);
        $extra = json_decode($method["method_extras"], true);

        $payment_amount = ($amount + ($amount * $extra["fee"] / 100));

        require_once __DIR__ . '/../../../lib/paypal/autoload.php';

        $clientId = $extra['clientId']; 
        $clientSecret = $extra['clientSecret'];

        if(@$extra['mode'] == 'live'){
            $environment = new PayPalCheckoutSdk\Core\ProductionEnvironment($clientId, $clientSecret);
        }
        else{
            $environment = new PayPalCheckoutSdk\Core\SandboxEnvironment($clientId, $clientSecret);
        }
               
        $client = new PayPalCheckoutSdk\Core\PayPalHttpClient($environment);

        $request = new PayPalCheckoutSdk\Orders\OrdersCreateRequest();
        $request->prefer('return=representation');
        $items = [
            [
                "reference_id" => "Client " . $user['client_id'],
                "amount" => [
                    "value" => "$payment_amount",
                    "currency_code" => "USD",
                ],
            ],
        ];

        $cancel_url = site_url('addfunds');
        $return_url = site_url('payment/paypal');
        $request->body = [
            "intent" => "CAPTURE",
            "purchase_units" => $items,
            "application_context" => [
                "cancel_url" => "$cancel_url",
                "return_url" => "$return_url",
            ],
        ];

        try {
            $response = $client->execute($request);
            $paymentCode = strval($response->result->id);
            $icid = $paymentCode;
            $getcur = $extra['currency'];
            $lastcur = 1;
            $tc_amount = str_replace(',', '.', $amount_fee);
            $params = array(
                'sid' => $icid,
                'mode' => 'paypal',
                'li_0_name' => 'Add Balance',
                'li_0_price' => number_format($tc_amount * $lastcur, 2, '.', ''),
            );

            $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra");
            $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount, "code" => time()+rand(999,9999), "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $icid));
            $success = 1;

            foreach ($response->result->links as $link) {
                if ($link->rel == "approve") {
                    header('location:' . $link->href);
                }

            }
        } catch (Throwable $ex) {
            header('location:'. site_url('addfunds'));
        }

        exit();
