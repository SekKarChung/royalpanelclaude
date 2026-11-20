<?php
//edit_service.php - Improved version with pre-fetched provider data and better UX
ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', '0'); // log, never display
ini_set('log_errors', 1);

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

// ---- Pre-compute pieces for the form ----
$e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$isApi = ($serviceInfo['service_api'] != 0);
$apiHide = $isApi ? '' : 'display:none';

$categoryOptions = '';
foreach ($categories as $category) {
    $sel = ($serviceInfo['category_id'] == $category['category_id']) ? 'selected' : '';
    $categoryOptions .= '<option value="' . (int) $category['category_id'] . '" ' . $sel . '>' . $e($category['category_name']) . '</option>';
}

$providerOptions = '<option></option>'; // empty placeholder option (hidden from the list by select2)
foreach ($providers as $provider) {
    $sel = ($serviceInfo['service_api'] == $provider['id']) ? 'selected' : '';
    $providerOptions .= '<option value="' . (int) $provider['id'] . '" ' . $sel . '>' . $e($provider['api_name']) . '</option>';
}

// Provider service dropdown (pre-rendered when the catalogue is available)
if (!empty($providerServices)) {
    $serviceSelectHtml = '<div class="form-group" id="provider_service"><label>Service</label><select class="form-control" name="service" id="apiServiceSelect">';
    foreach ($providerServices as $ps) {
        $sel = ($ps['service'] == $serviceInfo['api_service']) ? 'selected' : '';
        $serviceSelectHtml .= '<option value="' . $e($ps['service']) . '"'
            . ' data-rate="' . $e($ps['rate']) . '"'
            . ' data-min="' . $e($ps['min']) . '"'
            . ' data-max="' . $e($ps['max']) . '"'
            . ' data-currency="' . $e($providerCurrency) . '"'
            . ' data-refill="' . ($ps['refill'] ? '1' : '0') . '"'
            . ' data-cancel="' . ($ps['cancel'] ? '1' : '0') . '" ' . $sel . '>'
            . $e($ps['service']) . ' - ' . $e($ps['name']) . '</option>';
    }
    $serviceSelectHtml .= '</select></div>';
} elseif ($isApi) {
    $serviceSelectHtml = '<div id="provider_service"><div class="form-group"><label>Service</label><select class="form-control is-loading" disabled><option>Loading services...</option></select></div></div>';
} else {
    $serviceSelectHtml = '<div id="provider_service"></div>';
}

$cancelVal = ($serviceInfo['cancel_type'] == 2) ? '2' : '1';
$refillVal = ($serviceInfo['refill_type'] == 2) ? '2' : '1';
$cancelSyncOn = $isApi && (($cancelVal === '2') === (bool) $providerCaps['cancel']);
$refillSyncOn = $isApi && (($refillVal === '2') === (bool) $providerCaps['refill']);
$qtyIncValue = (int) ($serviceInfo['qty_increment'] ?? 0);
$qtyLocked = ($qtyIncValue <= 0);
$minSync = ($serviceInfo['sync_min'] == 1);
$readonlyMin = ($serviceInfo['sync_min'] == 1) ? 'readonly' : '';
$readonlyMax = ($serviceInfo['sync_max'] == 1) ? 'readonly' : '';
$minLocked = $readonlyMin ? 'is-locked' : '';
$maxLocked = $readonlyMax ? 'is-locked' : '';
$qtyLockedClass = ($qtyIncValue <= 0) ? 'is-locked' : '';
$qtyReadonly = ($qtyIncValue <= 0) ? 'readonly' : '';
$maxSync = ($serviceInfo['sync_max'] == 1);

$providerRateSub = '';
if ($selectedServiceData) {
    $providerRateSub = '&asymp; ' . number_format((float) $selectedServiceData['rate'], 4) . ' ' . $e($providerCurrency);
}
$providerMinText = $selectedServiceData ? number_format((float) $selectedServiceData['min']) : '-';
$providerMaxText = $selectedServiceData ? number_format((float) $selectedServiceData['max']) : '-';

