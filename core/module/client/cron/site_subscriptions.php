<?php
// /core/module/client/cron/site_subscriptions.php
require_once 'smmapi.php';

header('Content-Type: text/plain');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    echo "OK\n";
    exit;
}

$main_config = require_once __DIR__ . '/../../../../int/config.php';
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

$db = $main_config['db'];
try {
    $dsn  = "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit(1);
}

echo "OK\n";
if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } else { @ob_flush(); @flush(); }

$HARD_RUNTIME = 12;
$deadline     = microtime(true) + $HARD_RUNTIME;
$BATCH_LIMIT  = max(1, min(200, (int)($_GET['limit'] ?? 30)));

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
JOIN service_api sa ON sa.id           = o.order_api
WHERE o.subscriptions_type = :subs
  AND o.order_error = '-'
  AND o.subscriptions_status IN ('active', 'paused')
  AND o.api_orderid IS NOT NULL AND o.api_orderid <> ''
ORDER BY o.last_check ASC
LIMIT {$BATCH_LIMIT}";

$ordersStmt = $conn->prepare($sql);
$ordersStmt->execute(['subs' => 2]);
$orders = $ordersStmt->fetchAll();
if (!$orders) exit;

$smmapi = new SMMApi();

$claim = $conn->prepare("
  UPDATE orders
     SET last_check = NOW()
   WHERE order_id = :id
     AND (last_check IS NULL OR last_check < (NOW() - INTERVAL 5 SECOND))
");

$updOrder = $conn->prepare("
  UPDATE orders
     SET subscriptions_status  = :status,
         order_detail  = :detail,
         last_check    = :checktime
   WHERE order_id = :id
");

$updClient = $conn->prepare("UPDATE clients SET balance=:balance, spent=:spent WHERE client_id=:cid");

foreach ($orders as $order) {
    if (microtime(true) > $deadline) { break; }

    if (!$claim->execute(['id' => $order['order_id']]) || $claim->rowCount() === 0) {
        continue;
    }

    if ((int)$order['api_type'] !== 1) continue;

    try {
        $res = $smmapi->action(
            ['key'=>$order['api_key'],'action'=>'status','order'=>$order['api_orderid']],
            $order['api_url']
        );
    } catch (Throwable $e) {
        continue;
    }

    if (is_object($res)) $res = json_decode(json_encode($res), true);

    $rawStatus  = (string)($res['status'] ?? '');
    $statu      = strtolower(str_replace(' ','',$rawStatus));
    
    $now       = date('Y-m-d H:i:s');
    $detail    = json_encode($res, JSON_UNESCAPED_UNICODE);

    // Map provider status to local status
    // Provider: Active, Completed, Canceled, Expired
    // Local: active, completed, canceled, expired, paused
    
    if ($statu === 'canceled' || $statu === 'cancel') {
        // REFUND
        try {
            $conn->beginTransaction();
            $newBal   = (float)$order['client_balance'] + (float)$order['order_charge'];
            $newSpent = (float)$order['client_spent']   - (float)$order['order_charge'];
            $ok1 = $updClient->execute([
                'balance' => $newBal,
                'spent'   => max(0, $newSpent),
                'cid'     => $order['client_id'],
            ]);
            $ok2 = $updOrder->execute([
                'status'      => 'canceled',
                'detail'      => $detail,
                'checktime'   => $now,
                'id'          => $order['order_id'],
            ]);
            if ($ok1 && $ok2) $conn->commit(); else $conn->rollBack();
        } catch (Throwable $e) { $conn->rollBack(); }

    } elseif ($statu === 'completed' || $statu === 'complete') {
        $updOrder->execute([
            'status'      => 'completed',
            'detail'      => $detail,
            'checktime'   => $now,
            'id'          => $order['order_id'],
        ]);
    } elseif ($statu === 'expired') {
        $updOrder->execute([
            'status'      => 'expired',
            'detail'      => $detail,
            'checktime'   => $now,
            'id'          => $order['order_id'],
        ]);
    } elseif ($statu === 'active' || $statu === 'processing' || $statu === 'inprogress') {
        $updOrder->execute([
            'status'      => 'active', // Keep active
            'detail'      => $detail,
            'checktime'   => $now,
            'id'          => $order['order_id'],
        ]);
    } elseif ($statu === 'paused') {
        $updOrder->execute([
            'status'      => 'paused',
            'detail'      => $detail,
            'checktime'   => $now,
            'id'          => $order['order_id'],
        ]);
    }
}


