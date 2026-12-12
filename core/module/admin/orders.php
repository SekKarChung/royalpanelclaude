<?php
// orders.php controller

if (empty($user["access"]["orders"]) || !$user["access"]["orders"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

// GET parameters are already decoded by index.php manual parsing (Task 1 fix)
// No additional decoding needed here.

// "Created" filter defaults to the last 90 days. "all" (All time) disables it. Searches and
// subscription / drip-feed drill-downs are not narrowed by the default.
if (
    (!isset($_GET["date_range_select"]) || $_GET["date_range_select"] === "") &&
    !(isset($_GET["search_type"], $_GET["search"]) && $_GET["search"] !== "") &&
    !isset($_GET["subscription"]) &&
    !isset($_GET["dripfeed"])
) {
    $_GET["date_range_select"] = "last90";
}

$smmapi = new SMMApi();
$fapi = new socialsmedia_api();

if (!function_exists('adminOrderProviderCurrencyFactor')) {
    function adminOrderProviderCurrencyFactor($conn, $providerCurrency): float
    {
        $providerCode = currencyNormaliseCode($providerCurrency) ?: 'USD';
        return currencyConvertCodes($conn, 1.0, $providerCode, siteCurrencyCode());
    }
}

/*
 * ==============================================
 * Advanced order filters (filter chip bar)
 * Created / Provider / Service / Mode / Profit / Charge / Source / Quantity / Fail reason
 * Every value is cast or whitelisted before it is inlined into SQL, so these
 * fragments never need bound parameters (avoids placeholder-name clashes with
 * the search branches below).
 * ==============================================
 */
function adminOrdersListParam(string $key): array
{
    if (!isset($_GET[$key])) {
        return [];
    }
    $v = $_GET[$key];
    if (!is_array($v)) {
        $v = explode(",", (string) $v);
    }
    $out = [];
    foreach ($v as $item) {
        if (is_array($item)) {
            continue;
        }
        $item = trim((string) $item);
        if ($item !== "") {
            $out[] = $item;
        }
    }
    return array_values(array_unique($out));
}

function adminOrdersNumberParam(string $key): ?float
{
    if (!isset($_GET[$key]) || is_array($_GET[$key])) {
        return null;
    }
    $raw = trim((string) $_GET[$key]);
    if ($raw === "" || !is_numeric($raw)) {
        return null;
    }
    $f = (float) $raw;
    return is_finite($f) ? $f : null;
}

function adminOrdersSqlNumber(float $n): string
{
    return rtrim(rtrim(number_format($n, 8, ".", ""), "0"), ".") ?: "0";
}

/** Fail reason key => [label, LIKE patterns matched against the provider error text]. */
function adminOrdersFailReasons(): array
{
    return [
        "balance" => [
            "Not enough provider balance",
            ["%not enough%balance%", "%not enough%fund%", "%insufficient%balance%", "%insufficient%fund%", "%low balance%"],
        ],
        "api_key" => [
            "Invalid provider API key",
            ["%invalid%key%", "%incorrect%key%", "%wrong%key%", "%key%invalid%"],
        ],
        "min" => [
            "Quantity below minimum allowed",
            ["%less than min%", "%below min%", "%under min%", "%quantity%minimum%", "%min%quantity%"],
        ],
        "max" => [
            "Quantity exceeds maximum allowed",
            ["%more than max%", "%exceed%max%", "%above max%", "%greater than max%", "%quantity%maximum%"],
        ],
        "increment" => [
            "Quantity does not match provider increment",
            ["%increment%"],
        ],
        "duplicate" => [
            "Link duplicate. Order with this link already in progress",
            ["%duplicate%", "%already in progress%", "%active order%", "%same link%"],
        ],
    ];
}

function adminOrdersFailReasonSql(string $key): string
{
    $map = adminOrdersFailReasons();
    if (!isset($map[$key])) {
        return "1=0";
    }
    $hay = "LOWER(CONCAT(orders.order_error, ' ', orders.order_detail))";
    $likes = [];
    foreach ($map[$key][1] as $pattern) {
        $likes[] = "$hay LIKE '$pattern'";
    }
    return "(" . adminOrdersFailHasErrorSql() . " AND (" . implode(" OR ", $likes) . "))";
}

function adminOrdersFailHasErrorSql(): string
{
    return "(orders.order_error NOT IN ('', '-') OR orders.order_detail LIKE '%\"error\"%')";
}

/** Order source => SQL condition. These replace the default dripfeed/subscription condition. */
function adminOrdersSourceMap(): array
{
    return [
        "site" => ["New order form", "(orders.order_where='site' AND orders.dripfeed='1' AND orders.subscriptions_type='1')"],
        "api" => ["API", "(orders.order_where='api' AND orders.dripfeed='1' AND orders.subscriptions_type='1')"],
        "subscription" => ["Subscription", "(orders.subscriptions_type='2')"],
        "dripfeed" => ["Drip-feed", "(orders.dripfeed='2')"],
    ];
}

function adminOrdersSourceSql(): string
{
    $map = adminOrdersSourceMap();
    $parts = [];
    foreach (adminOrdersListParam("source") as $key) {
        if (isset($map[$key])) {
            $parts[] = $map[$key][1];
        }
    }
    return $parts ? "(" . implode(" OR ", $parts) . ")" : "";
}

/** Provider / profit / charge / quantity / fail-reason filters, as " AND ..." SQL. */
function adminOrdersAdvancedFilters(): string
{
    $sql = "";

    $providerIds = array_values(array_unique(array_filter(
        array_map("intval", adminOrdersListParam("provider")),
        fn($v) => $v > 0,
    )));
    if ($providerIds) {
        $sql .= " AND orders.service_id IN (SELECT services.service_id FROM services WHERE services.service_api IN (" .
            implode(",", $providerIds) . ")) ";
    }

    // Cost is stored in order_profit (see reports.php: profit = charge - SUM(order_profit)).
    $profitExpr = "(COALESCE(orders.order_charge,0) - COALESCE(orders.order_profit,0))";
    $min = adminOrdersNumberParam("profit_min");
    $max = adminOrdersNumberParam("profit_max");
    if ($min !== null) {
        $sql .= " AND $profitExpr >= " . adminOrdersSqlNumber($min) . " ";
    }
    if ($max !== null) {
        $sql .= " AND $profitExpr <= " . adminOrdersSqlNumber($max) . " ";
    }
    if (!empty($_GET["profit_neg"]) && $_GET["profit_neg"] !== "0") {
        $sql .= " AND $profitExpr < 0 ";
    }

    foreach (["charge" => "orders.order_charge", "qty" => "orders.order_quantity"] as $param => $col) {
        $min = adminOrdersNumberParam($param . "_min");
        $max = adminOrdersNumberParam($param . "_max");
        if ($min !== null) {
            $sql .= " AND $col >= " . adminOrdersSqlNumber($min) . " ";
        }
        if ($max !== null) {
            $sql .= " AND $col <= " . adminOrdersSqlNumber($max) . " ";
        }
    }

    $failParts = [];
    foreach (adminOrdersListParam("fail") as $key) {
        if (isset(adminOrdersFailReasons()[$key])) {
            $failParts[] = adminOrdersFailReasonSql($key);
        }
    }
    if ($failParts) {
        $sql .= " AND (" . implode(" OR ", $failParts) . ") ";
    }

    return $sql;
}

/** Date range SQL for the option counts: [sql, params]. */
function adminOrdersCountDateSql(): array
{
    $range = $_GET["date_range_select"] ?? "";
    $days = ["last7" => 7, "last30" => 30, "last90" => 90];
    if (isset($days[$range])) {
        return [" AND orders.order_create >= DATE_SUB(NOW(), INTERVAL " . $days[$range] . " DAY)", []];
    }
    if ($range === "lastYear") {
        return [" AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 1 YEAR)", []];
    }
    if ($range === "custom" && !empty($_GET["custom_date_range"])) {
        $custom = urldecode(trim((string) $_GET["custom_date_range"]));
        if (strpos($custom, " to ") !== false) {
            [$s, $e] = array_map("trim", explode(" to ", $custom, 2));
            if (strtotime($s) && strtotime($e)) {
                if (strtotime($s) > strtotime($e)) {
                    [$s, $e] = [$e, $s];
                }
                return [
                    " AND orders.order_create >= :cs AND orders.order_create < DATE_ADD(:ce, INTERVAL 1 DAY)",
                    [":cs" => $s, ":ce" => $e],
                ];
            }
        }
    }
    return ["", []];
}

// Option lists + counts for the filter chips (Provider / Service / Mode / Source / Fail reason).
if (route(2) == "filter_options"):
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    [$optDateSql, $optDateParams] = adminOrdersCountDateSql();

    $runCount = function (string $extraSql) use ($conn, $optDateSql, $optDateParams): int {
        $st = $conn->prepare("SELECT COUNT(*) FROM orders WHERE 1=1 $optDateSql $extraSql");
        $st->execute($optDateParams);
        return (int) $st->fetchColumn();
    };

    // Providers (count orders by the provider their service is mapped to)
    $provCounts = [];
    $st = $conn->prepare(
        "SELECT services.service_api AS pid, COUNT(*) AS c
         FROM orders INNER JOIN services ON services.service_id = orders.service_id
         WHERE services.service_api <> 0 $optDateSql
         GROUP BY services.service_api",
    );
    $st->execute($optDateParams);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $provCounts[(int) $r["pid"]] = (int) $r["c"];
    }
    $providers = [];
    foreach ($conn->query("SELECT id, api_name FROM service_api ORDER BY api_name ASC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $providers[] = [
            "id" => (int) $r["id"],
            "name" => (string) $r["api_name"],
            "count" => $provCounts[(int) $r["id"]] ?? 0,
        ];
    }

    $services = [];
    foreach ($conn->query("SELECT service_id, service_name, service_type FROM services ORDER BY service_id ASC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $services[] = [
            "id" => (int) $r["service_id"],
            "name" => (string) $r["service_name"],
            "disabled" => (string) $r["service_type"] === "1",
        ];
    }

    $sources = [];
    foreach (adminOrdersSourceMap() as $key => [$label, $cond]) {
        $sources[] = ["key" => $key, "label" => $label, "count" => $runCount(" AND $cond")];
    }

    $failRows = [];
    $failSelect = [];
    foreach (adminOrdersFailReasons() as $key => [$label]) {
        $failSelect[] = "SUM(CASE WHEN " . adminOrdersFailReasonSql($key) . " THEN 1 ELSE 0 END) AS `f_$key`";
    }
    $st = $conn->prepare(
        "SELECT " . implode(",", $failSelect) . " FROM orders WHERE " . adminOrdersFailHasErrorSql() . " $optDateSql",
    );
    $st->execute($optDateParams);
    $failCounts = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    foreach (adminOrdersFailReasons() as $key => [$label]) {
        $failRows[] = ["key" => $key, "label" => $label, "count" => (int) ($failCounts["f_$key"] ?? 0)];
    }

    echo json_encode([
        "providers" => $providers,
        "services" => $services,
        "modes" => [
            ["key" => "auto", "label" => "Auto", "count" => $runCount(" AND orders.order_api > 0 AND orders.api_serviceid > 0")],
            ["key" => "manuel", "label" => "Manual", "count" => $runCount(" AND orders.order_api = 0 AND orders.api_serviceid = 0")],
        ],
        "sources" => $sources,
        "fail" => $failRows,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
endif;

// Handle service counter dropdown requests
// In your orders.php controller where you handle the counter endpoint
if (route(2) == "counter"):
    // Build counts with the default filter context (order_type removed)
    // Always use the default values for dripfeed and subscriptions_type
    $dripfeedParam = 1;
    $subParam = 1;

    // Optional: also respect date_range_select/custom_date_range in counts
    $dateFilterSQL = "";
    $dateParams = [];
    if (
        isset($_GET["date_range_select"]) &&
        $_GET["date_range_select"] !== ""
    ) {
        $range = $_GET["date_range_select"];
        if (in_array($range, ["last7", "last30", "last90"], true)) {
            $dateFilterSQL .=
                " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL " .
                (int) substr($range, 4) .
                " DAY)";
        } elseif ($range === "lastYear") {
            $dateFilterSQL .=
                " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
        } elseif ($range === "custom" && !empty($_GET["custom_date_range"])) {
            $custom_range = urldecode(trim($_GET["custom_date_range"]));
            if (strpos($custom_range, " to ") !== false) {
                [$startDate, $endDate] = explode(" to ", $custom_range, 2);
                $startDate = trim($startDate);
                $endDate = trim($endDate);
                if ($startDate && $endDate) {
                    $dateFilterSQL .=
                        " AND orders.order_create >= :startDate AND orders.order_create < DATE_ADD(:endDate, INTERVAL 1 DAY)";
                    $dateParams[":startDate"] = $startDate;
                    $dateParams[":endDate"] = $endDate;
                }
            }
        }
    }

    // Apply mode filter to counter if present
    $counterModeSQL = "";
    $counterModeParams = [];
    if (isset($_GET["mode"]) && $_GET["mode"] == "manuel") {
        $counterModeSQL = " AND orders.order_api=0 AND orders.api_serviceid=0";
    } elseif (isset($_GET["mode"]) && $_GET["mode"] == "auto") {
        $counterModeSQL =
            " AND orders.order_api > 0 AND orders.api_serviceid > 0";
    }

    $countStmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM orders WHERE orders.dripfeed=:dripfeed AND orders.subscriptions_type=:sub {$counterModeSQL} {$dateFilterSQL}",
    );
    $countParams = array_merge(
        ["dripfeed" => $dripfeedParam, "sub" => $subParam],
        $dateParams,
    );
    $countStmt->execute($countParams);
    $cntRow = $countStmt->fetch(PDO::FETCH_ASSOC);
    $count = (int) ($cntRow["c"] ?? 0);

    $services = $conn
        ->query("SELECT service_id, service_name, service_type FROM services")
        ->fetchAll(PDO::FETCH_ASSOC);

    // Build base URL and preserve other query params properly
    $currentPage = is_numeric(route(2)) ? route(2) : 1;
    $validStatusList = [
        "all",
        "pending",
        "inprogress",
        "completed",
        "partial",
        "canceled",
        "processing",
        "fail",
        "error",
        "cronpending",
        "awaiting",
    ];
    $currentStatus = "all";
    if (isset($status) && $status) {
        $currentStatus = $status;
    } elseif (in_array(route(3), $validStatusList)) {
        $currentStatus = route(3);
    }
    $baseUrl = site_url("admin/orders/" . $currentPage . "/" . $currentStatus);
    $qsArrAll = $_GET;
    unset($qsArrAll["service_id"]);
    $qsAll = http_build_query($qsArrAll);

    // Prevent caching of this generated menu HTML
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");

    // Selected services for pre-check
    $selectedServices = [];
    if (isset($_GET["service_id"])) {
        $selectedServices = is_array($_GET["service_id"])
            ? array_map("intval", $_GET["service_id"])
            : [(int) $_GET["service_id"]];
    }

    // Start list wrapper
    echo '<div class="svc-list">';

    // (removed "All services" row per user request)

    // Prepare per-service count statement that respects current filters
    $svcStmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM orders WHERE service_id = :sid AND dripfeed = :dripfeed AND subscriptions_type = :sub {$counterModeSQL} {$dateFilterSQL}",
    );

    foreach ($services as $service) {
        $svcParams = array_merge(
            [
                ":sid" => $service["service_id"],
                ":dripfeed" => $dripfeedParam,
                ":sub" => $subParam,
            ],
            $dateParams,
        );
        $svcStmt->execute($svcParams);
        $svcCount = (int) ($svcStmt->fetch(PDO::FETCH_ASSOC)["c"] ?? 0);
        $checked = in_array(
            (int) $service["service_id"],
            $selectedServices,
            true,
        )
            ? "checked"
            : "";
        $muted = $service["service_type"] == 1 ? ' style="color:#c1c1c1;"' : "";

        echo '<div class="svc-row">';
        echo '  <label class="svc-check-label"' . $muted . ">";
        echo '    <input type="checkbox" name="service_id[]" class="svc-check" value="' .
            (int) $service["service_id"] .
            '" ' .
            $checked .
            ">";
        echo '    <span class="label-id">' .
            (int) $service["service_id"] .
            "</span>";
        echo '    <span class="svc-title">' .
            htmlspecialchars($service["service_name"]) .
            "</span>";
        echo "  </label>";
        echo "</div>";
    }

    echo "</div>";

    // Sticky footer
    echo '<div class="svc-footer">';
    echo '  <button type="button" id="svc-apply" class="btn btn-primary btn-sm">Apply</button> ';
    echo '  <button type="button" id="svc-clear" class="btn btn-default btn-sm">Clear</button>';
    echo "</div>";

    exit();
endif;

// Retrieve session data if available
if (isset($_SESSION["client"]["data"])):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

if (route(2) && is_numeric(route(2))):
    $page = route(2);
else:
    $page = 1;
endif;

$statusList = [
    "all",
    "pending",
    "inprogress",
    "completed",
    "partial",
    "canceled",
    "processing",
    "fail",
    "error",
    "cronpending",
    "awaiting",
];
if (route(3) && in_array(route(3), $statusList)):
    $status = route(3);
else:
    $status = "all";
endif;

/*
 * ==============================================
 * Order Type Filter via the "User" header dropdown
 * Options: All, New Orders form, API, Mass order form,
 *          Subscription, Drip-feed, Refill
 * ==============================================
 */
$orderType = isset($_GET["order_type"]) ? $_GET["order_type"] : "all";

// Set default parameters for the base query.
// By default we use dripfeed=1 and subscriptions_type=1.
$dripfeedParam = 1;
$subParam = 1;
$orderTypeFilter = "";

switch ($orderType) {
    case "site": // New Orders form
        $orderTypeFilter = " AND orders.order_where = 'site' ";
        break;
    case "api": // API orders
        $orderTypeFilter = " AND orders.order_where = 'api' ";
        break;
    case "mass": // Mass order form
        $orderTypeFilter = " AND orders.order_where = 'mass' ";
        break;
    case "subscription": // Subscription orders
        $subParam = 2;
        break;
    case "dripfeed": // Drip-feed orders
        $dripfeedParam = 2;
        break;
    case "refill": // Refill orders (orders with order_detail containing refill info)
        $orderTypeFilter = " AND orders.order_detail LIKE '%refill%' ";
        break;
    default:
        // 'all' – no extra filter
        break;
}

// Flag: is a search request active?
$isSearchActive =
    isset($_GET["search_type"], $_GET["search"]) && $_GET["search"] !== "";

// Build the default condition string to be used in queries.
$defaultCondition = "orders.dripfeed='{$dripfeedParam}' AND orders.subscriptions_type='{$subParam}'";

// "Source" filter chip: an explicit source selection replaces the default
// dripfeed/subscription condition (so Subscription / Drip-feed parents can be listed).
$sourceFilterSql = adminOrdersSourceSql();
if ($sourceFilterSql !== "") {
    $defaultCondition = $sourceFilterSql;
}

// If user is searching, do not force the default dripfeed/subscription filter
$defaultConditionEffective = $isSearchActive ? "1=1" : $defaultCondition;

// Normalize selected services (multiple allowed)
$selectedServices = [];
if (isset($_GET["service_id"])) {
    if (is_array($_GET["service_id"])) {
        $selectedServices = array_values(
            array_filter(array_map("intval", $_GET["service_id"])),
        );
    } elseif (
        is_string($_GET["service_id"]) &&
        strpos($_GET["service_id"], ",") !== false
    ) {
        $selectedServices = array_values(
            array_filter(
                array_map("intval", explode(",", $_GET["service_id"])),
            ),
        );
    } else {
        $selectedServices = [(int) $_GET["service_id"]];
    }
}

/*
 * ==============================================
 * Build the search criteria.
 * (Supports existing GET parameters like search, mode, service_id, etc.)
 * ==============================================
 */

//   // Build your base condition first
// $defaultCondition = "orders.dripfeed='{$dripfeedParam}' && orders.subscriptions_type='{$subParam}'";

// Process the date range filter (do this before you build your search query)
$mainDateParams = [];
// Apply date filters regardless of search
if (isset($_GET["date_range_select"]) && $_GET["date_range_select"] !== "") {
    $range = $_GET["date_range_select"];
    if (in_array($range, ["last7", "last30", "last90"], true)) {
        // Orders created within the last 7 / 30 / 90 days
        $defaultConditionEffective .=
            " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL " .
            (int) substr($range, 4) .
            " DAY)";
    } elseif ($range === "lastYear") {
        // Orders created within the last year
        $defaultConditionEffective .=
            " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
    } elseif (
        $range === "custom" &&
        isset($_GET["custom_date_range"]) &&
        !empty($_GET["custom_date_range"])
    ) {
        // Decode the URL parameter first.
        $custom_range = urldecode(trim($_GET["custom_date_range"]));
        // Guard against malformed custom ranges
        if (strpos($custom_range, " to ") !== false) {
            [$startDate, $endDate] = explode(" to ", $custom_range, 2);
            $startDate = trim($startDate);
            $endDate = trim($endDate);
            // BUG 23 FIX: Validate date format
            if (!strtotime($startDate) || !strtotime($endDate)) {
                $custom_range = "";
            } else {
                // Swap if startDate > endDate
                if (strtotime($startDate) > strtotime($endDate)) {
                    [$startDate, $endDate] = [$endDate, $startDate];
                }
                // Use bound params for main query
                $defaultConditionEffective .=
                    " AND orders.order_create >= :startDate AND orders.order_create < DATE_ADD(:endDate, INTERVAL 1 DAY)";
                $mainDateParams[":startDate"] = $startDate;
                $mainDateParams[":endDate"] = $endDate;
            }
        }
    }
}

$search_add = "";
$search = "";
$search_link = "";
$search_word = "";
$search_where = "";
$svcParams = [];
$searchParams = []; // NEW: hold named params like :oid, :aid, :sid for both COUNT and SELECT
$badgeParams = [];

/**
 * Build a comprehensive search link preserving all active GET filters.
 * Excludes page number (handled by caller) and can accept overrides.
 */
function buildOrdersSearchLink(array $overrides = []): string
{
    $parts = [];

    // Preserve search params (may be overridden)
    if (!empty($_GET['search']) && !isset($overrides['search'])) {
        $parts[] = 'search=' . urlencode($_GET['search']);
    } elseif (!empty($overrides['search'])) {
        $parts[] = 'search=' . urlencode($overrides['search']);
    }
    if (!empty($_GET['search_type']) && !isset($overrides['search_type'])) {
        $parts[] = 'search_type=' . urlencode($_GET['search_type']);
    } elseif (!empty($overrides['search_type'])) {
        $parts[] = 'search_type=' . urlencode($overrides['search_type']);
    }

    // Preserve date filters
    if (!empty($_GET['date_range_select'])) {
        $parts[] = 'date_range_select=' . urlencode($_GET['date_range_select']);
    }
    if (!empty($_GET['custom_date_range'])) {
        $parts[] = 'custom_date_range=' . urlencode($_GET['custom_date_range']);
    }

    // Preserve mode filter
    if (!empty($_GET['mode'])) {
        $parts[] = 'mode=' . urlencode($_GET['mode']);
    }

    if (!empty($_GET['per_page']) && !is_array($_GET['per_page'])) {
        $parts[] = 'per_page=' . urlencode($_GET['per_page']);
    }
    // Preserve filter-chip params (arrays and scalars)
    foreach (['provider', 'service_id', 'source', 'fail'] as $arrKey) {
        foreach (adminOrdersListParam($arrKey) as $item) {
            $parts[] = $arrKey . '[]=' . urlencode($item);
        }
    }
    foreach (['profit_min', 'profit_max', 'profit_neg', 'charge_min', 'charge_max', 'qty_min', 'qty_max'] as $numKey) {
        if (isset($_GET[$numKey]) && !is_array($_GET[$numKey]) && $_GET[$numKey] !== '') {
            $parts[] = $numKey . '=' . urlencode($_GET[$numKey]);
        }
    }

    // Preserve service filter
    if (!empty($_GET['service'])) {
        $parts[] = 'service=' . urlencode($_GET['service']);
    }

    // Preserve order_type filter
    if (!empty($_GET['order_type'])) {
        $parts[] = 'order_type=' . urlencode($_GET['order_type']);
    }

    // Preserve dripfeed filter
    if (isset($_GET['dripfeed']) && $_GET['dripfeed'] !== '') {
        $parts[] = 'dripfeed=' . urlencode($_GET['dripfeed']);
    }

    // Preserve subscriptions_type filter
    if (isset($_GET['subscriptions_type']) && $_GET['subscriptions_type'] !== '') {
        $parts[] = 'subscriptions_type=' . urlencode($_GET['subscriptions_type']);
    }

    // Preserve status[] filters (multiple)
    if (!empty($_GET['status']) && is_array($_GET['status'])) {
        foreach ($_GET['status'] as $st) {
            $parts[] = 'status[]=' . urlencode($st);
        }
    }

    // Preserve sort params
    if (!empty($_GET['sort_by'])) {
        $parts[] = 'sort_by=' . urlencode($_GET['sort_by']);
    }
    if (!empty($_GET['sort_dir'])) {
        $parts[] = 'sort_dir=' . urlencode($_GET['sort_dir']);
    }

    // Apply overrides that are new additions
    foreach ($overrides as $key => $val) {
        if ($key === 'search' || $key === 'search_type') continue; // handled above
        $parts[] = urlencode($key) . '=' . urlencode($val);
    }

    return !empty($parts) ? '?' . implode('&', $parts) : '';
}

/**
 * Build SQL CASE for effective status.
 * NOTE (BUG 22): By design, if order_status='completed' but order_error contains 'error',
 * the effective status will be 'error'. The 'canceled' check is first and takes priority.
 * All other statuses (including 'completed') fall through to the error/fail checks.
 * This is intentional: completed orders with lingering error fields should be flagged.
 */
function effectiveStatusCaseSql()
{
    return "CASE
        WHEN orders.order_status = 'canceled' THEN 'canceled'

        WHEN (
            (orders.order_error IS NOT NULL AND orders.order_error <> '' AND orders.order_error <> '-' AND LOWER(orders.order_error) LIKE '%error%')
            OR (orders.order_detail IS NOT NULL AND orders.order_detail <> '' AND (
                JSON_EXTRACT(orders.order_detail, '$.error') IS NOT NULL
                OR LOWER(orders.order_detail) LIKE '%\"error\":%'
            ))
        ) THEN 'error'

        WHEN (
            (orders.order_error IS NOT NULL AND orders.order_error <> '' AND orders.order_error <> '-' AND LOWER(orders.order_error) LIKE '%fail%')
            OR (orders.order_detail IS NOT NULL AND orders.order_detail <> '' AND LOWER(orders.order_detail) LIKE '%fail%')
        ) THEN 'fail'

        WHEN orders.order_detail = 'cronpending' AND orders.order_status = 'pending' THEN 'awaiting'

        ELSE orders.order_status
    END";
}

function buildInClause($conn, array $ints, string $aliasKey)
{
    $ints = array_values(
        array_unique(
            array_filter($ints, function ($v) {
                return is_int($v) || ctype_digit((string) $v);
            }),
        ),
    );
    $ints = array_map("intval", $ints);
    $ints = array_values(array_filter($ints, fn($v) => $v > 0));
    if (!$ints) {
        return ["", []];
    }
    $ph = [];
    $params = [];
    foreach ($ints as $i => $v) {
        $k = ":{$aliasKey}_$i";
        $ph[] = $k;
        $params[$k] = $v;
    }
    return [" AND orders.service_id IN (" . implode(",", $ph) . ") ", $params];
}

/**
 * Build mode/service filter SQL and parameters (without status)
 */
function buildModeServiceFilters($conn, $selectedServices)
{
    $filterSql = "";
    $filterParams = [];

    // Mode filters
    if (isset($_GET["mode"]) && $_GET["mode"] == "manuel") {
        $filterSql .= " AND orders.order_api=0 AND orders.api_serviceid=0";
    } elseif (isset($_GET["mode"]) && $_GET["mode"] == "auto") {
        $filterSql .= " AND orders.order_api > 0 AND orders.api_serviceid > 0";
    }

    // Service filters
    if (!empty($selectedServices)) {
        [$svcSql, $svcParams] = buildInClause($conn, $selectedServices, "sid");
        $filterSql .= $svcSql;
        $filterParams = array_merge($filterParams, $svcParams);
    }

    // Provider / profit / charge / quantity / fail-reason chips (inlined, validated SQL)
    $filterSql .= adminOrdersAdvancedFilters();

    return [$filterSql, $filterParams];
}

/**
 * Build status-specific filter SQL
 */
function buildStatusFilterSql($status)
{
    if ($status == "all") {
        return "";
    }
    // Tabs must match the same derived status the badge column renders, otherwise a row
    // can display "Error" in the table yet be absent from the Error tab.
    $renderable = [
        "pending",
        "inprogress",
        "processing",
        "completed",
        "partial",
        "canceled",
        "fail",
        "error",
        "cronpending",
        "awaiting",
    ];
    if (!in_array($status, $renderable, true)) {
        return " AND 1=0 ";
    }
    // "cronpending" is the legacy name of the derived "awaiting" status.
    $target = $status == "cronpending" ? "awaiting" : $status;

    return " AND (" . effectiveStatusCaseSql() . ") = '{$target}' ";
}

if (isset($_GET["search_type"], $_GET["search"]) && $_GET["search"] !== "") {
    $search_where = $_GET["search_type"] ?? "";
    $search_word = isset($_GET["search"]) ? trim((string) $_GET["search"]) : "";

    // normalize non-ASCII commas to ASCII comma, strip BOM
    $search_word = preg_replace("/[，､﹐﹑٬،]/u", ",", $search_word);
    $search_word = preg_replace("/\x{FEFF}/u", "", $search_word);

    // helper: force empty results safely
    $forceEmpty = function () use (
        &$search,
        $defaultConditionEffective,
        $orderTypeFilter,
    ) {
        $search = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter";
    };

    // Build mode and service filters
    [$modeServiceSql, $modeServiceParams] = buildModeServiceFilters(
        $conn,
        $selectedServices,
    );
    // Build status-specific filter SQL
    $statusSql = buildStatusFilterSql($status);

    switch ($search_where) {
        case "order_id":
            // split on commas (works after rawurldecode)
            $rawIds = preg_split(
                "/\s*,\s*/u",
                $search_word,
                -1,
                PREG_SPLIT_NO_EMPTY,
            );

            // keep only numeric tokens
            $ids = [];
            foreach ($rawIds as $tok) {
                if (preg_match('/^\d+$/', $tok)) {
                    $ids[] = (int) $tok;
                }
            }
            $ids = array_values(array_unique($ids));

            if (!$ids) {
                $search_badge_base = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
                $search = $search_badge_base;
                $count = 0;
                $search_link = buildOrdersSearchLink();
                $badgeParams = array_merge(
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                );
                break;
            }

            // build placeholders :oid_0, :oid_1, …
            $ph = [];
            $phParamsIds = [];
            foreach ($ids as $i => $v) {
                $k = ":oid_$i";
                $ph[] = $k;
                $phParamsIds[$k] = $v;
            }

            $search_badge_base =
                "WHERE orders.order_id IN (" .
                implode(",", $ph) .
                ") AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;

            $sqlCount = "SELECT COUNT(*) FROM orders
                 INNER JOIN clients ON clients.client_id = orders.client_id
                 $search";
            $countStmt = $conn->prepare($sqlCount);
            $countStmt->execute(
                array_merge(
                    $phParamsIds,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $countStmt->fetchColumn();

            $search_link = buildOrdersSearchLink();

            // make placeholders available for final SELECT
            $phParams = isset($phParams)
                ? array_merge($phParams, $phParamsIds)
                : $phParamsIds;

            $badgeParams = array_merge(
                $phParamsIds,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        case "api_orderid":
            $search_badge_base = "WHERE orders.api_orderid = :aid AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;
            $searchParams[":aid"] = $search_word; // NEW

            $count = $conn->prepare(
                "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search",
            );
            $count->execute(
                array_merge(
                    $searchParams,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $count->fetchColumn();

            $search_link = buildOrdersSearchLink();

            $badgeParams = array_merge(
                $searchParams,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        case "username":
            // exact username -> find client_id(s) then filter orders
            $st = $conn->prepare(
                "SELECT client_id FROM clients WHERE username = :u",
            );
            $st->execute([":u" => $search_word]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) {
                $search_badge_base = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
                $search = $search_badge_base;
                $count = 0;
                $search_link = buildOrdersSearchLink();
                $badgeParams = array_merge(
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                );
                break;
            }

            $ids = array_values(
                array_unique(
                    array_map("intval", array_column($rows, "client_id")),
                ),
            );

            // build named placeholders for IN(...) to avoid mixing positional and named params
            $ph = [];
            $phParams = [];
            foreach ($ids as $i => $idVal) {
                $k = ":cid_$i";
                $ph[] = $k;
                $phParams[$k] = $idVal;
            }

            $search_badge_base =
                "WHERE orders.client_id IN (" .
                implode(",", $ph) .
                ") AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;

            $sql = "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search";
            $countStmt = $conn->prepare($sql);
            $countStmt->execute(
                array_merge(
                    $phParams,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $countStmt->fetchColumn();

            $search_link = buildOrdersSearchLink();

            $badgeParams = array_merge(
                $phParams,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        case "order_url":
            // User input as-is
            $raw = trim($search_word);

            // Common normalizations:
            // - percent-encoded variant
            // - strip protocol (http/https)
            // - strip leading www.
            $enc = rawurlencode($raw);
            $dec = urldecode($raw);
            $noProto = preg_replace("#^https?://#i", "", $raw);
            $noWWW = preg_replace("#^www\.#i", "", $noProto);

            $search_badge_base = "WHERE (
                INSTR(orders.order_url, :q_raw) > 0
                OR INSTR(orders.order_url, :q_enc) > 0
                OR INSTR(orders.order_url, :q_dec) > 0
                OR INSTR(orders.order_url, :q_noproto) > 0
                OR INSTR(REPLACE(REPLACE(orders.order_url,'http://',''),'https://',''), :q_nowww) > 0
            ) AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;

            $phParams = [
                ":q_raw" => $raw,
                ":q_enc" => $enc,
                ":q_dec" => $dec,
                ":q_noproto" => $noProto,
                ":q_nowww" => $noWWW,
            ];

            $count = $conn->prepare(
                "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search",
            );
            $count->execute(
                array_merge(
                    $phParams,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $count->fetchColumn();

            $search_link = buildOrdersSearchLink();

            $badgeParams = array_merge(
                $phParams,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        case "service_id":
            if (!ctype_digit($search_word)) {
                $search_badge_base = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
                $search = $search_badge_base;
                $count = 0;
                $search_link = buildOrdersSearchLink();
                $badgeParams = array_merge(
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                );
                break;
            }
            $search_badge_base = "WHERE orders.service_id = :sid AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;
            $searchParams[":sid"] = (int) $search_word; // NEW

            $count = $conn->prepare(
                "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search",
            );
            $count->execute(
                array_merge(
                    $searchParams,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $count->fetchColumn();

            $search_link = buildOrdersSearchLink();

            $badgeParams = array_merge(
                $searchParams,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        case "provider":
            // Find provider ids by exact provider name (service_api.api_name)
            $pst = $conn->prepare(
                "SELECT id FROM service_api WHERE api_name = :n",
            );
            $pst->execute([":n" => $search_word]);
            $apiRows = $pst->fetchAll(PDO::FETCH_ASSOC);

            if (!$apiRows) {
                $search_badge_base = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
                $search = $search_badge_base;
                $count = 0;
                $search_link = buildOrdersSearchLink();
                $badgeParams = array_merge(
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                );
                break;
            }

            $apiIds = array_values(
                array_unique(array_map("intval", array_column($apiRows, "id"))),
            );

            // Build named placeholders for IN(...)
            $ph = [];
            $phParamsProvider = [];
            foreach ($apiIds as $i => $val) {
                $k = ":aid_$i";
                $ph[] = $k;
                $phParamsProvider[$k] = $val;
            }

            $search_badge_base =
                "WHERE services.service_api IN (" .
                implode(",", $ph) .
                ") AND services.service_api <> 0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;

            // COUNT must join services to use services.service_api in WHERE
            // S-RT-03: LEFT JOIN keeps every order row visible; the WHERE clause still
            // requires a provider mapping, so deleted services simply do not match.
            $sql = "SELECT COUNT(*) AS c FROM orders
                INNER JOIN clients  ON clients.client_id   = orders.client_id
                LEFT JOIN services ON services.service_id = orders.service_id
                $search";
            $countStmt = $conn->prepare($sql);
            $countStmt->execute(
                array_merge(
                    $phParamsProvider,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $countStmt->fetchColumn();

            $search_link = buildOrdersSearchLink();

            $badgeParams = array_merge(
                $phParamsProvider,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        case "ip_address":
            // exact IP -> clients.login_ip match -> client_id(s) -> filter orders
            $cst = $conn->prepare(
                "SELECT client_id FROM clients WHERE login_ip = :ip",
            );
            $cst->execute([":ip" => $search_word]);
            $crows = $cst->fetchAll(PDO::FETCH_ASSOC);

            if (!$crows) {
                $search_badge_base = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
                $search = $search_badge_base;
                $count = 0;
                $search_link = buildOrdersSearchLink();
                $badgeParams = array_merge(
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                );
                break;
            }

            $cids = array_values(
                array_unique(
                    array_map("intval", array_column($crows, "client_id")),
                ),
            );

            // build named placeholders
            $ph = [];
            $phParams = [];
            foreach ($cids as $i => $val) {
                $k = ":clid_$i";
                $ph[] = $k;
                $phParams[$k] = $val;
            }

            $search_badge_base =
                "WHERE orders.client_id IN (" .
                implode(",", $ph) .
                ") AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base . $statusSql;

            $sql = "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search";
            $countStmt = $conn->prepare($sql);
            $countStmt->execute(
                array_merge(
                    $phParams,
                    $modeServiceParams ?? [],
                    $mainDateParams ?? [],
                ),
            );
            $count = (int) $countStmt->fetchColumn();
            $search_link = buildOrdersSearchLink();

            $badgeParams = array_merge(
                $phParams,
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;

        default:
            $search_badge_base = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter $modeServiceSql";
            $search = $search_badge_base;
            $count = 0;
            $search_link = buildOrdersSearchLink();
            $badgeParams = array_merge(
                $modeServiceParams ?? [],
                $mainDateParams ?? [],
            );
            break;
    }
} elseif (isset($_GET["subscription"])) {
    $subs_id = intval($_GET["subscription"]);
    // Child orders created by local_auto_orders.php have subscriptions_type=1 and dripfeed=1
    $subParam = 1;
    $defaultCondition = "orders.dripfeed='{$dripfeedParam}' AND orders.subscriptions_type='{$subParam}'";
    $defaultConditionEffective = $defaultCondition;

    [$modeServiceSql, $modeServiceParams] = buildModeServiceFilters(
        $conn,
        $selectedServices,
    );
    $statusSql = buildStatusFilterSql($status);

    $search_badge_base =
        "WHERE orders.subscriptions_parentid = :subs_parent_id AND " .
        $defaultConditionEffective .
        " " .
        $orderTypeFilter .
        " " .
        $modeServiceSql;
    $subscriptionParams = [":subs_parent_id" => $subs_id];

    // Post-type filter: separate new vs old child orders via subscription_logs
    if (
        isset($_GET["post_type"]) &&
        in_array($_GET["post_type"], ["new", "old"])
    ) {
        $post_type = $_GET["post_type"];
        $postTypeSql = " AND EXISTS (
            SELECT 1 FROM subscription_logs
            WHERE subscription_logs.subscription_id = orders.subscriptions_parentid
                AND subscription_logs.post_url = orders.order_url
                AND subscription_logs.post_type = :post_type
        )";
        $search_badge_base .= $postTypeSql;
        $subscriptionParams[":post_type"] = $post_type;
    }

    $search = $search_badge_base . $statusSql;

    $count = $conn->prepare(
        "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search ",
    );
    $count->execute(
        array_merge(
            $subscriptionParams,
            $modeServiceParams ?? [],
            $mainDateParams ?? [],
        ),
    );
    $count = (int) $count->fetchColumn();
    $search_link = buildOrdersSearchLink(['subscription' => $subs_id]);

    $badgeParams = array_merge(
        $subscriptionParams,
        $modeServiceParams ?? [],
        $mainDateParams ?? [],
    );

    // Fetch subscription parent order details for display in view
    $subscriptionParent = null;
    try {
        $parentStmt = $conn->prepare("
            SELECT o.order_id, o.order_url, o.subscriptions_posts, o.subscriptions_old_posts,
                   o.subscriptions_min, o.subscriptions_max, o.subscriptions_delay,
                   o.subscriptions_status, o.subscriptions_expiry, s.service_name
            FROM orders o
            LEFT JOIN services s ON s.service_id = o.service_id
            WHERE o.order_id = :sid AND o.dripfeed = '1' AND o.subscriptions_type = '2'
        ");
        $parentStmt->execute(["sid" => $subs_id]);
        $subscriptionParent = $parentStmt->fetch(PDO::FETCH_ASSOC);

        if ($subscriptionParent) {
            // Count child orders by type (old vs new posts)
            // Using subscription_logs table (orders_subscription_posts is not populated by local cron)
            $childCountsStmt = $conn->prepare("
                SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) as old_count,
                    SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) as new_count
                FROM subscription_logs
                WHERE subscription_id = :sid
            ");
            $childCountsStmt->execute(["sid" => $subs_id]);
            $childCounts = $childCountsStmt->fetch(PDO::FETCH_ASSOC);

            $subscriptionParent["child_total"] =
                (int) ($childCounts["total"] ?? 0);
            $subscriptionParent["child_old_count"] =
                (int) ($childCounts["old_count"] ?? 0);
            $subscriptionParent["child_new_count"] =
                (int) ($childCounts["new_count"] ?? 0);
        }
    } catch (Exception $e) {
        error_log(
            "Failed to fetch subscription parent details: " . $e->getMessage(),
        );
    }
} elseif (isset($_GET["dripfeed"])) {
    $drip_id = intval($_GET["dripfeed"]);

    [$modeServiceSql, $modeServiceParams] = buildModeServiceFilters(
        $conn,
        $selectedServices,
    );
    $statusSql = buildStatusFilterSql($status);

    $search_badge_base =
        "WHERE orders.dripfeed_id = :dripfeed_id AND " .
        $defaultConditionEffective .
        " " .
        $orderTypeFilter .
        " " .
        $modeServiceSql;
    $dripfeedParams = [":dripfeed_id" => $drip_id];
    $search = $search_badge_base . $statusSql;

    $count = $conn->prepare(
        "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search ",
    );
    $count->execute(
        array_merge(
            $dripfeedParams,
            $modeServiceParams ?? [],
            $mainDateParams ?? [],
        ),
    );
    $count = (int) $count->fetchColumn();
    $search_link = "?dripfeed=" . $drip_id;

    $badgeParams = array_merge(
        $dripfeedParams,
        $modeServiceParams ?? [],
        $mainDateParams ?? [],
    );
} elseif ($status != "all") {
    // $search_link is rebuilt from the full query string below so every active
    // filter chip survives pagination.

    [$modeServiceSql, $modeServiceParams] = buildModeServiceFilters(
        $conn,
        $selectedServices,
    );
    $statusSql = buildStatusFilterSql($status);

    $search_badge_base = "WHERE $defaultConditionEffective $orderTypeFilter $modeServiceSql";
    $search = $search_badge_base . $statusSql;

    $badgeParams = array_merge($modeServiceParams ?? [], $mainDateParams ?? []);

    // Must use the same INNER JOIN clients as the listing query, or the pager and the
    // "all" badge count orders whose client row no longer exists and never render.
    $count = $conn->prepare(
        "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search",
    );
    $count->execute($badgeParams);
    $count = (int) $count->fetchColumn();
} elseif ($status == "all") {
    // $search_link is rebuilt from the full query string below so every active
    // filter chip survives pagination.

    [$modeServiceSql, $modeServiceParams] = buildModeServiceFilters(
        $conn,
        $selectedServices,
    );
    $statusSql = buildStatusFilterSql($status);

    $search_badge_base = "WHERE $defaultConditionEffective $orderTypeFilter $modeServiceSql";
    $search = $search_badge_base . $statusSql;

    $badgeParams = array_merge($modeServiceParams ?? [], $mainDateParams ?? []);

    // Must use the same INNER JOIN clients as the listing query, or the pager and the
    // "all" badge count orders whose client row no longer exists and never render.
    $count = $conn->prepare(
        "SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search",
    );
    $count->execute($badgeParams);
    $count = (int) $count->fetchColumn();
}

// Preserve all current GET filters for pagination links
$qsForPager = $_GET;
if (isset($qsForPager["page"])) {
    unset($qsForPager["page"]);
}
// Only rebuild search_link if the search switch did not already set one
if (!isset($search_link) || $search_link === "") {
    $search_link = "";
    if (!empty($qsForPager)) {
        $search_link = "?" . http_build_query($qsForPager);
    }
}

$to = isset($_GET["per_page"]) && in_array((int) $_GET["per_page"], [100, 200, 500, 1000], true)
    ? (int) $_GET["per_page"]
    : 100;
$pageCount = ceil($count / $to);
if ($page > $pageCount) {
    $page = 1;
}
$where = $page * $to - $to;
$paginationArr = [
    "count" => $pageCount,
    "current" => $page,
    "next" => $page + 1,
    "previous" => $page - 1,
];

// Then later in your query:
// S-RT-03: history survives a deleted/disabled service — fall back to a stable label.
$finalSQL =
    "SELECT \n    orders.*, \n    clients.*, \n    services.*, \n    COALESCE(services.service_name, CONCAT('Service #', orders.service_id)) AS service_name, \n    service_api.api_name, \n    (SELECT COUNT(*) FROM tasks WHERE tasks.task_type = 1 AND tasks.task_status = 'pending' AND tasks.order_id = orders.order_id) AS cancel_requested, \n    (SELECT COUNT(*) FROM refill_status WHERE refill_status.order_id = orders.order_id AND LOWER(refill_status.refill_status) IN ('pending','refilling','inprogress')) AS refill_requested, \n    " .
    effectiveStatusCaseSql() .
    " AS effective_status \n  FROM orders \n  INNER JOIN clients ON clients.client_id = orders.client_id \n  LEFT JOIN services ON services.service_id = orders.service_id \n  LEFT JOIN service_api ON service_api.id = services.service_api \n  $search \n  ORDER BY orders.order_id DESC \n  LIMIT $where, $to";

// Debug logs to inspect the generated WHERE and final SQL - COMMENTED OUT TO REDUCE LOG NOISE
// error_log("ADMIN_ORDERS: status=" . $status . " search_add=" . $search_add . " search=" . $search);
// error_log("ADMIN_ORDERS SQL: " . $finalSQL);

// Enable exceptions for PDO while testing to surface binding errors quickly
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$orders = $conn->prepare($finalSQL);
$filteredParams = [];
foreach ($badgeParams as $key => $value) {
    if (strpos($finalSQL, $key) !== false) {
        $filteredParams[$key] = $value;
    }
}
$params = $filteredParams;

// (temporary debug logs removed)

// Execute and catch PDO exceptions to log SQL/params for debugging
try {
    $orders->execute($params);
} catch (PDOException $e) {
    throw $e;
}

$orders = $orders->fetchAll(PDO::FETCH_ASSOC);

// fetched count logging removed
$fetchedCount = count($orders);
//$sampleIds intentionally not logged

// Additional counts for badges or counters
// Counters respecting current filters and search
$badgeJoin = " INNER JOIN clients ON clients.client_id = orders.client_id ";
if (isset($_GET["search_type"]) && $_GET["search_type"] === "provider") {
    // S-RT-03: LEFT JOIN keeps order counts working for deleted-service orders.
    $badgeJoin .=
        " LEFT JOIN services ON services.service_id = orders.service_id ";
}

$doCount = function ($sql) use ($conn, $badgeParams) {
    $filteredParams = [];
    foreach ($badgeParams as $key => $value) {
        if (strpos($sql, $key) !== false) {
            $filteredParams[$key] = $value;
        }
    }
    $st = $conn->prepare($sql);
    $st->execute($filteredParams);
    return (int) $st->fetchColumn();
};

// Badge numbers must be produced by the same derived-status expression the tabs filter
// on and the table renders, so a tab's badge always equals its row count.
$effCase = "(" . effectiveStatusCaseSql() . ")";
$effCount = function ($effectiveStatus) use ($doCount, $badgeJoin, $search_badge_base, $effCase) {
    return $doCount(
        "SELECT COUNT(*) FROM orders $badgeJoin $search_badge_base AND $effCase = '{$effectiveStatus}'",
    );
};

$failCount = $effCount("fail");
$errorCount = $effCount("error");
$cronpendingcount = $effCount("awaiting");
$inprogresscount = $effCount("inprogress");
$completedcount = $effCount("completed");
$partialcount = $effCount("partial");
$pendingcount = $effCount("pending");
$processingcount = $effCount("processing");
$canceledcount = $effCount("canceled");

function orderStatu($statu, $error, $cron)
{
    if ($cron == "cronpending"):
        $statu = "Awaiting";
        // Determine specific error type
        // default for other error texts
    elseif ($error != "-"):
        if (stripos($error, "error") !== false) {
            $statu = "Error";
        } elseif (stripos($error, "fail") !== false) {
            $statu = "Fail";
        } else {
            $statu = "Fail";
        }
    else:
        switch ($statu) {
            case "pending":
                $statu = "Pending";
                break;
            case "awaiting":
                $statu = "Awaiting";
                break;
            case "inprogress":
                $statu = "In progress";
                break;
            case "completed":
                $statu = "Completed";
                break;
            case "partial":
                $statu = "Partial";
                break;
            case "canceled":
                $statu = "Canceled";
                break;
            case "processing":
                $statu = "Processing";
                break;
        }
    endif;
    return $statu;
}

// Handle POST requests
if ($_POST):
    // CSRF validation for all POST endpoints
    if (
        !isset($_POST["csrf_token"]) ||
        !isset($_SESSION["csrf_token"]) ||
        !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])
    ) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid CSRF token",
        ]);
        exit();
    }

    // S-ADM-06: individual order actions (order_cancel/complete/inprogress/processing/
    // resend) are POST-only and have their own guard/handlers below. Skip the bulk
    // handler block, which ends with a redirect + exit().
    if (!in_array(route(2), [
        "order_cancel",
        "order_complete",
        "order_inprogress",
        "order_processing",
        "order_pending",
        "order_refill_disable",
        "order_refill_enable",
        "order_sync",
        "order_resend",
    ], true)):

    // AJAX bulk status update
    if (route(2) == "bulk_status" || route(2) == "bulk_change_status"):
        $ids = $_POST["ids"] ?? [];
        $status = $_POST["status"] ?? "";
        // order_status is a MySQL enum; writing anything else stores an empty string
        // under non-strict sql_mode, which matches no tab and renders a blank badge.
        $allowedBulkStatuses = ["pending", "inprogress", "processing", "completed", "partial"];
        // "error" and "fail" are derived from order_error by effectiveStatusCaseSql();
        // they are set by writing a marker into order_error, never into order_status.
        $derivedMarkers = [
            "error" => "Error: set manually by admin",
            "fail" => "Failed: set manually by admin",
        ];
        if (
            !is_string($status) ||
            (!in_array($status, $allowedBulkStatuses, true) && !isset($derivedMarkers[$status]))
        ) {
            echo json_encode([
                "success" => false,
                "message" => "Invalid status for bulk update.",
            ]);
            exit();
        }
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(
            array_filter(array_map("intval", $ids), function ($id) {
                return $id > 0;
            }),
        );
        $updatedCount = 0;
        if (!empty($ids)) {
            $placeholders = implode(",", $ids);
            if (isset($derivedMarkers[$status])) {
                $update = $conn->prepare(
                    "UPDATE orders
                     SET order_error = :marker,
                         order_detail = '-'
                     WHERE order_id IN ($placeholders)
                       AND order_status != 'canceled'",
                );
                $update->execute([":marker" => $derivedMarkers[$status]]);
            } else {
                // Always clear order_error and order_detail on any status change
                // to prevent effectiveStatusCaseSql() from overriding the new status
                $update = $conn->prepare(
                    "UPDATE orders
                     SET order_status = :status,
                         order_error = '-',
                         order_detail = '-',
                         order_completed_at = CASE
                             WHEN :completed_status = 'completed' THEN COALESCE(order_completed_at, NOW())
                             ELSE NULL
                         END
                     WHERE order_id IN ($placeholders)
                       AND order_status != 'canceled'",
                );
                $update->execute([
                    ":status" => $status,
                    ":completed_status" => $status,
                ]);
            }
            $updatedCount = $update->rowCount();
        }
        echo json_encode(["success" => true, "updated" => $updatedCount]);
        exit();
    endif;

    // AJAX bulk cancel & refund
    if (route(2) == "bulk_cancel"):
        $ids = $_POST["ids"] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        $bulkCancelAuditEntries = [];
        if (!empty($ids)) {
            // BUG 20 FIX: Wrap entire bulk operation in a single transaction
            $conn->beginTransaction();
            $allSuccess = true;
            foreach ($ids as $id) {
                $id = (int) $id;
                $order = $conn->prepare(
                    "SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id FOR UPDATE ",
                );
                $order->execute(["id" => $id]);
                $order = $order->fetch(PDO::FETCH_ASSOC);
                if (!$order) {
                    continue;
                }
                // BUG 15 FIX: Skip already-canceled orders to prevent double refund
                if ($order["order_status"] == "canceled") {
                    continue;
                }
                // Delivered orders must not be refunded in full.
                if ($order["order_status"] == "completed") {
                    continue;
                }
                // Drop the provider linkage too, so cron cannot poll or complete an
                // order the client has just been refunded for (mirrors order_cancel).
                $update = $conn->prepare(
                    "UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains, order_api=0, api_serviceid=0, order_detail='-', order_completed_at=NULL WHERE order_id=:id ",
                );
                $updateResult = $update->execute([
                    "api_charge" => 0,
                    "order_profit" => 0,
                    "status" => "canceled",
                    "price" => 0,
                    "quantity" => 0,
                    "remains" => $order["order_quantity"],
                    "error" => "-",
                    "id" => $id,
                ]);
                // Atomic refund: balance += order_charge, spent -= order_charge
                $update2 = $conn->prepare(
                    "UPDATE clients SET balance = balance + :delta1, spent = spent - :delta2 WHERE client_id = :id",
                );
                $update2Result = $update2->execute([
                    "id" => $order["client_id"],
                    "delta1" => $order["order_charge"],
                    "delta2" => $order["order_charge"],
                ]);
                if (!$updateResult || !$update2Result) {
                    $allSuccess = false;
                    break;
                }
                error_log(
                    "[AUDIT] Bulk cancel: Order #{$id} canceled. Refund: {$order["order_charge"]}. Client: {$order["client_id"]}. Time: " .
                        date("Y-m-d H:i:s"),
                );

                // Store audit info for post-commit logging
                $bulkCancelAuditEntries[] = [
                    "client_id" => $order['client_id'],
                    "amount" => $order['order_charge'],
                    "order_id" => $id,
                ];
            }
            if ($allSuccess) {
                $conn->commit();

                // Admin Audit Log entries (post-commit so they survive even if later operations fail)
                $auditStmt = $conn->prepare("
                    INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                    VALUES (:aid, 'bulk_cancel_refund', :detail, :ip)
                ");
                foreach ($bulkCancelAuditEntries as $auditEntry) {
                    $auditStmt->execute([
                        "aid" => (int)$user["client_id"],
                        "detail" => "Refunded client ID #{$auditEntry['client_id']} amount {$auditEntry['amount']} for bulk canceled order #{$auditEntry['order_id']}",
                        "ip" => GetIP()
                    ]);
                }
                @file_put_contents(PATH . "/logs/audit_debug.log", date('[Y-m-d H:i:s]') . " AUDIT: bulk_cancel_refund by admin=" . ((int)$user["client_id"]) . " orders=" . count($bulkCancelAuditEntries) . "\n", FILE_APPEND);
            } else {
                $conn->rollBack();
                echo json_encode([
                    "success" => false,
                    "message" => "Bulk cancel failed, all changes rolled back",
                ]);
                exit();
            }
        }
        echo json_encode(["success" => true]);
        exit();
    endif;

    // AJAX bulk "Request refill" / "Request cancel": forwards the request to the
    // provider API for orders whose service has refill / cancel enabled.
    if (route(2) == "bulk_request_refill" || route(2) == "bulk_request_cancel"):
        $isRefillRequest = route(2) == "bulk_request_refill";
        $ids = $_POST["ids"] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_slice(
            array_values(array_unique(array_filter(array_map("intval", $ids), fn($id) => $id > 0))),
            0,
            200,
        );
        if (empty($ids)) {
            echo json_encode(["success" => false, "message" => "No orders selected."]);
            exit();
        }
        @set_time_limit(300);

        $reqSent = 0;
        $reqSkipped = 0;
        $reqFailed = 0;
        $reqDetails = [];
        $addDetail = function (int $oid, string $msg) use (&$reqDetails) {
            if (count($reqDetails) < 25) {
                $reqDetails[] = "#{$oid}: {$msg}";
            }
        };

        $orderStmt = $conn->prepare(
            "SELECT o.*, s.service_name, s.refill_type, s.cancel_type, sa.api_key, sa.api_url
             FROM orders o
             LEFT JOIN services s ON s.service_id = o.service_id
             LEFT JOIN service_api sa ON sa.id = o.order_api
             WHERE o.order_id = :id
             LIMIT 1",
        );

        foreach ($ids as $oid) {
            $orderStmt->execute(["id" => $oid]);
            $o = $orderStmt->fetch(PDO::FETCH_ASSOC);
            if (!$o) {
                $reqSkipped++;
                $addDetail($oid, "order not found");
                continue;
            }
            if (
                empty($o["api_key"]) ||
                empty($o["api_url"]) ||
                (int) $o["api_orderid"] <= 0 ||
                (int) $o["order_api"] <= 0
            ) {
                $reqSkipped++;
                $addDetail($oid, "not sent to a provider (manual or not yet submitted)");
                continue;
            }
            if ($o["order_status"] === "canceled") {
                $reqSkipped++;
                $addDetail($oid, "order is already canceled");
                continue;
            }
            if ($isRefillRequest && (int) $o["refill_type"] !== 2) {
                $reqSkipped++;
                $addDetail($oid, "refill is not enabled for this service");
                continue;
            }
            if ($isRefillRequest && adminOrderRefillDisabled($o)) {
                $reqSkipped++;
                $addDetail($oid, "refill was disabled for this order");
                continue;
            }
            if (
                !$isRefillRequest &&
                (
                    (int) $o["cancel_type"] !== 2 ||
                    !in_array($o["order_status"], ["pending", "processing", "inprogress"], true) ||
                    $o["order_detail"] === "cronpending"
                )
            ) {
                $reqSkipped++;
                $addDetail($oid, "cancel is not enabled for this service or the order status does not allow it");
                continue;
            }

            // Serialize per order so a double click cannot send the request twice.
            $lockName = ($isRefillRequest ? "admin:request_refill:" : "admin:request_cancel:") . $oid;
            $locked = (int) $conn
                ->query("SELECT GET_LOCK(" . $conn->quote($lockName) . ", 5)")
                ->fetchColumn();
            if ($locked !== 1) {
                $reqSkipped++;
                $addDetail($oid, "another request is already running for this order");
                continue;
            }

            try {
                if ($isRefillRequest) {
                    $dup = $conn->prepare(
                        "SELECT 1 FROM refill_status
                         WHERE order_id = :oid AND LOWER(refill_status) IN ('pending','refilling','inprogress')
                         LIMIT 1",
                    );
                    $dup->execute(["oid" => $oid]);
                    if ($dup->fetchColumn()) {
                        $reqSkipped++;
                        $addDetail($oid, "a refill is already in progress");
                        continue;
                    }
                } else {
                    $dup = $conn->prepare(
                        "SELECT 1 FROM tasks WHERE task_type = 1 AND task_status = 'pending' AND order_id = :oid LIMIT 1",
                    );
                    $dup->execute(["oid" => $oid]);
                    if ($dup->fetchColumn()) {
                        $reqSkipped++;
                        $addDetail($oid, "a cancel request is already pending");
                        continue;
                    }
                }

                $providerRes = $smmapi->action(
                    [
                        "key" => $o["api_key"],
                        "action" => $isRefillRequest ? "refill" : "cancel",
                        "order" => $o["api_orderid"],
                    ],
                    $o["api_url"],
                );

                // Normalise: single object, or the v2 list form [{order, cancel|refill}]
                $first = $providerRes;
                if (is_array($providerRes)) {
                    $first = isset($providerRes[0]) ? $providerRes[0] : (object) $providerRes;
                }
                if (is_array($first)) {
                    $first = (object) $first;
                }
                $providerError = null;
                if (is_object($first)) {
                    if (isset($first->error) && $first->error !== "" && $first->error !== false) {
                        $providerError = is_scalar($first->error) ? (string) $first->error : json_encode($first->error);
                    } else {
                        $inner = $isRefillRequest ? ($first->refill ?? null) : ($first->cancel ?? null);
                        if (is_object($inner) && isset($inner->error)) {
                            $providerError = (string) $inner->error;
                        } elseif (is_array($inner) && isset($inner["error"])) {
                            $providerError = (string) $inner["error"];
                        } elseif ($isRefillRequest && ($inner === null || $inner === false || $inner === "")) {
                            $providerError = "unexpected provider response";
                        }
                    }
                } else {
                    $providerError = "unexpected provider response";
                }

                if ($providerError !== null) {
                    $reqFailed++;
                    $addDetail($oid, "provider said: " . mb_substr($providerError, 0, 160));
                    continue;
                }

                $now = date("Y-m-d H:i:s");
                if ($isRefillRequest) {
                    $refillId = is_scalar($first->refill ?? null) ? (string) $first->refill : null;
                    $ins = $conn->prepare(
                        "INSERT INTO refill_status
                            (client_id, order_id, refill_apiid, order_apiid, refill_status, creation_date, ending_date, order_url, service_name)
                         VALUES
                            (:cid, :oid, :rid, :oapi, 'Pending', :cd, :ed, :url, :sname)",
                    );
                    $ins->execute([
                        "cid" => $o["client_id"],
                        "oid" => $oid,
                        "rid" => $refillId,
                        "oapi" => $o["api_orderid"],
                        "cd" => $now,
                        "ed" => date("Y-m-d H:i:s", time() + (defined("ORDERS_REFILL_COOLDOWN_SECONDS") ? ORDERS_REFILL_COOLDOWN_SECONDS : 86400)),
                        "url" => $o["order_url"],
                        "sname" => $o["service_name"],
                    ]);
                } else {
                    $ins = $conn->prepare(
                        "INSERT INTO tasks (client_id, order_id, service_id, task_type, task_date, res, service_mode)
                         VALUES (:cid, :oid, :sid, 1, :td, :res, 'automatic')",
                    );
                    $ins->execute([
                        "cid" => $o["client_id"],
                        "oid" => $oid,
                        "sid" => $o["service_id"],
                        "td" => $now,
                        "res" => json_encode($providerRes),
                    ]);
                }
                $reqSent++;
            } catch (Throwable $requestError) {
                $reqFailed++;
                $addDetail($oid, "request failed");
                error_log("[admin:orders] " . route(2) . " #{$oid} failed: " . $requestError->getMessage());
            } finally {
                $conn->exec("SELECT RELEASE_LOCK(" . $conn->quote($lockName) . ")");
            }
        }

        if ($reqSent > 0) {
            try {
                $auditStmt = $conn->prepare(
                    "INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                     VALUES (:aid, :action, :detail, :ip)",
                );
                $auditStmt->execute([
                    "aid" => (int) $user["client_id"],
                    "action" => $isRefillRequest ? "bulk_request_refill" : "bulk_request_cancel",
                    "detail" => ($isRefillRequest ? "Refill" : "Cancel") .
                        " requested at provider for {$reqSent} order(s): " . implode(",", array_slice($ids, 0, 200)),
                    "ip" => GetIP(),
                ]);
            } catch (Throwable $auditError) {
                error_log("[admin:orders] bulk request audit failed: " . $auditError->getMessage());
            }
        }

        $noun = $isRefillRequest ? "refill" : "cancel";
        echo json_encode([
            "success" => $reqSent > 0 || ($reqFailed === 0 && $reqSkipped === 0),
            "sent" => $reqSent,
            "skipped" => $reqSkipped,
            "failed" => $reqFailed,
            "details" => $reqDetails,
            "message" => "Provider {$noun} request sent for {$reqSent} order(s); {$reqSkipped} skipped, {$reqFailed} failed.",
        ]);
        exit();
    endif;

    // AJAX bulk resend for orders with error/fail status
    if (route(2) == "bulk_resend"):
        $ids = $_POST["ids"] ?? [];
        $resend_ok = 0;
        $resend_fail = 0;

        if (!empty($ids)) {
            foreach ($ids as $id) {
                $id = (int) $id;

                // S-RT-03: LEFT JOIN services so historical orders with a deleted service
                // still resolve; the provider guard keeps resend limited to mapped services.
                $order = $conn->prepare("SELECT * FROM orders
                    LEFT JOIN services ON services.service_id = orders.service_id
                    LEFT JOIN service_api ON service_api.id = services.service_api
                    WHERE orders.order_id=:id AND services.service_id IS NOT NULL AND service_api.id IS NOT NULL AND services.service_api != 0");
                $order->execute(["id" => $id]);
                $order = $order->fetch(PDO::FETCH_ASSOC);

                if (!$order) {
                    $resend_fail++;
                    continue;
                }

                $status_check_stmt = $conn->prepare(
                    "SELECT " .
                        effectiveStatusCaseSql() .
                        " AS effective_status FROM orders WHERE order_id = :id",
                );
                $status_check_stmt->execute(["id" => $id]);
                $current_status_row = $status_check_stmt->fetch(
                    PDO::FETCH_ASSOC,
                );
                $current_status = $current_status_row
                    ? $current_status_row["effective_status"]
                    : "unknown";

                if (
                    !in_array($current_status, ["error", "fail"]) ||
                    $order["order_status"] === "canceled"
                ) {
                    continue; // Skip if not in error/fail state or if it's canceled
                }

                $get_order = null;
                $error = "-";
                $order_id = "";
                $api_charge = 0;
                $currencycharge = 1;

                if ($order["api_type"] == 1) {
                    // SMM Api
                    if (in_array($order["service_package"], [1, 2, 11, 12])) {
                        $get_order = $smmapi->action(
                            [
                                "key" => $order["api_key"],
                                "action" => "add",
                                "service" => $order["api_service"],
                                "link" => $order["order_url"],
                                "quantity" => $order["order_quantity"],
                            ],
                            $order["api_url"],
                        );
                    } elseif ($order["service_package"] == 3) {
                        $arr = json_decode($order["order_extras"], true);
                        $comments = $arr["comments"];
                        $get_order = $smmapi->action(
                            [
                                "key" => $order["api_key"],
                                "action" => "add",
                                "service" => $order["api_service"],
                                "link" => $order["order_url"],
                                "comments" => $comments,
                            ],
                            $order["api_url"],
                        );
                    }

                    if (!isset($get_order->order)) {
                        $error = json_encode($get_order);
                    } else {
                        $error = "-";
                        $order_id = $get_order->order;
                        $orderstatus = $smmapi->action(
                            [
                                "key" => $order["api_key"],
                                "action" => "status",
                                "order" => $order_id,
                            ],
                            $order["api_url"],
                        );
                        $api_charge = $orderstatus->charge ?? 0;
                        $balance = $smmapi->action(
                            ["key" => $order["api_key"], "action" => "balance"],
                            $order["api_url"],
                        );
                        $currency = $balance->currency ?? "USD";
                        $currencycharge = adminOrderProviderCurrencyFactor($conn, $currency);
                    }
                } elseif ($order["api_type"] == 3) {
                    // F-Api
                    if (in_array($order["service_package"], [1, 2])) {
                        $get_order = $fapi->query([
                            "cmd" => "orderadd",
                            "token" => $order["api_key"],
                            "apiurl" => $order["api_url"],
                            "orders" => [
                                [
                                    "service" => $order["api_service"],
                                    "amount" => $order["order_quantity"],
                                    "data" => $order["order_url"],
                                ],
                            ],
                        ]);
                        if (
                            !isset($get_order[0][0]["status"]) ||
                            $get_order[0][0]["status"] == "error"
                        ) {
                            $error = json_encode($get_order);
                        } else {
                            $error = "-";
                            $order_id = $get_order[0][0]["id"];
                            $orderstatus = $fapi->query([
                                "cmd" => "orderstatus",
                                "token" => $order["api_key"],
                                "apiurl" => $order["api_url"],
                                "orderid" => [$order_id],
                            ]);
                            $api_charge =
                                $orderstatus[$order_id]["order"]["price"] ?? 0;
                            $currencycharge = adminOrderProviderCurrencyFactor($conn, 'TRY');
                        }
                    }
                }

                if ($error == "-") {
                    $update = $conn->prepare(
                        "UPDATE orders SET order_status=:status, order_error=:error, api_orderid=:orderid, order_detail=:detail, api_charge=:api_charge, api_currencycharge=:api_currencycharge, order_profit=:profit WHERE order_id=:id",
                    );
                    $update->execute([
                        "status" => "pending",
                        "error" => $error,
                        "orderid" => $order_id,
                        "detail" => json_encode($get_order),
                        "api_charge" => $api_charge,
                        "api_currencycharge" => $currencycharge,
                        "profit" => $api_charge * $currencycharge,
                        "id" => $order["order_id"],
                    ]);
                    $resend_ok++;
                } else {
                    $update = $conn->prepare(
                        "UPDATE orders SET order_error=:error, order_detail=:detail WHERE order_id=:id",
                    );
                    $update->execute([
                        "error" => $error,
                        "detail" => json_encode($get_order),
                        "id" => $order["order_id"],
                    ]);
                    $resend_fail++;
                }
            }
        }
        echo json_encode([
            "success" => true,
            "message" => "Resent: $resend_ok, Failed: $resend_fail",
        ]);
        exit();
    endif;

    // Admin-written reason shown to the client on a canceled order (stored in order_extras JSON).
    if (route(2) == "set_cancel_reason"):
        $id = (int) route(3);
        $reason = trim((string) ($_POST["cancel_reason"] ?? ""));
        $reason = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $reason);
        if (mb_strlen($reason) > 255) {
            echo json_encode(["t" => "error", "m" => "The cancel reason can be at most 255 characters.", "s" => "error", "success" => false]);
            exit();
        }
        $q = $conn->prepare("SELECT order_status, order_extras FROM orders WHERE order_id = :id");
        $q->execute(["id" => $id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row["order_status"] !== "canceled") {
            echo json_encode(["t" => "error", "m" => "Cancel reason can only be set on a canceled order.", "s" => "error", "success" => false]);
            exit();
        }
        $raw = trim((string) $row["order_extras"]);
        $arr = $raw === "" ? [] : json_decode($raw, true);
        if (!is_array($arr)) {
            echo json_encode(["t" => "error", "m" => "This order's extra data cannot hold a cancel reason.", "s" => "error", "success" => false]);
            exit();
        }
        if ($reason === "") {
            unset($arr["cancel_reason"]);
        } else {
            $arr["cancel_reason"] = $reason;
        }
        $conn->prepare("UPDATE orders SET order_extras = :x WHERE order_id = :id")
            ->execute(["x" => $arr ? json_encode($arr, JSON_UNESCAPED_UNICODE) : "", "id" => $id]);
        try {
            $conn->prepare("INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, 'set_cancel_reason', :detail, :ip)")
                ->execute(["aid" => (int) $user["client_id"], "detail" => "Cancel reason on order #{$id}: " . ($reason === "" ? "(cleared)" : $reason), "ip" => GetIP()]);
        } catch (Throwable $e) {
            error_log("[admin:orders] cancel reason audit failed: " . $e->getMessage());
        }
        echo json_encode(["success" => true, "order_id" => $id]);
        exit();
    endif;

    // Single-order "Set start count" (modal form). Only the displayed start count is changed.
    if (route(2) == "set_start_count"):
        $id = (int) route(3);
        $raw = trim((string) ($_POST["start_count"] ?? ""));
        if ($id <= 0 || !preg_match('/^\d{1,10}$/', $raw) || (int) $raw > 2147483647) {
            echo json_encode(["t" => "error", "m" => "Enter a whole number of 0 or more for the start count.", "s" => "error", "success" => false]);
            exit();
        }
        $startCount = (int) $raw;
        $upd = $conn->prepare("UPDATE orders SET order_start = :s WHERE order_id = :id");
        $upd->execute(["s" => $startCount, "id" => $id]);
        $chk = $conn->prepare("SELECT order_start FROM orders WHERE order_id = :id");
        $chk->execute(["id" => $id]);
        $now = $chk->fetchColumn();
        if ($now === false || (int) $now !== $startCount) {
            echo json_encode(["t" => "error", "m" => "The start count could not be updated (order not found).", "s" => "error", "success" => false]);
            exit();
        }
        if ($upd->rowCount() > 0) {
            try {
                $conn->prepare("INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, 'update_start_count', :detail, :ip)")
                    ->execute(["aid" => (int) $user["client_id"], "detail" => "Set start count to {$startCount} on order #{$id}", "ip" => GetIP()]);
            } catch (Throwable $e) {
                error_log("[admin:orders] start count audit failed: " . $e->getMessage());
            }
        }
        echo json_encode(["success" => true, "order_id" => $id, "new_start_count" => (string) $startCount]);
        exit();
    endif;

    if (route(2) == "set_partial"):
        $id = route(3);
        $remains = $_POST["remains"];

        // Validate input first (no DB needed)
        if (empty($remains) || !is_numeric($remains) || $remains <= 0):
            $error = 1;
            $errorText = "Undelivered amount cannot be empty";
            $icon = "error";
            echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon]);
            exit();
        endif;

        $conn->beginTransaction();

        // Lock the order row FOR UPDATE to prevent concurrent refunds
        $order = $conn->prepare(
            "SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id FOR UPDATE",
        );
        $order->execute(["id" => $id]);
        $order = $order->fetch(PDO::FETCH_ASSOC);

        // Re-check: reject if already canceled or already partial
        if (!$order || $order["order_status"] == "canceled" || $order["order_status"] == "partial") {
            $conn->rollBack();
            echo json_encode([
                "success" => false,
                "error" => "Order already canceled/partial or not found",
            ]);
            exit();
        }

        if ($order["order_quantity"] < $remains):
            $conn->rollBack();
            $response = [
                "t" => "error",
                "m" => "Outgoing quantity cannot exceed the order quantity.",
                "s" => "error",
                "success" => false,
            ];
        else:
            if ($order["order_quantity"] <= 0) {
                $conn->rollBack();
                echo json_encode([
                    "success" => false,
                    "error" => "Invalid order quantity for partial refund",
                ]);
                exit();
            }
            $price = $order["order_charge"] / $order["order_quantity"];
            $return = round($price * $remains, 2);
            $order["order_quantity"] = $order["order_quantity"] - $remains;
            $charge = $order["order_charge"] - $return;

            // Lock the client row for atomic balance update
            $lockClient = $conn->prepare(
                "SELECT balance FROM clients WHERE client_id = :id FOR UPDATE",
            );
            $lockClient->execute(["id" => $order["client_id"]]);

            $update = $conn->prepare(
                "UPDATE orders SET order_remains=:remains, order_status=:statu, order_charge=:charge, order_quantity=:quantity, order_api=0, api_serviceid=0, order_detail=:detail WHERE order_id=:id ",
            );
            $update = $update->execute([
                "id" => $id,
                "remains" => $remains,
                "statu" => "partial",
                "charge" => $charge,
                "quantity" => $order["order_quantity"],
                "detail" => "-",
            ]);
            $update2 = $conn->prepare(
                "UPDATE clients SET balance = balance + :delta1, spent = spent - :delta2 WHERE client_id = :id",
            );
            $update2 = $update2->execute([
                "id" => $order["client_id"],
                "delta1" => $return,
                "delta2" => $return,
            ]);
            if ($update && $update2):
                $conn->commit();
                error_log(
                    "[AUDIT] Order #{$id} set partial. Remains: {$remains}. Refund: {$return}. Client: {$order["client_id"]}. Time: " .
                        date("Y-m-d H:i:s"),
                );

                // Admin Audit Log entry
                $auditStmt = $conn->prepare("
                    INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                    VALUES (:aid, 'partial_order_refund', :detail, :ip)
                ");
                $auditStmt->execute([
                    "aid" => (int)$user["client_id"],
                    "detail" => "Refunded client ID #{$order['client_id']} amount {$return} for partial status on order #{$id}",
                    "ip" => GetIP()
                ]);
                @file_put_contents(PATH . "/logs/audit_debug.log", date('[Y-m-d H:i:s]') . " AUDIT: partial_order_refund by admin=" . ((int)$user["client_id"]) . " order=#{$id} amount={$return}\n", FILE_APPEND);

                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";

                $order_stmt = $conn->prepare(
                    "SELECT * FROM orders WHERE order_id=:id",
                );
                $order_stmt->execute(["id" => $id]);
                $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

                $response = [
                    "t" => "error",
                    "m" => $errorText,
                    "s" => $icon,
                    "success" => true,
                    "order_id" => $id,
                    "new_remains" => $remains,
                    "new_status" => "Partial",
                    "new_charge" => $charge,
                    "new_quantity" => $updated_order["order_quantity"],
                    "new_mode" => "Manual",
                    "new_dropdown_html" => generate_options_dropdown(
                        $updated_order,
                    ),
                ];
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
                $response = [
                    "t" => "error",
                    "m" => $errorText,
                    "s" => $icon,
                    "success" => false,
                ];
            endif;
        endif;
        echo json_encode($response);
        exit();
    elseif (route(2) == "multi-action"):
        $orders = $_POST["order"] ?? [];
        $action = $_POST["bulkStatus"] ?? "";
        if (!is_array($orders)) {
            $orders = [];
        }
        if ($action == "pending"):
            if (!empty($orders)):
                $ids = array_keys($orders);
                $in = str_repeat("?,", count($ids) - 1) . "?";
                $update = $conn->prepare(
                    "UPDATE orders SET order_status=?, order_error='-', order_detail='-', order_completed_at=NULL WHERE order_id IN ($in) AND order_status != 'canceled'",
                );
                $update->execute(array_merge(["pending"], $ids));
            endif;
        elseif ($action == "inprogress"):
            if (!empty($orders)):
                $ids = array_keys($orders);
                $in = str_repeat("?,", count($ids) - 1) . "?";
                $update = $conn->prepare(
                    "UPDATE orders SET order_status=?, order_error='-', order_detail='-', order_completed_at=NULL WHERE order_id IN ($in) AND order_status != 'canceled'",
                );
                $update->execute(array_merge(["inprogress"], $ids));
            endif;
        elseif ($action == "completed"):
            if (!empty($orders)):
                $ids = array_keys($orders);
                $in = str_repeat("?,", count($ids) - 1) . "?";
                $update = $conn->prepare(
                    "UPDATE orders SET order_status=?, order_error=?, order_detail=?, order_completed_at=COALESCE(order_completed_at, NOW()) WHERE order_id IN ($in) AND order_status != 'canceled'",
                );
                $update->execute(array_merge(["completed", "-", "-"], $ids));
            endif;
        elseif ($action == "processing"):
            if (!empty($orders)):
                $ids = array_keys($orders);
                $in = str_repeat("?,", count($ids) - 1) . "?";
                $update = $conn->prepare(
                    "UPDATE orders SET order_status=?, order_error='-', order_detail='-', order_completed_at=NULL WHERE order_id IN ($in) AND order_status != 'canceled'",
                );
                $update->execute(array_merge(["processing"], $ids));
            endif;
        elseif ($action == "canceled"):
            foreach ($orders as $id => $value):
                $conn->beginTransaction();
                // Lock the row before reading it: two concurrent cancels must not
                // both see an un-canceled order and refund the charge twice.
                $order = $conn->prepare(
                    "SELECT * FROM orders WHERE orders.order_id=:id FOR UPDATE ",
                );
                $order->execute(["id" => $id]);
                $order = $order->fetch(PDO::FETCH_ASSOC);
                if (!$order):
                    $conn->rollBack();
                    continue;
                endif;
                // Idempotency guard: a canceled order has already been refunded.
                if (in_array($order["order_status"], ["canceled", "completed"], true)):
                    $conn->rollBack();
                    continue;
                endif;
                $updateStmt = $conn->prepare(
                    "UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains, order_api=0, api_serviceid=0, order_detail='-', order_completed_at=NULL WHERE order_id=:id AND order_status != 'canceled' ",
                );
                $update = $updateStmt->execute([
                    "api_charge" => 0,
                    "order_profit" => 0,
                    "status" => "canceled",
                    "price" => 0,
                    "quantity" => 0,
                    "remains" => $order["order_quantity"],
                    "error" => "-",
                    "id" => $id,
                ]);
                $update2 = $conn->prepare(
                    "UPDATE clients SET balance = balance + :delta1, spent = spent - :delta2 WHERE client_id = :id",
                );
                $update2 = $update2->execute([
                    "id" => $order["client_id"],
                    "delta1" => $order["order_charge"],
                    "delta2" => $order["order_charge"],
                ]);
                if ($update && $update2 && $updateStmt->rowCount() === 1):
                    $conn->commit();

                    // Admin Audit Log entry
                    $auditStmt = $conn->prepare("
                        INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                        VALUES (:aid, 'cancel_order_refund', :detail, :ip)
                    ");
                    $auditStmt->execute([
                        "aid" => (int)$user["client_id"],
                        "detail" => "Refunded client ID #{$order['client_id']} amount {$order['order_charge']} for canceled order #{$id}",
                        "ip" => GetIP()
                    ]);
                    @file_put_contents(PATH . "/logs/audit_debug.log", date('[Y-m-d H:i:s]') . " AUDIT: cancel_order_refund by admin=" . ((int)$user["client_id"]) . " order=#{$id} amount={$order['order_charge']}\n", FILE_APPEND);
                else:
                    $conn->rollBack();
                endif;
            endforeach;
        elseif ($action == "resend"):
            foreach ($orders as $id => $value):
                // S-RT-03: same LEFT JOIN + provider guard as bulk_resend/order_resend.
                $order = $conn->prepare(
                    "SELECT orders.*, services.*, service_api.id AS provider_table_id, service_api.api_name, service_api.api_key, service_api.api_url, service_api.api_type FROM orders LEFT JOIN services ON services.service_id = orders.service_id LEFT JOIN service_api ON service_api.id = services.service_api WHERE orders.order_id=:id AND services.service_id IS NOT NULL AND service_api.id IS NOT NULL ",
                );
                $order->execute(["id" => $id]);
                $order = $order->fetch(PDO::FETCH_ASSOC);

                if (!$order) {
                    continue;
                }

                $status_check_stmt = $conn->prepare(
                    "SELECT " .
                        effectiveStatusCaseSql() .
                        " AS effective_status FROM orders WHERE order_id = :id",
                );
                $status_check_stmt->execute(["id" => $id]);
                $current_status_row = $status_check_stmt->fetch(
                    PDO::FETCH_ASSOC,
                );
                $current_status = $current_status_row
                    ? $current_status_row["effective_status"]
                    : "unknown";

                if (
                    !in_array($current_status, ["error", "fail"]) ||
                    $order["order_status"] === "canceled"
                ) {
                    continue;
                }

                if ($order["api_type"] == 1) {
                    if (in_array($order["service_package"], [1, 2, 11, 12])) {
                        $get_order = $smmapi->action(
                            [
                                "key" => $order["api_key"],
                                "action" => "add",
                                "service" => $order["api_service"],
                                "link" => $order["order_url"],
                                "quantity" => $order["order_quantity"],
                            ],
                            $order["api_url"],
                        );
                    } elseif ($order["service_package"] == 3) {
                        $arr = json_decode($order["order_extras"], true);
                        $comments = $arr["comments"];
                        $get_order = $smmapi->action(
                            [
                                "key" => $order["api_key"],
                                "action" => "add",
                                "service" => $order["api_service"],
                                "link" => $order["order_url"],
                                "comments" => $comments,
                            ],
                            $order["api_url"],
                        );
                    }

                    if (!isset($get_order->order)) {
                        $error = json_encode($get_order);
                    } else {
                        $error = "-";
                        $order_id = $get_order->order;
                        $orderstatus = $smmapi->action(
                            [
                                "key" => $order["api_key"],
                                "action" => "status",
                                "order" => $order_id,
                            ],
                            $order["api_url"],
                        );
                        $api_charge = $orderstatus->charge ?? 0;
                        $balance = $smmapi->action(
                            ["key" => $order["api_key"], "action" => "balance"],
                            $order["api_url"],
                        );
                        $currency = $balance->currency ?? "USD";
                        $currencycharge = adminOrderProviderCurrencyFactor($conn, $currency);
                    }
                } elseif ($order["api_type"] == 3) {
                    if (in_array($order["service_package"], [1, 2])) {
                        $get_order = $fapi->query([
                            "cmd" => "orderadd",
                            "token" => $order["api_key"],
                            "apiurl" => $order["api_url"],
                            "orders" => [
                                [
                                    "service" => $order["api_service"],
                                    "amount" => $order["order_quantity"],
                                    "data" => $order["order_url"],
                                ],
                            ],
                        ]);
                        if (
                            !isset($get_order[0][0]["status"]) ||
                            $get_order[0][0]["status"] == "error"
                        ) {
                            $error = json_encode($get_order);
                        } else {
                            $error = "-";
                            $order_id = $get_order[0][0]["id"];
                            $orderstatus = $fapi->query([
                                "cmd" => "orderstatus",
                                "token" => $order["api_key"],
                                "apiurl" => $order["api_url"],
                                "orderid" => [$order_id],
                            ]);
                            $api_charge =
                                $orderstatus[$order_id]["order"]["price"] ?? 0;
                            $currencycharge = adminOrderProviderCurrencyFactor($conn, 'TRY');
                        }
                    }
                }

                $update = $conn->prepare(
                    "UPDATE orders SET order_api=:api, api_serviceid=:serviceid, order_error=:error, api_orderid=:orderid, order_detail=:detail, api_charge=:api_charge, api_currencycharge=:api_currencycharge, order_profit=:profit WHERE order_id=:id ",
                );
                $update->execute([
                    "error" => $error,
                    "api" => $order["provider_table_id"],
                    "serviceid" => $order["api_service"],
                    "orderid" => $order_id,
                    "detail" => json_encode($get_order),
                    "id" => $order["order_id"],
                    "profit" => $api_charge * $currencycharge,
                    "api_charge" => $api_charge,
                    "api_currencycharge" => $currencycharge,
                ]);
            endforeach;
        endif;
        // Return only to a same-site orders page (the form posts REQUEST_URI);
        // never to an absolute, protocol-relative or header-injecting URL.
        $redirectUrl = is_string($_POST["redirect_url"] ?? null) ? $_POST["redirect_url"] : "";
        if (preg_match('~\A/(?![/\\\\])[^\x00-\x1f\x7f\\\\]*/orders(?:[/?#][^\x00-\x1f\x7f\\\\]*)?\z~', $redirectUrl)) {
            header("Location: " . $redirectUrl);
            exit();
        }
        header("Location:" . site_url("admin/orders"));
    endif;
    exit();
    endif; // end of: not an individual order action
endif;

// S-ADM-06: individual order actions are POST-only; the session CSRF token must
// not travel in a GET URL (browser history, access logs, Referer leakage).
if (
    in_array(route(2), [
        "order_cancel",
        "order_complete",
        "order_inprogress",
        "order_processing",
        "order_pending",
        "order_refill_disable",
        "order_refill_enable",
        "order_sync",
        "order_resend",
    ], true)
) {
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "message" => "POST required",
        ]);
        exit();
    }
    if (
        empty($_POST["csrf_token"]) ||
        empty($_SESSION["csrf_token"]) ||
        !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])
    ) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid CSRF token",
        ]);
        exit();
    }
}

if (route(2) == "order_cancel"):
    $id = route(3);

    $conn->beginTransaction();

    // Lock the order row FOR UPDATE to prevent concurrent refunds
    $order = $conn->prepare(
        "SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id FOR UPDATE",
    );
    $order->execute(["id" => $id]);
    $order = $order->fetch(PDO::FETCH_ASSOC);

    // Prevent double refund: skip if already canceled. A partial order's order_charge was
    // already reduced by the partial refund, so cancelling refunds only what is left.
    if (!$order || in_array($order["order_status"], ["canceled", "completed"], true)) {
        $conn->rollBack();
        echo json_encode([
            "success" => false,
            "message" => "Order already canceled, completed, or not found",
        ]);
        exit();
    }
    $update = $conn->prepare(
        "UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains, order_api=0, api_serviceid=0, order_detail=:detail WHERE order_id=:id ",
    );
    $update = $update->execute([
        "api_charge" => 0,
        "order_profit" => 0,
        "status" => "canceled",
        "price" => 0,
        "quantity" => 0,
        "remains" => $order["order_quantity"],
        "error" => "-",
        "detail" => "-",
        "id" => $id,
    ]);
    // Atomic refund: balance += order_charge, spent -= order_charge
    $update2 = $conn->prepare(
        "UPDATE clients SET balance = balance + :delta1, spent = spent - :delta2 WHERE client_id = :id",
    );
    $update2 = $update2->execute([
        "id" => $order["client_id"],
        "delta1" => $order["order_charge"],
        "delta2" => $order["order_charge"],
    ]);
    if ($update && $update2):
        $conn->commit();
        error_log(
            "[AUDIT] Order #{$id} canceled by admin. Refund: {$order["order_charge"]}. Client: {$order["client_id"]}. Time: " .
                date("Y-m-d H:i:s"),
        );

        // Admin Audit Log entry
        $auditStmt = $conn->prepare("
            INSERT INTO admin_logs (admin_id, action, detail, ip_address)
            VALUES (:aid, 'cancel_order_refund', :detail, :ip)
        ");
        $auditStmt->execute([
            "aid" => (int)$_SESSION["neira_userid"],
            "detail" => "Refunded client ID #{$order['client_id']} amount {$order['order_charge']} for canceled order #{$id}",
            "ip" => GetIP()
        ]);
    else:
        $conn->rollBack();
        error_log(
            "[AUDIT] Order #{$id} cancel FAILED (rollback). Client: {$order["client_id"]}. Time: " .
                date("Y-m-d H:i:s"),
        );
    endif;

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "new_status" => "Canceled",
        "new_mode" => "Manual",
        "new_dropdown_html" => generate_options_dropdown($updated_order),
    ]);
    exit();
    // TODO (BUG 24): Add rate limiting for resend operations.
    // Recommended: Add a `last_resend_at` DATETIME column to the `orders` table.
    // Check: if (time() - strtotime($order['last_resend_at']) < 300) { /* reject, 5-min cooldown */ }
    // Update: SET last_resend_at = NOW() after successful resend.
elseif (route(2) == "order_complete"):
    $id = route(3);

    // Validate permitted transition: canceled/partial cannot be revived
    $chk = $conn->prepare("SELECT order_status FROM orders WHERE order_id=:id");
    $chk->execute(["id" => $id]);
    $curStatus = $chk->fetchColumn();
    if (!$curStatus || $curStatus === "canceled" || $curStatus === "partial") {
        echo json_encode([
            "success" => false,
            "message" => "Cannot complete a canceled or partial order",
        ]);
        exit();
    }
    if ($curStatus === "completed") {
        echo json_encode([
            "success" => false,
            "message" => "Order is already completed",
        ]);
        exit();
    }

    $update = $conn->prepare(
        "UPDATE orders SET order_status=:status, order_error=:error, order_detail=:detail, order_completed_at=COALESCE(order_completed_at, NOW()) WHERE order_id=:id ",
    );
    $update->execute([
        "status" => "completed",
        "error" => "-",
        "detail" => "-",
        "id" => $id,
    ]);

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "new_status" => "Completed",
        "new_mode" => "Manual",
        "new_dropdown_html" => generate_options_dropdown($updated_order),
    ]);
    exit();
elseif (route(2) == "order_pending"):
    $id = route(3);

    $chk = $conn->prepare("SELECT order_status FROM orders WHERE order_id=:id");
    $chk->execute(["id" => $id]);
    $curStatus = $chk->fetchColumn();
    if (!$curStatus || $curStatus === "canceled" || $curStatus === "partial") {
        echo json_encode([
            "success" => false,
            "message" => "Cannot set pending on a canceled or partial order",
        ]);
        exit();
    }

    // Same effect as the bulk "Pending" status: clear stale errors, keep the provider link.
    $update = $conn->prepare(
        "UPDATE orders SET order_status='pending', order_error='-', order_detail='-', order_completed_at=NULL WHERE order_id=:id",
    );
    $update->execute(["id" => $id]);

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "new_status" => "Pending",
        "new_mode" => ($updated_order["order_api"] == 0 && $updated_order["api_serviceid"] == 0) ? "Manual" : "Automatic",
        "new_dropdown_html" => generate_options_dropdown($updated_order),
    ]);
    exit();
elseif (route(2) == "order_inprogress"):
    $id = route(3);

    // Validate permitted transition: canceled/partial cannot be revived
    $chk = $conn->prepare("SELECT order_status FROM orders WHERE order_id=:id");
    $chk->execute(["id" => $id]);
    $curStatus = $chk->fetchColumn();
    if (!$curStatus || $curStatus === "canceled" || $curStatus === "partial") {
        echo json_encode([
            "success" => false,
            "message" => "Cannot set in-progress on a canceled or partial order",
        ]);
        exit();
    }

    $update = $conn->prepare(
        "UPDATE orders SET order_status=:status, order_api=0, api_serviceid=0, order_detail=:detail, order_completed_at=NULL WHERE order_id=:id ",
    );
    $update->execute(["status" => "inprogress", "detail" => "-", "id" => $id]);

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "new_status" => "In progress",
        "new_mode" => "Manual",
        "new_dropdown_html" => generate_options_dropdown($updated_order),
    ]);
    exit();
