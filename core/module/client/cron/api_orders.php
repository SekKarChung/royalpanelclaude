<?php
// /home/ckkstore/public_html/core/module/client/cron/api_orders.php
require_once "smmapi.php";
require_once __DIR__ . "/../../../lib/neworder_page.php";
require_once __DIR__ . "/../../../lib/currency.php";

// If you submit to api_type=3 providers, make sure this class is loaded:
if (
    !class_exists("socialsmedia_api") &&
    is_file(__DIR__ . "/socialsmedia_api.php")
) {
    require_once __DIR__ . "/socialsmedia_api.php";
}

// Quick HEAD handler (cron-job.org sometimes probes with HEAD)
header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

// LOAD the main website config file
$main_config = require_once __DIR__ . "/../../../../int/config.php";

// Security check for cron execution
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

$db_config = $main_config["db"];

// ESTABLISH a new database connection for this cron script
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
    error_log("api_orders.php DB connect failed: " . $e->getMessage());
    http_response_code(500);
    exit(1);
}

// Fast ACK so cron-job.org sees success immediately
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
Logger::cron("Starting api_orders");

$siteCurrencyCode = (string) $conn->query(
    "SELECT c.name FROM settings s INNER JOIN currency c ON c.id=s.site_currency WHERE s.id=1 LIMIT 1"
)->fetchColumn();
$siteCurrencyCode = currencyNormaliseCode($siteCurrencyCode);
if ($siteCurrencyCode === '') {
    throw new RuntimeException('The configured base currency is unavailable.');
}

// --- single-instance lock ---
require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

/**
 * Cancels an order the provider explicitly rejected and returns the money.
 * Runs in its own transaction and re-checks the row under FOR UPDATE, so it can
 * never refund twice or refund an order that already has a provider id.
 */
function apiOrdersFailAndRefund(PDO $conn, int $orderId, string $reason): bool
{
    try {
        $conn->beginTransaction();
        $stmt = $conn->prepare(
            "SELECT order_id, client_id, order_charge, order_status, api_orderid
               FROM orders WHERE order_id = :id FOR UPDATE"
        );
        $stmt->execute(["id" => $orderId]);
        $row = $stmt->fetch();
        $providerId = trim((string) ($row["api_orderid"] ?? ""));
        if (
            !$row ||
            ($providerId !== "" && $providerId !== "0") ||
            !in_array($row["order_status"], ["pending", "awaiting"], true)
        ) {
            $conn->rollBack();
            return false;
        }
        $conn->prepare(
            "UPDATE orders
                SET order_status = 'canceled', order_detail = 'retry_exhausted',
                    order_error = :err, order_remains = order_quantity,
                    order_charge = 0, order_profit = 0, api_charge = 0,
                    order_completed_at = NULL, last_check = NOW()
              WHERE order_id = :id"
        )->execute(["err" => substr($reason, 0, 255), "id" => $orderId]);
        $conn->prepare(
            "UPDATE clients SET balance = balance + :c1, spent = spent - :c2
              WHERE client_id = :cid"
        )->execute([
            "c1" => $row["order_charge"],
            "c2" => $row["order_charge"],
            "cid" => $row["client_id"],
        ]);
        $conn->prepare(
            "INSERT INTO client_report SET client_id = :cid, action = :act,
                    report_ip = 'cron', report_date = :dt"
        )->execute([
            "cid" => $row["client_id"],
            "act" => "Order #" . $orderId . " rejected by provider; refunded " . $row["order_charge"],
            "dt" => date("Y-m-d H:i:s"),
        ]);
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("apiOrdersFailAndRefund failed for #{$orderId}: " . $e->getMessage());
        return false;
    }
}

// --- helpers ---
$smmapi = new SMMApi();
$fapi = class_exists("socialsmedia_api") ? new socialsmedia_api() : null;

// Very important: ensure SMMApi (and socialsmedia_api) set curl timeouts internally:
// CURLOPT_CONNECTTIMEOUT=5, CURLOPT_TIMEOUT=12, CURLOPT_IPRESOLVE=V4, HTTP/1.1, UA.

$HARD_RUNTIME = 12; // seconds of work after ACK
$deadline = microtime(true) + $HARD_RUNTIME;

// Per-provider rate limit tracking (loaded from DB)
$providerRateLimits = [];
try {
    $rlStmt = $conn->query(
        "SELECT id, rate_limit_until FROM service_api WHERE rate_limit_until IS NOT NULL",
    );
    foreach ($rlStmt->fetchAll() as $rl) {
        $providerRateLimits[(int) $rl["id"]] = strtotime(
            $rl["rate_limit_until"],
        );
    }
} catch (Exception $e) {
    // Table may not have the column yet; ignore
}