$selA = static function (bool $on): string {
    return $on ? 'selected' : '';
};
$chk = static function (bool $on): string {
    return $on ? 'checked' : '';
};
$secretVal = $e($serviceInfo['service_secret'] ?? '2');
$wantUserVal = $e($serviceInfo['want_username'] ?? '1');
$speedVal = $e($serviceInfo['service_speed'] ?? '1');
$refillTimeVal = $e($serviceInfo['refill_time'] ?? '0');
$csrfVal = $e($_SESSION['csrf_token'] ?? '');
$nameVal = $e($singleNameValue);
$langLabel = $e($defaultLangCode ?: 'en');
$langBadge = ucfirst($langLabel);
if ($langLabel === 'en') { $langBadge = 'English'; }
$priceVal = $e($serviceInfo['service_price']);
$fixVal = $e($serviceInfo['fix_amount_increment'] ?? '0');
$pctVal = $e($serviceInfo['percentage_increment'] ?? '0');
$overflowVal = $e($serviceInfo['overflow_pct'] ?? '0');
$siteSymbolEsc = $e($siteSymbol);
$dripVal = ($serviceInfo['service_dripfeed'] == 2) ? 2 : 1;
$denyVal = (int) ($serviceInfo['deny_duplicates'] ?? 0);
$minVal = $e($serviceInfo['service_min']);
$maxVal = $e($serviceInfo['service_max']);
$packageVal = $e($serviceInfo['service_package']);

