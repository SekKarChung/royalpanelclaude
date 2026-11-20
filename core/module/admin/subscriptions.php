<?php

$titleAdmin = "Subscriptions";

if (
    empty($user["access"]["subscriptions"]) ||
    !$user["access"]["subscriptions"]
):
    header("Location:" . site_url("admin"));
    exit();
endif;

// Initialize variables to prevent undefined variable warnings
$success = false;
$error = false;
$successText = "";
$errorText = "";
$search_word = "";
$search_where = "";
$search_link = "";

// PHP and MySQL zones are already aligned (int/config.php, int/int.php): no extra offset.
$site_timezone_offset = 0;

// Read session flash data AFTER defaults so it can override them
if (isset($_SESSION["admin_flash"]["subscriptions"]) && is_array($_SESSION["admin_flash"]["subscriptions"])):
    $sessData = $_SESSION["admin_flash"]["subscriptions"];
    $success = !empty($sessData["success"]);
    $error = !empty($sessData["error"]);
    $successText = (string) ($sessData["successText"] ?? "");
    $errorText = (string) ($sessData["errorText"] ?? "");
    unset($_SESSION["admin_flash"]["subscriptions"]);
endif;

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_token"];

// Handle POST actions + text diagnostics BEFORE any list query (each branch exits).
require_once PATH . '/core/lib/subscription_actions.php';
if (
    $_SERVER["REQUEST_METHOD"] === "POST" ||
    in_array(route(2), ["diagnostic", "order-check"], true)
):
    require PATH . '/core/lib/admin_subscriptions_actions.php';
endif;

$page = (route(2) !== null && ctype_digit((string) route(2)) && (int) route(2) >= 1 && (int) route(2) <= 1000000) ? (int) route(2) : 1;

$statusList = ["all", "active", "paused", "completed", "canceled", "expired", "limit", "processing"];
$status = (route(3) && in_array(route(3), $statusList, true)) ? route(3) : "all";

$baseWhere = [
    "orders.dripfeed='1'",
    "orders.subscriptions_type='2'",
    "(orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL)",
];
$search_params = [];
$search_link = "";
$searchType = (isset($_GET["search_type"]) && is_string($_GET["search_type"])) ? $_GET["search_type"] : "";
$searchRaw = (isset($_GET["search"]) && is_string($_GET["search"])) ? mb_substr(trim($_GET["search"]), 0, 100) : "";
$likeValue = function ($s) { return "%" . addcslashes($s, "\\%_") . "%"; };

if ($searchRaw !== "" && in_array($searchType, ["username", "subs_username", "order_id", "order_url"], true)):
    $search_where = $searchType;
    $search_word = $searchRaw;
    if ($searchType === "username"):
        $baseWhere[] = "orders.client_id IN (SELECT client_id FROM clients WHERE username LIKE :s_user)";
        $search_params["s_user"] = $likeValue($searchRaw);
    elseif ($searchType === "subs_username"):
        $baseWhere[] = "orders.subscriptions_username LIKE :s_subs";
        $search_params["s_subs"] = $likeValue($searchRaw);
    elseif ($searchType === "order_url"):
        $baseWhere[] = "orders.order_url LIKE :s_url";
        $search_params["s_url"] = $likeValue($searchRaw);
    else: // order_id, comma separated
        $rawIds = preg_split('/\s*,\s*/', $searchRaw, -1, PREG_SPLIT_NO_EMPTY);
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function ($v) { return $v > 0; })));
        $ids = array_slice($ids, 0, 100);
        if ($ids):
            $ph = [];
            foreach ($ids as $i => $v) {
                $ph[] = ":sid" . $i;
                $search_params["sid" . $i] = $v;
            }
            $baseWhere[] = "orders.order_id IN (" . implode(",", $ph) . ")";
        else:
            $baseWhere[] = "1=0";
        endif;
    endif;
    $search_link = "?search=" . rawurlencode($searchRaw) . "&search_type=" . rawurlencode($searchType);