// Stale claim recovery: return abandoned cronprocessing rows to cronpending
// (order_error is cleared too: a previous provider error must not pin a crashed claim forever)
$conn->exec("
  UPDATE orders
     SET order_detail = 'submission_uncertain',
         order_error  = 'abandoned_submission_claim'
   WHERE order_detail = 'cronprocessing'
     AND last_check < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
     AND subscriptions_type = '1'
     AND dripfeed = '1'
");

// Stale rate_limited recovery: return expired rate-limited orders to cronpending
$conn->exec("
  UPDATE orders
     SET order_detail = 'cronpending'
   WHERE order_detail = 'rate_limited'
     AND order_error LIKE '%rate_limit%'
     AND last_check < NOW()
     AND last_error < 10
");

// Query for queued orders — only normal packages 1-4, retry limit < 3,
// excluding currently rate-limited providers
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
    AND (orders.order_detail = 'cronpending' OR orders.last_check <= NOW())
    AND orders.order_detail IN (:detail_pending, :detail_limited)
    AND orders.last_error < 3
    AND (orders.order_status = 'pending' OR orders.order_status = 'awaiting')
    AND services.service_package IN (1, 2, 3, 4)
  LIMIT 10
");

try {
    $orders->execute([
        "dripfeed" => 1,
        "subs" => 1,
        "detail_pending" => "cronpending",
        "detail_limited" => "rate_limited",
    ]);
    $orders = $orders->fetchAll();
} catch (Exception $e) {
    // fail quietly for this run
    exit(1);
}

if (!$orders) {
    exit(0);
}

// Pre-check: skip orders whose provider is currently rate-limited
$filtered = [];
foreach ($orders as $order) {
    $pid = (int) $order["api_id"];
    if (
        isset($providerRateLimits[$pid]) &&
        $providerRateLimits[$pid] > time()
    ) {
        continue; // Provider is rate-limited; skip this order
    }
    $filtered[] = $order;
}
$orders = $filtered;
unset($filtered);

foreach ($orders as $order) {
    if (microtime(true) > $deadline) {
        break;
    } // hard stop to keep runs short

    // Claim the row to avoid double processing
    try {
        $claim = $conn->prepare("
            UPDATE orders
               SET order_detail='cronprocessing',
                   last_check=NOW()
             WHERE order_id=:id
               AND order_detail IN ('cronpending', 'rate_limited')
        ");
        $claimed = $claim->execute([
            "id" => $order["order_id"],
        ]);
        if (!$claimed || $claim->rowCount() === 0) {
            continue; // Another process got it
        }
    } catch (Exception $e) {
        continue;
    }

    // --- IDEMPOTENCY CHECK: Skip if already has an api_orderid ---
    // This prevents double-submission when a previous timeout actually
    // succeeded on the provider side but the response was lost.
    // PDO may return an integer 0 for an unsubmitted order. Normalize before
    // testing it so strict comparisons cannot mistake that sentinel for a
    // real provider order ID and clear its queue marker.
    $existingOrderId = trim((string) ($order["api_orderid"] ?? ""));
    if (
        $existingOrderId !== "" &&
        $existingOrderId !== "0"
    ) {
        // Order was already submitted to provider successfully.
        // Just update the status from the provider.
        Logger::cron("api_orders_idempotency_skip", [
            "order_id" => (int) $order["order_id"],
            "api_orderid" => $existingOrderId,
        ]);
        // Update order_detail so it moves to status checks
        $touchStmt = $conn->prepare(
            "UPDATE orders SET order_detail='', last_check=NOW() WHERE order_id=:id",
        );
        $touchStmt->execute(["id" => $order["order_id"]]);
        continue;
    }

    // Get user details (kept)
    $userStmt = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
    $userStmt->execute(["id" => $order["client_id"]]);
    $user = $userStmt->fetch();
    if (!$user) {
        continue;
    }

    // Prepare fields
    $start_count = (int) ($order["order_start"] ?? 0);
    $price = (float) $order["order_charge"];
    $clientBalance = (float) $user["balance"];
    $clientSpent = (float) $user["spent"];
    $balance_type = $order["balance_type"];
    $balance_limit = $order["debit_limit"];
    $link = $order["order_url"];
    $qty = max(1, (int) $order["order_quantity"]); // guard: providers reject 0

    // Decode extras for provider quantity and comments
    $extras = neworderDecodeOrderExtras((string) $order["order_extras"]);
    $providerQuantity = max(
        1,
        (int) ($extras["provider_quantity"] ?? $order["order_quantity"]),
    );

    $error = "-";
    $order_id = "";
    $api_charge = 0.0;
    $providerDetail = json_decode((string)($order['api_detail'] ?? ''), true);
    $providerCurrencyCode = currencyNormaliseCode(
        is_array($providerDetail) ? ($providerDetail['currency'] ?? '') : ''
    );
    if ($providerCurrencyCode === '') {
        $providerCurrencyCode = (int)$order['api_type'] === 3 ? 'TRY' : 'USD';
    }
    $currencycharge = currencyConvertCodes(
        $conn,
        1.0,
        $providerCurrencyCode,
        $siteCurrencyCode
    );

    // --- Provider dispatch (outside transaction) ---
    try {
        if ((int) $order["api_type"] == 1) {
            if (in_array((int) $order["service_package"], [1, 2], true)) {
                // Pass order_id as idempotency_key if the provider supports it
                $addPayload = [
                    "key" => $order["api_key"],
                    "action" => "add",
                    "service" => $order["api_service"],
                    "link" => $order["order_url"],
                    "quantity" => $providerQuantity,
                ];
                // Some providers support idempotency keys via custom parameter
                // Uncomment if your provider supports it:
                // $addPayload['idempotency_key'] = 'rp_' . $order['order_id'];

                $get_order = $smmapi->action($addPayload, $order["api_url"]);
            } elseif (in_array((int) $order["service_package"], [3, 4], true)) {
                $comments = $extras["comments"] ?? [];
                if (is_string($comments)) {
                    $comments = neworderCommentLines($comments);
                }
                $comments = is_array($comments)
                    ? array_values(
                        array_filter(
                            array_map("strval", $comments),
                            static fn(string $line): bool => trim($line) !== "",
                        ),
                    )
                    : [];
                if ($comments === []) {
                    throw new RuntimeException("missing_comments_payload");
                }
                $get_order = $smmapi->action(
                    [
                        "key" => $order["api_key"],
                        "action" => "add",
                        "service" => $order["api_service"],
                        "link" => $order["order_url"],
                        "comments" => $comments,
                    ],
                    $order["api_url"],
                );
            } else {
                throw new RuntimeException("unsupported_normal_package");
            }

            if (is_object($get_order)) {
                $get_order = json_decode(json_encode($get_order), true);
            }

            // Extract HTTP status code from enhanced SMMApi response
            $httpCode = (int) ($get_order["_http_code"] ?? 200);

            // --- RATE LIMIT DETECTION (HTTP 429) ---
            if ($httpCode === 429) {
                $retryAfter = max(
                    1,
                    min(
                        3600,
                        isset($get_order["retry_after"])
                            ? (int) $get_order["retry_after"]
                            : 60,
                    ),
                );
                $retryUntilSql = "DATE_ADD(NOW(), INTERVAL {$retryAfter} SECOND)";

                // Don't increment last_error for rate limits; just schedule retry
                $rateUpdate = $conn->prepare("
                    UPDATE orders
                       SET order_detail = 'rate_limited',
                           order_error = :error,
                           last_check = {$retryUntilSql}
                     WHERE order_id = :id
                ");
                $rateUpdate->execute([
                    "error" => json_encode($get_order, JSON_UNESCAPED_UNICODE),
                    "id" => $order["order_id"],
                ]);

                // Track per-provider rate limit
                if ($retryAfter > 0) {
                    $providerId = (int) $order["api_id"];
                    $providerRateLimits[$providerId] = time() + $retryAfter;
                    try {
                        $updateProvider = $conn->prepare(
                            "UPDATE service_api SET rate_limit_until = {$retryUntilSql} WHERE id = :id",
                        );
                        $updateProvider->execute([
                            "id" => $providerId,
                        ]);
                    } catch (Exception $e) {
                        // Column might not exist; ignore
                    }
                }

                Logger::cron("api_orders_rate_limited", [
                    "order_id" => (int) $order["order_id"],
                    "retry_after" => $retryAfter,
                    "provider_id" => (int) $order["api_id"],
                ]);
                continue;
            }

            // --- SUCCESS: Check for order ID in response ---
            if (!is_array($get_order) || !isset($get_order["order"])) {
                $error = json_encode(
                    is_array($get_order) ? $get_order : ["raw" => $get_order],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                );
                $order_id = "";
            } else {
                $error = "-";
                $order_id = (string) $get_order["order"];
            }
        } elseif ((int) $order["api_type"] == 3 && isset($fapi)) {
            if (!in_array((int) $order["service_package"], [1, 2], true)) {
                throw new RuntimeException(
                    "unsupported_package_for_api_type_3",
                );
            }
            $get_order = $fapi->query([
                "cmd" => "orderadd",
                "token" => $order["api_key"],
                "apiurl" => $order["api_url"],
                "orders" => [
                    [
                        "service" => $order["api_service"],
                        "amount" => $providerQuantity,
                        "data" => $order["order_url"],
                    ],
                ],
            ]);

            // Check for rate limit on api_type=3
            $httpCode = (int) ($get_order["_http_code"] ?? 200);
            if ($httpCode === 429) {
                $retryAfter = 60;
                $retryUntilSql = "DATE_ADD(NOW(), INTERVAL {$retryAfter} SECOND)";
                $rateUpdate = $conn->prepare("
                    UPDATE orders
                       SET order_detail = 'rate_limited',
                           order_error = :error,
                           last_check = {$retryUntilSql}
                     WHERE order_id = :id
                ");
                $rateUpdate->execute([
                    "error" => json_encode($get_order, JSON_UNESCAPED_UNICODE),
                    "id" => $order["order_id"],
                ]);
                continue;
            }

            $okId = $get_order[0][0]["id"] ?? null;
            $providerError = $get_order[0][0]["error"] ?? null;
            if (!$okId || $providerError) {
                $error = json_encode(
                    $get_order,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                );
                $order_id = "";
            } else {
                $error = "-";
                $order_id = (string) $okId;
            }
        }

        // --- Transaction only for result persistence ---
        $conn->beginTransaction();

        // Determine the new order_detail based on whether we got an order ID.
        // Ambiguous transport failures (timeout / 5xx / curl error) may mean the
        // provider already accepted the order: never auto-retry those, a second
        // "add" call would create a duplicate provider order we pay for twice.
        $httpCode = is_array($get_order ?? null) ? (int) ($get_order["_http_code"] ?? 0) : 0;
        $errorText = is_array($get_order ?? null) ? (string) ($get_order["error"] ?? "") : "";
        $ambiguousFailure = $order_id === "" && (
            $httpCode === 0 || $httpCode >= 500 || stripos($errorText, "curl error") !== false
            || !is_array($get_order ?? null) || trim($errorText) === ''
            || !empty($get_order['_outcome_uncertain'])
        );
        $newDetail = $order_id !== ""
            ? ""
            : ($ambiguousFailure ? "submission_uncertain" : "cronpending");
        if ($newDetail === "submission_uncertain") {
            Logger::error("Provider submission outcome unknown — manual reconcile", [
                "order_id" => (int) $order["order_id"],
                "provider" => (int) ($order["service_api"] ?? 0),
            ], "orders");
        }

        // Persist result
        $lastErrorSql = $order_id !== "" ? "0" : "last_error + 1";
        $update_order = $conn->prepare("
            UPDATE orders
               SET order_start          = :start,
                   order_error          = :error,
                   api_orderid          = :orderid,
                   order_detail         = :detail,
                   api_charge           = :api_charge,
                   api_currencycharge   = :api_currencycharge,
                   order_profit         = :profit,
                   last_error           = {$lastErrorSql},
                   last_check           = NOW()
             WHERE order_id = :id
        ");
        $ok = $update_order->execute([
            "start" => $start_count,
            "error" => $error,
            "orderid" => $order_id === "" ? 0 : $order_id,
            "detail" => $newDetail,
            "api_charge" => $api_charge,
            "api_currencycharge" => $currencycharge,
            "profit" => $api_charge * $currencycharge,
            "id" => $order["order_id"],
        ]);

        if ($ok) {
            $conn->commit();
            $providerRejected =
                $order_id === "" &&
                $newDetail !== "submission_uncertain" && // unknown outcome: do not auto-refund
                is_array($get_order ?? null) &&
                isset($get_order["error"]) &&
                !isset($get_order["order"]);
            if ($providerRejected) {
                $attempts = (int) $conn
                    ->query("SELECT last_error FROM orders WHERE order_id = " . (int) $order["order_id"])
                    ->fetchColumn();
                if ($attempts >= 3) {
                    apiOrdersFailAndRefund($conn, (int) $order["order_id"], (string) $error);
                }
            }
        } else {
            $conn->rollBack();
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        // Retry logic: increment last_error, set terminal state at threshold
        $retry = $conn->prepare(
            "UPDATE orders
             SET order_detail = CASE
                     WHEN last_error + 1 >= 3 THEN 'retry_exhausted'
                     ELSE 'submission_uncertain'
                 END,
                 order_error = CASE
                     WHEN last_error + 1 >= 3 THEN 'provider_retry_exhausted'
                     ELSE '-'
                 END,
                 last_error = last_error + 1,
                 last_check = NOW()
             WHERE order_id = :id",
        );
        $retry->execute([
            "id" => $order["order_id"],
        ]);
        Logger::cron("api_orders_exception", [
            "order_id" => (int) $order["order_id"],
            "error" => substr(get_class($e) . ":" . $e->getMessage(), 0, 255),
        ]);
    }
}

Logger::cron("Api orders completed", [
    "orders_processed" => count($orders ?? []),
]);