// Build the form HTML
$return = <<<HTML
<form class="form" action="{$actionUrl}" method="post" data-xhr="true" id="editServiceForm" novalidate>
    <input type="hidden" name="csrf_token" value="{$csrfVal}">
    <input type="hidden" name="id" value="{$serviceInfo['service_id']}">
    <input type="hidden" name="secret" value="{$secretVal}">
    <input type="hidden" name="want_username" value="{$wantUserVal}">
    <input type="hidden" name="speed" value="{$speedVal}">
    <input type="hidden" name="refill_time" value="{$refillTimeVal}">
    <input type="hidden" name="package" value="{$packageVal}">
    <input type="hidden" name="name[{$defaultLangCode}]" id="hiddenNameField" value="{$nameVal}">
    <input type="hidden" name="cancel_type" id="cancelType" value="{$cancelVal}">
    <input type="hidden" name="refill_type" id="refillType" value="{$refillVal}">
    <input type="hidden" name="calculated_price" id="calculatedPrice" value="">
    <input type="hidden" name="price_api" id="priceApiInput" value="">

    <div class="modal-body edit-service-modal">
        <div id="clientError" class="alert alert-danger" role="alert" style="display:none;"></div>

        <!-- 1. Service name -->
        <div class="form-group">
            <label for="svcName">Service name <span class="lang-badge">{$langBadge}</span></label>
            <input type="text" class="form-control" id="svcName" value="{$nameVal}" required placeholder="Enter service name">
        </div>

        <!-- 2. Category -->
        <div class="form-group">
            <label for="category">Category</label>
            <select class="form-control" id="category" name="category" required>{$categoryOptions}</select>
        </div>

        <!-- 3. Mode / Provider / Service / Drip-feed -->
        <div class="mode-box">
            <div class="form-group">
                <label for="serviceMode">Mode</label>
                <select class="form-control" id="serviceMode" name="mode" required>
                    <option value="2" {$selA($isApi)}>Auto</option>
                    <option value="1" {$selA(!$isApi)}>Manual</option>
                </select>
            </div>
            <div class="form-group" id="providerWrap" style="{$apiHide}">
                <label for="provider">Provider</label>
                <select class="form-control" name="provider" id="provider">{$providerOptions}</select>
            </div>
            <div id="autoMode" style="{$apiHide}">{$serviceSelectHtml}</div>
            <div class="form-group">
                <label for="dripfeed">Drip-feed</label>
                <select class="form-control" id="dripfeed" name="dripfeed">
                    <option value="2" {$selA($dripVal === 2)}>Allow</option>
                    <option value="1" {$selA($dripVal === 1)}>Disallow</option>
                </select>
            </div>
        </div>

        <!-- 4. Cancel -->
        <div class="form-group">
            <label>Cancel <i class="fa fa-info-circle info-i" title="Allow customers to request cancellation. Synced from the provider when the switch is on."></i></label>
            <div class="field-row">
                <select class="form-control" id="cancelSelect">
                    <option value="1">Disallow</option>
                    <option value="2">Allow</option>
                </select>
                <label class="sw auto-switch" style="{$apiHide}" title="Sync with provider"><input type="checkbox" id="cancelSync" {$chk($cancelSyncOn)}><span class="sw-slider"></span></label>
            </div>
            <small class="help-block text-warning" id="cancelHint"></small>
        </div>

        <!-- 5. Rate per 1000 -->
        <div class="form-group">
            <label>Rate per 1000</label>
            <div class="field-row">
                <div class="rate-box" id="priceAutoWrap" style="{$autoDisplay}">
                    <div class="rate-cell"><span class="cell-label">Fixed, {$siteSymbolEsc}</span><input type="text" id="fixedAmountInput" name="fix_amount_increment" value="{$fixVal}" placeholder="0"></div>
                    <div class="rate-cell"><span class="cell-label">Percent, %</span><input type="number" id="percentInput" name="percentage_increment" value="{$pctVal}" placeholder="0" min="0" step="1"></div>
                    <div class="rate-cell rate-calc"><strong id="calculatedPriceDisplay">0.0000</strong><small id="providerRateSub">{$providerRateSub}</small></div>
                </div>
                <div class="rate-box rate-manual" id="priceManualWrap" style="{$manualDisplay}">
                    <div class="rate-cell"><span class="cell-label">Price, {$siteSymbolEsc}</span><input type="text" id="priceInput" name="price" value="{$priceVal}" placeholder="0.0000"></div>
                </div>
                <label class="sw" id="autoPriceToggleWrap" style="{$apiHide}" title="Auto-calculate from provider rate"><input id="priceCheckbox" type="checkbox" name="auto_price" {$autoChecked}><span class="sw-slider"></span></label>
            </div>
        </div>

        <!-- 6. Min / Max order -->
        <div class="limits-row">
            <div class="form-group">
                <label>Min order</label>
                <div class="field-row">
                    <div class="lim-box {$minLocked}" id="minBox">
                        <input type="number" id="minPriceInput" name="min" value="{$minVal}" {$readonlyMin}>
                        <small class="auto-provider" id="providerMin" style="{$apiHide}">{$providerMinText}</small>
                    </div>
                    <label class="sw auto-switch" style="{$apiHide}" title="Sync with provider"><input id="minPriceCheckbox" type="checkbox" name="auto_min" {$chk($minSync)}><span class="sw-slider"></span></label>
                </div>
            </div>
            <div class="form-group">
                <label>Max order</label>
                <div class="field-row">
                    <div class="lim-box {$maxLocked}" id="maxBox">
                        <input type="number" id="maxPriceInput" name="max" value="{$maxVal}" {$readonlyMax}>
                        <small class="auto-provider" id="providerMax" style="{$apiHide}">{$providerMaxText}</small>
                    </div>
                    <label class="sw auto-switch" style="{$apiHide}" title="Sync with provider"><input id="maxPriceCheckbox" type="checkbox" name="auto_max" {$chk($maxSync)}><span class="sw-slider"></span></label>
                </div>
            </div>
        </div>

        <!-- 7. Sync service status -->
        <div class="auto-switch" style="{$apiHide}">
            <div class="sync-status">
                <label class="sw"><input type="checkbox" id="statusSync" name="sync_status" value="1" checked><span class="sw-slider"></span></label>
                <span>Sync service status with provider</span>
            </div>
        </div>

        <!-- 8. Deny link duplicates -->
        <div class="form-group">
            <label for="deny_duplicates">Deny link duplicates <i class="fa fa-info-circle info-i" title="Reject a new order when the same link already has an active order for this service."></i></label>
            <select class="form-control" id="deny_duplicates" name="deny_duplicates">
                <option value="0" {$selA($denyVal === 0)}>No</option>
                <option value="1" {$selA($denyVal === 1)}>Yes</option>
            </select>
        </div>

        <!-- 9. Increment -->
        <div class="form-group">
            <label>Increment <i class="fa fa-info-circle info-i" title="Orders must be a multiple of this quantity. Leave the switch on for no restriction."></i></label>
            <div class="field-row">
                <div class="lim-box {$qtyLockedClass}" id="qtyBox">
                    <input type="number" id="qty_increment" name="qty_increment" value="{$qtyIncValue}" min="0" step="1" {$qtyReadonly}>
                    <small>0</small>
                </div>
                <label class="sw" title="No increment restriction"><input type="checkbox" id="qtyLock" {$chk($qtyLocked)}><span class="sw-slider"></span></label>
            </div>
        </div>

        <!-- 10. Overflow -->
        <div class="form-group">
            <label for="overflow_pct">Overflow, %</label>
            <input type="number" class="form-control" id="overflow_pct" name="overflow_pct" value="{$overflowVal}" min="0" step="0.01" placeholder="0">
        </div>

        <!-- 11. Refill -->
        <div class="refill-box">
            <div class="refill-row">
                <label class="sw"><input type="checkbox" id="refillToggle" {$chk($refillVal === '2')}><span class="sw-slider"></span></label>
                <span class="refill-title">Refill</span>
                <i class="fa fa-refresh refill-icon"></i>
            </div>
            <div class="auto-switch" style="{$apiHide}">
                <div class="refill-row">
                    <label class="sw"><input type="checkbox" id="refillSync" {$chk($refillSyncOn)}><span class="sw-slider"></span></label>
                    <span class="refill-title">Sync with provider</span>
                </div>
            </div>
            <div class="form-group auto-switch" style="{$apiHide}">
                <label>Refill by provider</label>
                <select class="form-control" id="refillProviderSelect" disabled>
                    <option value="1">Disallow</option>
                    <option value="2">Allow</option>
                </select>
            </div>
            <small class="help-block text-warning" id="refillHint"></small>
        </div>
    </div>

    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save changes</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>
