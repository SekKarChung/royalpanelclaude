<?php
//edit_service.php - Improved version with pre-fetched provider data and better UX
ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', '0'); // log, never display
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

// Input validation
$id = $_POST['id'] ?? null;
if (!is_numeric($id) || $id <= 0) {
    echo json_encode(['content' => 'Invalid service ID.', 'title' => 'Error']);
    exit;
}

if (!isset($smmapi)) {
    $smmapi = new SMMApi();
}

// Fetch the service info with provider details
$stmt = $conn->prepare("SELECT * FROM services LEFT JOIN service_api ON service_api.id = services.service_api WHERE services.service_id = :id");
$stmt->execute(['id' => $id]);
$serviceInfo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$serviceInfo) {
    echo json_encode(['content' => 'Service not found.', 'title' => 'Error']);
    exit;
}

// Subscription services have a different edit form
if (in_array($serviceInfo['service_package'], ['11', '12', '13', '14', '15', '16', '17', '18', '19'])) {
    echo json_encode(['content' => 'Subscription editing is handled by a different form.', 'title' => 'Info']);
    exit;
}

// --- REGULAR SERVICE EDIT LOGIC ---

// Fetch categories
$categories = $conn->query("SELECT * FROM categories ORDER BY category_line")->fetchAll(PDO::FETCH_ASSOC);

// Fetch providers for API mode
$providers = $conn->query("SELECT * FROM service_api ORDER BY api_name")->fetchAll(PDO::FETCH_ASSOC);

// Get default currency
$currencyRow = $conn->prepare("SELECT * FROM currency WHERE `default` = '1'");
$currencyRow->execute();
$defaultCurrency = $currencyRow->fetch(PDO::FETCH_ASSOC);
if (!$defaultCurrency && isset($settings["site_currency"])) {
    if (function_exists("abcus")) {
        $defaultCurrency = [
            "name" => abcus("id", $settings["site_currency"], "name"),
            "symbol" => abcus("id", $settings["site_currency"], "symbol"),
        ];
    } else {
        $defaultCurrency = [
            "name" => "USD",
            "symbol" => "$",
        ];
    }
}
$siteSymbol = $defaultCurrency['symbol'] ?? ($defaultCurrency['name'] ?? '$');

// Decode multi-language name
$multiName = json_decode($serviceInfo['name_lang'], true);
$defaultLangCode = null;
$singleNameValue = '';

if (!empty($languages)) {
    foreach ($languages as $lg) {
        if (!empty($lg['default_language'])) {
            $defaultLangCode = $lg['language_code'];
            $singleNameValue = $multiName[$defaultLangCode] ?? '';
            break;
        }
    }
    if ($defaultLangCode === null && !empty($languages)) {
        $defaultLangCode = $languages[0]['language_code'];
        $singleNameValue = $multiName[$defaultLangCode] ?? '';
    }
} else {
    $defaultLangCode = 'en';
    $singleNameValue = $multiName[$defaultLangCode] ?? $serviceInfo['service_name'];
}

// ============================================================
// PRE-FETCH PROVIDER SERVICES (Key performance improvement)
// ============================================================
$providerServices = [];
$providerBalance = null;
$providerCaps = ['refill' => true, 'cancel' => true];
$isApiMode = ($serviceInfo['service_api'] != 0);

if ($isApiMode && $serviceInfo['service_api'] > 0) {
    try {
        // Find the provider
        $providerInfo = null;
        foreach ($providers as $p) {
            if ($p['id'] == $serviceInfo['service_api']) {
                $providerInfo = $p;
                break;
            }
        }

        if ($providerInfo && !empty($providerInfo['api_key']) && !empty($providerInfo['api_url'])) {
            // Fetch services from provider API
            $apiServices = $smmapi->action(['key' => $providerInfo['api_key'], 'action' => 'services'], $providerInfo['api_url']);
            $providerBalance = $smmapi->action(['key' => $providerInfo['api_key'], 'action' => 'balance'], $providerInfo['api_url']);

            if (is_array($apiServices) || is_object($apiServices)) {
                foreach ($apiServices as $svc) {
                    $svcObj = (object)$svc;
                    $providerServices[] = [
                        'service' => $svcObj->service ?? '',
                        'name' => $svcObj->name ?? '',
                        'rate' => $svcObj->rate ?? 0,
                        'min' => $svcObj->min ?? 0,
                        'max' => $svcObj->max ?? 0,
                        'category' => $svcObj->category ?? '',
                        'type' => $svcObj->type ?? 'Default',
                        'refill' => isset($svcObj->refill) ? $svcObj->refill : false,
                        'cancel' => isset($svcObj->cancel) ? $svcObj->cancel : false,
                    ];

                    // Get capabilities for the currently selected service
                    if ($svcObj->service == $serviceInfo['api_service']) {
                        $refillRaw = isset($svcObj->refill) ? $svcObj->refill : false;
                        $cancelRaw = isset($svcObj->cancel) ? $svcObj->cancel : false;
                        $providerCaps['refill'] = !($refillRaw === false || $refillRaw === 0 || $refillRaw === "0" || $refillRaw === "false");
                        $providerCaps['cancel'] = !($cancelRaw === false || $cancelRaw === 0 || $cancelRaw === "0" || $cancelRaw === "false");
                    }
                }
            }
        }
    } catch (Exception $e) {
        error_log("edit_service.php: Error fetching provider services: " . $e->getMessage());
    }
}

$providerCurrency = isset($providerBalance->currency) ? $providerBalance->currency : '';

