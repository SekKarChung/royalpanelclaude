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
            $errorDetails = '';

            try {
                $providerServices = $smmapi->action(['key' => $api["api_key"], 'action' => 'services'], $api["api_url"]);

                // Check if response indicates error
                if (is_object($providerServices) && isset($providerServices->error)) {
                    $providerError = $providerServices->error;
                    $errorDetails = 'API returned error (object)';
                } elseif (is_array($providerServices) && isset($providerServices['error'])) {
                    $providerError = $providerServices['error'];
                    $errorDetails = 'API returned error (array)';
                } elseif (empty($providerServices)) {
                    $providerError = 'Empty response from provider';
                    $errorDetails = 'Empty response';
                }
            } catch (Exception $e) {
                $providerError = $e->getMessage();
                $errorDetails = 'Exception: ' . $e->getCode();
            }

            // Log error for debugging
            if ($providerError) {
                $logFile = 'provider_errors.log';
                $entry = date('Y-m-d H:i:s') . " - Provider ID: {$api['id']} - Error: {$providerError} - Details: {$errorDetails}\n";
                @file_put_contents($logFile, $entry, FILE_APPEND);
            }

            // Get provider currency from balance endpoint
            $providerCurrency = '';
            if (!$providerError) {
                try {
                    $balanceInfo = $smmapi->action(['key' => $api["api_key"], 'action' => 'balance'], $api["api_url"]);
                    if (is_object($balanceInfo) && !empty($balanceInfo->currency)) {
                        $providerCurrency = $balanceInfo->currency;
                    } elseif (is_array($balanceInfo) && !empty($balanceInfo['currency'])) {
                        $providerCurrency = $balanceInfo['currency'];
                    }
                } catch (Exception $e) {
                    // Could log this, but for now we'll just proceed without currency.
                }
            }

            // Build HTML: if services is iterable and non-empty, render select, otherwise show friendly alert
            if (!$providerError && !empty($providerServices) && (is_array($providerServices) || is_object($providerServices))) {

                // Normalize to an array of stdClass objects defensively
                if (is_object($providerServices)) {
                    $providerServices = [$providerServices];
                }

                $normalizedServices = [];
                foreach ($providerServices as $service) {
                    if (is_array($service)) {
                        $obj = new stdClass();
                        foreach ($service as $k => $v) {
                            $obj->$k = $v;
                        }
                        $normalizedServices[] = $obj;
                    } elseif (is_object($service)) {
                        if (isset($service->error)) {
                            $providerError = $service->error;
                            $errorDetails = 'Nested service error';
                            break;
                        }
                        $normalizedServices[] = $service;
                    }
                }

                if (!$providerError) {
                    $providerServices = $normalizedServices;

                    // DEBUG LOGGING
                    $logData = [];
                    foreach($providerServices as $svc) {
                        $logData[] = [
                            'service' => $svc->service ?? '',
                            'name' => $svc->name ?? '',
                            'type' => $svc->type ?? 'missing'
                        ];
                    }
                    $logFile = 'debug_Subscription.log';
                    $entry = date('Y-m-d H:i:s') . " - [PROVIDERS_LIST] API Response Services Types:\n" . print_r($logData, true) . "\n--------------------------------------------------\n";
                    file_put_contents($logFile, $entry, FILE_APPEND);

                    echo "<div class=\"service-mode__block\">\r\n\r\n          <div class=\"form-group\">\r\n\r\n          <label>Service</label>\r\n\r\n            <select class=\"form-control\" name=\"service\">";
                    foreach ($providerServices as $service) {
                        $serviceId = $service->service ?? '';
                        $name = $service->name ?? '';
                        $rate = $service->rate ?? '';
                        $min = $service->min ?? '';
                        $max = $service->max ?? '';
                        $currency = !empty($service->currency ?? '') ? $service->currency : $providerCurrency;
                        $refill = $service->refill ?? false;
                        $cancel = $service->cancel ?? false;
                        $type = $service->type ?? 'Default';

                        $selected = (isset($serviceInfo['api_service']) && $serviceInfo['api_service'] == $serviceId) ? "selected" : "";

                        // Normalize capabilities to 1/0 for data attributes
                        $refillVal = ($refill === true || $refill === 1 || $refill === '1' || $refill === 'true') ? '1' : '0';
                        $cancelVal = ($cancel === true || $cancel === 1 || $cancel === '1' || $cancel === 'true') ? '1' : '0';
                        $typeVal = $type;

                        echo "<option value=\"" . htmlspecialchars($serviceId) . "\" {$selected}"
                            . " data-rate=\"" . htmlspecialchars($rate) . "\""
                            . " data-min=\"" . htmlspecialchars($min) . "\""
                            . " data-max=\"" . htmlspecialchars($max) . "\""
                            . " data-type=\"" . htmlspecialchars($typeVal) . "\""
                            . " data-currency=\"" . htmlspecialchars($currency) . "\""
                            . " data-refill=\"" . $refillVal . "\""
                            . " data-cancel=\"" . $cancelVal . "\">"
                            . htmlspecialchars($serviceId) . " - " . htmlspecialchars($name) . " - " . htmlspecialchars($rate)
                            . "</option>";
                    }
                    echo "</select>\r\n\r\n          </div>\r\n\r\n        </div>";
                }
            }

            if ($providerError || empty($providerServices)) {
                // Provide a disabled select to preserve UI shape and an inline error message
                $friendlyMessage = 'Unable to load services from provider. ';

                if ($providerError) {
                    $friendlyMessage .= 'Provider returned an error: ' . htmlspecialchars($providerError);
                } else {
                    $friendlyMessage .= 'No services available. Please verify the provider API key and settings.';
                }

                echo "<div class=\"service-mode__block\">\r\n  <div class=\"form-group\">\r\n    <label>Services</label>\r\n    <select class=\"form-control\" disabled name=\"service\">\r\n      <option value=\"\">No services available</option>\r\n    </select>\r\n    <div class=\"alert alert-danger mt-2\">" . $friendlyMessage . "</div>\r\n  </div>\r\n</div>";
            }
        }
    }
    unset($_SESSION["data"]);
