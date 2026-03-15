<?php
//settings.php

// Initialize potential message variables to prevent warnings in views
$error = null;
$errorText = '';
$success = null;
$successText = '';

// No-op stubs to neutralize any remaining logging calls
if (!function_exists('pm_log')) { function pm_log($event, $payload = []) { /* no-op */ } }
if (!function_exists('sm_log')) { function sm_log($event, $payload = []) { /* no-op */ } }
if (!function_exists('currency_log')) { function currency_log($event, $payload = []) { /* no-op */ } }

if (!route(2)):
    $route[2] = "general";
endif;

if (!empty($_SESSION["client"]["data"])):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value)
    {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

$menuList = ["General" => "general", "Providers" => "providers", "Payment methods" => "payment-methods", "Modules" => "modules", "Integrations" => "integrations", "Notifications" => "alert", "Bonuses" => "payment-bonuses","Fake Order" => "site_count","Currency"=>"currency","Auto Reply"=>"subject" ];

if (route(2) == "general"):

    $access = $user["access"]["general_settings"];
    if ($access):

$currencies = $conn->prepare("SELECT * FROM currency WHERE nouse=:code");
          $currencies->execute(array("code"=> "2" ));
          $currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);

        if ($_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            if ($_FILES["logo"] && ($_FILES["logo"]["type"] == "image/jpeg" || $_FILES["logo"]["type"] == "image/jpg" || $_FILES["logo"]["type"] == "image/png" || $_FILES["logo"]["type"] == "image/gif")):
                $logo_name = $_FILES["logo"]["name"];
                $uzanti = substr($logo_name, -4, 4);
                $logo_newname = "images/" . md5(rand(10, 999)) . ".png";
                $upload_logo = move_uploaded_file($_FILES["logo"]["tmp_name"], $logo_newname);
            elseif ($settings["site_logo"] != ""):
                $logo_newname = $settings["site_logo"];
            else:
                $logo_newname = "";
            endif;
            if ($_FILES["favicon"] && ($_FILES["favicon"]["type"] == "image/jpeg" || $_FILES["favicon"]["type"] == "image/jpg" || $_FILES["favicon"]["type"] == "image/png" || $_FILES["favicon"]["type"] == "image/gif")):
                $favicon_name = $_FILES["favicon"]["name"];
                $uzanti = substr($favicon_name, -4, 4);
                $fv_newname = "images/" . sha1(rand(10, 999)) . ".png";
                $upload_logo = move_uploaded_file($_FILES["favicon"]["tmp_name"], $fv_newname);
            elseif ($settings["favicon"] != ""):
                $fv_newname = $settings["favicon"];
            else:
                $fv_newname = "";
            endif;
            if (empty($name)):
                $errorText = "Panel name cannot be empty";
                $error = 1;
            else:
                $update = $conn->prepare("UPDATE settings SET 
            ser_sync=:sync,
			site_maintenance=:site_maintenance,
			resetpass_page=:resetpass_page,
			site_name=:name,
			enable_transfer_funds=:enable_transfer_funds,
			
			coupon_code=:coupon_code,
			
			music_url=:music_url,
			site_logo=:logo,
			site_timezone=:timezone,
			site_currency=:site_currency,
			
				cr_onn=:cr_onn,
				
				
			
		    terms_checkbox=:terms_checkbox,
			favicon=:fv,
			max_ticket=:max_ticket,
			name_secret=:name_secret,
			skype_area=:skype_area,
			ticket_system=:ticket_system, 
			register_page=:registration_page, 
			neworder_terms=:neworder_terms,  
			service_list=:service_list, 
			auto_refill=:auto_refill,
            avarage=:avarage, 
            sms_verify=:sms_verify,
            mail_verify=:mail_verify,
            
            otp=:otp,
            
            google=:google,
                        gkey=:gkey,
            gsecret=:gsecret,

			custom_header=:custom_header, 
			custom_footer=:custom_footer,
		    fundstransfer_fees=:fundstransfer_fees,
		    notifacon_popup=:notifacon_popup,
			notifications_message=:notifications_message,
			notifications_url=:notifications_url,
			notifications_url_text=:notifications_url_text,
		    banner_text_ar=:banner_text_ar,
		     banner_text_en=:banner_text_en,
		     panner_confirmation=:panner_confirmation,
			banner_url=:banner_url
			WHERE id=:id ");
                $update->execute(array(
                    "enable_transfer_funds"=> $enable_transfer_funds,
                     
                    "coupon_code" => $coupon_code,
                    
                "music_url"=> $music_url,        
                    "id" => 1,
                    "sync" => $ser_sync,
                    "site_maintenance" => $site_maintenance,
                    "resetpass_page" => $resetpass,
                    "name" => $name,
                    "max_ticket" => $max_ticket,
                    "logo" => $logo_newname,
                    "timezone" => $timezone,
                    "fv" => $fv_newname,
                    "site_currency" => $site_currency,
                    
                    "cr_onn" => $cr_onn,
                   
                    
                    "terms_checkbox" => $terms_checkbox,
                    "name_secret" => $name_secret,
                    "skype_area" => $skype_area,
                    "ticket_system" => $ticket_system,
                    "registration_page" => $registration_page,
                    "neworder_terms" => $neworder_terms,
                    "service_list" => $service_list,
                    "panner_confirmation" => $panner_confirmation, 
                    "auto_refill" => $auto_refill,
                    "avarage" => $avarage,
                    "sms_verify" => $sms_verify,
                    "mail_verify" => $mail_verify,
                    
                    "otp"=> $otp,
                    

                    "google"=> $google,
                                        "gkey"=> $gkey,

                                        "gsecret"=> $gsecret,

                    "custom_footer" => $custom_footer,
                    "custom_header" => $custom_header,
                    "fundstransfer_fees" => $fundstransfer_fees,
                    "notifacon_popup" => $notifacon_popup,
                 "notifications_message" => $notifications_message,
                 "notifications_url" => $notifications_url,
                 "notifications_url_text" => $notifications_url_text,
                    "banner_text_ar"=> $banner_text_ar,
                     "banner_text_en"=> $banner_text_en,
                    "banner_url"=> $banner_url,
                ));

                if ($update):
                    // Enforce single default currency synced with settings.site_currency
                    try {
                        $conn->beginTransaction();
                        // Clear previous defaults
                        $conn->prepare("UPDATE currency SET `default`='2'")->execute();
                        // Set new default to selected site currency id
                        $setDefault = $conn->prepare("UPDATE currency SET `default`='1', status='1', nouse='2' WHERE id=:id");
                        $setDefault->execute(["id" => $site_currency]);
                        $conn->commit();
                    } catch (Exception $e) {
                        if ($conn->inTransaction()) { $conn->rollBack(); }
                    }
                    header("Location:" . site_url("admin/settings/general"));
                    $_SESSION["client"]["data"]["success"] = 1;
                    $_SESSION["client"]["data"]["successText"] = "Transaction successful";
                    exit;
                else:
                    $errorText = "Operation failed";
                    $error = 1;
                endif;
            endif;
        endif;
        if (route(3) == "delete-logo"):
            $update = $conn->prepare("UPDATE settings SET site_logo=:type WHERE id=:id ");
            $update->execute(array(
                "type" => "",
                "id" => 1
            ));
            if ($update):
                unlink($settings["site_logo"]);
            endif;
            header("Location:" . site_url("admin/settings/general"));
            exit;
        elseif (route(3) == "delete-favicon"):
            $update = $conn->prepare("UPDATE settings SET favicon=:type WHERE id=:id ");
            $update->execute(array(
                "type" => "",
                "id" => 1
            ));
            if ($update):
                unlink($settings["favicon"]);
            endif;
            header("Location:" . site_url("admin/settings/general"));
            exit;
        endif;
    endif;
    
        
elseif( route(2) == "currency" ):
    
    // Early handler for AJAX: ensure JSON response even if access is denied
    if (route(3) == "update_all_rates" && $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        if (empty($user["access"]["currency_settings"])) {
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit();
        }
        // Delegate to the same logic as the main handler (duplicate safe)
        $base_currency_name = $settings["site_currency"] ?? null;
        $base_currency_code = $base_currency_name ? abcus("id", $base_currency_name, "name") : null;
        if (!$base_currency_code) {
            $msg = 'Base currency is not set in site settings.';
            echo json_encode(['success' => false, 'message' => $msg]);
            exit();
        }
        $url = 'https://www.floatrates.com/daily/' . strtolower($base_currency_code) . '.json';
        $api_response_json = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
            $api_response_json = curl_exec($ch);
            if ($api_response_json === false) {
            }
            curl_close($ch);
        }
        if ($api_response_json === null) {
            $api_response_json = @file_get_contents($url);
            if ($api_response_json === false) {
                $msg = 'Could not fetch rates from API.';
                echo json_encode(['success' => false, 'message' => $msg]);
                exit();
            }
        }
        $rates_data = json_decode($api_response_json, true);
        if (empty($rates_data)) {
            $msg = 'API returned invalid or empty data.';
            echo json_encode(['success' => false, 'message' => $msg]);
            exit();
        }
        $auto_currencies_stmt = $conn->prepare("SELECT * FROM currency WHERE rate = 2");
        $auto_currencies_stmt->execute();
        $auto_currencies = $auto_currencies_stmt->fetchAll(PDO::FETCH_ASSOC);
        $updated_currencies = [];
        $failed_currencies = [];
        $conn->beginTransaction();
        $all_ok = true;
        $base_lower = strtolower($base_currency_code);
        foreach ($auto_currencies as $currency) {
            $code_lower = strtolower($currency['name']);
            if ($code_lower === $base_lower) { continue; }
            if (isset($rates_data[$code_lower])) {
                $new_rate = (float)$rates_data[$code_lower]['rate'];
                if ($new_rate <= 0) { continue; }
                $inverse = 1.0 / $new_rate;
                $ok = $conn->prepare("UPDATE currency SET value = :value, inverse_value = :inverse WHERE id = :id")
                    ->execute(['value'=>$new_rate,'inverse'=>$inverse,'id'=>$currency['id']]);
                if ($ok) {
                    $updated_currencies[] = ['name'=>$currency['name'],'value'=>number_format($new_rate, 3)];
                } else {
                    $all_ok = false; $failed_currencies[] = $currency['name']; break;
                }
            }
        }
        if ($all_ok) { $conn->commit(); 
            echo json_encode(['success'=>true,'message'=>count($updated_currencies).' currency rates updated successfully.','updated'=>$updated_currencies]);
        } else { $conn->rollBack(); $msg='A database error occurred while updating rates.'; echo json_encode(['success'=>false,'message'=>$msg]); }
        exit();
    }
    
 $access = $user["access"]["currency_settings"];

if( $access ):
$currencies = $conn->prepare("SELECT * FROM currency WHERE nouse=:code ORDER BY sort_order ASC, `default` DESC, id ASC");
          $currencies->execute(array("code"=> "2" ));
          $currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);

        if( route(3) == "add" && $_POST ):
          foreach ($_POST as $key => $value) {
            $$key = $value;
          }
          if( empty($name) ):
            $error    = 1;
            $errorText= "Currency name cannot be empty";
            $icon     = "error";
          elseif( empty($symbol) ):
            $error    = 1;
            $errorText= "Currency symbol cannot be empty";
            $icon     = "error";
          elseif( empty($value) ):
            $error    = 1;
            $errorText= "Currency exchange rate cannot be empty";
            $icon     = "error";
          else:
            $conn->beginTransaction();
            // If currency exists by name, update and mark as in-use; otherwise insert
            $existsStmt = $conn->prepare("SELECT id FROM currency WHERE name = :name LIMIT 1");
            $existsStmt->execute(["name"=>$name]);
            $existing = $existsStmt->fetch(PDO::FETCH_ASSOC);
            // Determine if this is the base currency
            $base_currency_code = abcus("id", $settings["site_currency"], "name");
            $is_base_currency = (strtolower($name) === strtolower($base_currency_code));
            $default_rate = $is_base_currency ? 1 : 2; // Base currency: manual (1), others: auto (2)

            // Get the maximum sort order to put new currencies at the end
            $maxOrderStmt = $conn->prepare("SELECT MAX(sort_order) as max_order FROM currency");
            $maxOrderStmt->execute();
            $maxOrder = $maxOrderStmt->fetch(PDO::FETCH_ASSOC)['max_order'] ?? 0;
            $newSortOrder = $maxOrder + 1;

            if ($existing) {
              $valf = (float)$value;
              $inv = ($valf > 0) ? (1.0 / $valf) : 0;
              $upd = $conn->prepare("UPDATE currency SET value=:value, inverse_value=:inverse, symbol=:symbol, status='1', nouse='2', rate=:rate, sort_order=:sort_order WHERE id=:id");
              $ok = $upd->execute(["value"=>$valf, "inverse"=>$inv, "symbol"=>$symbol, "rate"=>$default_rate, "sort_order"=>$existing['sort_order'], "id"=>$existing['id']]);
            } else {
              $inv = 0;
              $valf = (float)$value;
              if ($valf > 0) { $inv = 1.0 / $valf; }
              $ins = $conn->prepare("INSERT INTO currency SET name=:name, value=:value, inverse_value=:inverse, symbol=:symbol, status='1', nouse='2', rate=:rate, sort_order=:sort_order");
              $ok = $ins->execute(["name"=>$name, "value"=>$valf, "inverse"=>$inv, "symbol"=>$symbol, "rate"=>$default_rate, "sort_order"=>$newSortOrder]);
            }
            if( $ok ):
              $conn->commit();
              $referrer = site_url("admin/settings/currency");
              $error    = 1;
              $errorText= "Success";
              $icon     = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Failed";
              $icon     = "error";
            endif;
          endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer,"time"=>1]);
          exit();
        elseif( route(3) == "edit" && $_POST  ):
          foreach ($_POST as $key => $value) {
            $$key = $value;
          }
          $id = route(4);
          if( empty($name) ):
            $error    = 1;
            $errorText= "Currency name cannot be empty";
            $icon     = "error";
          elseif( empty($symbol) ):
            $error    = 1;
            $errorText= "Currency symbol cannot be empty";
            $icon     = "error";
          elseif( empty($value) ):
            $error    = 1;
            $errorText= "Currency exchange rate cannot be empty";
            $icon     = "error";
          else:
            $status = isset($_POST['status']) ? (int)$_POST['status'] : 1;
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE currency SET name=:name, status=:status, value=:value, symbol=:symbol WHERE id=:id ");
            $ok = $update->execute(array("name"=>$name,"value"=>$value,"status"=>$status,"symbol"=>$symbol,"id"=>$id));
            if( $ok ):
              $conn->commit();
              $referrer = site_url("admin/settings/currency");
              $error    = 1;
              $errorText= "Success";
              $icon     = "success";
            else:
              $conn->rollBack();
              $error    = 1;
              $errorText= "Failed";
              $icon     = "error";
            endif;
          endif;
          echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer,"time"=>1]);
          exit();
        elseif( route(3) == "delete" ):
          $id = route(4);
          $site_currency_id = $settings["site_currency"];

          if ($id == $site_currency_id) {
              $error = 1; $icon = "error"; $errorText = "Cannot delete the default currency.";
              $referrer = site_url("admin/settings/currency");
          } else {
              // Hide from listings without altering existing data
              $update = $conn->prepare("UPDATE currency SET nouse='1' WHERE id=:id");
              $ok = $update->execute(["id" => $id]);
              if ($ok) {
                  $error = 1; $icon = "success"; $errorText = "Success";
                  $referrer = site_url("admin/settings/currency");
              } else {
                  $error = 1; $icon = "error"; $errorText = "Failed";
                  $referrer = site_url("admin/settings/currency");
              }
          }
          echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
          exit();
        elseif (route(3) == "toggle_rate" && $_SERVER['REQUEST_METHOD'] === 'POST'):
            header('Content-Type: application/json');
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $status = filter_input(INPUT_POST, 'rate_status', FILTER_SANITIZE_STRING);

            if (empty($id) || !in_array($status, ['on', 'off'])) {
                echo json_encode(['success' => false, 'message' => 'Invalid parameters provided.']);
                exit();
            }
            
            // Prevent enabling auto-rate for base currency
            $base_currency_code = abcus("id", $settings["site_currency"], "name");
            $curRow = $conn->prepare("SELECT name FROM currency WHERE id = :id");
            $curRow->execute(['id'=>$id]);
            $row = $curRow->fetch(PDO::FETCH_ASSOC);
            if ($row && strtolower($row['name']) === strtolower($base_currency_code)) {
                echo json_encode(['success' => false, 'message' => 'Auto-update cannot be toggled for the base currency. Rate is always 1.000.']);
                exit();
            }
            
            $rateValue = ($status == 'on') ? 2 : 1;

            $update = $conn->prepare("UPDATE currency SET rate=:rate WHERE id=:id");
            $ok = $update->execute(["rate" => $rateValue, "id" => $id]);
            
            if ($ok) {
                echo json_encode(['success' => true, 'message' => 'Status updated successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update status in the database.']);
            }
            exit();
        elseif (route(3) == "update_all_rates" && $_SERVER['REQUEST_METHOD'] === 'POST'):
            header('Content-Type: application/json');

            // 1. Get base currency from settings
            $base_currency_name = $settings["site_currency"];
            $base_currency_code = abcus("id", $base_currency_name, "name");

            if (!$base_currency_code) {
                $msg = 'Base currency is not set in site settings.';
                echo json_encode(['success' => false, 'message' => $msg]);
                exit();
            }

            // 2. Fetch rates from floatrates API (with cURL fallback)
            $url = 'https://www.floatrates.com/daily/' . strtolower($base_currency_code) . '.json';
            $api_response_json = null;
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
                $api_response_json = curl_exec($ch);
                if ($api_response_json === false) {
                    $cerr = curl_error($ch);
                }
                curl_close($ch);
            }
            if ($api_response_json === null) {
                $api_response_json = @file_get_contents($url);
                if ($api_response_json === false) {
                    $msg = 'Could not fetch rates from API.';
                    echo json_encode(['success' => false, 'message' => $msg]);
                    exit();
                }
            }
            $rates_data = json_decode($api_response_json, true);
            if (empty($rates_data)) {
                $msg = 'API returned invalid or empty data.';
                echo json_encode(['success' => false, 'message' => $msg]);
                exit();
            }

            $auto_currencies_stmt = $conn->prepare("SELECT * FROM currency WHERE rate = 2");
            $auto_currencies_stmt->execute();
            $auto_currencies = $auto_currencies_stmt->fetchAll(PDO::FETCH_ASSOC);

            $updated_currencies = [];
            $failed_currencies = [];
            $conn->beginTransaction();
            $all_ok = true;
            $base_lower = strtolower($base_currency_code);
            foreach ($auto_currencies as $currency) {
                $currency_code_lower = strtolower($currency['name']);
                if ($currency_code_lower === $base_lower) { continue; }
                if (isset($rates_data[$currency_code_lower])) {
                    $new_rate = (float)$rates_data[$currency_code_lower]['rate'];
                    if ($new_rate <= 0) { continue; }
                    $inverse = 1.0 / $new_rate;
                    $ok = $conn->prepare("UPDATE currency SET value = :value, inverse_value = :inverse WHERE id = :id")
                        ->execute(['value'=>$new_rate,'inverse'=>$inverse,'id'=>$currency['id']]);
                    if ($ok) {
                        $updated_currencies[] = ['name'=>$currency['name'],'value'=>number_format($new_rate, 3)];
                    } else {
                        $all_ok = false; $failed_currencies[] = $currency['name']; break;
                    }
                }
            }

            if ($all_ok) {
                $conn->commit();
                echo json_encode(['success' => true, 'message' => count($updated_currencies) . ' currency rates updated successfully.', 'updated' => $updated_currencies]);
            } else {
                $conn->rollBack();
                $msg = 'A database error occurred while updating rates.';
                echo json_encode(['success' => false, 'message' => $msg]);
            }
            exit();
        elseif (route(3) == "set_default" && $_SERVER['REQUEST_METHOD'] === 'POST'):
            header('Content-Type: application/json');
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) { echo json_encode(['success'=>false,'message'=>'Invalid currency id']); exit(); }
            // ensure currency exists
            $exists = $conn->prepare('SELECT id FROM currency WHERE id=:id');
            $exists->execute(['id'=>$id]);
            if (!$exists->fetch(PDO::FETCH_ASSOC)) { echo json_encode(['success'=>false,'message'=>'Currency not found']); exit(); }
            try {
                $conn->beginTransaction();
                // update settings
                $st = $conn->prepare('UPDATE settings SET site_currency=:id WHERE id=1');
                $st->execute(['id'=>$id]);
                // reset currency defaults
                $conn->prepare("UPDATE currency SET `default`='2'")->execute();
                $conn->prepare("UPDATE currency SET `default`='1', status='1', nouse='2' WHERE id=:id")->execute(['id'=>$id]);
                $conn->commit();
                echo json_encode(['success'=>true]);
            } catch (Exception $e) {
                if ($conn->inTransaction()) { $conn->rollBack(); }
                echo json_encode(['success'=>false,'message'=>'Failed to set default']);
            }
            exit();
        elseif (route(3) == "save_order" && $_SERVER['REQUEST_METHOD'] === 'POST'):
            header('Content-Type: application/json');
            $order = isset($_POST['order']) ? $_POST['order'] : [];

            if (!is_array($order) || empty($order)) {
                echo json_encode(['success' => false, 'message' => 'Invalid order data']);
                exit();
            }

            try {
                $conn->beginTransaction();

                // Update sort order for each currency
                foreach ($order as $position => $currencyId) {
                    $position = $position + 1; // Start from 1
                    $update = $conn->prepare("UPDATE currency SET sort_order = :position WHERE id = :id");
                    $update->execute(['position' => $position, 'id' => $currencyId]);
                }

                $conn->commit();
                echo json_encode(['success' => true, 'message' => 'Order saved successfully']);
            } catch (Exception $e) {
                if ($conn->inTransaction()) { $conn->rollBack(); }
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
     endif;
endif;  
elseif( route(2) == "site_count" ):
    if($_POST):
    foreach ($_POST as $key => $value) {
            $$key = $value;
          }
        $conn->beginTransaction();

             $update = $conn->prepare("UPDATE settings SET fake_order_service_enabled=:fake_order_service_enabled,fake_order_max=:fake_order_max,min=:min  WHERE id=:id ");
            $update = $update->execute(array("fake_order_service_enabled"=>$fake_order_service_enabled,"fake_order_max"=>$fake_order_max,"min"=>$min,"id"=>1));
         if( $update ):
              $conn->commit();
                                  header("Location:" . site_url("admin/settings/site_count"));

            else:
              $conn->rollBack();
                                  header("Location:" . site_url("admin/settings/site_count"));

            endif;
            endif;

elseif (route(2) == "rate" && $_POST):
    $id = (int)$_POST["id"];
    $ok = $conn->prepare("UPDATE currency SET rate=:rate WHERE id=:id")
               ->execute(["rate"=>2,"id"=>$id]);
    echo $ok ? "1" : "0"; exit();

elseif (route(2) == "rates" && $_POST):
    $id = (int)$_POST["id"];
    $ok = $conn->prepare("UPDATE currency SET rate=:rate WHERE id=:id")
               ->execute(["rate"=>1,"id"=>$id]);
    echo $ok ? "1" : "0"; exit();   

elseif (route(2) == "payment-methods"):
    $titleAdmin = "Payment Methods";
    $access = $user["access"]["payments"];
    if ($access):

        // (p)ayment (m)ethod logger
        if (!function_exists('pm_log')) {
            function pm_log($event, $payload = []) {
                $base = defined('PATH') ? PATH : realpath(__DIR__ . '/../../..');
                $logFile = $base . '/error_log.txt';
                $logLine = date('Y-m-d H:i:s') . " [pm_settings] " . $event . ' ' . json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
                @file_put_contents($logFile, $logLine, FILE_APPEND);
            }
        }
        pm_log('init', ['route'=>route(3)]);

        if (route(3) == "edit" && $_POST):
            $id = route(4);
            pm_log('edit_request', ['id'=>$id, 'post'=>$_POST]);
            if (empty($id)) {
                $error = 1;
                $errorText = "Invalid payment method ID.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon]);
                exit();
            }
            if (!isset($_POST['csrf_token']) || $_SESSION["csrf_token"] != $_POST['csrf_token']) {
                pm_log('edit_csrf_fail', ['id'=>$id, 'post_keys'=>array_keys($_POST)]);
                echo json_encode(["t" => "error", "m" => "Invalid CSRF token", "s" => "error"]);
                exit();
            }
            if (!countRow(["table" => "payment_methods", "where" => ["method_get" => $id]])):
                pm_log('edit_invalid_method', ['id'=>$id]);
                $error = 1;
                $icon = "error";
                $errorText = "Please choose valid payment method";
            else:
                $extras = $_POST;
                unset($extras['min']);
                unset($extras['max']);
                unset($extras['method_type']);
                unset($extras['csrf_token']);
                
                $update = $conn->prepare("UPDATE payment_methods SET method_min=:min, method_max=:max, method_type=:type, method_extras=:extras WHERE method_get=:id ");
                $ok = $update->execute(array(
                    "id" => $id,
                    "min" => $min,
                    "max" => $max,
                    "type" => $method_type,
                    "extras" => json_encode($extras)
                ));
                if ($ok):
                    pm_log('edit_success', ['id'=>$id]);
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                else:
                    pm_log('edit_failed', ['id'=>$id, 'pdo_error'=>$update->errorInfo()]);
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            pm_log('edit_respond', ['id'=>$id, 'status'=>$icon, 'message'=>$errorText]);
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon]);
            exit();
        elseif (route(3) == "type"):
            header('Content-Type: text/plain; charset=utf-8');
            pm_log('type_request', ['post'=>$_POST, 'session_token'=>isset($_SESSION['csrf_token']) ? substr($_SESSION['csrf_token'],0,8).'...' : null]);
            if (function_exists('currency_log')) { currency_log('type_handler_enter', ['post'=>$_POST]); }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                pm_log('type_bad_method', ['method'=>$_SERVER['REQUEST_METHOD']]);
                if (function_exists('currency_log')) { currency_log('type_bad_method', ['method'=>$_SERVER['REQUEST_METHOD']]); }
                echo "0";
                exit();
            }

            $id = isset($_POST["id"]) ? (int)$_POST["id"] : 0;
            $type = isset($_POST["type"]) ? (string)$_POST["type"] : '';
            $token = isset($_POST["csrf_token"]) ? $_POST["csrf_token"] : null;

            if (empty($token) || !isset($_SESSION['csrf_token']) || $token !== $_SESSION['csrf_token']) {
                pm_log('type_csrf_fail', ['id'=>$id]);
                if (function_exists('currency_log')) { currency_log('type_csrf_fail', ['id'=>$id]); }
                echo "0";
                exit();
            }
            if (function_exists('currency_log')) { currency_log('type_csrf_ok', ['id'=>$id]); }

            if ($type == "off"):
                $type = 1;
            elseif ($type == "on"):
                $type = 2;
            else:
                pm_log('type_invalid_param', ['id'=>$id, 'type'=>$_POST['type']]);
                if (function_exists('currency_log')) { currency_log('type_invalid_param', ['id'=>$id, 'type'=>$_POST['type']]); }
                echo "0";
                exit();
            endif;
            if ($id <= 0) { pm_log('type_invalid_id', ['id'=>$id]); if (function_exists('currency_log')) { currency_log('type_invalid_id', ['id'=>$id]); } echo "0"; exit(); }
            $update = $conn->prepare("UPDATE payment_methods SET method_type=:type WHERE id=:id ");
            $ok = $update->execute(array(
                "id" => $id,
                "type" => $type
            ));
            if ($ok):
                pm_log('type_success', ['id'=>$id, 'type'=>$type]);
                if (function_exists('currency_log')) { currency_log('type_sql_ok', ['id'=>$id, 'type'=>$type]); }
                echo "1";
            else:
                pm_log('type_failed', ['id'=>$id, 'pdo_error'=>$update->errorInfo()]);
                if (function_exists('currency_log')) { currency_log('type_sql_fail', ['id'=>$id, 'err'=>$update->errorInfo()]); }
                echo "0";
            endif;
            exit();
        endif;
        $methodList = $conn->prepare("SELECT * FROM payment_methods ORDER BY method_line ");
        $methodList->execute(array());
        $methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);
        pm_log('list_loaded', ['count'=>is_array($methodList)?count($methodList):0]);
        if (empty($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }
    endif;
    if (route(3)):
        header("Location:" . site_url("admin/settings/payment-methods"));
        exit;
    endif;

elseif (route(2) == "payment-bonuses"):
    $titleAdmin = "Payment Bonuses";
    $access = $user["access"]["payments_bonus"];
    if ($access):
        if (route(3) == "new" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            if (empty($method_type)):
                $error = 1;
                $errorText = "Method cannot be empty";
                $icon = "error";
            elseif (empty($amount)):
                $error = 1;
                $errorText = "Bonus amount cannot be empty";
                $icon = "error";
            elseif (empty($from)):
                $error = 1;
                $errorText = "Can't be from";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $insert = $conn->prepare("INSERT INTO payments_bonus SET bonus_method=:method, bonus_from=:from, bonus_amount=:amount, bonus_type=:type ");
                $insert = $insert->execute(array(
                    "method" => $method_type,
                    "from" => $from,
                    "amount" => $amount,
                    "type" => 2
                ));
                if ($insert):
                    $conn->commit();
                    $referrer = site_url("admin/settings/payment-bonuses");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "edit" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $id = route(4);
            if (empty($method_type)):
                $error = 1;
                $errorText = "Method cannot be empty";
                $icon = "error";
            elseif (empty($amount)):
                $error = 1;
                $errorText = "Bonus amount cannot be empty";
                $icon = "error";
            elseif (empty($from)):
                $error = 1;
                $errorText = "Can't be from";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE payments_bonus SET bonus_method=:method, bonus_from=:from, bonus_amount=:amount WHERE bonus_id=:id ");
                $update = $update->execute(array(
                    "method" => $method_type,
                    "from" => $from,
                    "amount" => $amount,
                    "id" => $id
                ));
                if ($update):
                    $conn->commit();
                    $referrer = site_url("admin/settings/payment-bonuses");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "delete"):
            $id = route(4);
            if (!countRow(["table" => "payments_bonus", "where" => ["bonus_id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid payout bonus";
            else:
                $delete = $conn->prepare("DELETE FROM payments_bonus WHERE bonus_id=:id ");
                $delete->execute(array(
                    "id" => $id
                ));

                if ($delete):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                    $referrer = site_url("admin/settings/payment-bonuses");
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 0]);
            exit();
        elseif (!route(3)):
            $bonusList = $conn->prepare("SELECT * FROM payments_bonus INNER JOIN payment_methods ON payment_methods.id = payments_bonus.bonus_method ORDER BY payment_methods.id DESC ");
            $bonusList->execute(array());
            $bonusList = $bonusList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/settings/payment-bonuses"));
        endif;
    endif;
    
    
  
elseif (route(2) == "providers"):
    $titleAdmin = "Providers";

    $access = $user["access"]["providers"];
    if ($access):

        if (route(3) == "new" && $_POST):
            // CSRF protection
            if ($_SESSION["csrf_token"] != $_POST['csrf_token']) {
                $error = 1;
                $errorText = "CSRF token is invalid.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon]);
                exit();
            }

            $url = trim($_POST['url']);
            $key = trim($_POST['key']);

            if (empty($url)):
                $error = 1;
                $errorText = "Provider API URL cannot be empty";
                $icon = "error";
            elseif (empty($key)):
                $error = 1;
                $errorText = "Provider API Key cannot be empty";
                $icon = "error";
            else:
                // Check if a provider with the same API URL already exists
                $check_duplicate = $conn->prepare("SELECT id FROM service_api WHERE api_url = :url");
                $check_duplicate->execute(['url' => $url]);

                if ($check_duplicate->rowCount() > 0) {
                    $error = 1;
                    $errorText = "A provider with this API URL already exists.";
                    $icon = "error";
                } else {
                    $name = str_replace('https://', '', $url);
                    $name = str_replace('/api/v2', '', $name);

                    $conn->beginTransaction();
                    $insert = $conn->prepare("INSERT INTO service_api SET api_name=:name, api_key=:key, api_url=:url, api_limit=:limit, api_type=:type, api_alert=:alert ");
                    $insert = $insert->execute(array(
                        "name" => $name,
                        "key" => $key,
                        "url" => $url,
                        "limit" => "0",
                        "type" => "1",
                        "alert" => 2
                    ));
                    if ($insert):
                        $providerId = $conn->lastInsertId();
                        $conn->commit();
                        $referrer = site_url("admin/settings/providers");
                        $error = 1;
                        $errorText = "Transaction successful";
                        $icon = "success";

                        
                        // Prepare data for a new row to be injected via JS
                        $new_row_data = [
                            'id' => $providerId,
                            'api_name' => $name,
                            'balance' => '0.0000'
                        ];

                        // Fetch initial balance immediately after adding provider
                        try {
                            if (!class_exists('SMMApi')) {
                                require_once __DIR__ . '/../client/cron/smmapi.php';
                            }
                            $smmapi = new SMMApi();
                            $balance_response = $smmapi->action([
                                'key' => $key,
                                'action' => 'balance'
                            ], $url);
                            
                            if (isset($balance_response->balance) && is_numeric($balance_response->balance)) {
                                $update_balance_stmt = $conn->prepare(
                                    "UPDATE service_api SET balance = :balance, last_balance_check = :last_check, balance_error = NULL WHERE id = :id"
                                );
                                $update_balance_stmt->execute([
                                    'balance' => $balance_response->balance,
                                    'last_check' => date("Y-m-d H:i:s"),
                                    'id' => $providerId
                                ]);
                                $new_row_data['balance'] = $balance_response->balance;
                            } else {
                                $reason = isset($balance_response->error) ? (string)$balance_response->error : 'Unknown error from provider';
                                $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err WHERE id = :id");
                                $update_err->execute([
                                    'err' => substr($reason, 0, 255),
                                    'id' => $providerId
                                ]);
                            }
                        } catch (Exception $e) {
                            // Record exception as error reason
                            try {
                                $providerId = $conn->lastInsertId();
                                $_SESSION['new_provider_id_loading'] = $providerId;
                                $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err WHERE id = :id");
                                $update_err->execute([
                                    'err' => substr($e->getMessage(), 0, 255),
                                    'id' => $providerId
                                ]);
                            } catch (Exception $ignored) {}
                        }

                        // Also trigger full providers cron in background to ensure sync
                        try {
                            $cronPath = realpath(__DIR__ . '/../client/cron/providers.php');
                            if ($cronPath && is_file($cronPath)) {
                                if (stripos(PHP_OS, 'WIN') === false) {
                                    @exec('/usr/bin/php ' . escapeshellarg($cronPath) . ' > /dev/null 2>&1 &');
                                } else {
                                    // Windows fallback
                                    @pclose(@popen("start /B php " . escapeshellarg($cronPath), "r"));
                                }
                            }
                        } catch (Exception $e) {
                            // Ignore failures triggering background sync
                        }
                    else:
                        $conn->rollBack();
                        $error = 1;
                        $errorText = "Operation failed";
                        $icon = "error";
                    endif;
                }
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1, "new_provider" => $new_row_data]);
            exit();
        elseif (route(3) == "edit" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $id = route(4);

            // CSRF protection
            if ($_SESSION["csrf_token"] != $_POST['csrf_token']) {
                $error = 1;
                $errorText = "CSRF token is invalid.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon]);
                exit();
            }

            $url = trim($_POST['url']);
            $name = trim($_POST['name']);
            $apikey = trim($_POST['apikey']);
            $limit = trim($_POST['limit']);

            if (empty($url)):
                $error = 1;
                $errorText = "Provider API URL cannot be empty";
                $icon = "error";
            elseif (empty($name)):
                $error = 1;
                $errorText = "Provider name cannot be empty";
                $icon = "error";
            elseif (empty($apikey)):
                $error = 1;
                $errorText = "Provider API Key cannot be empty";
                $icon = "error";
            else:

                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE service_api SET api_name=:name, api_key=:key, api_url=:url, api_limit=:limit WHERE id=:id ");
                $update = $update->execute(array(
                    "name" => $name,
                    "key" => $apikey,
                    "url" => $url,
                    "limit" => $limit,
                    "id" => $id
                ));
                if ($update):
                    // Perform an immediate balance check after updating credentials
                    try {
                        if (!class_exists('SMMApi')) {
                            require_once __DIR__ . '/../client/cron/smmapi.php';
                        }
                        $smmapi = new SMMApi();
                        $balance_response = $smmapi->action([
                            'key' => $apikey,
                            'action' => 'balance'
                        ], $url);

                        $now = date("Y-m-d H:i:s");

                        if (isset($balance_response->balance) && is_numeric($balance_response->balance)) {
                            // Success: update balance and check time
                            $update_balance_stmt = $conn->prepare(
                                "UPDATE service_api SET balance = :balance, last_balance_check = :last_check, balance_error = NULL WHERE id = :id"
                            );
                            $update_balance_stmt->execute([
                                'balance' => $balance_response->balance,
                                'last_check' => $now,
                                'id' => $id
                            ]);
                        } else {
                            // API Error: update error message and check time, reset balance
                            $reason = isset($balance_response->error) ? (string)$balance_response->error : 'API did not return a valid balance.';
                            $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err, last_balance_check = :last_check, balance = 0 WHERE id = :id");
                            $update_err->execute([
                                'err' => substr($reason, 0, 255),
                                'last_check' => $now,
                                'id' => $id
                            ]);
                        }
                    } catch (Exception $e) {
                        // Connection/other Exception: update error message and check time, reset balance
                        $now = date("Y-m-d H:i:s");
                        $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err, last_balance_check = :last_check, balance = 0 WHERE id = :id");
                        $update_err->execute([
                            'err' => substr($e->getMessage(), 0, 255),
                            'last_check' => $now,
                            'id' => $id
                        ]);
                    }

                    $conn->commit();
                    $referrer = site_url("admin/settings/providers");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1, "edited_provider_id" => $id, "provider_name" => $name]);
            exit();
        elseif (route(3) == "delete"):
            $id = route(4);
            if (!countRow(["table" => "service_api", "where" => ["id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid provider";
            else:
                $delete = $conn->prepare("DELETE FROM service_api WHERE id=:id ");
                $delete->execute(array(
                    "id" => $id
                ));
                if ($delete):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                    $referrer = site_url("admin/settings/providers");
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 0]);
            exit();
        elseif (!route(3)):
            // Generate CSRF token for the session if it doesn't exist
            if (empty($_SESSION["csrf_token"])) {
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
            }
            $providersList = $conn->prepare("SELECT * FROM service_api ");
            $providersList->execute(array());
            $providersList = $providersList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/settings/providers"));
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/settings/providers"));
    endif;
elseif (route(2) == "bank-accounts"):
    $access = $user["access"]["bank_accounts"];
    if ($access):
        if (route(3) == "new" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            if (empty($bank_name)):
                $error = 1;
                $errorText = "Bank name cannot be empty";
                $icon = "error";
            elseif (empty($bank_alici)):
                $error = 1;
                $errorText = "Recipient cannot be empty";
                $icon = "error";
            elseif (empty($bank_sube)):
                $error = 1;
                $errorText = "Branch number cannot be empty";
                $icon = "error";
            elseif (empty($bank_hesap)):
                $error = 1;
                $errorText = "Account number cannot be empty";
                $icon = "error";
            elseif (empty($bank_iban)):
                $error = 1;
                $errorText = "IBAN cannot be empty";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $insert = $conn->prepare("INSERT INTO bank_accounts SET bank_name=:name, bank_sube=:sube, bank_hesap=:hesap, bank_iban=:iban, bank_alici=:alici ");
                $insert = $insert->execute(array(
                    "name" => $bank_name,
                    "sube" => $bank_sube,
                    "hesap" => $bank_hesap,
                    "iban" => $bank_iban,
                    "alici" => $bank_alici
                ));
                if ($insert):
                    $conn->commit();
                    $referrer = site_url("admin/settings/bank-accounts");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "edit"):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $id = route(4);
            if (empty($bank_name)):
                $error = 1;
                $errorText = "Bank name cannot be empty";
                $icon = "error";
            elseif (empty($bank_alici)):
                $error = 1;
                $errorText = "Recipient cannot be empty";
                $icon = "error";
            elseif (empty($bank_sube)):
                $error = 1;
                $errorText = "Branch number cannot be empty";
                $icon = "error";
            elseif (empty($bank_hesap)):
                $error = 1;
                $errorText = "Account number cannot be empty";
                $icon = "error";
            elseif (empty($bank_iban)):
                $error = 1;
                $errorText = "IBAN cannot be empty";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE bank_accounts SET bank_name=:name, bank_sube=:sube, bank_hesap=:hesap, bank_iban=:iban, bank_alici=:alici WHERE id=:id ");
                $update = $update->execute(array(
                    "name" => $bank_name,
                    "sube" => $bank_sube,
                    "hesap" => $bank_hesap,
                    "iban" => $bank_iban,
                    "alici" => $bank_alici,
                    "id" => $id
                ));
                if ($update):
                    $conn->commit();
                    $referrer = site_url("admin/settings/bank-accounts");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "delete"):
            $id = route(4);
            if (!countRow(["table" => "bank_accounts", "where" => ["id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid payout bonus";
            else:
                $delete = $conn->prepare("DELETE FROM bank_accounts WHERE id=:id ");
                $delete->execute(array(
                    "id" => $id
                ));
                if ($delete):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                    $referrer = site_url("admin/settings/bank-accounts");
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 0]);
            exit();
        elseif (!route(3)):
            $bankList = $conn->prepare("SELECT * FROM bank_accounts ");
            $bankList->execute(array());
            $bankList = $bankList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/settings/bank-accounts"));
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/settings/bank-accounts"));
    endif;
elseif (route(2) == "alert"):
    $titleAdmin = "Bildirimler";
    $access = $user["access"]["alert_settings"];
    if ($access):

        if ($_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET 
    admin_mail=:mail,
    admin_telephone=:telephone,
    alert_type=:alert_type,
    resetpass_sms=:resetsms,
    resetpass_email=:resetmail,
    sms_provider=:sms_provider,
    sms_title=:sms_title,
    sms_user=:sms_user,
    sms_pass=:sms_pass,
    smtp_user=:smtp_user,
    smtp_pass=:smtp_pass,
    smtp_server=:smtp_server,
    smtp_port=:smtp_port,
    smtp_protocol=:smtp_protocol
    WHERE id=:id ");
            $update = $update->execute(array(
                "id" => 1,
                "mail" => $admin_mail,
                "telephone" => $admin_telephone,
                "alert_type" => $alert_type,
                "resetsms" => $resetsms,
                "resetmail" => $resetmail,
                "sms_provider" => $sms_provider,
                "sms_title" => $sms_title,
                "sms_user" => $sms_user,
                "sms_pass" => $sms_pass,
                "smtp_user" => $smtp_user,
                "smtp_pass" => $smtp_pass,
                "smtp_server" => $smtp_server,
                "smtp_port" => $smtp_port,
                "smtp_protocol" => $smtp_protocol
            ));

            if ($update):
                $conn->commit();
                header("Location:" . site_url("admin/settings/alert"));
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = "Transaction successful";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
            endif;
        endif;

        if (route(3) == 'on')
        {
            $allowed = [
                'alert_apibalance',
                'alert_newmanuelservice',
                'alert_newpayment',
                'alert_newbankpayment',
                'alert_failorder',
                'alert_serviceapialert',
                'alert_newticket'
            ];
            $col = route(4);
            if (!in_array($col, $allowed, true)) { http_response_code(400); exit; }
            $val = 2;
            $sql = "UPDATE settings SET {$col} = :val WHERE id = :id";
            $conn->prepare($sql)->execute(['val'=>$val,'id'=>1]);
        }
        elseif (route(3) == 'off')
        {
            $allowed = [
                'alert_apibalance',
                'alert_newmanuelservice',
                'alert_newpayment',
                'alert_newbankpayment',
                'alert_failorder',
                'alert_serviceapialert',
                'alert_newticket'
            ];
            $col = route(4);
            if (!in_array($col, $allowed, true)) { http_response_code(400); exit; }
            $val = 1;
            $sql = "UPDATE settings SET {$col} = :val WHERE id = :id";
            $conn->prepare($sql)->execute(['val'=>$val,'id'=>1]);
        }

    endif;
    if (route(3)):
        header("Location:" . site_url("admin/settings/alert"));
    endif;

elseif (route(2) == "modules"):
    $access = $user["access"]["modules"];
    if ($access):

        if (route(3) == "module_child" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET panel_selling=:panel_selling, panel_price=:panel_price WHERE id=:id ");
            $update = $update->execute(array(
                "panel_selling" => $panel_selling,
                "panel_price" => $panel_price,
                "id" => 1
            ));

            if (isset($panel_selling) && $panel_selling == 2){ 
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 2));

            if ($update):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_balance" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET free_balance=:free, free_amount=:amount WHERE id=:id ");
            $update = $update->execute(array(
                "free" => $free_balance,
                "amount" => $free_amount,
                "id" => 1
            ));

            if (isset($free_balance) && $free_balance == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 3));

            if ($update):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_cache" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET cache=:cache, cache_time=:cache_time WHERE id=:id ");
            $update = $update->execute(array(
                "cache" => $cache,
                "cache_time" => $cache_time,
                "id" => 1
            ));

            if (isset($cache) && $cache == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 6));

            if ($update):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "ref" && $_POST):
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET referral=:referral, ref_bonus=:ref_bonus, ref_max=:ref_max, ref_type=:ref_type WHERE id=:id ");
            $update = $update->execute(array(
                "referral" => $referral,
                "ref_bonus" => $ref_bonus,
                "ref_max" => $ref_max,
                "ref_type" => $ref_type,
                "id" => 1
            ));

            if (isset($referral) && $referral == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 1));

            if ($update):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        endif;

        $enabled_modules = $conn->prepare("SELECT * FROM modules WHERE modules.status=:statu && modules.mod_sec=:mod");
        $enabled_modules->execute(array(
            "statu" => "2",
            "mod" => 1
        ));
        $enabled_modules = $enabled_modules->fetchAll(PDO::FETCH_ASSOC);

        $disabled_modules = $conn->prepare("SELECT * FROM modules WHERE modules.status=:statu && modules.mod_sec=:mod");
        $disabled_modules->execute(array(
            "statu" => "1",
            "mod" => 1
        ));
        $disabled_modules = $disabled_modules->fetchAll(PDO::FETCH_ASSOC);
        sm_log('modules_lists_loaded', ['enabled_count'=>is_array($enabled_modules)?count($enabled_modules):0,'disabled_count'=>is_array($disabled_modules)?count($disabled_modules):0]);

        $id = route(4);

        if ($id):

            if (route(3) == "enable"):
                $status = 2;
            elseif (route(3) == "disable"):
                $status = 1;
            endif;

            if ($id == 2 && $status == 2):
                $update = $conn->prepare("UPDATE settings SET panel_selling=:panel_selling WHERE id=:id ");
                $update = $update->execute(array(
                    "panel_selling" => 2,
                    "id" => 1
                ));
            elseif ($id == 2 && $status == 1):
                $update = $conn->prepare("UPDATE settings SET panel_selling=:panel_selling WHERE id=:id ");
                $update = $update->execute(array(
                    "panel_selling" => 1,
                    "id" => 1
                ));
            elseif ($id == 3 && $status == 2):
                $update = $conn->prepare("UPDATE settings SET free_balance=:free_balance WHERE id=:id ");
                $update = $update->execute(array(
                    "free_balance" => 2,
                    "id" => 1
                ));
            elseif ($id == 3 && $status == 1):
                $update = $conn->prepare("UPDATE settings SET free_balance=:free_balance WHERE id=:id ");
                $update = $update->execute(array(
                    "free_balance" => 1,
                    "id" => 1
                ));
            elseif ($id == 1 && $status == 2):
                $update = $conn->prepare("UPDATE settings SET referral=:referral WHERE id=:id ");
                $update = $update->execute(array(
                    "referral" => 2,
                    "id" => 1
                ));
            elseif ($id == 1 && $status == 1):
                $update = $conn->prepare("UPDATE settings SET referral=:referral WHERE id=:id ");
                $update = $update->execute(array(
                    "referral" => 1,
                    "id" => 1
                ));
            elseif ($id == 6 && $status == 2):
                $update = $conn->prepare("UPDATE settings SET cache=:cache WHERE id=:id ");
                $update = $update->execute(array(
                    "cache" => 2,
                    "id" => 1
                ));
            elseif ($id == 6 && $status == 1):
                $update = $conn->prepare("UPDATE settings SET cache=:cache WHERE id=:id ");
                $update = $update->execute(array(
                    "cache" => 1,
                    "id" => 1
                ));
            elseif ($id == 5 && $status == 2):
                $update = $conn->prepare("UPDATE settings SET guard_system_status=:guard_system_status WHERE id=:id ");
                $update = $update->execute(array(
                    "guard_system_status" => 2,
                    "id" => 1
                ));
            elseif ($id == 5 && $status == 1):
                $update = $conn->prepare("UPDATE settings SET guard_system_status=:guard_system_status WHERE id=:id ");
                $update = $update->execute(array(
                    "guard_system_status" => 1,
                    "id" => 1
                ));
            endif;

            $update = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id");
            $update = $update->execute(array(
                "id" => $id,
                "status" => $status
            ));

        endif;
    endif;
    if (route(3)):
        sm_log('redirect', ['to'=>'admin/settings/modules']);
        header("Location:" . site_url("admin/settings/modules"));
    endif;