$title = "Edit Service (ID: " . $serviceInfo['service_id'] . ")";
$actionUrl = site_url("admin/services/edit-service/" . $serviceInfo['service_id']);

// Determine initial state for Auto Price switch
$fixInc = (float)($serviceInfo['fix_amount_increment'] ?? 0.0);
$percInc = (int)($serviceInfo['percentage_increment'] ?? 0);
$autoOn = ($fixInc > 0 || $percInc > 0);

$manualDisplay = $autoOn ? 'display:none' : '';
$autoDisplay = $autoOn ? 'display:flex' : 'display:none';
$autoChecked = $autoOn ? 'checked' : '';

// Get currencies for conversion
$currRows = $conn->query("SELECT name, symbol, inverse_value FROM currency")->fetchAll(PDO::FETCH_ASSOC);
$currMap = [];
foreach ($currRows as $r) {
    $currMap[$r['name']] = [
        'symbol' => $r['symbol'],
        'inv' => (float)($r['inverse_value'] ?? 1),
    ];
}

// Find the selected service details for pre-populating
$selectedServiceData = null;
foreach ($providerServices as $ps) {
    if ($ps['service'] == $serviceInfo['api_service']) {
        $selectedServiceData = $ps;
        break;
    }
}

// Build the form HTML
$return = "<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" data-xhr=\"true\" id=\"editServiceForm\" novalidate>
    <input type=\"hidden\" name=\"id\" value=\"{$serviceInfo['service_id']}\">
    <input type=\"hidden\" name=\"secret\" value=\"" . htmlspecialchars($serviceInfo['service_secret'] ?? '2') . "\">
    <input type=\"hidden\" name=\"want_username\" value=\"" . htmlspecialchars($serviceInfo['want_username'] ?? '1') . "\">
    <input type=\"hidden\" name=\"speed\" value=\"" . htmlspecialchars($serviceInfo['service_speed'] ?? '1') . "\">
    <input type=\"hidden\" name=\"refill_time\" value=\"" . htmlspecialchars($serviceInfo['refill_time'] ?? '0') . "\">
    <input type=\"hidden\" name=\"name[{$defaultLangCode}]\" id=\"hiddenNameField\" value=\"" . htmlspecialchars($singleNameValue) . "\">

    <div class=\"modal-body edit-service-modal\">
        <div id=\"clientError\" class=\"alert alert-danger\" role=\"alert\" style=\"display:none;\"></div>

        <!-- Section: Basic Info -->
        <div class=\"form-section\">
            <div class=\"section-header\">
                <i class=\"fa fa-info-circle\"></i> Basic Information
            </div>

        <div class=\"form-group\">
                <label for=\"svcName\">Service Name <span class=\"required\">*</span></label>
                <input type=\"text\" class=\"form-control\" id=\"svcName\" value=\"" . htmlspecialchars($singleNameValue) . "\" required placeholder=\"Enter service name\">
        </div>

            <div class=\"form-group\">
                <label>Category <span class=\"required\">*</span></label>
                <select class=\"form-control\" id=\"category\" name=\"category\" required>";
    foreach ($categories as $category) {
        $selected = ($serviceInfo['category_id'] == $category['category_id']) ? "selected" : "";
        $return .= "<option value=\"{$category['category_id']}\" {$selected}>" . htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') . "</option>";
    }
$return .= "</select>
        </div>

                <div class=\"form-group\">
                    <label>Service Type</label>
                    <select class=\"form-control\" id=\"package\" name=\"package\" required>";
$packageOptions = ['1' => 'Default', '2' => 'Package', '3' => 'Custom Comments', '4' => 'Custom Comments Package'];
    foreach ($packageOptions as $value => $label) {
        $selected = ($serviceInfo['service_package'] == $value) ? "selected" : "";
        $return .= "<option value=\"{$value}\" {$selected}>{$label}</option>";
    }
$return .= "</select>
                </div>
            </div>

        <!-- Section: Provider Settings -->
        <div class=\"form-section\">
            <div class=\"section-header\">
                <i class=\"fa fa-server\"></i> Provider Settings
            </div>

            <div class=\"row\">
                <div class=\"col-md-6\">
                <div class=\"form-group\">
                    <label>Mode</label>
                    <select class=\"form-control\" id=\"serviceMode\" name=\"mode\" required>
                            <option value=\"1\" " . ($serviceInfo['service_api'] == 0 ? 'selected' : '') . ">Manual</option>
                        <option value=\"2\" " . ($serviceInfo['service_api'] != 0 ? 'selected' : '') . ">Automatic (API)</option>
                    </select>
                </div>
            </div>
                <div class=\"col-md-6\" id=\"providerWrap\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">
                    <div class=\"form-group\">
                        <label>Provider</label>
                        <select class=\"form-control\" name=\"provider\" id=\"provider\">";
$return .= "<option value=\"0\">Select provider...</option>";
    foreach ($providers as $provider) {
        $selected = ($serviceInfo['service_api'] == $provider['id']) ? "selected" : "";
        $return .= "<option value=\"{$provider['id']}\" {$selected}>" . htmlspecialchars($provider['api_name']) . "</option>";
    }
$return .= "</select>
                    </div>
                    </div>
                </div>

            <div id=\"autoMode\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">";