elseif (route(2) == "order_processing"):
    $id = route(3);

    // Validate permitted transition: canceled/partial cannot be revived
    $chk = $conn->prepare("SELECT order_status FROM orders WHERE order_id=:id");
    $chk->execute(["id" => $id]);
    $curStatus = $chk->fetchColumn();
    if (!$curStatus || $curStatus === "canceled" || $curStatus === "partial") {
        echo json_encode([
            "success" => false,
            "message" => "Cannot set processing on a canceled or partial order",
        ]);
        exit();
    }

    $update = $conn->prepare(
        "UPDATE orders SET order_status=:status, order_api=0, api_serviceid=0, order_detail=:detail, order_completed_at=NULL WHERE order_id=:id ",
    );
    $update->execute(["status" => "processing", "detail" => "-", "id" => $id]);

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "new_status" => "Processing",
        "new_mode" => "Manual",
        "new_dropdown_html" => generate_options_dropdown($updated_order),
    ]);
    exit();
elseif (route(2) == "order_refill_disable" || route(2) == "order_refill_enable"):
    $id = (int) route(3);
    $disableRefill = route(2) == "order_refill_disable";

    $ext = $conn->prepare("SELECT order_extras FROM orders WHERE order_id=:id");
    $ext->execute(["id" => $id]);
    $extRaw = $ext->fetchColumn();
    if ($extRaw === false) {
        echo json_encode(["success" => false, "message" => "Order not found"]);
        exit();
    }
    $extRaw = trim((string) $extRaw);
    $extArr = $extRaw === "" ? [] : json_decode($extRaw, true);
    if (!is_array($extArr)) {
        echo json_encode(["success" => false, "message" => "This order's extra data cannot hold the refill flag"]);
        exit();
    }
    if ($disableRefill) {
        $extArr["refill_disabled"] = true;
    } else {
        unset($extArr["refill_disabled"]);
    }
    $upd = $conn->prepare("UPDATE orders SET order_extras=:x WHERE order_id=:id");
    $upd->execute(["x" => $extArr ? json_encode($extArr, JSON_UNESCAPED_UNICODE) : "", "id" => $id]);

    try {
        $conn->prepare("INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, :action, :detail, :ip)")
            ->execute([
                "aid" => (int) $user["client_id"],
                "action" => $disableRefill ? "disable_refill" : "enable_refill",
                "detail" => ($disableRefill ? "Disabled" : "Enabled") . " refill on order #{$id}",
                "ip" => GetIP(),
            ]);
    } catch (Throwable $e) {
        error_log("[admin:orders] refill toggle audit failed: " . $e->getMessage());
    }

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "message" => $disableRefill ? "Refill disabled for order #{$id}." : "Refill enabled for order #{$id}.",
        "new_dropdown_html" => generate_options_dropdown($order_stmt->fetch(PDO::FETCH_ASSOC)),
    ]);
    exit();