elseif (route(2) == "integrations"):
    $access = $user["access"]["modules"];
    if ($access):

        if ($_POST) {
            if (!isset($_POST["csrf_token"]) || $_POST["csrf_token"] != $_SESSION["csrf_token"]) {
                $error = 1;
                $errorText = "CSRF token mismatch.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => "", "time" => 1]);
                exit();
            }
        }

        if (route(3) == "edit" && $_POST):
            $id = route(4);
            // Handle WhatsApp button (id 29), Facebook chat (id 32), and Telegram button (id 33)
            if ((int)$id === 29 || (int)$id === 32 || (int)$id === 33) {

                // Determine which service this is
                $isTelegram = (int)$id === 33;
                $isFacebook = (int)$id === 32;
                $isWhatsApp = (int)$id === 29;

                // Gather and normalize inputs based on integration type
                if ($isTelegram) {
                    $username      = isset($_POST['tg_username']) ? trim($_POST['tg_username']) : '';
                    $dest_type     = isset($_POST['tg_dest_type']) ? $_POST['tg_dest_type'] : 'user';
                    $position      = isset($_POST['tg_position']) ? $_POST['tg_position'] : 'right';
                    $start_payload = isset($_POST['tg_start_payload']) ? trim($_POST['tg_start_payload']) : '';
                    $label         = isset($_POST['tg_label']) ? $_POST['tg_label'] : 'Telegram';
                    $icon_only     = !empty($_POST['tg_icon_only']) ? '1' : '0';
                    $size          = isset($_POST['tg_size']) ? $_POST['tg_size'] : 'md';
                    $show_mobile   = isset($_POST['tg_show_mobile']) ? $_POST['tg_show_mobile'] : '1';
                    $theme_color   = isset($_POST['tg_theme_color']) ? $_POST['tg_theme_color'] : '#0088cc'; // default brand color
                    $offset_x      = isset($_POST['tg_offset_x']) ? (int)$_POST['tg_offset_x'] : 16;
                    $offset_y      = isset($_POST['tg_offset_y']) ? (int)$_POST['tg_offset_y'] : 16;
                    $aria_label    = isset($_POST['tg_aria_label']) ? trim($_POST['tg_aria_label']) : 'Chat on Telegram';
                } elseif ($isFacebook) {
                    $username    = isset($_POST['fb_page']) ? trim($_POST['fb_page']) : '';
                    $position    = isset($_POST['fb_position']) ? $_POST['fb_position'] : 'right';
                    $label       = isset($_POST['fb_label']) ? $_POST['fb_label'] : 'Messenger';
                    $show_mobile = isset($_POST['fb_show_mobile']) ? $_POST['fb_show_mobile'] : '1';
                    $theme_color = isset($_POST['fb_theme_color']) ? $_POST['fb_theme_color'] : '#1877f2';

                    // NEW: extra controls
                    $size        = isset($_POST['fb_size']) ? $_POST['fb_size'] : 'md';
                    $icon_only   = !empty($_POST['fb_icon_only']) ? '1' : '0';
                    $offset_x    = isset($_POST['fb_offset_x']) ? (int)$_POST['fb_offset_x'] : 16;
                    $offset_y    = isset($_POST['fb_offset_y']) ? (int)$_POST['fb_offset_y'] : 16;
                    $aria_label  = isset($_POST['fb_aria_label']) ? $_POST['fb_aria_label'] : 'Messenger';
                    $ref_param   = isset($_POST['fb_ref']) ? trim($_POST['fb_ref']) : '';
                    $greeting    = isset($_POST['fb_greeting']) ? trim($_POST['fb_greeting']) : '';
                } else {
                    $username = isset($_POST['wa_phone']) ? trim($_POST['wa_phone']) : '';
                    $position = isset($_POST['wa_position']) ? $_POST['wa_position'] : 'right';
                    $message = isset($_POST['wa_message']) ? trim($_POST['wa_message']) : '';
                    $label = isset($_POST['wa_label']) ? $_POST['wa_label'] : 'WhatsApp';
                    $show_mobile = isset($_POST['wa_show_mobile']) ? $_POST['wa_show_mobile'] : '1';
                }
                // Provide safe defaults for non-Telegram integrations used in CSS generation
                if (!$isTelegram) {
                    if (!isset($size) || $size === '') { $size = 'md'; }
                    if (!isset($offset_x) || $offset_x === '') { $offset_x = 16; }
                    if (!isset($offset_y) || $offset_y === '') { $offset_y = 16; }
                }
                $visibility = (int)($_POST['visibility'] ?? 1);

                // Normalize username/link to proper URL format
                $href = '';
                if ($username !== '') {
                    if (preg_match('~^https?://~i', $username)) {
                        $href = $username;
                    } else {
                        // Clean username (remove @ if present)
                        $clean_username = ltrim(trim($username), '@');
                        if ($clean_username !== '') {
                            if ($isTelegram) {
                                $href = 'https://t.me/' . $clean_username;
                            } elseif ($isFacebook) {
                                $href = 'https://m.me/' . $clean_username;
                            } else {
                                $href = 'https://wa.me/' . preg_replace('/[^0-9]/', '', $username);
                            }
                        }
                    }
                }

                // Add message parameter if provided (only for WhatsApp, not Telegram or Facebook)
                if (!$isTelegram && !$isFacebook && isset($message) && $message !== '' && $href !== '') {
                    $separator = strpos($href, '?') === false ? '?' : '&';
                    $href .= $separator . 'text=' . rawurlencode($message);
                }

                // Add ref parameter for Facebook if provided
                if ($isFacebook && $href !== '' && isset($ref_param) && $ref_param !== '') {
                    $separator = strpos($href, '?') === false ? '?' : '&';
                    $href .= $separator . 'ref=' . rawurlencode($ref_param);
                }

                // Guard against accidental deactivation: require a valid target for handled integrations
                if (($isFacebook || $isTelegram || $isWhatsApp) && $href === '') {
                    $error = 1;
                    $errorText = 'Please provide a valid destination (Facebook page/URL, Telegram username/link, or WhatsApp phone/link).';
                    $icon = 'error';
                    echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "time" => 1]);
                    exit();
                }

                // Build enhanced floating button code
                $code = '';
                if ($href !== '') {
                    // Set colors and variables based on service
                    if ($isTelegram) {
                        $primaryColor = '#0088cc';
                        $secondaryColor = '#1da1f2';
                        $shadowColor = 'rgba(0,136,204,.55)';
                        $serviceName = 'telegram';
                        $iconPath = defined('PATH') ? (PATH . '/img/integrations/telegram.svg') : __DIR__ . '/../../public/img/integrations/telegram.svg';
                    } elseif ($isFacebook) {
                        $primaryColor = '#1877f2';
                        $secondaryColor = '#4267B2';
                        $shadowColor = 'rgba(24,119,242,.55)';
                        $serviceName = 'facebook';
                        $iconPath = defined('PATH') ? (PATH . '/img/integrations/facebook-chat.svg') : __DIR__ . '/../../public/img/integrations/facebook-chat.svg';
                    } else {
                        $primaryColor = '#25D366';
                        $secondaryColor = '#128C7E';
                        $shadowColor = 'rgba(37,211,102,.55)';
                        $serviceName = 'whatsapp';
                        $iconPath = defined('PATH') ? (PATH . '/img/integrations/whatsapp.svg') : __DIR__ . '/../../public/img/integrations/whatsapp.svg';
                    }

                    // Size presets
                    $sizeCss = [
                        'sm' => ['pad'=>'10px 12px','minh'=>'40px','icon'=>'22px','gap'=>'10px','text'=>'14px'],
                        'md' => ['pad'=>'14px 18px','minh'=>'48px','icon'=>'26px','gap'=>'12px','text'=>'15px'],
                        'lg' => ['pad'=>'16px 22px','minh'=>'54px','icon'=>'30px','gap'=>'14px','text'=>'16px'],
                    ];
                    $S = $sizeCss[$size] ?? $sizeCss['md'];

                    // Side and offsets (safe-area aware)
                    $sideCSS = ($position === 'left')
                        ? "left: calc({$offset_x}px + env(safe-area-inset-left)); right:auto;"
                        : "right: calc({$offset_x}px + env(safe-area-inset-right)); left:auto;";

                    // Mobile hide rule
                    $mobileCSS = ($show_mobile === '0')
                        ? '@media (max-width:768px){[data-integration="' . $serviceName . '"].wa-fab{display:none !important;}}'
                        : '';

                    // Icon-only rule
                    $iconOnlyCSS = ($icon_only === '1')
                        ? '[data-integration="' . $serviceName . '"].wa-fab .wa-label{ display:none; }'
                        : '';

                    // Build CSS
                    $code  = '<style>
:root{--primary:' . htmlspecialchars($primaryColor, ENT_QUOTES, 'UTF-8') . ';--secondary:' . $secondaryColor . ';--shadow:' . $shadowColor . ';}
[data-integration="' . $serviceName . '"].wa-fab{
  position:fixed; ' . $sideCSS . ' bottom:calc(' . (int)$offset_y . 'px + env(safe-area-inset-bottom));
  z-index:2147483000;
  display:inline-flex; align-items:center; gap:12px;
  padding:14px 18px; min-height:48px; border-radius:999px;
  text-decoration:none; color:#fff;
  background:linear-gradient(135deg,var(--primary) 0%,var(--secondary) 100%);
  border:1px solid rgba(255,255,255,.35);
  box-shadow:0 10px 30px var(--shadow);
  backdrop-filter:saturate(1.2) blur(1px);
  transform:translateZ(0);
  will-change:transform, box-shadow;
  font:600 15px/1.1 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
  letter-spacing:.2px;
  -webkit-tap-highlight-color:transparent;
  animation:wa-pop .45s cubic-bezier(.2,.9,.2,1.2) both, wa-pulse 2.2s ease-in-out infinite;
}
[data-integration="' . $serviceName . '"].wa-fab:hover{
  transform:translateY(-4px);
  box-shadow:0 16px 40px var(--shadow);
}
[data-integration="' . $serviceName . '"].wa-fab:active{
  transform:translateY(-1px) scale(.99);
}
[data-integration="' . $serviceName . '"].wa-fab:focus-visible{
  outline:none;
  box-shadow:0 0 0 3px rgba(255,255,255,.6), 0 0 0 6px ' . $shadowColor . ', 0 16px 40px var(--shadow);
}

/* Subtle attention ring & highlight */
[data-integration="' . $serviceName . '"].wa-fab::before,
[data-integration="' . $serviceName . '"].wa-fab::after{
  content:""; position:absolute; inset:-6px; border-radius:inherit; pointer-events:none;
}
[data-integration="' . $serviceName . '"].wa-fab::before{
  box-shadow:0 0 0 0 ' . str_replace('.55', '.45', $shadowColor) . ';
  animation:wa-ring 2.2s ease-out infinite;
}
[data-integration="' . $serviceName . '"].wa-fab::after{
  background:radial-gradient(40% 50% at 30% 30%, rgba(255,255,255,.35), transparent 60%);
  opacity:.55; mix-blend-mode:soft-light; filter:blur(.5px);
}

[data-integration="' . $serviceName . '"].wa-fab svg{
  width:26px; height:26px; flex:0 0 26px; display:block; fill:#fff;
  filter:drop-shadow(0 1px 0 rgba(0,0,0,.2));
}
[data-integration="' . $serviceName . '"].wa-fab .wa-label{
  font-size:15px; white-space:nowrap; text-shadow:0 1px 2px rgba(0,0,0,.25);
}

/* Compact on small screens (keep it noticeable but less obtrusive) */
@media (max-width:520px){
  [data-integration="' . $serviceName . '"].wa-fab{ padding:12px 14px; gap:10px; min-height:44px; }
  [data-integration="' . $serviceName . '"].wa-fab .wa-label{ display:none; }
}

/* Don\'t show on print */
@media print{ [data-integration="' . $serviceName . '"].wa-fab{ display:none !important; } }

/* Respect reduced motion */
@media (prefers-reduced-motion:reduce){
  [data-integration="' . $serviceName . '"].wa-fab{ animation:none !important; }
  [data-integration="' . $serviceName . '"].wa-fab::before{ animation:none !important; }
}

/* Animations */
@keyframes wa-pop{0%{opacity:0; transform:translateY(10px) scale(.9);} 100%{opacity:1; transform:translateY(0) scale(1);}}
@keyframes wa-pulse{0%,100%{box-shadow:0 10px 30px var(--shadow);} 50%{box-shadow:0 18px 48px var(--shadow);}}
@keyframes wa-ring{0%{box-shadow:0 0 0 0 ' . str_replace('.55', '.45', $shadowColor) . ';} 100%{box-shadow:0 0 0 16px rgba(' . str_replace(['rgba(', ',', '.55)'], ['', '', '0)'], $shadowColor) . ';}}
' . $mobileCSS . '
' . $iconOnlyCSS . '
</style>';

                    // Build the button HTML with appropriate icon
                    $code .= '<a class="wa-fab" data-integration="' . $serviceName . '" data-position="' . htmlspecialchars($position, ENT_QUOTES, 'UTF-8') . '" data-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" data-username="' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '" data-show-mobile="' . htmlspecialchars($show_mobile, ENT_QUOTES, 'UTF-8') . '"';

                    // Include common sizing and offsets for Telegram/Facebook
                    if ($isTelegram || $isFacebook) {
                        $code .= ' data-size="' . htmlspecialchars($size, ENT_QUOTES, 'UTF-8') . '" data-icon-only="' . htmlspecialchars($icon_only, ENT_QUOTES, 'UTF-8') . '" data-offset-x="' . (int)$offset_x . '" data-offset-y="' . (int)$offset_y . '" data-aria-label="' . htmlspecialchars($aria_label, ENT_QUOTES, 'UTF-8') . '"';
                    }
                    // Service-specific
                    if ($isFacebook) {
                        $code .= ' data-theme-color="' . htmlspecialchars($theme_color, ENT_QUOTES, 'UTF-8') . '" data-ref="' . htmlspecialchars($ref_param, ENT_QUOTES, 'UTF-8') . '" data-greeting="' . htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if ($isWhatsApp) {
                        $code .= ' data-phone="' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '"';
                    }

                    $code .= ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">';

                    // Check if the icon file exists and include it
                    if (file_exists($iconPath)) {
                        $code .= file_get_contents($iconPath);
                    } else {
                        // Fallback to a simple text if icon doesn't exist
                        $code .= '<svg width="26" height="26" viewBox="0 0 26 26" fill="white"><circle cx="13" cy="13" r="12"/></svg>';
                    }

                    $code .= '<span class="wa-label">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span></a>';
                }
            } elseif (in_array((int)$id, [1,2,3,4,5,6,7,8,9,10,11,12,30,31], true)) {
                $iid = (int)$id;
                $visibility = (int)($_POST['visibility'] ?? 1);
                $code = '';
                $config = [];
                $service = [
                    1 => 'beamer',
                    2 => 'getsitecontrol',
                    3 => 'ga4',
                    4 => 'gtm',
                    5 => 'jivochat',
                    6 => 'onesignal',
                    7 => 'pushalert',
                    8 => 'smartsupp',
                    9 => 'tawkto',
                    10 => 'tidio',
                    11 => 'zendesk',
                    12 => 'getbutton',
                    30 => 'announcekit',
                    31 => 'crisp'
                ][$iid];

                // Build per integration
                if ($iid === 1) { // Beamer
                    $pid = trim($_POST['beamer_product_id'] ?? '');
                    if ($pid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"Beamer Product ID is required.","time"=>1]); exit(); }
                    $code = '<script>window.beamer_config = { product_id: "' . htmlspecialchars($pid, ENT_QUOTES, 'UTF-8') . '" };</script>'
                          . '<script src="https://app.getbeamer.com/js/beamer-embed.js" defer></script>';
                    $config = ['service'=>'beamer','beamer_product_id'=>$pid];
                } elseif ($iid === 2) { // Getsitecontrol
                    $code = trim($_POST['code'] ?? '');
                    // Robust normalization: accept raw code snippet or just a widget key
                    if ($code !== '') {
                        // If only a short key was pasted (e.g., d4exmxgw), build the script tag
                        if (preg_match('~^[A-Za-z0-9_-]{6,}$~', $code) && stripos($code, '<script') === false) {
                            $safeKey = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
                            $code = '<script type="text/javascript" async src="https://l.getsitecontrol.com/' . $safeKey . '.js"></script>';
                        }
                        // Convert protocol-relative getsitectrl URL to https
                        $code = preg_replace('~src=(["\'])(//l\.getsitecontrol\.com/[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    // Store minimal config descriptor
                    $config = ['service'=>'getsitecontrol'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 3) { // GA4
                    $mid = trim($_POST['ga_measurement_id'] ?? '');
                    $anon = !empty($_POST['ga_anonymize_ip']) ? 'true' : 'false';
                    if ($mid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"GA4 Measurement ID is required.","time"=>1]); exit(); }
                    $code = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . htmlspecialchars($mid, ENT_QUOTES, 'UTF-8') . '"></script>'
                          . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js", new Date());gtag("config","' . htmlspecialchars($mid, ENT_QUOTES, 'UTF-8') . '",{"anonymize_ip":' . $anon . '});</script>';
                    $config = ['service'=>'ga4','ga_measurement_id'=>$mid,'ga_anonymize_ip'=> $anon === 'true' ? '1' : '0'];
                } elseif ($iid === 4) { // GTM
                    $cid = trim($_POST['gtm_container_id'] ?? '');
                    if ($cid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"GTM Container ID is required.","time"=>1]); exit(); }
                    $code = '<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer","' . htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') . '");</script>'
                          . '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
                    $config = ['service'=>'gtm','gtm_container_id'=>$cid];
                } elseif ($iid === 5) { // JivoChat
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'jivochat'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 6) { // OneSignal
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'onesignal'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 7) { // PushAlert
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'pushalert'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 8) { // Smartsupp
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'smartsupp'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 9) { // Tawk.to
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'tawkto'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 10) { // Tidio
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'tidio'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 11) { // Zendesk
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'zendesk'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 12) { // GetButton send button
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'getbutton'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 30) { // AnnounceKit
                    $rawCode = isset($_POST['code']) ? trim($_POST['code']) : '';
                    if ($rawCode !== '') {
                        $code = $rawCode;
                        $config = ['service' => 'announcekit'];
                    } else {
                        // Kept for backward compatibility, but modal doesn't have URL field now
                        $wurl = trim($_POST['announcekit_widget'] ?? '');
                        if ($wurl !== '') {
                             $code = '<script src="' . htmlspecialchars($wurl, ENT_QUOTES, 'UTF-8') . '" async></script>';
                             $config = ['service' => 'announcekit', 'announcekit_widget' => $wurl];
                        } else {
                            $code = '';
                            $config = ['service' => 'announcekit'];
                        }
                    }
                } elseif ($iid === 31) { // Crisp
                    $wid = trim($_POST['crisp_website_id'] ?? '');
                    $pos = in_array($_POST['crisp_position'] ?? '', ['left','right'], true) ? $_POST['crisp_position'] : 'right';
                    if ($wid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"Crisp Website ID is required.","time"=>1]); exit(); }
                    $code = '<script type="text/javascript">window.$crisp=[];window.CRISP_WEBSITE_ID="' . htmlspecialchars($wid, ENT_QUOTES, 'UTF-8') . '";(function(){d=document;s=d.createElement("script");s.src="https://client.crisp.chat/l.js";s.async=1;d.getElementsByTagName("head")[0].appendChild(s);})();</script>';
                    if ($pos === 'left') {
                        $code .= '<script>window.addEventListener("DOMContentLoaded",function(){$crisp.push(["config","position:reverse",true])});</script>';
                    }
                    $config = ['service'=>'crisp','crisp_website_id'=>$wid, 'position'=>$pos];
                }

                $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            } else {
                $code = $_POST['code'];
                $visibility = (int)$_POST['visibility'];
            }

            if (!in_array((int)$visibility, [1, 2, 3], true)) {
                $visibility = 1;
            }

            // Build config JSON for no-code editing
            if ((int)$id === 29 || (int)$id === 32 || (int)$id === 33) {
                if ($isFacebook) {
                $config = [
                        'service'     => 'facebook',
                        'username'    => $username,
                        'position'    => $position,
                        'label'       => $label,
                    'show_mobile' => $show_mobile,
                        'theme_color' => $theme_color,
                        'size'        => $size,
                        'icon_only'   => $icon_only,
                        'offset_x'    => (string)(int)$offset_x,
                        'offset_y'    => (string)(int)$offset_y,
                        'aria_label'  => $aria_label,
                        'ref'         => $ref_param,
                        'greeting'    => $greeting,
                    ];
                } elseif ($isTelegram) {
                    // Keep existing minimal Telegram config
                    $config = [
                        'service'     => 'telegram',
                        'username'    => $username,
                        'position'    => $position,
                        'label'       => $label,
                        'show_mobile' => $show_mobile,
                    ];
                } else {
                    // WhatsApp config with message
                    $config = [
                        'service'     => 'whatsapp',
                        'username'    => $username,
                        'position'    => $position,
                        'label'       => $label,
                        'show_mobile' => $show_mobile,
                        'message'     => $message,
                    ];
                }
                $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            } elseif (in_array((int)$id, [1,2,3,4,5,6,7,8,9,10,11,12,31], true)) { // Removed 30 from here
                // $configJson already set in branch
                $configJson = isset($configJson) ? $configJson : null;
            } else {
                $configJson = null;
            }

            // Persist (with graceful fallback if "config" column doesn't exist)
            $conn->beginTransaction();
            try {
                if ($configJson !== null) {
                    $update = $conn->prepare("UPDATE integrations SET code=:code, visibility=:visibility, config=:config WHERE id=:id ");
                    $ok = $update->execute([
                        "code" => $code,
                        "visibility" => $visibility,
                        "config" => $configJson,
                        "id" => $id
                    ]);
                } else {
                    $update = $conn->prepare("UPDATE integrations SET code=:code, visibility=:visibility WHERE id=:id ");
                    $ok = $update->execute([
                        "code" => $code,
                        "visibility" => $visibility,
                        "id" => $id
                    ]);
                }
            } catch (Exception $e) {
                // Column may not exist; fallback to updating without config
                $update = $conn->prepare("UPDATE integrations SET code=:code, visibility=:visibility WHERE id=:id ");
                $ok = $update->execute([
                    "code" => $code,
                    "visibility" => $visibility,
                    "id" => $id
                ]);
            }

            // Always set status based on whether code is present
            $setStatus = $conn->prepare("UPDATE integrations SET status=:status WHERE id=:id");
            $setStatus->execute([
                "status" => (trim($code) === "" ? 1 : 2),
                "id" => $id
            ]);

            if ($ok):
                $conn->commit();
                $referrer = site_url("admin/settings/integrations");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        endif;

        if (route(3) == "seo" && $_POST):
            if (!isset($_POST["csrf_token"]) || $_POST["csrf_token"] != $_SESSION["csrf_token"]) {
                
                $error = 1;
                $errorText = "CSRF token is invalid.";
                $icon = "error";
                echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon]);
                exit();
            }

            
            $title = $_POST['title'] ?? '';
            $keywords = $_POST['keywords'] ?? '';
            $description = $_POST['description'] ?? '';
            $canonical_url = $_POST['canonical_url'] ?? '';
            $robots_meta = $_POST['robots_meta'] ?? 'index,follow';
            $head_extra = $_POST['head_extra'] ?? '';
            $foot_extra = $_POST['foot_extra'] ?? '';

            if (!in_array($robots_meta, ['index,follow','noindex,nofollow'], true)) {
                $robots_meta = 'index,follow';
            }

            $conn->beginTransaction();
            $update = $conn->prepare(
                "UPDATE settings SET site_title=:title, site_keywords=:keywords, site_description=:description, canonical_url=:canonical_url, robots_meta=:robots_meta, custom_header=:head_extra, custom_footer=:foot_extra WHERE id=:id "
            );
            $ok = $update->execute([
                "title" => $title,
                "keywords" => $keywords,
                "description" => $description,
                "canonical_url" => $canonical_url,
                "robots_meta" => $robots_meta,
                "head_extra" => $head_extra,
                "foot_extra" => $foot_extra,
                "id" => 1
            ]);

            if ($ok):
                $conn->commit();
                
                $referrer = site_url("admin/settings/integrations");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        endif;

        if (route(3) == "google" && $_POST):
            $key = $_POST['key'];
            $gsecret = $_POST['gsecret'];

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET recaptcha_key=:key, recaptcha_secret=:secret WHERE id=:id ");
            $update = $update->execute(array(
                "key" => $key,
                "secret" => $gsecret,
                "id" => 1
            ));

            if ($update):
                $conn->commit();
                $referrer = site_url("admin/settings/integrations");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;
            echo json_encode(["t" => "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        endif;
        $active = $conn->prepare("SELECT * FROM integrations WHERE status=:status");
        $active->execute(array(
            "status" => "2"
        ));
        $active = $active->fetchAll(PDO::FETCH_ASSOC);

        $other = $conn->prepare("SELECT * FROM integrations WHERE status=:status");
        $other->execute(array(
            "status" => "1"
        ));
        $other = $other->fetchAll(PDO::FETCH_ASSOC);
        if (empty($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }

        if (route(3) == "enabled")
        {
            $update = $conn->prepare("UPDATE integrations SET status=:status WHERE id=:id ");
            $update = $update->execute(array(
                "status" => 2,
                "id" => route(4)
            ));
            header("Location:" . site_url("admin/settings/integrations"));
            exit;
        }

        if (route(3) == "disabled")
        {
            $update = $conn->prepare("UPDATE integrations SET status=:status WHERE id=:id ");
            $update = $update->execute(array(
                "status" => 1,
                "id" => route(4)
            ));
            header("Location:" . site_url("admin/settings/integrations"));
            exit;
        }

    endif;
    //  if( route(3) ): header("Location:".site_url("admin/settings/integrations")); endif;
    

    elseif (route(2) == "subject"):

        $access = $user["access"]["subject"];
        if ($access):

            if (route(3) == "edit"):
                if ($_POST):
                    $id = route(4);
                    foreach ($_POST as $key => $value)
                    {
                        $$key = $value;
                    }

                    if (empty($subject)):
                        $error = 1;
                        $errorText = "Please write a title.";
                        $icon = "error";
                    else:
                        // Defaults for new fields
                        $is_active = isset($is_active) ? (int)$is_active : 1;
                        $auto_reply = isset($_POST['auto_reply']) ? '1' : '0';
                        // Support multiple auto-reply messages: accept array or string
                        $content_prepared = '';
                        if (isset($_POST['content'])) {
                            if (is_array($_POST['content'])) {
                                $msgs = array_values(array_filter(array_map('trim', $_POST['content']), function($v){ return $v !== ''; }));
                                $content_prepared = json_encode($msgs, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                            } else {
                                $content_prepared = trim((string)$_POST['content']);
                            }
                        }

                        $update = $conn->prepare("UPDATE ticket_subjects SET subject=:subject, content=:content, auto_reply=:auto_reply, is_active=:is_active WHERE subject_id=:id ");
                        $result = $update->execute(array(
                            "id" => $id,
                            "subject" => $subject,
                            "content" => $content_prepared,
                            "auto_reply" => $auto_reply,
                            "is_active" => $is_active
                        ));
                        if ($result):
                            $success = 1;
                            $successText = "Transaction successful";
                        else:
                            $error = 1;
                            $errorText = "Operation failed";
                        endif;
                    endif;
                endif;
                $post = $conn->prepare("SELECT * FROM ticket_subjects WHERE subject_id=:id");
                $post->execute(array(
                    "id" => route(4)
                ));
                $post = $post->fetch(PDO::FETCH_ASSOC);
                if (!$post):
                    header("Location:" . site_url("admin/settings/subject"));
                endif;

            elseif (route(3) == "save_order" && $_SERVER['REQUEST_METHOD'] === 'POST'):
                header('Content-Type: application/json');
                $order = isset($_POST['order']) ? $_POST['order'] : [];
                if (!is_array($order)) {
                    $decoded = json_decode((string)$order, true);
                    if (is_array($decoded)) { $order = $decoded; }
                }
                if (!is_array($order) || empty($order)) {
                    echo json_encode(['success' => false, 'message' => 'Invalid order data']);
                    exit();
                }
                try {
                    $conn->beginTransaction();
                    foreach ($order as $position => $subjectId) {
                        $position = $position + 1; // Start at 1
                        $update = $conn->prepare("UPDATE ticket_subjects SET sort_order = :position WHERE subject_id = :id");
                        $update->execute(['position' => $position, 'id' => $subjectId]);
                    }
                    $conn->commit();
                    echo json_encode(['success' => true, 'message' => 'Order saved successfully']);
                } catch (Exception $e) {
                    if ($conn->inTransaction()) { $conn->rollBack(); }
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
                }
                exit();

            elseif (!route(3)):

                if ($_POST):

                    foreach ($_POST as $key => $value)
                    {
                        $$key = $value;
                    }

                    if (empty($subject)):
                        $error = 1;
                        $errorText = "Please write a title.";
                        $icon = "error";
                    else:

                        // Defaults for new fields
                        $is_active = isset($is_active) ? (int)$is_active : 1;
                        $auto_reply = isset($_POST['auto_reply']) ? '1' : '0';
                        // Support multiple auto-reply messages on insert
                        $content_prepared = '';
                        if (isset($_POST['content'])) {
                            if (is_array($_POST['content'])) {
                                $msgs = array_values(array_filter(array_map('trim', $_POST['content']), function($v){ return $v !== ''; }));
                                $content_prepared = json_encode($msgs, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                            } else {
                                $content_prepared = trim((string)$_POST['content']);
                            }
                        }
                        // Determine next sort order
                        $maxStmt = $conn->prepare("SELECT COALESCE(MAX(sort_order),0) AS max_order FROM ticket_subjects");
                        $maxStmt->execute();
                        $maxRow = $maxStmt->fetch(PDO::FETCH_ASSOC);
                        $newOrder = isset($maxRow['max_order']) ? ((int)$maxRow['max_order'] + 1) : 1;

                        $insert = $conn->prepare("INSERT INTO ticket_subjects SET subject=:subject, content=:content, auto_reply=:auto_reply, is_active=:is_active, sort_order=:sort_order");

                        $insert = $insert->execute(array(
                            "subject" => $subject,
                            "content" => $content_prepared,
                            "auto_reply" => $auto_reply,
                            "is_active" => $is_active,
                            "sort_order" => $newOrder
                        ));

                        if ($insert):
                            $success = 1;
                            $successText = "Transaction successful";
                            $referrer = site_url("admin/settings/subject");
                        else:
                            $error = 1;
                            $errorText = "Operation failed";
                        endif;
                    endif;
                endif;

                $subjectList = $conn->prepare("SELECT * FROM ticket_subjects ORDER BY sort_order ASC, subject_id DESC ");
                $subjectList->execute(array());
                $subjectList = $subjectList->fetchAll(PDO::FETCH_ASSOC);

            elseif (route(3) == "delete"):
                $id = route(4);
                if (!countRow(["table" => "ticket_subjects", "where" => ["subject_id" => $id]])):
                    $error = 1;
                    $icon = "error";
                    $errorText = "Please select a valid subject";
                else:
                    $delete = $conn->prepare("DELETE FROM ticket_subjects WHERE subject_id=:id ");
                    $ok = $delete->execute(array(
                        "id" => $id
                    ));

                    if ($ok):
                        $error = 1;
                        $icon = "success";
                        $errorText = "Transaction successful";
                        $referrer = site_url("admin/settings/subject");
                    else:
                        $error = 1;
                        $icon = "error";
                        $errorText = "Operation failed";
                    endif;
                endif;
                header("Location:" . site_url("admin/settings/subject"));
                exit();
            else:
                header("Location:" . site_url("admin/settings/subject"));
            endif;
        endif;
        if (route(5)):
            header("Location:" . site_url("admin/settings/subject"));
        endif;

    endif;
    
    require admin_view('settings');
    