// Pre-render the service dropdown if we have provider services
if (!empty($providerServices)) {
    $return .= "<div class=\"form-group\" id=\"provider_service\">
                    <label>Provider Service <span class=\"required\">*</span></label>
                    <select class=\"form-control\" name=\"service\" id=\"apiServiceSelect\">";
    foreach ($providerServices as $ps) {
        $selected = ($ps['service'] == $serviceInfo['api_service']) ? 'selected' : '';
        $return .= "<option value=\"{$ps['service']}\"
                        data-rate=\"{$ps['rate']}\"
                        data-min=\"{$ps['min']}\"
                        data-max=\"{$ps['max']}\"
                        data-currency=\"" . htmlspecialchars($providerCurrency) . "\"
                        data-refill=\"" . ($ps['refill'] ? '1' : '0') . "\"
                        data-cancel=\"" . ($ps['cancel'] ? '1' : '0') . "\"
                        {$selected}>[{$ps['service']}] " . htmlspecialchars($ps['name']) . "</option>";
    }
    $return .= "</select>
                    <small class=\"text-muted\" id=\"selectedServiceInfo\"></small>
                </div>";
} else if ($isApiMode) {
    // Fallback: show loading state
    $return .= "<div id=\"provider_service\">
                    <div class=\"form-group\">
                        <label>Provider Service</label>
                        <select class=\"form-control is-loading\" disabled>
                            <option>Loading services...</option>
                        </select>
                    </div>
                </div>";
} else {
    $return .= "<div id=\"provider_service\"></div>";
}

$return .= "
                <div class=\"row\">
                    <div class=\"col-sm-4\">
                    <div class=\"form-group\">
                        <label>Dripfeed</label>
                        <select class=\"form-control\" id=\"dripfeed\" name=\"dripfeed\">
                                <option value=\"1\" " . ($serviceInfo['service_dripfeed'] == 1 ? 'selected' : '') . ">Disabled</option>
                                <option value=\"2\" " . ($serviceInfo['service_dripfeed'] == 2 ? 'selected' : '') . ">Enabled</option>
                        </select>
                    </div>
                </div>
                    <div class=\"col-sm-4\">
                        <div class=\"form-group\">
                            <label>Refill</label>
                            <select class=\"form-control\" id=\"refillSelect\" name=\"refill_type\"" . (!$providerCaps['refill'] ? ' disabled' : '') . ">
                                <option value=\"1\" " . ($serviceInfo['refill_type'] == 1 ? 'selected' : '') . ">Disabled</option>
                                <option value=\"2\" " . ($serviceInfo['refill_type'] == 2 && $providerCaps['refill'] ? 'selected' : '') . ">Enabled</option>
                            </select>
                            <small class=\"help-block text-warning\" id=\"refillHint\">" . (!$providerCaps['refill'] ? 'Provider does not support refill' : '') . "</small>
                        </div>
                    </div>
                    <div class=\"col-sm-4\">
                        <div class=\"form-group\">
                            <label>Cancel</label>
                            <select class=\"form-control\" id=\"cancelSelect\" name=\"cancel_type\"" . (!$providerCaps['cancel'] ? ' disabled' : '') . ">
                                <option value=\"1\" " . ($serviceInfo['cancel_type'] == 1 ? 'selected' : '') . ">Disabled</option>
                                <option value=\"2\" " . ($serviceInfo['cancel_type'] == 2 && $providerCaps['cancel'] ? 'selected' : '') . ">Enabled</option>
                            </select>
                            <small class=\"help-block text-warning\" id=\"cancelHint\">" . (!$providerCaps['cancel'] ? 'Provider does not support cancel' : '') . "</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section: Pricing -->
        <div class=\"form-section pricing-section\">
            <div class=\"section-header\">
                <i class=\"fa fa-dollar-sign\"></i> Pricing
                <div class=\"auto-price-toggle\" id=\"autoPriceToggleWrap\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">
                    <label class=\"toggle-label\">Auto-calculate</label>
                    <label class=\"modern-switch\">
                        <input id=\"priceCheckbox\" type=\"checkbox\" name=\"auto_price\" {$autoChecked}>
                        <span class=\"switch-slider\"></span>
                    </label>
                    </div>
            </div>";

// Show provider price info if available
if ($selectedServiceData) {
    $providerRate = $selectedServiceData['rate'];
    $convertedRate = $providerRate;
    if (!empty($providerCurrency) && isset($currMap[$providerCurrency])) {
        $convertedRate = $providerRate * $currMap[$providerCurrency]['inv'];
    }
    $providerSymbol = isset($currMap[$providerCurrency]) ? $currMap[$providerCurrency]['symbol'] : '';
    $return .= "<div class=\"provider-price-info\" id=\"providerPriceInfo\">
                    <span class=\"label\">Provider rate:</span>
                    <span class=\"value\">{$providerSymbol}" . number_format($providerRate, 4) . " <span class=\"ccode\">{$providerCurrency}</span></span>";
    if ($providerCurrency !== ($defaultCurrency['name'] ?? '')) {
        $return .= "<span class=\"converted\">≈ {$siteSymbol}" . number_format($convertedRate, 4) . "</span>";
    }
    $return .= "</div>";
}

