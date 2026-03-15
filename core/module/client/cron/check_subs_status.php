<?php
// core/module/client/cron/check_subs_status.php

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
    echo 'DB connect failed: ' . $e->getMessage();
    http_response_code(500);
    exit(1);
}

// Fast ACK
echo "OK\n";
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else { @ob_flush(); @flush(); }

$smmapi = new SMMApi();

if (!function_exists('debug_subs_log')) {
    function debug_subs_log($message) {
        $logFile = __DIR__ . '/../../../../debug_cron_subs_status.log';
        $entry = date('Y-m-d H:i:s') . " - " . $message . "\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

// 1. Select ACTIVE or PAUSED subscription orders
// subscriptions_type=2 (API), api_orderid != 0
// ONLY for 'Subscription reselling' services (not regular 'Subscription')
// Check orders that haven't been checked in last 1 minute
debug_subs_log("Script Started. Checking for orders...");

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
      AND orders.subscriptions_status IN ('active', 'paused')
      AND services.api_servicetype = 'Subscription reselling'
      AND (orders.last_check < DATE_SUB(NOW(), INTERVAL 1 MINUTE) OR orders.last_check IS NULL)
    LIMIT 20
");

try {
    $stmt->execute();
    $orders = $stmt->fetchAll();
    debug_subs_log("Query executed. Found orders: " . count($orders));
} catch (Exception $e) {
    debug_subs_log("DB Query Error: " . $e->getMessage());
    exit;
}

if (!$orders) {
    debug_subs_log("No orders need checking (Exiting).");
    exit;
}

try {
    $stmt->execute();
    $orders = $stmt->fetchAll();
    debug_subs_log("Query executed. Found orders: " . count($orders));
} catch (Exception $e) {
    debug_subs_log("DB Query Error: " . $e->getMessage());
    exit;
}

if (!$orders) {
    debug_subs_log("No orders need checking (Exiting).");
    exit;
}

foreach ($orders as $order) {
    $order_id = $order['order_id'];
    $api_order_id = $order['api_orderid'];
    
    debug_subs_log("Checking Order #$order_id (API ID: $api_order_id)");

    // Call API Status
    $apiData = [
        'key'    => $order['api_key'],
        'action' => 'status',
        'order'  => $api_order_id,
        'id'     => $api_order_id // Some APIs use 'id' instead of 'order'
    ];

    try {
        $response = $smmapi->action($apiData, $order['api_url']);
        
        if (empty($response) || !isset($response['status'])) {
            debug_subs_log("Invalid Response for #$order_id: " . json_encode($response));
            // Update last_check even on failure to avoid stuck loop
            $conn->prepare("UPDATE orders SET last_check = NOW() WHERE order_id = :id")
                 ->execute(['id' => $order_id]);
            continue;
        }

        $remote_status = strtolower($response['status']); // active, completed, canceled, etc.
        debug_subs_log("Order #$order_id API Status: $remote_status");
        debug_subs_log("Raw Response: " . print_r($response, true));

        // --- SYNC CHILD ORDERS ---
        if (isset($response['orders']) && is_array($response['orders'])) {
            $child_orders = $response['orders'];
            debug_subs_log("Found " . count($child_orders) . " child orders.");
            
            // If strictly list of IDs, we might need to fetch them? 
            // For now assuming if they are objects we allow.
            // Some APIs might return ints. 
            // If int: we might need to fetch details for them?
            // Let's implement a bulk check if they are ints.
            
            $ids_to_fetch = [];
            foreach ($child_orders as $co) {
                if (is_numeric($co)) {
                    $ids_to_fetch[] = $co;
                }
            }
            
            if (!empty($ids_to_fetch)) {
                // Fetch details for these IDs
                $fetchData = [
                    'key'    => $order['api_key'],
                    'action' => 'status',
                    'orders' => implode(',', $ids_to_fetch)
                ];
                $fetchedRef = $smmapi->action($fetchData, $order['api_url']); // Returns object map {"123":{"status":".."}, "124":...}
                // Normalize response
                if ($fetchedRef) {
                     // Convert list of inputs back to objects
                     $new_child_list = [];
                     foreach ($fetchedRef as $fid => $fdata) {
                         // $fdata might contain link, charge, etc.
                         $fdata['id'] = $fid; // Ensure ID is present
                         $new_child_list[] = $fdata;
                     }
                     $child_orders = $new_child_list;
                }
            }
            
            // Now process list of objects
            foreach ($child_orders as $child) {
                // Handle raw IDs if they weren't converted to objects
                if (!is_array($child)) {
                    if (is_numeric($child)) {
                        $child = ['id' => $child, 'status' => 'pending', 'link' => ''];
                    } else {
                        continue;
                    }
                }
                
                $c_id     = $child['id'] ?? $child['order'] ?? 0;
                $c_link   = $child['link'] ?? '';
                $c_status = isset($child['status']) ? strtolower($child['status']) : 'pending';
                
                if (empty($c_id)) continue;

                // Check if order already exists in orders table (by api_orderid and parent subscription)
                $chk = $conn->prepare("SELECT order_id FROM orders WHERE api_orderid=:rid AND subscriptions_parentid=:parent_id");
                $chk->execute(['rid'=>$c_id, 'parent_id'=>$order_id]);
                
                if ($chk->rowCount() > 0) {
                    // Update existing order
                    $existing = $chk->fetch(PDO::FETCH_ASSOC);
                    $conn->prepare("UPDATE orders SET order_status=:st, order_update=NOW() WHERE order_id=:oid")
                         ->execute(['st'=>$c_status, 'oid'=>$existing['order_id']]);
                    debug_subs_log("Updated existing child order ID {$existing['order_id']} (remote: $c_id) to status: $c_status");
                } else {
                    // Create new order in orders table
                    // Step 1: Query API for child order details
                    $childApiData = [
                        'key'    => $order['api_key'],
                        'action' => 'status',
                        'order'  => $c_id
                    ];
                    
                    $child_api_response = $smmapi->action($childApiData, $order['api_url']);
                    debug_subs_log("Child order $c_id API response: " . print_r($child_api_response, true));
                    
                    // Extract details from API response
                    $api_charge = isset($child_api_response['charge']) ? (float)$child_api_response['charge'] : 0;
                    $start_count = isset($child_api_response['start_count']) ? (int)$child_api_response['start_count'] : 0;
                    $remains = isset($child_api_response['remains']) ? (int)$child_api_response['remains'] : 0;
                    $child_status = isset($child_api_response['status']) ? strtolower($child_api_response['status']) : $c_status;
                    
                    // Step 2: Get service details for rate calculation
                    $svc_stmt = $conn->prepare("SELECT service_price, api_detail FROM services WHERE service_id = :sid");
                    $svc_stmt->execute(['sid' => $order['service_id']]);
                    $service_info = $svc_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $service_price = (float)($service_info['service_price'] ?? 0);
                    $api_detail = json_decode($service_info['api_detail'] ?? '{}', true);
                    $api_rate = (float)($api_detail['rate'] ?? 0);
                    
                    // Step 3: Calculate quantity from API charge
                    // Formula: quantity = api_charge / (api_rate / 1000)
                    $quantity = 0;
                    if ($api_rate > 0 && $api_charge > 0) {
                        $rate_per_unit = $api_rate / 1000;
                        $quantity = round($api_charge / $rate_per_unit);
                    }
                    
                    // Step 4: Calculate user charge
                    // Formula: user_charge = (service_price / 1000) * quantity
                    $user_charge = 0;
                    if ($service_price > 0 && $quantity > 0) {
                        $user_charge = ($service_price / 1000) * $quantity;
                    }
                    
                    debug_subs_log("Child $c_id: api_charge=$api_charge, api_rate=$api_rate, quantity=$quantity, user_charge=$user_charge, start_count=$start_count");
                    
                    // Step 5: Deduct from user balance
                    if ($user_charge > 0) {
                        $client_stmt = $conn->prepare("SELECT balance, spent FROM clients WHERE client_id = :cid");
                        $client_stmt->execute(['cid' => $order['client_id']]);
                        $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
                        
                        $new_balance = (float)$client['balance'] - $user_charge;
                        $new_spent = (float)$client['spent'] + $user_charge;
                        
                        $conn->prepare("UPDATE clients SET balance = :bal, spent = :spent WHERE client_id = :cid")
                             ->execute(['bal' => $new_balance, 'spent' => $new_spent, 'cid' => $order['client_id']]);
                        
                        debug_subs_log("Deducted $user_charge from client {$order['client_id']}. New balance: $new_balance");
                    }
                    
                    // Step 6: Insert the child order with all details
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
                        order_create=NOW(),
                        order_api=:api,
                        api_serviceid=:api_serviceid,
                        api_charge=:api_charge,
                        subscriptions_type=:sub_type,
                        subscriptions_parentid=:parent_id,
                        last_check=NOW()
                    ");
                    
                    $insert->execute([
                        'c_id' => $order['client_id'],
                        's_id' => $order['service_id'],
                        'api_orderid' => $c_id,
                        'url' => $c_link,
                        'quantity' => $quantity,
                        'charge' => $user_charge,
                        'start' => $start_count,
                        'remains' => $remains,
                        'status' => $child_status,
                        'error' => '-',
                        'api' => $order['order_api'],
                        'api_serviceid' => $order['api_serviceid'],
                        'api_charge' => $api_charge,
                        'sub_type' => $order['subscriptions_type'],
                        'parent_id' => $order_id
                    ]);
                    
                    $new_order_id = $conn->lastInsertId();
                    debug_subs_log("Created new child order ID $new_order_id for remote ID $c_id (qty: $quantity, charge: $user_charge, start: $start_count)");
                }
            }
        }
        // --- END SYNC ---

        // Count actual child orders created vs expected
        $expected_total = (int)$order['subscriptions_posts'] + (int)$order['subscriptions_old_posts'];
        $actual_count_stmt = $conn->prepare("SELECT COUNT(*) FROM orders WHERE subscriptions_parentid = :parent_id");
        $actual_count_stmt->execute(['parent_id' => $order_id]);
        $actual_count = (int)$actual_count_stmt->fetchColumn();
        
        debug_subs_log("Order #$order_id: Expected $expected_total child orders, found $actual_count in database");

        // Map status - but only mark completed if ALL child orders exist
        $new_status = $order['subscriptions_status']; // Default to current
        
        if (in_array($remote_status, ['completed', 'finished', 'complete'])) {
            // Only mark as completed if we have all child orders
            if ($actual_count >= $expected_total && $expected_total > 0) {
                $new_status = 'completed';
                debug_subs_log("All $expected_total child orders created - marking as completed");
            } else {
                // Keep as active until all child orders are processed
                $new_status = 'active';
                debug_subs_log("API says completed but only $actual_count/$expected_total child orders exist - keeping active");
            }
        } elseif (in_array($remote_status, ['canceled', 'cancelled', 'cancel'])) {
            $new_status = 'canceled';
        } elseif (in_array($remote_status, ['expired', 'expire'])) {
            $new_status = 'expired';
        } elseif (in_array($remote_status, ['paused', 'pause'])) {
            $new_status = 'paused';
        } elseif (in_array($remote_status, ['active', 'processing', 'inprogress', 'in progress'])) {
            $new_status = 'active';
        }

        // Logic for Canceled/Expired/Completed - if changed from Active
        if ($new_status !== $order['subscriptions_status']) {
            $update = $conn->prepare("UPDATE orders SET subscriptions_status = :status, last_check = NOW() WHERE order_id = :id");
            $update->execute(['status' => $new_status, 'id' => $order_id]);
            debug_subs_log("Order #$order_id updated to $new_status");
            
            // Refund logic if canceled? 
            // Usually we only refund if it was canceled by provider.
            // But doing automated refunds can be risky if logic isn't perfect.
            // For now, users can handle refunds manually or request that feature.
        } else {
             // Just update last check
             $conn->prepare("UPDATE orders SET last_check = NOW() WHERE order_id = :id")
                  ->execute(['id' => $order_id]);
        }

    } catch (Exception $e) {
        debug_subs_log("Exception for #$order_id: " . $e->getMessage());
    }
}
