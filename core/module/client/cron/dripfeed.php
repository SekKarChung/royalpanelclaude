<?php
// /core/module/client/cron/dripfeed.php
header("Content-Type: text/plain");

$rootPath = dirname(__FILE__, 5);
$configPath = $rootPath . "/int/config.php";
if (!is_file($configPath)) {
    http_response_code(500);
    exit("Config missing");
}
$config = require $configPath;

if (
    empty($_GET["key"]) ||
    $_GET["key"] !== ($config["cron_secret_key"] ?? null)
) {
    http_response_code(401);
    exit("Unauthorized access");
}

try {
    $db = $config["db"];
    $dsn =
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4");
    $pdo = new PDO($dsn, $db["user"], $db["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit("DB error");
}

// S-CRON-04: keep SQL NOW() in the same timezone PHP writes timestamps in (APP_TIMEZONE).
$pdo->exec("SET time_zone = '" . date('P') . "'");

/* Quick ack so cron-job.org doesn't wait */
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
Logger::cron("Starting dripfeed");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

require_once __DIR__ . "/smmapi.php";
require_once __DIR__ . "/../../../lib/neworder_page.php";
if (!class_exists("SMMApi")) {
    http_response_code(500);
    exit("SMMApi missing");
}
$smmapi = new SMMApi();

/* ————— Tuneables ————— */
$BATCH_LIMIT = 25; // how many parent dripfeeds to process per run
$HARD_RUNTIME = 12; // seconds: stop early if we run long

$deadline = microtime(true) + $HARD_RUNTIME;

/* Pull only parents that are due now */
$sql = "
  SELECT
    o.order_id, o.client_id, o.service_id, o.order_api,
    o.order_url, o.order_quantity, o.dripfeed_interval,
    o.dripfeed_delivery, o.dripfeed_runs, o.dripfeed_totalcharges,
    o.order_extras, o.last_error,
    s.service_package,
    sa.api_key, sa.api_url, sa.api_type, o.api_serviceid
  FROM orders o
  JOIN services s    ON s.service_id = o.service_id
  JOIN service_api sa ON sa.id       = o.order_api
  WHERE o.dripfeed = 2
    AND o.dripfeed_status = 'active'
    AND o.dripfeed_delivery <= o.dripfeed_runs - 1
    AND TIMESTAMPDIFF(SECOND, o.last_check, NOW()) >= (o.dripfeed_interval * 60)
  ORDER BY o.last_check ASC
  LIMIT :lim
";
$stmt = $pdo->prepare($sql);
$stmt->bindValue(":lim", $BATCH_LIMIT, PDO::PARAM_INT);
$stmt->execute();
$parents = $stmt->fetchAll();

if (!$parents) {
    exit();
}

/* Prepared statements */
$claim = $pdo->prepare("
  UPDATE orders
     SET last_check = NOW()
   WHERE order_id = :id
     AND dripfeed_status = 'active'
     AND dripfeed_delivery <= dripfeed_runs - 1
     AND TIMESTAMPDIFF(SECOND, last_check, NOW()) >= (dripfeed_interval * 60)
");
$incDelivery = $pdo->prepare("
  UPDATE orders
     SET dripfeed_status = CASE
             WHEN dripfeed_delivery + 1 >= dripfeed_runs THEN 'completed'
             ELSE dripfeed_status
         END,
         dripfeed_delivery = dripfeed_delivery + 1,
         last_error = 0,
         order_error = '-'
   WHERE order_id = :id AND dripfeed_status = 'active' AND dripfeed_delivery < dripfeed_runs
");
$insertChild = $pdo->prepare("
  INSERT INTO orders
    (order_error, order_detail, client_id, api_orderid,
     service_id, order_quantity, order_charge, order_url,
     order_create, order_extras, last_check, order_api, api_serviceid,
     dripfeed_id, api_charge, api_currencycharge, order_profit,
     order_status, subscriptions_type, dripfeed, dripfeed_status)
  VALUES
    ('-', :detail, :client_id, :api_orderid,
     :service_id, :qty, :charge, :url,
     :created, :extras, :last_check, :order_api, :api_serviceid,
     :dripfeed_id, :api_charge, :cur_rate, :profit,
     'pending', 1, 1, 'active')
");

/* Process loop */
foreach ($parents as $p) {
    if (microtime(true) > $deadline) {
        break;
    }

    // Claim atomically; if 0 rows affected, someone else took it
    if (
        !$claim->execute(["id" => $p["order_id"]]) ||
        $claim->rowCount() === 0
    ) {
        continue;
    }

    // Decode extras for provider quantity
    $extras = neworderDecodeOrderExtras((string) $p["order_extras"]);
    $providerQuantity = max(
        1,
        (int) ($extras["provider_quantity"] ?? $p["order_quantity"]),
    );

    $apiOrderId = "";
    $errTxt = "-";
    $detail = [];

    try {
        // One API call: add
        if ((int) $p["api_type"] === 1) {
            $apiParams = [
                "key" => $p["api_key"],
                "action" => "add",
                "service" => $p["api_serviceid"],
                "link" => $p["order_url"],
                "quantity" => $providerQuantity,
            ];
            $res = $smmapi->action($apiParams, $p["api_url"]);

            $detail = is_object($res)
                ? json_decode(json_encode($res), true)
                : (is_array($res)
                    ? $res
                    : ["raw" => $res]);
            if (!empty($detail["order"])) {
                $apiOrderId = (string) $detail["order"];
            } elseif (!empty($detail["error"])) {
                $errTxt = (string) $detail["error"];
            } else {
                $errTxt = "unknown_response";
            }
        } elseif ((int) $p["api_type"] === 3) {
            $apiParams = [
                "key" => $p["api_key"],
                "action" => "add",
                "service" => $p["api_serviceid"],
                "link" => $p["order_url"],
                "quantity" => $providerQuantity,
            ];
            $res = $smmapi->action($apiParams, $p["api_url"]);

            $detail = is_object($res)
                ? json_decode(json_encode($res), true)
                : (is_array($res)
                    ? $res
                    : ["raw" => $res]);
            $apiOrderId = (string) ($detail["order"] ?? "");
            $errTxt = $apiOrderId
                ? "-"
                : (string) ($detail["error"] ?? "unknown_response");
        } else {
            $errTxt = "unsupported_api_type";
            $detail = ["error" => $errTxt];
        }
    } catch (Throwable $e) {
        $errTxt = "exception: " . $e->getMessage();
        $detail = ["error" => $errTxt];
    }

    // Failure guard: do not insert child when provider returned no order ID
    if ($apiOrderId === "") {
        $pdo->beginTransaction();
        try {
            $lockRow = $pdo->prepare(
                "SELECT client_id, order_charge, dripfeed_runs, dripfeed_delivery, dripfeed_status
                   FROM orders WHERE order_id = :id FOR UPDATE"
            );
            $lockRow->execute(["id" => $p["order_id"]]);
            $row = $lockRow->fetch(PDO::FETCH_ASSOC);
            if ($row && $row["dripfeed_status"] === "active") {
                $pdo->prepare(
                    "UPDATE orders
                        SET dripfeed_status = CASE WHEN last_error + 1 >= 3 THEN 'canceled' ELSE dripfeed_status END,
                            last_error = last_error + 1, order_error = :error, last_check = NOW()
                      WHERE order_id = :id"
                )->execute(["error" => substr($errTxt, 0, 255), "id" => $p["order_id"]]);
                $state = $pdo->prepare("SELECT last_error, dripfeed_status FROM orders WHERE order_id = :id");
                $state->execute(["id" => $p["order_id"]]);
                $state = $state->fetch(PDO::FETCH_ASSOC);
                $runs = (int) $row["dripfeed_runs"];
                $remaining = max(0, $runs - (int) $row["dripfeed_delivery"]);
                if ($state && $state["dripfeed_status"] === "canceled" && $runs > 0
                    && $remaining > 0 && (float) $row["order_charge"] > 0) {
                    $refund = round((float) $row["order_charge"] / $runs * $remaining, 4);
                    $pdo->prepare(
                        "UPDATE clients SET balance = balance + :b, spent = spent - :s WHERE client_id = :cid"
                    )->execute(["b" => $refund, "s" => $refund, "cid" => (int) $row["client_id"]]);
                    $pdo->prepare(
                        "INSERT INTO client_report SET client_id = :cid, action = :a, report_ip = 'cron', report_date = NOW()"
                    )->execute([
                        "cid" => (int) $row["client_id"],
                        "a" => $refund . " refunded for auto-canceled drip-feed #" . (int) $p["order_id"] . ".",
                    ]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            Logger::cron("dripfeed_failure_refund_error", ["order_id" => (int) $p["order_id"], "error" => $e->getMessage()]);
        }
        continue;
    }

    // Per-run charge: total / planned runs; status cron will update api_charge later
    $perRunPrice = 0.0;
    if (
        is_numeric($p["dripfeed_totalcharges"]) &&
        is_numeric($p["dripfeed_runs"]) &&
        (float) $p["dripfeed_runs"] > 0
    ) {
        $perRunPrice =
            (float) $p["dripfeed_totalcharges"] / (float) $p["dripfeed_runs"];
    }

    $pdo->beginTransaction();
    try {
        $childOrderData = [
            "detail" => json_encode($detail, JSON_UNESCAPED_UNICODE),
            "client_id" => $p["client_id"],
            "api_orderid" => $apiOrderId,
            "service_id" => $p["service_id"],
            "qty" => (int) $p["order_quantity"],
            "charge" => $perRunPrice,
            "url" => $p["order_url"],
            "created" => date("Y-m-d H:i:s"),
            "extras" => "",
            "last_check" => date("Y-m-d H:i:s"),
            "order_api" => $p["order_api"],
            "api_serviceid" => $p["api_serviceid"],
            "dripfeed_id" => $p["order_id"],
            "api_charge" => 0,
            "cur_rate" => 1,
            "profit" => 0,
        ];
        $insertChild->execute($childOrderData);

        $incDelivery->execute(["id" => $p["order_id"]]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        // Mark parent as canceled to prevent duplicate provider orders on retry
        $pdo->prepare(
            "UPDATE orders
         SET dripfeed_status='canceled',
             order_error='child_persist_failed',
             order_detail=:detail,
             last_check=NOW()
         WHERE order_id=:id",
        )->execute([
            "detail" => json_encode(
                [
                    "provider_order_id" => $apiOrderId,
                    "provider_response" => $detail,
                    "database_error" => substr($e->getMessage(), 0, 255),
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ),
            "id" => $p["order_id"],
        ]);
    }
}

Logger::cron("Dripfeed completed", ["parents_processed" => count($parents)]);
