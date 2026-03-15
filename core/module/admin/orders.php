<?php
// orders.php controller

if( $user["access"]["orders"] != 1 ):
    header("Location:" . site_url("admin"));
    exit();
endif;

$smmapi = new SMMApi();
$fapi   = new socialsmedia_api();

// Handle service counter dropdown requests
// In your orders.php controller where you handle the counter endpoint
if( route(2) == "counter" ):
    // Build counts with the default filter context (order_type removed)
    // Always use the default values for dripfeed and subscriptions_type
    $dripfeedParam = 1;
    $subParam = 1;

    // Optional: also respect date_range_select/custom_date_range in counts
    $dateFilterSQL = '';
    $dateParams = [];
    if (isset($_GET['date_range_select']) && $_GET['date_range_select'] !== '') {
        $range = $_GET['date_range_select'];
        if ($range === 'last90') {
            $dateFilterSQL .= " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        } elseif ($range === 'lastYear') {
            $dateFilterSQL .= " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
        } elseif ($range === 'custom' && !empty($_GET['custom_date_range'])) {
            $custom_range = urldecode(trim($_GET['custom_date_range']));
            if (strpos($custom_range, ' to ') !== false) {
                list($startDate, $endDate) = explode(' to ', $custom_range, 2);
                $startDate = trim($startDate);
                $endDate   = trim($endDate);
                if ($startDate && $endDate) {
                    $dateFilterSQL .= " AND orders.order_create >= :startDate AND orders.order_create < DATE_ADD(:endDate, INTERVAL 1 DAY)";
                    $dateParams[':startDate'] = $startDate;
                    $dateParams[':endDate']   = $endDate;
                }
            }
        }
    }

    $countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE orders.dripfeed=:dripfeed AND orders.subscriptions_type=:sub {$dateFilterSQL}");
    $countParams = array_merge(["dripfeed" => $dripfeedParam, "sub" => $subParam], $dateParams);
    $countStmt->execute($countParams);
    $cntRow = $countStmt->fetch(PDO::FETCH_ASSOC);
    $count = (int)($cntRow['c'] ?? 0);

    $services = $conn->query("SELECT service_id, service_name, service_type FROM services")->fetchAll(PDO::FETCH_ASSOC);

    // Build base URL and preserve other query params properly
    $currentPage  = is_numeric(route(2)) ? route(2) : 1;
    $validStatusList = ["all","pending","inprogress","completed","partial","canceled","processing","fail","error","cronpending","awaiting"];
    $currentStatus = "all";
    if (isset($status) && $status) {
        $currentStatus = $status;
    } elseif (in_array(route(3), $validStatusList)) {
        $currentStatus = route(3);
    }
    $baseUrl = site_url('admin/orders/'.$currentPage.'/'.$currentStatus);
    $qsArrAll = $_GET;
    unset($qsArrAll['service_id']);
    $qsAll = http_build_query($qsArrAll);

    // Prevent caching of this generated menu HTML
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    // Selected services for pre-check
    $selectedServices = [];
    if (isset($_GET['service_id'])) {
        $selectedServices = is_array($_GET['service_id'])
            ? array_map('intval', $_GET['service_id'])
            : [(int)$_GET['service_id']];
    }

    // Start list wrapper
    echo '<div class="svc-list">';

    // (removed "All services" row per user request)

    // Prepare per-service count statement that respects current filters
    $svcStmt = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE service_id = :sid AND dripfeed = :dripfeed AND subscriptions_type = :sub {$dateFilterSQL}");

    foreach ($services as $service) {
        $svcParams = array_merge([':sid' => $service['service_id'], ':dripfeed' => $dripfeedParam, ':sub' => $subParam], $dateParams);
        $svcStmt->execute($svcParams);
        $svcCount = (int)($svcStmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);
        $checked  = in_array((int)$service["service_id"], $selectedServices, true) ? 'checked' : '';
        $muted    = ($service["service_type"] == 1) ? ' style="color:#c1c1c1;"' : '';

        echo '<div class="svc-row">';
        echo '  <label class="svc-check-label"'.$muted.'>';
        echo '    <input type="checkbox" name="service_id[]" class="svc-check" value="'.(int)$service["service_id"].'" '.$checked.'>';
        echo '    <span class="label-id">'.(int)$service["service_id"].'</span>';
        echo '    <span class="svc-title">'.htmlspecialchars($service["service_name"]).'</span>';
        echo '  </label>';
        echo '</div>';
    }

    echo '</div>';

    // Sticky footer
    echo '<div class="svc-footer">';
    echo '  <button type="button" id="svc-apply" class="btn btn-primary btn-sm">Apply</button> ';
    echo '  <button type="button" id="svc-clear" class="btn btn-default btn-sm">Clear</button>';
    echo '</div>';

    exit();
endif;

