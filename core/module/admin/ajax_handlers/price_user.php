<?php
$id = (int) ($_POST["id"] ?? 0);

$userStmt = $conn->prepare("SELECT client_id, username FROM clients WHERE client_id=:id LIMIT 1");
$userStmt->execute(["id" => $id]);
$client = $userStmt->fetch(PDO::FETCH_ASSOC);
if (!$client) {
    echo json_encode([
        "content" => '<div class="modal-body"><div class="alert alert-danger">User not found.</div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>',
        "title" => "Special Pricing",
    ]);
    exit;
}

$price = $conn->prepare("SELECT services.service_id AS serviceid, services.service_name, services.service_price AS price, categories.category_name AS category, clients_price.service_price AS clientprice FROM services LEFT JOIN categories ON categories.category_id=services.category_id LEFT JOIN clients_price ON clients_price.service_id=services.service_id AND clients_price.client_id=:id ORDER BY categories.category_name ASC, services.service_id ASC");
$price->execute(["id" => $id]);
$price = $price->fetchAll(PDO::FETCH_ASSOC);

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

global $currency;
$currencySymbol = !empty($currency["symbol"]) ? $currency["symbol"] : "$";

// Group and count categories
$categories = [];
$totalCustomCount = 0;
foreach ($price as $row) {
    $cat = trim((string)($row["category"] ?? ""));
    if ($cat === "") {
        $cat = "Uncategorized";
    }
    if (!isset($categories[$cat])) {
        $categories[$cat] = 0;
    }
    $categories[$cat]++;
    if ($row["clientprice"] !== null && $row["clientprice"] !== '') {
        $totalCustomCount++;
    }
}
ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);

$totalServices = count($price);
$totalDefaultCount = $totalServices - $totalCustomCount;

$return = '
<style>
/* ======= SPECIAL PRICING MODERN UI ======= */
.sp-container {
  display: flex;
  flex-direction: column;
  padding: 0;
  font-family: inherit;
}

/* User Profile & Summary Card */
.sp-summary-card {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  background: #f8fafc;
  border-bottom: 1px solid #e9ecef;
  padding: 14px 20px;
}
.sp-summary-left {
  display: flex;
  align-items: center;
  gap: 12px;
}
.sp-user-avatar {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: #e0ecfb;
  color: #337ab7;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
}
.sp-user-title {
  margin: 0;
  font-size: 16px;
  font-weight: 600;
  color: #2c3e50;
}
.sp-user-sub {
  font-size: 12px;
  color: #7f8c8d;
}
.sp-summary-stats {
  display: flex;
  align-items: center;
  gap: 14px;
}
.sp-stat-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
  padding: 4px 14px;
  min-width: 80px;
}
.sp-stat-num {
  font-size: 15px;
  font-weight: 700;
  color: #334155;
}
.sp-stat-lbl {
  font-size: 10.5px;
  font-weight: 500;
  color: #64748b;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}
.sp-stat-item-custom .sp-stat-num {
  color: #16a34a;
}

/* Toolbar */
.sp-toolbar {
  padding: 12px 20px;
  background: #ffffff;
  border-bottom: 1px solid #eef2f6;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.sp-toolbar-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.sp-search-wrapper {
  position: relative;
  flex: 1 1 240px;
  min-width: 200px;
}
.sp-search-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: #94a3b8;
  font-size: 13px;
  pointer-events: none;
}
.sp-search-input {
  padding-left: 32px !important;
  padding-right: 28px !important;
  height: 36px;
  border-radius: 6px;
  border: 1px solid #cbd5e1;
  font-size: 13px;
  box-shadow: none;
}
.sp-search-input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15);
}
.sp-search-clear {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  background: none;
  border: none;
  color: #94a3b8;
  font-size: 16px;
  cursor: pointer;
  padding: 0;
  line-height: 1;
}
.sp-search-clear:hover {
  color: #475569;
}
.sp-category-wrapper {
  flex: 1 1 200px;
  min-width: 180px;
}
.sp-category-select {
  height: 36px;
  border-radius: 6px;
  border: 1px solid #cbd5e1;
  font-size: 13px;
}
.sp-btn-bulk-toggle {
  height: 36px;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 500;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  white-space: nowrap;
  transition: all 0.15s ease;
}
.sp-btn-bulk-toggle:hover, .sp-btn-bulk-toggle.active {
  background: #f1f5f9;
  border-color: #94a3b8;
  color: #0f172a;
}