$return .= "
            <div id=\"priceManualWrap\" style=\"{$manualDisplay}\">
                <div class=\"form-group\">
                    <label>Rate per 1000 <span class=\"required\">*</span></label>
                    <div class=\"input-group price-input-group\">
                        <span class=\"input-group-addon\">{$siteSymbol}</span>
                        <input type=\"text\" class=\"form-control\" id=\"priceInput\" name=\"price\" value=\"" . htmlspecialchars($serviceInfo['service_price']) . "\" placeholder=\"0.0000\">
                    </div>
                </div>
                </div>

            <div id=\"priceAutoWrap\" class=\"auto-price-wrap\" style=\"{$autoDisplay}\">
                <div class=\"row\">
                    <div class=\"col-sm-4\">
                        <div class=\"form-group\">
                            <label>Fixed Amount</label>
                            <div class=\"input-group\">
                                <span class=\"input-group-addon\">{$siteSymbol}</span>
                                <input type=\"text\" class=\"form-control\" id=\"fixedAmountInput\" name=\"fix_amount_increment\" value=\"" . htmlspecialchars($serviceInfo['fix_amount_increment'] ?? '0') . "\" placeholder=\"0.00\">
                        </div>
                            <small class=\"text-muted\">Add fixed amount to provider rate</small>
                    </div>
                        </div>
                    <div class=\"col-sm-4\">
                        <div class=\"form-group\">
                            <label>Percentage</label>
                            <div class=\"input-group\">
                                <input type=\"number\" class=\"form-control\" id=\"percentInput\" name=\"percentage_increment\" value=\"" . htmlspecialchars($serviceInfo['percentage_increment'] ?? '0') . "\" placeholder=\"0\" min=\"0\" step=\"1\">
                                <span class=\"input-group-addon\">%</span>
                    </div>
                            <small class=\"text-muted\">Add percentage markup</small>
                        </div>
                    </div>
                    <div class=\"col-sm-4\">
                        <div class=\"form-group\">
                            <label>Calculated Price</label>
                        <div class=\"calculated-price-display\">
                                <span class=\"currency-symbol\">{$siteSymbol}</span>
                                <strong id=\"calculatedPriceDisplay\">0.00</strong>
                            </div>
                            <input type=\"hidden\" id=\"calculatedPrice\" name=\"calculated_price\" value=\"\">
                        <input type=\"hidden\" id=\"priceApiInput\" name=\"price_api\" value=\"\">
                    </div>
                </div>
                </div>
            </div>
        </div>

        <!-- Section: Quantity Limits -->
        <div class=\"form-section\">
            <div class=\"section-header\">
                <i class=\"fa fa-sort-numeric-up\"></i> Quantity Limits
        </div>

        <div class=\"row\">
                <div class=\"col-md-6\">
                    <div class=\"form-group\">
                        <div class=\"limit-header\">
                            <label>Minimum Order <span class=\"required\">*</span></label>
                            <div class=\"auto-sync-toggle auto-switch\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">
                                <label class=\"sync-switch\">
                                    <input id=\"minPriceCheckbox\" type=\"checkbox\" name=\"auto_min\" " . ($serviceInfo['sync_min'] == 1 ? 'checked' : '') . ">
                                    <span>Sync</span>
                                </label>
                    </div>
                </div>
                        <input type=\"number\" class=\"form-control\" id=\"minPriceInput\" name=\"min\" value=\"" . htmlspecialchars($serviceInfo['service_min']) . "\" " . ($serviceInfo['sync_min'] == 1 ? 'readonly' : '') . ">
                        <small class=\"text-muted auto-provider\" id=\"providerMin\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">Provider: " . ($selectedServiceData ? number_format($selectedServiceData['min']) : '-') . "</small>
            </div>
                    </div>
                <div class=\"col-md-6\">
                    <div class=\"form-group\">
                        <div class=\"limit-header\">
                            <label>Maximum Order <span class=\"required\">*</span></label>
                            <div class=\"auto-sync-toggle auto-switch\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">
                                <label class=\"sync-switch\">
                                    <input id=\"maxPriceCheckbox\" type=\"checkbox\" name=\"auto_max\" " . ($serviceInfo['sync_max'] == 1 ? 'checked' : '') . ">
                                    <span>Sync</span>
                                </label>
                </div>
            </div>
                        <input type=\"number\" class=\"form-control\" id=\"maxPriceInput\" name=\"max\" value=\"" . htmlspecialchars($serviceInfo['service_max']) . "\" " . ($serviceInfo['sync_max'] == 1 ? 'readonly' : '') . ">
                        <small class=\"text-muted auto-provider\" id=\"providerMax\" style=\"" . ($serviceInfo['service_api'] == 0 ? 'display:none' : '') . "\">Provider: " . ($selectedServiceData ? number_format($selectedServiceData['max']) : '-') . "</small>
        </div>
                </div>
            </div>
        </div>

        <!-- Section: Advanced Settings -->
        <div class=\"form-section advanced-section\">
            <div class=\"section-header collapsible\" data-toggle=\"collapse\" data-target=\"#advancedSettings\">
                <i class=\"fa fa-cog\"></i> Advanced Settings
                <i class=\"fa fa-chevron-down toggle-icon\"></i>
            </div>
            <div class=\"collapse\" id=\"advancedSettings\">
                <div class=\"row\">
                    <div class=\"col-md-4\">
        <div class=\"form-group\">
                            <label>Deny Link Duplicates</label>
            <select class=\"form-control\" id=\"deny_duplicates\" name=\"deny_duplicates\">
                                <option value=\"0\" " . (($serviceInfo['deny_duplicates'] ?? 0) == 0 ? 'selected' : '') . ">No</option>
                                <option value=\"1\" " . (($serviceInfo['deny_duplicates'] ?? 0) == 1 ? 'selected' : '') . ">Yes</option>
            </select>
        </div>
            </div>
                    <div class=\"col-md-4\">
                        <div class=\"form-group\">
                            <label>Quantity Increment</label>
                            <input type=\"number\" class=\"form-control\" id=\"qty_increment\" name=\"qty_increment\" value=\"" . htmlspecialchars($serviceInfo['qty_increment'] ?? '') . "\" min=\"1\" step=\"1\" placeholder=\"e.g. 100\">
                        </div>
                    </div>
                    <div class=\"col-md-4\">
                        <div class=\"form-group\">
                            <label>Overflow %</label>
                            <input type=\"number\" class=\"form-control\" id=\"overflow_pct\" name=\"overflow_pct\" value=\"" . htmlspecialchars($serviceInfo['overflow_pct'] ?? '') . "\" min=\"0\" step=\"0.01\" placeholder=\"0.00\">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class=\"modal-footer\">
        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Cancel</button>
        <button type=\"submit\" class=\"btn btn-primary\">
            <i class=\"fa fa-save\"></i> Update Service
        </button>
    </div>
