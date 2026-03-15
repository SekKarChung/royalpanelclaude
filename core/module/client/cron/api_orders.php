<?php
// /home/ckkstore/public_html/core/module/client/cron/api_orders.php
require_once 'smmapi.php';

// If you submit to api_type=3 providers, make sure this class is loaded:
if (!class_exists('socialsmedia_api') && is_file(__DIR__ . '/socialsmedia_api.php')) {
    require_once __DIR__ . '/socialsmedia_api.php';
}

// Quick HEAD handler (cron-job.org sometimes probes with HEAD)
header('Content-Type: text/plain');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    echo "OK\n";
    exit;
}

// LOAD the main website config file
$main_config = require_once __DIR__ . '/../../../../int/config.php';

// Security check for cron execution
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

$db_config = $main_config['db'];

// ESTABLISH a new database connection for this cron script
try {
    $dsn = "mysql:host={$db_config['host']};dbname={$db_config['name']};charset=" . ($db_config['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db_config['user'], $db_config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('api_orders.php DB connect failed: ' . $e->getMessage());
    http_response_code(500);
    exit(1);
}

// Fast ACK so cron-job.org sees success immediately
echo "OK\n";
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else { @ob_flush(); @flush(); }

// --- helpers ---
$smmapi = new SMMApi();
$fapi   = class_exists('socialsmedia_api') ? new socialsmedia_api() : null;

// Very important: ensure SMMApi (and socialsmedia_api) set curl timeouts internally:
// CURLOPT_CONNECTTIMEOUT=5, CURLOPT_TIMEOUT=12, CURLOPT_IPRESOLVE=V4, HTTP/1.1, UA.

$HARD_RUNTIME = 12;                        // seconds of work after ACK
$deadline     = microtime(true) + $HARD_RUNTIME;

// Query for queued orders (kept EXACTLY like your original)
$orders = $conn->prepare("
  SELECT *,
         services.service_id AS service_id,
         services.service_api AS api_id
  FROM orders
  INNER JOIN clients     ON clients.client_id  = orders.client_id
  INNER JOIN services    ON services.service_id= orders.service_id
  LEFT  JOIN categories  ON categories.category_id = services.category_id
  INNER JOIN service_api ON service_api.id     = services.service_api
  WHERE orders.dripfeed = :dripfeed
    AND orders.subscriptions_type = :subs
    AND orders.order_error = :error
    AND orders.order_detail = :detail
    AND (orders.order_status = 'pending' OR orders.order_status = 'awaiting')
  LIMIT 10
");

try {
    $orders->execute([
        "dripfeed" => 1,
        "subs"     => 1,
        "detail"   => "cronpending",
        "error"    => "-"
    ]);
    $orders = $orders->fetchAll();
} catch (Exception $e) {
    // fail quietly for this run
    exit(1);
}

if (!$orders) {
    exit(0);
}

foreach ($orders as $order) {
    if (microtime(true) > $deadline) break; // hard stop to keep runs short

    // Claim the row to avoid double processing
    try {
        $claim = $conn->prepare("
            UPDATE orders
               SET order_detail='cronprocessing',
                   last_check=:ts
             WHERE order_id=:id
               AND order_detail='cronpending'
        ");
        $claimed = $claim->execute(['ts' => date('Y-m-d H:i:s'), 'id' => $order['order_id']]);
        if (!$claimed || $claim->rowCount() === 0) {
            continue; // Another process got it
        }
    } catch (Exception $e) {
        continue;
    }

    // Get user details (kept)
    $userStmt = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
    $userStmt->execute(["id" => $order["client_id"]]);
    $user = $userStmt->fetch();
    if (!$user) continue;

    // Prepare fields
    $start_count     = (int)($order["order_start"] ?? 0);  // was undefined before
    $price           = (float)$order["order_charge"];
    $clientBalance   = (float)$user["balance"];
    $clientSpent     = (float)$user["spent"];
    $balance_type    = $order["balance_type"];
    $balance_limit   = $order["debit_limit"];
    $link            = $order["order_url"];
    $qty             = max(1, (int)$order["order_quantity"]); // guard: providers reject 0

    $error     = "-";
    $order_id  = "";
    $api_charge= 0.0;   // we no longer fetch status/balance here
    $currencycharge = 1.0;

    // One transaction per order (kept)
    $conn->beginTransaction();
    try {
        if ((int)$order["api_type"] == 1) {
            // Standard SMM API
            if ($order["service_package"] == 1 || $order["service_package"] == 2) {
                $get_order = $smmapi->action([
                    'key'     => $order["api_key"],
                    'action'  => 'add',
                    'service' => $order["api_service"],
                    'link'    => $order["order_url"],
                    'quantity'=> $qty
                ], $order["api_url"]);
                // normalize to array
                if (is_object($get_order)) $get_order = json_decode(json_encode($get_order), true);

                if (!isset($get_order['order'])) {
                    $error    = json_encode($get_order, JSON_UNESCAPED_UNICODE);
                    $order_id = "";
                } else {
                    $error    = "-";
                    $order_id = (string)$get_order['order'];
                }
            } elseif ($order["service_package"] == 3) {
                // Custom comments
                $comments = json_decode($order["order_extras"], true);
                $comments = (isset($comments['comments']) && is_array($comments['comments'])) ? $comments['comments'] : [];
                $get_order = $smmapi->action([
                    'key'      => $order["api_key"],
                    'action'   => 'add',
                    'service'  => $order["api_service"],
                    'link'     => $order["order_url"],
                    'comments' => $comments
                ], $order["api_url"]);
                if (is_object($get_order)) $get_order = json_decode(json_encode($get_order), true);

                if (!isset($get_order['order'])) {
                    $error    = json_encode($get_order, JSON_UNESCAPED_UNICODE);
                    $order_id = "";
                } else {
                    $error    = "-";
                    $order_id = (string)$get_order['order'];
                }
            }
            // NOTE: removed immediate status() and balance() calls to keep fast
            $api_charge     = 0.0;
            $currencycharge = 1.0;

        } elseif ((int)$order["api_type"] == 3 && isset($fapi)) {
            // FAPI style
            if ($order["service_package"] == 1 || $order["service_package"] == 2) {
                $get_order = $fapi->query([
                    'cmd'    => 'orderadd',
                    'token'  => $order["api_key"],
                    'apiurl' => $order["api_url"],
                    'orders' => [[
                        'service' => $order["api_service"],
                        'amount'  => $qty,
                        'data'    => $order["order_url"]
                    ]]
                ]);
                // success shape: $get_order[0][0]['id']; if error, likely ['error']
                $okId = $get_order[0][0]['id']    ?? null;
                $err  = $get_order[0][0]['error'] ?? null;

                if (!$okId || $err) {
                    $error       = json_encode($get_order, JSON_UNESCAPED_UNICODE);
                    $order_id    = "";
                    $api_charge  = 0.0;
                    $currencycharge = 1.0;
                } else {
                    $error       = "-";
                    $order_id    = (string)$okId;
                    // no immediate orderstatus/profile calls here
                    $api_charge  = 0.0;
                    $currencycharge = 1.0;
                }
            }
        }

        // Persist result (keep your original detail=json of provider response)
        $update_order = $conn->prepare("
            UPDATE orders
               SET order_start          = :start,
                   order_error          = :error,
                   api_orderid          = :orderid,
                   order_detail         = :detail,
                   api_charge           = :api_charge,
                   api_currencycharge   = :api_currencycharge,
                   order_profit         = :profit,
                   last_check           = :check
             WHERE order_id = :id
        ");
        $ok = $update_order->execute([
            "start"              => $start_count,
            "error"              => $error,
            "orderid"            => $order_id,
            "detail"             => json_encode($get_order ?? [], JSON_UNESCAPED_UNICODE),
            "api_charge"         => $api_charge,
            "api_currencycharge" => $currencycharge,
            "profit"             => $api_charge * $currencycharge,
            "check"              => date('Y-m-d H:i:s'),
            "id"                 => $order["order_id"]
        ]);

        if ($ok) { $conn->commit(); }
        else     { $conn->rollBack(); }

    } catch (Throwable $e) {
        $conn->rollBack();
        // Leave record in a retryable state:
        // put it back to cronpending so next run can try again
        $conn->prepare("UPDATE orders SET order_detail='cronpending', order_error=:err, last_check=:chk WHERE order_id=:id")
             ->execute([
                 'err' => substr('exception: '.$e->getMessage(), 0, 255),
                 'chk' => date('Y-m-d H:i:s'),
                 'id'  => $order['order_id'],
             ]);
    }
}