/* Sub-toolbar / Filter Pills Row */
.sp-filter-pills-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
}
.sp-filter-pills {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.sp-pill {
  border: 1px solid #e2e8f0;
  background: #ffffff;
  color: #64748b;
  border-radius: 20px;
  padding: 4px 12px;
  font-size: 12px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.15s ease;
  line-height: 1.4;
}
.sp-pill:hover {
  background: #f8fafc;
  border-color: #cbd5e1;
  color: #334155;
}
.sp-pill-active {
  background: #eff6ff !important;
  border-color: #3b82f6 !important;
  color: #1d4ed8 !important;
  font-weight: 600;
}
.sp-pagination-controls {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-left: auto;
}
.sp-per-page-label {
  font-size: 12px;
  color: #64748b;
}
.sp-per-page-select {
  width: auto;
  height: 28px;
  padding: 2px 8px;
  font-size: 12px;
  border-radius: 4px;
}

/* Bulk Adjuster Panel */
.sp-bulk-panel {
  background: #fdfefe;
  border: 1px solid #e2e8f0;
  border-left: 3px solid #f59e0b;
  border-radius: 6px;
  padding: 12px 16px;
  margin-top: 4px;
  box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.sp-bulk-header {
  font-size: 13px;
  color: #1e293b;
  margin-bottom: 10px;
}
.sp-bulk-presets {
  display: flex;
  align-items: center;
  gap: 4px;
  flex-wrap: wrap;
}
.sp-preset-btn {
  font-size: 11px;
  font-weight: 600;
  padding: 3px 7px;
  border-radius: 4px;
  background: #f8fafc;
  color: #475569;
}
.sp-preset-btn:hover {
  background: #e2e8f0;
  color: #0f172a;
}

/* Table Wrap */
.sp-table-wrap {
  max-height: 480px;
  overflow-y: auto;
  overflow-x: hidden;
  position: relative;
  border-bottom: 1px solid #e9ecef;
}
.sp-table {
  margin: 0;
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}
.sp-table thead th {
  position: sticky;
  top: 0;
  background: #f8fafc;
  z-index: 5;
  border-bottom: 2px solid #e2e8f0 !important;
  color: #475569;
  font-size: 11.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  padding: 10px 12px !important;
  vertical-align: middle;
}
.sp-table tbody td {
  padding: 10px 12px !important;
  vertical-align: middle;
  border-top: 1px solid #f1f5f9;
  font-size: 13px;
  transition: background-color 0.1s ease;
}
.sp-table tbody tr:hover td {
  background-color: #f8fafc;
}
.sp-row-customized td {
  background-color: #f8faf5;
}
.sp-row-customized:hover td {
  background-color: #f1f7ed !important;
}

/* Columns */
.sp-th-id, .sp-td-id {
  width: 75px;
}
.sp-id-badge {
  background: #e2e8f0;
  color: #475569;
  font-size: 11.5px;
  font-family: monospace;
  font-weight: 600;
  padding: 3px 6px;
  border-radius: 4px;
}
.sp-th-name, .sp-td-name {
  min-width: 240px;
}
.sp-cat-tag {
  display: inline-block;
  font-size: 11px;
  color: #64748b;
  font-weight: 500;
  margin-bottom: 2px;
}
.sp-name-text {
  font-weight: 600;
  color: #1e293b;
  line-height: 1.35;
}
.sp-th-base, .sp-td-base {
  width: 120px;
  text-align: right;
}
.sp-base-val {
  font-weight: 600;
  color: #334155;
  font-size: 13px;
}
.sp-base-sub {
  font-size: 10.5px;
  color: #94a3b8;
  display: block;
}
.sp-th-rate, .sp-td-rate {
  width: 230px;
}
.sp-rate-input-wrap {
  display: flex;
  align-items: center;
  gap: 6px;
}
.sp-rate-input-wrap .input-group {
  width: 130px;
}
.sp-input-field {
  height: 30px;
  border-radius: 0 4px 4px 0 !important;
  font-size: 13px;
  font-weight: 500;
}
.sp-row-customized .sp-input-field {
  border-color: #22c55e;
  background-color: #ffffff;
  color: #15803d;
  font-weight: 600;
}
.sp-th-reset, .sp-td-reset {
  width: 55px;
  text-align: center;
}
.sp-btn-del {
  width: 26px;
  height: 26px;
  padding: 0;
  line-height: 24px;
  border-radius: 4px;
  color: #94a3b8;
  border-color: #e2e8f0;
}
.sp-btn-del-active {
  color: #dc2626 !important;
  border-color: #fca5a5 !important;
  background-color: #fef2f2 !important;
}
.sp-btn-del-active:hover {
  background-color: #fee2e2 !important;
  color: #b91c1c !important;
}

/* Discount / Markup badges */
.sp-diff-badge {
  display: inline-block;
  font-size: 11px;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 10px;
  white-space: nowrap;
  line-height: 1.2;
}
.sp-diff-discount {
  background: #dcfce7;
  color: #15803d;
}
.sp-diff-markup {
  background: #fef3c7;
  color: #b45309;
}
.sp-diff-same {
  background: #f1f5f9;
  color: #64748b;
}

/* Empty State */
.sp-empty-state {
  padding: 50px 20px;
  text-align: center;
}

/* Footer */
.sp-modal-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 20px;
  background: #f8fafc;
  border-top: 1px solid #e9ecef;
}
.sp-footer-left {
  font-size: 12.5px;
  color: #64748b;
}
.sp-footer-right {
  display: flex;
  align-items: center;
  gap: 8px;
}
</style>

<form class="form" id="specialPricingForm" action="' . $h(site_url("admin/clients/price/" . $id)) . '" method="post" data-xhr="true">
  <input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">
  
  <div class="sp-container">
    
    <!-- User Profile & Summary Card -->
    <div class="sp-summary-card">
      <div class="sp-summary-left">
        <div class="sp-user-avatar"><i class="fa fa-user"></i></div>
        <div>
          <h4 class="sp-user-title">' . $h($client["username"]) . '</h4>
          <span class="sp-user-sub">Client ID: #' . $id . ' &bull; Set customized rates below</span>
        </div>
      </div>
      <div class="sp-summary-stats">
        <div class="sp-stat-item">
          <span class="sp-stat-num" id="spStatTotal">' . $totalServices . '</span>
          <span class="sp-stat-lbl">Services</span>
        </div>
        <div class="sp-stat-item sp-stat-item-custom">
          <span class="sp-stat-num" id="spStatCustom">' . $totalCustomCount . '</span>
          <span class="sp-stat-lbl">Special Rates</span>
        </div>
        <div class="sp-stat-item">
          <span class="sp-stat-num" id="spStatDefault">' . $totalDefaultCount . '</span>
          <span class="sp-stat-lbl">Default</span>
        </div>
      </div>
    </div>

    <!-- Toolbar -->
    <div class="sp-toolbar">
      <!-- Search & Category row -->
      <div class="sp-toolbar-row">
        <div class="sp-search-wrapper">
          <i class="fa fa-search sp-search-icon"></i>
          <input type="text" id="spSearch" class="form-control sp-search-input" placeholder="Search ID, service name, or category..." autocomplete="off">
          <button type="button" class="sp-search-clear" id="spClearSearch" style="display:none;" title="Clear search">&times;</button>
        </div>
        <div class="sp-category-wrapper">
          <select id="spCategorySelect" class="form-control sp-category-select">
            <option value="">All Categories (' . $totalServices . ')</option>';

foreach ($categories as $catName => $count) {
    $return .= '<option value="' . $h(mb_strtolower($catName)) . '">' . $h($catName) . ' (' . $count . ')</option>';
}

$return .= '
          </select>
        </div>
        <button type="button" class="btn btn-default sp-btn-bulk-toggle" id="spToggleBulk" title="Open Quick Bulk Price Adjuster">
          <i class="fa fa-bolt" style="color: #f59e0b;"></i> Quick Bulk Adjust
        </button>
      </div>

      <!-- Quick Filter Pills & Scope bar -->
      <div class="sp-filter-pills-row">
        <div class="sp-filter-pills">
          <button type="button" class="sp-pill sp-pill-active" data-filter="all">All Services (<span id="spPillAll">' . $totalServices . '</span>)</button>
          <button type="button" class="sp-pill" data-filter="custom">Special Rates (<span id="spPillCustom">' . $totalCustomCount . '</span>)</button>
          <button type="button" class="sp-pill" data-filter="default">Default Only (<span id="spPillDefault">' . $totalDefaultCount . '</span>)</button>
        </div>
        
        <div class="sp-pagination-controls">
          <span class="sp-per-page-label">Show:</span>
          <select id="spPerPage" class="form-control input-sm sp-per-page-select">
            <option value="50">50</option>
            <option value="100" selected>100</option>
            <option value="250">250</option>
            <option value="0">All</option>
          </select>
          <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-default" id="spPrevPage" title="Previous page"><i class="fa fa-chevron-left"></i></button>
            <button type="button" class="btn btn-default disabled" id="spPageInfo" style="min-width: 85px; cursor: default; font-size:11.5px;">1 / 1</button>
            <button type="button" class="btn btn-default" id="spNextPage" title="Next page"><i class="fa fa-chevron-right"></i></button>
          </div>
        </div>
      </div>

      <!-- Collapsible Bulk Adjuster Panel -->
      <div class="sp-bulk-panel" id="spBulkPanel" style="display: none;">
        <div class="sp-bulk-header">
          <strong><i class="fa fa-bolt text-warning"></i> Quick Price Adjuster</strong>
          <span class="text-muted" style="font-size: 12px; margin-left: 8px;">Batch-calculate rates for currently filtered services</span>
        </div>
        <div class="row">
          <div class="col-sm-3 col-xs-6" style="margin-bottom: 8px;">
            <label style="font-size: 11.5px; color: #475569; margin-bottom: 4px;">Adjustment Type</label>
            <select id="spBulkType" class="form-control input-sm" style="border-radius: 4px;">
              <option value="percent_discount">Discount (-%) from base</option>
              <option value="percent_markup">Markup (+%) above base</option>
              <option value="fixed_reduction">Fixed reduction (-$)</option>
              <option value="fixed_price">Set fixed rate ($)</option>
            </select>
          </div>
          <div class="col-sm-2 col-xs-6" style="margin-bottom: 8px;">
            <label style="font-size: 11.5px; color: #475569; margin-bottom: 4px;">Value</label>
            <input type="number" step="0.01" min="0" id="spBulkValue" class="form-control input-sm" placeholder="e.g. 10" style="border-radius: 4px;">
          </div>
          <div class="col-sm-4 col-xs-12" style="margin-bottom: 8px;">
            <label style="font-size: 11.5px; color: #475569; margin-bottom: 4px;">Quick Discount Presets</label>
            <div class="sp-bulk-presets">
              <button type="button" class="btn btn-default btn-xs sp-preset-btn" data-type="percent_discount" data-val="5">-5%</button>
              <button type="button" class="btn btn-default btn-xs sp-preset-btn" data-type="percent_discount" data-val="10">-10%</button>
              <button type="button" class="btn btn-default btn-xs sp-preset-btn" data-type="percent_discount" data-val="15">-15%</button>
              <button type="button" class="btn btn-default btn-xs sp-preset-btn" data-type="percent_discount" data-val="20">-20%</button>
              <button type="button" class="btn btn-default btn-xs sp-preset-btn" data-type="percent_discount" data-val="25">-25%</button>
              <button type="button" class="btn btn-default btn-xs sp-preset-btn" data-type="percent_discount" data-val="30">-30%</button>
            </div>
          </div>
          <div class="col-sm-3 col-xs-12" style="padding-top: 22px; margin-bottom: 8px;">
            <button type="button" class="btn btn-primary btn-sm" id="spBulkApplyBtn" style="margin-right: 6px;">
              <i class="fa fa-magic"></i> Apply to <span id="spBulkApplyCount">0</span>
            </button>
            <button type="button" class="btn btn-default btn-sm" id="spBulkResetBtn" title="Reset all currently filtered services to base rate">
              <i class="fa fa-undo"></i> Reset Filtered
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Table Container -->
    <div class="sp-table-wrap">
      <table class="table sp-table" id="spTable">
        <thead>
          <tr>
            <th class="sp-th-id">ID</th>
            <th class="sp-th-name">Service & Category</th>
            <th class="sp-th-base">Base Rate</th>
            <th class="sp-th-rate">Special Rate</th>
            <th class="sp-th-reset">Reset</th>
          </tr>
        </thead>
        <tbody>';

foreach ($price as $row) {
    $serviceId = (int)$row["serviceid"];
    $basePrice = (float)$row["price"];
    $clientPriceRaw = $row["clientprice"] ?? "";
    $clientPrice = ($clientPriceRaw !== null && $clientPriceRaw !== '') ? (float)$clientPriceRaw : null;
    $hasCustom = ($clientPrice !== null);
    $categoryName = trim((string)($row["category"] ?? ""));
    if ($categoryName === "") {
        $categoryName = "Uncategorized";
    }
    $searchHay = mb_strtolower($serviceId . ' ' . $row["service_name"] . ' ' . $categoryName);
    $catSlug = mb_strtolower($categoryName);

    $diffHtml = '';
    if ($hasCustom) {
        if ($basePrice > 0) {
            $diffPct = round((($clientPrice - $basePrice) / $basePrice) * 100, 1);
            if ($diffPct < -0.01) {
                $diffHtml = '<span class="sp-diff-badge sp-diff-discount" title="' . abs($diffPct) . '% discount">' . $diffPct . '%</span>';
            } elseif ($diffPct > 0.01) {
                $diffHtml = '<span class="sp-diff-badge sp-diff-markup" title="' . $diffPct . '% markup">+' . $diffPct . '%</span>';
            } else {
                $diffHtml = '<span class="sp-diff-badge sp-diff-same" title="Equal to base rate">0%</span>';
            }
        }
    }

    $return .= '
    <tr class="sp-row ' . ($hasCustom ? 'sp-row-customized' : '') . '" 
        id="service-' . $serviceId . '" 
        data-id="' . $serviceId . '" 
        data-search="' . $h($searchHay) . '" 
        data-category="' . $h($catSlug) . '" 
        data-base="' . $basePrice . '">
      <td class="sp-td-id">
        <span class="sp-id-badge">#' . $serviceId . '</span>
      </td>
      <td class="sp-td-name">
        <span class="sp-cat-tag"><i class="fa fa-folder-o"></i> ' . $h($categoryName) . '</span>
        <div class="sp-name-text">' . $h($row["service_name"]) . '</div>
      </td>
      <td class="sp-td-base">
        <div class="sp-base-val">' . $currencySymbol . number_format($basePrice, 4, '.', '') . '</div>
        <span class="sp-base-sub">per 1k</span>
      </td>
      <td class="sp-td-rate">
        <div class="sp-rate-input-wrap">
          <div class="input-group input-group-sm">
            <span class="input-group-addon">' . $currencySymbol . '</span>
            <input type="number" step="0.00001" min="0" 
                   class="form-control field_price sp-input-field" 
                   name="price[' . $serviceId . ']" 
                   value="' . ($hasCustom ? $h(number_format($clientPrice, 4, '.', '')) : '') . '" 
                   placeholder="' . number_format($basePrice, 4, '.', '') . '"
                   data-default="' . $basePrice . '"
                   autocomplete="off">
          </div>
          <span class="sp-diff-container">' . $diffHtml . '</span>
        </div>
      </td>
      <td class="sp-td-reset">
        <button type="button" class="btn btn-default btn-xs js-price-delete sp-btn-del ' . ($hasCustom ? 'sp-btn-del-active' : '') . '" 
                data-service="' . $serviceId . '" 
                title="Reset to default rate">
          <i class="fa fa-times"></i>
        </button>
      </td>
    </tr>';
}

$return .= '
        </tbody>
      </table>
      
      <!-- Empty Search Result State -->
      <div class="sp-empty-state" id="spEmptyState" style="display: none;">
        <i class="fa fa-search fa-3x text-muted" style="margin-bottom: 12px; color: #cbd5e1;"></i>
        <h4 style="color: #475569; margin: 0 0 6px 0;">No matching services found</h4>
        <p class="text-muted" style="font-size: 13px; margin: 0 0 16px 0;">Try adjusting your keyword or switching the category filter.</p>
        <button type="button" class="btn btn-default btn-sm" id="spResetFiltersBtn">Reset Filters</button>
      </div>
    </div>

  </div>

  <!-- Modal Footer -->
  <div class="modal-footer sp-modal-footer">
    <div class="sp-footer-left">
      <span id="spFooterInfo">Showing 0 of ' . $totalServices . ' services</span>
    </div>
    <div class="sp-footer-right">
      <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
      <button type="submit" class="btn btn-primary" id="spSubmitBtn" style="min-width: 170px;">
        <i class="fa fa-check"></i> Save Special Pricing
      </button>
    </div>
  </div>
</form>

<script>
(function() {
  var $modal = $("#modalDiv");
  var $dialog = $("#modalSize");

  // Expand modal width for comfortable editing
  $dialog.removeClass("modal-sm").addClass("modal-lg");
  $dialog.css({"max-width": "1040px", "width": "95%"});
  $modal.one("hidden.bs.modal", function() {
    $dialog.removeClass("modal-lg").css({"max-width": "", "width": ""});
  });

  // Cache row items
  var rows = [];
  $modal.find(".sp-row").each(function() {
    var $tr = $(this);
    var inputEl = this.querySelector("input[name^=\'price[\']");
    var baseVal = parseFloat($tr.attr("data-base")) || 0;
    rows.push({
      node: this,
      $el: $tr,
      input: inputEl,
      id: $tr.attr("data-id"),
      hay: ($tr.attr("data-search") || "").toLowerCase(),
      category: ($tr.attr("data-category") || "").toLowerCase(),
      base: baseVal
    });
  });

  var page = 1;
  var currentFilter = "all"; // all, custom, default

  function isRowCustom(row) {
    return !!row.input && $.trim(row.input.value) !== "";
  }

  function getPerPage() {
    return parseInt($modal.find("#spPerPage").val(), 10) || 0;
  }

  // Update badge for an individual row
  function updateRowBadge(row) {
    var $diffContainer = row.$el.find(".sp-diff-container");
    if (!isRowCustom(row)) {
      row.$el.removeClass("sp-row-customized");
      row.$el.find(".sp-btn-del").removeClass("sp-btn-del-active");
      $diffContainer.empty();
      return;
    }

    row.$el.addClass("sp-row-customized");
    row.$el.find(".sp-btn-del").addClass("sp-btn-del-active");

    var customVal = parseFloat(row.input.value);
    if (isNaN(customVal) || row.base <= 0) {
      $diffContainer.empty();
      return;
    }

    var diffPct = Math.round(((customVal - row.base) / row.base) * 1000) / 10;
    var badgeHtml = "";
    if (diffPct < -0.01) {
      badgeHtml = \'<span class="sp-diff-badge sp-diff-discount" title="\' + Math.abs(diffPct) + \'% discount">\' + diffPct + \'%</span>\';
    } else if (diffPct > 0.01) {
      badgeHtml = \'<span class="sp-diff-badge sp-diff-markup" title="\' + diffPct + \'% markup">+\' + diffPct + \'%</span>\';
    } else {
      badgeHtml = \'<span class="sp-diff-badge sp-diff-same" title="Equal to base rate">0%</span>\';
    }
    $diffContainer.html(badgeHtml);
  }

  // Re-render and filter list
  function render() {
    var term = $.trim(($modal.find("#spSearch").val() || "").toLowerCase());
    var selectedCat = $.trim(($modal.find("#spCategorySelect").val() || "").toLowerCase());
    var customTotal = 0;
    var matched = [];

    // Calculate totals across all rows
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      var custom = isRowCustom(r);
      if (custom) customTotal++;

      var matchesSearch = !term || r.hay.indexOf(term) !== -1;
      var matchesCategory = !selectedCat || r.category === selectedCat;
      var matchesPill = true;
      if (currentFilter === "custom") {
        matchesPill = custom;
      } else if (currentFilter === "default") {
        matchesPill = !custom;
      }

      if (matchesSearch && matchesCategory && matchesPill) {
        matched.push(r);
      }
    }

    // Hide all rows initially
    for (var j = 0; j < rows.length; j++) {
      rows[j].node.style.display = "none";
    }

    // Paginate matching rows
    var limit = getPerPage();
    var pages = limit ? Math.max(1, Math.ceil(matched.length / limit)) : 1;
    if (page > pages) page = pages;
    if (page < 1) page = 1;

    var start = limit ? (page - 1) * limit : 0;
    var stop = limit ? Math.min(start + limit, matched.length) : matched.length;

    for (var k = start; k < stop; k++) {
      matched[k].node.style.display = "";
    }

    // Update Header and Pill Stats
    var defaultTotal = rows.length - customTotal;
    $modal.find("#spStatCustom, #spPillCustom").text(customTotal);
    $modal.find("#spStatDefault, #spPillDefault").text(defaultTotal);
    $modal.find("#spStatTotal, #spPillAll").text(rows.length);

    // Update Pagination UI
    $modal.find("#spPageInfo").text(pages > 1 ? ("Page " + page + " of " + pages) : (matched.length + " items"));
    $modal.find("#spPrevPage").prop("disabled", page <= 1);
    $modal.find("#spNextPage").prop("disabled", page >= pages);

    // Bulk apply target count
    $modal.find("#spBulkApplyCount").text(matched.length);

    // Empty state
    if (matched.length === 0) {
      $modal.find("#spTable").hide();
      $modal.find("#spEmptyState").show();
    } else {
      $modal.find("#spTable").show();
      $modal.find("#spEmptyState").hide();
    }

    // Footer info
    if (matched.length > 0) {
      var displayStart = start + 1;
      var displayEnd = stop;
      $modal.find("#spFooterInfo").text("Showing " + displayStart + " - " + displayEnd + " of " + matched.length + " matching services (" + customTotal + " customized total)");
    } else {
      $modal.find("#spFooterInfo").text("0 services match current filters");
    }

    // Search clear button
    $modal.find("#spClearSearch").toggle(term.length > 0);
  }

  // Event handlers
  $modal.off(".spModal");

  // Search input with debounce
  var searchTimer = null;
  $modal.on("input.spModal keyup.spModal", "#spSearch", function() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function() {
      page = 1;
      render();
    }, 80);
  });

  $modal.on("click.spModal", "#spClearSearch", function() {
    $modal.find("#spSearch").val("");
    page = 1;
    render();
  });

  // Category select
  $modal.on("change.spModal", "#spCategorySelect", function() {
    page = 1;
    render();
  });

  // Filter Pills (All / Customized / Default)
  $modal.on("click.spModal", ".sp-pill", function() {
    $modal.find(".sp-pill").removeClass("sp-pill-active");
    $(this).addClass("sp-pill-active");
    currentFilter = $(this).data("filter");
    page = 1;
    render();
  });

  // Per page select
  $modal.on("change.spModal", "#spPerPage", function() {
    page = 1;
    render();
  });

  // Pagination navigation
  $modal.on("click.spModal", "#spPrevPage", function() {
    if (page > 1) {
      page--;
      render();
      $modal.find(".sp-table-wrap").scrollTop(0);
    }
  });

  $modal.on("click.spModal", "#spNextPage", function() {
    page++;
    render();
    $modal.find(".sp-table-wrap").scrollTop(0);
  });

  // Reset filters button in empty state
  $modal.on("click.spModal", "#spResetFiltersBtn", function() {
    $modal.find("#spSearch").val("");
    $modal.find("#spCategorySelect").val("");
    $modal.find(".sp-pill").removeClass("sp-pill-active");
    $modal.find(".sp-pill[data-filter=\'all\']").addClass("sp-pill-active");
    currentFilter = "all";
    page = 1;
    render();
  });

  // Toggle Bulk panel
  $modal.on("click.spModal", "#spToggleBulk", function() {
    var $panel = $modal.find("#spBulkPanel");
    $(this).toggleClass("active");
    $panel.slideToggle(180);
  });

  // Bulk presets click
  $modal.on("click.spModal", ".sp-preset-btn", function() {
    var type = $(this).data("type");
    var val = $(this).data("val");
    $modal.find("#spBulkType").val(type);
    $modal.find("#spBulkValue").val(val).focus();
  });

  // Apply Bulk Adjustment
  $modal.on("click.spModal", "#spBulkApplyBtn", function() {
    var type = $modal.find("#spBulkType").val();
    var rawVal = parseFloat($modal.find("#spBulkValue").val());

    if (isNaN(rawVal) || rawVal < 0) {
      alert("Please enter a valid positive number for adjustment value.");
      $modal.find("#spBulkValue").focus();
      return;
    }

    var term = $.trim(($modal.find("#spSearch").val() || "").toLowerCase());
    var selectedCat = $.trim(($modal.find("#spCategorySelect").val() || "").toLowerCase());
    var appliedCount = 0;

    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      var custom = isRowCustom(r);
      var matchesSearch = !term || r.hay.indexOf(term) !== -1;
      var matchesCategory = !selectedCat || r.category === selectedCat;
      var matchesPill = true;
      if (currentFilter === "custom") matchesPill = custom;
      else if (currentFilter === "default") matchesPill = !custom;

      if (matchesSearch && matchesCategory && matchesPill) {
        var newPrice = 0;
        if (type === "percent_discount") {
          newPrice = Math.max(0, r.base * (1 - (rawVal / 100)));
        } else if (type === "percent_markup") {
          newPrice = r.base * (1 + (rawVal / 100));
        } else if (type === "fixed_reduction") {
          newPrice = Math.max(0, r.base - rawVal);
        } else if (type === "fixed_price") {
          newPrice = rawVal;
        }

        newPrice = Math.round(newPrice * 10000) / 10000;
        r.input.value = newPrice.toFixed(4);
        updateRowBadge(r);
        appliedCount++;
      }
    }

    render();
    if (appliedCount > 0) {
      $modal.find("#spSubmitBtn").addClass("btn-success").removeClass("btn-primary");
      setTimeout(function() {
        $modal.find("#spSubmitBtn").addClass("btn-primary").removeClass("btn-success");
      }, 1500);
    }
  });

  // Reset Filtered button
  $modal.on("click.spModal", "#spBulkResetBtn", function() {
    var count = parseInt($modal.find("#spBulkApplyCount").text(), 10) || 0;
    if (count === 0) return;
    if (!confirm("Reset " + count + " currently matching services back to their default base rates?")) {
      return;
    }

    var term = $.trim(($modal.find("#spSearch").val() || "").toLowerCase());
    var selectedCat = $.trim(($modal.find("#spCategorySelect").val() || "").toLowerCase());

    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      var custom = isRowCustom(r);
      var matchesSearch = !term || r.hay.indexOf(term) !== -1;
      var matchesCategory = !selectedCat || r.category === selectedCat;
      var matchesPill = true;
      if (currentFilter === "custom") matchesPill = custom;
      else if (currentFilter === "default") matchesPill = !custom;

      if (matchesSearch && matchesCategory && matchesPill) {
        r.input.value = "";
        updateRowBadge(r);
      }
    }
    render();
  });

  // Price input changes (real-time diff update)
  $modal.on("input.spModal change.spModal", ".field_price", function() {
    var inputEl = this;
    var $tr = $(this).closest(".sp-row");
    var rowId = $tr.attr("data-id");
    for (var i = 0; i < rows.length; i++) {
      if (rows[i].id === rowId) {
        updateRowBadge(rows[i]);
        break;
      }
    }
    render();
  });

  // Single row reset button
  $modal.on("click.spModal", ".js-price-delete", function() {
    var $tr = $(this).closest(".sp-row");
    var rowId = $tr.attr("data-id");
    for (var i = 0; i < rows.length; i++) {
      if (rows[i].id === rowId) {
        rows[i].input.value = "";
        updateRowBadge(rows[i]);
        break;
      }
    }
    render();
  });

  // Initial render
  render();
})();
</script>
';

echo json_encode(["content" => $return, "title" => "Special Pricing: " . $h($client["username"])]);
