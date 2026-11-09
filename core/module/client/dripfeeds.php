<?php

$title .= $languageArray["dripfeed.title"];

if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  Header("Location:".site_url('logout'));
  exit;
}

if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
        exit;
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail'));
        exit;
    }
endif;

$status_list = ["all", "active", "completed", "canceled"];
$search_statu = route(1);
if (!route(1)) {
    $route[1] = "all";
}
if (!in_array($search_statu, $status_list)) {
    $route[1] = "all";
}

// Validate page as positive integer
if (route(2) && preg_match('/^[1-9]\d*$/', (string)route(2))) {
    $page = (int)route(2);
} else {
    $page = 1;
}

$c_id = (int)$user["client_id"];
$to   = 25;

// ── Build parameterized WHERE clause ──────────────────────────────────────
$where  = "orders.client_id = :c_id AND orders.dripfeed = :df2 AND orders.subscriptions_type = :stype";
$params = [":c_id" => $c_id, ":df2" => 2, ":stype" => 1];

// Status filter
if (route(1) != "all") {
    $where .= " AND orders.dripfeed_status = :dfstatus";
    $params[":dfstatus"] = route(1);
}

// Search with filter
$searchVal  = isset($_GET["search"]) ? trim($_GET["search"]) : '';
$filter     = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';

if ($searchVal !== '') {
    $searchTerm = urldecode($searchVal);
    $extractIds = function($text) {
        preg_match_all('/\d+/', $text, $m);
        $ids = array_map('intval', $m[0] ?? []);
        return array_filter($ids, function($v) { return $v > 0; });
    };

    if ($filter === 'dripfeed_id') {
        $ids = $extractIds($searchTerm);
        if ($ids) {
            $placeholders = [];
            foreach (array_values($ids) as $i => $id) {
                $key = ":did_{$i}";
                $placeholders[] = $key;
                $params[$key] = (int)$id;
            }
            $where .= " AND orders.order_id IN (" . implode(',', $placeholders) . ")";
        } else {
            $where .= " AND 1=0";
        }
    } elseif ($filter === 'service_id') {
        $ids = $extractIds($searchTerm);
        if ($ids) {
            $placeholders = [];
            foreach (array_values($ids) as $i => $id) {
                $key = ":dsid_{$i}";
                $placeholders[] = $key;
                $params[$key] = (int)$id;
            }
            $where .= " AND orders.service_id IN (" . implode(',', $placeholders) . ")";
        } else {
            $where .= " AND 1=0";
        }
    } elseif ($filter === 'service_name') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $where .= " AND services.service_name LIKE :sn_like ESCAPE '\\\\'";
        $params[":sn_like"] = '%' . $like . '%';
    } elseif ($filter === 'link') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $where .= " AND orders.order_url LIKE :link_like ESCAPE '\\\\'";
        $params[":link_like"] = '%' . $like . '%';
    } else {
        // all
        if (preg_match('/^[\d\s,]+$/', $searchTerm)) {
            $ids = $extractIds($searchTerm);
            if (!empty($ids)) {
                $placeholders = [];
                foreach (array_values($ids) as $i => $id) {
                    $key = ":allid_{$i}";
                    $placeholders[] = $key;
                    $params[$key] = (int)$id;
                }
                $idList = implode(',', $placeholders);
                $where .= " AND orders.order_id IN ($idList)";
            } else {
                $where .= " AND 1=0";
            }
        } else {
            if (strlen($searchTerm) >= 3) {
                $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
                $likeParam = '%' . $like . '%';
                $where .= " AND ( orders.order_url LIKE :all_url ESCAPE '\\\\' OR orders.order_id LIKE :all_oid ESCAPE '\\\\' OR services.service_name LIKE :all_sn ESCAPE '\\\\' )";
                $params[":all_url"] = $likeParam;
                $params[":all_oid"] = $likeParam;
                $params[":all_sn"]  = $likeParam;
            } else {
                $where .= " AND 1=0";
            }
        }
    }
}

// ── COUNT query (includes services JOIN so service_name filters work) ─────
$countSql = "SELECT COUNT(*)
             FROM orders
             LEFT JOIN services ON services.service_id = orders.service_id
             WHERE {$where}";
$countStmt = $conn->prepare($countSql);
$countStmt->execute($params);
$count = (int)$countStmt->fetchColumn();

$pageCount = (int)ceil($count / $to);
if ($pageCount < 1) { $pageCount = 1; }
if ($page > $pageCount) { $page = 1; }
$offset = ($page * $to) - $to;

$paginationArr = ["count" => $pageCount, "current" => $page, "next" => $page + 1, "previous" => $page - 1];

// ── Main query ────────────────────────────────────────────────────────────
$orderSql = "SELECT orders.*,
                    COALESCE(services.service_name, CONCAT('Service #', orders.service_id)) AS service_name,
                    COALESCE(services.service_id, orders.service_id) AS sid
             FROM orders
             LEFT JOIN services ON services.service_id = orders.service_id
             WHERE {$where}
             ORDER BY orders.order_id DESC
             LIMIT :limit OFFSET :offset";

$orderStmt = $conn->prepare($orderSql);
foreach ($params as $key => $value) {
    $orderStmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$orderStmt->bindValue(':limit', (int)$to, PDO::PARAM_INT);
$orderStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$orderStmt->execute();
$orders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);

// ── Build display list ────────────────────────────────────────────────────
$ordersList = [];
foreach ($orders as $order) {
    $o["id"]            = $order["order_id"];
    $o["date"]          = $order["order_create"];
    $o["runs"]          = $order["dripfeed_runs"];
    $o["link"]          = $order["order_url"];
    $o["total_charges"] = rateFormat(
        (float)$order["dripfeed_totalcharges"] * (float)($currency["value"] ?? 1),
    );
    $o["delivery"]      = $order["dripfeed_delivery"];
    $o["total_quantity"] = $order["dripfeed_totalquantity"];
    $o["service"]       = $order["service_name"];
    $o["service_id"]    = $order["sid"];
    $o["quantity"]      = $order["order_quantity"];
    $rawStatus           = $order["dripfeed_status"];
    $o["status"]        = dripfeedstatutoTR($rawStatus);
    $o["status_key"]    = $rawStatus; // raw key for template comparison, not translated
    $o["interval"]       = $order["dripfeed_interval"];
    $ordersList[]        = $o;
}

// Template variables
$status = route(1);
$search = htmlspecialchars($searchVal, ENT_QUOTES, 'UTF-8');
