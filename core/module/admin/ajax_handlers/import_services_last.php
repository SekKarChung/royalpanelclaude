<?php
require_once __DIR__ . '/../../../lib/provider_api_cache.php';
require_once __DIR__ . '/../../../lib/currency.php';

// Custom modal width for this step
echo '<style>
    @media (min-width: 992px) {
        #modalDiv .modal-dialog { width: 90% !important; max-width: 1200px !important; }
    }
    @media (max-width: 991px) {
        #modalDiv .modal-dialog { width: 95% !important; margin: 10px auto !important; }
    }
</style>';

ob_start();
try {
// Validate and obtain POST data
$provider_id = (int) ($_POST["provider"] ?? 0);
if ($provider_id <= 0) {
    echo '<div class="alert alert-danger">A valid provider is required.</div>';
    exit;
}

// Capture the category mapping from the form
$categoryMapping = is_array($_POST["category_mapping"] ?? null) ? $_POST["category_mapping"] : [];

// Fetch provider information
$smmapi = new SMMApi();
$stmt = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
$stmt->execute(["id" => $provider_id]);
$provider = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$provider) {
    echo '<div class="alert alert-danger">Provider not found.</div>';
    exit;
}

// Reuse the catalogue fetched in Step 2. This keeps all wizard steps on the
// same provider snapshot and avoids downloading thousands of rows twice.
$apiServices = providerApiCachedAction($smmapi, $provider, 'services', 180);

if ((is_object($apiServices) && isset($apiServices->error)) || (is_array($apiServices) && isset($apiServices['error']))) {
    $message = is_object($apiServices) ? $apiServices->error : $apiServices['error'];
    throw new RuntimeException('Provider returned an error: ' . $message);
}
if (!is_array($apiServices)) {
    throw new RuntimeException('Provider returned an invalid services list.');
}

$apiServicesById = providerServicesIndex($apiServices);
$apiServices = array_values($apiServicesById);

if (empty($apiServices)) {
    throw new RuntimeException('No services returned from the provider API. Please check the provider connection.');
}

