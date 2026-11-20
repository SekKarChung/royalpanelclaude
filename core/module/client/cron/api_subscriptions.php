<?php
// /core/module/client/cron/api_subscriptions.php
require_once "smmapi.php";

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
    error_log("api_subscriptions.php DB connect failed: " . $e->getMessage());
    http_response_code(500);
    exit(1);
}

// S-CRON-04: keep SQL NOW() in the same timezone PHP writes timestamps in (APP_TIMEZONE).
$conn->exec("SET time_zone = '" . date('P') . "'");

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
Logger::cron("Starting api_subscriptions");

// --- single-instance lock ---
require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

// S-CRON-06: stale claim recovery — never leave paid work in cronprocessing forever.
$conn->exec("
  UPDATE orders
     SET order_detail = 'cronpending', last_check = NOW()
   WHERE order_detail = 'cronprocessing'
     AND subscriptions_type = '2'
     AND dripfeed = '1'
     AND last_check < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
");

// S-CRON-10: cancel provider subscriptions whose service was disabled upstream
// (the in-loop "service disabled" guard is unreachable because the SELECT only
// returns 'Subscription reselling' services).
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

// --- helpers ---
$smmapi = new SMMApi();

if (!function_exists("debug_cron_log")) {
    function sanitize_log_data($data)
    {
        if (is_array($data)) {
            $cleaned = [];
            foreach ($data as $k => $v) {
                if (is_string($k) && stripos($k, 'key') !== false) {
                    $cleaned[$k] = '[REDACTED]';
                } elseif (is_array($v)) {
                    $cleaned[$k] = sanitize_log_data($v);
                } else {
                    $cleaned[$k] = $v;
                }
            }
            return $cleaned;
        }
        return $data;
    }

    function debug_cron_log($message, $data = [])
    {
        $logFile = __DIR__ . "/../../../../logs/debug_cron_subscriptions.log";
        $entry = date("Y-m-d H:i:s") . " - [API_SUBS] " . $message . "\n";
        if (!empty($data)) {
            $safeData = sanitize_log_data($data);
            $entry .= print_r($safeData, true) . "\n";
        }
        $entry .= "--------------------------------------------------\n";
        file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

$HARD_RUNTIME = 12;
$deadline = microtime(true) + $HARD_RUNTIME;

// STEP 0: Cancel orders that have exhausted max retries (last_error >= 3)
// Run BEFORE the main SELECT so these orders are handled even though
// they are excluded from the main query (to prevent infinite retry loops).
try {
    $cancelExhausted = $conn->prepare("
        SELECT o.order_id
        FROM orders o
        JOIN services s ON s.service_id = o.service_id
        WHERE o.subscriptions_type = 2
          AND o.subscriptions_status = 'active'
          AND o.order_detail = 'cronpending'
          AND s.service_api != 0
          AND s.api_servicetype = 'Subscription reselling'
          AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)
          AND o.last_error >= 3
    ");
    $cancelExhausted->execute();
    $exhaustedOrders = $cancelExhausted->fetchAll(PDO::FETCH_COLUMN);
    foreach ($exhaustedOrders as $exhId) {
        $conn
            ->prepare(
                "
            UPDATE orders
            SET subscriptions_status = 'canceled',
                order_detail = CONCAT('max_retries_exceeded:', order_detail),
                order_error = 'max_retries',
                last_check = NOW()
            WHERE order_id = :id
        ",
            )
            ->execute(["id" => $exhId]);
        debug_cron_log(
            "Order {$exhId}: Canceled after exhausting max retries (3).",
        );
    }
    if (count($exhaustedOrders) > 0) {
        debug_cron_log(
            "Canceled " . count($exhaustedOrders) . " exhausted-retry orders.",
        );
    }
} catch (Exception $e) {
    debug_cron_log("Error during exhausted-retry cleanup: " . $e->getMessage());
}

// Query for queued SUBSCRIPTION orders — ONLY 'Subscription reselling' type
// Non-reselling types (Default, 2, empty) are handled by local_auto_orders.php
// Type '1' (disabled) is handled via the disabled-service check in the loop
// Removed last_error filter from SELECT — retry check runs at code level below
$orders = $conn->prepare("
  SELECT orders.*,
         services.service_id AS service_id,
         services.service_api AS api_id,
         services.api_servicetype AS api_servicetype,
         services.api_service AS api_service_id,
         service_api.api_type AS api_type,
         service_api.api_url AS api_url,
         service_api.api_key AS api_key
  FROM orders
  INNER JOIN clients     ON clients.client_id  = orders.client_id
  INNER JOIN services    ON services.service_id= orders.service_id
  LEFT  JOIN categories  ON categories.category_id = services.category_id
  INNER JOIN service_api ON service_api.id     = services.service_api
  WHERE orders.subscriptions_type = :subs
    AND orders.subscriptions_status = 'active'
    AND orders.order_error = :error
    AND orders.order_detail = :detail
    AND services.service_api != 0
    -- ONLY process 'Subscription reselling' type (provider-native subscriptions)
    -- Other types (Default, 2, empty) are handled by local_auto_orders.php
    -- Type '1' is disabled — handled as canceled
    AND services.api_servicetype = 'Subscription reselling'
    AND (orders.subscriptions_parentid = 0 OR orders.subscriptions_parentid IS NULL)
  ORDER BY orders.last_check ASC
  LIMIT 10
");

try {
    // Use 'cronpending' marker set by neworder.php
    $orders->execute([
        "subs" => 2,
        "detail" => "cronpending",
        "error" => "-",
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
    debug_cron_log(
        "Processing Order ID: " .
            $order["order_id"] .
            " Service Type: " .
            ($order["api_servicetype"] ?? "Unknown"),
    );

    if (microtime(true) > $deadline) {
        debug_cron_log("Deadline reached, stopping.");
        break;
    }

    // Count previous failed attempts using last_error column
    $retry_count = (int) ($order["last_error"] ?? 0);
    if ($retry_count >= 3) {
        debug_cron_log(
            "Order " .
                $order["order_id"] .
                " exceeded max retries (3). Setting to canceled.",
        );
        $conn
            ->prepare(
                "UPDATE orders SET subscriptions_status='canceled', order_detail=CONCAT('max_retries_exceeded:', order_detail), last_check=NOW() WHERE order_id=:id",
            )
            ->execute(["id" => $order["order_id"]]);
        continue;
    }

    // Claim
    try {
        $claim = $conn->prepare("
            UPDATE orders
               SET order_detail='cronprocessing',
                   last_check=:ts
             WHERE order_id=:id
               AND order_detail='cronpending'
               AND subscriptions_status = 'active'
        ");
        $claimed = $claim->execute([
            "ts" => date("Y-m-d H:i:s"),
            "id" => $order["order_id"],
        ]);
        if (!$claimed || $claim->rowCount() === 0) {
            debug_cron_log("Failed to claim order " . $order["order_id"]);
            continue;
        }
    } catch (Exception $e) {
        debug_cron_log(
            "Exception claiming order " .
                $order["order_id"] .
                ": " .
                $e->getMessage(),
        );
        continue;
    }

    $error = "-";
    $order_id = "";

    // Safety check: verify service is still active (not disabled).
    // If api_servicetype changed to '1' since order was created, cancel it.
    $svcTypeCheck = $order["api_servicetype"] ?? "";
    if ($svcTypeCheck === "1" || $svcTypeCheck === 1):
        debug_cron_log(
            "Order #{$order["order_id"]}: Linked service is DISABLED (api_servicetype=1). Canceling subscription.",
        );
        $conn
            ->prepare(
                "
            UPDATE orders
               SET subscriptions_status = 'canceled',
                   order_error = 'Service disabled',
                   order_detail = 'disabled_service',
                   last_check = NOW()
             WHERE order_id = :id
        ",
            )
            ->execute(["id" => $order["order_id"]]);
        continue;
    endif;

    // Double-check: if somehow a non-reselling order slipped through, skip it
    if ($svcTypeCheck !== "Subscription reselling"):
        debug_cron_log(
            "Order #{$order["order_id"]}: api_servicetype='{$svcTypeCheck}' is not 'Subscription reselling'. Skipping (should be handled by local_auto_orders.php).",
        );
        $conn
            ->prepare(
                "
            UPDATE orders
               SET order_detail = '',
                   last_check = NOW()
             WHERE order_id = :id
        ",
            )
            ->execute(["id" => $order["order_id"]]);
        continue;
    endif;

    // Subscription parameters for 'Subscription reselling'
    $username = $order["subscriptions_username"];
    $min = $order["subscriptions_min"];
    $max = $order["subscriptions_max"];
    $old_posts = (int) ($order["subscriptions_old_posts"] ?? 0);
    // Resubmission after pause/resume: do not request old posts that were already delivered.
    $deliveredOldStmt = $conn->prepare("SELECT COUNT(*) FROM subscription_logs WHERE subscription_id = :sid AND post_type = 'old'");
    $deliveredOldStmt->execute(["sid" => $order["order_id"]]);
    $old_posts = max(0, $old_posts - (int) $deliveredOldStmt->fetchColumn());
    $delay = (int) ($order["subscriptions_delay"] ?? 0);
    $api_service_id = $order["api_service_id"] ?? $order["api_service"];

    // Build clean username (strip @ and URL parts)
    $cleanUser = trim($username);

    // Detect if value is a post-specific URL (e.g., /p/SHORTCODE, /reel/..., /tv/...)
    // These are post links, not profile usernames. The provider API may reject them.
    if (preg_match("#/(p|reel|tv)/[^/\s]+#i", $cleanUser)) {
        debug_cron_log(
            "WARNING: Order #{$order["order_id"]}: username '{$cleanUser}' appears to be a post URL, not a profile. The API may reject this.",
        );
    }

    $cleanUser = ltrim($cleanUser, "@");
    $cleanUser = preg_replace("#^https?://#i", "", $cleanUser);
    $cleanUser = str_replace(
        [
            "www.",
            "instagram.com/",
            "threads.net/",
            "t.me/",
            "youtube.com/",
            "vk.com/",
            "@",
        ],
        "",
        $cleanUser,
    );
    $cleanUser = trim($cleanUser, "/");

    debug_cron_log(
        "Order #{$order["order_id"]}: Cleaned username: '{$cleanUser}' (from: '{$username}')",
    );

    // Use stored expiry if configured, otherwise default to +3 days
    $storedExpiry = $order["subscriptions_expiry"] ?? "";
    if (!empty($storedExpiry) && $storedExpiry !== "1970-01-01") {
        $expiryTs = strtotime($storedExpiry);
        $expiryDate = ($expiryTs > 0) ? date("d/m/Y", $expiryTs) : date("d/m/Y", strtotime("+3 days"));
    } else {
        $expiryDate = date("d/m/Y", strtotime("+3 days"));
    }
    debug_cron_log(
        "Subscription reselling: username='{$cleanUser}', min={$min}, max={$max}, old_posts={$old_posts}, delay={$delay}, expiry={$expiryDate}",
    );

    $conn->beginTransaction();
    try {
        if ((int) $order["api_type"] == 1) {
            // Standard SMM API format for Subscription Reselling:
            // $apiData = ['service' => 1, 'username' => 'username', 'min' => 100, 'max' => 110, 'old_posts' => 5, 'delay' => 30, 'expiry' => '11/11/2022']
            $apiData = [
                "key" => $order["api_key"],
                "action" => "add",
                "service" => $api_service_id,
                "username" => $cleanUser,
                "min" => $min,
                "max" => $max,
                "old_posts" => $old_posts,
                "delay" => $delay,
                "expiry" => $expiryDate,
            ];

            debug_cron_log(
                "Sending to API (" . $order["api_url"] . ")",
                $apiData,
            );

            // Some providers need 'link' instead of 'username' even for subs?
            // Standard is 'username' for Auto-Likes.
            // If it fails, we might need fallback logic or check provider docs.
            // But standard is username.

            $get_order = $smmapi->action($apiData, $order["api_url"]);

            debug_cron_log("API Response", (array) $get_order);

            if (is_object($get_order)) {
                $get_order = json_decode(json_encode($get_order), true);
            }

            if (!isset($get_order["order"]) || empty($get_order["order"])) {
                // Check for alternative order ID keys (some APIs use 'id' or 'order_id')
                if (!empty($get_order["id"])) {
                    $error = "-";
                    $order_id = (string) $get_order["id"];
                    debug_cron_log(
                        "Using alternative 'id' field as order ID: " .
                            $order_id,
                    );
                } elseif (!empty($get_order["order_id"])) {
                    $error = "-";
                    $order_id = (string) $get_order["order_id"];
                    debug_cron_log(
                        "Using alternative 'order_id' field as order ID: " .
                            $order_id,
                    );
                } else {
                    $error = json_encode($get_order, JSON_UNESCAPED_UNICODE);
                    $order_id = "";
                    debug_cron_log(
                        "API response missing order ID field. Response: " .
                            $error,
                    );
                }
            } else {
                $error = "-";
                $order_id = (string) $get_order["order"];
            }
        } else {
            // Unsupported API type — cancel subscription to prevent infinite retries
            $apiType = (int) $order["api_type"];
            debug_cron_log(
                "Order #{$order["order_id"]}: Unsupported API type {$apiType}. Canceling subscription.",
            );
            $conn
                ->prepare(
                    "UPDATE orders SET subscriptions_status='canceled', order_error='unsupported_api_type', order_detail=CONCAT('unsupported_type:', order_detail), last_check=NOW() WHERE order_id=:id",
                )
                ->execute(["id" => $order["order_id"]]);
            $conn->commit();
            continue;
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
                "detail" => json_encode(
                    $get_order ?? [],
                    JSON_UNESCAPED_UNICODE,
                ),
                "check" => date("Y-m-d H:i:s"),
                "id" => $order["order_id"],
            ]);
        } else {
            debug_cron_log("Failed! Error: " . $error);
            // Failure - increment retry counter, keep order_detail='cronpending' for retry
            $new_retry = $retry_count + 1;
            // Keep order_error = '-' during retries so the order can be re-processed
            // Only set the actual error on the final retry (handled by the claim check above)
            $update_order = $conn->prepare("
                UPDATE orders
                   SET order_error          = '-',
                       order_detail         = 'cronpending',
                       order_extras         = :error,
                       subscriptions_status = 'active',
                       last_check           = :check,
                       last_error           = :retry
                 WHERE order_id = :id
            ");
            // order_error stays '-' so the SQL filter AND order_error = '-' still matches
            // The actual error is stored in order_extras for debugging
            $ok = $update_order->execute([
                "error" => json_encode(
                    $get_order ?? $error,
                    JSON_UNESCAPED_UNICODE,
                ),
                "check" => date("Y-m-d H:i:s"),
                "id" => $order["order_id"],
                "retry" => $new_retry,
            ]);

            debug_cron_log(
                "Order #{$order["order_id"]} failed (retry " .
                    $new_retry .
                    "/3). Error stored in order_extras.",
            );
            Logger::cron("API subscription order failed", [
                "order_id" => $order["order_id"],
                "retry" => $new_retry,
                "error" => $error,
            ]);

            // Only cancel/refund on final retry exhaustion (handled by the claim check above)
            // No refund here - order stays active for retry
        }

        if ($ok) {
            $conn->commit();
        } else {
            $conn->rollBack();
            throw new RuntimeException("orders_update_failed");
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        debug_cron_log("Exception processing order: " . $e->getMessage());
        if (!empty($order_id)) {
            // Provider subscription already exists: persist its id instead of
            // re-submitting and creating a duplicate provider subscription.
            try {
                $conn->prepare(
                    "UPDATE orders SET api_orderid=:orderid, order_detail='provider_created_local_failed', order_error='-', subscriptions_status='active', last_check=:chk WHERE order_id=:id",
                )->execute([
                    "orderid" => $order_id,
                    "chk" => date("Y-m-d H:i:s"),
                    "id" => $order["order_id"],
                ]);
            } catch (Throwable $persistError) {
                debug_cron_log(
                    "Failed to persist provider order id for #" . $order["order_id"] . ": " . $persistError->getMessage(),
                );
            }
        } else {
            // Put back to pending to retry
            $conn
                ->prepare(
                    "UPDATE orders SET order_detail='cronpending', last_check=:chk WHERE order_id=:id",
                )
                ->execute([
                    "chk" => date("Y-m-d H:i:s"),
                    "id" => $order["order_id"],
                ]);
        }
    }
}

Logger::cron("API subscriptions completed", [
    "orders_processed" => count($orders ?? []),
]);
