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

// Fetch admin timezone offset for date display in template
$site_timezone_offset = 0;
try {
    $tzStmt = $conn->prepare("SELECT site_timezone FROM settings WHERE id = 1 LIMIT 1");
    $tzStmt->execute();
    $tzVal = $tzStmt->fetchColumn();
    if ($tzVal !== null && $tzVal !== false && $tzVal !== '') {
        $site_timezone_offset = (int) $tzVal;
    }
} catch (Exception $e) {
    $site_timezone_offset = 0;
}

// Read session flash data AFTER defaults so it can override them
if (isset($_SESSION["client"]["data"])):
    $sessData = $_SESSION["client"]["data"];
    if (isset($sessData["success"])) {
        $success = $sessData["success"];
    }
    if (isset($sessData["error"])) {
        $error = $sessData["error"];
    }
    if (isset($sessData["successText"])) {
        $successText = $sessData["successText"];
    }
    if (isset($sessData["errorText"])) {
        $errorText = $sessData["errorText"];
    }
    unset($_SESSION["client"]);
endif;

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_token"];

if (route(2) && is_numeric(route(2))):
    $page = route(2);
else:
    $page = 1;
endif;

$statusList = [
    "all",
    "active",
    "paused",
    "completed",
    "canceled",
    "expired",
    "limit",
    "processing",
];
if (route(3) && in_array(route(3), $statusList)):
    $status = route(3);
elseif (!route(3) || !in_array(route(3), $statusList)):
    $status = "all";
endif;

$search_params = [];
if (
    isset($_GET["search_type"]) &&
    $_GET["search_type"] == "username" &&
    isset($_GET["search"]) &&
    trim($_GET["search"])
):
    $search_where = $_GET["search_type"];
    $search_word = trim(urldecode($_GET["search"]));
    $clients = $conn->prepare(
        "SELECT client_id FROM clients WHERE username LIKE :search",
    );
    $clients->execute(["search" => "%$search_word%"]);
    $clients = $clients->fetchAll(PDO::FETCH_ASSOC);
    $ids = [];
    foreach ($clients as $client) {
        $ids[] = $client["client_id"];
    }
    if (count($ids) > 0) {
        $placeholders = implode(",", array_fill(0, count($ids), "?"));
        $search = "WHERE orders.client_id IN ($placeholders) AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
        $search_params = $ids;
    } else {
        $search =
            "WHERE orders.client_id = 0 AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    }
    if ($status !== 'all' && $status !== 'processing') {
        $search .= " AND orders.subscriptions_status = '" . $status . "' ";
    }
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
    $search_link =
        "?search=" .
        urlencode($search_word) .
        "&search_type=" .
        urlencode($search_where);
elseif (
    isset($_GET["search_type"]) &&
    $_GET["search_type"] == "subs_username" &&
    isset($_GET["search"]) &&
    trim($_GET["search"])
):
    $search_where = $_GET["search_type"];
    $search_word = trim(urldecode($_GET["search"]));
    $search =
        "WHERE orders.subscriptions_username LIKE :search AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $search_params = ["search" => "%$search_word%"];
    if ($status !== 'all' && $status !== 'processing') {
        $search .= " AND orders.subscriptions_status = '" . $status . "' ";
    }
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
    $search_link =
        "?search=" .
        urlencode($search_word) .
        "&search_type=" .
        urlencode($search_where);
elseif (
    isset($_GET["search_type"]) &&
    $_GET["search_type"] == "order_id" &&
    isset($_GET["search"]) &&
    trim($_GET["search"])
):
    $search_where = $_GET["search_type"];
    $search_word = trim($_GET["search"]);  // Already decoded by index.php (Task 1)
    // Support comma-separated IDs
    $rawIds = preg_split('/\s*,\s*/', $search_word, -1, PREG_SPLIT_NO_EMPTY);
    $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function($v){ return $v > 0; })));
    if (count($ids) > 0) {
        $placeholders = implode(",", array_fill(0, count($ids), "?"));
        $search = "WHERE orders.order_id IN ($placeholders) AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
        $search_params = $ids;
    } else {
        $search = "WHERE 1=0 AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
        $search_params = [];
    }
    if ($status !== 'all' && $status !== 'processing') {
        $search .= " AND orders.subscriptions_status = '" . $status . "' ";
    }
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
    $search_link =
        "?search=" .
        urlencode($search_word) .
        "&search_type=" .
        urlencode($search_where);
