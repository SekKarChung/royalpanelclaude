<?php
//edit_subscriptions.php - Modern UI version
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

// Fetch categories
$categories = $conn->query("SELECT * FROM categories ORDER BY category_line")->fetchAll(PDO::FETCH_ASSOC);

// Fetch providers
$providers = $conn->query("SELECT * FROM service_api ORDER BY api_name")->fetchAll(PDO::FETCH_ASSOC);

// Get default currency
$currencyRow = $conn->prepare("SELECT * FROM currency WHERE `default` = '1'");
$currencyRow->execute();
$defaultCurrency = $currencyRow->fetch(PDO::FETCH_ASSOC);
if (!$defaultCurrency && isset($settings['site_currency'])) {
    $defaultCurrency = [
        'name'   => abcus('id', $settings['site_currency'], 'name'),
        'symbol' => abcus('id', $settings['site_currency'], 'symbol'),
    ];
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

// PRE-FETCH PROVIDER SERVICES
$providerServices = [];
$providerBalance = null;
$isApiMode = ($serviceInfo['service_api'] != 0);

if ($isApiMode && $serviceInfo['service_api'] > 0) {
    try {
        $providerInfo = null;
        foreach ($providers as $p) {
            if ($p['id'] == $serviceInfo['service_api']) {
                $providerInfo = $p;
                break;
            }
        }

        if ($providerInfo && !empty($providerInfo['api_key']) && !empty($providerInfo['api_url'])) {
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
                        'type' => $svcObj->type ?? 'Default', // Ensure type is passed
                        'refill' => isset($svcObj->refill) ? $svcObj->refill : false,
                        'cancel' => isset($svcObj->cancel) ? $svcObj->cancel : false,
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log("edit_subscriptions.php: Error fetching provider services: " . $e->getMessage());
    }
}

$providerCurrency = isset($providerBalance->currency) ? $providerBalance->currency : '';

// Get currencies for conversion
$currRows = $conn->query("SELECT name, symbol, inverse_value FROM currency")->fetchAll(PDO::FETCH_ASSOC);
$currMap = [];
foreach ($currRows as $r) {
    $currMap[$r['name']] = [
        'symbol' => $r['symbol'],
        'inv' => (float)($r['inverse_value'] ?? 1),
    ];
}

$title = "Edit Subscription (ID: " . $serviceInfo['service_id'] . ")";
$actionUrl = site_url("admin/services/edit-subscription/" . $serviceInfo['service_id']);

// Auto Price Logic
$fixInc = (float)($serviceInfo['fix_amount_increment'] ?? 0.0);
$percInc = (int)($serviceInfo['percentage_increment'] ?? 0);
$autoOn = ($fixInc > 0 || $percInc > 0);
$manualDisplay = $autoOn ? 'display:none' : '';
$autoDisplay = $autoOn ? 'display:flex' : 'display:none';
$autoChecked = $autoOn ? 'checked' : '';

// Find selected service
$selectedServiceData = null;
foreach ($providerServices as $ps) {
    if ($ps['service'] == $serviceInfo['api_service']) {
        $selectedServiceData = $ps;
        break;
    }
}

// Provider price info (for initial display)
$convertedRate = 0;
$initialCalculatedPrice = 0;
if ($selectedServiceData) {
    $convertedRate = $selectedServiceData['rate'];
    if (!empty($providerCurrency) && isset($currMap[$providerCurrency])) {
        $convertedRate = $selectedServiceData['rate'] * $currMap[$providerCurrency]['inv'];
    }
    $initialCalculatedPrice = $convertedRate + $fixInc + ($convertedRate * $percInc / 100);
    if ($initialCalculatedPrice < 0.01) $initialCalculatedPrice = 0.01;
}

// ---- Pre-compute pieces for the form ----
$e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$chk = static function (bool $on): string {
    return $on ? 'checked' : '';
};

$categoryOptions = '';
foreach ($categories as $category) {
    $sel = ($serviceInfo['category_id'] == $category['category_id']) ? 'selected' : '';
    $categoryOptions .= '<option value="' . (int) $category['category_id'] . '" ' . $sel . '>' . $e($category['category_name']) . '</option>';
}

$packages = [
    11 => 'Instagram Auto (Likes, Comments, Saves, Impressions)',
    12 => 'Instagram Auto (Views)',
    13 => 'Threads Auto (Likes, Comments, Shares, Reshares) Beta',
    14 => 'Telegram Auto (Views, Reactions, Comments, Shares)',
    19 => 'Tiktok Auto (Likes, Shares, Comments, Views)',
    15 => 'Youtube Auto (Views, Likes. Dislikes, Comments)',
    16 => 'Youtube Shorts Auto (Views, Likes, Dislikes, Comments)',
    17 => 'YouTube Streams Auto (Views, Likes, Dislikes. Comments)',
    18 => 'VK Posts Auto (Likes, Comments, Shares, Views)',
];
$packageOptions = '';
foreach ($packages as $val => $label) {
    $sel = ($serviceInfo['service_package'] == $val) ? 'selected' : '';
    $packageOptions .= '<option value="' . $val . '" ' . $sel . '>' . $e($label) . '</option>';
}

$providerOptions = '';
foreach ($providers as $provider) {
    $sel = ($serviceInfo['service_api'] == $provider['id']) ? 'selected' : '';
    $providerOptions .= '<option value="' . (int) $provider['id'] . '" ' . $sel . '>' . $e($provider['api_name']) . '</option>';
}

$isTrue = static function ($v): bool {
    return $v === true || $v === 1 || $v === '1' || $v === 'true';
};

// Service dropdown / target-id field
if (!empty($providerServices) && $serviceInfo['service_api'] != 0) {
    $serviceSelectHtml = '<div class="form-group"><label>Service</label><select class="form-control" name="service" id="apiServiceSelect">';
    foreach ($providerServices as $ps) {
        $sel = ($ps['service'] == $serviceInfo['api_service']) ? 'selected' : '';
        $serviceSelectHtml .= '<option value="' . $e($ps['service']) . '"'
            . ' data-rate="' . $e($ps['rate']) . '"'
            . ' data-min="' . $e($ps['min']) . '"'
            . ' data-max="' . $e($ps['max']) . '"'
            . ' data-type="' . $e($ps['type']) . '"'
            . ' data-currency="' . $e($providerCurrency) . '"'
            . ' data-refill="' . ($isTrue($ps['refill']) ? '1' : '0') . '"'
            . ' data-cancel="' . ($isTrue($ps['cancel']) ? '1' : '0') . '" ' . $sel . '>'
            . $e($ps['service']) . ' - ' . $e($ps['name']) . '</option>';
    }
    $serviceSelectHtml .= '</select></div>';
} elseif ($serviceInfo['service_api'] == 0) {
    $serviceSelectHtml = '<div class="form-group"><label>Target Service ID</label><input type="number" class="form-control" name="service" value="' . $e($serviceInfo['api_service']) . '" placeholder="Enter ID of the actual service (e.g. 50)"><small class="help-block text-muted">When a new post is detected, an order will be created using this service.</small></div>';
} else {
    $serviceSelectHtml = '<div class="alert alert-warning">No services loaded. Check provider settings.</div>';
}

$capsCancel = $selectedServiceData ? $isTrue($selectedServiceData['cancel']) : true;
$cancelVal = ($serviceInfo['cancel_type'] == 2) ? '2' : '1';
$cancelSyncOn = (($cancelVal === '2') === $capsCancel);

$minSync = ($serviceInfo['sync_min'] == 1);
$maxSync = ($serviceInfo['sync_max'] == 1);
$minLocked = $minSync ? 'is-locked' : '';
$maxLocked = $maxSync ? 'is-locked' : '';
$readonlyMin = $minSync ? 'readonly' : '';
$readonlyMax = $maxSync ? 'readonly' : '';

$providerRateSub = $selectedServiceData ? ('&asymp; ' . number_format((float) $selectedServiceData['rate'], 4) . ' ' . $e($providerCurrency)) : '';
$providerMinText = $selectedServiceData ? number_format((float) $selectedServiceData['min']) : '-';
$providerMaxText = $selectedServiceData ? number_format((float) $selectedServiceData['max']) : '-';

$csrfVal = $e($_SESSION['csrf_token'] ?? '');
$nameVal = $e($singleNameValue);
$langLabel = $e($defaultLangCode ?: 'en');
$langBadge = ($langLabel === 'en') ? 'English' : ucfirst($langLabel);
$siteSymbolEsc = $e($siteSymbol);
$priceVal = $e($serviceInfo['service_price']);
$fixVal = $e($serviceInfo['fix_amount_increment'] ?? '0');
$pctVal = $e($serviceInfo['percentage_increment'] ?? '0');
$overflowVal = $e($serviceInfo['overflow_pct'] ?? '0');
$minVal = $e($serviceInfo['service_min']);
$maxVal = $e($serviceInfo['service_max']);
$denyVal = (int) ($serviceInfo['deny_duplicates'] ?? 0);
$qtyIncVal = $e($serviceInfo['qty_increment'] ?? '');
$calcInit = number_format($initialCalculatedPrice, 4, '.', '');
$convInit = number_format($convertedRate, 4, '.', '');
$secretVal = $e($serviceInfo['service_secret'] ?? '2');
$wantUserVal = $e($serviceInfo['want_username'] ?? '1');
$speedVal = $e($serviceInfo['service_speed'] ?? '1');
$refillTimeVal = $e($serviceInfo['refill_time'] ?? '0');
$dripVal = $e($serviceInfo['service_dripfeed'] ?? '1');
$refillTypeVal = $e($serviceInfo['refill_type'] ?? '1');
$apiTypeVal = $e($serviceInfo['api_servicetype'] ?? 'Default');
$autoTimeVal = $e($serviceInfo['service_autotime']);
$autoPostVal = $e($serviceInfo['service_autopost']);

// Build Form
$return = <<<HTML
<form class="form" action="{$actionUrl}" method="post" id="editSubscriptionForm" novalidate>
    <input type="hidden" name="csrf_token" value="{$csrfVal}">
    <input type="hidden" name="id" value="{$serviceInfo['service_id']}">
    <input type="hidden" name="secret" value="{$secretVal}">
    <input type="hidden" name="want_username" value="{$wantUserVal}">
    <input type="hidden" name="speed" value="{$speedVal}">
    <input type="hidden" name="refill_time" value="{$refillTimeVal}">
    <input type="hidden" name="mode" value="2">
    <input type="hidden" name="dripfeed" value="{$dripVal}">
    <input type="hidden" name="cancel_type" id="cancelType" value="{$cancelVal}">
    <input type="hidden" name="refill_type" value="{$refillTypeVal}">
    <input type="hidden" name="deny_duplicates" value="{$denyVal}">
    <input type="hidden" name="qty_increment" value="{$qtyIncVal}">
    <input type="hidden" name="api_servicetype" id="apiServiceType" value="{$apiTypeVal}">
    <input type="hidden" name="calculated_price" id="calculatedPrice" value="{$calcInit}">
    <input type="hidden" name="price_api" id="priceApiInput" value="{$convInit}">
    <input type="hidden" name="name[{$defaultLangCode}]" id="hiddenNameField" value="{$nameVal}">

    <div class="modal-body edit-service-modal">
        <div id="clientError" class="alert alert-danger" role="alert" style="display:none;"></div>

        <div class="form-group">
            <label for="svcName">Service name <span class="lang-badge">{$langBadge}</span></label>
            <input type="text" class="form-control" id="svcName" value="{$nameVal}" required placeholder="Enter subscription name">
        </div>

        <div class="form-group">
            <label for="category">Category</label>
            <select class="form-control" id="category" name="category" required>{$categoryOptions}</select>
        </div>

        <div class="form-group">
            <label for="package">Subscription</label>
            <select class="form-control grey-select" id="package" name="package" required>{$packageOptions}</select>
        </div>

        <div class="mode-box">
            <div class="form-group">
                <label>Mode</label>
                <select class="form-control grey-select" disabled><option>Auto</option></select>
            </div>
            <div class="form-group">
                <label for="provider">Provider</label>
                <select class="form-control" name="provider" id="provider">{$providerOptions}</select>
            </div>
            <div id="provider_service">{$serviceSelectHtml}</div>
        </div>

        <div class="form-group">
            <label>Cancel <i class="fa fa-info-circle info-i" title="Allow customers to request cancellation. Synced from the provider when the switch is on."></i></label>
            <div class="field-row">
                <select class="form-control" id="cancelSelect">
                    <option value="1">Disallow</option>
                    <option value="2">Allow</option>
                </select>
                <label class="sw" title="Sync with provider"><input type="checkbox" id="cancelSync" {$chk($cancelSyncOn)}><span class="sw-slider"></span></label>
            </div>
            <small class="help-block text-warning" id="cancelHint"></small>
        </div>

        <div class="form-group">
            <label>Rate per 1000</label>
            <div class="field-row">
                <div class="rate-box" id="priceAutoWrap" style="{$autoDisplay}">
                    <div class="rate-cell"><span class="cell-label">Fixed, {$siteSymbolEsc}</span><input type="text" id="fixedAmountInput" name="fix_amount_increment" value="{$fixVal}" placeholder="0"></div>
                    <div class="rate-cell"><span class="cell-label">Percent, %</span><input type="number" id="percentInput" name="percentage_increment" value="{$pctVal}" placeholder="0" min="0" step="1"></div>
                    <div class="rate-cell rate-calc"><strong id="calculatedPriceDisplay">{$calcInit}</strong><small id="providerRateSub">{$providerRateSub}</small></div>
                </div>
                <div class="rate-box rate-manual" id="priceManualWrap" style="{$manualDisplay}">
                    <div class="rate-cell"><span class="cell-label">Price, {$siteSymbolEsc}</span><input type="text" id="priceInput" name="price" value="{$priceVal}" placeholder="0.0000"></div>
                </div>
                <label class="sw" id="autoPriceToggleWrap" title="Auto-calculate from provider rate"><input id="priceCheckbox" type="checkbox" name="auto_price" {$autoChecked}><span class="sw-slider"></span></label>
            </div>
        </div>

        <div id="unlimited">
            <div class="limits-row">
                <div class="form-group">
                    <label>Min order</label>
                    <div class="field-row">
                        <div class="lim-box {$minLocked}" id="minBox">
                            <input type="number" id="minPriceInput" name="min" value="{$minVal}" {$readonlyMin}>
                            <small class="auto-provider" id="providerMin">{$providerMinText}</small>
                        </div>
                        <label class="sw auto-switch" title="Sync with provider"><input id="minPriceCheckbox" type="checkbox" name="auto_min" {$chk($minSync)}><span class="sw-slider"></span></label>
                    </div>
                </div>
                <div class="form-group">
                    <label>Max order</label>
                    <div class="field-row">
                        <div class="lim-box {$maxLocked}" id="maxBox">
                            <input type="number" id="maxPriceInput" name="max" value="{$maxVal}" {$readonlyMax}>
                            <small class="auto-provider" id="providerMax">{$providerMaxText}</small>
                        </div>
                        <label class="sw auto-switch" title="Sync with provider"><input id="maxPriceCheckbox" type="checkbox" name="auto_max" {$chk($maxSync)}><span class="sw-slider"></span></label>
                    </div>
                </div>
            </div>
        </div>

        <div id="limited" style="display:none">
            <div class="limits-row">
                <div class="form-group"><label>Package price ({$siteSymbolEsc})</label><input type="text" class="form-control" name="limited_price" value="{$priceVal}"></div>
                <div class="form-group"><label>Package time (days)</label><input type="text" class="form-control" name="autotime" value="{$autoTimeVal}"></div>
            </div>
            <div class="limits-row">
                <div class="form-group"><label>Posts amount</label><input type="text" class="form-control" name="autopost" value="{$autoPostVal}"></div>
                <div class="form-group"><label>Order amount</label><input type="text" class="form-control" name="limited_min" value="{$minVal}"></div>
            </div>
        </div>

        <div class="sync-status">
            <label class="sw"><input type="checkbox" id="statusSync" name="sync_status" value="1" checked><span class="sw-slider"></span></label>
            <span>Sync service status with provider</span>
        </div>

        <div class="form-group">
            <label for="overflow_pct">Overflow, %</label>
            <input type="number" class="form-control" id="overflow_pct" name="overflow_pct" value="{$overflowVal}" min="0" step="0.01" placeholder="0">
        </div>
    </div>

    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save changes</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    </div>
</form>
HTML;

// Include styles
$return .= <<<CSS
<style>
/* Edit Subscription modal — compact layout */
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

.edit-service-modal .grey-select, .edit-service-modal select.form-control:disabled { background-color:#e9ecef; color:#495057; }
.edit-service-modal .text-muted { color:#6c757d; }
/* Footer */
#editSubscriptionForm .modal-footer { padding:12px 14px; border-top:1px solid #e5e5e5; text-align:left; background:#fff; }
#editSubscriptionForm .modal-footer .btn { border-radius:4px; font-size:14px; padding:6px 14px; font-weight:600; }
#editSubscriptionForm .modal-footer .btn-primary { background:#3d73b8; border-color:#3d73b8; }
#editSubscriptionForm .modal-footer .btn-primary:hover { background:#325f9a; border-color:#325f9a; }
#editSubscriptionForm .modal-footer .btn-default { background:#fff; border:1px solid #ced4da; color:#212529; }

/* Select2 */
#editSubscriptionForm .select2-container { width:100% !important; }
#editSubscriptionForm .select2-container--default .select2-selection--single { height:38px; border:1px solid #ced4da; border-radius:4px; background:#fff; }
#editSubscriptionForm .select2-container--default .select2-selection--single .select2-selection__rendered { line-height:36px; padding-left:10px; color:#212529; font-size:14px; }
#editSubscriptionForm .select2-container--default .select2-selection--single .select2-selection__arrow { height:36px; }
#editSubscriptionForm .select2-dropdown { border:1px solid #ced4da; border-radius:4px; }
#editSubscriptionForm .select2-search--dropdown .select2-search__field { border:1px solid #ced4da; border-radius:4px; }
#editSubscriptionForm .select2-container.ta-active .select2-selection--single { cursor:text; }
#editSubscriptionForm .select2-container .ta-caret { display:inline-block; width:1px; height:18px; background:#212529; vertical-align:middle; margin-right:1px; animation:taBlink 1s steps(1) infinite; }
@keyframes taBlink { 50% { opacity:0; } }
/* Search box stays focusable (type-to-search) but is not shown */
#editSubscriptionForm .select2-search--dropdown { position:absolute; width:1px; height:1px; padding:0; margin:0; overflow:hidden; opacity:0; pointer-events:none; }
#editSubscriptionForm .select2-search--dropdown .select2-search__field { width:1px; height:1px; padding:0; border:0; }
#editSubscriptionForm .select2-results__option { font-size:13px; }
.edit-service-modal .help-block { margin:4px 0 0; font-size:12px; }
.edit-service-modal .is-loading { opacity:.6; }

@media (max-width:480px) { .edit-service-modal .limits-row { flex-direction:column; gap:0; } }
</style>
CSS;

$capsCancelJs = $capsCancel ? 'true' : 'false';
$capsUrl = site_url("admin/services/provider-capabilities");
$baseUrl = rtrim(site_url(), '/').'/';

// Currency map for JS
$defName = $defaultCurrency['name'] ?? '';
$defSymbol = $defaultCurrency['symbol'] ?? '';
$currencyMapJson = json_encode($currMap, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
$defNameEsc = htmlspecialchars($defName, ENT_QUOTES, 'UTF-8');
$defSymbolEsc = htmlspecialchars($defSymbol, ENT_QUOTES, 'UTF-8');
$providerServicesJson = json_encode($providerServices, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);

$return .= "<script>
window.CURRENCY_MAP = {$currencyMapJson};
window.DEFAULT_CURRENCY = { name: \"{$defNameEsc}\", symbol: \"{$defSymbolEsc}\" };
window.PROVIDER_CURRENCY = \"\";
</script>";

// JS
$return .= <<<JS
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
(function(){
    'use strict';

    var providerMinMax = { min: null, max: null };
    var caps = { cancel: {$capsCancelJs} };

    function applyCaps() {
        var sync = $('#cancelSync').is(':checked');
        if (sync) { $('#cancelType').val(caps.cancel ? '2' : '1'); }
        $('#cancelSelect').val($('#cancelType').val()).prop('disabled', sync);
        $('#cancelHint').text(!caps.cancel ? 'Provider does not support cancel' : '');
    }
    var isInitialized = false;

    function toFloat(x) { var n = parseFloat(x); return isNaN(n) ? 0 : n; }
    function isAutoMode() { return true; }
    function hasValidSelection() {
        return $('#provider').val() && $('#provider').val() !== '0' &&
               $('[name="service"]').length && $('[name="service"]').val();
    }

    function syncNameField() {
        $('#hiddenNameField').val($('#svcName').val().trim());
    }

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

    function updateProviderPriceUI(rate, currency) {
        var res = convertToDefault(rate, currency);
        $('#priceApiInput').val(res.converted.toFixed(4));

        if (rate !== null && rate !== undefined) {
            $('#providerRateSub').text('\u2248 ' + toFloat(rate).toFixed(4) + ' ' + (currency || ''));
        } else {
            $('#providerRateSub').text('');
        }

        calculatePrice();
    }

    function updateFromSelectedService() {
        var \$sel = $('[name="service"]');
        if (!\$sel.length) return;

        var \$opt = \$sel.find('option:selected');
        if (!\$opt.length || !\$opt.val()) return;

        var rate = \$opt.data('rate');
        var currency = \$opt.data('currency') || '';
        var pmin = \$opt.data('min');
        var pmax = \$opt.data('max');
        var ptype = \$opt.data('type'); // Get type

        var apiType = 'Subscription';
        if (ptype === 'Subscriptions') {
            apiType = 'Subscription reselling';
        }
        $('#apiServiceType').val(apiType);

        providerMinMax.min = pmin;
        providerMinMax.max = pmax;

        $('#providerMin').text(pmin ? Number(pmin).toLocaleString() : '-');
        $('#providerMax').text(pmax ? Number(pmax).toLocaleString() : '-');
        caps.cancel = (\$opt.data('cancel') == 1);
        applyCaps();

        if ($('#minPriceCheckbox').is(':checked')) $('#minPriceInput').val(pmin);
        if ($('#maxPriceCheckbox').is(':checked')) $('#maxPriceInput').val(pmax);

        updateProviderPriceUI(rate, currency);
        applyModeVisibility();
    }

    function applyModeVisibility() {
        if (hasValidSelection()) {
            $('#autoPriceToggleWrap').show();
            if ($('#unlimited').is(':visible')) {
                $('.auto-switch, .auto-provider').show();
            }
        } else {
            $('#autoPriceToggleWrap').hide();
            $('.auto-switch, .auto-provider').hide();
        }
    }

    function fetchProviderServices(providerId) {
        $('#provider_service').html('<div class="form-group"><label>Provider Service</label><select class="form-control is-loading" disabled><option>Loading...</option></select></div>');
        $.ajax({
            url: '{$baseUrl}admin/ajax_data',
            type: 'POST',
            data: { action: 'providers_list', provider: providerId },
            dataType: 'html',
            success: function(html) {
                $('#provider_service').html(html);
                initSelect2OnService();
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

    function initSelect2OnService() {
        var \$sel = $('[name="service"]');
        if (\$sel.length && !\$sel.hasClass('select2-hidden-accessible')) {
            \$sel.select2({
                placeholder: 'Choose a service',
                width: '100%',
                dropdownParent: $('#editSubscriptionForm'),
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

    function toggleSubscriptionType() {
        var type = parseInt($("#package").val(), 10);
        // All subscription packages (11-19) are unlimited (use price/min/max)
        if (type >= 11 && type <= 19) {
            $("#unlimited").show();
            $("#limited").hide();
        } else {
            $("#unlimited").hide();
            $("#limited").show();
        }
    }

    // Check if current package is unlimited type
    function isUnlimitedPackage() {
        var type = parseInt($("#package").val(), 10);
        return (type >= 11 && type <= 19);
    }

    function validateForm() {
        var errors = [];
        var svcName = $('#svcName').val().trim();
        if (!svcName) errors.push('Subscription name is required.');
        if (!$('#category').val()) errors.push('Category is required.');
        if (!$('#provider').val() || $('#provider').val() === '0') errors.push('Provider is required.');
        if (!$('[name="service"]').val()) errors.push('Provider service is required.');

        if (isUnlimitedPackage()) {
            // Unlimited packages use price, min, max fields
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
            if (minVal <= 0) errors.push('Minimum order is required.');
            if (maxVal <= 0) errors.push('Maximum order is required.');
            if (minVal > maxVal) errors.push('Minimum cannot be greater than maximum.');
        } else {
            // Timed packages use limited_price, autotime, autopost, limited_min
            var limitedPrice = toFloat($('[name="limited_price"]').val());
            var autoTime = toFloat($('[name="autotime"]').val());
            var autoPost = toFloat($('[name="autopost"]').val());
            var limitedMin = toFloat($('[name="limited_min"]').val());

            if (limitedPrice <= 0) errors.push('Package price is required.');
            if (autoTime <= 0) errors.push('Package time (days) is required.');
            if (autoPost <= 0) errors.push('Posts amount is required.');
            if (limitedMin <= 0) errors.push('Order amount is required.');
        }

        return errors;
    }

    $(document).ready(function() {
        $('#category, #provider').select2({ width: '100%', dropdownParent: $('#editSubscriptionForm') });
        enableTypeAhead($('#category'));
        enableTypeAhead($('#provider'));

        applyModeVisibility();
        toggleSubscriptionType();

        $('#svcName').on('input', syncNameField);

        $('#priceCheckbox').on('change', function() {
            var \$manual = $('#priceManualWrap');
            var \$auto = $('#priceAutoWrap');
            if (this.checked) { \$manual.hide(); \$auto.show(); calculatePrice(); }
            else { \$auto.hide(); \$manual.show(); }
        });

        $('#fixedAmountInput, #percentInput').on('input', calculatePrice);

        $('#minPriceCheckbox').on('change', function() {
            $('#minPriceInput').prop('readonly', this.checked);
            if (this.checked && providerMinMax.min !== null) $('#minPriceInput').val(providerMinMax.min);
        });

        $('#maxPriceCheckbox').on('change', function() {
            $('#maxPriceInput').prop('readonly', this.checked);
            if (this.checked && providerMinMax.max !== null) $('#maxPriceInput').val(providerMinMax.max);
        });

        $('#package').on('change', toggleSubscriptionType);
        $('#cancelSelect').on('change', function() { $('#cancelType').val(this.value); });
        $('#cancelSync').on('change', applyCaps);
        applyCaps();
        $('#minPriceCheckbox').on('change', function() { $('#minBox').toggleClass('is-locked', this.checked); });
        $('#maxPriceCheckbox').on('change', function() { $('#maxBox').toggleClass('is-locked', this.checked); });

        $('#provider').on('change', function() {
            var providerId = $(this).val();
            if (providerId && providerId !== '0') {
                fetchProviderServices(providerId);
            } else if (providerId === '0') {
                // Manual/Local
                $('#provider_service').html(
                    '<div class="form-group">' +
                    '<label>Target Service ID <span class="required">*</span></label>' +
                    '<input type="number" class="form-control" name="service" value="" placeholder="Enter ID of the actual service (e.g. 50) to fulfill orders">' +
                    '<small class="text-muted">When a new post is detected, an order will be created using this service.</small>' +
                    '</div>'
                );
                applyModeVisibility();
            } else {
                $('#provider_service').empty();
            }
            applyModeVisibility();
        });

        $(document).on('change', '[name="service"]', updateFromSelectedService);

        $('.section-header.collapsible').on('click', function() { $(this).toggleClass('collapsed'); });

        // Form submission
        $('#editSubscriptionForm').off('submit.editsubscription').on('submit.editsubscription', function(e) {
            e.preventDefault(); e.stopImmediatePropagation();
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
            var \$btn = \$form.find('button[type="submit"]');
            var originalBtnText = \$btn.html();
            \$btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Processing...');
            \$form.data('submitting', true);

            $.ajax({
                url: \$form.attr('action'), type: 'POST', data: \$form.serialize(), dataType: 'json',
                success: function(resp) {
                    if (resp.s === 'success') { if (resp.r) window.location.href = resp.r; else window.location.reload(); }
                    else {
                        $('#clientError').html(resp.m || 'An error occurred').show();
                        $('.edit-service-modal').scrollTop(0);
                        \$btn.prop('disabled', false).html(originalBtnText);
                        \$form.data('submitting', false);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Submit error:', error);
                    var debugInfo = xhr.status + ' ' + xhr.statusText;
                    if (xhr.responseText) {
                        var cleanResponse = xhr.responseText.replace(/<[^>]*>?/gm, '').substring(0, 200);
                        debugInfo += '<br>Response: ' + cleanResponse;
                    }
                    $('#clientError').html('Connection error.<br><small>' + debugInfo + '</small>').show();
                    $('.edit-service-modal').scrollTop(0);
                    \$btn.prop('disabled', false).html(originalBtnText);
                    \$form.data('submitting', false);
                }
            });
        });

        // Initial logic if pre-loaded
        if ($('#apiServiceSelect').length) {
            initSelect2OnService();
            setTimeout(function() { updateFromSelectedService(); }, 100);
        }
        if ($('#priceCheckbox').is(':checked')) calculatePrice();

        isInitialized = true;
    });
})();
</script>
JS;

echo json_encode(['content' => $return, 'title' => $title]);
