<?php
// Client-side Completed Orders Page Controller
if ($_SESSION["neira_userlogin"] != 1 || ($user["client_type"] ?? 0) == 1) {
    header("Location:" . site_url("logout"));
    exit();
}

if ((int)($settings["sms_verify"] ?? 0) === 2 && (int)($user["sms_verify"] ?? 0) !== 2) {
    header("Location:" . site_url("verify/sms"));
    exit();
}

if ((int)($settings["mail_verify"] ?? 0) === 2 && (int)($user["mail_verify"] ?? 0) !== 2) {
    header("Location:" . site_url("verify/mail"));
    exit();
}

// Check if completed orders module is enabled
$completedOrdersModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 12 LIMIT 1");
$completedOrdersModuleQuery->execute();
$completedOrdersModule = $completedOrdersModuleQuery->fetch(PDO::FETCH_ASSOC);

if (!$completedOrdersModule || (int)$completedOrdersModule["status"] !== 2) {
    require PATH . '/core/temp/404.php';
    exit();
}

$title = "Completed Orders";

// Pagination
$itemsPerPage = isset($settings["completed_orders_per_page"]) ? max(5, min(100, (int)$settings["completed_orders_per_page"])) : 100;
$page = isset($_GET["page"]) ? max(1, (int)$_GET["page"]) : 1;

// Search
$search = isset($_GET["search"]) ? trim($_GET["search"]) : "";
$searchType = isset($_GET["search_type"]) ? trim($_GET["search_type"]) : "all";

$searchWhere = "";
$searchParams = [];

if ($search !== "") {
    if ($searchType === "service_id") {
        // Search by exact service ID
        $serviceIds = [];
        $parts = preg_split('/[\s,]+/', $search, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($parts as $part) {
            if (ctype_digit($part)) {
                $serviceIds[] = (int)$part;
            }
        }
        if (!empty($serviceIds)) {
            $placeholders = [];
            foreach ($serviceIds as $i => $sid) {
                $key = ":svc_id_{$i}";
                $placeholders[] = $key;
                $searchParams[$key] = $sid;
            }
            $searchWhere = " AND orders.service_id IN (" . implode(", ", $placeholders) . ")";
        } else {
            $searchWhere = " AND 1 = 0";
        }
    } elseif ($searchType === "service_name") {
        // Search by service name (LIKE)
        $searchWhere = " AND services.service_name LIKE :svc_name";
        $searchParams[":svc_name"] = "%" . $search . "%";
    } else {
        // Search all: try service ID first, then service name
        $serviceIds = [];
        $parts = preg_split('/[\s,]+/', $search, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($parts as $part) {
            if (ctype_digit($part)) {
                $serviceIds[] = (int)$part;
            }
        }
        if (!empty($serviceIds)) {
            $placeholders = [];
            foreach ($serviceIds as $i => $sid) {
                $key = ":svc_id_a_{$i}";
                $placeholders[] = $key;
                $searchParams[$key] = $sid;
            }
            $searchWhere = " AND (orders.service_id IN (" . implode(", ", $placeholders) . ") OR services.service_name LIKE :svc_name_all)";
            $searchParams[":svc_name_all"] = "%" . $search . "%";
        } else {
            $searchWhere = " AND services.service_name LIKE :svc_name_all";
            $searchParams[":svc_name_all"] = "%" . $search . "%";
        }
    }
}

// Count total completed orders
$countSql = "SELECT COUNT(*) FROM orders LEFT JOIN services ON services.service_id = orders.service_id WHERE orders.order_status = 'completed'" . $searchWhere;
$countStmt = $conn->prepare($countSql);
$countStmt->execute($searchParams);
$totalOrders = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalOrders / $itemsPerPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $itemsPerPage;

// Fetch completed orders with service details (LEFT JOIN keeps history from deleted services visible)
$ordersSql = "SELECT orders.order_id, orders.service_id, COALESCE(services.service_name, CONCAT('Service #', orders.service_id)) AS service_name, orders.order_quantity, orders.order_status, orders.order_create, orders.order_completed_at FROM orders LEFT JOIN services ON services.service_id = orders.service_id WHERE orders.order_status = 'completed'" . $searchWhere . " ORDER BY orders.order_id DESC LIMIT " . $offset . ", " . $itemsPerPage;
$ordersStmt = $conn->prepare($ordersSql);
$ordersStmt->execute($searchParams);
$orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate completion time for each order
$completedOrdersList = [];
foreach ($orders as $order) {
    $createdTime = $order["order_create"] ? strtotime($order["order_create"]) : 0;
    $completedTime = $order["order_completed_at"] ? strtotime($order["order_completed_at"]) : 0;

    $completionSeconds = 0;
    $completionDisplay = "N/A";
    if ($createdTime > 0 && $completedTime > 0 && $completedTime >= $createdTime) {
        $completionSeconds = $completedTime - $createdTime;
        $hours = floor($completionSeconds / 3600);
        $minutes = floor(($completionSeconds % 3600) / 60);
        $seconds = $completionSeconds % 60;

        if ($hours > 0) {
            $completionDisplay = $hours . "h " . $minutes . "m " . $seconds . "s";
        } elseif ($minutes > 0) {
            $completionDisplay = $minutes . "m " . $seconds . "s";
        } else {
            $completionDisplay = $seconds . "s";
        }
    } elseif ($createdTime > 0 && $completedTime > 0 && $completedTime < $createdTime) {
        $completionDisplay = "N/A";
    }

    $completedOrdersList[] = [
        "order_id" => $order["order_id"],
        "service_id" => $order["service_id"],
        "service_name" => $order["service_name"],
        "order_quantity" => $order["order_quantity"],
        "order_status" => $order["order_status"],
        "order_create" => $order["order_create"],
        "order_completed_at" => $order["order_completed_at"],
        "completion_time" => $completionDisplay,
        "completion_seconds" => $completionSeconds,
    ];
}

// Build pagination
$paginationArr = [
    "count" => $totalPages,
    "current" => $page,
    "next" => ($page < $totalPages) ? $page + 1 : $page,
    "previous" => ($page > 1) ? $page - 1 : 1,
];

$GLOBALS['controllerData'] = [
    "title" => $title,
    "completedOrdersList" => $completedOrdersList,
    "totalOrders" => $totalOrders,
    "pagination" => $paginationArr,
    "itemsPerPage" => $itemsPerPage,
    "search" => $search,
    "searchType" => $searchType,
    "page" => $page,
];