HTML;

/* ===== CSS ===== */
$return .= <<<CSS
<style>
/* Edit Service modal — compact layout */
.edit-service-modal { background:#fff; padding:16px 14px !important; max-height:72vh; overflow-y:auto; }
.edit-service-modal::-webkit-scrollbar { width:8px; }
.edit-service-modal::-webkit-scrollbar-thumb { background:#c1c1c1; border-radius:4px; }
.edit-service-modal .form-group { margin-bottom:16px; }
.edit-service-modal .form-group > label,
.edit-service-modal .limits-row label:not(.sw) { display:block; font-weight:600; color:#212529; font-size:13px; margin-bottom:6px; }
.edit-service-modal .lang-badge { display:inline-block; background:#6c757d; color:#fff; font-size:10px; font-weight:600; padding:2px 7px; border-radius:10px; margin-left:4px; vertical-align:middle; }
.edit-service-modal .info-i { color:#343a40; font-size:12px; margin-left:3px; cursor:help; }
.edit-service-modal .form-control { display:block; width:100%; height:38px; border:1px solid #ced4da; border-radius:4px; padding:6px 10px; font-size:14px; color:#212529; background-color:#fff; box-shadow:none; }
.edit-service-modal .form-control:focus { border-color:#6ea0d8; outline:0; box-shadow:0 0 0 2px rgba(61,115,184,.15); }
.edit-service-modal .form-control:disabled,
.edit-service-modal .form-control[readonly] { background-color:#e9ecef; color:#6c757d; opacity:1; }
.edit-service-modal textarea.form-control { height:auto; }

/* Mode / provider / service / drip-feed group */
.edit-service-modal .mode-box { background:#ececec; border:1px solid #d9d9d9; border-radius:4px; padding:14px 12px 4px; margin-bottom:16px; }
.edit-service-modal .mode-box .form-group > label { font-weight:700; }

/* Row with control + switch */
.edit-service-modal .field-row { display:flex; align-items:center; gap:10px; }
.edit-service-modal .field-row > .form-control,
.edit-service-modal .field-row > .lim-box,
.edit-service-modal .field-row > .rate-box { flex:1 1 auto; min-width:0; }

/* Switch */
.edit-service-modal .sw { position:relative; display:inline-block; width:40px; height:22px; margin:0; flex:0 0 40px; cursor:pointer; }
.edit-service-modal .sw input { position:absolute; opacity:0; width:0; height:0; }
.edit-service-modal .sw-slider { position:absolute; inset:0; background:#c9ced4; border-radius:22px; transition:background .15s; }
.edit-service-modal .sw-slider:before { content:""; position:absolute; left:3px; top:3px; width:16px; height:16px; background:#fff; border-radius:50%; transition:transform .15s; }
.edit-service-modal .sw input:checked + .sw-slider { background:#3d73b8; }
.edit-service-modal .sw input:checked + .sw-slider:before { transform:translateX(18px); }
.edit-service-modal .sw input:disabled + .sw-slider { opacity:.6; cursor:not-allowed; }

/* Rate per 1000 */
.edit-service-modal .rate-box { display:flex; border:1px solid #ced4da; border-radius:4px; overflow:hidden; background:#fff; }
.edit-service-modal .rate-cell { position:relative; flex:1 1 0; min-width:0; padding:16px 10px 4px; border-right:1px solid #ced4da; }
.edit-service-modal .rate-cell:last-child { border-right:0; }
.edit-service-modal .rate-cell .cell-label { position:absolute; top:3px; left:10px; font-size:10px; color:#6c757d; }
.edit-service-modal .rate-cell input { width:100%; border:0; outline:0; background:transparent; font-size:14px; padding:0 0 4px; height:24px; color:#212529; }
.edit-service-modal .rate-cell.rate-calc { background:#f1f3f5; display:flex; flex-direction:column; justify-content:center; padding:6px 10px; }
.edit-service-modal .rate-calc strong { font-size:14px; font-weight:500; color:#495057; }
.edit-service-modal .rate-calc small { font-size:10px; color:#8a9099; }
.edit-service-modal .rate-manual .rate-cell { padding-top:16px; }

/* Min / Max / Increment boxes */
.edit-service-modal .limits-row { display:flex; gap:14px; }
.edit-service-modal .limits-row > .form-group { flex:1 1 0; min-width:0; }
.edit-service-modal .lim-box { border:1px solid #ced4da; border-radius:4px; background:#fff; padding:6px 10px; min-height:44px; display:flex; flex-direction:column; justify-content:center; }
.edit-service-modal .lim-box input { border:0; outline:0; background:transparent; width:100%; font-size:14px; padding:0; height:22px; color:#212529; }
.edit-service-modal .lim-box small { font-size:10px; color:#8a9099; line-height:1.1; }
.edit-service-modal .lim-box.is-locked { background:#e9ecef; }
.edit-service-modal .lim-box.is-locked input { color:#6c757d; }

/* Sync status row */
.edit-service-modal .sync-status { display:flex; align-items:center; gap:10px; margin:-4px 0 16px; font-size:13px; font-weight:600; color:#212529; }

/* Refill box */
.edit-service-modal .refill-box { border:1px solid #d9d9d9; border-radius:4px; background:#ececec; padding:10px 12px 8px; margin-bottom:6px; }
.edit-service-modal .refill-row { display:flex; align-items:center; gap:10px; margin-bottom:10px; }
.edit-service-modal .refill-title { font-weight:700; font-size:13px; color:#212529; }
.edit-service-modal .refill-icon { margin-left:auto; color:#495057; }
.edit-service-modal .refill-box .form-group > label { font-weight:700; }

/* Footer */
#editServiceForm .modal-footer { padding:12px 14px; border-top:1px solid #e5e5e5; text-align:left; background:#fff; }
#editServiceForm .modal-footer .btn { border-radius:4px; font-size:14px; padding:6px 14px; font-weight:600; }
#editServiceForm .modal-footer .btn-primary { background:#3d73b8; border-color:#3d73b8; }
#editServiceForm .modal-footer .btn-primary:hover { background:#325f9a; border-color:#325f9a; }
#editServiceForm .modal-footer .btn-default { background:#fff; border:1px solid #ced4da; color:#212529; }

/* Select2 */
#editServiceForm .select2-container { width:100% !important; }
#editServiceForm .select2-container--default .select2-selection--single { height:38px; border:1px solid #ced4da; border-radius:4px; background:#fff; }
#editServiceForm .select2-container--default .select2-selection--single .select2-selection__rendered { line-height:36px; padding-left:10px; color:#212529; font-size:14px; }
#editServiceForm .select2-container--default .select2-selection--single .select2-selection__arrow { height:36px; }
#editServiceForm .select2-dropdown { border:1px solid #ced4da; border-radius:4px; }
#editServiceForm .select2-container.ta-active .select2-selection--single { cursor:text; }
#editServiceForm .select2-container .ta-caret { display:inline-block; width:1px; height:18px; background:#212529; vertical-align:middle; margin-right:1px; animation:taBlink 1s steps(1) infinite; }
@keyframes taBlink { 50% { opacity:0; } }
/* Search box stays focusable (type-to-search) but is not shown */
#editServiceForm .select2-search--dropdown { position:absolute; width:1px; height:1px; padding:0; margin:0; overflow:hidden; opacity:0; pointer-events:none; }
#editServiceForm .select2-search--dropdown .select2-search__field { width:1px; height:1px; padding:0; border:0; }
#editServiceForm .select2-results__option { font-size:13px; }
.edit-service-modal .help-block { margin:4px 0 0; font-size:12px; }
.edit-service-modal .is-loading { opacity:.6; }

@media (max-width:480px) { .edit-service-modal .limits-row { flex-direction:column; gap:0; } }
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
window.PROVIDER_CAPS = " . json_encode(['refill' => (bool) $providerCaps['refill'], 'cancel' => (bool) $providerCaps['cancel']]) . ";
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
            $('#calculatedPriceDisplay').text(totalPrice.toFixed(4));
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

        if (rate !== null && rate !== undefined && isAutoMode()) {
            $('#providerRateSub').text('\u2248 ' + toFloat(rate).toFixed(4) + ' ' + (currency || ''));
        } else {
            $('#providerRateSub').text('');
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

        $('#providerMin').text(pmin ? Number(pmin).toLocaleString() : '-');
        $('#providerMax').text(pmax ? Number(pmax).toLocaleString() : '-');

        // Update min/max if synced
        if ($('#minPriceCheckbox').is(':checked')) $('#minPriceInput').val(pmin);
        if ($('#maxPriceCheckbox').is(':checked')) $('#maxPriceInput').val(pmax);

        updateProviderPriceUI(rate, currency);
        updateCapabilities(refill, cancel);
        applyModeVisibility();

    }

    // Provider capabilities (what the selected provider service supports)
    var caps = window.PROVIDER_CAPS || { refill: true, cancel: true };

    function updateCapabilities(refill, cancel) {
        caps.refill = (refill == 1 || refill === true || refill === 'true');
        caps.cancel = (cancel == 1 || cancel === true || cancel === 'true');
        applyCaps();
    }

    // Cancel / refill follow the provider while their "sync" switch is on
    function applyCaps() {
        var auto = isAutoMode();

        var cSync = auto && $('#cancelSync').is(':checked');
        if (cSync) { $('#cancelType').val(caps.cancel ? '2' : '1'); }
        $('#cancelSelect').val($('#cancelType').val()).prop('disabled', cSync);
        $('#cancelHint').text(auto && !caps.cancel ? 'Provider does not support cancel' : '');

        var rSync = auto && $('#refillSync').is(':checked');
        if (rSync) {
            $('#refillType').val(caps.refill ? '2' : '1');
            $('#refillToggle').prop('checked', caps.refill);
        }
        $('#refillToggle').prop('disabled', rSync);
        $('#refillProviderSelect').val(caps.refill ? '2' : '1');
        $('#refillHint').text(auto && !caps.refill ? 'Provider does not support refill' : '');
    }

    // Apply mode visibility
    function applyModeVisibility() {
        var isAuto = isAutoMode();

        $('#autoMode').toggle(isAuto);
        $('#providerWrap').toggle(isAuto);
        $('.auto-switch').toggle(isAuto);
        $('.auto-provider').toggle(isAuto);

        if (!isAuto) {
            // Manual services can always edit their limits
            $('#minPriceInput, #maxPriceInput').prop('readonly', false);
            $('#minBox, #maxBox').removeClass('is-locked');
        } else {
            $('#minPriceInput').prop('readonly', $('#minPriceCheckbox').is(':checked'));
            $('#maxPriceInput').prop('readonly', $('#maxPriceCheckbox').is(':checked'));
            $('#minBox').toggleClass('is-locked', $('#minPriceCheckbox').is(':checked'));
            $('#maxBox').toggleClass('is-locked', $('#maxPriceCheckbox').is(':checked'));
        }
        applyCaps();

        if (!isAuto) {
            $('#autoPriceToggleWrap').hide();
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

    // Type-to-search on a focused select2 (the search box itself is hidden by CSS)
    function enableTypeAhead(sel) {
        // Select2 4.1 no longer focuses the search box on open; do it so typing filters immediately
        var container = sel.next('.select2-container');
        sel.on('select2:open', function() {
            // Keep the shown value until the user starts typing; show a text cursor meanwhile
            var rendered = container.find('.select2-selection__rendered');
            var typing = false;
            rendered.find('.ta-caret').remove();
            rendered.prepend('<span class="ta-caret"></span>');
            container.addClass('ta-active');
            setTimeout(function() {
                var field = document.querySelector('.select2-container--open .select2-search__field');
                if (field) {
                    field.focus();
                    \$(field).off('input.ta').on('input.ta', function() {
                        if (!typing && field.value !== '') {
                            typing = true;
                            rendered.html('<span class="ta-text"></span><span class="ta-caret"></span>');
                        }
                        if (typing) { rendered.find('.ta-text').text(field.value); }
                    });
                }
            }, 0);
        });
        sel.on('select2:close', function() {
            container.removeClass('ta-active');
            sel.trigger('change.select2'); // re-render the selected option text
        });
        container.on('keydown', '.select2-selection', function(ev) {
            if (ev.ctrlKey || ev.metaKey || ev.altKey || ev.key.length !== 1) return;
            if (sel.data('select2').isOpen()) return;
            var ch = ev.key;
            ev.preventDefault();
            sel.select2('open');
            setTimeout(function() {
                var field = $('.select2-container--open .select2-search__field').last();
                field.val(ch).trigger('input');
            }, 0);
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
            enableTypeAhead(\$sel);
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
        $('#category').select2({
            width: '100%',
            dropdownParent: $('#editServiceForm')
        });
        $('#provider').select2({
            width: '100%',
            placeholder: 'Select provider',
            dropdownParent: $('#editServiceForm')
        });
        enableTypeAhead($('#category'));
        enableTypeAhead($('#provider'));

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
            $('#minBox').toggleClass('is-locked', this.checked);
            if (this.checked && providerMinMax.min !== null) {
                $('#minPriceInput').val(providerMinMax.min);
            }
        });

        $('#maxPriceCheckbox').on('change', function() {
            $('#maxPriceInput').prop('readonly', this.checked);
            $('#maxBox').toggleClass('is-locked', this.checked);
            if (this.checked && providerMinMax.max !== null) {
                $('#maxPriceInput').val(providerMinMax.max);
            }
        });

        // Mode change
        $('#serviceMode').on('change', function() {
            applyModeVisibility();
            if (!isAutoMode()) {
                $('#provider').val('').trigger('change.select2');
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

        // Cancel / refill controls
        $('#cancelSelect').on('change', function() { $('#cancelType').val(this.value); });
        $('#cancelSync, #refillSync').on('change', applyCaps);
        $('#refillToggle').on('change', function() { $('#refillType').val(this.checked ? '2' : '1'); });

        // Increment lock: on = no restriction (saved as 0)
        $('#qtyLock').on('change', function() {
            if (this.checked) { $('#qty_increment').val(0); }
            $('#qty_increment').prop('readonly', this.checked);
            $('#qtyBox').toggleClass('is-locked', this.checked);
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
                    var hasTok = payload.some(function (f) { return f.name === 'csrf_token' && f.value; });
                    if (!hasTok) { payload = payload.filter(function (f) { return f.name !== 'csrf_token'; }); payload.push({ name: 'csrf_token', value: window.CSRF_TOKEN || $('meta[name="csrf-token"]').attr('content') || '' }); }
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

        applyCaps();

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
