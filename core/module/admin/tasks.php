<?php

if (empty($user["access"]["tasks"]) || !$user["access"]["tasks"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

// Initialize CSRF token
if (empty($_SESSION["csrf_token"])):
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
endif;
$csrf_token = $_SESSION["csrf_token"];

// Initialize safe defaults
$success = 0;
$error = 0;
$successText = "";
$errorText = "";
$referrer = "";
$search_link = "";
$search_word = "";
$search_where = "";
$status = "all";

if (
    isset($_SESSION["client"], $_SESSION["client"]["data"]) &&
    is_array($_SESSION["client"]["data"])
):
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

$statusList = ["all", "pending", "awaiting", "success", "canceled", "partial"];
if (route(3) && in_array(route(3), $statusList)):
    $status = route(3);
endif;

$whereSql = " WHERE 1=1 ";
$params = [];
$search_link = "";

if ($status != "all"):
    if ($status == "awaiting"):
        $whereSql .= " AND tasks.task_status = 'pending' ";
    elseif ($status == "pending"):
        $whereSql .= " AND orders.order_status = 'pending' ";
    else:
        $whereSql .= " AND tasks.task_status = :status ";
        $params[":status"] = $status;
    endif;
endif;

if (isset($_GET["search_type"], $_GET["search"]) && $_GET["search"]):
    $search_where = $_GET["search_type"];
    $search_word = $_GET["search"]; // Already decoded by index.php (Task 1)
    $allowedSearchFields = ["order_id", "username", "task_id"];
    if (!in_array($search_where, $allowedSearchFields, true)):
        $search_where = "order_id";
    endif;

    if ($search_where == "order_id"):
        // Support comma-separated IDs
        $rawIds = preg_split(
            "/\s*,\s*/",
            trim($search_word),
            -1,
            PREG_SPLIT_NO_EMPTY,
        );
        $ids = array_values(
            array_unique(
                array_filter(array_map("intval", $rawIds), function ($v) {
                    return $v > 0;
                }),
            ),
        );
        if (count($ids) > 0):
            $ph = [];
            foreach ($ids as $i => $v):
                $k = ":toid_$i";
                $ph[] = $k;
                $params[$k] = $v;
            endforeach;
            $whereSql .= " AND tasks.order_id IN (" . implode(",", $ph) . ") ";
        else:
            $whereSql .= " AND 1=0 ";
        endif;
    elseif ($search_where == "username"):
        $whereSql .= " AND clients.username LIKE :search ";
        $params[":search"] = "%" . $search_word . "%";
    elseif ($search_where == "task_id"):
        if (preg_match('/^\d+$/', trim($search_word))):
            $whereSql .= " AND tasks.task_id = :search ";
            $params[":search"] = (int) trim($search_word);
        else:
            $whereSql .= " AND 1=0 ";
        endif;
    endif;

    $search_link =
        "?search=" .
        urlencode($search_word) .
        "&search_type=" .
        urlencode($search_where);
endif;

$count = $conn->prepare(
    "SELECT COUNT(tasks.order_id) FROM tasks LEFT JOIN clients ON clients.client_id=tasks.client_id LEFT JOIN orders ON orders.order_id=tasks.order_id LEFT JOIN services ON services.service_id=tasks.service_id $whereSql",
);
$count->execute($params);
$count = $count->fetchColumn();
$to = 50;
$pageCount = ceil($count / $to);

if ($page > $pageCount):
    $page = 1;
endif;

$offset = $page * $to - $to;
$paginationArr = [
    "count" => $pageCount,
    "current" => $page,
    "next" => $page + 1,
    "previous" => $page - 1,
];
$orders = $conn->prepare(
    "SELECT * FROM tasks LEFT JOIN clients ON clients.client_id=tasks.client_id LEFT JOIN orders ON orders.order_id=tasks.order_id LEFT JOIN services ON services.service_id=tasks.service_id $whereSql ORDER BY tasks.task_id DESC LIMIT $offset,$to ",
);
$orders->execute($params);
$orders = $orders->fetchAll(PDO::FETCH_ASSOC);

// ── CSRF helper ──
$csrf_ok = function () use ($csrf_token): bool {
    $submitted = (string) ($_POST["csrf_token"] ?? "");
    return $submitted !== "" && hash_equals($csrf_token, $submitted);
};

// ── MUTATION ROUTES (POST + CSRF required) ──
$mutationRoutes = ["no", "success", "canceled", "multi-action"];
if (in_array(route(2), $mutationRoutes, true)):
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"):
        header("Location:" . site_url("admin/tasks"));
        exit();
    endif;

    if (!$csrf_ok()):
        $error = 1;
        $errorText = "Security token invalid or expired. Please reload and try again.";
    else:
        // ── BULK MULTI-ACTION ──
        if (route(2) == "multi-action"):
            $taskIds = $_POST["task"] ?? [];
            $bulkAction = $_POST["bulkStatus"] ?? "";
            $validBulk = ["success", "canceled"];
            if (!empty($taskIds) && in_array($bulkAction, $validBulk, true)):
                $ids = array_map("intval", array_keys($taskIds));
                if ($ids):
                    $in = str_repeat('?,', count($ids) - 1) . '?';
                    // Only update pending tasks
                    $stmt = $conn->prepare("UPDATE tasks SET task_status = ? WHERE task_id IN ($in) AND task_status = 'pending'");
                    $stmt->execute(array_merge([$bulkAction], $ids));
                endif;
            endif;
            header("Location:" . site_url("admin/tasks"));
            exit();
        endif;

        // ── REJECT SINGLE TASK (no) ──
        if (route(3) && route(2) == "no"):
            $id = (int) route(3);
            $update = $conn->prepare(
                "UPDATE tasks SET task_status = :status WHERE task_id = :id AND task_status = 'pending'",
            );
            $update->execute(["status" => "canceled", "id" => $id]);
            header("Location:" . site_url("admin/tasks"));
            exit();
        endif;

        // ── SUCCESS (manual refill resend) ──
        if (route(2) == "success"):
            $id = (int) route(3);

            if ($settings["auto_refill"] != 2):
                $update = $conn->prepare(
                    "UPDATE tasks SET task_status = :status WHERE task_id = :id AND task_status = 'pending'",
                );
                $update->execute(["status" => "success", "id" => $id]);
            else:
                // Fetch task with guards
                $task = $conn->prepare(
                    "SELECT tasks.*, services.service_api, services.service_id,
                            orders.order_id, orders.api_orderid,
                            service_api.api_key, service_api.api_url
                     FROM tasks
                     LEFT JOIN services ON services.service_id = tasks.service_id
                     LEFT JOIN orders ON orders.order_id = tasks.order_id
                     LEFT JOIN service_api ON services.service_api = service_api.id
                     WHERE tasks.task_id = :id",
                );
                $task->execute(["id" => $id]);
                $task = $task->fetch(PDO::FETCH_ASSOC);

                if (!$task):
                    $error = 1;
                    $errorText = "Task not found.";
                elseif ($task["task_status"] !== "pending"):
                    $error = 1;
                    $errorText = "Only pending tasks can be marked as success.";
                elseif (!empty($task["refill_orderid"])):
                    $error = 1;
                    $errorText = "A refill has already been submitted for this task (refill ID: " . htmlspecialchars((string) $task["refill_orderid"]) . ").";
                elseif (empty($task["api_key"]) || empty($task["api_url"])):
                    $error = 1;
                    $errorText = "Missing provider API configuration for this task.";
                else:
                    $smmapi = new SMMApi();
                    $send_refill = $smmapi->action(
                        [
                            "key" => $task["api_key"],
                            "action" => "refill",
                            "order" => $task["api_orderid"],
                        ],
                        $task["api_url"],
                    );

                    if (@$send_refill->refill):
                        $success = 1;
                        $successText = "Your refill request has been sent to your provider.";
                        $r_id = $send_refill->refill;
                        $update = $conn->prepare(
                            "UPDATE tasks SET task_status = :status, refill_orderid = :r_id WHERE task_id = :id AND task_status = 'pending'",
                        );
                        $update->execute([
                            "status" => "success",
                            "id" => $id,
                            "r_id" => $r_id,
                        ]);
                    else:
                        $send_refill_json = json_encode($send_refill, true);
                        $error = 1;
                        $errorText = "Your refill request could not be sent <code>" . htmlspecialchars($send_refill_json, ENT_QUOTES) . "</code>";
                    endif;
                endif;
            endif;
        endif;

        // ── CANCEL AND REFUND ──
        if (route(3) && route(2) == "canceled"):
            $id = (int) route(3);

            // Idempotency guard via GET_LOCK
            $lockName = "admin:cancel:" . $id;
            $lockStmt = $conn->query("SELECT GET_LOCK(" . $conn->quote($lockName) . ", 10) AS locked");
            $locked = (int) $lockStmt->fetchColumn();
            if ($locked !== 1):
                $error = 1;
                $errorText = "Another cancellation is being processed for this order. Please wait.";
            else:
                $cancelError = null;
                try {
                    $conn->beginTransaction();

                    // Re-fetch order with FOR UPDATE within transaction
                    $order = $conn->prepare(
                        "SELECT o.*, c.balance, c.spent
                         FROM orders o
                         INNER JOIN clients c ON c.client_id = o.client_id
                         WHERE o.order_id = :id
                         FOR UPDATE",
                    );
                    $order->execute(["id" => $id]);
                    $order = $order->fetch(PDO::FETCH_ASSOC);

                    if (!$order) {
                        $conn->rollBack();
                        $cancelError = "Order not found.";
                    }

                    if ($cancelError === null && in_array($order["order_status"], ["canceled", "refunded"], true)) {
                        $conn->rollBack();
                        $cancelError = "This order has already been canceled or refunded.";
                    }

                    if ($cancelError === null) {
                        $refundAmount = (float) $order["order_charge"];

                        // 1) Update order to canceled
                        $updOrder = $conn->prepare(
                            "UPDATE orders
                             SET api_charge = 0,
                                 order_profit = 0,
                                 order_status = 'canceled',
                                 order_error = '-',
                                 order_charge = 0,
                                 order_quantity = 0,
                                 order_remains = :remains
                             WHERE order_id = :id
                               AND order_status NOT IN ('canceled', 'refunded')",
                        );
                        $updOrder->execute([
                            "remains" => $order["order_quantity"],
                            "id" => $id,
                        ]);

                        if ($updOrder->rowCount() === 0) {
                            $conn->rollBack();
                            $cancelError = "Order was already processed. No changes made.";
                        }
                    }

                    if ($cancelError === null) {
                        // 2) Refund to client balance (only if order_charge > 0)
                        if ($refundAmount > 0) {
                            $updClient = $conn->prepare(
                                "UPDATE clients
                                 SET balance = balance + :delta, spent = spent - :delta
                                 WHERE client_id = :id",
                            );
                            $updClient->execute([
                                "id" => $order["client_id"],
                                "delta" => $refundAmount,
                            ]);

                            // Insert refund ledger entry
                            $ledgerStmt = $conn->prepare(
                                "INSERT INTO payments
                                    (client_id, client_balance, payment_amount, payment_method,
                                     payment_status, payment_delivery, payment_note,
                                     payment_create_date, payment_update_date, payment_ip, payment_extra)
                                 VALUES
                                    (:client_id, :balance, :amount, :method,
                                     :status, :delivery, :note,
                                     :created, :updated, :ip, :extra)",
                            );
                            $ledgerStmt->execute([
                                "client_id" => $order["client_id"],
                                "balance" => $order["balance"] + $refundAmount,
                                "amount" => $refundAmount,
                                "method" => 0,
                                "status" => 3,
                                "delivery" => 2,
                                "note" => "Refund for canceled order #" . $id . " (admin action)",
                                "created" => date("Y-m-d H:i:s"),
                                "updated" => date("Y-m-d H:i:s"),
                                "ip" => GetIP(),
                                "extra" => json_encode([
                                    "action" => "admin_cancel_refund",
                                    "order_id" => $id,
                                    "admin_id" => $user["client_id"] ?? 0,
                                    "refund_amount" => $refundAmount,
                                ]),
                            ]);
                        }

                        // 3) Mark all pending tasks for this order as canceled
                        $updTasks = $conn->prepare(
                            "UPDATE tasks SET task_status = 'canceled' WHERE order_id = :id AND task_status = 'pending'",
                        );
                        $updTasks->execute(["id" => $id]);

                        $conn->commit();
                        $success = 1;
                        $successText = "Order #" . $id . " has been canceled and the fee refunded to the client.";
                    }
                } catch (Throwable $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    $cancelError = "Cancellation failed: " . htmlspecialchars($e->getMessage());
                } finally {
                    $conn->exec("SELECT RELEASE_LOCK(" . $conn->quote($lockName) . ")");
                }

                if ($cancelError !== null):
                    $error = 1;
                    $errorText = $cancelError;
                endif;
            endif;

            header("Location:" . site_url("admin/tasks"));
            exit();
        endif;
    endif;
endif;

require admin_view("tasks");
