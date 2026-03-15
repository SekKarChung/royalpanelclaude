<?php
$secret_key = isset($extra["secret_key"]) ? trim($extra["secret_key"]) : '';
            $category_code = isset($extra["category_code"]) ? trim($extra["category_code"]) : '';
            $exchange_rate = (isset($extra["exchange_rate"]) && $extra["exchange_rate"] > 0) ? (float) $extra["exchange_rate"] : 0;
            $sandbox_mode = !empty($extra["sandbox_mode"]) && (int) $extra["sandbox_mode"] === 1;
            if (empty($secret_key) || empty($category_code)):
                $error = 1;
                $errorText = "ToyyibPay configuration is incomplete.";
            else:
                $billName = "Deposit - " . (isset($user['first_name']) && $user['first_name'] ? $user['first_name'] : (isset($user['email']) ? $user['email'] : "Customer"));
                $billDescription = "Balance recharge - " . (isset($user['email']) ? $user['email'] : $billName);
                $billExternalReferenceNo = (string) $paymentCode;
                // Determine conversion to MYR if no explicit exchange_rate configured
                $effectiveRate = 1.0;
                if ($exchange_rate > 0) {
                    $effectiveRate = (float) $exchange_rate;
                } else {
                    $fromCode = isset($currency['name']) ? $currency['name'] : (function_exists('abcus') ? abcus('id', $settings['site_currency'], 'name') : 'MYR');
                    $toCode = 'MYR';
                    if ($fromCode !== $toCode && function_exists('abcus')) {
                        $fromInv = (float) abcus('name', $fromCode, 'inverse_value');
                        $toInv = (float) abcus('name', $toCode, 'inverse_value');
                        if ($fromInv > 0 && $toInv > 0) {
                            // amount_in_MYR = amount_in_from * (fromInv / toInv)
                            $effectiveRate = $fromInv / $toInv;
                        }
                    }
                }
                $gatewayAmount = round($amount * $effectiveRate, 2);
                $billAmount = (int) round($gatewayAmount * 100);
                if ($billAmount <= 0):
                    $error = 1;
                    $errorText = "Payment amount is too low for ToyyibPay.";
                else:
                    $payload = array(
                        'userSecretKey' => $secret_key,
                        'categoryCode' => $category_code,
                        'billName' => $billName,
                        'billDescription' => $billDescription,
                        'billPriceSetting' => 1,
                        'billPayorInfo' => 0,
                        'billAmount' => (string) $billAmount,
                        'billReturnUrl' => site_url('toyyib') . '&order_id=' . $billExternalReferenceNo,
                        'billCallbackUrl' => site_url('toyyib'),
                        'billCurrency' => 'MYR',
                        'billExternalReferenceNo' => $billExternalReferenceNo,
                        'billTo' => trim((isset($user['first_name']) ? $user['first_name'] : '') . ' ' . (isset($user['last_name']) ? $user['last_name'] : '')),
                        'billEmail' => isset($user['email']) ? $user['email'] : '',
                        'billPhone' => isset($user['telephone']) ? $user['telephone'] : '',
                        'billSplitPayment' => 0,
                        'billSplitPaymentArgs' => '',
                        'billPaymentChannel' => 0,
                    );
                    $apiBase = $sandbox_mode ? 'https://dev.toyyibpay.com' : 'https://toyyibpay.com';
                    $curl = curl_init();
                    curl_setopt($curl, CURLOPT_POST, 1);
                    curl_setopt($curl, CURLOPT_URL, $apiBase . '/index.php/api/createBill');
                    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($payload));
                    curl_setopt($curl, CURLOPT_TIMEOUT, 30);
                    $response = curl_exec($curl);
                    $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
                    $curlError = curl_errno($curl) ? curl_error($curl) : null;
                    curl_close($curl);
                    $result = json_decode($response, true);
                    if ($httpcode !== 200 || $curlError || !is_array($result) || empty($result[0]['BillCode'])):
                        $error = 1;
                        $errorText = "ToyyibPay could not create a bill. Please try again later.";
                        // Log the detailed error for debugging
                        error_log("ToyyibPay API Error: HTTP Code " . $httpcode . " | cURL Error: " . $curlError . " | API Response: " . $response);
                    else:
                        $billCode = $result[0]['BillCode'];
                        $insert = $conn->prepare("INSERT INTO payments SET client_id=:c_id, payment_amount=:amount, payment_privatecode=:code, payment_method=:method, payment_mode=:mode, payment_create_date=:date, payment_ip=:ip, payment_extra=:extra, payment_note=:note");
                        $insert->execute(array("c_id" => $user['client_id'], "amount" => $amount, "code" => $paymentCode, "method" => $method_id, "mode" => "Otomatik", "date" => date("Y.m.d H:i:s"), "ip" => GetIP(), "extra" => $billExternalReferenceNo, "note" => $billCode));
                        if ($insert):
                            $success = 1;
                            $successText = "Your payment was initiated successfully, you are being redirected..";
                            $redirectUrl = rtrim($apiBase, '/') . '/' . $billCode;
                            header("Location:" . $redirectUrl);
                            exit();
                        else:
                            $error = 1;
                            $errorText = "ToyyibPay payment could not be created.";
                        endif;
                    endif;
                endif;
            endif;