elseif (route(2) == "order_sync"):
    // "Update from provider": pull start count / remains / cost / status for one order.
    // Canceled and partial results are NOT applied here because they move money.
    $id = (int) route(3);
    $syncStmt = $conn->prepare(
        "SELECT o.*, sa.api_key, sa.api_url, sa.api_type
         FROM orders o LEFT JOIN service_api sa ON sa.id = o.order_api
         WHERE o.order_id = :id LIMIT 1",
    );
    $syncStmt->execute(["id" => $id]);
    $o = $syncStmt->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        echo json_encode(["success" => false, "message" => "Order not found"]);
        exit();
    }
    if (empty($o["api_key"]) || empty($o["api_url"]) || (int) $o["api_orderid"] <= 0) {
        echo json_encode(["success" => false, "message" => "This order was not sent to a provider"]);
        exit();
    }
    if ((int) $o["api_type"] !== 1) {
        echo json_encode(["success" => false, "message" => "Update from provider is not supported for this provider type"]);
        exit();
    }
    if ($o["order_status"] === "canceled") {
        echo json_encode(["success" => false, "message" => "Canceled orders cannot be updated from the provider"]);
        exit();
    }
    try {
        $res = $smmapi->action(
            ["key" => $o["api_key"], "action" => "status", "order" => $o["api_orderid"]],
            $o["api_url"],
        );
    } catch (Throwable $e) {
        error_log("[admin:orders] order_sync #{$id}: " . $e->getMessage());
        echo json_encode(["success" => false, "message" => "Could not reach the provider"]);
        exit();
    }
    if (is_object($res)) {
        $res = json_decode(json_encode($res), true);
    }
    if (!is_array($res) || !empty($res["error"]) || !isset($res["status"])) {
        $why = is_array($res) && !empty($res["error"]) && is_scalar($res["error"]) ? mb_substr((string) $res["error"], 0, 160) : "unexpected response";
        echo json_encode(["success" => false, "message" => "Provider said: " . $why]);
        exit();
    }

    if ($o["order_status"] === "partial") {
        $pRaw = strtolower(str_replace([" ", "_"], "", (string) $res["status"]));
        if ($pRaw === "canceled" || $pRaw === "cancel") {
            // Provider cancelled a partial order: refund only what is left of the charge
            // (the partial refund was already paid and order_charge reduced by it).
            try {
                $conn->beginTransaction();
                $lk = $conn->prepare("SELECT order_status, order_charge, order_quantity, client_id FROM orders WHERE order_id=:id FOR UPDATE");
                $lk->execute(["id" => $id]);
                $cur = $lk->fetch(PDO::FETCH_ASSOC);
                if (!$cur || $cur["order_status"] !== "partial") {
                    $conn->rollBack();
                    echo json_encode(["success" => false, "message" => "Order is no longer partial; nothing was changed"]);
                    exit();
                }
                $refund = max(0.0, (float) $cur["order_charge"]);
                $conn->prepare("UPDATE clients SET balance = balance + :a, spent = spent - :b WHERE client_id = :cid")
                    ->execute(["a" => $refund, "b" => $refund, "cid" => $cur["client_id"]]);
                $conn->prepare(
                    "UPDATE orders SET order_status='canceled', order_charge=0, api_charge=0, order_profit=0, order_remains=order_quantity, order_quantity=0, order_error='-', order_detail=:d, order_completed_at=NULL, last_check=:lc WHERE order_id=:id AND order_status='partial'",
                )->execute(["d" => json_encode($res, JSON_UNESCAPED_UNICODE), "lc" => date("Y-m-d H:i:s"), "id" => $id]);
                $conn->prepare("INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, 'sync_cancel_order_refund', :detail, :ip)")
                    ->execute([
                        "aid" => (int) $user["client_id"],
                        "detail" => "Provider canceled partial order #{$id}; refunded client ID #{$cur["client_id"]} amount {$refund}",
                        "ip" => GetIP(),
                    ]);
                $conn->commit();
            } catch (Throwable $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("[admin:orders] order_sync cancel #{$id}: " . $e->getMessage());
                echo json_encode(["success" => false, "message" => "Could not apply the cancellation"]);
                exit();
            }
            $os = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
            $os->execute(["id" => $id]);
            echo json_encode([
                "success" => true,
                "order_id" => $id,
                "message" => "Provider canceled order #{$id}; client refunded " . number_format($refund, 2) . ".",
                "new_status" => "Canceled",
                "new_remains" => (string) ($os->fetch(PDO::FETCH_ASSOC)["order_remains"] ?? 0),
                "new_dropdown_html" => generate_options_dropdown(["order_id" => $id]),
            ]);
            exit();
        }
        // Still partial at the provider: refresh start count, cost, details and remains.
        $startCount = max(0, (int) ($res["start_count"] ?? 0));
        $pCharge = (float) ($res["charge"] ?? 0);
        $remainsNote = "";
        try {
            $conn->beginTransaction();
            $lk = $conn->prepare("SELECT order_status, order_charge, order_quantity, order_remains, client_id FROM orders WHERE order_id=:id FOR UPDATE");
            $lk->execute(["id" => $id]);
            $cur = $lk->fetch(PDO::FETCH_ASSOC);
            if (!$cur || $cur["order_status"] !== "partial") {
                $conn->rollBack();
                echo json_encode(["success" => false, "message" => "Order is no longer partial; nothing was changed"]);
                exit();
            }
            $qty = (int) $cur["order_quantity"];
            $oldRemains = (int) $cur["order_remains"];
            $newRemains = max(0, (int) ($res["remains"] ?? 0));
            if ($qty > 0 && $newRemains > $qty) {
                $newRemains = $qty;
            }
            $pSets = "order_start=:s, order_detail=:d, last_check=:lc";
            $pBind = ["s" => $startCount, "d" => json_encode($res, JSON_UNESCAPED_UNICODE), "lc" => date("Y-m-d H:i:s"), "id" => $id];
            if ($pCharge > 0) {
                $pSets .= ", api_charge=:ac, order_profit=:op";
                $pBind["ac"] = $pCharge;
                $pBind["op"] = $pCharge * (float) $o["api_currencycharge"];
            }
            if ($newRemains !== $oldRemains) {
                $delivered = $qty - $oldRemains;
                if ($newRemains > $oldRemains && $delivered > 0) {
                    // More undelivered than before: refund the extra at the same unit price.
                    $unit = (float) $cur["order_charge"] / $delivered;
                    $extra = max(0.0, round($unit * ($newRemains - $oldRemains), 2));
                    $extra = min($extra, (float) $cur["order_charge"]);
                    $conn->prepare("UPDATE clients SET balance = balance + :a, spent = spent - :b WHERE client_id = :cid")
                        ->execute(["a" => $extra, "b" => $extra, "cid" => $cur["client_id"]]);
                    $pSets .= ", order_remains=:nr, order_charge=:nc";
                    $pBind["nr"] = $newRemains;
                    $pBind["nc"] = (float) $cur["order_charge"] - $extra;
                    $conn->prepare("INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, 'sync_partial_remains_refund', :detail, :ip)")
                        ->execute([
                            "aid" => (int) $user["client_id"],
                            "detail" => "Remains of partial order #{$id} changed {$oldRemains} -> {$newRemains}; refunded client ID #{$cur["client_id"]} extra {$extra}",
                            "ip" => GetIP(),
                        ]);
                    $remainsNote = " Remains {$oldRemains} -> {$newRemains}, client refunded " . number_format($extra, 2) . ".";
                } else {
                    $remainsNote = " Provider remains is {$newRemains} (panel has {$oldRemains}); lowering remains would charge the client again, so it was not changed.";
                }
            }
            $conn->prepare("UPDATE orders SET {$pSets} WHERE order_id=:id AND order_status='partial'")->execute($pBind);
            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log("[admin:orders] order_sync partial #{$id}: " . $e->getMessage());
            echo json_encode(["success" => false, "message" => "Could not update the partial order"]);
            exit();
        }
        $os = $conn->prepare("SELECT order_remains FROM orders WHERE order_id=:id");
        $os->execute(["id" => $id]);
        echo json_encode([
            "success" => true,
            "order_id" => $id,
            "message" => "Order #{$id} updated from provider." . $remainsNote,
            "new_start_count" => (string) $startCount,
            "new_remains" => (string) $os->fetchColumn(),
        ]);
        exit();
    }

    $statu = strtolower(str_replace([" ", "_"], "", (string) $res["status"]));
    if ($statu === "cancel") {
        $statu = "canceled";
    }
    if ($statu === "complete") {
        $statu = "completed";
    }
    if ($statu === "canceled" || $statu === "partial") {
        // Apply the provider's cancel / partial exactly like the status cron does (refund included).
        try {
            $conn->beginTransaction();
            $lk = $conn->prepare("SELECT order_status, order_charge, order_quantity, client_id FROM orders WHERE order_id=:id FOR UPDATE");
            $lk->execute(["id" => $id]);
            $cur = $lk->fetch(PDO::FETCH_ASSOC);
            if (!$cur || !in_array($cur["order_status"], ["pending", "inprogress", "processing", "completed"], true)) {
                $conn->rollBack();
                echo json_encode(["success" => false, "message" => "Order status changed meanwhile; nothing was changed"]);
                exit();
            }
            $qty = (int) $cur["order_quantity"];
            $remains = max(0, (int) ($res["remains"] ?? 0));
            if ($qty > 0 && $remains > $qty) {
                $remains = $qty;
            }
            $startCount = max(0, (int) ($res["start_count"] ?? 0));
            $apiCharge = (float) ($res["charge"] ?? 0);
            $detailJson = json_encode($res, JSON_UNESCAPED_UNICODE);
            $now = date("Y-m-d H:i:s");
            if ($statu === "canceled") {
                $refund = max(0.0, (float) $cur["order_charge"]);
                $newCharge = 0;
                $apiCharge = 0;
                $profit = 0;
                $remains = $qty;
            } else {
                $unit = $qty > 0 ? (float) $cur["order_charge"] / $qty : 0.0;
                $refund = max(0.0, round($unit * $remains, 2));
                $newCharge = (float) $cur["order_charge"] - $refund;
                $profit = $apiCharge * (float) $o["api_currencycharge"];
            }
            $conn->prepare("UPDATE clients SET balance = balance + :a, spent = spent - :b WHERE client_id = :cid")
                ->execute(["a" => $refund, "b" => $refund, "cid" => $cur["client_id"]]);
            $conn->prepare(
                "UPDATE orders SET order_start=:s, order_remains=:r, order_status=:st, order_detail=:d, order_charge=:c, api_charge=:ac, order_profit=:op, order_completed_at=NULL, last_check=:lc WHERE order_id=:id",
            )->execute([
                "s" => $startCount, "r" => $remains, "st" => $statu, "d" => $detailJson, "c" => $newCharge,
                "ac" => $apiCharge, "op" => $profit, "lc" => $now, "id" => $id,
            ]);
            $conn->prepare("INSERT INTO admin_logs (admin_id, action, detail, ip_address) VALUES (:aid, :act, :detail, :ip)")
                ->execute([
                    "aid" => (int) $user["client_id"],
                    "act" => "sync_" . $statu . "_order_refund",
                    "detail" => "Provider reported order #{$id} as {$statu}; refunded client ID #{$cur["client_id"]} amount {$refund}",
                    "ip" => GetIP(),
                ]);
            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log("[admin:orders] order_sync {$statu} #{$id}: " . $e->getMessage());
            echo json_encode(["success" => false, "message" => "Could not apply the provider's {$statu} status"]);
            exit();
        }
        $os = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
        $os->execute(["id" => $id]);
        $updated_order = $os->fetch(PDO::FETCH_ASSOC);
        echo json_encode([
            "success" => true,
            "order_id" => $id,
            "message" => "Order #{$id} is " . $statu . " at the provider; client refunded " . number_format($refund, 2) . ".",
            "new_status" => ucfirst($statu),
            "new_start_count" => (string) $startCount,
            "new_remains" => (string) $remains,
            "new_dropdown_html" => generate_options_dropdown($updated_order),
        ]);
        exit();
    }
    if (!in_array($statu, ["pending", "inprogress", "processing", "completed"], true)) {
        echo json_encode(["success" => false, "message" => "Provider returned an unknown status: " . mb_substr((string) $res["status"], 0, 40)]);
        exit();
    }

    $qty = (int) $o["order_quantity"];
    $remains = $statu === "completed" ? 0 : max(0, (int) ($res["remains"] ?? 0));
    if ($qty > 0 && $remains > $qty) {
        $remains = $qty;
    }
    $startCount = max(0, (int) ($res["start_count"] ?? 0));
    $apiCharge = (float) ($res["charge"] ?? 0);
    $now = date("Y-m-d H:i:s");
    $sets = "order_start=:s, order_remains=:r, order_status=:st, order_detail=:d, order_completed_at=:ca, last_check=:lc";
    $bind = [
        "s" => $startCount,
        "r" => $remains,
        "st" => $statu,
        "d" => json_encode($res, JSON_UNESCAPED_UNICODE),
        "ca" => $statu === "completed" ? ($o["order_completed_at"] ?: $now) : null,
        "lc" => $now,
        "id" => $id,
    ];
    if ($apiCharge > 0) {
        $sets .= ", api_charge=:ac, order_profit=:op";
        $bind["ac"] = $apiCharge;
        $bind["op"] = $apiCharge * (float) $o["api_currencycharge"];
    }
    $conn->prepare("UPDATE orders SET {$sets} WHERE order_id=:id AND order_status NOT IN ('canceled','partial')")->execute($bind);

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(["id" => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);
    $labels = ["pending" => "Pending", "inprogress" => "In progress", "processing" => "Processing", "completed" => "Completed"];
    echo json_encode([
        "success" => true,
        "order_id" => $id,
        "message" => "Order #{$id} updated from provider (" . $labels[$statu] . ").",
        "new_status" => $labels[$statu],
        "new_start_count" => (string) $startCount,
        "new_remains" => (string) $remains,
        "new_dropdown_html" => generate_options_dropdown($updated_order),
    ]);
    exit();
elseif (route(2) == "order_resend"):
    $id = route(3);

    // Validate eligibility: skip canceled/partial orders
    $chk = $conn->prepare("SELECT order_status FROM orders WHERE order_id=:id");
    $chk->execute(["id" => $id]);
    $curStatus = $chk->fetchColumn();
    if (!$curStatus || $curStatus === "canceled" || $curStatus === "partial") {
        echo json_encode([
            "success" => false,
            "message" => "Cannot resend a canceled or partial order",
        ]);
        exit();
    }

    // S-RT-03: LEFT JOIN services so a deleted service row does not make the order
    // look nonexistent; the explicit guard below returns a semantic error instead.
    $order = $conn->prepare("SELECT orders.*, services.*, service_api.id AS provider_table_id, service_api.api_name, service_api.api_key, service_api.api_url, service_api.api_type
        FROM orders
        LEFT JOIN services ON services.service_id = orders.service_id
        LEFT JOIN service_api ON service_api.id = services.service_api
        WHERE orders.order_id=:id ");
    $order->execute(["id" => $id]);
    $order = $order->fetch(PDO::FETCH_ASSOC);

    if (!$order || empty($order["api_key"]) || empty($order["api_url"])) {
        echo json_encode([
            "success" => false,
            "message" => "Service or provider is no longer available for this order.",
        ]);
        exit();
    }

    if ($order["api_type"] == 1):
        if (in_array($order["service_package"], [1, 2, 11, 12])):
            $get_order = $smmapi->action(
                [
                    "key" => $order["api_key"],
                    "action" => "add",
                    "service" => $order["api_service"],
                    "link" => $order["order_url"],
                    "quantity" => $order["order_quantity"],
                ],
                $order["api_url"],
            );
            if (!isset($get_order->order)):
                $error = json_encode($get_order);
                $order_id = "";
            else:
                $error = "-";
                $order_id = $get_order->order;
            endif;
        elseif ($order["service_package"] == 3):
            $arr = json_decode($order["order_extras"], true);
            $comments = $arr["comments"];
            $get_order = $smmapi->action(
                [
                    "key" => $order["api_key"],
                    "action" => "add",
                    "service" => $order["api_service"],
                    "link" => $order["order_url"],
                    "comments" => $comments,
                ],
                $order["api_url"],
            );
            if (!isset($get_order->order)):
                $error = json_encode($get_order);
                $order_id = "";
            else:
                $error = "-";
                $order_id = $get_order->order;
            endif;
        endif;
        $orderstatus = $smmapi->action(
            [
                "key" => $order["api_key"],
                "action" => "status",
                "order" => $order_id,
            ],
            $order["api_url"],
        );
        $balance = $smmapi->action(
            ["key" => $order["api_key"], "action" => "balance"],
            $order["api_url"],
        );
        $api_charge = $orderstatus->charge;
        if (!$api_charge) {
            $api_charge = 0;
        }
        $currency = $balance->currency ?? 'USD';
        $currencycharge = adminOrderProviderCurrencyFactor($conn, $currency);
    elseif ($order["api_type"] == 3):
        if (in_array($order["service_package"], [1, 2])):
            $get_order = $fapi->query([
                "cmd" => "orderadd",
                "token" => $order["api_key"],
                "apiurl" => $order["api_url"],
                "orders" => [
                    [
                        "service" => $order["api_service"],
                        "amount" => $order["order_quantity"],
                        "data" => $order["order_url"],
                    ],
                ],
            ]);
            if (
                !isset($get_order[0][0]["status"]) ||
                $get_order[0][0]["status"] == "error"
            ):
                $error = json_encode($get_order);
                $order_id = "";
                $api_charge = "0";
                $currencycharge = adminOrderProviderCurrencyFactor($conn, 'TRY');
            else:
                $error = "-";
                $order_id = $get_order[0][0]["id"];
                $orderstatus = $fapi->query([
                    "cmd" => "orderstatus",
                    "token" => $order["api_key"],
                    "apiurl" => $order["api_url"],
                    "orderid" => [$order_id],
                ]);
                $balance = $fapi->query([
                    "cmd" => "profile",
                    "token" => $order["api_key"],
                    "apiurl" => $order["api_url"],
                ]);
                $api_charge = $orderstatus[$order_id]["order"]["price"];
                $currency = "TRY";
                $currencycharge = adminOrderProviderCurrencyFactor($conn, $currency);
            endif;
        endif;
    endif;
    $update = $conn->prepare(
        "UPDATE orders SET order_api=:api, api_serviceid=:serviceid, order_error=:error, api_orderid=:orderid, order_detail=:detail, api_charge=:api_charge, api_currencycharge=:api_currencycharge, order_profit=:profit WHERE order_id=:id ",
    );
    $update->execute([
        "error" => $error,
        "api" => $order["provider_table_id"],
        "serviceid" => $order["api_service"],
        "orderid" => $order_id,
        "detail" => json_encode($get_order),
        "id" => $order["order_id"],
        "profit" => $api_charge * $currencycharge,
        "api_charge" => $api_charge,
        "api_currencycharge" => $currencycharge,
    ]);

    echo json_encode(["success" => true, "order_id" => $order["order_id"]]);
    exit();
endif;
// Safe defaults for flash variables used in the view
$success = $success ?? 0;
$error = $error ?? 0;
$successText = $successText ?? "";
$errorText = $errorText ?? "";

/** True when an admin switched refill off for this single order (flag kept in order_extras JSON). */
function adminOrderRefillDisabled(array $o): bool
{
    $x = json_decode((string) ($o["order_extras"] ?? ""), true);
    return is_array($x) && !empty($x["refill_disabled"]);
}

/**
 * Per-row "Actions" dropdown (shared by the listing view and the AJAX refresh after a change).
 * Pending / In progress / Processing orders get: Details, Request cancel, Set start count,
 * Set partial, Change status, Cancel and refund.
 */
function adminOrderRowMenuHtml(array $o, string $eff): string
{
    $id = (int) $o["order_id"];
    $st = (string) $o["order_status"];
    $hasProvider = (int) ($o["service_api"] ?? 0) !== 0;
    $live = ["pending", "inprogress", "processing"];

    $modal = function (string $action, string $label) use ($id): string {
        return '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="' . $action .
            '" data-id="' . $id . '">' . $label . '</a></li>';
    };
    $ajax = function (string $path, string $label) use ($id): string {
        return '<li><a href="#" class="ajax-action" data-action-url="' .
            htmlspecialchars(site_url("admin/orders/" . $path . "/" . $id), ENT_QUOTES) . '">' . $label . '</a></li>';
    };
    // Every status except the current one, so the order can always move to any other state.
    $statusMenu = function () use ($ajax, $st): string {
        $targets = [
            "pending" => ["order_pending", "Pending"],
            "inprogress" => ["order_inprogress", "In progress"],
            "processing" => ["order_processing", "Processing"],
            "completed" => ["order_complete", "Completed"],
        ];
        $html = '<li class="dropdown dropdown-submenu"><a class="dropdown_menu" href="#" role="button" aria-haspopup="true" aria-expanded="false">Change status</a>' .
            '<ul class="dropdown-menu submenu_drop">';
        foreach ($targets as $key => [$path, $label]) {
            if ($key !== $st) {
                $html .= $ajax($path, $label);
            }
        }
        return $html . "</ul></li>";
    };

    $html = '<ul class="dropdown-menu">';

    if (in_array($st, $live, true) && in_array($eff, $live, true)) {
        $html .= $modal("order_details", "Details");
        // Only when the service has cancel enabled, the order is at a provider and no cancel is pending.
        if (
            (int) ($o["cancel_type"] ?? 1) === 2 &&
            (int) ($o["order_api"] ?? 0) > 0 &&
            (int) ($o["api_orderid"] ?? 0) > 0 &&
            (int) ($o["cancel_requested"] ?? 0) === 0 &&
            ($o["order_detail"] ?? "") !== "cronpending"
        ) {
            $html .= '<li><a href="#" class="bulk-request" data-request="cancel" data-order-id="' . $id . '">Request cancel</a></li>';
        }
        $html .= $modal("order_start", "Set start count");
        $html .= $modal("order_partial", "Set partial");
        $html .= $statusMenu();
        $html .= $ajax("order_cancel", "Cancel and refund");
        return $html . "</ul>";
    }

    // Completed orders: Details, Refill, Disable refill, Set start count, Set partial,
    // Cancel and refund, Update from provider.
    if ($st === "canceled") {
        return $html . $modal("order_details", "Details") . $modal("order_cancel_reason", "Cancel reason") .
            $modal("order_start", "Set start count") . "</ul>";
    }

    if ($st === "partial") {
        $html .= $modal("order_details", "Details");
        $html .= $modal("order_start", "Set start count");
        $html .= $modal("order_partial", "Update remains");
        $html .= $ajax("order_cancel", "Cancel and refund");
        if ((int) ($o["order_api"] ?? 0) > 0 && (int) ($o["api_orderid"] ?? 0) > 0) {
            $html .= '<li><a href="#" class="row-order-sync" data-url="' .
                htmlspecialchars(site_url("admin/orders/order_sync/" . $id), ENT_QUOTES) .
                '">Update from provider</a></li>';
        }
        return $html . "</ul>";
    }

    if ($st === "completed" && $eff === "completed") {
        $atProvider = (int) ($o["order_api"] ?? 0) > 0 && (int) ($o["api_orderid"] ?? 0) > 0;
        $html .= $modal("order_details", "Details");
        if ($atProvider && (int) ($o["refill_type"] ?? 1) === 2) {
            if (adminOrderRefillDisabled($o)) {
                $html .= '<li><a href="#" class="row-refill-toggle" data-url="' .
                    htmlspecialchars(site_url("admin/orders/order_refill_enable/" . $id), ENT_QUOTES) .
                    '" data-confirm="Enable refill for order #' . $id . '?">Enable refill</a></li>';
            } elseif ((int) ($o["refill_requested"] ?? 0) === 0) {
                $html .= '<li><a href="#" class="bulk-request" data-request="refill" data-order-id="' . $id . '">Refill</a></li>';
                $html .= '<li><a href="#" class="row-refill-toggle" data-url="' .
                    htmlspecialchars(site_url("admin/orders/order_refill_disable/" . $id), ENT_QUOTES) .
                    '" data-confirm="Disable refill for order #' . $id . '? Clients will no longer be able to request a refill.">Disable refill</a></li>';
            }
        }
        $html .= $modal("order_start", "Set start count");
        $html .= $modal("order_partial", "Set partial");
        $html .= $ajax("order_cancel", "Cancel and refund");
        if ($atProvider) {
            $html .= '<li><a href="#" class="row-order-sync" data-url="' .
                htmlspecialchars(site_url("admin/orders/order_sync/" . $id), ENT_QUOTES) .
                '">Update from provider</a></li>';
        }
        return $html . "</ul>";
    }

    if ($o["order_error"] != "-" && $hasProvider) {
        $html .= $modal("order_errors", "Error:");
        $html .= '<li><a href="#" class="individual-resend" data-order-id="' . $id . '">Resend</a></li>';
    }
    if ($o["order_error"] == "-" && $hasProvider) {
        $html .= $modal("order_details", "Detail");
    }
    if ($st == "partial") {
        $html .= $modal("order_partial", "Update remains");
    }
    if ($st != "canceled" && $st != "partial") {
        $html .= $modal("order_partial", "Set Partial");
    }
    if ($eff != "canceled" && $eff != "partial" && $eff != "completed" && $st != "completed") {
        $html .= $statusMenu();
    }
    if ($eff != "canceled") {
        $html .= $ajax("order_cancel", "Cancel and refund");
    }
    return $html . "</ul>";
}

function generate_options_dropdown($order)
{
    global $conn;
    $stmt = $conn->prepare(
        "SELECT orders.*, services.service_api, services.cancel_type, services.refill_type,
                (SELECT COUNT(*) FROM refill_status WHERE refill_status.order_id = orders.order_id AND LOWER(refill_status.refill_status) IN ('pending','refilling','inprogress')) AS refill_requested,
                (SELECT COUNT(*) FROM tasks WHERE tasks.task_type = 1 AND tasks.task_status = 'pending' AND tasks.order_id = orders.order_id) AS cancel_requested, " . effectiveStatusCaseSql() . " AS effective_status
         FROM orders LEFT JOIN services ON services.service_id = orders.service_id
         WHERE orders.order_id = :id",
    );
    $stmt->execute(["id" => (int) $order["order_id"]]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: $order;
    $eff = strtolower((string) ($row["effective_status"] ?? $row["order_status"]));
    return adminOrderRowMenuHtml($row, $eff);
}

// Include the orders view after handling GET/POST actions so any redirects occur first
require admin_view("orders");
?>

<script>
$(document).ready(function(){
  // Click handler removed; handled in `js/admin/script.js` via App.loadServiceList

  // Set up the search functionality.
  // Live search: filter .svc-row entries inside #serviceListContent
  $("#serviceSearch").on("input", function () {
    var q = $(this).val().toLowerCase();
    $("#serviceListContent .svc-row").each(function () {
      var text = $(this).text().toLowerCase();
      $(this).toggle(text.indexOf(q) > -1);
    });
  });
});

//Calender range datepicker
$(document).ready(function(){
  // Initialize Flatpickr in range mode on the custom date range input
  var customPicker = flatpickr("#custom_date_range", {
    mode: "range",
    dateFormat: "Y-m-d"
  });

  // Show or hide the custom date range container based on the <select> value
  $("#date_range_select").change(function(){
    if($(this).val() === "custom"){
      $("#customDateRangeContainer").show();
    } else {
      $("#customDateRangeContainer").hide();
      $("#custom_date_range").val(""); // Optional: clear any previous selection
    }
  });

  // If the page loads with "custom" already selected, show the container
  if($("#date_range_select").val() === "custom"){
    $("#customDateRangeContainer").show();
  }
});

// Bind date range validation to the specific search form
var ordersSearchForm = document.getElementById('ordersSearchForm');
if (ordersSearchForm) {
    ordersSearchForm.addEventListener('submit', function(e) {
        const dateRange = document.getElementById('custom_date_range');
        const dateRangeContainer = document.getElementById('customDateRangeContainer');

        // Only validate if the custom date range container is visible
        if (dateRangeContainer && dateRangeContainer.style.display !== 'none') {
            if (!dateRange.value) {
                e.preventDefault(); // Prevent form submission
                alert('Please select a date range');
                dateRange.focus();
            }
        }
    });
}

// Clear custom validation message when user starts to select a date
var _cdr = document.getElementById('custom_date_range');
if (_cdr) {
    _cdr.addEventListener('click', function() {
        this.setCustomValidity('');
    });
}


</script>