</form>";

/* ===== CSS ===== */
$return .= <<<CSS
<style>
/* Edit Service Modal - Modern Clean Design */
.edit-service-modal {
    background: #f3f4f6;
    padding: 0 !important;
    max-height: 75vh;
    overflow-y: auto;
}

/* Scrollbar Styling */
.edit-service-modal::-webkit-scrollbar {
    width: 8px;
}
.edit-service-modal::-webkit-scrollbar-track {
    background: #f1f1f1;
}
.edit-service-modal::-webkit-scrollbar-thumb {
    background: #c1c1c1;
    border-radius: 4px;
}
.edit-service-modal::-webkit-scrollbar-thumb:hover {
    background: #a8a8a8;
}

.form-section {
    background: #fff;
    border-radius: 12px;
    padding: 24px;
    margin: 20px;
    box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
    border: 1px solid #e5e7eb;
    transition: box-shadow 0.2s ease;
}

.form-section:hover {
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}

.form-section:first-child {
    margin-top: 20px;
}

.section-header {
    font-size: 16px;
    font-weight: 700;
    color: #111827;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #f3f4f6;
    display: flex;
    align-items: center;
    gap: 10px;
}

.section-header i {
    color: #4f46e5;
    font-size: 18px;
    width: 24px;
    text-align: center;
}

.section-header.collapsible {
    cursor: pointer;
    user-select: none;
}

.section-header .toggle-icon {
    margin-left: auto;
    color: #9ca3af;
    transition: transform 0.2s;
    font-size: 14px;
}

.section-header.collapsed .toggle-icon {
    transform: rotate(-90deg);
}

.edit-service-modal .form-group {
    margin-bottom: 20px;
}

.edit-service-modal .form-group:last-child {
    margin-bottom: 0;
}

.edit-service-modal .form-group label {
    display: block;
    font-weight: 600;
    color: #374151;
    margin-bottom: 8px;
    font-size: 14px;
}

.edit-service-modal .form-group label .required {
    color: #dc2626;
    margin-left: 2px;
}

.edit-service-modal .form-control {
    display: block;
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 14px;
    line-height: 1.5;
    color: #111827;
    background-color: #fff;
    background-clip: padding-box;
    transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
    height: 42px; /* Consistent height */
}

.edit-service-modal .form-control:focus {
    border-color: #4f46e5;
    outline: 0;
    box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
}

.edit-service-modal .form-control::placeholder {
    color: #9ca3af;
}

.edit-service-modal .form-control:disabled, .edit-service-modal .form-control[readonly] {
    background-color: #f9fafb;
    color: #6b7280;
    border-color: #e5e7eb;
    opacity: 1;
}

/* Input Groups */
.edit-service-modal .input-group {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    width: 100%;
}

.edit-service-modal .input-group-addon {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 10px 12px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.5;
    color: #6b7280;
    text-align: center;
    white-space: nowrap;
    background-color: #f9fafb;
    border: 1px solid #d1d5db;
    border-radius: 8px 0 0 8px;
    border-right: 0;
    min-width: 40px;
    flex-shrink: 0;
}

.edit-service-modal .input-group .form-control {
    position: relative;
    flex: 1 1 auto;
    width: 1%;
    min-width: 0;
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}

.edit-service-modal .input-group .form-control:focus {
    z-index: 3;
}

.edit-service-modal .input-group .input-group-addon:last-child {
    border-left: 0;
    border-right: 1px solid #d1d5db;
    border-radius: 0 8px 8px 0;
}

.edit-service-modal .input-group .form-control:first-child {
    border-radius: 8px 0 0 8px;
}

/* Pricing Section Specifics */
.pricing-section .section-header {
    justify-content: space-between;
}

.auto-price-toggle {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #f3f4f6;
    padding: 4px 10px;
    border-radius: 20px;
}

.auto-price-toggle .toggle-label {
    color: #4b5563;
    font-size: 13px;
    font-weight: 600;
    margin: 0;
}

.provider-price-info {
    background-color: #eff6ff;
    border: 1px solid #bfdbfe;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.provider-price-info .label {
    color: #1e40af;
    font-weight: 600;
    font-size: 13px;
}

.provider-price-info .value {
    color: #1e3a8a;
    font-weight: 700;
    font-size: 16px;
}

.provider-price-info .ccode {
    background-color: #2563eb;
    color: #fff;
    font-size: 11px;
    padding: 2px 6px;
    border-radius: 4px;
    font-weight: 600;
    margin-left: 4px;
}

.provider-price-info .converted {
    color: #64748b;
    font-size: 13px;
    font-weight: 500;
}

.auto-price-wrap {
    background-color: #f8fafc;
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    padding: 20px;
    margin-top: 15px;
}

.calculated-price-display {
    background-color: #ecfdf5;
    border: 1px solid #86efac;
    color: #065f46;
    border-radius: 8px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-weight: 700;
    font-size: 18px;
}

.calculated-price-display .currency-symbol {
    font-size: 14px;
    opacity: 0.8;
}

