<?php
//smmpanel_code.php
//action= "edit_service"
// Input validation
$id = $_POST['id'] ?? null;
if (!is_numeric($id) || $id <= 0) {
    $return = ['error' => 'Invalid service ID'];
    echo json_encode(['content' => $return, 'title' => 'Error']);
    exit;
}

ini_set('display_errors', 0);
error_reporting(0);
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

// Service ID is already validated above
if (!isset($smmapi)) {
    $smmapi = new SMMApi();
}

// Define default currency safely
if (!isset($defaultCurrency)) {
    $defaultCurrency = [
        'name'   => abcus('id', $settings['site_currency'], 'name'),
        'symbol' => abcus('id', $settings['site_currency'], 'symbol'),
    ];
}

// Get the list of categories
$stmt = $conn->prepare("SELECT * FROM categories ORDER BY category_line");
if ($stmt->execute()) {
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $categories = [];
}

// Get the service info joined with its API details
$stmt = $conn->prepare("SELECT * FROM services LEFT JOIN service_api ON service_api.id = services.service_api WHERE services.service_id = :id");
if ($stmt->execute(['id' => $id])) {
    $serviceInfo = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    $serviceInfo = null;
}

if (!$serviceInfo) {
    $return = ['error' => 'Service not found or database error occurred'];
    echo json_encode(['content' => $return, 'title' => 'Error']);
    exit;
}

// Get the list of all API providers
$stmt = $conn->prepare("SELECT * FROM service_api");
$stmt->execute();
$providers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get default currency information
$currencyQuery = $conn->prepare("SELECT * FROM currency WHERE `default` = '1'");
$currencyQuery->execute();
$defaultCurrency = $currencyQuery->fetch(PDO::FETCH_ASSOC);

// Guard $defaultCurrency - ensure it has required fields
$defaultCurrency = $defaultCurrency ?? [
    'name'   => abcus('id', $settings['site_currency'], 'name'),
    'symbol' => abcus('id', $settings['site_currency'], 'symbol'),
];

// Decode the multi-language name
$multiName = json_decode($serviceInfo['name_lang'], true);

// Initialize the HTML output variable
$return = "";