elseif (!empty($_GET["subscription"]) && is_string($_GET["subscription"])):
    $baseWhere[] = "orders.order_id = :subs_id";
    $search_params["subs_id"] = (int) $_GET["subscription"];
    $search_link = "?subscription=" . (int) $_GET["subscription"];
elseif (!empty($_GET["dripfeed"]) && is_string($_GET["dripfeed"])):
    $baseWhere[] = "orders.dripfeed_id = :drip_id";
    $search_params["drip_id"] = (int) $_GET["dripfeed"];
    $search_link = "?dripfeed=" . (int) $_GET["dripfeed"];
endif;

if ($status === "processing"):
    $baseWhere[] = "orders.subscriptions_status='active'";
    $baseWhere[] = "orders.order_detail='cronprocessing'";
elseif ($status !== "all"):
    $baseWhere[] = "orders.subscriptions_status = :status";
    $search_params["status"] = $status;
endif;
$search = "WHERE " . implode(" AND ", $baseWhere) . " ";
$to = 50;
$countStmt = $conn->prepare("SELECT COUNT(*) FROM orders LEFT JOIN clients ON clients.client_id = orders.client_id $search");
$countStmt->execute($search_params);
$count = (int) $countStmt->fetchColumn();
$pageCount = max(1, (int) ceil($count / $to));
if ($page > $pageCount):
    $page = $pageCount;
endif;
$where = ($page - 1) * $to;
$paginationArr = [
    "count" => $pageCount,
    "current" => $page,
    "next" => $page + 1,
    "previous" => $page - 1,
];
$returnTo = "admin/subscriptions/" . $page . "/" . $status . $search_link;

$queryStr = "SELECT orders.*, clients.username, services.service_name, services.service_package, services.api_servicetype
             FROM orders
             LEFT JOIN clients ON clients.client_id = orders.client_id
             LEFT JOIN services ON services.service_id = orders.service_id
             $search ORDER BY orders.order_id DESC LIMIT $where,$to ";
$orders = $conn->prepare($queryStr);
$orders->execute($search_params);
$rawOrders = $orders->fetchAll(PDO::FETCH_ASSOC);
$orders = [];

// Batch fetch all child order counts from subscription_logs ONLY (single source of truth)
if (!empty($rawOrders)) {
    $subIds = array_column($rawOrders, "order_id");
    $placeholders = implode(",", array_fill(0, count($subIds), "?"));

    // Get old/new/delivery breakdown from subscription_logs table (single source of truth)
    $logCounts = [];
    try {
        $stmt = $conn->prepare("
            SELECT
                subscription_id,
                COUNT(*) as total_delivered,
                SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) as count_new,
                SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) as count_old
            FROM subscription_logs
            WHERE subscription_id IN ($placeholders)
            GROUP BY subscription_id
        ");
        $stmt->execute($subIds);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $logCounts[(int) $row["subscription_id"]] = [
                "delivery" => (int) $row["total_delivered"],
                "new" => (int) $row["count_new"],
                "old" => (int) $row["count_old"],
            ];
        }
    } catch (Exception $e) {
        error_log("Subscription log count query failed: " . $e->getMessage());
    }
}

// Process each order with pre-fetched counts
foreach ($rawOrders as $order) {
    $subId = (int) $order["order_id"];
    $logData = $logCounts[$subId] ?? ["delivery" => 0, "new" => 0, "old" => 0];

    // Use subscription_logs as the single source of truth for all counts
    $order["subscriptions_delivery"] = $logData["delivery"];
    $order["count_new"] = $logData["new"];
    $order["count_old"] = $logData["old"];

    $orders[] = $order;
}

if (!function_exists("orderStatu")) {
    function orderStatu($statu)
    {
        $statusMap = [
            "limit" => "Low Balance",
            "active" => "Active",
            "completed" => "Completed",
            "paused" => "Paused",
            "canceled" => "Canceled",
            "processing" => "Processing",
            "expired" => "Expired",
        ];

        return isset($statusMap[$statu]) ? $statusMap[$statu] : ucfirst($statu);
    }
}


require admin_view("subscriptions");
