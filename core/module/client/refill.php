<?php

if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  header("Location:".site_url('logout'));
  exit;
}

if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
        exit;
    }elseif($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail'));
        exit;
    }
endif;

$status_list  = ["all","Pending","Refilling","Completed","Rejected","Error","canceled"];
$search_statu = route(1);
if( !route(1) ) {
    $route[1] = "all";
}
if( !in_array($search_statu,$status_list) ) {
    $route[1] = "all";
}

// Validate page as positive integer
if( route(2) && preg_match('/^[1-9]\d*$/', (string)route(2)) ) {
    $page = (int)route(2);
} else {
    $page = 1;
}

$c_id = (int)$user["client_id"];
$to   = 25;

// ── Build parameterized WHERE clause ──────────────────────────────────────
$where  = "refill_status.client_id = :c_id";
$params = [":c_id" => $c_id];

// Status filter
if( route(1) != "all" ) {
    $where .= " AND refill_status.refill_status = :rstatus";
    $params[":rstatus"] = route(1);
}

// Search with filter
$searchVal  = isset($_GET["search"]) ? trim($_GET["search"]) : '';
$filter     = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';

if( $searchVal !== '' ) {
    $searchTerm = urldecode($searchVal);
    $extractIds = function($text) {
        preg_match_all('/\d+/', $text, $m);
        $ids = array_map('intval', $m[0] ?? []);
        return array_filter($ids, function($v) { return $v > 0; });
    };

    if ($filter === 'refill_id') {
        $ids = $extractIds($searchTerm);
        if ($ids) {
            $placeholders = [];
            foreach (array_values($ids) as $i => $id) {
                $key = ":rid_{$i}";
                $placeholders[] = $key;
                $params[$key] = (int)$id;
            }
            $where .= " AND refill_status.id IN (" . implode(',', $placeholders) . ")";
        } else {
            $where .= " AND 1=0";
        }
    } elseif ($filter === 'order_id') {
        $ids = $extractIds($searchTerm);
        if ($ids) {
            $placeholders = [];
            foreach (array_values($ids) as $i => $id) {
                $key = ":oid_{$i}";
                $placeholders[] = $key;
                $params[$key] = (int)$id;
            }
            $where .= " AND refill_status.order_id IN (" . implode(',', $placeholders) . ")";
        } else {
            $where .= " AND 1=0";
        }
    } elseif ($filter === 'service_id') {
        $ids = $extractIds($searchTerm);
        if ($ids) {
            $placeholders = [];
            foreach (array_values($ids) as $i => $id) {
                $key = ":sid_{$i}";
                $placeholders[] = $key;
                $params[$key] = (int)$id;
            }
            $where .= " AND orders.service_id IN (" . implode(',', $placeholders) . ")";
        } else {
            $where .= " AND 1=0";
        }
    } elseif ($filter === 'service_name') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $where .= " AND COALESCE(services.service_name, refill_status.service_name) LIKE :sn_like ESCAPE '\\\\'";
        $params[":sn_like"] = '%' . $like . '%';
    } elseif ($filter === 'link') {
        $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
        $where .= " AND refill_status.order_url LIKE :link_like ESCAPE '\\\\'";
        $params[":link_like"] = '%' . $like . '%';
    } else {
        // all: broad search
        if (preg_match('/^[\d\s,]+$/', $searchTerm)) {
            $ids = $extractIds($searchTerm);
            if (!empty($ids)) {
                $refillPlaceholders = [];
                $orderPlaceholders = [];
                foreach (array_values($ids) as $i => $id) {
                    $rk = ':all_refill_' . $i;
                    $ok = ':all_order_' . $i;
                    $refillPlaceholders[] = $rk;
                    $orderPlaceholders[] = $ok;
                    $params[$rk] = (int)$id;
                    $params[$ok] = (int)$id;
                }
                $where .= ' AND (refill_status.id IN (' . implode(',', $refillPlaceholders)
                    . ') OR refill_status.order_id IN (' . implode(',', $orderPlaceholders) . '))';
            } else {
                $where .= " AND 1=0";
            }
        } else {
            if (strlen($searchTerm) >= 3) {
                $like = str_replace(["%","_"], ["\\%","\\_"], $searchTerm);
                $likeParam = '%' . $like . '%';
                $where .= " AND ( refill_status.order_url LIKE :all_url ESCAPE '\\\\' OR refill_status.order_id LIKE :all_oid ESCAPE '\\\\' OR COALESCE(services.service_name, refill_status.service_name) LIKE :all_sn ESCAPE '\\\\' )";
                $params[":all_url"] = $likeParam;
                $params[":all_oid"] = $likeParam;
                $params[":all_sn"]  = $likeParam;
            } else {
                $where .= " AND 1=0";
            }
        }
    }
}

// Subscription / dripfeed filters (exact match on integer IDs)
if( !empty($_GET["subscription"]) && preg_match('/^[1-9]\d*$/', (string)$_GET["subscription"]) ) {
    $where .= " AND subscriptions_id = :sub_id";
    $params[":sub_id"] = (int)$_GET["subscription"];
}
if( !empty($_GET["dripfeed"]) && preg_match('/^[1-9]\d*$/', (string)$_GET["dripfeed"]) ) {
    $where .= " AND dripfeed_id = :df_id";
    $params[":df_id"] = (int)$_GET["dripfeed"];
}

// ── COUNT query (uses proper COUNT(*) with same JOINs) ────────────────────
$countSql = "SELECT COUNT(*)
             FROM refill_status
             LEFT JOIN orders ON orders.order_id = refill_status.order_id
             LEFT JOIN services ON services.service_id = orders.service_id
             WHERE {$where}";
$countStmt = $conn->prepare($countSql);
$countStmt->execute($params);
$count = (int)$countStmt->fetchColumn();

$pageCount = (int)ceil($count / $to);
if( $pageCount < 1 ) { $pageCount = 1; }
if( $page > $pageCount ) { $page = 1; }
$offset = ($page * $to) - $to;

$paginationArr = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];

// ── Main query with parameterized LIMIT/OFFSET ────────────────────────────
$orderSql = "SELECT refill_status.*,
                    orders.service_id,
                    orders.order_status,
                    orders.order_remains,
                    COALESCE(services.service_name, refill_status.service_name) AS service_name
             FROM refill_status
             LEFT JOIN orders ON orders.order_id = refill_status.order_id
             LEFT JOIN services ON services.service_id = orders.service_id
             WHERE {$where}
             ORDER BY refill_status.id DESC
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
    $o["id"]           = $order["order_id"];
    $o["date"]         = $order["creation_date"];
    $o["link"]         = $order["order_url"];
    $o["service_id"]   = isset($order["service_id"]) ? $order["service_id"] : null;
    $o["service"]      = $order["service_name"];
    $orderStatus       = $order["order_status"] ?? '';
    $o["status"]       = $languageArray["orders.status." . $orderStatus] ?? ucfirst($orderStatus);
    $o["refill_id"]    = $order["id"];
    $o["refill_status"] = $order["refill_status"];
    $o["show_refill"]  = $order["show_refill"];
    $orderRemains      = $order["order_remains"] ?? '';
    if( $orderStatus === "completed" && isset($orderRemains[0]) && $orderRemains[0] === "-" ) {
        $o["remains"] = "+" . substr($orderRemains, 1);
    } else {
        $o["remains"] = $orderRemains;
    }
    $ordersList[] = $o;
}

// Template variables
$status = route(1);
$search = htmlspecialchars($searchVal, ENT_QUOTES, 'UTF-8');
