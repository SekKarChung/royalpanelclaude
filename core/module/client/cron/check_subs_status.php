<?php
// core/module/client/cron/check_subs_status.php

require_once "smmapi.php";
require_once __DIR__ . "/../../../lib/money.php";

// Quick HEAD handler
header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

// LOAD config
$main_config = require __DIR__ . "/../../../../int/config.php";

// Security check
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

$db_config = $main_config["db"];

// DB Connection
try {
    $dsn =
        "mysql:host={$db_config["host"]};dbname={$db_config["name"]};charset=" .
        ($db_config["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db_config["user"], $db_config["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    echo "DB connect failed: " . $e->getMessage();
    http_response_code(500);
    exit(1);
}

// --- APPLY ADMIN TIMEZONE SETTING ---
try {
    $tzStmt = $conn->prepare(
        "SELECT site_timezone FROM settings WHERE id = 1 LIMIT 1",
    );
    $tzStmt->execute();
    $siteTzOffset = $tzStmt->fetchColumn();
    if (
        $siteTzOffset !== null &&
        $siteTzOffset !== false &&
        $siteTzOffset !== ""
    ) {
        $timezone_identifiers = DateTimeZone::listIdentifiers();
        $timezone_set = false;
        foreach ($timezone_identifiers as $identifier) {
            $dtz = new DateTimeZone($identifier);
            $dt = new DateTime("now", $dtz);
            if ($dtz->getOffset($dt) == (int) $siteTzOffset) {
                date_default_timezone_set($identifier);
                $timezone_set = true;
                break;
            }
        }
        if (!$timezone_set) {
            date_default_timezone_set("Asia/Kolkata");
        }
    } else {
        date_default_timezone_set("Asia/Kolkata");
    }
} catch (Exception $e) {
    date_default_timezone_set("Asia/Kolkata");
}

// Fast ACK
echo "OK\n";
if (function_exists("fastcgi_finish_request")) {
    fastcgi_finish_request();
} else {
    @ob_flush();
    @flush();
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/debug.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting check_subs_status");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

$smmapi = new SMMApi();

if (!function_exists("debug_subs_log")) {
    function debug_subs_log($message)
    {
        $logFile = __DIR__ . "/../../../../logs/debug_cron_subs_status.log";
        $entry = date("Y-m-d H:i:s") . " - " . $message . "\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

// 1. Select ACTIVE subscription orders. Paused subscriptions are enforced locally
// (see subscriptions.php pause action) and must never be polled or billed here.
// subscriptions_type=2 (API), api_orderid != 0
// ONLY for 'Subscription reselling' services (not regular 'Subscription')
// Check orders that haven't been checked in last 1 minute
debug_subs_log("Script Started. Checking for orders...");
Logger::cron("Checking subscription status orders");

// S-CRON-10: cancel provider subscriptions whose service was disabled upstream.
// The in-loop "service disabled" guard below is unreachable because the SELECT
// only returns 'Subscription reselling' rows; this set-based cleanup covers it.
$conn->exec("
  UPDATE orders o
    JOIN services s ON s.service_id = o.service_id
     SET o.subscriptions_status = 'canceled',
         o.order_error = 'Service disabled',
         o.last_check = NOW()
   WHERE o.subscriptions_type = '2'
     AND o.subscriptions_status IN ('active','paused')
     AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
     AND s.api_servicetype IN ('1', 1)
");

$stmt = $conn->prepare("
    SELECT orders.*,
           service_api.api_url,
           service_api.api_key,
           services.api_servicetype
    FROM orders
    INNER JOIN services ON services.service_id = orders.service_id
    INNER JOIN service_api ON service_api.id = services.service_api
    WHERE orders.subscriptions_type = 2
      AND orders.api_orderid != 0
      AND orders.subscriptions_status IN ('active','limit')
      AND services.service_api != 0
      AND services.api_servicetype = 'Subscription reselling'
      AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL)
      AND (orders.last_check < DATE_SUB(NOW(), INTERVAL 1 MINUTE) OR orders.last_check IS NULL)
    ORDER BY orders.last_check ASC
    LIMIT 20
");

try {
    $stmt->execute();
    $orders = $stmt->fetchAll();
    debug_subs_log("Query executed. Found orders: " . count($orders));
} catch (Exception $e) {
    debug_subs_log("DB Query Error: " . $e->getMessage());
    exit();
}

if (!$orders) {
    debug_subs_log("No orders need checking (Exiting).");
    Logger::cron("No subscription orders to check");
    exit();
}

// (Duplicate query block removed — already executed above)

foreach ($orders as $order) {
    $order_id = $order["order_id"];
    $api_order_id = $order["api_orderid"];
    $insufficientFlagged = false;

    debug_subs_log("Checking Order #$order_id (API ID: $api_order_id)");

    // Check if linked service has been disabled since order was created
    $svcTypeCheck = $order["api_servicetype"] ?? "";
    if ($svcTypeCheck === "1" || $svcTypeCheck === 1):
        debug_subs_log(
            "Order #$order_id: Linked service is DISABLED (api_servicetype=1). Canceling subscription.",
        );
        $conn
            ->prepare(
                "
            UPDATE orders
               SET subscriptions_status = 'canceled',
                   order_error = 'Service disabled',
                   last_check = NOW()
             WHERE order_id = :id
        ",
            )
            ->execute(["id" => $order_id]);
        continue;
    endif;

    // No api_servicetype filter at runtime — any order with a valid api_orderid
    // and active/paused status is polled for child order delivery from the provider.
    // The provider API response determines whether child orders exist.

    // Call API Status
    $apiData = [
        "key" => $order["api_key"],
        "action" => "status",
        "order" => $api_order_id,
        "id" => $api_order_id, // Some APIs use 'id' instead of 'order'
    ];

    try {
        $response = $smmapi->action($apiData, $order["api_url"]);

        if (empty($response) || !isset($response["status"])) {
            debug_subs_log(
                "Invalid Response for #$order_id: " . json_encode($response),
            );
            // Update last_check even on failure to avoid stuck loop
            $conn
                ->prepare(
                    "UPDATE orders SET last_check = NOW() WHERE order_id = :id",
                )
                ->execute(["id" => $order_id]);
            continue;
        }

        $remote_status = strtolower($response["status"]); // active, completed, canceled, etc.
        debug_subs_log("Order #$order_id API Status: $remote_status");
        debug_subs_log("Raw Response: " . print_r($response, true));

        // --- SYNC CHILD ORDERS ---
        // Build a unified list of all child orders from both 'orders' (new) and 'old_orders' (old)
        $all_child_orders = [];

        if (isset($response["orders"]) && is_array($response["orders"])) {
            foreach ($response["orders"] as $co) {
                $all_child_orders[] = ["data" => $co, "post_type" => "new"];
            }
        }
        if (
            isset($response["old_orders"]) &&
            is_array($response["old_orders"])
        ) {
            foreach ($response["old_orders"] as $co) {
                $all_child_orders[] = ["data" => $co, "post_type" => "old"];
            }
        }

        if (!empty($all_child_orders)) {
            debug_subs_log(
                "Found " .
                    count($all_child_orders) .
                    " child orders (new + old).",
            );

            // If strictly list of IDs, fetch details in bulk
            $ids_to_fetch = [];
            foreach ($all_child_orders as $item) {
                $co = $item["data"];
                if (is_numeric($co)) {
                    $ids_to_fetch[] = $co;
                }
            }

            $fetched_map = [];
            if (!empty($ids_to_fetch)) {
                $fetchData = [
                    "key" => $order["api_key"],
                    "action" => "status",
                    "orders" => implode(",", $ids_to_fetch),
                ];
                $fetchedRef = $smmapi->action($fetchData, $order["api_url"]);
                if ($fetchedRef) {
                    foreach ($fetchedRef as $fid => $fdata) {
                        $fdata["id"] = $fid;
                        $fetched_map[$fid] = $fdata;
                    }
                }
            }

            // Prepare subscription_logs insert ONCE outside the loop
            $logInsert = $conn->prepare(
                "INSERT INTO subscription_logs (subscription_id, post_url, post_type, created_at) VALUES (:sub_id, :url, :post_type, NOW())",
            );

            // Now process each child order
            foreach ($all_child_orders as $item) {
                $child = $item["data"];
                $post_type_label = $item["post_type"]; // 'new' or 'old'

                // Resolve raw IDs to objects using fetched_map
                if (is_numeric($child) && isset($fetched_map[$child])) {
                    $child = $fetched_map[$child];
                } elseif (is_numeric($child)) {
                    $child = [
                        "id" => $child,
                        "status" => "pending",
                        "link" => "",
                    ];
                } elseif (!is_array($child)) {
                    continue;
                }

                $c_id = $child["id"] ?? ($child["order"] ?? 0);
                $c_link = $child["link"] ?? "";
                // S-CRON-08: normalize provider wording into the strict order_status enum.
                $childStatusMap = [
                    "pending" => "pending", "in progress" => "inprogress",
                    "inprogress" => "inprogress", "processing" => "processing",
                    "active" => "inprogress", "completed" => "completed",
                    "complete" => "completed", "partial" => "partial",
                    "canceled" => "canceled", "cancelled" => "canceled", "cancel" => "canceled",
                ];
                $c_status = $childStatusMap[strtolower(trim((string) ($child["status"] ?? "")))] ?? "pending";

                if (empty($c_id)) {
                    continue;
                }

                // Check if order already exists in orders table
                $chk = $conn->prepare(
                    "SELECT order_id FROM orders WHERE api_orderid=:rid AND subscriptions_parentid=:parent_id",
                );
                $chk->execute(["rid" => $c_id, "parent_id" => $order_id]);

                if ($chk->rowCount() > 0) {
                    // Update existing order
                    $existing = $chk->fetch(PDO::FETCH_ASSOC);
                    $conn
                        ->prepare(
                            "UPDATE orders
                             SET order_status = :st,
                                 last_check = NOW(),
                                 order_completed_at = CASE
                                     WHEN :completed_status = 'completed' THEN COALESCE(order_completed_at, NOW())
                                     ELSE NULL
                                 END
                             WHERE order_id = :oid",
                        )
                        ->execute([
                            "st" => $c_status,
                            "completed_status" => $c_status,
                            "oid" => $existing["order_id"],
                        ]);
                    debug_subs_log(
                        "Updated existing child order ID {$existing["order_id"]} (remote: $c_id, type: $post_type_label) to status: $c_status",
                    );
                } else {
                    // Create new order in orders table
                    $childApiData = [
                        "key" => $order["api_key"],
                        "action" => "status",
                        "order" => $c_id,
                    ];

                    $child_api_response = $smmapi->action(
                        $childApiData,
                        $order["api_url"],
                    );
                    debug_subs_log(
                        "Child order $c_id API response: " .
                            print_r($child_api_response, true),
                    );

                    // Exact decimal strings (money.php) for every amount below.
                    $api_charge = isset($child_api_response["charge"]) && is_numeric($child_api_response["charge"])
                        ? moneyAbs((string) $child_api_response["charge"])
                        : moneyNormalize(0);
                    $start_count = isset($child_api_response["start_count"])
                        ? (int) $child_api_response["start_count"]
                        : 0;
                    $remains = isset($child_api_response["remains"])
                        ? (int) $child_api_response["remains"]
                        : 0;
                    $child_status = $childStatusMap[strtolower(trim((string) ($child_api_response["status"] ?? "")))] ?? $c_status;

                    $svc_stmt = $conn->prepare(
                        "SELECT service_price, api_detail FROM services WHERE service_id = :sid",
                    );
                    $svc_stmt->execute(["sid" => $order["service_id"]]);
                    $service_info = $svc_stmt->fetch(PDO::FETCH_ASSOC);

                    // Retrieve custom client price if it exists, otherwise fall back to default service price
                    $priceStmt = $conn->prepare("SELECT service_price FROM clients_price WHERE service_id = :s_id AND client_id = :c_id");
                    $priceStmt->execute(["s_id" => $order["service_id"], "c_id" => $order["client_id"]]);
                    $customPrice = $priceStmt->fetchColumn();

                    $service_price = ($customPrice !== false && is_numeric($customPrice))
                        ? moneyNormalize((string) $customPrice)
                        : (is_numeric($service_info["service_price"] ?? null) ? moneyNormalize((string) $service_info["service_price"]) : moneyNormalize(0));
                    $api_detail = json_decode(
                        $service_info["api_detail"] ?? "{}",
                        true,
                    );
                    $api_rate = is_numeric($api_detail["rate"] ?? null) ? moneyNormalize((string) $api_detail["rate"]) : moneyNormalize(0);

                    // Delivered quantity estimated from the provider charge: charge * 1000 / rate.
                    $quantity = 0;
                    if (moneyCmp($api_rate, "0") > 0 && moneyCmp($api_charge, "0") > 0) {
                        $quantity = (int) moneyRound(moneyDiv(moneyMul($api_charge, 1000), $api_rate), 0);
                    }

                    $user_charge = moneyNormalize(0);
                    $userRate = $service_price;
                    // Only calculate user charge if parent order has charge=0 (not pre-charged)
                    $parent_charge = moneyNormalize(is_numeric($order["order_charge"] ?? null) ? (string) $order["order_charge"] : 0);
                    if (
                        moneyCmp($parent_charge, "0") <= 0 &&
                        moneyCmp($service_price, "0") > 0 &&
                        $quantity > 0
                    ) {

                        // Apply User Level System Discount if active
                        $levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
                        $levelModuleQuery->execute();
                        $levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);
                        if ($levelModule && (int)$levelModule["status"] === 2) {
                            $clientSpentQuery = $conn->prepare("SELECT spent FROM clients WHERE client_id = :cid LIMIT 1");
                            $clientSpentQuery->execute(["cid" => $order["client_id"]]);
                            $clientSpent = (float)$clientSpentQuery->fetchColumn();

                            $levelStmt = $conn->prepare("SELECT discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
                            $levelStmt->execute(["spent" => $clientSpent]);
                            $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
                            if ($userLevel && is_numeric($userLevel["discount_percent"]) && moneyCmp((string) $userLevel["discount_percent"], "0") > 0) {
                                $userRate = moneyPercentOff($userRate, (string) $userLevel["discount_percent"]);
                            }
                        }
                        // Same formula as order placement: discounted rate / 1000 * quantity, rounded once.
                        $user_charge = moneyPerThousand($userRate, $quantity);
                    } elseif (moneyCmp($parent_charge, "0") > 0) {
                        debug_subs_log(
                            "Skipping child charge deduction - parent order #{$order["order_id"]} already charged {$parent_charge}",
                        );
                    }

                    debug_subs_log(
                        "Child $c_id: api_charge=$api_charge, api_rate=$api_rate, quantity=$quantity, user_charge=$user_charge, parent_charge=$parent_charge, start_count=$start_count, type=$post_type_label",
                    );

                    // --- ATOMIC TRANSACTION: balance deduction + child order insertion ---
                    // Uses row-level locking (SELECT ... FOR UPDATE) and a re-check
                    // to prevent double-charging on crash/retry.
                    $conn->beginTransaction();
                    try {
                        if (moneyCmp($user_charge, "0") > 0) {
                            // Lock client row to prevent concurrent balance deductions
                            $lockStmt = $conn->prepare(
                                "SELECT balance, balance_type, debit_limit FROM clients WHERE client_id = :cid FOR UPDATE",
                            );
                            $lockStmt->execute(["cid" => $order["client_id"]]);
                            $lockedClient = $lockStmt->fetch(PDO::FETCH_ASSOC) ?: ["balance" => "0", "balance_type" => 2, "debit_limit" => "0"];
                            if (!moneyWalletCanPay($lockedClient, $user_charge)) {
                                // S-CRON-07: never drop a delivered post. Record the delivery,
                                // flag the parent for admin follow-up, skip the charge.
                                $insufficientFlagged = true;
                                $user_charge = moneyNormalize(0);
                                $conn
                                    ->prepare(
                                        "INSERT INTO client_report SET client_id = :cid, action = :a, report_ip = 'cron', report_date = NOW()",
                                    )
                                    ->execute([
                                        "cid" => $order["client_id"],
                                        "a" => "Unpaid subscription delivery flagged (order #" . $order_id . ") — insufficient balance.",
                                    ]);
                                debug_subs_log(
                                    "Insufficient balance for #$order_id child $c_id — delivery recorded, charge skipped.",
                                );
                            } else {
                                $conn
                                    ->prepare(
                                        "UPDATE clients SET balance = balance - :charge1, spent = spent + :charge2 WHERE client_id = :cid",
                                    )
                                    ->execute([
                                        "charge1" => $user_charge,
                                        "charge2" => $user_charge,
                                        "cid" => $order["client_id"],
                                    ]);

                                // S-CRON-11: ledger row for every cron balance mutation.
                                $conn
                                    ->prepare(
                                        "INSERT INTO client_report SET client_id = :cid, action = :a, report_ip = 'cron', report_date = NOW()",
                                    )
                                    ->execute([
                                        "cid" => $order["client_id"],
                                        "a" => $user_charge . " charged for subscription delivery (order #" . $order_id . ").",
                                    ]);

                                debug_subs_log(
                                    "Deducted $user_charge from client {$order["client_id"]}.",
                                );
                            }
                        }

                        // Re-check for duplicate (race condition guard)
                        $recheck = $conn->prepare(
                            "SELECT order_id FROM orders WHERE api_orderid=:rid AND subscriptions_parentid=:parent_id FOR UPDATE",
                        );
                        $recheck->execute([
                            "rid" => $c_id,
                            "parent_id" => $order_id,
                        ]);
                        if ($recheck->rowCount() > 0) {
                            // Another process already inserted this child — roll back charge
                            $conn->rollBack();
                            debug_subs_log(
                                "Child $c_id was already inserted by another process (race). Skipping.",
                            );
                            continue;
                        }

                        $insert = $conn->prepare("INSERT INTO orders SET
                            client_id=:c_id,
                            service_id=:s_id,
                            api_orderid=:api_orderid,
                            order_url=:url,
                            order_quantity=:quantity,
                            order_charge=:charge,
                            order_start=:start,
                            order_remains=:remains,
                            order_status=:status,
                            order_error=:error,
                            order_detail='',
                            order_extras='',
                            order_profit=0,
                            order_create=NOW(),
                            order_completed_at=:completed_at,
                            order_api=:api,
                            api_serviceid=:api_serviceid,
                            api_charge=:api_charge,
                            subscriptions_type=:sub_type,
                            subscriptions_parentid=:parent_id,
                            dripfeed=1,
                            last_check=NOW()
                        ");

                        $insert->execute([
                            "c_id" => $order["client_id"],
                            "s_id" => $order["service_id"],
                            "api_orderid" => $c_id,
                            "url" => $c_link,
                            "quantity" => $quantity,
                            "charge" => $user_charge,
                            "start" => $start_count,
                            "remains" => $remains,
                            "status" => $child_status,
                            "error" => "-",
                            "completed_at" =>
                                $child_status === "completed"
                                    ? date("Y-m-d H:i:s")
                                    : null,
                            "api" => $order["order_api"],
                            "api_serviceid" => $order["api_serviceid"],
                            "api_charge" => $api_charge,
                            "sub_type" => $order["subscriptions_type"],
                            "parent_id" => $order_id,
                        ]);

                        $new_order_id = $conn->lastInsertId();

                        // Track child order in subscription_logs with correct post_type
                        $dupeLogUrl = !empty($c_link)
                            ? $c_link
                            : "api_child_" . $c_id;
                        $dupeLogCheck = $conn->prepare(
                            "SELECT id FROM subscription_logs WHERE subscription_id = :sub_id AND post_url = :url LIMIT 1",
                        );
                        $dupeLogCheck->execute([
                            "sub_id" => $order_id,
                            "url" => $dupeLogUrl,
                        ]);
                        if (!$dupeLogCheck->fetch()) {
                            $logInsert->execute([
                                "sub_id" => $order_id,
                                "url" => $dupeLogUrl,
                                "post_type" => $post_type_label,
                            ]);
                        }

                        $conn->commit();
                        debug_subs_log(
                            "Created new child order ID $new_order_id for remote ID $c_id (qty: $quantity, charge: $user_charge, type: $post_type_label)",
                        );
                    } catch (Exception $txEx) {
                        $conn->rollBack();
                        debug_subs_log(
                            "Transaction failed for child $c_id: " . $txEx->getMessage(),
                        );
                        // Continue to next child — this one will be retried on next cron run
                    }
                }
            }
        }
        // --- END SYNC ---

        // Count actual child orders created vs expected using subscription_logs for accuracy
        $expected_old = (int) $order["subscriptions_old_posts"];
        $expected_new = (int) $order["subscriptions_posts"];

        $logCountsStmt = $conn->prepare("
            SELECT
                SUM(CASE WHEN post_type = 'old' THEN 1 ELSE 0 END) as old_done,
                SUM(CASE WHEN post_type = 'new' THEN 1 ELSE 0 END) as new_done,
                COUNT(*) as total_done
            FROM subscription_logs
            WHERE subscription_id = :sid
        ");
        $logCountsStmt->execute(["sid" => $order_id]);
        $logCounts = $logCountsStmt->fetch(PDO::FETCH_ASSOC);
        $old_done = (int) ($logCounts["old_done"] ?? 0);
        $new_done = (int) ($logCounts["new_done"] ?? 0);
        $total_done = (int) ($logCounts["total_done"] ?? 0);

        $actual_count_stmt = $conn->prepare(
            "SELECT COUNT(*) FROM orders WHERE subscriptions_parentid = :parent_id AND order_status NOT IN ('canceled', 'cancelled')",
        );
        $actual_count_stmt->execute(["parent_id" => $order_id]);
        $actual_count = (int) $actual_count_stmt->fetchColumn();

        debug_subs_log(
            "Order #$order_id: Expected old=$expected_old new=$expected_new, Logs old=$old_done new=$new_done, Orders=$actual_count",
        );

        // Map status - but only mark completed if ALL child orders exist
        $new_status = $order["subscriptions_status"]; // Default to current

        if (in_array($remote_status, ["completed", "finished", "complete"])) {
            // Only mark as completed if BOTH old and new post limits are satisfied
            if (
                $old_done >= $expected_old &&
                $new_done >= $expected_new &&
                $expected_old + $expected_new > 0
            ) {
                $new_status = "completed";
                // Sync subscriptions_delivery with actual log counts
                $conn
                    ->prepare(
                        "UPDATE orders SET subscriptions_delivery = :delivery WHERE order_id = :oid",
                    )
                    ->execute(["delivery" => $total_done, "oid" => $order_id]);
                debug_subs_log(
                    "Both limits reached (old=$old_done/$expected_old, new=$new_done/$expected_new) - marking as completed",
                );
            } else {
                // Keep as active until limits are reached
                $new_status = "active";
                // Sync subscriptions_delivery
                $conn
                    ->prepare(
                        "UPDATE orders SET subscriptions_delivery = :delivery WHERE order_id = :oid",
                    )
                    ->execute(["delivery" => $total_done, "oid" => $order_id]);
                debug_subs_log(
                    "API says completed but limits not met (old=$old_done/$expected_old, new=$new_done/$expected_new) - keeping active",
                );
            }
        } elseif (
            in_array($remote_status, ["canceled", "cancelled", "cancel"])
        ) {
            $new_status = "canceled";
        } elseif (in_array($remote_status, ["expired", "expire"])) {
            $new_status = "expired";
        } elseif (in_array($remote_status, ["paused", "pause"])) {
            $new_status = "paused";
        } elseif (
            in_array($remote_status, [
                "active",
                "processing",
                "inprogress",
                "in progress",
            ])
        ) {
            // Never resurrect a paused subscription: pause is enforced locally.
            $new_status = $order["subscriptions_status"] === "paused" ? "paused" : "active";
        }

        // S-CRON-07: a delivery that could not be billed keeps the parent flagged for admins.
        if ($insufficientFlagged) {
            $new_status = "limit";
        }

        // Logic for Canceled/Expired/Completed - if changed from Active
        if ($new_status !== $order["subscriptions_status"]) {
            $update = $conn->prepare(
                "UPDATE orders SET subscriptions_status = :status, last_check = NOW() WHERE order_id = :id",
            );
            $update->execute(["status" => $new_status, "id" => $order_id]);
            debug_subs_log("Order #$order_id updated to $new_status");
            Logger::cron("Subscription status changed", [
                "order_id" => $order_id,
                "status" => $new_status,
            ]);

            // Refund logic if canceled?
            // Usually we only refund if it was canceled by provider.
            // But doing automated refunds can be risky if logic isn't perfect.
            // For now, users can handle refunds manually or request that feature.
        } else {
            // Just update last check
            $conn
                ->prepare(
                    "UPDATE orders SET last_check = NOW() WHERE order_id = :id",
                )
                ->execute(["id" => $order_id]);
        }
    } catch (Exception $e) {
        debug_subs_log("Exception for #$order_id: " . $e->getMessage());
    }
}

Logger::cron("Check subs status completed", [
    "orders_checked" => count($orders ?? []),
]);
