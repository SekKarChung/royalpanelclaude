<?php

$smmapi = new SMMApi();
    $provider = $_POST["provider"];

    if ($provider == 0) {
        // Local/Manual Services
        $services = $conn->query("SELECT * FROM services WHERE service_api = 0 ORDER BY service_id DESC")->fetchAll(PDO::FETCH_ASSOC);
        
        if ($services) {
             echo "<div class=\"service-mode__block\">\r\n\r\n          <div class=\"form-group\">\r\n\r\n          <label>Target Service ID <span class=\"required\">*</span></label>\r\n\r\n            <select class=\"form-control\" name=\"service\" id=\"localServiceSelect\">";
             echo "<option value=\"\">Select a local service...</option>";
             foreach ($services as $service) {
                 // For local services, rate is price per 1000
                 $rate = $service['service_price'];
                 $min = $service['service_min'];
                 $max = $service['service_max'];
                 $refillVal = (!in_array((int)$service['refill_type'], [0,1])) ? '1' : '0';
                 $cancelVal = (!in_array((int)$service['cancel_type'], [0,1])) ? '1' : '0';
                 
                 echo "<option value=\"" . htmlspecialchars($service['service_id']) . "\""
                    . " data-rate=\"" . htmlspecialchars($rate) . "\""
                    . " data-min=\"" . htmlspecialchars($min) . "\""
                    . " data-max=\"" . htmlspecialchars($max) . "\""
                    . " data-currency=\"\"" // Local currency is site currency
                    . " data-refill=\"" . $refillVal . "\""
                    . " data-cancel=\"" . $cancelVal . "\">"
                    . "ID: " . htmlspecialchars($service['service_id']) . " - " . htmlspecialchars($service['service_name']) . " - " . htmlspecialchars($rate)
                    . "</option>";
             }
             echo "</select>\r\n<small class=\"text-muted\">Select the local service that will be used to fulfill orders.</small>\r\n          </div>\r\n\r\n        </div>";
        } else {
             echo "<div class=\"alert alert-warning\">No local services found. Please create a manual service first.</div>";
        }
        unset($_SESSION["data"]);
        exit;
    }

    $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id");
    $api->execute(["id" => $provider]);
    $api = $api->fetch(PDO::FETCH_ASSOC);
    if ($api["api_type"] == 3) {
    echo "<div class=\"service-mode__block\">\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>Service</label>\r\n\r\n            <input class=\"form-control\" name=\"service\" placeholder=\"Enter Service ID\">\r\n\r\n          </div>\r\n\r\n        </div>";
    } else {
        if ($api["api_type"] == 1) {
            // call provider API and defensively handle errors or empty responses
            $providerServices = null;
            $providerError = '';
            try {
                $providerServices = $smmapi->action(['key' => $api["api_key"], 'action' => 'services'], $api["api_url"]);
            } catch (Exception $e) {
                $providerError = $e->getMessage();
            }

            // If API returned an error message as string/array/object, try to extract it
            if (!$providerError) {
                if (is_string($providerServices) && trim($providerServices) !== '') {
                    $providerError = $providerServices;
                } elseif (is_array($providerServices) && isset($providerServices['error'])) {
                    $providerError = $providerServices['error'];
                } elseif (is_object($providerServices) && (isset($providerServices->error) || isset($providerServices->message))) {
                    $providerError = isset($providerServices->error) ? $providerServices->error : $providerServices->message;
                }
            }

            // Categorize error types for better user messaging
            $errorType = '';
            if ($providerError) {
                $errorLower = strtolower($providerError);
                if (strpos($errorLower, 'invalid') !== false || strpos($errorLower, 'unauthorized') !== false ||
                    strpos($errorLower, 'key') !== false || strpos($errorLower, 'auth') !== false) {
                    $errorType = 'invalid_key';
                } elseif (strpos($errorLower, 'timeout') !== false || strpos($errorLower, 'connection') !== false ||
                         strpos($errorLower, 'network') !== false) {
                    $errorType = 'network';
                } else {
                    $errorType = 'api_error';
                }
            }

            // Get provider currency from balance endpoint
            $providerCurrency = '';
            if (!$providerError) {
                try {
                    $balanceInfo = $smmapi->action(['key' => $api["api_key"], 'action' => 'balance'], $api["api_url"]);
                    if (is_object($balanceInfo) && !empty($balanceInfo->currency)) {
                        $providerCurrency = $balanceInfo->currency;
                    }
                } catch (Exception $e) {
                    // Could log this, but for now we'll just proceed without currency.
                }
            }

            // Build HTML: if services is iterable and non-empty, render select, otherwise show friendly alert
            if (!$providerError && !empty($providerServices) && (is_array($providerServices) || is_object($providerServices))) {
                // DEBUG LOGGING
                $logData = [];
                foreach($providerServices as $svc) {
                    $logData[] = [
                        'service' => $svc->service ?? '',
                        'name' => $svc->name ?? '',
                        'type' => $svc->type ?? 'missing'
                    ];
                }
                // Assuming debug_subscription_log is available via services.php include scope, 
                // but this is an ajax handler usually included separately.
                // We'll use file_put_contents directly here to match the requested log file.
                $logFile = 'debug_Subscription.log';
                $entry = date('Y-m-d H:i:s') . " - [PROVIDERS_LIST] API Response Services Types:\n" . print_r($logData, true) . "\n--------------------------------------------------\n";
                file_put_contents($logFile, $entry, FILE_APPEND);

                echo "<div class=\"service-mode__block\">\r\n\r\n          <div class=\"form-group\">\r\n\r\n          <label>Service</label>\r\n\r\n            <select class=\"form-control\" name=\"service\">";
                foreach ($providerServices as $service) {
                    $selected = ($serviceInfo['api_service'] == $service->service) ? "selected" : "";
                    $name = isset($service->name) ? $service->name : '';
                    $rate = isset($service->rate) ? $service->rate : '';
                    $min  = isset($service->min)  ? $service->min  : '';
                    $max  = isset($service->max)  ? $service->max  : '';
                    $currency = !empty($service->currency) ? $service->currency : $providerCurrency;
                    $refill = isset($service->refill) ? $service->refill : false;
                    $cancel = isset($service->cancel) ? $service->cancel : false;
                    
                    // Normalize capabilities to 1/0 for data attributes
                    $refillVal = ($refill === true || $refill === 1 || $refill === '1' || $refill === 'true') ? '1' : '0';
                    $cancelVal = ($cancel === true || $cancel === 1 || $cancel === '1' || $cancel === 'true') ? '1' : '0';
                    $typeVal   = isset($service->type) ? $service->type : 'Default';

                    echo "<option value=\"" . htmlspecialchars($service->service) . "\" {$selected}"
                        . " data-rate=\"" . htmlspecialchars($rate) . "\""
                        . " data-min=\"" . htmlspecialchars($min) . "\""
                        . " data-max=\"" . htmlspecialchars($max) . "\""
                        . " data-type=\"" . htmlspecialchars($typeVal) . "\""
                        . " data-currency=\"" . htmlspecialchars($currency) . "\""
                        . " data-refill=\"" . $refillVal . "\""
                        . " data-cancel=\"" . $cancelVal . "\">"
                        . htmlspecialchars($service->service) . " - " . htmlspecialchars($name) . " - " . htmlspecialchars($rate)
                        . "</option>";
                }
                echo "</select>\r\n\r\n          </div>\r\n\r\n        </div>";
            } else {
                // Provide a disabled select to preserve UI shape and an inline error message
                $friendlyMessage = 'Unable to load services from provider. ';

                if ($errorType === 'invalid_key') {
                    $friendlyMessage .= 'The API key appears to be invalid or expired. Please check your provider API key settings.';
                } elseif ($errorType === 'network') {
                    $friendlyMessage .= 'Network connection issue. Please try again or check your internet connection.';
                } elseif ($errorType === 'api_error' && $providerError) {
                    $friendlyMessage .= 'Provider returned an error: ' . htmlspecialchars($providerError);
                } else {
                    $friendlyMessage .= 'No services available. Please verify the provider API key and settings.';
                }

                echo "<div class=\"service-mode__block\">\r\n  <div class=\"form-group\">\r\n    <label>Services</label>\r\n    <select class=\"form-control\" disabled name=\"service\">\r\n      <option value=\"\">No services available</option>\r\n    </select>\r\n    <div class=\"alert alert-danger mt-2\">" . $friendlyMessage . "</div>\r\n  </div>\r\n</div>";
            }
        }
    }
    unset($_SESSION["data"]);
