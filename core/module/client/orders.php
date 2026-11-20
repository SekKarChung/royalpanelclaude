<?php
declare(strict_types=1);

require_once __DIR__ . "/../../lib/orders_page.php";

$title .= $languageArray["orders.title"];

// ── Authentication & verification ────────────────────────────────────────────
if (
    ($_SESSION["neira_userlogin"] ?? 0) !== 1 ||
    (int) ($user["client_type"] ?? 1) === 1
) {
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
        ordersJsonResponse(
            401,
            "error",
            "Session expired",
            "Please log in again.",
        );
    }
    header("Location:" . site_url("logout"));
    exit();
}

if (
    (int) ($settings["sms_verify"] ?? 1) === 2 &&
    (int) ($user["sms_verify"] ?? 1) !== 2
) {
    header("Location:" . site_url("verify/sms"));
    exit();
}

if (
    (int) ($settings["mail_verify"] ?? 1) === 2 &&
    (int) ($user["mail_verify"] ?? 1) !== 2
) {
    header("Location:" . site_url("verify/mail"));
    exit();
}

// ── Route extraction ─────────────────────────────────────────────────────────
$request = route(1);
$o_id = route(2);

// ── Shared POST + CSRF validation for cancel & refill ────────────────────────
if ($request === "refill" || $request === "cancel") {
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") {
        ordersJsonResponse(
            405,
            "error",
            "Method not allowed",
            "Use POST for this action.",
        );
    }

    $submittedToken = (string) ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "");
    $sessionToken = (string) ($_SESSION["csrf_token"] ?? "");
    if (
        $submittedToken === "" ||
        $sessionToken === "" ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        ordersJsonResponse(
            403,
            "error",
            "Request rejected",
            "The security token is invalid or expired.",
        );
    }

    if (!preg_match('/^[1-9]\d*$/', (string) $o_id)) {
        ordersJsonResponse(
            400,
            "error",
            "Invalid order",
            "The order ID must be a positive integer.",
        );
    }
    $orderId = (int) $o_id;
    $clientId = (int) $user["client_id"];
}

