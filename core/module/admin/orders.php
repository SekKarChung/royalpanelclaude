<?php
// orders.php controller

if (empty($user["access"]["orders"]) || !$user["access"]["orders"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

// GET parameters are already decoded by index.php manual parsing (Task 1 fix)
// No additional decoding needed here.

$smmapi = new SMMApi();
$fapi = new socialsmedia_api();

if (!function_exists('adminOrderProviderCurrencyFactor')) {
    function adminOrderProviderCurrencyFactor($conn, $providerCurrency): float
    {
        $providerCode = currencyNormaliseCode($providerCurrency) ?: 'USD';
        return currencyConvertCodes($conn, 1.0, $providerCode, siteCurrencyCode());
    }
}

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
        if ($range === "last90") {
            $dateFilterSQL .=
                " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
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
    if ($range === "last90") {
        // Orders created within the last 90 days
        $defaultConditionEffective .=
            " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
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
    if (isset($_GET["mode"]) && $_GET["mode"] == "manuel") {
        $search_link = "?mode=" . $_GET["mode"];
    } elseif (isset($_GET["mode"]) && $_GET["mode"] == "auto") {
        $search_link = "?mode=" . $_GET["mode"];
    } elseif (!empty($selectedServices)) {
        $pairs = array_map(function ($v) {
            return "service_id[]=" . (int) $v;
        }, $selectedServices);
        $search_link = "?" . implode("&", $pairs);
    }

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
    if (isset($_GET["mode"]) && $_GET["mode"] == "manuel") {
        $search_link = "?mode=" . $_GET["mode"];
    } elseif (isset($_GET["mode"]) && $_GET["mode"] == "auto") {
        $search_link = "?mode=" . $_GET["mode"];
    } elseif (!empty($selectedServices)) {
        $pairs = array_map(function ($v) {
            return "service_id[]=" . (int) $v;
        }, $selectedServices);
        $search_link = "?" . implode("&", $pairs);
    }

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

$to = 100;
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
    "SELECT \n    orders.*, \n    clients.*, \n    services.*, \n    COALESCE(services.service_name, CONCAT('Service #', orders.service_id)) AS service_name, \n    service_api.api_name, \n    " .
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

    // AJAX bulk start-count update (displayed start count only, no provider call)
    if (route(2) == "bulk_start_count"):
        $ids = $_POST["ids"] ?? [];
        $startRaw = $_POST["start_count"] ?? null;
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(
            array_filter(array_map("intval", $ids), function ($id) {
                return $id > 0;
            }),
        );
        if (empty($ids)) {
            echo json_encode([
                "success" => false,
                "message" => "No orders selected.",
            ]);
            exit();
        }
        // Only a plain decimal integer is accepted: is_numeric() also passes
        // scientific notation ("1e999"), which cast to (int) 0 and stored silently.
        $startCanon = is_int($startRaw) ? (string) $startRaw : trim((string) $startRaw);
        if (
            $startRaw === null ||
            $startRaw === "" ||
            !preg_match("/^\d{1,10}$/", $startCanon) ||
            (int) $startCanon > 2147483647
        ) {
            echo json_encode([
                "success" => false,
                "message" => "Enter a whole number of 0 or more for the start count.",
            ]);
            exit();
        }
        $startCount = (int) $startCanon;
        $placeholders = implode(",", array_fill(0, count($ids), "?"));
        $update = $conn->prepare(
            "UPDATE orders
             SET order_start = ?
             WHERE order_id IN ($placeholders)
               AND order_status != 'canceled'",
        );
        $updated = false;
        try {
            $updated = $update->execute(
                array_merge([$startCount], $ids),
            );
        } catch (Throwable $bulkStartError) {
            error_log(
                "[admin:orders] bulk start count failed: " .
                    $bulkStartError->getMessage(),
            );
        }
        $updatedCount = $updated ? $update->rowCount() : 0;
        if ($updated && $updatedCount > 0) {
            try {
                $auditStmt = $conn->prepare(
                    "INSERT INTO admin_logs (admin_id, action, detail, ip_address)
                     VALUES (:aid, 'bulk_update_start_count', :detail, :ip)",
                );
                $auditStmt->execute([
                    "aid" => (int) $user["client_id"],
                    "detail" =>
                        "Set start count to {$startCount} for {$updatedCount} order(s): " .
                        implode(",", array_slice($ids, 0, 200)),
                    "ip" => GetIP(),
                ]);
            } catch (Throwable $auditError) {
                error_log(
                    "[admin:orders] bulk start count audit failed: " .
                        $auditError->getMessage(),
                );
            }
        }
        echo json_encode([
            "success" => (bool) $updated,
            "updated" => $updatedCount,
            "start_count" => $startCount,
            "message" => !$updated
                ? "The start count could not be updated."
                : ($updatedCount > 0
                    ? "Start count updated for {$updatedCount} order(s)."
                    : "No active orders were updated (canceled orders are skipped)."),
        ]);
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
                if ($order["order_status"] == "canceled"):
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
        if (!empty($_POST["redirect_url"])) {
            header("Location: " . $_POST["redirect_url"]);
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

    // BUG 15 FIX: Prevent double refund — skip if already canceled or partial
    if (!$order || $order["order_status"] == "canceled" || $order["order_status"] == "partial") {
        $conn->rollBack();
        echo json_encode([
            "success" => false,
            "message" => "Order already canceled/partial or not found",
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

function generate_options_dropdown($order)
{
    $dropdown_html = '<ul class="dropdown-menu">';

    if ($order["order_error"] != "-" && $order["service_api"] != 0) {
        $dropdown_html .=
            '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_errors" data-id="' .
            (int) $order["order_id"] .
            '">Error:</a></li>';
        $dropdown_html .=
            '<li><a href="' .
            site_url("admin/orders/order_resend/" . (int) $order["order_id"]) .
            '">Resend</a></li>';
    }

    if ($order["order_error"] == "-" && $order["service_api"] != 0) {
        $dropdown_html .=
            '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_details" data-id="' .
            (int) $order["order_id"] .
            '">Detail</a></li>';
    }

    if ($order["order_status"] == "partial") {
        $dropdown_html .=
            '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_partial" data-id="' .
            (int) $order["order_id"] .
            '">Update remains</a></li>';
    }

    if (
        $order["order_status"] != "canceled" &&
        $order["order_status"] != "partial"
    ) {
        $dropdown_html .=
            '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_partial" data-id="' .
            (int) $order["order_id"] .
            '">Set Partial</a></li>';
    }

    if (
        $order["order_status"] != "canceled" &&
        $order["order_status"] != "partial" &&
        $order["order_status"] != "completed"
    ) {
        $dropdown_html .= '<li class="dropdown dropdown-submenu">';
        $dropdown_html .= '<a class="dropdown_menu">Change Order Status</a>';
        $dropdown_html .= '<ul class="dropdown-menu submenu_drop">';
        if (
            $order["order_status"] == "pending" ||
            $order["order_status"] == "processing"
        ) {
            $dropdown_html .=
                '<li><a href="#" class="ajax-action" data-action-url="' .
                site_url(
                    "admin/orders/order_inprogress/" . (int) $order["order_id"],
                ) .
                '">In progress</a></li>';
        }
        if (
            $order["order_status"] == "pending" ||
            $order["order_status"] == "inprogress" ||
            $order["order_status"] == "fail"
        ) {
            $dropdown_html .=
                '<li><a href="#" class="ajax-action" data-action-url="' .
                site_url(
                    "admin/orders/order_processing/" . (int) $order["order_id"],
                ) .
                '">Processing</a></li>';
        }
        if (
            $order["order_status"] == "pending" ||
            $order["order_status"] == "inprogress" ||
            $order["order_status"] == "processing" ||
            $order["order_status"] == "fail"
        ) {
            $dropdown_html .=
                '<li><a href="#" class="ajax-action" data-action-url="' .
                site_url(
                    "admin/orders/order_complete/" . (int) $order["order_id"],
                ) .
                '">Completed</a></li>';
        }
        $dropdown_html .= "</ul></li>";
    }

    if (
        $order["order_status"] == "pending" ||
        $order["order_status"] == "inprogress" ||
        $order["order_status"] == "completed" ||
        $order["order_status"] == "processing" ||
        $order["order_status"] == "partial" ||
        $order["order_status"] == "fail"
    ) {
        $dropdown_html .=
            '<li><a href="#" class="ajax-action" data-action-url="' .
            site_url("admin/orders/order_cancel/" . (int) $order["order_id"]) .
            '">Cancel and refund</a></li>';
    }

    $dropdown_html .= "</ul>";
    return $dropdown_html;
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
