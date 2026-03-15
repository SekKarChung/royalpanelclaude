<?php
// /core/module/client/cron/api_subscriptions.php
require_once 'smmapi.php';

// Quick HEAD handler
header('Content-Type: text/plain');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    echo "OK\n";
    exit;
}

// LOAD config
$main_config = require_once __DIR__ . '/../../../../int/config.php';

// Security check
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

$db_config = $main_config['db'];

// DB Connection
try {
    $dsn = "mysql:host={$db_config['host']};dbname={$db_config['name']};charset=" . ($db_config['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db_config['user'], $db_config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('api_subscriptions.php DB connect failed: ' . $e->getMessage());
    http_response_code(500);
    exit(1);
}

// Fast ACK
echo "OK\n";
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else { @ob_flush(); @flush(); }

// --- helpers ---
$smmapi = new SMMApi();

if (!function_exists('debug_cron_log')) {
    function debug_cron_log($message, $data = []) {
        $logFile = __DIR__ . '/../../../../debug_cron_subscriptions.log';
        $entry = date('Y-m-d H:i:s') . " - [API_SUBS] " . $message . "\n";
        if (!empty($data)) {
            $entry .= print_r($data, true) . "\n";
        }
        $entry .= "--------------------------------------------------\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

$HARD_RUNTIME = 12;
$deadline     = microtime(true) + $HARD_RUNTIME;

// Query for queued SUBSCRIPTION orders (Reselling only)
// subscriptions_type = 2
$orders = $conn->prepare("
  SELECT *,
         services.service_id AS service_id,
         services.service_api AS api_id
  FROM orders
  INNER JOIN clients     ON clients.client_id  = orders.client_id
  INNER JOIN services    ON services.service_id= orders.service_id
  LEFT  JOIN categories  ON categories.category_id = services.category_id
  INNER JOIN service_api ON service_api.id     = services.service_api
  WHERE orders.subscriptions_type = :subs
    AND orders.order_error = :error
    AND orders.order_detail = :detail
    AND (services.api_servicetype = 'Subscriptions' OR services.service_package IN (11,12,13,14,15,16,17,18)) 
  LIMIT 10
");
// Note: service_package check is fallback if api_servicetype isn't set correctly, 
// BUT we actually want to EXCLUDE local scraping types from this script if they are package-based but not API-based?
// Actually, the user said "if it is Subscriptions, save as Subscription reselling".
// If it is NOT, we save as "Default" but treat as Local.
// So if api_servicetype != 'Subscriptions', we skip here.
// The service_package check might be dangerous if we use package ID for Local too.
// I will rely on api_servicetype being 'Subscriptions' for Resell.
// If the user wants to resell a service that IS 'Subscriptions' at provider, they must ensure api_servicetype is set.

$orders = $conn->prepare("
  SELECT *,
         services.service_id AS service_id,
         services.service_api AS api_id
  FROM orders
  INNER JOIN clients     ON clients.client_id  = orders.client_id
  INNER JOIN services    ON services.service_id= orders.service_id
  LEFT  JOIN categories  ON categories.category_id = services.category_id
  INNER JOIN service_api ON service_api.id     = services.service_api
  WHERE orders.subscriptions_type = :subs
    AND orders.order_error = :error
    AND orders.order_detail = :detail
    AND services.api_servicetype = 'Subscriptions'
  LIMIT 10
");

try {
    // Use 'cronpending' marker set by neworder.php
    $orders->execute([
        "subs"     => 2,
        "detail"   => "cronpending", 
        "error"    => "-"
    ]);
    $orders = $orders->fetchAll();
} catch (Exception $e) {
    exit(1);
}

// Filter orders:
// 1. Only process orders where services.api_servicetype = 'Subscription reselling' (Reselling mode)
// 2. Ignore orders where api_servicetype = 'Subscription' (Local mode)
// The initial query already does filtering by api_servicetype = 'Subscriptions'. 
// Wait, earlier logs showed 'Subscription reselling' or 'Subscription'.
// The SQL query says: services.api_servicetype = 'Subscriptions'.
// If the DB has 'Subscription reselling', the current query fails to match.
// Let's fix the query to match 'Subscription reselling' OR handle flexible types.

// Correct query for RESELLING subscriptions:
$orders = $conn->prepare("
  SELECT *,
         services.service_id AS service_id,
         services.service_api AS api_id
  FROM orders
  INNER JOIN clients     ON clients.client_id  = orders.client_id
  INNER JOIN services    ON services.service_id= orders.service_id
  LEFT  JOIN categories  ON categories.category_id = services.category_id
  INNER JOIN service_api ON service_api.id     = services.service_api
  WHERE orders.subscriptions_type = :subs
    AND orders.order_error = :error
    AND orders.order_detail = :detail
    AND (services.api_servicetype = 'Subscription reselling' OR services.api_servicetype = 'Subscriptions')
  LIMIT 10
");

try {
    // Use 'cronpending' marker set by neworder.php
    $orders->execute([
        "subs"     => 2,
        "detail"   => "cronpending", 
        "error"    => "-"
    ]);
    $orders = $orders->fetchAll();
    debug_cron_log("Orders found: " . count($orders), $orders);
} catch (Exception $e) {
    debug_cron_log("DB Error fetching orders: " . $e->getMessage());
    exit(1);
}

if (!$orders) {
    debug_cron_log("No orders found.");
    exit(0);
}

foreach ($orders as $order) {
    debug_cron_log("Processing Order ID: " . $order['order_id'] . " Service Type: " . ($order['api_servicetype'] ?? 'Unknown'));
    
    if (microtime(true) > $deadline) {
        debug_cron_log("Deadline reached, stopping.");
        break;
    }

    // Claim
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
            debug_cron_log("Failed to claim order " . $order['order_id']);
            continue;
        }
    } catch (Exception $e) {
        debug_cron_log("Exception claiming order " . $order['order_id'] . ": " . $e->getMessage());
        continue;
    }

    $error     = "-";
    $order_id  = "";
    
    // Subscription parameters
    $username = $order['order_url']; // Usually holds username for subs
    $min      = $order['subscriptions_min'];
    $max      = $order['subscriptions_max'];
    $posts    = $order['subscriptions_posts'];
    $delay    = $order['subscriptions_delay'];
    
    // Date handling for expiry? Usually handled by provider or expiry setting.
    // Standard API often takes 'username', 'min', 'max', 'posts', 'delay', 'expiry' (optional)

    $conn->beginTransaction();
    try {
        if ((int)$order["api_type"] == 1) {
            // Standard SMM API for Subscriptions
            // Action is usually 'add' but with different params
            $apiData = [
                'key'      => $order["api_key"],
                'action'   => 'add',
                'service'  => $order["api_service"],
                'username' => $username,
                'min'      => $min,
                'max'      => $max,
                'posts'    => $posts,
                'delay'    => $delay
            ];
            
            debug_cron_log("Sending to API (" . $order['api_url'] . ")", $apiData);
            
            // Some providers need 'link' instead of 'username' even for subs? 
            // Standard is 'username' for Auto-Likes. 
            // If it fails, we might need fallback logic or check provider docs.
            // But standard is username.
            
            $get_order = $smmapi->action($apiData, $order["api_url"]);
            
            debug_cron_log("API Response", (array)$get_order);

            if (is_object($get_order)) $get_order = json_decode(json_encode($get_order), true);

            if (!isset($get_order['order'])) {
                $error    = json_encode($get_order, JSON_UNESCAPED_UNICODE);
                $order_id = "";
                // Revert status to pending or set error?
                // If error, we set order_error
            } else {
                $error    = "-";
                $order_id = (string)$get_order['order'];
            }
        }

        if ($order_id) {
            debug_cron_log("Success! API Order ID: " . $order_id);
            // Success
            $update_order = $conn->prepare("
                UPDATE orders
                   SET api_orderid          = :orderid,
                       order_detail         = :detail,
                       order_error          = '-',
                       last_check           = :check
                 WHERE order_id = :id
            ");
            $ok = $update_order->execute([
                "orderid" => $order_id,
                "detail"  => json_encode($get_order ?? [], JSON_UNESCAPED_UNICODE),
                "check"   => date('Y-m-d H:i:s'),
                "id"      => $order["order_id"]
            ]);
        } else {
            debug_cron_log("Failed! Error: " . $error);
            // Failure
            $update_order = $conn->prepare("
                UPDATE orders
                   SET order_error          = :error,
                       order_detail         = :detail,
                       subscriptions_status = 'canceled', 
                       last_check           = :check
                 WHERE order_id = :id
            ");
            // If API fail, we cancel it and refund client usually?
            // For now just mark canceled/error. Refund logic might be needed.
            $ok = $update_order->execute([
                "error"   => $error,
                "detail"  => json_encode($get_order ?? [], JSON_UNESCAPED_UNICODE),
                "check"   => date('Y-m-d H:i:s'),
                "id"      => $order["order_id"]
            ]);
            
            // REFUND LOGIC
            // Get client balance
            $userStmt = $conn->prepare("SELECT balance, spent FROM clients WHERE client_id=:id");
            $userStmt->execute(["id" => $order["client_id"]]);
            $user = $userStmt->fetch();
            if ($user) {
                $refund = (float)$order['order_charge'];
                $newBal = $user['balance'] + $refund;
                $newSpent = $user['spent'] - $refund;
                $conn->prepare("UPDATE clients SET balance=:bal, spent=:spent WHERE client_id=:id")
                     ->execute(['bal'=>$newBal, 'spent'=>$newSpent, 'id'=>$order['client_id']]);
            }
        }

        if ($ok) { $conn->commit(); }
        else     { $conn->rollBack(); }

    } catch (Throwable $e) {
        debug_cron_log("Exception processing order: " . $e->getMessage());
        $conn->rollBack();
        // Put back to pending to retry
        $conn->prepare("UPDATE orders SET order_detail='cronpending', last_check=:chk WHERE order_id=:id")
             ->execute([
                 'chk' => date('Y-m-d H:i:s'),
                 'id'  => $order['order_id'],
             ]);
    }
}