// ── REFILL ACTION ────────────────────────────────────────────────────────────
if ($request === "refill") {
    // 1. Look up order with ownership check
    $stmt = $conn->prepare(
        "SELECT o.*, s.service_name, s.refill_type, s.refill_period, sa.api_key, sa.api_url
         FROM orders o
         LEFT JOIN services s ON s.service_id = o.service_id
         LEFT JOIN service_api sa ON sa.id = o.order_api
         WHERE o.order_id = :order_id AND o.client_id = :client_id
         LIMIT 1",
    );
    $stmt->execute(["order_id" => $orderId, "client_id" => $clientId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        ordersJsonResponse(
            404,
            "error",
            "Not Found",
            "Order not found or access denied.",
        );
    }

    if (($order["refill_type"] ?? null) === null
        || empty($order["api_key"]) || empty($order["api_url"])) {
        // Historical order whose service/provider row was removed — keep it visible
        // but explain why refill cannot be requested (S-RT-03).
        ordersJsonResponse(
            422,
            "error",
            "Service unavailable",
            "Service no longer available.",
        );
    }

    // 2. Fetch latest refill for this order
    $refillStmt = $conn->prepare(
        "SELECT id, refill_status, creation_date, status_updated
         FROM refill_status
         WHERE order_id = :order_id AND client_id = :client_id
         ORDER BY id DESC LIMIT 1",
    );
    $refillStmt->execute(["order_id" => $orderId, "client_id" => $clientId]);
    $lastRefill = $refillStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // 3. Compute refill state and reject non-available
    $refillState = ordersComputeRefillState($order, $lastRefill);
    if ($refillState["state"] !== "available") {
        $messageKey =
            $refillState["message_key"] ?? "orders.refill.not_available";
        ordersJsonResponse(
            409,
            "error",
            "Refill not available",
            $languageArray[$messageKey] ??
                "Refill is not available at this time.",
        );
    }

    // 4. Serialize with GET_LOCK (verify lock acquisition)
    $lockName = "orders:refill:" . $orderId;
    $locked = (int) $conn->query(
        "SELECT GET_LOCK(" . $conn->quote($lockName) . ", 5) AS locked"
    )->fetchColumn();
    if ($locked !== 1) {
        ordersJsonResponse(
            409,
            "error",
            "Request in progress",
            "Another request is being processed for this order. Please try again.",
        );
    }

    try {
        // Re-fetch refill inside lock to prevent race
        $refillStmt->execute([
            "order_id" => $orderId,
            "client_id" => $clientId,
        ]);
        $lastRefill2 = $refillStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $refillState2 = ordersComputeRefillState($order, $lastRefill2);
        if ($refillState2["state"] !== "available") {
            $messageKey2 =
                $refillState2["message_key"] ?? "orders.refill.not_available";
            ordersJsonResponse(
                409,
                "error",
                "Refill not available",
                $languageArray[$messageKey2] ??
                    "Refill is not available at this time.",
            );
        }

        // Call provider API
        $smmapi = new SMMApi();
        $get_refill = $smmapi->action(
            [
                "key" => $order["api_key"],
                "action" => "refill",
                "order" => $order["api_orderid"],
            ],
            $order["api_url"],
        );

        $refill_error = $get_refill->error ?? null;
        if ($refill_error) {
            ordersJsonResponse(
                422,
                "warning",
                "Refill Failed",
                (string) $refill_error,
            );
        }

        $refill_id = !empty($get_refill->refill) ? (string) $get_refill->refill : null;

        $now = date("Y-m-d H:i:s");
        $endTime = date(
            "Y-m-d H:i:s",
            strtotime($now) + ORDERS_REFILL_COOLDOWN_SECONDS,
        );

        // Update last_check on the order
        $upd = $conn->prepare(
            "UPDATE orders SET last_check = :last_check WHERE order_id = :order_id",
        );
        $upd->execute(["last_check" => $now, "order_id" => $orderId]);

        // Insert refill_status row
        $insert = $conn->prepare(
            "INSERT INTO refill_status
                (client_id, order_id, refill_apiid, order_apiid, refill_status, creation_date, ending_date, order_url, service_name)
             VALUES
                (:client_id, :order_id, :refill_apiid, :order_apiid, :refill_status, :creation_date, :ending_date, :order_url, :service_name)",
        );
        $insert->execute([
            "client_id" => $clientId,
            "order_id" => $orderId,
            "refill_apiid" => $refill_id,
            "order_apiid" => $order["api_orderid"],
            "refill_status" => "Pending",
            "creation_date" => $now,
            "ending_date" => $endTime,
            "order_url" => $order["order_url"],
            "service_name" => $order["service_name"],
        ]);

        ordersJsonResponse(
            200,
            "success",
            "Successfully Placed",
            "Refill request submitted.",
        );
    } finally {
        $conn->exec("SELECT RELEASE_LOCK(" . $conn->quote($lockName) . ")");
    }
}

// ── CANCEL ACTION ────────────────────────────────────────────────────────────
if ($request === "cancel") {
    // 1. Look up order with ownership check
    $stmt = $conn->prepare(
        "SELECT o.*, s.service_name, s.cancel_type, sa.api_key, sa.api_url
         FROM orders o
         LEFT JOIN services s ON s.service_id = o.service_id
         LEFT JOIN service_api sa ON sa.id = o.order_api
         WHERE o.order_id = :order_id AND o.client_id = :client_id
         LIMIT 1",
    );
    $stmt->execute(["order_id" => $orderId, "client_id" => $clientId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order
        && (($order["cancel_type"] ?? null) === null
            || empty($order["api_key"]) || empty($order["api_url"]))) {
        // Historical order whose service/provider row was removed (S-RT-03).
        ordersJsonResponse(
            422,
            "error",
            "Service unavailable",
            "Service no longer available.",
        );
    }

    // 2. Eligibility check
    $cancelStatuses = ["pending", "processing", "inprogress"];
    $cancelEligible =
        $order &&
        (int) $order["cancel_type"] === 2 &&
        in_array($order["order_status"], $cancelStatuses, true) &&
        $order["order_detail"] !== "cronpending" &&
        (int) $order["api_orderid"] > 0 &&
        (int) $order["order_api"] > 0;

    if (!$cancelEligible) {
        ordersJsonResponse(
            422,
            "error",
            "Error",
            "Order not found or not eligible for cancellation.",
        );
    }

    // 3. Serialize with GET_LOCK (verify lock acquisition)
    $lockName = "orders:cancel:" . $orderId;
    $locked = (int) $conn->query(
        "SELECT GET_LOCK(" . $conn->quote($lockName) . ", 5) AS locked"
    )->fetchColumn();
    if ($locked !== 1) {
        ordersJsonResponse(
            409,
            "error",
            "Request in progress",
            "Another request is being processed for this order. Please try again.",
        );
    }

    try {
        // Check for duplicate pending task inside lock
        $dupStmt = $conn->prepare(
            "SELECT 1 FROM tasks WHERE task_type = 1 AND task_status = 'pending' AND order_id = :order_id LIMIT 1",
        );
        $dupStmt->execute(["order_id" => $orderId]);
        if ($dupStmt->fetchColumn()) {
            ordersJsonResponse(
                200,
                "success",
                "Already Requested",
                "A cancellation request for this order has already been submitted.",
            );
        }

        // Call provider API
        $smmapi = new SMMApi();
        $get_cancel = $smmapi->action(
            [
                "key" => $order["api_key"],
                "action" => "cancel",
                "order" => $order["api_orderid"],
            ],
            $order["api_url"],
        );

        if (isset($get_cancel->error)) {
            ordersJsonResponse(
                422,
                "warning",
                "Cancellation Failed",
                (string) $get_cancel->error,
            );
        }

        // Insert tasks row
        $insert = $conn->prepare(
            "INSERT INTO tasks
                (client_id, order_id, service_id, task_type, task_date, res, service_mode)
             VALUES
                (:client_id, :order_id, :service_id, :task_type, :task_date, :res, :service_mode)",
        );
        $insert->execute([
            "client_id" => $clientId,
            "order_id" => $orderId,
            "service_id" => $order["service_id"],
            "task_type" => 1,
            "task_date" => date("Y-m-d H:i:s"),
            "res" => json_encode($get_cancel),
            "service_mode" => "automatic",
        ]);

        ordersJsonResponse(
            200,
            "success",
            "Request Submitted",
            "Your cancellation request has been submitted successfully.",
        );
    } finally {
        $conn->exec("SELECT RELEASE_LOCK(" . $conn->quote($lockName) . ")");
    }
}

// ── LISTING ──────────────────────────────────────────────────────────────────
$status = ordersNormalizeStatus(route(1));
$page = ordersPositivePage(route(2));
$filter = ordersBuildFilter($status, $_GET);

$baseWhere = " WHERE orders.client_id = :client_id" . $filter["sql"];
$params = ["client_id" => (int) $user["client_id"]] + $filter["params"];

// Count
$countSql = "SELECT COUNT(orders.order_id)
             FROM orders
             LEFT JOIN services ON services.service_id = orders.service_id
             {$baseWhere}";
$countStmt = $conn->prepare($countSql);
$countStmt->execute($params);
$count = (int) $countStmt->fetchColumn();

$pageCount = max(1, (int) ceil($count / ORDERS_PER_PAGE));
if ($page > $pageCount) {
    $page = 1;
}

$offset = ($page - 1) * ORDERS_PER_PAGE;

// ── SUBSCRIPTION CHILD MODE ──────────────────────────────────────────────────
if (!empty($_GET["subscription_posts"]) && !empty($_GET["type"])) {
    $subId = (int) $_GET["subscription_posts"];
    $type = $_GET["type"]; // 'old' or 'new'

    // Verify parent ownership
    $parentStmt = $conn->prepare(
        "SELECT * FROM orders WHERE order_id = :oid AND client_id = :cid",
    );
    $parentStmt->execute(["oid" => $subId, "cid" => $params["client_id"]]);
    $parentOrder = $parentStmt->fetch(PDO::FETCH_ASSOC);

    $ordersList = [];
    $childCount = 0;

    if ($parentOrder) {
        // Fetch child orders
        $childsStmt = $conn->prepare(
            "SELECT * FROM orders WHERE subscriptions_parentid = :parent_id ORDER BY CAST(api_orderid AS UNSIGNED) ASC",
        );
        $childsStmt->execute(["parent_id" => $subId]);
        $allChilds = $childsStmt->fetchAll(PDO::FETCH_ASSOC);

        $useTrackingTable = false;

        if (empty($allChilds)) {
            $childsStmt = $conn->prepare(
                "SELECT * FROM orders_subscription_posts WHERE order_id = :oid ORDER BY CAST(remote_order_id AS UNSIGNED) ASC",
            );
            $childsStmt->execute(["oid" => $subId]);
            $allChilds = $childsStmt->fetchAll(PDO::FETCH_ASSOC);
            $useTrackingTable = true;
        }

        $limitOld = (int) $parentOrder["subscriptions_old_posts"];

        if ($type === "old") {
            $targetChilds = array_slice($allChilds, 0, $limitOld);
        } else {
            $targetChilds = array_slice($allChilds, $limitOld);
        }

        $totalChilds = count($targetChilds);
        $childPageCount = max(1, (int) ceil($totalChilds / ORDERS_PER_PAGE));
        $childPage = $page > $childPageCount ? 1 : $page;
        $childOffset = ($childPage - 1) * ORDERS_PER_PAGE;
        $targetChilds = array_slice(
            $targetChilds,
            $childOffset,
            ORDERS_PER_PAGE,
        );

        foreach ($targetChilds as $child) {
            $o = [];

            if ($useTrackingTable) {
                $o["id"] = $child["remote_order_id"];
                $o["date"] = !empty($child["post_created"])
                    ? $child["post_created"]
                    : $parentOrder["order_create"];
                $o["link"] = $child["post_link"] ?? "";
                $o["safe_link"] = ordersSafeExternalUrl(
                    $child["post_link"] ?? "",
                );
                $o["charge"] = "0.00";
                $o["charge_display"] = rateFormat(0);
                $o["start_count"] = "0";
                $o["quantity"] = "1";
                $o["service_id"] = $parentOrder["service_id"];
                $o["service"] = "Subscription Post (" . ucfirst($type) . ")";
                $st = $child["post_status"] ?? "";
                $o["status_key"] = $st;
                $o["status"] =
                    $languageArray["orders.status." . $st] ?? ucfirst($st);
                $o["remains"] = $child["post_remains"] ?? "0";
            } else {
                $o["id"] = $child["order_id"];
                $o["date"] = $child["order_create"];
                $o["link"] = $child["order_url"] ?? "";
                $o["safe_link"] = ordersSafeExternalUrl(
                    $child["order_url"] ?? "",
                );
                $o["charge"] = $child["order_charge"];
                $o["charge_display"] = rateFormat(
                    (float)$child["order_charge"] * (float)($currency["value"] ?? 1),
                );
                $o["start_count"] = $child["order_start"];
                $o["quantity"] = $child["order_quantity"];
                $o["service_id"] = $child["service_id"];

                // Batch service name lookup is done below via map
                $st = $child["order_status"];
                $o["status_key"] = $st;
                $o["status"] =
                    $languageArray["orders.status." . $st] ?? ucfirst($st);
                $o["remains"] = $child["order_remains"] ?? "0";
                $o["service"] = ucfirst($type) . " Post";
            }

            $o["refillState"] = "none";
            $o["refillAvailableAt"] = null;
            $o["cancelButton"] = false;
            $o["cancellation_pending"] = false;

            $ordersList[] = $o;
        }

        $count = $totalChilds;
        $pageCount = $childPageCount;
        $page = $childPage;
    }

    $orders = [];
} else {
    // ── STANDARD LISTING ─────────────────────────────────────────────────────
    $listSql = "SELECT orders.*, services.service_name, services.cancel_type,
                       services.refill_type, services.refill_time, services.refill_period
                FROM orders
                LEFT JOIN services ON services.service_id = orders.service_id
                {$baseWhere}
                ORDER BY orders.order_id DESC
                LIMIT :limit OFFSET :offset";
    $listStmt = $conn->prepare($listSql);

    // Bind all named params
    foreach ($params as $key => $value) {
        $listStmt->bindValue(
            ":" . $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR,
        );
    }
    $listStmt->bindValue(":limit", ORDERS_PER_PAGE, PDO::PARAM_INT);
    $listStmt->bindValue(":offset", $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $orders = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    // ── Batch action-state lookups (max 2 queries) ───────────────────────────
    $orderIds = [];
    foreach ($orders as $row) {
        $orderIds[] = (int) $row["order_id"];
    }

    $refillMap = [];
    $cancelMap = [];

    if ($orderIds !== []) {
        // 1. Latest refill per order
        $inPlaceholders = [];
        $inParams = [];
        foreach ($orderIds as $i => $oid) {
            $key = "rfid_" . $i;
            $inPlaceholders[] = ":" . $key;
            $inParams[$key] = $oid;
        }
        $inList = implode(", ", $inPlaceholders);

        $refillSql = "SELECT r.order_id, r.refill_status, r.creation_date, r.status_updated
                      FROM refill_status r
                      INNER JOIN (
                          SELECT order_id, MAX(id) AS max_id
                          FROM refill_status
                          WHERE order_id IN ({$inList})
                          GROUP BY order_id
                      ) latest ON r.id = latest.max_id";
        $rfStmt = $conn->prepare($refillSql);
        $rfStmt->execute($inParams);
        foreach ($rfStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $refillMap[(int) $row["order_id"]] = $row;
        }

        // 2. Pending cancellations per order
        $cancelSql = "SELECT order_id, 1 AS has_pending
                      FROM tasks
                      WHERE task_type = 1 AND task_status = 'pending' AND order_id IN ({$inList})";
        $cStmt = $conn->prepare($cancelSql);
        $cStmt->execute($inParams);
        foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cancelMap[(int) $row["order_id"]] = true;
        }
    }

    // ── Normalize each row ───────────────────────────────────────────────────
    $ordersList = [];
    foreach ($orders as $order) {
        $oid = (int) $order["order_id"];
        $o = [];

        $o["id"] = $order["order_id"];
        $o["date"] = $order["order_create"];
        $o["link"] = $order["order_url"] ?? "";
        $o["safe_link"] = ordersSafeExternalUrl($order["order_url"] ?? "");
        $o["charge"] = $order["order_charge"];
        $o["charge_display"] = rateFormat(
            (float)$order["order_charge"] * (float)($currency["value"] ?? 1),
        );
        $o["start_count"] = $order["order_start"];
        $o["quantity"] = $order["order_quantity"];
        $o["service_id"] = $order["service_id"];
        $o["service"] = $order["service_name"];
        $o["status_key"] = $order["order_status"];
        $o["status"] =
            $languageArray["orders.status." . $order["order_status"]];
        $o["cancel_reason"] = "";
        if ($order["order_status"] === "canceled") {
            $extrasArr = json_decode((string) ($order["order_extras"] ?? ""), true);
            if (is_array($extrasArr) && isset($extrasArr["cancel_reason"]) && is_string($extrasArr["cancel_reason"])) {
                $o["cancel_reason"] = trim($extrasArr["cancel_reason"]);
            }
        }

        if (
            $order["order_status"] === "completed" &&
            isset($order["order_remains"][0]) &&
            $order["order_remains"][0] === "-"
        ) {
            $o["remains"] = "+" . substr($order["order_remains"], 1);
        } else {
            $o["remains"] = $order["order_remains"];
        }

        // Refill state
        $lastRefill = $refillMap[$oid] ?? null;
        $refillState = ordersComputeRefillState($order, $lastRefill);
        $o["refillState"] = $refillState["state"];
        $o["refillAvailableAt"] = $refillState["available_at"];

        // Cancel state
        $o["cancellation_pending"] = isset($cancelMap[$oid]);
        $cancelStatuses = ["pending", "processing", "inprogress"];
        $o["cancelButton"] =
            !$o["cancellation_pending"] &&
            (int) $order["cancel_type"] === 2 &&
            in_array($order["order_status"], $cancelStatuses, true) &&
            $order["order_detail"] !== "cronpending" &&
            (int) ($order["api_orderid"] ?? 0) > 0 &&
            (int) ($order["order_api"] ?? 0) > 0;

        $ordersList[] = $o;
    }
}

// ── Pagination data ─────────────────────────────────────────────────────────
$paginationArr = [
    "count" => $count === 0 ? 0 : $pageCount,
    "current" => $page,
    "next" => min($pageCount, $page + 1),
    "previous" => max(1, $page - 1),
    "totalPages" => $count === 0 ? 0 : $pageCount,
    "query" => ordersBuildPaginationQuery($_GET),
];
$route[1] = $status;