/* Modern Switch */
.modern-switch {
    position: relative;
    display: inline-block;
    width: 40px;
    height: 22px;
    margin: 0;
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
    background-color: #cbd5e1;
    transition: .3s;
    border-radius: 22px;
}

.switch-slider:before {
    position: absolute;
    content: "";
    height: 16px;
    width: 16px;
    left: 3px;
    bottom: 3px;
    background-color: white;
    transition: .3s;
    border-radius: 50%;
    box-shadow: 0 1px 2px rgba(0,0,0,0.2);
}

.modern-switch input:checked + .switch-slider {
    background-color: #4f46e5;
}

.modern-switch input:checked + .switch-slider:before {
    transform: translateX(18px);
}

/* Quantity Limits */
.limit-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}

.sync-switch {
    display: flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    font-size: 13px;
    color: #4b5563;
    margin: 0;
}

.sync-switch input[type="checkbox"] {
    width: 16px;
    height: 16px;
    border-radius: 4px;
    accent-color: #4f46e5;
    cursor: pointer;
}

/* Text Helpers */
.text-muted {
    color: #6b7280 !important;
    font-size: 12px;
    margin-top: 4px;
    display: block;
}

.text-warning {
    color: #d97706 !important;
    font-size: 12px;
    margin-top: 4px;
    display: block;
}

/* Select2 Customization */
.select2-container--default .select2-selection--single {
    height: 42px !important;
    border: 1px solid #d1d5db !important;
    border-radius: 8px !important;
    outline: none;
}

.select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 40px !important;
    padding-left: 12px !important;
    color: #111827 !important;
}

.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 40px !important;
}

.select2-dropdown {
    border-color: #d1d5db !important;
    border-radius: 8px !important;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
    overflow: hidden;
}

.select2-search--dropdown .select2-search__field {
    border-radius: 6px !important;
    padding: 8px !important;
}

/* Modal Footer */
#editServiceForm .modal-footer {
    background: #fff;
    border-top: 1px solid #e5e7eb;
    padding: 16px 24px;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    position: sticky;
    bottom: 0;
    z-index: 10;
}

#editServiceForm .modal-footer .btn {
    padding: 10px 20px;
    font-weight: 600;
    border-radius: 8px;
    font-size: 14px;
    transition: all 0.2s;
}

#editServiceForm .modal-footer .btn-default {
    background-color: #fff;
    border: 1px solid #d1d5db;
    color: #374151;
}

#editServiceForm .modal-footer .btn-default:hover {
    background-color: #f9fafb;
    border-color: #9ca3af;
}

#editServiceForm .modal-footer .btn-primary {
    background-color: #4f46e5;
    border: 1px solid #4f46e5;
    color: #fff;
}

#editServiceForm .modal-footer .btn-primary:hover {
    background-color: #4338ca;
    border-color: #4338ca;
    box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.2);
}

/* Responsive */
@media (max-width: 768px) {
    .form-section {
        padding: 16px;
        margin: 15px;
    }

    .provider-price-info {
        flex-direction: column;
        align-items: flex-start;
    }

    .col-sm-4 {
        margin-bottom: 15px;
    }

    .col-sm-4:last-child {
        margin-bottom: 0;
    }
}
</style>
CSS;

$capsUrl = site_url("admin/services/provider-capabilities");
$baseUrl = rtrim(site_url(), '/').'/';