// Check if this is a subscription service (service_package among 11,12,13,14,15)
if (in_array($serviceInfo['service_package'], ['11', '12', '13', '14', '15'])) {
    // Set the form action URL and title for subscriptions
    $actionUrl = site_url("admin/services/edit-subscription/" . $serviceInfo['service_id']);
    $title     = "Abonelik düzenle (ID: " . $serviceInfo['service_id'] . ")";
    $return   .= "<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" data-xhr=\"true\">
    <div class=\"modal-body\">
    ";

    // Show a translation toggle if more than one language is available
    $translationList = (count($languages) > 1) ? "<a class=\"other_services\"> Translations (" . (count($languages) - 1) . ") </a>" : "";
    foreach ($languages as $language) {
        $langCode = $language['language_code'];
        $langName = $language['language_name'];
        $value    = isset($multiName[$langCode]) ? htmlspecialchars($multiName[$langCode]) : "";
        // Get the default language value for the single name field
        $defaultLang = $language['default_language'] ? $langCode : null;
        if ($language['default_language']) {
            $singleNameValue = $value;
            break;
        }
    }

    $return .= "<div class=\"form-group\">
    <label for=\"svcName\">Service Name</label>
    <input type=\"text\" class=\"form-control\" id=\"svcName\" name=\"name\" value=\"{$singleNameValue}\" required>
</div>";

    // Service Category selection
    $return .= "<div class=\"service-mode__block\">
    <div class=\"form-group\">
        <label>Service Category</label>
        <select class=\"form-control\" name=\"category\">
            <option value=\"0\">Please select category..</option>";
    foreach ($categories as $category) {
        $selected = ($serviceInfo['category_id'] == $category['category_id']) ? "selected" : "";
        $return  .= "<option value=\"{$category['category_id']}\" {$selected}>{$category['category_name']}</option>";
    }
    $return .= "
        </select>
    </div>
</div>";

    // Subscription type (disabled)
    $return .= "<div class=\"service-mode__block\">
    <div class=\"form-group\">
        <label>Subscription Type</label>
        <select class=\"form-control\" disabled id=\"subscription_package\">";
    $subTypes = [
        '11' => 'Instagram Auto Likes - Unlimited',
        '12' => 'Instagram Auto Views - Unlimited',
        '14' => 'Instagram Auto Like - Timed',
        '15' => 'Instagram Auto Watch - Timed',
    ];
    foreach ($subTypes as $key => $label) {
        $selected = ($serviceInfo['service_package'] == $key) ? "selected" : "";
        $return  .= "<option value=\"{$key}\" {$selected}>{$label}</option>";
    }
    $return .= "
        </select>
    </div>
</div>";

    // Mode selection and API provider details (only automatic mode for subscription)
    $autoSelected = ($serviceInfo['service_api'] != 0) ? "selected" : "";
    $return .= "<div class=\"service-mode__wrapper\">
    <div class=\"service-mode__block\">
        <div class=\"form-group\">
            <label>Mode</label>
            <select class=\"form-control\" name=\"mode\" id=\"serviceMode\">
                <option value=\"2\" {$autoSelected}>Automatic (API)</option>
            </select>
        </div>
    </div>
    <div id=\"autoMode\" style=\"display: none;\">
        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Service Provider</label>
                <select class=\"form-control\" name=\"provider\" id=\"provider\">
                    <option value=\"0\">Select service provider...</option>";
    foreach ($providers as $provider) {
        $selected = ($serviceInfo['service_api'] == $provider['id']) ? "selected" : "";
        $return  .= "<option value=\"{$provider['id']}\" {$selected}>{$provider['api_name']}</option>";
    }
    $return .= "
                </select>
            </div>
        </div>
        <div id=\"provider_service\">";
    // Get service list from API
    $providerServices = $smmapi->action(['key' => $serviceInfo['api_key'], 'action' => 'services'], $serviceInfo['api_url']);
    if ($serviceInfo['api_type'] == 1) {
        $return .= "<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Services</label>
                <select class=\"form-control\" name=\"service\">";
        foreach ($providerServices as $service) {
            $selected = ($serviceInfo['api_service'] == $service->service) ? "selected" : "";
            $return  .= "<option value=\"{$service->service}\" {$selected}>{$service->service} - {$service->name} - {$service->rate}</option>";
        }
        $return .= "
                </select>
            </div>
        </div>";
    } else if ($serviceInfo['api_type'] == 3) {
        $return .= "<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Services</label>
                <input class=\"form-control\" value=\"{$serviceInfo['api_service']}\" name=\"service\">
            </div>
        </div>";
    }
    $return .= "</div>
    </div>
</div>";

    // Pricing section for unlimited (subscription)
    $return .= "<div id=\"unlimited\">
    <div class=\"form-group\">
        <label class=\"form-group__service-name\">Service price (1000 units)</label>
        <input type=\"text\" class=\"form-control\" name=\"price\" value=\"{$serviceInfo['service_price']}\">
    </div>
    <div class=\"row\">
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Minimum order</label>
            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"{$serviceInfo['service_min']}\">
        </div>
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Maximum order</label>
            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"{$serviceInfo['service_max']}\">
        </div>
    </div>
</div>";

    // Pricing section for limited (if applicable)
    $return .= "<div id=\"limited\">
    <div class=\"form-group\">
        <label class=\"form-group__service-name\">Service price</label>
        <input type=\"text\" class=\"form-control\" name=\"limited_price\" value=\"{$serviceInfo['service_price']}\">
    </div>
    <div class=\"row\">
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Shipment amount</label>
            <input type=\"text\" class=\"form-control\" name=\"autopost\" value=\"{$serviceInfo['service_autopost']}\">
        </div>
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Order amount</label>
            <input type=\"text\" class=\"form-control\" name=\"limited_min\" value=\"{$serviceInfo['service_min']}\">
        </div>
    </div>
    <div class=\"form-group\">
        <label class=\"form-group__service-name\">Package Time <small>(day)</small></label>
        <input type=\"text\" class=\"form-control\" name=\"autotime\" value=\"{$serviceInfo['service_autotime']}\">
    </div>
</div>";

    // Additional options (personal service only)
    $selectedSecretNo  = ($serviceInfo['service_secret'] == 2) ? "selected" : "";
    $selectedSecretYes = ($serviceInfo['service_secret'] == 1) ? "selected" : "";
    $return .= "<hr>
<div class=\"service-mode__block\">
    <div class=\"form-group\">
        <label>Personal Service (Only the people you choose can see it.)</label>
        <select class=\"form-control\" name=\"secret\">
            <option value=\"2\" {$selectedSecretNo}>No</option>
            <option value=\"1\" {$selectedSecretYes}>Yes</option>
        </select>
    </div>
</div>
</div>"; // End modal-body

    // Footer buttons and closing the form
    $return .= "<div class=\"modal-footer\">
    <button type=\"submit\" class=\"btn btn-primary\">Update subscription information</button>
    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
</div>
</form>";

    // Append JavaScript code
    $return .= "<script type=\"text/javascript\">
    $(\".other_services\").click(function(){
        $(\"#translationsList\").toggleClass(\"hidden\");
    });
    var site_url = $(\"head base\").attr(\"href\");
    $(\"#provider\").change(function(){
        var provider = $(this).val();
        getProviderServices(provider, site_url);
    });
    getProvider();
    $(\"#serviceMode\").change(function(){
        getProvider();
    });
    getSalePrice();
    $(\"#saleprice_cal\").change(function(){
        getSalePrice();
    });
    getSubscription();
    $(\"#subscription_package\").change(function(){
        getSubscription();
    });
    function getProviderServices(provider, site_url){
        if (provider == 0) {
            $(\"#provider_service\").hide();
        } else {
            $.post(site_url + \"admin/ajax_data\", {action: \"providers_list\", provider: provider})
            .done(function(data) {
                $(\"#provider_service\").show().html(data);
                checkCaps(); // Check capabilities after provider services load
            })
            .fail(function(){
                alert(\"An error occurred!\");
            });
        }
    }
    function getProvider(){
        var mode = $(\"#serviceMode\").val();
        if (mode == 1) {
            $(\"#autoMode\").hide();
        } else {
            $(\"#autoMode\").show();
        }
    }
    function getSalePrice(){
        var type = $(\"#saleprice_cal\").val();
        if (type == \"normal\") {
            $(\"#saleprice\").hide();
            $(\"#servicePrice\").show();
        } else {
            $(\"#saleprice\").show();
            $(\"#servicePrice\").hide();
        }
    }
    function getSubscription(){
        var type = $(\"#subscription_package\").val();
        if (type == \"11\" || type == \"12\") {
            $(\"#unlimited\").show();
            $(\"#limited\").hide();
        } else {
            $(\"#unlimited\").hide();
            $(\"#limited\").show();
        }
    }
</script>";
    echo json_encode(['content' => $return, 'title' => $title]);
} else {
    // --- Regular service edit branch ---
    $actionUrl = site_url("admin/services/edit-service/" . $serviceInfo['service_id']);
    $title     = "Edit Service (ID: " . $serviceInfo['service_id'] . ")";
    $return   .= "<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" data-xhr=\"true\">
            <div class=\"modal-body\">
            ";
    // Get the default language value for the single name field
    $singleNameValue = "";
    foreach ($languages as $language) {
        $langCode = $language['language_code'];
        $value    = isset($multiName[$langCode]) ? htmlspecialchars($multiName[$langCode]) : "";
        if ($language['default_language']) {
            $singleNameValue = $value;
            break;
        }
    }

    $return .= "<div class=\"form-group\">
            <label for=\"svcName\">Service Name</label>
            <input type=\"text\" class=\"form-control\" id=\"svcName\" name=\"name\" value=\"{$singleNameValue}\" required>
        </div>";

    // Category dropdown
    $return .= "<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Service Category</label>
                <select class=\"form-control\" name=\"category\">
                    <option value=\"0\">Please select category..</option>";
    foreach ($categories as $category) {
        $selected = ($serviceInfo['category_id'] == $category['category_id']) ? "selected" : "";
        $return  .= "<option value=\"{$category['category_id']}\" {$selected}>{$category['category_name']}</option>";
    }
    $return .= "
                </select>
            </div>
        </div>";

    // Service Type dropdown
    $return .= "<div class=\"service-mode__wrapper\">
            <div class=\"service-mode__block\">
                <div class=\"form-group\">
                    <label>Service Type</label>
                    <select class=\"form-control\" name=\"package\">";
    $packageOptions = [
        '1' => 'Services',
        '2' => 'Package',
        '3' => 'Special Comment',
        '4' => 'Package Comment',
    ];
    foreach ($packageOptions as $value => $label) {
        $selected = ($serviceInfo['service_package'] == $value) ? "selected" : "";
        $return  .= "<option value=\"{$value}\" {$selected}>{$label}</option>";
    }
    $return .= "
                    </select>
                </div>
            </div>";

    // Mode selection for regular service
    $manualSelected = ($serviceInfo['service_api'] == 0) ? "selected" : "";
    $autoSelected   = ($serviceInfo['service_api'] != 0) ? "selected" : "";
    $return .= "<div class=\"service-mode__block\">
                <div class=\"form-group\">
                    <label>Mode</label>
                    <select class=\"form-control\" name=\"mode\" id=\"serviceMode\">
                        <option value=\"1\" {$manualSelected}>Manuel</option>
                        <option value=\"2\" {$autoSelected}>Automatic (API)</option>
                    </select>
                </div>
            </div>";

    // If API mode is active, show provider and services
    $return .= "<div id=\"autoMode\" style=\"display: none;\">
                <div class=\"service-mode__block\">
                    <div class=\"form-group\">
                        <label>Service Provider</label>
                        <select class=\"form-control\" name=\"provider\" id=\"provider\">
                            <option value=\"0\">Select service provider...</option>";
    foreach ($providers as $provider) {
        $selected = ($serviceInfo['service_api'] == $provider['id']) ? "selected" : "";
        $return  .= "<option value=\"{$provider['id']}\" {$selected}>{$provider['api_name']}</option>";
    }
    $return .= "
                        </select>
                    </div>
                </div>
                <div id=\"provider_service\">";
    $services = $smmapi->action(['key' => $serviceInfo['api_key'], 'action' => 'services'], $serviceInfo['api_url']);
    if ($serviceInfo['api_type'] == 1) {
        $return .= "<div class=\"service-mode__block\">
                            <div class=\"form-group\">
                                <label>Services</label>
                                <select class=\"form-control\" name=\"service\">";
        foreach ($services as $service) {
            $selected = ($serviceInfo['api_service'] == $service->service) ? "selected" : "";
            $return  .= "<option value=\"{$service->service}\" {$selected}>{$service->service} - {$service->name} - {$service->rate}</option>";
        }
        $return .= "
                                </select>
                            </div>
                        </div>";
    } else if ($serviceInfo['api_type'] == 3) {
        $return .= "<div class=\"service-mode__block\">
                            <div class=\"form-group\">
                                <label>Services</label>
                                <input class=\"form-control\" value=\"{$serviceInfo['api_service']}\" name=\"service\">
                            </div>
                        </div>";
    }
    $return .= "</div>
                <div class=\"service-mode__block\">
                    <div class=\"form-group\">
                        <label>Dripfeed</label>
                        <select class=\"form-control\" name=\"dripfeed\">";
    $dripfeedPassive = ($serviceInfo['service_dripfeed'] == 1) ? "selected" : "";
    $dripfeedActive  = ($serviceInfo['service_dripfeed'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$dripfeedPassive}>Passive</option>
                            <option value=\"2\" {$dripfeedActive}>Active</option>
                        </select>
                    </div>
                </div>

                <!-- Refill/Cancel capability selects with provider lockout -->
                <div class=\"row\">
                    <div class=\"col-sm-6\">
                        <div class=\"form-group\">
                            <label>Refill</label>
                            <select class=\"form-control\" id=\"refillSelect\" name=\"refill_type\">";
    $refillDisabled = ($serviceInfo['refill_type'] == 1) ? "selected" : "";
    $refillEnabled  = ($serviceInfo['refill_type'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$refillDisabled}>Disabled</option>
                            <option value=\"2\" {$refillEnabled}>Enabled</option>
                            </select>
                            <p class=\"help-block\" id=\"refillHint\"></p>
                        </div>
                    </div>
                    <div class=\"col-sm-6\">
                        <div class=\"form-group\">
                            <label>Cancel</label>
                            <select class=\"form-control\" id=\"cancelSelect\" name=\"cancel_type\">";
    $cancelDisabled = ($serviceInfo['cancel_type'] == 1) ? "selected" : "";
    $cancelEnabled  = ($serviceInfo['cancel_type'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$cancelDisabled}>Disabled</option>
                            <option value=\"2\" {$cancelEnabled}>Enabled</option>
                            </select>
                            <p class=\"help-block\" id=\"cancelHint\"></p>
                        </div>
                    </div>
                </div>
            </div>";

    // For API-based services, handle auto pricing controls with Fixed Amount and Percent fields
    if ($serviceInfo['service_api'] == 0) {
        $return .= "<div class=\"form-group\">
                <label class=\"form-group__service-name\">Service price (1000 units)</label>
                <input type=\"text\" class=\"form-control\" name=\"price\" value=\"{$serviceInfo['service_price']}\">
            </div>
            <div class=\"row\">
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Minimum order</label>
                    <input type=\"text\" class=\"form-control\" name=\"min\" value=\"{$serviceInfo['service_min']}\">
                </div>
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Maximum order</label>
                    <input type=\"text\" class=\"form-control\" name=\"max\" value=\"{$serviceInfo['service_max']}\">
                </div>
            </div>";
    } else {
        // Extract provider rate and currency from api_detail
        $providerRate = '';
        $providerCurrency = '';
        $convertedRate = '';
        if (!empty($serviceInfo['api_detail'])) {
            $apiDetail = json_decode($serviceInfo['api_detail'], true);
            if (isset($apiDetail['rate']) && isset($apiDetail['currency'])) {
                $providerRate = $apiDetail['rate'];
                $providerCurrency = $apiDetail['currency'];

                // Check if we need currency conversion
                if ($providerCurrency != $defaultCurrency['name']) {
                    // Get the provider currency information
                    $providerCurrencyQuery = $conn->prepare("SELECT * FROM currency WHERE name = :name");
                    $providerCurrencyQuery->execute(['name' => $providerCurrency]);
                    $providerCurrencyInfo = $providerCurrencyQuery->fetch(PDO::FETCH_ASSOC);

                    // If provider currency exists in our database
                    if ($providerCurrencyInfo) {
                        // Convert using inverse_value
                        $convertedRate = $providerRate * $providerCurrencyInfo['inverse_value'];
                        $convertedRate = number_format($convertedRate, 4, '.', '');
                    }
                } else {
                    // Same currency, no conversion needed
                    $convertedRate = $providerRate;
                }
            }
        }

        // ----- decide default state for Auto Price switch based on increments -----
        $fixInc   = isset($serviceInfo['fix_amount_increment']) ? (float)$serviceInfo['fix_amount_increment'] : 0.0;
        $percInc  = isset($serviceInfo['percentage_increment']) ? (int)$serviceInfo['percentage_increment'] : 0;
        $autoOn   = ($fixInc > 1) || ($percInc > 1);             // <-- rule for auto ON

        // control initial visibility + checkbox attribute
        $manualDisplay = $autoOn ? 'display:none'  : '';
        $autoDisplay   = $autoOn ? 'display:flex'  : 'display:none';
        $autoChecked   = $autoOn ? 'checked'       : '';
        
        // Auto/Manual Pricing UI
        $return .= "<div class=\"form-group price-card\">
                <label class=\"form-group__service-name\">Rate per 1000</label>

                <!-- 4-column horizontal flex container -->
                <div class=\"d-flex flex-nowrap align-items-end gap-3 price-row\">

                    <!-- ===== Fixed Amount (1st column) ===== -->
                    <div class=\"flex-fill price-column\" id=\"priceManualWrap\" style=\"{$manualDisplay}\">
                        <label class=\"price-label\">Rate per 1000</label>
                        <div class=\"input-wrapper\">
                            <span class=\"input-icon\"><i class=\"fa fa-dollar-sign\"></i></span>
                            <input type=\"text\" class=\"form-control price-input\" id=\"priceInput\" name=\"price\" value=\"{$serviceInfo['service_price']}\" placeholder=\"0.0000\">
                        </div>
                    </div>

                    <!-- ===== Auto pricing section (columns 1-3 when ON) ===== -->
                    <div id=\"priceAutoWrap\" class=\"d-flex gap-3\" style=\"flex: 3; {$autoDisplay}\">
                        <!-- Fixed Amount -->
                        <div class=\"flex-fill price-column\">
                            <label class=\"price-label\">Fixed, 1.00</label>
                            <div class=\"input-wrapper\">
                                <span class=\"input-icon\"><i class=\"fa fa-plus\"></i></span>
                                <input type=\"text\" class=\"form-control price-input\" id=\"fixedAmountInput\" name=\"fix_amount_increment\" value=\"{$serviceInfo['fix_amount_increment']}\" placeholder=\"0.0000\">
                            </div>
                            <small class=\"text-muted hint-text\">Amount to add per 1000 units</small>
                        </div>

                        <!-- Percent -->
                        <div class=\"flex-fill price-column\">
                            <label class=\"price-label\">Percent, %</label>
                            <div class=\"input-wrapper\">
                                <span class=\"input-icon\"><i class=\"fa fa-percent\"></i></span>
                                <input type=\"number\" class=\"form-control price-input\" id=\"percentInput\" name=\"percentage_increment\" value=\"{$serviceInfo['percentage_increment']}\" placeholder=\"0\" min=\"0\" step=\"1\">
                            </div>
                            <small class=\"text-muted hint-text\">Percentage markup</small>
                        </div>

                        <!-- Calculated Price Display -->
                        <div class=\"flex-fill price-column\">
                            <label class=\"price-label\">Calculated Price</label>";

        // fetch site currency symbol
        $currencySymbolQuery = $conn->prepare("SELECT symbol FROM currency WHERE id = :currency_id");
        $currencySymbolQuery->execute(['currency_id' => $settings['site_currency']]);
        $currencySymbol = $currencySymbolQuery->fetch(PDO::FETCH_ASSOC);
        $siteSymbol = $currencySymbol['symbol'] ?? $settings['site_currency'];

        // main displayed price (fallback to service_price)
        $mainPrice = $serviceInfo['service_price'];

        // provider/converted price snippets
        $providerLine = "";
        if (!empty($providerRate)) {
            $providerLine .= "≈ {$providerCurrency} {$providerRate}";
        }
        $convertedLine = "";
        if (!empty($convertedRate) && isset($defaultCurrency['name']) && isset($defaultCurrency['symbol']) && $providerCurrency != $defaultCurrency['name']) {
            $convertedLine = "{$defaultCurrency['symbol']} {$convertedRate}";
        }

        $return .= "
                            <div class=\"calculated-price-display\">
                                <div class=\"price-value\">
                                    <span class=\"currency-symbol\">{$siteSymbol}</span>
                                    <strong id=\"calculatedPriceDisplay\">{$mainPrice}</strong>
                                </div>";

        // show smaller converted price below
        if ($convertedLine !== "") {
            $return .= "<div class=\"converted-price\">{$convertedLine}</div>";
        } elseif ($providerLine !== "") {
            $return .= "<div class=\"converted-price\">{$providerLine}</div>";
        }

        $return .= "
                                <!-- Hidden form value for calculated price to submit -->
                                <input type=\"hidden\" id=\"calculatedPrice\" name=\"calculated_price\" value=\"{$mainPrice}\">
                            </div>

                            <!-- Keep price_api as hidden (provider/converted) -->
                            <input type=\"hidden\" id=\"priceApiInput\" name=\"price_api\" value=\"";
        if (!empty($convertedRate)) {
            $return .= $convertedRate;
        } else {
            foreach ($services as $service) {
                if ($serviceInfo['api_service'] == $service->service) {
                    $return .= $service->rate;
                }
            }
        }
        $return .= "\">
                        </div>
                    </div>

                    <!-- ===== Toggle Switch (4th column - far right) ===== -->
                    <div class=\"toggle-column\">
                        <label class=\"toggle-label\">Auto Price</label>
                        <label class=\"modern-switch\">
                            <input id=\"priceCheckbox\" type=\"checkbox\" name=\"auto_price\" {$autoChecked}>
                            <span class=\"switch-slider\"></span>
                        </label>
                    </div>

                </div>
            </div>";

        // Min/Max section (always shown below)
        $return .= "
            <div class=\"row\">
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Minimum order</label>
                    <div id=\"minText\" style=\"padding: 11px;margin-left: 4px;\" class=\"form-group__provider-value\">";
        foreach ($services as $service) {
            if ($serviceInfo['api_service'] == $service->service) {
                $return .= $service->min;
            }
        }
        $return .= "</div>
                    <div class=\"form-group\">
                        <div class=\"input-group\">
                            <input type=\"number\" id=\"minPriceInput\" style=\"height:43px;\" class=\"form-control\" name=\"min\" value=\"{$serviceInfo['service_min']}\" " . (($serviceInfo['sync_min'] == 1) ? "readonly" : "") . ">
                            <div class=\"input-group-addon\">
                                <label class=\"switch\"><input id=\"minPriceCheckbox\" type=\"checkbox\" name=\"auto_min\" " . (($serviceInfo['sync_min'] == 1) ? "checked" : "") . "><span class=\"slider round\"></span></label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Maximum order</label>
                    <div id=\"maxText\" style=\"padding: 11px;margin-left: 4px;\" class=\"form-group__provider-value\">";
        foreach ($services as $service) {
            if ($serviceInfo['api_service'] == $service->service) {
                $return .= $service->max;
            }
        }
        $return .= "</div>
                    <div class=\"form-group\">
                        <div class=\"input-group\">
                            <input type=\"number\" id=\"maxPriceInput\" style=\"height:43px;\" class=\"form-control\" name=\"max\" value=\"{$serviceInfo['service_max']}\" " . (($serviceInfo['sync_max'] == 1) ? "readonly" : "") . ">
                            <div class=\"input-group-addon\">
                                <label class=\"switch\"><input id=\"maxPriceCheckbox\" type=\"checkbox\" name=\"auto_max\" " . (($serviceInfo['sync_max'] == 1) ? "checked" : "") . "><span class=\"slider round\"></span></label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>";
    }

    // Order Link and Personal Service options
    $return .= "<hr>
        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Order Link <small>(Shown on the new order page)</small></label>
                <select class=\"form-control\" name=\"want_username\">";
    $selectedLink     = ($serviceInfo['want_username'] == 1) ? "selected" : "";
    $selectedUsername = ($serviceInfo['want_username'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$selectedLink}>Link</option>
                    <option value=\"2\" {$selectedUsername}>Username</option>
                </select>
            </div>
        </div>
        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Personal Service <small>(Only the people you choose can see it)</small></label>
                <select class=\"form-control\" name=\"secret\">";
    $selectedSecretNo  = ($serviceInfo['service_secret'] == 2) ? "selected" : "";
    $selectedSecretYes = ($serviceInfo['service_secret'] == 1) ? "selected" : "";
    $return .= "<option value=\"2\" {$selectedSecretNo}>No</option>
                    <option value=\"1\" {$selectedSecretYes}>Yes</option>
                </select>
            </div>
        </div>
        </div>
        <div class=\"modal-footer\">
            <button type=\"submit\" class=\"btn btn-primary\">Update service information</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
        </div>
        </form>";

    // CSS (includes 4-column row styling + switch)
    $return .= <<<CSS
        <style>
            /* 2024 Modern Design System */
            :root {
                --primary: hsl(245 59% 55%);
                --primary-hover: hsl(245 59% 45%);
                --surface: hsl(0 0% 100% / 0.8);
                --background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
                --border: hsl(214 32% 91%);
                --text-primary: hsl(222 47% 11%);
                --text-secondary: hsl(215 16% 47%);
                --shadow-xs: 0 1px 2px hsl(0 0% 0% / 0.05);
                --shadow-sm: 0 1px 3px hsl(0 0% 0% / 0.1), 0 1px 2px -1px hsl(0 0% 0% / 0.1);
                --shadow-md: 0 4px 6px -1px hsl(0 0% 0% / 0.1), 0 2px 4px -2px hsl(0 0% 0% / 0.1);
                --radius-lg: 1.5rem;
                --radius-md: 0.75rem;
                --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            }

            .modal-body {
                background: var(--background);
                backdrop-filter: blur(16px);
                padding: 2rem !important;
            }

            .card {
                background: var(--surface);
                border: 1px solid hsl(0 0% 100% / 0.5);
                border-radius: var(--radius-lg);
                box-shadow: var(--shadow-sm);
                backdrop-filter: blur(12px);
                transition: var(--transition);
                margin-bottom: 1.5rem;
            }

            .card:hover {
                box-shadow: var(--shadow-md);
                transform: translateY(-2px);
            }

            .card-header {
                background: linear-gradient(135deg, var(--primary) 0%, hsl(245 59% 45%) 100%);
                border-radius: var(--radius-md) var(--radius-md) 0 0 !important;
                padding: 1.25rem 1.5rem;
                border-bottom: 3px solid hsl(245 59% 65% / 0.2);
            }

            .card-header h5 {
                font-weight: 700;
                letter-spacing: -0.025em;
                font-size: 1.4rem;
                color: white;
                display: flex;
                align-items: center;
                gap: 0.75rem;
            }

            .card-header h5:before {
                content: '';
                width: 6px;
                height: 24px;
                background: hsl(0 0% 100% / 0.4);
                border-radius: 4px;
            }

            .form-control {
                background: hsl(0 0% 100% / 0.9);
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
                padding: 0.875rem 1.25rem;
                font-size: 1.4rem;
                transition: var(--transition);
                box-shadow: var(--shadow-xs);
                height:50px;
            }

            .form-control:focus {
                background: white;
                border-color: var(--primary);
                box-shadow: 0 0 0 4px hsl(245 59% 55% / 0.15);
            }

            .input-group-text {
                background: hsl(220 14% 96%);
                border: 2px solid var(--border);
                color: var(--text-secondary);
                font-weight: 600;
            }

            .form-group label {
                font-weight: 600;
                color: var(--text-primary);
                margin-bottom: 0.75rem;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                font-size: 1.2rem;
            }

            .translations-container {
                background: hsl(0 0% 100% / 0.6);
                border: 2px dashed var(--border);
                backdrop-filter: blur(8px);
                gap: 1rem;
            }

            .translation-toggle {
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
                padding: 0.375rem 1rem;
                font-size: 0.875rem;
                font-weight: 500;
                transition: var(--transition);
                display: inline-flex;
                align-items: center;
                gap: 0.5rem;
            }

            .translation-toggle:hover {
                background: var(--primary);
                color: white;
                border-color: var(--primary);
            }

            .badge {
                font-weight: 600;
                padding: 0.375rem 0.75rem;
                border-radius: 6px;
                background: hsl(220 14% 96%);
                color: var(--text-secondary);
            }

            .custom-switch {
                padding-left: 3rem;
            }

            .dropdown-menu {
                border:1px solid black;
            }

            .custom-switch .custom-control-label::before {
                background: hsl(220 14% 90%);
                border: 2px solid var(--border);
                border-radius: 14px;
                height: 28px;
                width: 48px;
            }

            .custom-switch .custom-control-label::after {
                background: white;
                border-radius: 10px;
                width: 20px;
                height: 20px;
                box-shadow: var(--shadow-xs);
                left: -42px;
                top: 2px;
            }

            .custom-switch .custom-control-input:checked ~ .custom-control-label::before {
                background: var(--primary);
                border-color: var(--primary);
            }

            .price-calculator {
                background: hsl(0 0% 100% / 0.8);
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
                backdrop-filter: blur(8px);
            }

            .nav-tabs {
                border-bottom: 2px solid var(--border);
                gap: 0.5rem;
            }

            .nav-tabs .nav-link {
                border-radius: var(--radius-md);
                padding: 0.75rem 1.25rem;
                border: 2px solid transparent;
                font-weight: 600;
                color: var(--text-secondary);
            }

            .nav-tabs .nav-link.active {
                background: var(--primary);
                color: white !important;
                border-color: var(--primary);
                box-shadow: var(--shadow-xs);
            }

            .alert {
                border-radius: var(--radius-md);
                border: 2px solid;
                background: hsl(0 0% 100% / 0.9);
            }

            .alert-info {
                border-color: hsl(208 77% 85%);
                color: hsl(211 81% 35%);
            }

            .form-section {
                padding: 1.5rem;
                border-radius: var(--radius-md);
                background: hsl(0 0% 100% / 0.6);
                border: 2px solid var(--border);
                margin-bottom: 1.5rem;
            }

            @media (max-width: 768px) {
                .modal-body {
                    padding: 1rem !important;
                }
                .card-header h5 {
                    font-size: 1rem;
                }
                .btn {
                    width: 100%;
                    justify-content: center;
                }
            }

            /* Dynamic Interactions */
            [data-trigger=\"hover-scale\"] {
                transition: var(--transition);
            }
            [data-trigger=\"hover-scale\"]:hover {
                transform: scale(1.02);
            }

            .form-control[readonly] {
                background: hsl(220 14% 96% / 0.8);
                border-color: var(--border);
            }

            .highlight-focus:focus-within {
                transform: translateY(-2px);
                box-shadow: var(--shadow-md);
            }

            .dropdown-menu {
                border:1px solid black;
            }

            /* ===== ENHANCED PRICE CARD STYLING ===== */
            .price-card {
              background: linear-gradient(145deg, #ffffff, #f5f8ff);
              border-radius: 12px;
              padding: 20px;
              box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
              margin-bottom: 25px;
              border: 1px solid rgba(230, 236, 245, 0.8);
              position: relative;
              overflow: hidden;
            }
            
            .price-card::before {
              content: '';
              position: absolute;
              top: 0;
              left: 0;
              width: 100%;
              height: 4px;
              background: linear-gradient(90deg, #4776E6, #8E54E9);
            }
            
            .form-group__service-name {
              font-weight: 700;
              margin-bottom: 1.25rem;
              display: block;
              color: #2d3748;
              font-size: 1.1rem;
              position: relative;
              padding-left: 12px;
            }
            
            .form-group__service-name::before {
              content: '';
              position: absolute;
              left: 0;
              top: 50%;
              transform: translateY(-50%);
              width: 4px;
              height: 18px;
              background: linear-gradient(180deg, #4776E6, #8E54E9);
              border-radius: 2px;
            }
            
            /* Price row layout */
            .price-row {
              display: flex;
              flex-wrap: nowrap;
              align-items: flex-end;
              gap: 16px;
              margin-top: 0.5rem;
            }
            
            /* Price columns */
            .price-column {
              flex: 1;
              min-width: 0;
              position: relative;
              transition: all 0.3s ease;
            }
            
            .price-column:hover {
              transform: translateY(-2px);
            }
            
            /* Label styling */
            .price-label {
              font-weight: 600;
              margin-bottom: 8px;
              display: block;
              font-size: 0.9rem;
              color: #4a5568;
            }
            
            /* Input wrapper with icon */
            .input-wrapper {
              position: relative;
              display: flex;
              align-items: center;
            }
            
            .input-icon {
              position: absolute;
              left: 12px;
              color: #718096;
              z-index: 2;
            }
            
            /* Input styling */
            .price-input {
              border-radius: 8px;
              padding: 10px 10px 10px 35px;
              font-size: 0.95rem;
              height: 45px;
              border: 1px solid #e2e8f0;
              background-color: #fff;
              transition: all 0.3s ease;
              box-shadow: 0 1px 3px rgba(0,0,0,0.05);
              width: 100%;
            }
            
            .price-input:focus {
              border-color: #4776E6;
              box-shadow: 0 0 0 3px rgba(71, 118, 230, 0.15);
              outline: none;
            }
            
            /* Hint text */
            .hint-text {
              font-size: 0.75rem;
              color: #718096;
              margin-top: 6px;
              display: block;
            }
            
            /* Calculated price display */
            .calculated-price-display {
              background: linear-gradient(145deg, #f8fafc, #ffffff);
              border: 1px solid #e2e8f0;
              border-radius: 8px;
              padding: 10px 15px;
              height: 45px;
              display: flex;
              flex-direction: column;
              justify-content: center;
              align-items: center;
              box-shadow: 0 1px 3px rgba(0,0,0,0.05);
              transition: all 0.3s ease;
              box-sizing: border-box;
            }
            
            .calculated-price-display:hover {
              box-shadow: 0 4px 6px rgba(0,0,0,0.07);
            }
            
            .price-value {
              display: flex;
              align-items: baseline;
              justify-content: center;
              line-height: 1;
            }
            
            .currency-symbol {
              font-size: 0.9rem;
              color: #718096;
              margin-right: 2px;
            }
            
            #calculatedPriceDisplay {
              font-size: 1.2rem;
              color: #2d3748;
              font-weight: 700;
              line-height: 1;
            }
            
            .converted-price {
              font-size: 0.7rem;
              color: #718096;
              margin-top: 2px;
              text-align: center;
              line-height: 1;
            }
            
            /* Toggle column */
            .toggle-column {
              display: flex;
              flex-direction: column;
              align-items: center;
              justify-content: center;
              min-width: 100px;
              flex-shrink: 0;
              height: 45px;
              margin-bottom: 0;
              position: relative;
            }
            
            .toggle-label {
              font-size: 0.85rem;
              font-weight: 600;
              color: #4a5568;
              margin-bottom: 4px;
              text-align: center;
            }
            
            /* Modern switch styling */
            .modern-switch {
              position: relative;
              display: inline-block;
              width: 30px;   /* narrower track */
              height: 20px;  /* shorter track */
            }

            .modern-switch input {
              opacity: 0;
              width: 0;
              height: 0;
            }

            .switch-slider {
              position: absolute;
              cursor: pointer;
              top: 0;
              left: 0;
              right: 0;
              bottom: 0;
              background-color: #cbd5e0;
              transition: 0.4s;
              border-radius: 20px;
              box-shadow: inset 0 0 5px rgba(0,0,0,0.1);
              width: 35px;   /* narrower track */
              height: 20px;  /* shorter track */
            }

            .switch-slider:before {
              position: absolute;
              content: "";
              width: 14px;   /* smaller knob */
              height: 14px;
              left: 3px;
              bottom: 3px;
              background-color: white;
              transition: 0.4s;
              border-radius: 50%;
              box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            }

                          input:checked + .switch-slider {
                background: linear-gradient(90deg, #4776E6, #8E54E9);
              }

              input:checked + .switch-slider:before {
                transform: translateX(10px); /* distance knob moves */
              }
            
            /* Refill/Cancel hint text styling */
            #refillHint, #cancelHint {
              color: #718096;
              font-size: 0.85rem;
              margin-top: 6px;
            }

            /* Responsive adjustments */
            @media (max-width: 768px) {
              .price-row {
                flex-wrap: wrap;
              }

              .price-column, .toggle-column {
                flex: 0 0 100%;
                margin-bottom: 15px;
              }

              .toggle-column {
                flex-direction: row;
                justify-content: space-between;
                align-items: center;
                padding-bottom: 0;
              }
            }


        </style>
        CSS;

    // Build provider capabilities URL for JavaScript
    $capsUrl = site_url("admin/services/provider-capabilities");

    // Append JavaScript for regular service form
    $return .= "<script type=\"text/javascript\">

        // Format fixed amount input to have max 4 decimal places and remove trailing zeros
        $(\"#fixedAmountInput\").on(\"change\", function() {
          let value = parseFloat($(this).val()) || 0;
          let formatted = parseFloat(value.toFixed(4)).toString();
          $(this).val(formatted);
          calculatePrice();
        });

        // Prevent decimal input in percent field
        $(\"#percentInput\").on(\"keypress\", function(e) {
          if (e.key === '.') {
            e.preventDefault();
            return false;
          }
        });

        // Ensure percent input only accepts integers
        $(\"#percentInput\").on(\"input\", function() {
          this.value = this.value.replace(/[^0-9]/g, '');
          calculatePrice();
        });

        // Price calculator
        function calculatePrice() {
          if($(\"#priceCheckbox\").is(\":checked\")) {
            var basePrice    = parseFloat($(\"#priceApiInput\").val()) || 0;
            var fixedAmount  = parseFloat($(\"#fixedAmountInput\").val()) || 0;
            var percentValue = parseInt($(\"#percentInput\").val()) || 0;

            var percentAmount = basePrice * (percentValue / 100);
            var totalPrice    = basePrice + fixedAmount + percentAmount;

            $(\"#calculatedPrice\").val(totalPrice.toFixed(2));
            $(\"#calculatedPriceDisplay\").text(totalPrice.toFixed(2));
          }
        }

        // Initial calc
        calculatePrice();

        // Min/Max sync toggles
        $(\"#minPriceCheckbox\").on(\"click\", function(){
          var minPriceInput = $(\"#minPriceInput\");
          var minText = $(\"#minText\");
          if (!this.checked) {
            minPriceInput.removeAttr(\"readonly\");
          } else {
            minPriceInput.attr(\"readonly\", \"readonly\").val(minText.text());
          }
        });
        $(\"#maxPriceCheckbox\").on(\"click\", function(){
          var maxPriceInput = $(\"#maxPriceInput\");
          var maxText = $(\"#maxText\");
          if (!this.checked) {
            maxPriceInput.removeAttr(\"readonly\");
          } else {
            maxPriceInput.attr(\"readonly\", \"readonly\").val(maxText.text());
          }
        });

        // Toggle manual vs auto trio (updated to use #priceAutoWrap)
        $(\"#priceCheckbox\").on(\"click\", function(){
          var priceInput  = $(\"#priceInput\");
          var priceAuto   = $(\"#priceAutoWrap\");
          if (this.checked) {
            priceInput.hide();
            priceAuto.show().css('display','flex');
            calculatePrice();
          } else {
            priceAuto.hide();
            priceInput.show();
          }
        });

        // Provider capability checking for Refill/Cancel lockout
        function lockoutReset() {
          $('#refillSelect, #cancelSelect').prop('disabled', false).removeAttr('data-locked');
          $('#refillHint, #cancelHint').text('');
        }

        // treat false, 0, \"0\", \"false\" as false
        function isFalseyBool(v){ return v === false || v === 0 || v === \"0\" || v === \"false\"; }

        function applyCaps(res) {
          if (!res || !res.success) return;

          if (isFalseyBool(res.refill)) {
            $('#refillSelect').val('1').prop('disabled', true).attr('data-locked','1');
            $('#refillHint').text('Provider does not support refill; forced to Disabled.');
          } else {
            $('#refillSelect').prop('disabled', false).removeAttr('data-locked');
            $('#refillHint').text('');
          }

          if (isFalseyBool(res.cancel)) {
            $('#cancelSelect').val('1').prop('disabled', true).attr('data-locked','1');
            $('#cancelHint').text('Provider does not support cancel; forced to Disabled.');
          } else {
            $('#cancelSelect').prop('disabled', false).removeAttr('data-locked');
            $('#cancelHint').text('');
          }
        }

        function checkCaps() {
          const mode = $('#serviceMode').val();  // 1=Manual, 2=Automatic
          if (mode !== '2') {
            lockoutReset();
            return;
          }
          const provider    = $('#provider').val();
          const api_service = $('[name=\"service\"]').val();

          if (!provider || !api_service || provider === '0') {
            lockoutReset();
            return;
          }

          $.ajax({
            url: '{$capsUrl}',
            type: 'POST',
            dataType: 'json',
            data: { provider: provider, api_service: api_service },
            success: function(res){ applyCaps(res); },
            error: function(){ lockoutReset(); }
          });
        }

        function toggleAutoUI() {
          const isAuto = $('#serviceMode').val() === '2';
          $('#autoMode').toggle(isAuto);
          checkCaps();
        }

        // Wire up listeners
        $(document).on('change', '#serviceMode', toggleAutoUI);
        $(document).on('change', '#provider', checkCaps);
        $(document).on('change', '[name=\"service\"]', checkCaps);

        // Initial state when modal opens
        toggleAutoUI();

        $(\".other_services\").on('click', function(){
          $(\"#translationsList\").toggleClass(\"hidden\");
        });

        var site_url = $(\"head base\").attr(\"href\");
        $(\"#provider\").on('change', function(){
          var provider = $(this).val();
          getProviderServices(provider, site_url);
        });

        getProvider();
        $(\"#serviceMode\").on('change', function(){ getProvider(); });

        getSalePrice();
        $(\"#saleprice_cal\").on('change', function(){ getSalePrice(); });

        getSubscription();
        $(\"#subscription_package\").on('change', function(){ getSubscription(); });

        function getProviderServices(provider, site_url){
          if (provider == 0) {
            $(\"#provider_service\").hide();
          } else {
            $.post(site_url + \"admin/ajax_data\", {action: \"providers_list\", provider: provider})
              .done(function(data) {
                $(\"#provider_service\").show().html(data);
                checkCaps(); // after list loads
              })
              .fail(function(){ alert(\"An error occurred!\"); });
          }
        }
        function getProvider(){
          var mode = $(\"#serviceMode\").val();
          if (mode == 1) { $(\"#autoMode\").hide(); } else { $(\"#autoMode\").show(); }
        }
        function getSalePrice(){
          var type = $(\"#saleprice_cal\").val();
          if (type == \"normal\") {
            $(\"#saleprice\").hide();
            $(\"#servicePrice\").show();
          } else {
            $(\"#saleprice\").show();
            $(\"#servicePrice\").hide();
          }
        }
        function getSubscription(){
          var type = $(\"#subscription_package\").val();
          if (type == \"11\" || type == \"12\") {
            $(\"#unlimited\").show();
            $(\"#limited\").hide();
          } else {
            $(\"#unlimited\").hide();
            $(\"#limited\").show();
          }
        }

        // Simple UI toggle init: keep consistent if checkbox preset is ON
        (function(){
          var chk = document.getElementById('priceCheckbox');
          var manual = document.getElementById('priceManualWrap');
          var autoWrap = document.getElementById('priceAutoWrap');

          function syncVisibility(){
            if (!chk) return;
            if (chk.checked) {
              if (manual) manual.style.display = 'none';
              if (autoWrap) { autoWrap.style.display = 'flex'; }
            } else {
              if (manual) manual.style.display = '';
              if (autoWrap) { autoWrap.style.display = 'none'; }
            }
          }

          if (chk) {
            chk.addEventListener('change', syncVisibility);
            // initialize on load
            syncVisibility();
          }
        })();

        // Recalculate on value changes
        $(document).on('input', '#fixedAmountInput, #percentInput', calculatePrice);

        </script>";

    echo json_encode(['content' => $return, 'title' => $title]);
}