$settingsRow = $conn->query('SELECT site_currency FROM settings WHERE id=1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
$siteCurrencyCode = function_exists('siteCurrencyCode')
    ? siteCurrencyCode()
    : (string) $conn->query('SELECT name FROM currency WHERE id=' . (int) ($settingsRow['site_currency'] ?? 0) . ' LIMIT 1')->fetchColumn();
$siteCurrencyCode = currencyNormaliseCode($siteCurrencyCode);
if ($siteCurrencyCode === '') {
    throw new RuntimeException('The Settings currency is invalid. Please select a base currency before importing services.');
}
$siteCurrencyRow = $conn->prepare("SELECT symbol FROM currency WHERE name=:code AND status='1' AND nouse='2' LIMIT 1");
$siteCurrencyRow->execute(['code' => $siteCurrencyCode]);
$siteCurrencySymbol = (string) ($siteCurrencyRow->fetchColumn() ?: $siteCurrencyCode . ' ');

// The provider balance response is the standard SMM API source of truth for
// its rate currency. It is cached separately because the catalogue is larger.
$providerBalance = providerApiCachedAction($smmapi, $provider, 'balance', 180);
$providerCurrencyCode = '';
if (is_object($providerBalance) && isset($providerBalance->currency)) {
    $providerCurrencyCode = currencyNormaliseCode($providerBalance->currency);
} elseif (is_array($providerBalance) && isset($providerBalance['currency'])) {
    $providerCurrencyCode = currencyNormaliseCode($providerBalance['currency']);
}
$currencyDetectionWarning = '';
if ($providerCurrencyCode === '') {
    $providerCurrencyCode = $siteCurrencyCode;
    $currencyDetectionWarning = 'The provider did not return a currency. Rates are being treated as ' . $siteCurrencyCode . '.';
}

$providerRates = [];
$baseRates = [];
$providerRateFactor = currencyRateByCode($conn, $providerCurrencyCode);
$siteRateFactor = currencyRateByCode($conn, $siteCurrencyCode);
foreach ($apiServicesById as $serviceId => $apiService) {
    $providerRate = is_numeric($apiService->rate ?? null) ? (float) $apiService->rate : 0.0;
    $providerRates[$serviceId] = $providerRate;
    try {
        $baseRates[$serviceId] = currencyConvertAmount($providerRate, $providerRateFactor, $siteRateFactor);
    } catch (Throwable $conversionError) {
        throw new RuntimeException(
            'Cannot convert provider currency ' . $providerCurrencyCode . ' to ' . $siteCurrencyCode . '. Check Currency settings.'
        );
    }
}

// Get services from POST - but we will not output them as hidden inputs
// They will be reconstructed from the UI by JavaScript prepareImportData
$servicesJson = $_POST["services"] ?? "[]";
$services = is_string($servicesJson) ? json_decode($servicesJson, true) : $servicesJson;
if (!is_array($services)) $services = [];

// Debug: Check if services were selected
if (empty($services)) {
    error_log(
        "[DEBUG] Services array is empty in import_services_last. POST data: " .
            print_r($_POST, true),
    );
    throw new RuntimeException('No services selected. Please go back and select services to import.');
}

// Process services to use the correct categories
$processedServices = [];
$seenServiceIds = [];
foreach ($services as $service) {
    if (!is_array($service) || empty($service['id'])) continue;
    $serviceId = (string) $service['id'];
    if (isset($seenServiceIds[$serviceId]) || !isset($apiServicesById[$serviceId])) continue;
    $seenServiceIds[$serviceId] = true;
    $serviceItem = (object) ['id' => $serviceId];
    $originalCategoryName = (string) ($apiServicesById[$serviceId]->category ?? 'Uncategorized');
    // Keep the provider category unless the admin explicitly mapped it in Step 2.
    // Without this default, Step 3 serializes every unmapped service as
    // "uncategorized" and the import creates the wrong category.
    $serviceItem->category = $originalCategoryName;
    // Apply mapping if available
    if (
        !empty($originalCategoryName) &&
        isset($categoryMapping[$originalCategoryName]) &&
        !empty($categoryMapping[$originalCategoryName])
    ) {
        $serviceItem->category = $categoryMapping[$originalCategoryName];
    }
    $processedServices[] = $serviceItem;
}

// Group by category (fallback grouping if array_group_by function is not available)
$grouped = [];
if (function_exists("array_group_by")) {
    $grouped = array_group_by($processedServices, "category");
} else {
    foreach ($processedServices as $item) {
        $cat = isset($item->category) ? $item->category : "uncategorized";
        if (!isset($grouped[$cat])) {
            $grouped[$cat] = [];
        }
        $grouped[$cat][] = $item;
    }
}

// Resolve mapped category names in one query instead of one query per group.
$categoryNamesById = [];
$mappedCategoryIds = [];
foreach (array_keys($grouped) as $groupKey) {
    if (is_numeric($groupKey)) {
        $mappedCategoryIds[] = (int) $groupKey;
    }
}
$mappedCategoryIds = array_values(array_unique(array_filter($mappedCategoryIds)));
if ($mappedCategoryIds) {
    $placeholders = implode(',', array_fill(0, count($mappedCategoryIds), '?'));
    $categoryStmt = $conn->prepare(
        "SELECT category_id, category_name FROM categories WHERE category_id IN ($placeholders)"
    );
    $categoryStmt->execute($mappedCategoryIds);
    foreach ($categoryStmt->fetchAll(PDO::FETCH_ASSOC) as $categoryRow) {
        $categoryNamesById[(int) $categoryRow['category_id']] = (string) $categoryRow['category_name'];
    }
}
?>


<style>
    :root {
      --primary-color: #3b82f6;
      --secondary-color: #1d4ed8;
      --success-color: #10b981;
      --danger-color: #ef4444;
      --warning-color: #f59e0b;
      --background-light: #f8fafc;
      --text-primary: #1e293b;
      --text-secondary: #64748b;
      --border-color: #e2e8f0;
      --radius-lg: 12px;
      --radius-md: 8px;
      --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.05);
      --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }

    .services-import,
    .services-import input,
    .services-import textarea,
    .services-import button,
    .services-import select {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
        font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
    }

    /* The import view is injected into an existing modal. Do not let its
       typography reset replace Font Awesome's icon font. */
    .services-import .fa-solid,
    .services-import .fas {
        font-family: "Font Awesome 6 Free" !important;
        font-weight: 900;
    }

    .services-import .fa-regular,
    .services-import .far {
        font-family: "Font Awesome 6 Free" !important;
        font-weight: 400;
    }

    .services-import .fa-brands,
    .services-import .fab {
        font-family: "Font Awesome 6 Brands" !important;
    }

    .services-import {
        display: flex;
        flex-direction: column;
        background: #f8fafc;
        border-radius: var(--radius-lg);
        overflow: hidden;
        border: 1px solid var(--border-color);
        box-shadow: var(--shadow-sm);
    }

    .pricing-config-container {
        padding: 20px;
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-md);
        margin: 20px 20px 0;
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    .pricing-config-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
    }

    .pricing-config-title {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        color: var(--text-primary);
        font-size: 16px;
        font-weight: 700;
    }

    .pricing-config-title i {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 8px;
        background: rgba(59, 130, 246, 0.1);
        color: var(--primary-color);
    }

    .pricing-config-description {
        margin: 5px 0 0 42px;
        color: var(--text-secondary);
        font-size: 13px;
        line-height: 1.45;
    }

    .pricing-service-count {
        flex: 0 0 auto;
        padding: 6px 10px;
        border: 1px solid #bfdbfe;
        border-radius: 999px;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .pricing-inputs-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 14px;
        max-width: 760px;
    }

    .pricing-input-wrapper {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .pricing-input-help {
        color: var(--text-secondary);
        font-size: 11px;
        line-height: 1.35;
    }

    .pricing-input-label {
        font-size: 13px;
        font-weight: 600;
        color: var(--text-secondary);
    }

    .pricing-input-field-group {
        position: relative;
        display: flex;
        align-items: center;
    }

    .pricing-input-prefix {
        position: absolute;
        left: 12px;
        color: var(--text-secondary);
        font-size: 13px;
        font-weight: 600;
    }

    .pricing-input-suffix {
        position: absolute;
        right: 12px;
        color: var(--text-secondary);
        font-size: 13px;
        font-weight: 600;
    }

    .pricing-input-field-group input {
        width: 100%;
        padding: 11px 12px;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        outline: none;
        transition: all 0.2s ease;
        font-size: 14px;
        height: auto;
    }

    .pricing-input-field-group input:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .pricing-input-field-group.prefix input {
        padding-left: 24px;
    }

    .pricing-input-field-group.suffix input {
        padding-right: 28px;
    }

    .pricing-operator {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #475569;
        font-size: 14px;
        font-weight: 700;
    }

    .pricing-summary {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 11px 12px;
        border: 1px dashed #bfdbfe;
        border-radius: var(--radius-md);
        background: rgba(239, 246, 255, 0.72);
        color: #334155;
        font-size: 12px;
    }

    .pricing-summary i { color: var(--primary-color); }
    .pricing-summary strong { color: #1d4ed8; }

    .pricing-reset-btn {
        background: #fff;
        color: var(--text-primary);
        border: 1px solid var(--border-color);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 12px;
        border-radius: var(--radius-md);
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        width: fit-content;
        height: auto;
    }

    .pricing-reset-btn:hover {
        background: var(--background-light);
        border-color: var(--text-secondary);
    }

    @media (max-width: 640px) {
        .pricing-config-header { flex-direction: column; }
        .pricing-config-description { margin-left: 0; }
        .pricing-inputs-grid { grid-template-columns: 1fr; }
        .pricing-operator { justify-self: center; }
        .pricing-service-count { align-self: flex-start; }
    }

    .services-import__scroll-wrap {
        flex: 1;
        overflow-y: auto;
        padding: 24px;
        max-height: 65vh;
        background: #fff;
    }

    .providerCategory {
        display: block;
        margin-bottom: 24px;
    }

    .services-import__category {
        background: var(--background-light);
        color: var(--text-primary);
        padding: 12px 18px;
        border-radius: var(--radius-md);
        margin-bottom: 12px;
        border: 1px solid var(--border-color);
    }

    .services-import__category-title {
        font-size: 15px;
        font-weight: 700;
    }

    .services-import__packages ul {
        display: flex;
        flex-direction: column;
        gap: 8px;
        list-style: none;
    }

    .services-import__packages li {
        display: grid;
        grid-template-columns: 1fr auto;
        align-items: center;
        gap: 1.5rem;
        padding: 16px 20px;
        background: #fff;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        transition: all 0.2s ease;
    }

    .services-import__packages li:hover {
        border-color: rgba(59, 130, 246, 0.3);
        box-shadow: var(--shadow-sm);
    }

    .service-item-info {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .service-item-info .service-name {
        font-size: 14.5px;
        font-weight: 600;
        color: var(--text-primary);
    }

    .service-info-row {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }

    .service-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 8px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: 600;
        background: #f1f5f9;
        border: 1px solid var(--border-color);
        color: var(--text-secondary);
    }

    .services-import__price {
        width: 90px !important;
        padding: 8px 12px !important;
        text-align: right;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        outline: none;
        font-size: 13px;
        font-weight: 600;
        transition: all 0.2s ease;
        height: auto;
    }

    .services-import__price:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .service-item-actions {
        display: flex;
        gap: 8px;
        align-items: center;
    }

    .services-import__packages-price-lock {
        width: 32px;
        height: 32px;
        border-radius: var(--radius-md);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s ease;
        border: 1px solid var(--border-color);
        background: #fff;
    }

    .services-import__packages-price-lock.delete {
        color: var(--danger-color);
        background: rgba(239, 68, 68, 0.04);
        border-color: rgba(239, 68, 68, 0.15);
    }

    .services-import__packages-price-lock.delete:hover {
        background: var(--danger-color);
        color: #fff;
        border-color: var(--danger-color);
    }

    .services-import__packages-price-lock.lock {
        color: var(--text-secondary);
    }

    .services-import__packages-price-lock.lock:hover {
        background: var(--background-light);
    }

    .services-import__packages-price-lock.lock.locked {
        background: rgba(59, 130, 246, 0.08);
        color: var(--primary-color);
        border-color: rgba(59, 130, 246, 0.2);
    }

    .service-edit-button {
        height: 32px;
        padding: 0 12px !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: #fff;
        color: var(--text-primary);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .service-edit-button:hover {
        background: var(--background-light);
        border-color: var(--text-secondary);
    }

    .service-edit-form {
        grid-column: 1 / -1;
        display: none;
        padding: 20px;
        background: #f8fafc;
        border-radius: var(--radius-md);
        margin-top: 12px;
        border: 1px solid var(--border-color);
        border-left: 4px solid var(--primary-color);
    }

    .service-edit-form.active {
        display: block;
    }

    .service-edit-form .form-group {
        margin-bottom: 16px;
    }

    .service-edit-form label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 600;
        color: var(--text-primary);
    }

    .service-edit-form input[type="text"],
    .service-edit-form textarea {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        font-size: 14px;
        outline: none;
        background: #fff;
    }

    .service-edit-form input[type="text"]:focus,
    .service-edit-form textarea:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .service-edit-form textarea {
        min-height: 100px;
        resize: vertical;
    }

    .service-edit-controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        width: 100%;
        margin-top: 12px;
        gap: 16px;
    }

    .checkbox-container {
        display: flex;
        gap: 16px;
        align-items: center;
    }

    .checkbox-wrapper {
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .checkbox-wrapper input[type="checkbox"] {
        width: 16px;
        height: 16px;
        cursor: pointer;
    }

    .checkbox-wrapper label {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        font-size: 13px;
        font-weight: 600;
        color: var(--text-primary);
        margin: 0;
    }

    .button-container {
        display: flex;
        gap: 8px;
    }

    .button-container .btn {
        padding: 6px 12px;
        font-size: 12px;
        font-weight: 600;
        border-radius: var(--radius-md);
    }

    .button-container .btn-primary {
        background: var(--primary-color);
        color: #fff;
        border: none;
    }

    .button-container .btn-primary:hover {
        background: var(--secondary-color);
    }

    .button-container .btn-secondary {
        background: #fff;
        color: var(--text-primary);
        border: 1px solid var(--border-color);
    }

    .button-container .btn-secondary:hover {
        background: var(--background-light);
    }

    .service-feature-icon {
        width: 22px;
        height: 22px;
        border-radius: 4px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
    }

    .icon-refill {
        background: rgba(16, 185, 129, 0.08);
        color: var(--success-color);
    }

    .icon-cancel {
        background: rgba(239, 68, 68, 0.08);
        color: var(--danger-color);
    }

    .icon-drip {
        background: rgba(245, 158, 11, 0.08);
        color: var(--warning-color);
    }

    .feature-dripfeed,
    .feature-refill,
    .feature-cancel {
        display: none;
    }

    .feature-dripfeed.active,
    .feature-refill.active,
    .feature-cancel.active {
        display: inline-flex;
    }

    .highlight {
        background: rgba(16, 185, 129, 0.05);
        transition: background 0.2s ease;
    }

    .debug-info {
        padding: 16px;
        background: var(--background-light);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        margin: 20px;
        font-size: 13px;
    }

    .dropdown-menu {
        border: 1px solid var(--border-color);
        box-shadow: var(--shadow-md);
        border-radius: var(--radius-md);
    }
</style>


<div class="services-import">
    <input type="hidden" name="price_currency" value="<?php echo htmlspecialchars($siteCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="alert alert-info" style="margin:20px 20px 0;">
        Provider rates: <strong><?php echo htmlspecialchars($providerCurrencyCode, ENT_QUOTES, 'UTF-8'); ?></strong>
        &rarr; imported service prices: <strong><?php echo htmlspecialchars($siteCurrencyCode, ENT_QUOTES, 'UTF-8'); ?></strong>.
        Conversion uses the exchange rate configured in Settings.
    </div>
    <?php if ($currencyDetectionWarning !== ''): ?>
        <div class="alert alert-warning" style="margin:10px 20px 0;"><?php echo htmlspecialchars($currencyDetectionWarning, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <!-- Debug information -->
    <?php if (empty($services) || empty($apiServices) || empty($grouped)): ?>
        <div class="debug-info">
            <p><strong>Debug Information:</strong></p>
            <p>Selected services: <?php echo count($services); ?></p>
            <p>API services: <?php echo count($apiServices); ?></p>
            <p>Grouped categories: <?php echo count($grouped); ?></p>
            <p>If these numbers are 0, please go back and select services to import.</p>
        </div>
    <?php endif; ?>


    <div class="pricing-config-container" aria-labelledby="pricing-config-title">
        <div class="pricing-config-header">
            <div>
                <h3 class="pricing-config-title" id="pricing-config-title"><i class="fa-solid fa-sliders"></i> Pricing rules</h3>
                <p class="pricing-config-description">Rates have already been converted to <?php echo htmlspecialchars($siteCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>. Apply an uplift or edit individual prices below.</p>
            </div>
            <span class="pricing-service-count"><?php echo count($processedServices); ?> selected</span>
        </div>
        <div class="pricing-inputs-grid">
            <div class="pricing-input-wrapper">
                <label class="pricing-input-label" for="raise-fixed">Fixed adjustment</label>
                <div class="pricing-input-field-group prefix">
                    <span class="pricing-input-prefix"><?php echo htmlspecialchars($siteCurrencySymbol, ENT_QUOTES, 'UTF-8'); ?></span>
                    <input type="number" placeholder="0.00" id="raise-fixed" name="fixed" min="0" step="0.01" inputmode="decimal" aria-describedby="fixed-adjustment-help">
                </div>
                <span class="pricing-input-help" id="fixed-adjustment-help">Added to each unlocked service rate.</span>
            </div>
            <div class="pricing-operator" aria-hidden="true">+</div>
            <div class="pricing-input-wrapper">
                <label class="pricing-input-label" for="raise-percent">Percentage adjustment</label>
                <div class="pricing-input-field-group suffix">
                    <input type="number" placeholder="0.00" id="raise-percent" name="percent" min="0" step="0.01" inputmode="decimal" aria-describedby="percent-adjustment-help">
                    <span class="pricing-input-suffix">%</span>
                </div>
                <span class="pricing-input-help" id="percent-adjustment-help">Calculated from the provider rate before the fixed adjustment.</span>
            </div>
        </div>
        <div class="pricing-summary" id="pricing-preview" aria-live="polite"><i class="fa-solid fa-circle-info"></i> <span>Final rate = provider rate <strong>with no adjustment</strong>.</span></div>
        <div>
            <button type="button" class="btn pricing-reset-btn"><i class="fa-solid fa-arrow-rotate-left"></i> Reset rules</button>
        </div>
    </div>

    <div class="services-import__list-wrap">
        <div class="services-import__scroll-wrap">
            <!-- Hidden inputs for category mappings -->
            <div style="display:none;">
                <?php foreach (
                    $categoryMapping
                    as $originalCatName => $targetCatId
                ) {
                    if (!empty($targetCatId)) {
                        echo '<input type="hidden" name="category_mapping[' .
                            htmlspecialchars($originalCatName) .
                            ']" value="' .
                            htmlspecialchars($targetCatId) .
                            '">';
                    }
                } ?>
            </div>

            <?php
            if (empty($grouped)) {
                echo '<div style="padding: 30px; text-align: center; color: #6c757d;">
                    <p><strong>No services found to display.</strong></p>
                    <p>Please check that you have selected services to import.</p>
                </div>';
            }

            $categoryCount = 0;
            foreach ($grouped as $category => $categoryGroup) {

                if (empty($categoryGroup)) {
                    continue;
                }

                // Determine display name for category
                $displayCategoryName = "";
                if (is_numeric($category) && isset($categoryNamesById[(int) $category])) {
                    $displayCategoryName = $categoryNamesById[(int) $category];
                }
                if (empty($displayCategoryName)) {
                    $firstService = $categoryGroup[0];
                    $firstApiService = $apiServicesById[(string) $firstService->id] ?? null;
                    if ($firstApiService) {
                        $displayCategoryName = (string) ($firstApiService->category ?? '');
                    }
                }
                if (empty($displayCategoryName)) {
                    $displayCategoryName = "Category #{$category}";
                }

                $categoryCount++;
                ?>
                <span class="providerCategory" id="providerCategory-<?php echo $categoryCount; ?>">
                    <div class="services-import__category">
                        <div class="services-import__category-title">
                            <label style="font-size:19px;"><?php echo htmlspecialchars(
                                $displayCategoryName,
                            ); ?></label>
                        </div>
                    </div>
                    <div class="services-import__packages">
                        <ul>
                            <?php
                            $serviceCount = 0;
                            foreach ($categoryGroup as $serviceItem) {
                                $apiService = $apiServicesById[(string) $serviceItem->id] ?? null;
                                if (!$apiService) {
                                    continue;
                                }

                                        $serviceCount++;

                                        // Check if the service has refill/cancel capabilities
                                        $hasRefill =
                                            isset($apiService->refill) &&
                                            $apiService->refill == true;
                                        $hasCancel =
                                            isset($apiService->cancel) &&
                                            $apiService->cancel == true;

                                        // Get the min/max values
                                        $minAmount = $apiService->min ?? 0;
                                        $maxAmount = $apiService->max ?? 0;

                                        // Get service name and description
                                        $serviceName = htmlspecialchars(
                                            $apiService->name,
                                        );
                                        $serviceDescription = htmlspecialchars(
                                            (string) ($apiService->description ?? $apiService->desc ?? ''),
                                            ENT_QUOTES,
                                            'UTF-8',
                                        );
                                        $serviceId = (string) $apiService->service;
                                        $providerServiceRate = $providerRates[$serviceId] ?? 0.0;
                                        $serviceRate = $baseRates[$serviceId] ?? 0.0;
                                        ?>
                                        <li id="providerService-<?php echo $apiService->service; ?>" data-category="<?php echo htmlspecialchars(
    $category,
); ?>" class="service-item">
                                            <div class="service-item-info">
                                                <span style="font-size:15px;" class="service-name"><?php echo htmlspecialchars(
                                                    $apiService->service,
                                                ); ?> - <?php echo $serviceName; ?></span>
                                                <div class="service-info-row">
                                                    <span class="service-badge">Min: <?php echo $minAmount; ?> - Max: <?php echo $maxAmount; ?></span>
                                                    <span class="service-badge">
                                                        Provider: <?php echo htmlspecialchars($providerCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>
                                                        <?php echo htmlspecialchars(currencyFormatExchangeRate($providerServiceRate), ENT_QUOTES, 'UTF-8'); ?>
                                                        &rarr; <?php echo htmlspecialchars($siteCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>
                                                        <?php echo htmlspecialchars(currencyFormatExchangeRate($serviceRate), ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>

                                                    <div class="service-features">
                                                        <?php if (
                                                            $hasRefill
                                                        ): ?>
                                                            <span class="service-badge feature-refill active" style="font-size:10px;font-weight:500;">
                                                                <span class="service-feature-icon icon-refill"><i class="fa-solid fa-arrows-rotate"></i></span>
                                                                Refill
                                                            </span>
                                                        <?php endif; ?>

                                                        <?php if (
                                                            $hasCancel
                                                        ): ?>
                                                            <span class="service-badge feature-cancel active" style="font-size:10px;font-weight:500;">
                                                                <span class="service-feature-icon icon-cancel"><i class="fa-solid fa-xmark"></i></span>
                                                                Cancel
                                                            </span>
                                                        <?php endif; ?>

                                                        <span class="service-badge feature-dripfeed" style="font-size:10px;font-weight:500;">
                                                            <span class="service-feature-icon icon-drip"><i class="fa-solid fa-droplet"></i></span>
                                                            Drip-feed
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="service-item-actions">
                                                <input
                                                    id="servicePriceCal<?php echo $apiService->service; ?>"
                                                    type="text"
                                                    class="services-import__price"
                                                     data-rate="<?php echo htmlspecialchars($serviceRate, ENT_QUOTES, 'UTF-8'); ?>"
                                                     data-provider-rate="<?php echo htmlspecialchars((string) $providerServiceRate, ENT_QUOTES, 'UTF-8'); ?>"
                                                     data-provider-currency="<?php echo htmlspecialchars($providerCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>"
                                                     data-price-currency="<?php echo htmlspecialchars($siteCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>"
                                                     data-service="<?php echo $apiService->service; ?>"
                                                     name="servicesList[<?php echo $apiService->service; ?>][price]"
                                                     value="<?php echo htmlspecialchars($serviceRate, ENT_QUOTES, 'UTF-8'); ?>"
                                                     aria-label="Service price in <?php echo htmlspecialchars($siteCurrencyCode, ENT_QUOTES, 'UTF-8'); ?>"
                                                >
                                                <div class="services-import__packages-price-lock delete"
                                                     data-category="<?php echo $categoryCount; ?>"
                                                     data-id="servicedelete-<?php echo $apiService->service; ?>"
                                                     data-service="<?php echo $apiService->service; ?>">
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </div>
                                                <div class="services-import__packages-price-lock lock"
                                                     data-id="servicelock-<?php echo $apiService->service; ?>"
                                                     data-service="<?php echo $apiService->service; ?>">
                                                    <i class="fa-solid fa-lock-open"></i>
                                                </div>
                                                <button type="button" class="btn btn-secondary service-edit-button"   style="font-size:12px;font-weight:600px;min-width:50px;"
                                                        data-id="serviceedit-<?php echo $apiService->service; ?>"
                                                        data-service="<?php echo $apiService->service; ?>">
                                                        <i class="fa-solid fa-pencil"></i> Edit
                                                </button>
                                            </div>

                                            <!-- Edit Form (Hidden by default) -->
                                            <div class="service-edit-form" id="serviceEditForm-<?php echo $apiService->service; ?>">
                                                <div class="form-group service-edit-full-width">
                                                    <div class="service-edit-controls service-edit-full-width">
<div class="checkbox-container">
    <!-- Drip-feed checkbox -->
    <div class="checkbox-wrapper">
        <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][dripfeed]" value="0">
        <input type="checkbox" id="dripfeed-<?php echo $apiService->service; ?>"
               class="dripfeed-checkbox"
               name="servicesList[<?php echo $apiService->service; ?>][dripfeed]" value="1">
        <label for="dripfeed-<?php echo $apiService->service; ?>">
            <span class="service-feature-icon icon-drip"><i class="fa-solid fa-droplet"></i></span>
            Drip-feed
        </label>
    </div>

    <?php if ($hasRefill): ?>
    <!-- Refill checkbox -->
    <div class="checkbox-wrapper">
        <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][refill]" value="0">
        <input type="checkbox" id="refill-<?php echo $apiService->service; ?>"
               class="refill-checkbox"
               name="servicesList[<?php echo $apiService->service; ?>][refill]" value="1"
               <?php echo $hasRefill ? "checked" : ""; ?>>
        <label for="refill-<?php echo $apiService->service; ?>">
            <span class="service-feature-icon icon-refill"><i class="fa-solid fa-arrows-rotate"></i></span>
            Refill
        </label>
    </div>
    <?php endif; ?>

    <?php if ($hasCancel): ?>
    <!-- Cancel checkbox -->
    <div class="checkbox-wrapper">
        <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][cancel]" value="0">
        <input type="checkbox" id="cancel-<?php echo $apiService->service; ?>"
               class="cancel-checkbox"
               name="servicesList[<?php echo $apiService->service; ?>][cancel]" value="1"
               <?php echo $hasCancel ? "checked" : ""; ?>>
        <label for="cancel-<?php echo $apiService->service; ?>">
            <span class="service-feature-icon icon-cancel"><i class="fa-solid fa-xmark"></i></span>
            Cancel
        </label>
    </div>
    <?php endif; ?>
</div>

<div class="button-container">
    <button type="button" class="btn btn-primary service-save-button"
            data-service="<?php echo $apiService->service; ?>">
        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Changes
    </button>
    <button type="button" class="btn btn-secondary service-cancel-button"
            data-service="<?php echo $apiService->service; ?>">
        Cancel
    </button>
</div>
</div>



                                                    <label style="margin-top:20px;" for="name-<?php echo $apiService->service; ?>">Service Name:</label>
                                                    <input type="text" id="name-<?php echo $apiService->service; ?>"
                                                           class="service-name-input"
                                                           name="servicesList[<?php echo $apiService->service; ?>][name]"
                                                           value="<?php echo $serviceName; ?>">
                                                </div>

                                                <div class="form-group service-edit-full-width">
                                                    <label for="description-<?php echo $apiService->service; ?>">Description:</label>
                                                    <textarea id="description-<?php echo $apiService->service; ?>"
                                                              class="service-description-input"
                                                              name="servicesList[<?php echo $apiService->service; ?>][description]"><?php echo $serviceDescription; ?></textarea>
                                                </div>



                                                <!-- Hidden fields to store original values -->
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][min]" value="<?php echo $minAmount; ?>">
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][max]" value="<?php echo $maxAmount; ?>">
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][service_id]" value="<?php echo $apiService->service; ?>">
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][category]" value="<?php echo htmlspecialchars(
    $category,
); ?>">

                                                <!-- Hidden fields to track if editing is complete -->
                                                <input type="hidden" class="edit-completed" name="servicesList[<?php echo $apiService->service; ?>][edit_completed]" value="0">
                                                <input type="hidden" class="original-name" value="<?php echo $serviceName; ?>">
                                                <input type="hidden" class="original-description" value="<?php echo $serviceDescription; ?>">
                                                <input type="hidden" class="original-refill" value="<?php echo $hasRefill
                                                    ? "1"
                                                    : "0"; ?>">
                                                <input type="hidden" class="original-cancel" value="<?php echo $hasCancel
                                                    ? "1"
                                                    : "0"; ?>">
                                                <input type="hidden" class="original-dripfeed" value="0">
                                            </div>
                                        </li>
                                    <?php
                            }

                            if ($serviceCount == 0) {
                                echo '<li style="padding: 15px; text-align: center; color: #6c757d;">No services found in this category.</li>';
                            }
                            ?>
                        </ul>
                    </div>
                </span>
            <?php
            }
            ?>
        </div>
    </div>