elseif (
    isset($_GET["search_type"]) &&
    $_GET["search_type"] == "order_url" &&
    isset($_GET["search"]) &&
    trim($_GET["search"])
):
    $search_where = $_GET["search_type"];
    $search_word = trim(urldecode($_GET["search"]));
    $search =
        "WHERE orders.order_url LIKE :search AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $search_params = ["search" => "%$search_word%"];
    if ($status !== 'all' && $status !== 'processing') {
        $search .= " AND orders.subscriptions_status = '" . $status . "' ";
    }
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
    $search_link =
        "?search=" .
        urlencode($search_word) .
        "&search_type=" .
        urlencode($search_where);
elseif (isset($_GET["subscription"]) && $_GET["subscription"]):
    $subs_id = intval($_GET["subscription"]);
    $search =
        "WHERE orders.order_id = :subs_id AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $search_params = ["subs_id" => $subs_id];
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
    $search_link = "?subscription=" . urlencode($_GET["subscription"]);
elseif (isset($_GET["dripfeed"]) && $_GET["dripfeed"]):
    $drip_id = intval($_GET["dripfeed"]);
    $search =
        "WHERE orders.dripfeed_id = :drip_id AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $search_params = ["drip_id" => $drip_id];
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
    $search_link = "?dripfeed=" . urlencode($_GET["dripfeed"]);
elseif ($status == "processing"):
    // Processing tab: orders currently being processed by api_subscriptions.php
    // These have order_detail='cronprocessing' (claim marker) AND status='active'
    $search =
        "WHERE orders.subscriptions_status='active' AND orders.order_detail='cronprocessing' AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute();
    $count = $count->fetchColumn();
elseif ($status != "all"):
    $search =
        "WHERE orders.subscriptions_status=:status AND orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $search_params = ["status" => $status];
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute($search_params);
    $count = $count->fetchColumn();
elseif ($status == "all"):
    $search = "WHERE orders.dripfeed='1' AND orders.subscriptions_type='2' AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL) ";
    $count = $conn->prepare("SELECT COUNT(order_id) FROM orders $search");
    $count->execute();
    $count = $count->fetchColumn();
endif;
$to = 50;
$pageCount = ceil($count / $to);
if ($page > $pageCount):
    $page = 1;
endif;
$where = $page * $to - $to;
$paginationArr = [
    "count" => $pageCount,
    "current" => $page,
    "next" => $page + 1,
    "previous" => $page - 1,
];

// Build and execute the query with proper parameter binding
$queryStr = "SELECT * FROM orders INNER JOIN clients ON clients.client_id=orders.client_id LEFT JOIN services ON services.service_id=orders.service_id $search ORDER BY orders.order_id DESC LIMIT $where,$to ";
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
            "limit" => "Timed Package",
            "active" => "Active",
            "completed" => "Completed",
            "paused" => "Stopped",
            "canceled" => "Canceled",
            "processing" => "Processing",
            "expired" => "Expired",
        ];

        return isset($statusMap[$statu]) ? $statusMap[$statu] : ucfirst($statu);
    }
}