// Currency map for JS
$defName = $defaultCurrency['name'] ?? '';
$defSymbol = $defaultCurrency['symbol'] ?? '';
$currencyMapJson = json_encode($currMap, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
$defNameEsc = htmlspecialchars($defName, ENT_QUOTES, 'UTF-8');
$defSymbolEsc = htmlspecialchars($defSymbol, ENT_QUOTES, 'UTF-8');

// Embed provider services data for JS to use
$providerServicesJson = json_encode($providerServices, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);

$return .= "<script>
window.CURRENCY_MAP = {$currencyMapJson};
window.DEFAULT_CURRENCY = { name: \"{$defNameEsc}\", symbol: \"{$defSymbolEsc}\" };
window.PROVIDER_SERVICES = {$providerServicesJson};
window.PROVIDER_CURRENCY = " . json_encode($providerCurrency) . ";
window.INITIAL_API_SERVICE_ID = " . json_encode($serviceInfo['api_service']) . ";
</script>";

/* ===== JavaScript ===== */
$return .= <<<JS
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
(function(){
    'use strict';

    // State
    var providerMinMax = { min: null, max: null };
    var isInitialized = false;

    // Helpers
    function toFloat(x) { var n = parseFloat(x); return isNaN(n) ? 0 : n; }
    function isAutoMode() { return $('#serviceMode').val() === '2'; }
    function hasValidSelection() {
        return isAutoMode() && $('#provider').val() && $('#provider').val() !== '0' &&
               $('[name="service"]').length && $('[name="service"]').val();
    }

    // Sync hidden name field with visible input
    function syncNameField() {
        $('#hiddenNameField').val($('#svcName').val().trim());
    }

    // Calculate auto price
    function calculatePrice() {
        if (!$('#priceCheckbox').is(':checked')) return;

        var basePrice = toFloat($('#priceApiInput').val());
        var fixedAmount = toFloat($('#fixedAmountInput').val());
        var percentValue = toFloat($('#percentInput').val());
            var percentAmount = basePrice * (percentValue / 100);
            var totalPrice = basePrice + fixedAmount + percentAmount;

        if (totalPrice < 0.01) totalPrice = 0.01;

            $('#calculatedPrice').val(totalPrice.toFixed(4));
            $('#calculatedPriceDisplay').text(totalPrice.toFixed(2));
        }

    // Convert provider rate to default currency
    function convertToDefault(rate, providerCurrency) {
        var map = window.CURRENCY_MAP || {};
        var def = window.DEFAULT_CURRENCY || { name: '', symbol: '' };
        var r = toFloat(rate);
        var cur = (providerCurrency || '').trim();

        if (!cur || !map[cur]) return { converted: r, label: '' };
        if (cur === def.name) return { converted: r, label: '' };

        var inv = toFloat(map[cur].inv) || 1;
        var converted = r * inv;
        return { converted: converted, label: (def.symbol || '') + converted.toFixed(4) };
    }

    // Update provider price display
    function updateProviderPriceUI(rate, currency) {
        var res = convertToDefault(rate, currency);
        $('#priceApiInput').val(res.converted.toFixed(4));

        var \$info = $('#providerPriceInfo');
        if (rate !== null && rate !== undefined && isAutoMode()) {
            var map = window.CURRENCY_MAP || {};
            var providerSymbol = map[currency] ? map[currency].symbol : '';
            var html = '<span class="label">Provider rate:</span>' +
                       '<span class="value">' + providerSymbol + toFloat(rate).toFixed(4) +
                       ' <span class="ccode">' + (currency || '') + '</span></span>';
            if (currency && currency !== (window.DEFAULT_CURRENCY.name || '')) {
                html += '<span class="converted">≈ ' + (window.DEFAULT_CURRENCY.symbol || '') + res.converted.toFixed(4) + '</span>';
            }
            \$info.html(html).show();
        } else {
            \$info.hide();
        }

        calculatePrice();
    }

    // Update from selected service
    function updateFromSelectedService() {
        var \$sel = $('[name="service"]');
        if (!\$sel.length) return;

        var \$opt = \$sel.find('option:selected');
        if (!\$opt.length || !\$opt.val()) return;

        var rate = \$opt.data('rate');
        var currency = \$opt.data('currency') || window.PROVIDER_CURRENCY;
        var pmin = \$opt.data('min');
        var pmax = \$opt.data('max');
        var refill = \$opt.data('refill');
        var cancel = \$opt.data('cancel');

        providerMinMax.min = pmin;
        providerMinMax.max = pmax;

        $('#providerMin').text('Provider: ' + (pmin ? Number(pmin).toLocaleString() : '-'));
        $('#providerMax').text('Provider: ' + (pmax ? Number(pmax).toLocaleString() : '-'));

        // Update min/max if synced
        if ($('#minPriceCheckbox').is(':checked')) $('#minPriceInput').val(pmin);
        if ($('#maxPriceCheckbox').is(':checked')) $('#maxPriceInput').val(pmax);

        updateProviderPriceUI(rate, currency);
        updateCapabilities(refill, cancel);
        applyModeVisibility();

        // Show selected service info
        $('#selectedServiceInfo').text('[' + \$opt.val() + '] Min: ' + pmin + ' | Max: ' + pmax);
    }

    // Update refill/cancel capabilities
    function updateCapabilities(refill, cancel) {
        var refillEnabled = (refill == 1 || refill === true || refill === 'true');
        var cancelEnabled = (cancel == 1 || cancel === true || cancel === 'true');

        if (!refillEnabled) {
            $('#refillSelect').val('1').prop('disabled', true);
            $('#refillHint').text('Provider does not support refill');
        } else {
            $('#refillSelect').prop('disabled', false);
            $('#refillHint').text('');
        }

        if (!cancelEnabled) {
            $('#cancelSelect').val('1').prop('disabled', true);
            $('#cancelHint').text('Provider does not support cancel');
        } else {
            $('#cancelSelect').prop('disabled', false);
            $('#cancelHint').text('');
        }
    }

    // Apply mode visibility
    function applyModeVisibility() {
        var isAuto = isAutoMode();

        $('#autoMode').toggle(isAuto);
        $('#providerWrap').toggle(isAuto);
        $('.auto-switch').toggle(isAuto);
        $('.auto-provider').toggle(isAuto);

        if (!isAuto) {
            $('#autoPriceToggleWrap').hide();
            $('#providerPriceInfo').hide();
        } else if (hasValidSelection()) {
                $('#autoPriceToggleWrap').show();
            } else {
                $('#autoPriceToggleWrap').hide();
        }
    }

    // Fetch provider services (fallback if not pre-loaded)
    function fetchProviderServices(providerId, callback) {
        $('#provider_service').html('<div class="form-group"><label>Provider Service</label><select class="form-control is-loading" disabled><option>Loading...</option></select></div>');

        $.ajax({
            url: '{$baseUrl}admin/ajax_data',
            type: 'POST',
            data: { action: 'providers_list', provider: providerId },
            dataType: 'html',
            success: function(html) {
                $('#provider_service').html(html);
                initSelect2OnService();
                if (callback) callback();
            },
            error: function() {
                $('#provider_service').html('<div class="alert alert-danger">Could not load services.</div>');
            }
        });
    }

    // Initialize Select2 on service dropdown
    function initSelect2OnService() {
        var \$sel = $('[name="service"]');
        if (\$sel.length && !\$sel.hasClass('select2-hidden-accessible')) {
            \$sel.select2({
                placeholder: 'Choose a service',
                width: '100%',
                dropdownParent: $('#editServiceForm'),
                templateResult: function(state) {
                    if (!state.id) return state.text;
                    var \$el = $(state.element);
                    return $('<span>' + state.text + ' <small class="text-muted">(' +
                             (\$el.data('min') || 0) + ' - ' + (\$el.data('max') || 0) + ')</small></span>');
                }
            });
        }
    }

    // Form validation
    function validateForm() {
        var errors = [];
        var svcName = $('#svcName').val().trim();

        if (!svcName) errors.push('Service name is required.');
        if (!$('#category').val()) errors.push('Category is required.');

        var priceVal = toFloat($('#priceInput').val());
        if ($('#priceCheckbox').is(':checked')) {
            var calcVal = toFloat($('#calculatedPrice').val());
            if (calcVal > 0) {
                $('#priceInput').val(calcVal.toFixed(4));
            } else if (priceVal <= 0) {
                errors.push('Price must be positive.');
            }
        } else if (priceVal <= 0) {
            errors.push('Price must be positive.');
        }

        var minVal = toFloat($('#minPriceInput').val());
        var maxVal = toFloat($('#maxPriceInput').val());
        if (minVal <= 0) errors.push('Minimum order must be positive.');
        if (maxVal <= 0) errors.push('Maximum order must be positive.');
        if (minVal > maxVal) errors.push('Minimum cannot exceed maximum.');

        if (isAutoMode()) {
            if (!$('#provider').val() || $('#provider').val() === '0') {
                errors.push('Provider is required in API mode.');
            }
            if (!$('[name="service"]').val()) {
                errors.push('Provider service is required in API mode.');
            }
        }

        return errors;
    }

    // Event bindings
    $(document).ready(function() {
        // Initialize Select2
        $('#category, #provider').select2({
            width: '100%',
            dropdownParent: $('#editServiceForm')
        });

        // Initialize service Select2 if pre-loaded
        if ($('#apiServiceSelect').length) {
            initSelect2OnService();
            // Trigger initial update
            setTimeout(function() {
                updateFromSelectedService();
            }, 100);
        }

        applyModeVisibility();

        // Sync name field
        $('#svcName').on('input', syncNameField);

        // Price checkbox toggle
        $('#priceCheckbox').on('change', function() {
            var \$manual = $('#priceManualWrap');
            var \$auto = $('#priceAutoWrap');

            if (this.checked) {
                \$manual.hide();
                \$auto.show();
                calculatePrice();
            } else {
                \$auto.hide();
                \$manual.show();
            }
        });

        // Auto-calculate on input
        $('#fixedAmountInput, #percentInput').on('input', calculatePrice);

        // Min/Max sync toggles
        $('#minPriceCheckbox').on('change', function() {
            $('#minPriceInput').prop('readonly', this.checked);
            if (this.checked && providerMinMax.min !== null) {
                $('#minPriceInput').val(providerMinMax.min);
            }
        });

        $('#maxPriceCheckbox').on('change', function() {
            $('#maxPriceInput').prop('readonly', this.checked);
            if (this.checked && providerMinMax.max !== null) {
                $('#maxPriceInput').val(providerMinMax.max);
            }
        });

        // Mode change
        $('#serviceMode').on('change', function() {
            applyModeVisibility();
            if (!isAutoMode()) {
                $('#provider').val('0').trigger('change.select2');
            }
        });

        // Provider change
        $('#provider').on('change', function() {
        var providerId = $(this).val();
        if (providerId && providerId !== '0') {
            fetchProviderServices(providerId);
        } else {
                $('#provider_service').empty();
        }
        applyModeVisibility();
    });

        // Service selection change
        $(document).on('change', '[name="service"]', updateFromSelectedService);

        // Advanced section toggle
        $('.section-header.collapsible').on('click', function() {
            $(this).toggleClass('collapsed');
        });

        // Form submission - Manual AJAX to prevent duplication
        $('#editServiceForm').off('submit.editservice').on('submit.editservice', function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            var \$form = $(this);
            if (\$form.data('submitting')) return false;

            syncNameField();

            var errors = validateForm();
            if (errors.length > 0) {
                $('#clientError').html(errors.join('<br>')).show();
                $('.edit-service-modal').scrollTop(0);
                return false;
            }

            $('#clientError').hide();

            // UI Loading State
            var \$btn = \$form.find('button[type="submit"]');
            var originalBtnText = \$btn.html();
            \$btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving...');
            \$form.data('submitting', true);

            $.ajax({
                url: \$form.attr('action'),
                type: 'POST',
                data: (function () {
                    var payload = \$form.serializeArray();
                    payload.push({ name: 'csrf_token', value: window.CSRF_TOKEN || '' });
                    return \$.param(payload);
                })(),
                dataType: 'json',
                success: function(resp) {
                    if (resp.s === 'success' || resp.t === 'success') {
                        if (resp.r) window.location.href = resp.r;
                        else window.location.reload();
                    } else {
                        var msg = resp.m || resp.message || 'An error occurred';
                        $('#clientError').html(msg).show();
                        $('.edit-service-modal').scrollTop(0);
                        \$btn.prop('disabled', false).html(originalBtnText);
                        \$form.data('submitting', false);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Edit service submit error:', error);
                    $('#clientError').html('Connection error. Please try again.').show();
                    $('.edit-service-modal').scrollTop(0);
                    \$btn.prop('disabled', false).html(originalBtnText);
                    \$form.data('submitting', false);
                }
            });
        });

        // Initial calculations
        if ($('#priceCheckbox').is(':checked')) {
        calculatePrice();
        }

        isInitialized = true;
    });
})();
</script>
JS;

    // Consolidate response
    $response = [
        's' => "1",
        'content' => $return,
        'title' => $title
    ];

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($response, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit();