</div>

<script>
// Fixed JavaScript in import_services_last
// Fixed JavaScript in import_services_last
$(document).ready(function() {
var importSiteCurrencySymbol = <?php echo json_encode($siteCurrencySymbol, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
// Format currency function
function formatCurrency(total) {
    var neg = total < 0;
    total = Math.abs(total);
    // Preserve provider prices below one cent; the final import rounds using the
    // configured site-currency precision.
    var value = total.toFixed(4).replace(/0+$/, '').replace(/\.$/, '');

    var parts = value.split('.');
    var integerPart = parts[0];
    var decimalPart = parts[1] ? '.' + parts[1] : '';

    integerPart = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ",");

    return (neg ? '-' : '') + integerPart + decimalPart;
}

// Format fixed amount to remove trailing zeros after decimal
function formatFixedAmount(value) {
    // First ensure we have at most 4 decimal places
    let formattedValue = parseFloat(parseFloat(value).toFixed(4));
    return formattedValue.toString();
}

// Sum function for an array of numbers
function sum(input) {
    if (!Array.isArray(input)) return 0;
    return input.reduce(function(total, num) {
        var n = parseFloat(num);
        return !isNaN(n) ? total + n : total;
    }, 0);
}

function getNonNegativeNumber(selector) {
    var value = parseFloat($(selector).val());
    return isFinite(value) && value >= 0 ? value : 0;
}

function updatePricingPreview() {
    var fixed = getNonNegativeNumber("#raise-fixed");
    var percent = getNonNegativeNumber("#raise-percent");
    var summary = [];

    if (percent > 0) summary.push(percent.toFixed(2).replace(/\.00$/, '') + "% markup");
    if (fixed > 0) summary.push(importSiteCurrencySymbol + fixed.toFixed(2) + " fixed uplift");

    $("#pricing-preview span").html(summary.length
        ? "Final rate = provider rate + <strong>" + summary.join(" + ") + "</strong>."
        : "Final rate = provider rate <strong>with no adjustment</strong>.");
}

// Charge service function with visual feedback
function chargeService() {
    var add_fixed = getNonNegativeNumber("#raise-fixed");
    var add_percent = getNonNegativeNumber("#raise-percent");

    $(".services-import__price").each(function() {
        if (!$(this).prop("readonly")) {
            var rate_string = ($(this).attr("data-rate") || "0").replace(/,/g, "");
            var rate = parseFloat(rate_string) || 0;
            var service = $(this).attr("data-service");
            var total = sum([rate, (rate * add_percent / 100), add_fixed]);

            // Store the original rate and applied increases for later retrieval
            $(this).attr("data-original-rate", rate);
            $(this).attr("data-applied-percent", add_percent);
            $(this).attr("data-applied-fixed", add_fixed);

            var $input = $("#servicePriceCal" + service);
            $input.val(formatCurrency(total));
            $input.addClass("highlight");

            setTimeout(function() {
                $input.removeClass("highlight");
            }, 1000);
        }
    });
}

// Validation for Fixed Amount input (max 4 decimal places)
$("#raise-fixed").on("change", function() {
    let value = parseFloat($(this).val()) || 0;

    // Format to max 4 decimal places and remove trailing zeros
    let formattedValue = formatFixedAmount(value);

    // Set the formatted value back to the input
    $(this).val(formattedValue);

    // Update prices with the new value
    chargeService();
});

// Keep decimal markup values (the field is configured with step="0.01").
$("#raise-percent").on("change", function() {
    let value = getNonNegativeNumber("#raise-percent");
    $(this).val(value ? parseFloat(value.toFixed(2)) : "");

    // Update prices with the new value
    chargeService();
});

// Delete service
$("[data-id^='servicedelete-']").click(function() {
    var id = $(this).attr("data-service");
    var category = $(this).attr("data-category");
    console.log("[Step 3] Deleting service ID:", id, "from category count class ID:", category);
    $("#providerService-" + id).remove();

    if ($("#providerCategory-" + category + " .services-import__packages ul li").length === 0) {
        console.log("[Step 3] Category count class ID:", category, "is now empty. Removing category wrapper.");
        $("#providerCategory-" + category).remove();
    }
});

// Lock service price
$("[data-id^='servicelock-']").click(function() {
    var service_id = $(this).attr("data-service");
    var $input = $("#servicePriceCal" + service_id);
    var $icon = $(this).find("i");
    var willLock = !$input.prop("readonly");
    console.log("[Step 3] Toggling lock on price for service ID:", service_id, "Will lock:", willLock);

    if ($input.prop("readonly")) {
        $input.prop("readonly", false);
        $icon.removeClass("fa-lock").addClass("fa-lock-open");
        $(this).removeClass('locked');
    } else {
        $input.prop("readonly", true);
        $icon.removeClass("fa-lock-open").addClass("fa-lock");
        $(this).addClass('locked');
    }
});

// Edit Service Details
$("[data-id^='serviceedit-']").click(function() {
    var service_id = $(this).attr("data-service");
    var $form = $("#serviceEditForm-" + service_id);
    var $button = $(this);
    console.log("[Step 3] Open edit panel for service ID:", service_id);

    $form.addClass("active");
    $button.html('<i class="fa-solid fa-pencil"></i> Editing...');

    if ($form.find(".edit-completed").val() === "0") {
        var originalName = $form.find(".original-name").val();
        var originalDesc = $form.find(".original-description").val();
        var originalRefill = $form.find(".original-refill").val() === "1";
        var originalCancel = $form.find(".original-cancel").val() === "1";
        var originalDripfeed = $form.find(".original-dripfeed").val() === "1";

        console.log("[Step 3] Loading original service details. Name:", originalName);
        $form.find(".service-name-input").val(originalName);
        $form.find(".service-description-input").val(originalDesc);

        if ($form.find(".refill-checkbox").length) {
            $form.find(".refill-checkbox").prop("checked", originalRefill);
        }

        if ($form.find(".cancel-checkbox").length) {
            $form.find(".cancel-checkbox").prop("checked", originalCancel);
        }

        $form.find(".dripfeed-checkbox").prop("checked", originalDripfeed);
    }
});

// Save edited service
$(".service-save-button").click(function() {
    var service_id = $(this).data("service");
    var $form = $("#serviceEditForm-" + service_id);
    var $serviceItem = $("#providerService-" + service_id);

    var editedName = $form.find(".service-name-input").val();
    var editedDesc = $form.find(".service-description-input").val();
    var editedDripfeed = $form.find(".dripfeed-checkbox").is(":checked");
    var editedRefill = $form.find(".refill-checkbox").length ? $form.find(".refill-checkbox").is(":checked") : false;
    var editedCancel = $form.find(".cancel-checkbox").length ? $form.find(".cancel-checkbox").is(":checked") : false;

    console.log("[Step 3] Saving edited service ID:", service_id, "Name:", editedName, "Dripfeed:", editedDripfeed, "Refill:", editedRefill, "Cancel:", editedCancel);

    var serviceIdText = $serviceItem.find(".service-name").text().split(" - ")[0];
    $serviceItem.find(".service-name").text(serviceIdText + " - " + editedName);

    $serviceItem.find(".feature-refill").toggleClass("active", editedRefill);
    $serviceItem.find(".feature-cancel").toggleClass("active", editedCancel);
    $serviceItem.find(".feature-dripfeed").toggleClass("active", editedDripfeed);

    $form.find(".edit-completed").val("1");

    $form.find(".original-name").val(editedName);
    $form.find(".original-description").val(editedDesc);
    $form.find(".original-refill").val(editedRefill ? "1" : "0");
    $form.find(".original-cancel").val(editedCancel ? "1" : "0");
    $form.find(".original-dripfeed").val(editedDripfeed ? "1" : "0");

    $form.removeClass("active");
    $serviceItem.find(".service-edit-button").html('<i class="fa-solid fa-pencil"></i> Edit');
});

// Cancel editing
$(".service-cancel-button").click(function() {
    var service_id = $(this).data("service");
    console.log("[Step 3] Cancelling edit for service ID:", service_id);
    var $form = $("#serviceEditForm-" + service_id);
    var $serviceItem = $("#providerService-" + service_id);
    $form.removeClass("active");
    $serviceItem.find(".service-edit-button").html('<i class="fa-solid fa-pencil"></i> Edit');
});

// Reset calculations with visual feedback
$(".pricing-reset-btn").click(function() {
    console.log("[Step 3] Resetting pricing adjustment settings.");
    $("#raise-fixed").val("");
    $("#raise-percent").val("");
    updatePricingPreview();

    $(".services-import__price").each(function() {
        if (!$(this).prop("readonly")) {
            var rate = ($(this).attr("data-rate") || "0").replace(/,/g, "");
            var service = $(this).attr("data-service");
            var $input = $("#servicePriceCal" + service);

            // Clear the applied increases
            $(this).attr("data-applied-percent", "0");
            $(this).attr("data-applied-fixed", "0");

            $input.val(formatCurrency(parseFloat(rate)));
            $input.addClass("highlight");

            setTimeout(function() {
                $input.removeClass("highlight");
            }, 1000);
        }
    });
});

// Real-time calculation
$("#raise-fixed, #raise-percent").on("input", function() {
    chargeService();
    updatePricingPreview();
});

// Form submission handler - IMPROVED for large imports
// Use a more specific selector and ensure no duplicate handlers
// Form submission handler - IMPROVED to prevent race conditions
// Bind directly to the standard 'submit' event to prepare data before AJAX post
var $importForm = $("form#importWithCategoriesForm_unique");
$importForm.off("submit.prepare").on("submit.prepare", function(e) {
    console.log('[Step 3 Submit] Form submit event intercepted. Starting data collection...');

    // Clear old hidden inputs to prevent accumulation
    $(this).find('input[name="services_data_json"]').remove();
    $(this).find('input[name="global_percent"]').remove();
    $(this).find('input[name="global_fixed"]').remove();
    $(this).find('input[name="expected_service_count"]').remove();
    // Remove step 2 hidden inputs that should not be submitted
    $(this).find('input[name="services[]"]').remove();
    $(this).find('input[name="services"]').remove();
    $(this).find('input[name^="service_category["]').remove();
    $(this).find('input[name="category"]').remove();
    $(this).find('input[name="new_categories"]').remove();

    // Close any open edit forms without saving
    $(".service-edit-form.active").each(function() {
        var service_id = $(this).attr("id").replace("serviceEditForm-", "");
        var $editButton = $("[data-id='serviceedit-" + service_id + "']");
        var $form = $(this);

        if ($form.find(".edit-completed").val() === "0") {
            var originalName = $form.find(".original-name").val();
            var originalDesc = $form.find(".original-description").val();
            var originalRefill = $form.find(".original-refill").val() === "1";
            var originalCancel = $form.find(".original-cancel").val() === "1";
            var originalDripfeed = $form.find(".original-dripfeed").val() === "1";

            $form.find(".service-name-input").val(originalName);
            $form.find(".service-description-input").val(originalDesc);

            if ($form.find(".refill-checkbox").length) {
                $form.find(".refill-checkbox").prop("checked", originalRefill);
            }

            if ($form.find(".cancel-checkbox").length) {
                $form.find(".cancel-checkbox").prop("checked", originalCancel);
            }

            $form.find(".dripfeed-checkbox").prop("checked", originalDripfeed);
        }

        $form.removeClass("active");
        $editButton.html('<i class="fa-solid fa-pencil"></i> Edit');
    });

    // Build compact services data object
    var servicesData = {};
    var serviceCount = 0;

    var $serviceItems = $('#thirdStep .service-item');
    console.log('[DEBUG] Found ' + $serviceItems.length + ' .service-item elements');

    $serviceItems.each(function() {
        var serviceId = $(this).attr('id');
        if (!serviceId || !serviceId.startsWith('providerService-')) return;
        serviceId = serviceId.replace('providerService-', '');
        if (!serviceId) return;
        serviceCount++;

        var serviceDataObject = {};

        // Only collect essential fields to minimize payload size
        var $priceInput = $("#servicePriceCal" + serviceId);
        if ($priceInput.length > 0) {
            var priceString = $priceInput.val().replace(/,/g, '');
            var price = parseFloat(priceString);
            if (!isNaN(price)) {
                serviceDataObject['price'] = String(price);
            }
        }

        // Get name (only if edited)
        var $nameInput = $('[name="servicesList[' + serviceId + '][name]"]');
        if ($nameInput.length) {
            serviceDataObject['name'] = $nameInput.val();
        }

        // Get description (only if edited)
        var $descInput = $('[name="servicesList[' + serviceId + '][description]"]');
        if ($descInput.length) {
            serviceDataObject['description'] = $descInput.val();
        }

        // Get checkbox values (compact: only if checked)
        var $dripfeed = $('[name="servicesList[' + serviceId + '][dripfeed]"]:checked');
        if ($dripfeed.length && $dripfeed.val() === "1") {
            serviceDataObject['dripfeed'] = "1";
        }

        var $refill = $('[name="servicesList[' + serviceId + '][refill]"]:checked');
        if ($refill.length && $refill.val() === "1") {
            serviceDataObject['refill'] = "1";
        }

        var $cancel = $('[name="servicesList[' + serviceId + '][cancel]"]:checked');
        if ($cancel.length && $cancel.val() === "1") {
            serviceDataObject['cancel'] = "1";
        }

        // Get category
        var $categoryInput = $('[name="servicesList[' + serviceId + '][category]"]');
        if ($categoryInput.length) {
            serviceDataObject['category'] = $categoryInput.val();
        }

        // Get min/max
        var $minInput = $('[name="servicesList[' + serviceId + '][min]"]');
        if ($minInput.length) {
            serviceDataObject['min'] = $minInput.val();
        }

        var $maxInput = $('[name="servicesList[' + serviceId + '][max]"]');
        if ($maxInput.length) {
            serviceDataObject['max'] = $maxInput.val();
        }

        servicesData[serviceId] = serviceDataObject;
    });

    // Remove all individual servicesList inputs to reduce POST size
    $(this).find('[name^="servicesList"]').remove();

    // Add single JSON field with all services data
    var servicesJson = JSON.stringify(servicesData);
    $('<input>').attr({
        type: 'hidden',
        name: 'services_data_json',
        value: servicesJson
    }).appendTo(this);

    // Create hidden fields for the global percentage and fixed amount
    var fixedAmount = formatFixedAmount($("#raise-fixed").val() || "0");
    var percentValue = getNonNegativeNumber("#raise-percent");

    $('<input>').attr({ type: 'hidden', name: 'global_percent', value: percentValue }).appendTo(this);
    $('<input>').attr({ type: 'hidden', name: 'global_fixed', value: fixedAmount }).appendTo(this);
    $('<input>').attr({ type: 'hidden', name: 'expected_service_count', value: serviceCount }).appendTo(this);

    console.log('[DEBUG] Completed metadata collection. ' + serviceCount + ' services prepared.');
    console.log('[DEBUG] services_data_json length: ' + servicesJson.length);
    console.log('[DEBUG] services_data_json preview: ' + servicesJson.substring(0, 200) + '...');
    console.log('[DEBUG] global_percent: ' + percentValue);
    console.log('[DEBUG] global_fixed: ' + fixedAmount);
    console.log('[DEBUG] expected_service_count: ' + serviceCount);

    // Debug: log all hidden inputs that were added
    var hiddenInputs = $(this).find('input[type="hidden"]');
    console.log('[DEBUG] Total hidden inputs after prepare: ' + hiddenInputs.length);
    hiddenInputs.each(function(index) {
        var name = $(this).attr('name');
        var value = $(this).val();
        var displayValue = typeof value === 'string' && value.length > 100 ? value.substring(0, 100) + '...' : value;
        console.log('[DEBUG] Hidden input [' + index + ']: name="' + name + '", value="' + displayValue + '"');
    });

    return true;
});
});
</script>
<?php
} catch (Throwable $e) {
    // Keep an encoded machine-readable detail for callers while rendering an HTML
    // error in the modal (this endpoint normally returns a Step 3 fragment).
    $errorPayload = json_encode(['error' => $e->getMessage()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<div class="alert alert-danger" data-import-error="' . htmlspecialchars((string) $errorPayload, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
    error_log("import_services_last.php: " . $e->getMessage());
}
$output = ob_get_clean();
echo $output;