// Handle individual and batch subscription status changes
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token. Please try again.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
    if (
        route(2) === "multi-action" &&
        isset($_POST["bulkStatus"]) &&
        isset($_POST["order"]) &&
        is_array($_POST["order"])
    ) {
        $bulkStatus = $_POST["bulkStatus"];
        $validStatuses = [
            "active",
            "paused",
            "completed",
            "canceled",
            "expired",
        ];

        // Validate bulkStatus against whitelist to prevent arbitrary updates
        if (!in_array($bulkStatus, $validStatuses, true)) {
            $_SESSION["client"]["data"] = [
                "error" => true,
                "errorText" => "Invalid status value for bulk operation.",
            ];
            header("Location:" . site_url("admin/subscriptions"));
            exit();
        }

        $updatedCount = 0;
        foreach ($_POST["order"] as $id => $value) {
            if ($value == 1) {
                // Only process checked items
                $id = intval($id); // Ensure numeric
                if ($id > 0) {
                    $update = $conn->prepare(
                        "UPDATE orders SET subscriptions_status=:status WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL) AND subscriptions_status!=:not",
                    );
                    $result = $update->execute([
                        "status" => $bulkStatus,
                        "id" => $id,
                        "not" => "limit",
                    ]);
                    if ($result) {
                        $updatedCount++;
                    }
                }
            }
        }

        $_SESSION["client"]["data"] = [
            "success" => true,
            "successText" =>
                "Successfully updated {$updatedCount} subscription(s) to '" .
                orderStatu($bulkStatus) .
                "' status.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
}

if (route(2) == "subscriptions_pause"):
    if (
        $_SERVER["REQUEST_METHOD"] !== "POST" ||
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
    $id = intval(route(3));
    try {
        $update = $conn->prepare(
            "UPDATE orders SET subscriptions_status=:status WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL) AND subscriptions_status!=:not",
        );
        $update->execute(["status" => "paused", "id" => $id, "not" => "limit"]);

        // Best-effort: attempt to pause the upstream provider subscription
        $providerMsg = "";
        try {
            $cancelStmt = $conn->prepare("
                SELECT o.api_orderid, sa.api_url, sa.api_key
                FROM orders o
                JOIN services s ON s.service_id = o.service_id
                JOIN service_api sa ON sa.id = s.service_api
                WHERE o.order_id = :id
                  AND o.subscriptions_type = '2'
                  AND o.api_orderid IS NOT NULL
                  AND o.api_orderid != 0
                  AND o.api_orderid != ''
                  AND s.api_servicetype = 'Subscription reselling'
            ");
            $cancelStmt->execute(["id" => $id]);
            $provider = $cancelStmt->fetch(PDO::FETCH_ASSOC);
            if ($provider && !empty($provider["api_url"]) && !empty($provider["api_key"])) {
                $ch = curl_init($provider["api_url"]);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => http_build_query([
                        "key" => $provider["api_key"],
                        "action" => "pause",
                        "order" => $provider["api_orderid"],
                    ]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 15,
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                ]);
                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $providerMsg = ($httpCode >= 200 && $httpCode < 300)
                    ? " Provider subscription paused."
                    : " Note: Provider pause may have failed (HTTP {$httpCode}).";
            }
        } catch (Exception $providerEx) {
            error_log("Provider pause failed for order #{$id}: " . $providerEx->getMessage());
        }

        $_SESSION["client"]["data"] = [
            "success" => true,
            "successText" => "Subscription #" . $id . " paused." . $providerMsg,
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    } catch (Exception $e) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Failed to pause subscription",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
elseif (route(2) == "subscriptions_complete"):
    if (
        $_SERVER["REQUEST_METHOD"] !== "POST" ||
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
    $id = intval(route(3));
    try {
        $update = $conn->prepare(
            "UPDATE orders SET subscriptions_status=:status WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL) AND subscriptions_status!=:not",
        );
        $update->execute([
            "status" => "completed",
            "id" => $id,
            "not" => "limit",
        ]);
        $_SESSION["client"]["data"] = [
            "success" => true,
            "successText" => "Subscription #" . $id . " completed.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    } catch (Exception $e) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Failed to complete subscription",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
elseif (route(2) == "subscriptions_active"):
    if (
        $_SERVER["REQUEST_METHOD"] !== "POST" ||
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
    $id = intval(route(3));
    try {
        $update = $conn->prepare(
            "UPDATE orders SET subscriptions_status=:status WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL) AND subscriptions_status!=:not",
        );
        $update->execute(["status" => "active", "id" => $id, "not" => "limit"]);
        $_SESSION["client"]["data"] = [
            "success" => true,
            "successText" => "Subscription #" . $id . " activated.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    } catch (Exception $e) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Failed to activate subscription",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
elseif (route(2) == "subscriptions_canceled"):
    if (
        $_SERVER["REQUEST_METHOD"] !== "POST" ||
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
    $id = intval(route(3));
    try {
        $update = $conn->prepare(
            "UPDATE orders SET subscriptions_status=:status WHERE order_id=:id AND subscriptions_type='2' AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL) AND subscriptions_status!=:not",
        );
        $update->execute([
            "status" => "canceled",
            "id" => $id,
            "not" => "limit",
        ]);

        // Best-effort: attempt to cancel the upstream provider subscription
        $providerMsg = "";
        try {
            $cancelStmt = $conn->prepare("
                SELECT o.api_orderid, sa.api_url, sa.api_key
                FROM orders o
                JOIN services s ON s.service_id = o.service_id
                JOIN service_api sa ON sa.id = s.service_api
                WHERE o.order_id = :id
                  AND o.subscriptions_type = '2'
                  AND o.api_orderid IS NOT NULL
                  AND o.api_orderid != 0
                  AND o.api_orderid != ''
                  AND s.api_servicetype = 'Subscription reselling'
            ");
            $cancelStmt->execute(["id" => $id]);
            $provider = $cancelStmt->fetch(PDO::FETCH_ASSOC);
            if ($provider && !empty($provider["api_url"]) && !empty($provider["api_key"])) {
                $ch = curl_init($provider["api_url"]);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => http_build_query([
                        "key" => $provider["api_key"],
                        "action" => "cancel",
                        "order" => $provider["api_orderid"],
                    ]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 15,
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                ]);
                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $providerMsg = ($httpCode >= 200 && $httpCode < 300)
                    ? " Provider subscription canceled."
                    : " Note: Provider cancel may have failed (HTTP {$httpCode}).";
            }
        } catch (Exception $providerEx) {
            error_log("Provider cancel failed for order #{$id}: " . $providerEx->getMessage());
        }

        $_SESSION["client"]["data"] = [
            "success" => true,
            "successText" => "Subscription #" . $id . " canceled." . $providerMsg,
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    } catch (Exception $e) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Failed to cancel subscription",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
endif;

if (route(2) == "set_expiry" && $_SERVER["REQUEST_METHOD"] === "POST"):
    if (
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token. Please try again.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }
    $id = intval(route(3));
    if ($id > 0):
        $expiry_raw = trim($_POST["expiry"] ?? "");
        $expiry = null;
        if ($expiry_raw !== ""):
            $d = DateTime::createFromFormat("Y-m-d", $expiry_raw);
            if ($d && $d->format("Y-m-d") === $expiry_raw):
                $expiry = $d->format("Y-m-d");
            else:
                // Strict Y-m-d validation only — reject loose dates
                $_SESSION["client"]["data"] = [
                    "error" => true,
                    "errorText" => "Invalid date format. Please use YYYY-MM-DD (e.g. 2026-12-31).",
                ];
                header("Location:" . site_url("admin/subscriptions"));
                exit();
            endif;
        else:
            $expiry = "1970-01-01";
        endif;
        try {
            $update = $conn->prepare(
                "UPDATE orders SET subscriptions_expiry=:expiry WHERE order_id=:id AND subscriptions_type='2'",
            );
            $update->execute(["expiry" => $expiry, "id" => $id]);
            $_SESSION["client"]["data"] = [
                "success" => true,
                "successText" => "Expiry date updated for order #" . $id,
            ];
        } catch (Exception $e) {
            $_SESSION["client"]["data"] = [
                "error" => true,
                "errorText" => "Failed to update expiry date",
            ];
        }
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    endif;
endif;

// --- DIAGNOSTIC ENDPOINT: Check cron job health ---
if (
    route(2) === "diagnostic" &&
    isset($user["access"]["subscriptions"]) &&
    $user["access"]["subscriptions"]
):
    header("Content-Type: text/plain");
    echo "=== Subscription System Diagnostic ===\n\n";

    echo "1. Checking subscription_logs table:\n";
    try {
        $check = $conn->query("SELECT COUNT(*) as cnt FROM subscription_logs");
        $cnt = $check->fetchColumn();
        echo "   subscription_logs rows: " . $cnt . "\n";
    } catch (PDOException $e) {
        echo "   TABLE DOES NOT EXIST: " . $e->getMessage() . "\n";
    }

    echo "\n2. Subscription orders by status:\n";
    $statusQuery = $conn->query("
        SELECT subscriptions_status, COUNT(*) as cnt
        FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)
        GROUP BY subscriptions_status
        ORDER BY cnt DESC
    ");
    while ($row = $statusQuery->fetch(PDO::FETCH_ASSOC)) {
        echo "   {$row["subscriptions_status"]}: {$row["cnt"]}\n";
    }

    echo "\n2b. Subscription orders by api_servicetype:\n";
    $svcTypeQuery = $conn->query("
        SELECT s.api_servicetype, COUNT(*) as cnt
        FROM orders o JOIN services s ON s.service_id = o.service_id
        WHERE o.subscriptions_type = 2
        AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
        GROUP BY s.api_servicetype
    ");
    while ($row = $svcTypeQuery->fetch(PDO::FETCH_ASSOC)) {
        $type = $row["api_servicetype"] ?: "(empty/NULL)";
        echo "   {$type}: {$row["cnt"]}\n";
    }
    echo "\n";

    echo "2c. Last cron activity (from log files):\n";
    $apiSubLog = __DIR__ . '/../client/cron/../../debug_cron_subscriptions.log';
    if (file_exists($apiSubLog)) {
        $lines = file($apiSubLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lastApiLine = '';
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (strpos($lines[$i], '[API_SUBS]') !== false) {
                $lastApiLine = $lines[$i];
                break;
            }
        }
        echo "   api_subscriptions.php: " . ($lastApiLine ?: 'no activity found') . "\n";
    } else {
        echo "   api_subscriptions.php log: file not found at {$apiSubLog}\n";
    }

    $checkSubLog = __DIR__ . '/../client/cron/../../debug_cron_subs_status.log';
    if (file_exists($checkSubLog)) {
        $lines2 = file($checkSubLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lastCheckLine = '';
        for ($i = count($lines2) - 1; $i >= 0; $i--) {
            if (strpos($lines2[$i], 'Script Started') !== false) {
                $lastCheckLine = $lines2[$i];
                break;
            }
        }
        echo "   check_subs_status.php: " . ($lastCheckLine ?: 'no activity found') . "\n";
    } else {
        echo "   check_subs_status.php log: file not found at {$checkSubLog}\n";
    }
    echo "\n";

    echo "\n3. Subscription orders with missing data:\n";
    $missingQuery = $conn->query("
        SELECT COUNT(*) as cnt FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)
          AND (subscriptions_username IS NULL OR subscriptions_username = '')
    ");
    $missing = $missingQuery->fetchColumn();
    echo "   Missing username: {$missing}\n";

    // Check for type=2 but status not set
    $noStatusQuery = $conn->query("
        SELECT COUNT(*) as cnt FROM orders
        WHERE subscriptions_type = 2
          AND (subscriptions_status IS NULL OR subscriptions_status = '')
    ");
    $noStatus = $noStatusQuery->fetchColumn();
    echo "   Missing status: {$noStatus}\n";

    echo "\n4. Services with subscription packages (11-19):\n";
    $svcQuery = $conn->query("
        SELECT service_id, service_name, service_package, service_api, service_price, api_servicetype
        FROM services
        WHERE service_package >= 11 AND service_package <= 19
        ORDER BY service_id
    ");
    while ($row = $svcQuery->fetch(PDO::FETCH_ASSOC)) {
        $apiStatus =
            $row["service_api"] == 0
                ? "LOCAL"
                : "API(" . $row["service_api"] . ")";
        $svcType = $row["api_servicetype"] ?? "N/A";
        echo "   ID {$row["service_id"]}: {$row["service_name"]} (pkg={$row["service_package"]}, {$apiStatus}, type={$svcType}, price={$row["service_price"]})\n";
    }

    echo "\n5. Subscription orders ready for local cron (local_auto_orders.php — non-reselling, any service_api):\n";
    try {
        $readyQuery = $conn->query("
            SELECT COUNT(*) as cnt
            FROM orders o
            JOIN services s ON s.service_id = o.service_id
            WHERE o.subscriptions_type = 2
              AND o.subscriptions_status IN ('active', 'limit')
              AND o.order_error = '-'
              AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
              AND (o.subscriptions_expiry IS NULL OR o.subscriptions_expiry > NOW() OR o.subscriptions_expiry = '1970-01-01')
              AND (o.order_detail IS NULL OR o.order_detail = '' OR o.order_detail NOT IN ('cronpending', 'cronprocessing'))
              AND (s.api_servicetype IS NULL OR s.api_servicetype = '' OR s.api_servicetype = '2' OR s.api_servicetype = 'Default' OR (s.api_servicetype NOT IN ('Subscription reselling', '1')))
              AND o.last_check < (NOW() - INTERVAL 2 MINUTE)
        ");
        $ready = $readyQuery->fetchColumn();
        echo "   Ready for local cron: {$ready}\n";
    } catch (Exception $e) {
        echo "   ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n6. Subscription orders ready for API cron (api_subscriptions.php — 'Subscription reselling' only):\n";
    try {
        $apiReadyQuery = $conn->query("
            SELECT COUNT(*) as cnt
            FROM orders o
            JOIN services s ON s.service_id = o.service_id
            WHERE o.subscriptions_type = 2
              AND o.subscriptions_status IN ('active', 'limit')
              AND s.service_api != 0
              AND s.api_servicetype = 'Subscription reselling'
              AND o.order_error = '-'
              AND o.order_detail = 'cronpending'
              AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
        ");
        $apiReady = $apiReadyQuery->fetchColumn();
        echo "   Ready for API cron: {$apiReady}\n";
    } catch (Exception $e) {
        echo "   ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n7. Stuck orders (API-based, active, no api_orderid, not cronpending):\n";
    try {
        $stuckQuery = $conn->query("
            SELECT o.order_id, o.subscriptions_status, o.order_detail
            FROM orders o
            JOIN services s ON s.service_id = o.service_id
            WHERE o.subscriptions_type = 2
              AND o.subscriptions_status = 'active'
              AND s.service_api != 0
              AND (o.api_orderid = 0 OR o.api_orderid IS NULL)
              AND o.order_detail != 'cronpending'
              AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
            ORDER BY o.order_id
        ");
        $stuckOrders = $stuckQuery->fetchAll(PDO::FETCH_ASSOC);
        if (empty($stuckOrders)) {
            echo "   None found.\n";
        } else {
            foreach ($stuckOrders as $so) {
                $detail_preview = substr(
                    str_replace("\n", " ", $so["order_detail"]),
                    0,
                    80,
                );
                echo "   Order #{$so["order_id"]}: status={$so["subscriptions_status"]}, detail={$detail_preview}...\n";
            }
        }
    } catch (Exception $e) {
        echo "   ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n=== End Diagnostic ===\n";
    exit();
endif;

// --- SINGLE ORDER CHECK: Debug specific order IDs ---
if (
    route(2) === "order-check" &&
    isset($_GET["ids"]) &&
    isset($user["access"]["subscriptions"]) &&
    $user["access"]["subscriptions"]
):
    header("Content-Type: text/plain");
    $ids = array_map("intval", explode(",", $_GET["ids"]));
    $placeholders = implode(",", array_fill(0, count($ids), "?"));

    echo "=== Order Check for IDs: " . implode(", ", $ids) . " ===\n\n";

    $stmt = $conn->prepare("
        SELECT
            o.order_id, o.client_id, o.service_id, o.order_url,
            o.subscriptions_type, o.subscriptions_status, o.subscriptions_username,
            o.subscriptions_posts, o.subscriptions_old_posts, o.subscriptions_delivery,
            o.subscriptions_min, o.subscriptions_max, o.subscriptions_delay,
            o.order_error, o.order_detail, o.order_extras, o.last_error,
            o.last_check, o.api_orderid, o.order_api, o.api_serviceid,
            o.order_create, o.subscriptions_expiry,
            s.service_name, s.service_package, s.service_api, s.api_servicetype,
            s.api_service
        FROM orders o
        JOIN services s ON s.service_id = o.service_id
        WHERE o.order_id IN ($placeholders)
        ORDER BY o.order_id
    ");
    $stmt->execute($ids);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($orders)) {
        echo "No orders found with the given IDs.\n";
        exit();
    }

    foreach ($orders as $o) {
        echo "--- Order #{$o["order_id"]} ---\n";
        echo "  Service: {$o["service_name"]} (pkg={$o["service_package"]})\n";
        echo "  Service API: {$o["service_api"]} | api_servicetype: '{$o["api_servicetype"]}'\n";
        echo "  Subscriptions: type={$o["subscriptions_type"]} status={$o["subscriptions_status"]}\n";
        echo "  Username: '{$o["subscriptions_username"]}'\n";
        echo "  Posts: new={$o["subscriptions_posts"]} old={$o["subscriptions_old_posts"]} delivered={$o["subscriptions_delivery"]}\n";
        echo "  Min/Max/Delay: {$o["subscriptions_min"]}/{$o["subscriptions_max"]}/{$o["subscriptions_delay"]}\n";
        echo "  Expiry: {$o["subscriptions_expiry"]}\n";
        echo "  Order error: '{$o["order_error"]}'\n";
        echo "  Order detail: '{$o["order_detail"]}'\n";
        echo "  Order extras: '{$o["order_extras"]}'\n";
        echo "  Last error count: {$o["last_error"]}\n";
        echo "  Last check: {$o["last_check"]}\n";
        echo "  API order ID: {$o["api_orderid"]}\n";
        echo "  Order API: {$o["order_api"]} | API service ID: {$o["api_serviceid"]}\n";
        echo "  Created: {$o["order_create"]}\n\n";

        $svcType = $o["api_servicetype"] ?? "";
        $err = $o["order_error"] ?? "-";
        $detail = $o["order_detail"] ?? "";
        $apiOid = $o["api_orderid"] ?? 0;
        $status = $o["subscriptions_status"] ?? "";
        $lastCheck = strtotime($o["last_check"] ?? "2000-01-01");
        $minutesAgo = (time() - $lastCheck) / 60;

        echo "  --- ROUTING DIAGNOSTIC ---\n";

        if ($err !== "-") {
            echo "  ⚠ BLOCKED: order_error is '{$err}' (must be '-')\n";
            echo "    Fix: Manually UPDATE orders SET order_error='-' WHERE order_id={$o["order_id"]}\n";
        } elseif ($status !== "active" && $status !== "limit") {
            echo "  ⚠ BLOCKED: subscriptions_status is '{$status}' (must be 'active' or 'limit')\n";
        } elseif ($svcType === "Subscription reselling") {
            echo "  → ROUTE: api_subscriptions.php + check_subs_status.php\n";
            if ($detail !== "cronpending" && empty($apiOid)) {
                echo "  ⚠ BLOCKED: order_detail is '{$detail}' (not 'cronpending') and no api_orderid\n";
                echo "    Fix: Use Force Refetch from the admin subscriptions page, or manually UPDATE orders SET order_detail='cronpending', order_error='-' WHERE order_id={$o["order_id"]}\n";
            } elseif ($detail === "cronpending") {
                echo "  ✓ Ready for api_subscriptions.php\n";
            } elseif (!empty($apiOid)) {
                echo "  ✓ Has api_orderid={$apiOid}, waiting for check_subs_status.php\n";
            }
        } elseif ($svcType === "1") {
            echo "  ⚠ BLOCKED: Service is DISABLED (api_servicetype=1)\n";
        } else {
            echo "  → ROUTE: local_auto_orders.php (api_servicetype='{$svcType}')\n";
            if (!empty($apiOid) && $apiOid != 0) {
                echo "  ⚠ BLOCKED: Has api_orderid={$apiOid} but local cron expects NULL/0\n";
            } elseif ($minutesAgo < 2) {
                echo "  ⏳ Last check was {$minutesAgo} min ago (waiting for next cron run)\n";
            } else {
                echo "  ✓ Ready for local_auto_orders.php\n";
            }
        }
        echo "\n";
    }

    echo "=== End Order Check ===\n";
    exit();
endif;

// --- FORCE REFETCH: Manually unstick specific orders by ID ---
if (
    route(2) === "force-refetch" &&
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["id"]) &&
    isset($user["access"]["subscriptions"]) &&
    $user["access"]["subscriptions"]
):
    if (
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $_SESSION["client"]["data"] = [
            "error" => true,
            "errorText" => "Invalid security token.",
        ];
        header("Location:" . site_url("admin/subscriptions"));
        exit();
    }

    $ids = array_map("intval", explode(",", $_POST["id"]));
    $resetCount = 0;

    foreach ($ids as $sid) {
        if ($sid > 0) {
            // Determine if this is a reselling subscription or local subscription
            // Also fetch api_orderid to prevent duplicate provider submissions
            $svcStmt = $conn->prepare("
                SELECT s.api_servicetype, o.api_orderid
                FROM orders o
                JOIN services s ON s.service_id = o.service_id
                WHERE o.order_id = :id
                  AND o.subscriptions_type = 2
                  AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
            ");
            $svcStmt->execute(["id" => $sid]);
            $svcRow = $svcStmt->fetch(PDO::FETCH_ASSOC);
            $svcType = $svcRow["api_servicetype"] ?? null;
            $existingApiOrderId = $svcRow["api_orderid"] ?? 0;

            // Reselling -> cronpending (api_subscriptions.php)
            // Local (Default/2/empty) -> NULL (local_auto_orders.php)
            // CRITICAL: Only set cronpending if no api_orderid exists (prevent duplicates)
            $isReselling = ($svcType === "Subscription reselling");
            if ($isReselling && !empty($existingApiOrderId) && $existingApiOrderId != 0) {
                // Already submitted to provider — just clear errors, don't reset to cronpending
                $detailValue = ''; // Clear detail, let check_subs_status pick it up
            } elseif ($isReselling) {
                $detailValue = "cronpending";
            } else {
                $detailValue = null;
            }

            $stmt = $conn->prepare("
                UPDATE orders
                SET order_error = '-',
                    order_detail = :detail,
                    order_extras = '',
                    last_error = 0,
                    last_check = DATE_SUB(NOW(), INTERVAL 5 MINUTE),
                    subscriptions_status = 'active'
                WHERE order_id = :id
                  AND subscriptions_type = 2
                  AND (subscriptions_parentid = 0 OR subscriptions_parentid IS NULL)
            ");
            $stmt->execute(["id" => $sid, "detail" => $detailValue]);
            $resetCount += $stmt->rowCount();
        }
    }

    $_SESSION["client"]["data"] = [
        "success" => true,
        "successText" => "Force-refetched {$resetCount} order(s). They will be picked up on next cron run.",
    ];
    header("Location:" . site_url("admin/subscriptions"));
    exit();
endif;

require admin_view("subscriptions");