// Retrieve session data if available
if( isset($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

if( route(2) && is_numeric(route(2)) ):
    $page = route(2);
else:
    $page = 1;
endif;

$statusList = ["all","pending","inprogress","completed","partial","canceled","processing","fail","error","cronpending","awaiting"];
if( route(3) && in_array(route(3), $statusList) ):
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
$orderType = isset($_GET['order_type']) ? $_GET['order_type'] : 'all';

// Set default parameters for the base query.
// By default we use dripfeed=1 and subscriptions_type=1.
$dripfeedParam = 1;
$subParam      = 1;
$orderTypeFilter = "";

switch($orderType) {
    case 'site': // New Orders form
        $orderTypeFilter = " AND orders.order_where = 'site' ";
        break;
    case 'api': // API orders
        $orderTypeFilter = " AND orders.order_where = 'api' ";
        break;
    case 'mass': // Mass order form (not implemented yet)
        // Leave $orderTypeFilter empty (i.e. show all)
        break;
    case 'subscription': // Subscription orders
        $subParam = 2; 
        break;
    case 'dripfeed': // Drip-feed orders
        $dripfeedParam = 2;
        break;
    case 'refill': // Refill (not implemented yet)
        break;
    default:
        // 'all' – no extra filter
        break;
}

// Flag: is a search request active?
$isSearchActive = isset($_GET["search_type"], $_GET["search"]) && $_GET["search"] !== '';

// Build the default condition string to be used in queries.
$defaultCondition = "orders.dripfeed='{$dripfeedParam}' AND orders.subscriptions_type='{$subParam}'";

// If user is searching, do not force the default dripfeed/subscription filter
$defaultConditionEffective = $isSearchActive ? "1=1" : $defaultCondition;

// Normalize selected services (multiple allowed)
$selectedServices = [];
if (isset($_GET['service_id'])) {
    if (is_array($_GET['service_id'])) {
        $selectedServices = array_values(array_filter(array_map('intval', $_GET['service_id'])));
    } elseif (is_string($_GET['service_id']) && strpos($_GET['service_id'], ',') !== false) {
        $selectedServices = array_values(array_filter(array_map('intval', explode(',', $_GET['service_id']))));
    } else {
        $selectedServices = [ (int) $_GET['service_id'] ];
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
$applyDateFilter = (!$isSearchActive); // do not apply date filters when searching
if ($applyDateFilter && isset($_GET['date_range_select']) && $_GET['date_range_select'] !== '') {
    $range = $_GET['date_range_select'];
    if ($range === 'last90') {
        // Orders created within the last 90 days
        $defaultConditionEffective .= " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
    } elseif ($range === 'lastYear') {
        // Orders created within the last year
        $defaultConditionEffective .= " AND orders.order_create >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
    } elseif ($range === 'custom' && isset($_GET['custom_date_range']) && !empty($_GET['custom_date_range'])) {
        // Decode the URL parameter first.
        $custom_range = urldecode(trim($_GET['custom_date_range']));
        // Guard against malformed custom ranges
        if (strpos($custom_range, ' to ') !== false) {
            list($startDate, $endDate) = explode(" to ", $custom_range, 2);
            $startDate = trim($startDate);
            $endDate = trim($endDate);
            if ($startDate && $endDate) {
                // Use bound params for main query
                $defaultConditionEffective .= " AND orders.order_create >= :startDate AND orders.order_create < DATE_ADD(:endDate, INTERVAL 1 DAY)";
                $mainDateParams[':startDate'] = $startDate;
                $mainDateParams[':endDate']   = $endDate;
            }
        }
    }
}

 
 
$search_add   = "";
$search       = "";
$search_link  = "";
$search_word  = "";
$search_where = "";
$svcParams    = [];
$searchParams = []; // NEW: hold named params like :oid, :aid, :sid for both COUNT and SELECT

/**
 * Build CASE expression that maps effective status from order_error/order_detail or fallback to order_status
 */
function effectiveStatusCaseSql() {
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


function buildInClause(PDO $conn, array $ints, string $aliasKey) {
    $ints = array_values(array_unique(array_filter($ints, function($v){ return is_int($v) || ctype_digit((string)$v); } )));
    $ints = array_map('intval', $ints);
    $ints = array_values(array_filter($ints, fn($v) => $v > 0));
    if (!$ints) return ['', []];
    $ph = [];
    $params = [];
    foreach ($ints as $i => $v) {
        $k = ":{$aliasKey}_$i";
        $ph[] = $k;
        $params[$k] = $v;
    }
    return [" AND orders.service_id IN (" . implode(',', $ph) . ") ", $params];
}



if (isset($_GET["search_type"], $_GET["search"]) && $_GET["search"] !== '') {
    $search_where = $_GET["search_type"] ?? '';
    $search_word  = isset($_GET['search']) ? rawurldecode(trim((string)$_GET['search'])) : '';

    // normalize non-ASCII commas to ASCII comma, strip BOM
    $search_word = preg_replace('/[，､﹐﹑٬،]/u', ',', $search_word);
    $search_word = preg_replace('/\x{FEFF}/u', '', $search_word);

    // helper: force empty results safely
    $forceEmpty = function() use (&$search, $defaultConditionEffective, $orderTypeFilter) {
        $search = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter";
    };

    switch ($search_where) {
        case 'order_id': {
            // split on commas (works after rawurldecode)
            $rawIds = preg_split('/\s*,\s*/u', $search_word, -1, PREG_SPLIT_NO_EMPTY);

            // keep only numeric tokens
            $ids = [];
            foreach ($rawIds as $tok) {
                if (preg_match('/^\d+$/', $tok)) {
                    $ids[] = (int)$tok;
                }
            }
            $ids = array_values(array_unique($ids));

            if (!$ids) {
                $search = "WHERE 1=0 AND $defaultConditionEffective $orderTypeFilter";
                $count = 0;
                $search_link = '?search=' . urlencode($search_word) . '&search_type=order_id';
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

            $search = "WHERE orders.order_id IN (" . implode(',', $ph) . ")\n               AND $defaultConditionEffective $orderTypeFilter";

            $sqlCount = "SELECT COUNT(*) FROM orders
                 INNER JOIN clients ON clients.client_id = orders.client_id
                 $search";
            $countStmt = $conn->prepare($sqlCount);
            $countStmt->execute(array_merge($phParamsIds, $svcParams ?? []));
            $count = (int)$countStmt->fetchColumn();

            $search_link = '?search=' . urlencode($search_word) . '&search_type=order_id';

            // make placeholders available for final SELECT
            $phParams = isset($phParams) ? array_merge($phParams, $phParamsIds) : $phParamsIds;
            break;
        }

        case 'api_orderid': {
            // Allow non-numeric external IDs (some providers use strings)
            $search = "WHERE orders.api_orderid = :aid AND $defaultConditionEffective $orderTypeFilter";
            $searchParams[':aid'] = $search_word;       // NEW

            $count = $conn->prepare("\n                SELECT COUNT(*) AS c\n                FROM orders\n                INNER JOIN clients ON clients.client_id = orders.client_id\n                $search\n            ");
            $count->execute(array_merge($searchParams, $svcParams ?? [], $mainDateParams ?? [])); // use $searchParams
            $count = (int)$count->fetchColumn();

            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where;
            break;
        }

        case 'username': {
            // exact username -> find client_id(s) then filter orders
            $st = $conn->prepare("SELECT client_id FROM clients WHERE username = :u");
            $st->execute([':u' => $search_word]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) { $forceEmpty(); $count = 0; $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where; break; }

            $ids = array_values(array_unique(array_map('intval', array_column($rows, 'client_id'))));

            // build named placeholders for IN(...) to avoid mixing positional and named params
            $ph = [];
            $phParams = [];
            foreach ($ids as $i => $idVal) {
                $k = ":cid_$i";
                $ph[] = $k;
                $phParams[$k] = $idVal;
            }

            $search = "WHERE orders.client_id IN (" . implode(',', $ph) . ") AND $defaultConditionEffective $orderTypeFilter";

            $sql = "\n              SELECT COUNT(*) AS c\n              FROM orders\n              INNER JOIN clients ON clients.client_id = orders.client_id\n              $search\n            ";
            $countStmt = $conn->prepare($sql);
            $countStmt->execute(array_merge($phParams, $svcParams ?? [], $mainDateParams ?? []));
            $count = (int)$countStmt->fetchColumn();

            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where;
            break;
        }

        case 'order_url': {
            // User input as-is
            $raw = trim($search_word);

            // probes logging removed

            // Common normalizations:
            // - percent-encoded variant
            // - strip protocol (http/https)
            // - strip leading www.
            $enc       = rawurlencode($raw);
            $dec       = urldecode($raw);
            $noProto   = preg_replace('#^https?://#i', '', $raw);
            $noWWW     = preg_replace('#^www\.#i', '', $noProto);

            // Build search using INSTR() (safer/faster than LIKE with ESCAPE)
            // We OR several normalized probes to be forgiving
            $search = "WHERE (
                INSTR(orders.order_url, :q_raw) > 0
                OR INSTR(orders.order_url, :q_enc) > 0
                OR INSTR(orders.order_url, :q_dec) > 0
                OR INSTR(orders.order_url, :q_noproto) > 0
                OR INSTR(REPLACE(REPLACE(orders.order_url,'http://',''),'https://',''), :q_nowww) > 0
            ) AND $defaultConditionEffective $orderTypeFilter";

            $phParams = [
                ':q_raw'      => $raw,
                ':q_enc'      => $enc,
                ':q_dec'      => $dec,
                ':q_noproto'  => $noProto,
                ':q_nowww'    => $noWWW,
            ];

            // COUNT — do NOT pass date params here so searches span all dates
            $count = $conn->prepare("\n                SELECT COUNT(*) AS c\n                FROM orders\n                INNER JOIN clients ON clients.client_id = orders.client_id\n                $search\n            ");
            // Intentionally avoid merging $mainDateParams into COUNT execution to prevent date filtering
            $count->execute(array_merge($phParams, $svcParams ?? []));
            $count = (int)$count->fetchColumn();

            // Make the placeholders available to final SELECT
            // (the final merge already includes $phParams if set)
            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where;
            break;
        }

        case 'service_id': {
            if (!ctype_digit($search_word)) { $forceEmpty(); break; }
            $search = "WHERE orders.service_id = :sid AND $defaultConditionEffective $orderTypeFilter";
            $searchParams[':sid'] = (int)$search_word;  // NEW

            $count = $conn->prepare("\n                SELECT COUNT(*) AS c\n                FROM orders\n                INNER JOIN clients ON clients.client_id = orders.client_id\n                $search\n            ");
            $count->execute(array_merge($searchParams, $svcParams ?? [], $mainDateParams ?? [])); // use $searchParams
            $count = (int)$count->fetchColumn();

            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where;
            break;
        }

        case 'provider': {
            // Find provider ids by exact provider name (service_api.api_name)
            $pst = $conn->prepare("SELECT id FROM service_api WHERE api_name = :n");
            $pst->execute([':n' => $search_word]);
            $apiRows = $pst->fetchAll(PDO::FETCH_ASSOC);

            if (!$apiRows) {
                $forceEmpty(); 
                $count = 0; 
                $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where; 
                break;
            }

            $apiIds = array_values(array_unique(array_map('intval', array_column($apiRows, 'id'))));

            // Build named placeholders for IN(...)
            $ph = [];
            $phParamsProvider = [];
            foreach ($apiIds as $i => $val) {
                $k = ":aid_$i";
                $ph[] = $k;
                $phParamsProvider[$k] = $val;
            }

            // IMPORTANT: filter by the service's provider (services.service_api),
            // not orders.order_api; this guarantees no "empty provider" rows.
            $search = "WHERE services.service_api IN (" . implode(',', $ph) . ")
               AND services.service_api <> 0
               AND $defaultConditionEffective $orderTypeFilter";

            // COUNT must join services to use services.service_api in WHERE
            $sql = "\n        SELECT COUNT(*) AS c\n        FROM orders\n        INNER JOIN clients  ON clients.client_id   = orders.client_id\n        INNER JOIN services ON services.service_id = orders.service_id\n        $search\n    ";
            $countStmt = $conn->prepare($sql);
            $countStmt->execute(array_merge($phParamsProvider, $svcParams ?? [], $mainDateParams ?? []));
            $count = (int)$countStmt->fetchColumn();

            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where;
            // Keep $phParamsProvider for the final SELECT param merge
            break;
        }

        case 'ip_address': {
            // exact IP -> clients.login_ip match -> client_id(s) -> filter orders
            $cst = $conn->prepare("SELECT client_id FROM clients WHERE login_ip = :ip");
            $cst->execute([':ip' => $search_word]);
            $crows = $cst->fetchAll(PDO::FETCH_ASSOC);

            if (!$crows) { $forceEmpty(); $count = 0; $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where; break; }

            $cids = array_values(array_unique(array_map('intval', array_column($crows, 'client_id'))));

            // build named placeholders
            $ph = [];
            $phParams = [];
            foreach ($cids as $i => $val) {
                $k = ":clid_$i";
                $ph[] = $k;
                $phParams[$k] = $val;
            }

            $search = "WHERE orders.client_id IN (" . implode(',', $ph) . ") AND $defaultConditionEffective $orderTypeFilter";

            $sql = "\n              SELECT COUNT(*) AS c\n              FROM orders\n              INNER JOIN clients ON clients.client_id = orders.client_id\n              $search\n            ";
            $countStmt = $conn->prepare($sql);
            $countStmt->execute(array_merge($phParams, $svcParams ?? [], $mainDateParams ?? []));
            $count = (int)$countStmt->fetchColumn();
            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . $search_where;
            break;
        }

        default: {
            $forceEmpty();
            $count = 0;
            $search_link = '?search=' . urlencode($search_word) . '&search_type=' . urlencode($search_where);
            break;
        }
    }

} elseif( isset($_GET["subscription"]) ) {
    $subs_id = $_GET["subscription"];
    $search = "WHERE orders.subscriptions_id='$subs_id' AND " . $defaultConditionEffective . " " . $orderTypeFilter;
    $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search ");
    $count->execute(array_merge($svcParams ?? [], $mainDateParams ?? []));
    $count = (int)$count->fetchColumn();
    $search_link = "?subscription=" . $_GET["subscription"];
} elseif( isset($_GET["dripfeed"]) ) {
    $drip_id = $_GET["dripfeed"];
    $search = "WHERE orders.dripfeed_id='$drip_id' AND " . $defaultConditionEffective . " " . $orderTypeFilter;
    $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders INNER JOIN clients ON clients.client_id = orders.client_id $search ");
    $count->execute(array_merge($svcParams ?? [], $mainDateParams ?? []));
    $count = (int)$count->fetchColumn();
    $search_link = "?dripfeed=" . $_GET["dripfeed"];
} elseif( $status != "all" ) {
    if( isset($_GET["mode"]) && $_GET["mode"] == "manuel" ) {
        // Only manual orders: both order_api and api_serviceid equal to 0.
        $search_add  = " AND orders.order_api=0 AND orders.api_serviceid=0";
        $search_link = "?mode=" . $_GET["mode"];
    } elseif( isset($_GET["mode"]) && $_GET["mode"] == "auto" ) {
        // Only automatic orders: both order_api and api_serviceid non‑zero.
        $search_add  = " AND orders.order_api!=0 AND orders.api_serviceid!=0";
        $search_link = "?mode=" . $_GET["mode"];
    } elseif (!empty($selectedServices)) {
        list($svcSql, $svcParams) = buildInClause($conn, $selectedServices, 'sid');
        $search_add  = " " . $svcSql;
        $pairs = array_map(function($v){ return 'service_id[]='.(int)$v; }, $selectedServices);
        $search_link = '?' . implode('&', $pairs);
    } else {
        $search_add = "";
        $svcParams = [];
    }
    if( $status == "fail" ) {
        // Only orders whose order_error contains 'fail' but not 'error'
        $search_add .= ' AND orders.order_error LIKE "%fail%" AND orders.order_error NOT LIKE "%error%" ';
        $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add ");
        $count->execute(array_merge($svcParams ?? [], $mainDateParams ?? []));
        $count = (int)$count->fetchColumn();
        $search = "WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add ";
    } elseif( $status == "error" ) {
        // Orders whose order_error contains 'error'
        $search_add .= ' AND orders.order_error LIKE "%error%" ';
        $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add ");
        $count->execute(array_merge($svcParams ?? [], $mainDateParams ?? []));
        $count = (int)$count->fetchColumn();
        $search = "WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add ";
    } elseif( $status == "cronpending" ) {
        $search_add .= ' AND orders.order_error="-" ';
        $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE order_detail=:detail AND $defaultConditionEffective " . $orderTypeFilter . " $search_add ");
        $count->execute(array_merge(["detail" => "cronpending"], $svcParams ?? [], $mainDateParams ?? []));
        $count = (int)$count->fetchColumn();
        $search = "WHERE $defaultConditionEffective " . $orderTypeFilter . " AND order_detail='cronpending' $search_add ";
    } elseif( $status == "awaiting" ) {
        // Treat 'awaiting' as queued orders (order_detail = 'cronpending')
        $search_add .= ' AND orders.order_error="-" ';
        $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE order_detail=:detail AND $defaultConditionEffective " . $orderTypeFilter . " $search_add ");
        $count->execute(array_merge(["detail" => "cronpending"], $svcParams ?? [], $mainDateParams ?? []));
        $count = (int)$count->fetchColumn();
        $search = "WHERE $defaultConditionEffective " . $orderTypeFilter . " AND order_detail='cronpending' $search_add ";
    } else {
        $search_add .= ' AND orders.order_error="-" ';
        $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE order_detail!=:detail AND order_status=:status AND $defaultConditionEffective " . $orderTypeFilter . " $search_add ");
        $count->execute(array_merge(["status" => $status, "detail" => "cronpending"], $svcParams ?? [], $mainDateParams ?? []));
        $count = (int)$count->fetchColumn();
        $search = "WHERE orders.order_status='" . $status . "' AND $defaultConditionEffective " . $orderTypeFilter . " AND orders.order_detail!='cronpending' $search_add ";
    }
} elseif( $status == "all" ) {
    if( isset($_GET["mode"]) && $_GET["mode"] == "manuel" ) {
        $search_add  = " AND orders.order_api=0 AND orders.api_serviceid=0";
        $search_link = "?mode=" . $_GET["mode"];
    } elseif( isset($_GET["mode"]) && $_GET["mode"] == "auto" ) {
        $search_add  = " AND orders.order_api!=0 AND orders.api_serviceid!=0";
        $search_link = "?mode=" . $_GET["mode"];
    } elseif (!empty($selectedServices)) {
        list($svcSql, $svcParams) = buildInClause($conn, $selectedServices, 'sid');
        $search_add  = " " . $svcSql;
        $pairs = array_map(function($v){ return 'service_id[]='.(int)$v; }, $selectedServices);
        $search_link = '?' . implode('&', $pairs);
    } else {
        $search_add = "";
    }
    $svcParams = $svcParams ?? [];
    $count = $conn->prepare("SELECT COUNT(*) AS c FROM orders WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add ");
    $count->execute(array_merge($svcParams, $mainDateParams ?? []));
    $count = (int)$count->fetchColumn();
   // Example: building the full WHERE clause for your query
$search = "WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add";
}




// Preserve all current GET filters for pagination links
$qsForPager = $_GET;
if (isset($qsForPager['page'])) { unset($qsForPager['page']); }
$search_link = '';
if (!empty($qsForPager)) {
    $search_link = '?' . http_build_query($qsForPager);
}

$to = 100;
$pageCount = ceil($count / $to);
if( $page > $pageCount ) { $page = 1; }
$where = ($page * $to) - $to;
$paginationArr = ["count" => $pageCount, "current" => $page, "next" => $page + 1, "previous" => $page - 1];



// Then later in your query:
$finalSQL = "SELECT \n    orders.*, \n    clients.*, \n    services.*, \n    service_api.api_name, \n    " . effectiveStatusCaseSql() . " AS effective_status \n  FROM orders \n  INNER JOIN clients ON clients.client_id = orders.client_id \n  LEFT JOIN services ON services.service_id = orders.service_id \n  LEFT JOIN service_api ON service_api.id = services.service_api \n  $search \n  ORDER BY orders.order_id DESC \n  LIMIT $where, $to";

// Debug logs to inspect the generated WHERE and final SQL - COMMENTED OUT TO REDUCE LOG NOISE
// error_log("ADMIN_ORDERS: status=" . $status . " search_add=" . $search_add . " search=" . $search);
// error_log("ADMIN_ORDERS SQL: " . $finalSQL);

// Enable exceptions for PDO while testing to surface binding errors quickly
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$orders = $conn->prepare($finalSQL);
$params = array_merge($svcParams ?? [], $mainDateParams ?? []);

// If search is active, strip date params so searches span all dates
if ($isSearchActive) {
    if (isset($params[':startDate'])) unset($params[':startDate']);
    if (isset($params[':endDate'])) unset($params[':endDate']);
}

// If the search built named placeholders (e.g. username/provider/ip searches)
// they will populate $phParams — ensure those are passed to the main orders query.
if (isset($phParams) && is_array($phParams)) {
    $params = array_merge($params, $phParams);
}

// If provider branch populated $phParamsProvider, merge it too
if (isset($phParamsProvider) && is_array($phParamsProvider)) {
    $params = array_merge($params, $phParamsProvider);
}

// NEW: include :oid/:aid/:sid etc.
$params = array_merge($params, $searchParams);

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
// Counters respecting current filters
$baseWhere = "WHERE $defaultConditionEffective " . $orderTypeFilter . " $search_add";
$counterParams = array_merge($svcParams ?? [], $mainDateParams ?? []);

$doCount = function($sql) use ($conn, $counterParams) {
    $st = $conn->prepare($sql);
    $st->execute($counterParams);
    return (int)$st->fetchColumn();
};

// Fail: has 'fail' but not 'error'
$failCount = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_error LIKE '%fail%' AND orders.order_error NOT LIKE '%error%'");

// Error: has 'error'
$errorCount = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_error LIKE '%error%'");

// Cron pending (respect filters)
$cronpendingcount = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_detail='cronpending'");

// Status counts
$inprogresscount = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_status='inprogress'");
$completedcount  = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_status='completed'");
$partialcount    = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_status='partial'");
$pendingcount    = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_status='pending'");
$processingcount = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_status='processing'");
$canceledcount   = $doCount("SELECT COUNT(*) FROM orders $baseWhere AND orders.order_status='canceled'");

function orderStatu($statu, $error, $cron) {
    if( $cron == "cronpending" ):
        $statu = "Cron pending";
    elseif( $error != "-" ):
        // Determine specific error type
        if (stripos($error, 'error') !== false) {
            $statu = "Error";
        } elseif (stripos($error, 'fail') !== false) {
            $statu = "Fail";
        } else {
            $statu = "Fail"; // default for other error texts
        }
    else:
        switch ($statu) {
            case 'pending':
                $statu = "Pending";
                break;
            case 'awaiting':
                $statu = "Awaiting";
                break;
            case 'inprogress':
                $statu = "In progress";
                break;
            case 'completed':
                $statu = "Completed";
                break;
            case 'partial':
                $statu = "Partial";
                break;
            case 'canceled':
                $statu = "Canceled";
                break;
            case 'processing':
                $statu = "Processing";
                break;
        }
    endif;
    return $statu;
}

// Handle POST requests
if( $_POST ):

    // AJAX bulk status update
    if( route(2) == "bulk_status" ):
        $ids = $_POST['ids'] ?? [];
        $status = $_POST['status'] ?? 'pending';
        if( !empty($ids) ){
            $ids = array_map('intval', $ids);
            $placeholders = implode(',', $ids);
            $update = $conn->prepare("UPDATE orders SET order_status=:status WHERE order_id IN ($placeholders)");
            $params = [':status' => $status];
            $update->execute($params);
        }
        echo json_encode(['success' => true]);
        exit();
    endif;

    // AJAX bulk cancel & refund
    if( route(2) == "bulk_cancel" ):
        $ids = $_POST['ids'] ?? [];
        if( !empty($ids) ){
            foreach ($ids as $id) {
                $id = (int)$id;
                $order = $conn->prepare("SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id ");
                $order->execute(array("id" => $id));
                $order = $order->fetch(PDO::FETCH_ASSOC);
                if (!$order) continue;
                $balance = $order["balance"] + $order["order_charge"];
                $spent = $order["spent"] - $order["order_charge"];
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains WHERE order_id=:id ");
                $update = $update->execute(array("api_charge" => 0, "order_profit" => 0, "status" => "canceled", "price" => 0, "quantity" => 0, "remains" => $order["order_quantity"], "error" => "-", "id" => $id));
                $update2 = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:id ");
                $update2 = $update2->execute(array("id" => $order["client_id"], "balance" => $balance, "spent" => $spent));
                if( $update && $update2 ):
                    $conn->commit();
                else:
                    $conn->rollBack();
                endif;
            }
        }
        echo json_encode(['success' => true]);
        exit();
    endif;

    // AJAX bulk resend for orders with error/fail status
    if (route(2) == "bulk_resend"):
        $ids = $_POST['ids'] ?? [];
        $resend_ok = 0;
        $resend_fail = 0;

        if (!empty($ids)) {
            foreach ($ids as $id) {
                $id = (int)$id;

                $order = $conn->prepare("SELECT * FROM orders 
                    INNER JOIN services ON services.service_id = orders.service_id 
                    INNER JOIN service_api ON services.service_api = service_api.id 
                    WHERE orders.order_id=:id AND services.service_api != 0");
                $order->execute(['id' => $id]);
                $order = $order->fetch(PDO::FETCH_ASSOC);

                if (!$order) {
                    $resend_fail++;
                    continue;
                }

                $status_check_stmt = $conn->prepare("SELECT " . effectiveStatusCaseSql() . " AS effective_status FROM orders WHERE order_id = :id");
                $status_check_stmt->execute(['id' => $id]);
                $current_status_row = $status_check_stmt->fetch(PDO::FETCH_ASSOC);
                $current_status = $current_status_row ? $current_status_row['effective_status'] : 'unknown';

                if (!in_array($current_status, ['error', 'fail']) || $order['order_status'] === 'canceled') {
                    continue; // Skip if not in error/fail state or if it's canceled
                }

                $get_order = null;
                $error = "-";
                $order_id = "";
                $api_charge = 0;
                $currencycharge = 1;

                if ($order["api_type"] == 1) { // SMM Api
                    if (in_array($order["service_package"], [1, 2, 11, 12])) {
                        $get_order = $smmapi->action(['key' => $order["api_key"], 'action' => 'add', 'service' => $order["api_service"], 'link' => $order["order_url"], 'quantity' => $order["order_quantity"]], $order["api_url"]);
                    } elseif ($order["service_package"] == 3) {
                        $arr = json_decode($order["order_extras"], true);
                        $comments = $arr["comments"];
                        $get_order = $smmapi->action(['key' => $order["api_key"], 'action' => 'add', 'service' => $order["api_service"], 'link' => $order["order_url"], 'comments' => $comments], $order["api_url"]);
                    }

                    if (!isset($get_order->order)) {
                        $error = json_encode($get_order);
                    } else {
                        $order_id = $get_order->order;
                        $balance = $smmapi->action(['key' => $order["api_key"], 'action' => 'balance'], $order["api_url"]);
                        $currency = $balance->currency ?? 'USD';
                        if ($currency == "TRY") $currencycharge = $settings["dolar_charge"];
                        if ($currency == "EUR") $currencycharge = $settings["euro_charge"];
                    }
                } elseif ($order["api_type"] == 3) { // F-Api
                    // F-API logic would go here, similar to other resend actions.
                    // Simplified for now. A full implementation would mirror the logic in single resend.
                }

                if ($error == "-") {
                    $update = $conn->prepare("UPDATE orders SET order_status=:status, order_error=:error, api_orderid=:orderid, order_detail=:detail, api_charge=:api_charge, api_currencycharge=:api_currencycharge WHERE order_id=:id");
                    $update->execute([
                        "status" => "pending",
                        "error" => $error,
                        "orderid" => $order_id,
                        "detail" => json_encode($get_order),
                        "api_charge" => $api_charge,
                        "api_currencycharge" => $currencycharge,
                        "id" => $order["order_id"]
                    ]);
                    $resend_ok++;
                } else {
                    $resend_fail++;
                }
            }
        }
        echo json_encode(['success' => true, 'message' => "Resent: $resend_ok, Failed: $resend_fail"]);
        exit();
    endif;

    if( route(2) == "set_orderurl" ):
        $id = route(3);
        $url = $_POST["url"];
        $update = $conn->prepare("UPDATE orders SET order_url=:url, order_api=0, api_serviceid=0 WHERE order_id=:id ");
        $update->execute(array("id" => $id, "url" => $url));
        
        $order = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
        $order->execute(['id' => $id]);
        $order = $order->fetch(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'order_id' => $id, 'new_link' => $url, 'new_mode' => 'Manual', 'new_dropdown_html' => generate_options_dropdown($order)]);
        exit();
    
    elseif( route(2) == "set_startcount" ):
        $id = route(3);
        $start = $_POST["start"];
        $update = $conn->prepare("UPDATE orders SET order_start=:start, order_api=0, api_serviceid=0 WHERE order_id=:id ");
        $update->execute(array("id" => $id, "start" => $start));

        $order = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
        $order->execute(['id' => $id]);
        $order = $order->fetch(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'order_id' => $id, 'new_start_count' => $start, 'new_mode' => 'Manual', 'new_dropdown_html' => generate_options_dropdown($order)]);
        exit();
    
    elseif( route(2) == "set_partial" ):
        $id = route(3);
        $remains = $_POST["remains"];
        $order = $conn->prepare("SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id ");
        $order->execute(array("id" => $id));
        $order = $order->fetch(PDO::FETCH_ASSOC);

        if( empty($remains) || !is_numeric($remains) ):
            $error     = 1;
            $errorText = "Undelivered amount cannot be empty";
            $icon      = "error";
        elseif( $order["order_quantity"] < $remains ):
            $error     = 1;
            $errorText = "Outgoing quantity cannot exceed the order quantity.";
            $icon      = "error";
        else:
            $price   = $order["order_charge"] / $order["order_quantity"];
            $return  = $price * $remains;
            $balance = $order["balance"] + $return;
            $order["order_quantity"] = $order["order_quantity"] - $remains;
            $charge  = $order["order_charge"] - $return;
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE orders SET order_remains=:remains, order_status=:statu, order_charge=:charge, order_quantity=:quantity, order_api=0, api_serviceid=0 WHERE order_id=:id ");
            $update = $update->execute(array("id" => $id, "remains" => $remains, "statu" => "partial", "charge" => $charge, "quantity" => $order["order_quantity"] ));
            $update2 = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:id ");
            $update2 = $update2->execute(array("id" => $order["client_id"], "balance" => $balance, "spent" => $order["spent"] - $return ));
            if( $update && $update2 ):
                $conn->commit();
                $error     = 1;
                $errorText = "Transaction successful";
                $icon      = "success";
                
                $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
                $order_stmt->execute(['id' => $id]);
                $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

                $response = [
                    "t" => "error", "m" => $errorText, "s" => $icon,
                    'success' => true,
                    'order_id' => $id,
                    'new_remains' => $remains,
                    'new_status' => 'Partial',
                    'new_charge' => $charge,
                    'new_quantity' => $updated_order['order_quantity'],
                    'new_mode' => 'Manual',
                    'new_dropdown_html' => generate_options_dropdown($updated_order)
                ];

            else:
                $conn->rollBack();
                $error     = 1;
                $errorText = "Operation failed";
                $icon      = "error";
                $response = ["t" => "error", "m" => $errorText, "s" => $icon, 'success' => false];
            endif;
        endif;
        echo json_encode($response);
        exit();
    
    elseif( route(2) == "multi-action" ):
        $orders = $_POST["order"];
        $action = $_POST["bulkStatus"];
        if( $action == "pending" ):
            foreach ($orders as $id => $value):
                $update = $conn->prepare("UPDATE orders SET order_status=:status WHERE order_id=:id ");
                $update->execute(array("status" => "pending", "id" => $id));
            endforeach;
        elseif( $action == "inprogress" ):
            foreach ($orders as $id => $value):
                $update = $conn->prepare("UPDATE orders SET order_status=:status WHERE order_id=:id ");
                $update->execute(array("status" => "inprogress", "id" => $id));
            endforeach;
        elseif( $action == "completed" ):
            foreach ($orders as $id => $value):
                $update = $conn->prepare("UPDATE orders SET order_status=:status, order_error=:error WHERE order_id=:id ");
                $update->execute(array("status" => "completed", "error" => "-", "id" => $id));
            endforeach;
        elseif( $action == "processing" ):
            foreach ($orders as $id => $value):
                $update = $conn->prepare("UPDATE orders SET order_status=:status WHERE order_id=:id ");
                $update->execute(array("status" => "processing", "id" => $id));
            endforeach;
        elseif( $action == "canceled" ):
            foreach ($orders as $id => $value):
                $order = $conn->prepare("SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id ");
                $order->execute(array("id" => $id));
                $order = $order->fetch(PDO::FETCH_ASSOC);
                $balance = $order["balance"] + $order["order_charge"];
                $spent = $order["spent"] - $order["order_charge"];
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains WHERE order_id=:id ");
                $update = $update->execute(array("api_charge" => 0, "order_profit" => 0, "status" => "canceled", "price" => 0, "quantity" => 0, "remains" => $order["order_quantity"], "error" => "-", "id" => $id));
                $update2 = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:id ");
                $update2 = $update2->execute(array("id" => $order["client_id"], "balance" => $balance, "spent" => $spent));
                if( $update && $update2 ):
                    $conn->commit();
                else:
                    $conn->rollBack();
                endif;
            endforeach;
        elseif( $action == "resend" ):
            foreach ($orders as $id => $value):
                $order = $conn->prepare("SELECT * FROM orders INNER JOIN services ON services.service_id = orders.service_id INNER JOIN service_api ON services.service_api = service_api.id WHERE orders.order_id=:id ");
                $order->execute(array("id" => $id));
                $order = $order->fetch(PDO::FETCH_ASSOC);

                // API order resend logic:
                if( $order["api_type"] == 1 ):
                    if( in_array($order["service_package"], [1,2,11,12]) ):
                        $get_order = $smmapi->action(array(
                            'key'     => $order["api_key"],
                            'action'  => 'add',
                            'service' => $order["api_service"],
                            'link'    => $order["order_url"],
                            'quantity'=> $order["order_quantity"]
                        ), $order["api_url"]);
                        if( !isset($get_order->order) ):
                            $error    = json_encode($get_order);
                            $order_id = "";
                        else:
                            $error    = "-";
                            $order_id = $get_order->order;
                        endif;
                    elseif( $order["service_package"] == 3 ):
                        $arr = json_decode($order["order_extras"], true);
                        $comments = $arr["comments"];
                        $get_order = $smmapi->action(array(
                            'key'     => $order["api_key"],
                            'action'  => 'add',
                            'service' => $order["api_service"],
                            'link'    => $order["order_url"],
                            'comments'=> $comments
                        ), $order["api_url"]);
                        if( !isset($get_order->order) ):
                            $error    = json_encode($get_order);
                            $order_id = "";
                        else:
                            $error    = "-";
                            $order_id = $get_order->order;
                        endif;
                    endif;
                    $orderstatus = $smmapi->action(array('key' => $order["api_key"], 'action' => 'status', 'order' => $order_id), $order["api_url"]);
                    $balance     = $smmapi->action(array('key' => $order["api_key"], 'action' => 'balance'), $order["api_url"]);
                    $api_charge  = $orderstatus->charge;
                    if( !$api_charge ) { $api_charge = 0; }
                    $currency = $balance->currency;
                    if( $currency == "USD" ):
                        $currencycharge = 1;
                    elseif( $currency == "TRY" ):
                        $currencycharge = $settings["dolar_charge"];
                    elseif( $currency == "EUR" ):
                        $currencycharge = $settings["euro_charge"];
                    endif;
                elseif( $order["api_type"] == 3 ):
                    if( in_array($order["service_package"], [1,2]) ):
                        $get_order = $fapi->query(array(
                            'cmd'    => 'orderadd',
                            'token'  => $order["api_key"],
                            'apiurl' => $order["api_url"],
                            'orders' => [[
                                'service' => $order["api_service"],
                                'amount'  => $order["order_quantity"],
                                'data'    => $order["order_url"]
                            ]]
                        ));
                        if( !isset($get_order[0][0]['status']) || $get_order[0][0]['status'] == "error" ):
                            $error    = json_encode($get_order);
                            $order_id = "";
                            $api_charge = "0";
                            $currencycharge = 1;
                        else:
                            $error    = "-";
                            $order_id = $get_order[0][0]["id"];
                            $orderstatus = $fapi->query(array(
                                'cmd'    => 'orderstatus',
                                'token'  => $order["api_key"],
                                'apiurl' => $order["api_url"],
                                'orderid'=> [$order_id]
                            ));
                            $balance = $fapi->query(array(
                                'cmd'    => 'profile',
                                'token'  => $order["api_key"],
                                'apiurl' => $order["api_url"]
                            ));
                            $api_charge = $orderstatus[$order_id]["order"]["price"];
                            $currency = "TRY";
                            $currencycharge = 1;
                        endif;
                    endif;
                endif;
                $update = $conn->prepare("UPDATE orders SET order_api=:api, api_serviceid=:serviceid, order_error=:error, api_orderid=:orderid, order_detail=:detail, api_charge=:api_charge, api_currencycharge=:api_currencycharge, order_profit=:profit WHERE order_id=:id ");
                $update->execute(array(
                    "error"                => $error,
                    "api"                  => $order["id"],
                    "serviceid"            => $order["api_service"],
                    "orderid"              => $order_id,
                    "detail"               => json_encode($get_order),
                    "id"                   => $order["order_id"],
                    "profit"               => $api_charge * $currencycharge,
                    "api_charge"           => $api_charge,
                    "api_currencycharge"   => $currencycharge
                ));
            endforeach;
        endif;
        // Preserve filters: if redirect_url was sent, go back to that exact page
        if (!empty($_POST['redirect_url'])) {
            header("Location: " . $_POST['redirect_url']);
            exit();
        }
        header("Location:" . site_url("admin/orders"));
    endif;
    exit();
endif;

// GET actions for individual orders:
if( route(2) == "order_cancel" ):
    $id = route(3);
    $order = $conn->prepare("SELECT * FROM orders INNER JOIN clients ON clients.client_id = orders.client_id WHERE orders.order_id=:id ");
    $order->execute(array("id" => $id));
    $order = $order->fetch(PDO::FETCH_ASSOC);
    $balance = $order["balance"] + $order["order_charge"];
    $spent = $order["spent"] - $order["order_charge"];
    $conn->beginTransaction();
    $update = $conn->prepare("UPDATE orders SET api_charge=:api_charge, order_profit=:order_profit, order_status=:status, order_error=:error, order_charge=:price, order_quantity=:quantity, order_remains=:remains, order_api=0, api_serviceid=0 WHERE order_id=:id ");
    $update = $update->execute(array("api_charge" => 0, "order_profit" => 0, "status" => "canceled", "price" => 0, "quantity" => 0, "remains" => $order["order_quantity"], "error" => "-", "id" => $id));
    $update2 = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:id ");
    $update2 = $update2->execute(array("id" => $order["client_id"], "balance" => $balance, "spent" => $spent));
    if( $update && $update2 ):
        $conn->commit();
    else:
        $conn->rollBack();
    endif;

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(['id' => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'order_id' => $id, 'new_status' => 'Canceled', 'new_mode' => 'Manual', 'new_dropdown_html' => generate_options_dropdown($updated_order)]);
    exit();
elseif( route(2) == "order_complete" ):
    $id = route(3);
    $update = $conn->prepare("UPDATE orders SET order_status=:status, order_error=:error, order_api=0, api_serviceid=0 WHERE order_id=:id ");
    $update->execute(array("status" => "completed", "error" => "-", "id" => $id));
    
    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(['id' => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'order_id' => $id, 'new_status' => 'Completed', 'new_mode' => 'Manual', 'new_dropdown_html' => generate_options_dropdown($updated_order)]);
    exit();
elseif( route(2) == "order_inprogress" ):
    $id = route(3);
    $update = $conn->prepare("UPDATE orders SET order_status=:status, order_api=0, api_serviceid=0 WHERE order_id=:id ");
    $update->execute(array("status" => "inprogress", "id" => $id));

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(['id' => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'order_id' => $id, 'new_status' => 'In progress', 'new_mode' => 'Manual', 'new_dropdown_html' => generate_options_dropdown($updated_order)]);
    exit();
elseif( route(2) == "order_processing" ):
    $id = route(3);
    $update = $conn->prepare("UPDATE orders SET order_status=:status, order_api=0, api_serviceid=0 WHERE order_id=:id ");
    $update->execute(array("status" => "processing", "id" => $id));

    $order_stmt = $conn->prepare("SELECT * FROM orders WHERE order_id=:id");
    $order_stmt->execute(['id' => $id]);
    $updated_order = $order_stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'order_id' => $id, 'new_status' => 'Processing', 'new_mode' => 'Manual', 'new_dropdown_html' => generate_options_dropdown($updated_order)]);
    exit();
elseif( route(2) == "order_resend" ):
    $id = route(3);
    $order = $conn->prepare("SELECT * FROM orders 
        INNER JOIN services ON services.service_id = orders.service_id 
        INNER JOIN service_api ON services.service_api = service_api.id 
        WHERE orders.order_id=:id ");
    $order->execute(array("id" => $id));
    $order = $order->fetch(PDO::FETCH_ASSOC);

    if( $order["api_type"] == 1 ):
        if( in_array($order["service_package"], [1,2,11,12]) ):
            $get_order = $smmapi->action(array(
                'key'     => $order["api_key"],
                'action'  => 'add',
                'service' => $order["api_service"],
                'link'    => $order["order_url"],
                'quantity'=> $order["order_quantity"]
            ), $order["api_url"]);
            if( !isset($get_order->order) ):
                $error    = json_encode($get_order);
                $order_id = "";
            else:
                $error    = "-";
                $order_id = $get_order->order;
            endif;
        elseif( $order["service_package"] == 3 ):
            $arr = json_decode($order["order_extras"], true);
            $comments = $arr["comments"];
            $get_order = $smmapi->action(array(
                'key'     => $order["api_key"],
                'action'  => 'add',
                'service' => $order["api_service"],
                'link'    => $order["order_url"],
                'comments'=> $comments
            ), $order["api_url"]);
            if( !isset($get_order->order) ):
                $error    = json_encode($get_order);
                $order_id = "";
            else:
                $error    = "-";
                $order_id = $get_order->order;
            endif;
        endif;
        $orderstatus = $smmapi->action(array('key' => $order["api_key"], 'action' => 'status', 'order' => $order_id), $order["api_url"]);
        $balance     = $smmapi->action(array('key' => $order["api_key"], 'action' => 'balance'), $order["api_url"]);
        $api_charge  = $orderstatus->charge;
        if( !$api_charge ) { $api_charge = 0; }
        $currency = $balance->currency;
        if( $currency == "USD" ):
            $currencycharge = 1;
        elseif( $currency == "TRY" ):
            $currencycharge = $settings["dolar_charge"];
        elseif( $currency == "EUR" ):
            $currencycharge = $settings["euro_charge"];
        endif;
    elseif( $order["api_type"] == 3 ):
        if( in_array($order["service_package"], [1,2]) ):
            $get_order = $fapi->query(array(
                'cmd'    => 'orderadd',
                'token'  => $order["api_key"],
                'apiurl' => $order["api_url"],
                'orders' => [[
                    'service' => $order["api_service"],
                    'amount'  => $order["order_quantity"],
                    'data'    => $order["order_url"]
                ]]
            ));
            if( !isset($get_order[0][0]['status']) || $get_order[0][0]['status'] == "error" ):
                $error    = json_encode($get_order);
                $order_id = "";
                $api_charge = "0";
                $currencycharge = 1;
            else:
                $error    = "-";
                $order_id = $get_order[0][0]["id"];
                $orderstatus = $fapi->query(array(
                    'cmd'    => 'orderstatus',
                    'token'  => $order["api_key"],
                    'apiurl' => $order["api_url"],
                    'orderid'=> [$order_id]
                ));
                $balance = $fapi->query(array(
                    'cmd'    => 'profile',
                    'token'  => $order["api_key"],
                    'apiurl' => $order["api_url"]
                ));
                $api_charge = $orderstatus[$order_id]["order"]["price"];
                $currency = "TRY";
                $currencycharge = 1;
            endif;
        endif;
    endif;
    $update = $conn->prepare("UPDATE orders SET order_api=:api, api_serviceid=:serviceid, order_error=:error, api_orderid=:orderid, order_detail=:detail, api_charge=:api_charge, api_currencycharge=:api_currencycharge, order_profit=:profit WHERE order_id=:id ");
    $update->execute(array(
        "error"              => $error,
        "api"                => $order["id"],
        "serviceid"          => $order["api_service"],
        "orderid"            => $order_id,
        "detail"             => json_encode($get_order),
        "id"                 => $order["order_id"],
        "profit"             => $api_charge * $currencycharge,
        "api_charge"         => $api_charge,
        "api_currencycharge" => $currencycharge
    ));

    echo json_encode(['success' => true, 'order_id' => $order["order_id"]]);
    exit();
endif;
// Safe defaults for flash variables used in the view
$success     = $success     ?? 0;
$error       = $error       ?? 0;
$successText = $successText ?? '';
$errorText   = $errorText   ?? '';

function generate_options_dropdown($order) {
    $dropdown_html = '<ul class="dropdown-menu">';

    if ($order["order_error"] != "-" && $order["service_api"] != 0) {
        $dropdown_html .= '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_errors" data-id="' . $order["order_id"] . '">Error:</a></li>';
        $dropdown_html .= '<li><a href="' . site_url("admin/orders/order_resend/" . $order["order_id"]) . '">Resend</a></li>';
    }

    if ($order["order_error"] == "-" && $order["service_api"] != 0) {
        $dropdown_html .= '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_details" data-id="' . $order["order_id"] . '">Detail</a></li>';
    }

    if ($order["service_api"] == 0 || $order["order_error"] != "-") {
        $dropdown_html .= '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_orderurl" data-id="' . $order["order_id"] . '">Edit Link</a></li>';
    }

    $dropdown_html .= '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_startcount" data-id="' . $order["order_id"] . '">Set Start Count</a></li>';

    if ($order["order_status"] == "partial") {
        $dropdown_html .= '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_partial" data-id="' . $order["order_id"] . '">Update remains</a></li>';
    }

    if ($order["order_status"] != "canceled" && $order["order_status"] != "partial") {
        $dropdown_html .= '<li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="order_partial" data-id="' . $order["order_id"] . '">Set Partial</a></li>';
    }

    if ($order["order_status"] != "canceled" && $order["order_status"] != "partial" && $order["order_status"] != "completed") {
        $dropdown_html .= '<li class="dropdown dropdown-submenu">';
        $dropdown_html .= '<a class="dropdown_menu">Change Order Status</a>';
        $dropdown_html .= '<ul class="dropdown-menu submenu_drop">';
        if ($order["order_status"] == "pending" || $order["order_status"] == "processing") {
            $dropdown_html .= '<li><a href="#" class="ajax-action" data-action-url="' . site_url("admin/orders/order_inprogress/" . $order["order_id"]) . '">In progress</a></li>';
        }
        if ($order["order_status"] == "pending" || $order["order_status"] == "inprogress" || $order["order_status"] == "fail") {
            $dropdown_html .= '<li><a href="#" class="ajax-action" data-action-url="' . site_url("admin/orders/order_processing/" . $order["order_id"]) . '">Processing</a></li>';
        }
        if ($order["order_status"] == "pending" || $order["order_status"] == "inprogress" || $order["order_status"] == "processing" || $order["order_status"] == "fail") {
            $dropdown_html .= '<li><a href="#" class="ajax-action" data-action-url="' . site_url("admin/orders/order_complete/" . $order["order_id"]) . '">Completed</a></li>';
        }
        $dropdown_html .= '</ul></li>';
    }

    if ($order["order_status"] == "pending" || $order["order_status"] == "inprogress" || $order["order_status"] == "completed" || $order["order_status"] == "processing" || $order["order_status"] == "partial" || $order["order_status"] == "fail") {
        $dropdown_html .= '<li><a href="#" class="ajax-action" data-action-url="' . site_url("admin/orders/order_cancel/" . $order["order_id"]) . '">Cancel and refund</a></li>';
    }

    $dropdown_html .= '</ul>';
    return $dropdown_html;
}
 
// Include the orders view after handling GET/POST actions so any redirects occur first
require admin_view('orders');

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
