<?php
// /core/module/client/cron/site_orders.php
require_once "smmapi.php";

/* ---------- quick HEAD handler ---------- */
header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

/* ---------- load config ---------- */
$main_config = require_once __DIR__ . "/../../../../int/config.php";
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

/* ---------- DB connect ---------- */
$db = $main_config["db"];
try {
    $dsn =
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db["user"], $db["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit(1);
}

/* ---------- fast ACK ---------- */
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
Logger::cron("Starting site_orders");

/* ---------- knobs ---------- */
$HARD_RUNTIME = 12; // seconds of work after ACK
$deadline = microtime(true) + $HARD_RUNTIME;
$BATCH_LIMIT = max(1, min(200, (int) ($_GET["limit"] ?? 30))); // allow ?limit=.., default 30

/* ---------- single-instance lock ---------- */
require_once __DIR__ . "/cron_lock.php";
$siteLock = new CronLock("site_orders");
if (!$siteLock->acquire()) {
    exit(); // Another instance is already running
}

/* ---------- stale claim recovery ---------- */
// Reclaim orders stuck un-checked for >5 minutes
$conn->exec("
  UPDATE orders
     SET last_check = DATE_SUB(NOW(), INTERVAL 4 MINUTE)
   WHERE last_check < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
     AND order_status IN ('pending','inprogress','processing')
");

/* ---------- fetch a small, ordered batch that actually has api_orderid ---------- */
$sql = "
SELECT
  o.*,
  s.service_id       AS service_id,
  s.service_api      AS api_id,
  c.balance          AS client_balance,
  c.spent            AS client_spent,
  sa.id              AS sa_id,
  sa.api_url, sa.api_key, sa.api_type
FROM orders o
JOIN clients     c  ON c.client_id     = o.client_id
JOIN services    s  ON s.service_id    = o.service_id
LEFT JOIN categories cat ON cat.category_id = s.category_id
JOIN service_api sa ON sa.id           = o.order_api
WHERE o.dripfeed = :drip
  AND o.subscriptions_type = :subs
  AND o.order_error = '-'
  AND o.order_status IN ('pending','inprogress','processing')
  AND o.api_orderid IS NOT NULL AND o.api_orderid <> ''
ORDER BY o.last_check ASC
LIMIT {$BATCH_LIMIT}";
$ordersStmt = $conn->prepare($sql);
$ordersStmt->execute(["drip" => 1, "subs" => 1]);
$orders = $ordersStmt->fetchAll();
if (!$orders) {
    exit();
}

$smmapi = new SMMApi(); // ensure smmapi.php has strict curl timeouts

/* ---------- claim + reusable statements ---------- */
$claim = $conn->prepare("
  UPDATE orders
     SET last_check = NOW()
   WHERE order_id = :id
     AND (last_check IS NULL OR last_check < (NOW() - INTERVAL 5 SECOND))
");

$updOrder = $conn->prepare("
  UPDATE orders
     SET order_start   = :start,
         order_remains = :remains,
         order_status  = :status,
         order_detail  = :detail,
         order_charge  = :charge,
         api_charge    = :api_charge,
         order_profit       = :order_profit,
         last_check         = :checktime,
         order_completed_at = :completed_at
   WHERE order_id = :id
");

$updClient = $conn->prepare(
    "UPDATE clients SET balance = balance + :delta1, spent = spent - :delta2 WHERE client_id = :cid",
);

/* ---------- main loop ---------- */
foreach ($orders as $order) {
    if (microtime(true) > $deadline) {
        break;
    }

    // claim row atomically via order_detail field
    if (
        !$claim->execute(["id" => $order["order_id"]]) ||
        $claim->rowCount() === 0
    ) {
        continue; // another process claimed it first
    }

    // only api_type 1 handled here (same as your original)
    if ((int) $order["api_type"] !== 1) {
        continue;
    }

    // provider call
    try {
        $res = $smmapi->action(
            [
                "key" => $order["api_key"],
                "action" => "status",
                "order" => $order["api_orderid"],
            ],
            $order["api_url"],
        );
    } catch (Throwable $e) {
        continue;
    }

    if (is_object($res)) {
        $res = json_decode(json_encode($res), true);
    }

    $api_charge = (float) ($res["charge"] ?? 0);
    $start = (int) ($res["start_count"] ?? 0);
    $remains = (int) ($res["remains"] ?? 0);
    $rawStatus = (string) ($res["status"] ?? "");
    $statu = strtolower(str_replace(" ", "", $rawStatus));

    // clamp remains
    $qty = (int) $order["order_quantity"];
    if ($remains < 0) {
        $remains = 0;
    }
    if ($qty > 0 && $remains > $qty) {
        $remains = $qty;
    }

    $now = date("Y-m-d H:i:s");
    $detail = json_encode($res, JSON_UNESCAPED_UNICODE);
    $profit = (float) $order["api_currencycharge"] * $api_charge;

    if ($statu === "canceled" || $statu === "cancel") {
        try {
            $conn->beginTransaction();
            $lockStmt = $conn->prepare("SELECT order_status FROM orders WHERE order_id = :id FOR UPDATE");
            $lockStmt->execute(["id" => $order["order_id"]]);
            if (!in_array($lockStmt->fetchColumn(), ["pending", "inprogress", "processing"], true)) {
                $conn->rollBack();
                continue; // already finalised (e.g. by admin cancel): never refund twice
            }
            // Atomic refund: balance += order_charge, spent -= order_charge
            $ok1 = $updClient->execute([
                "delta1" => $order["order_charge"],
                "delta2" => $order["order_charge"],
                "cid" => $order["client_id"],
            ]);
            $ok2 = $updOrder->execute([
                "start" => $start,
                "remains" => $remains,
                "status" => "canceled",
                "detail" => $detail,
                "charge" => 0,
                "api_charge" => 0,
                "order_profit" => 0,
                "checktime" => $now,
                "completed_at" => null,
                "id" => $order["order_id"],
            ]);
            if ($ok1 && $ok2) {
                $conn->commit();
            } else {
                $conn->rollBack();
            }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
        }
    } elseif ($statu === "complete" || $statu === "completed") {
        try {
            $updOrder->execute([
                "start" => $start,
                "remains" => 0,
                "status" => "completed",
                "detail" => $detail,
                "charge" => $order["order_charge"],
                "api_charge" => $api_charge,
                "order_profit" => $profit,
                "checktime" => $now,
                "completed_at" => $order["order_completed_at"] ?: $now,
                "id" => $order["order_id"],
            ]);
        } catch (Throwable $e) {
        }
    } elseif (in_array($statu, ["pending", "inprogress", "processing"], true)) {
        try {
            $updOrder->execute([
                "start" => $start,
                "remains" => $remains,
                "status" => $statu,
                "detail" => $detail,
                "charge" => $order["order_charge"],
                "api_charge" => $api_charge,
                "order_profit" => $profit,
                "checktime" => $now,
                "completed_at" => null,
                "id" => $order["order_id"],
            ]);
        } catch (Throwable $e) {
        }
    } elseif ($statu === "partial") {
        try {
            $conn->beginTransaction();
            $lockStmt = $conn->prepare("SELECT order_status FROM orders WHERE order_id = :id FOR UPDATE");
            $lockStmt->execute(["id" => $order["order_id"]]);
            if (!in_array($lockStmt->fetchColumn(), ["pending", "inprogress", "processing"], true)) {
                $conn->rollBack();
                continue; // already finalised (e.g. by admin cancel): never refund twice
            }

            if ((int) $order["service_package"] === 2) {
                // Fixed package pricing — refund per-item cost
                // Package 2 charge is the fixed price; order_quantity = package size
                $pkgQty = max(1, (int) $order["order_quantity"]);
                $return_price =
                    ((float) $order["order_charge"] / $pkgQty) * $remains;
            } else {
                $return_price =
                    $qty > 0
                        ? ((float) $order["order_charge"] / $qty) * $remains
                        : 0.0;
            }
            if ($return_price < 0) {
                $return_price = 0.0;
            }

            $ok1 = $updClient->execute([
                "delta1" => $return_price,
                "delta2" => $return_price,
                "cid" => $order["client_id"],
            ]);
            $ok2 = $updOrder->execute([
                "start" => $start,
                "remains" => $remains,
                "status" => "partial",
                "detail" => $detail,
                "charge" => (float) $order["order_charge"] - $return_price,
                "api_charge" => $api_charge,
                "order_profit" => $profit,
                "checktime" => $now,
                "completed_at" => null,
                "id" => $order["order_id"],
            ]);

            if ($ok1 && $ok2) {
                $conn->commit();
            } else {
                $conn->rollBack();
            }
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
        }
    }
}

Logger::cron("Site orders completed", ["orders_processed" => count($orders)]);
