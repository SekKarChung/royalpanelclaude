<?php

if (route(1) == "v2"):
    header("Content-Type: application/json");

    // Shared order-validation / link-normalization helpers (neworderNormalizeLink,
    // neworderCommentLines) so API orders match the web new-order flow exactly.
    require_once __DIR__ . "/../../lib/neworder_page.php";

    function servicePackage($type)
    {
        switch ($type) {
            case 1:
                $service_type = "Default";
                break;
            case 2:
                $service_type = "Package";
                break;
            case 3:
                $service_type = "Custom Comments";
                break;
            case 4:
                $service_type = "Custom Comments Package";
                break;
            default:
                $service_type = "Subscriptions";
                break;
        }
        return $service_type;
    }

    /** Keep API pricing consistent with the new-order page. */
    /**
     * The client's per-1000 rate after coustm_rate and level discounts, as an
     * exact decimal string (money.php). Reads the same DECIMAL(20,8) price as
     * the new-order and mass-order pages (client price, else service price)
     * without client_price()'s float and 4-decimal rounding, so a service
     * costs the same through every channel.
     */
    function apiClientRate($serviceId, array $clientDetail): string
    {
        $conn = $GLOBALS["conn"];
        $q = $conn->prepare(
            "SELECT COALESCE(cp.service_price, s.service_price)
               FROM services s
               LEFT JOIN clients_price cp ON cp.service_id = s.service_id AND cp.client_id = :client
              WHERE s.service_id = :service",
        );
        $q->execute(["client" => $clientDetail["client_id"], "service" => $serviceId]);
        $base = $q->fetchColumn();
        $base = is_numeric($base) ? (string) $base : "0";
        $rate = neworderApplyClientDiscounts($conn, $base, $clientDetail)["rate_exact"];
        return moneyCmp($rate, "0") < 0 ? moneyNormalize(0) : $rate;
    }

    /** Maps internal order_status to the status text used by the common SMM API v2. */
    function apiOrderStatusLabel($status): string
    {
        $map = [
            "pending" => "Pending",
            "awaiting" => "Pending",
            "processing" => "Processing",
            "inprogress" => "In progress",
            "completed" => "Completed",
            "partial" => "Partial",
            "canceled" => "Canceled",
        ];
        $key = strtolower(trim((string) $status));
        return $map[$key] ?? ucfirst($key);
    }

    /** Raised when an INSERT loses the (client_id, order_request_key) uniqueness race. */
    class ApiDuplicateOrderException extends RuntimeException
    {
        public int $orderId;

        public function __construct(int $orderId)
        {
            parent::__construct("Duplicate API order.");
            $this->orderId = $orderId;
        }
    }

    /** Deterministic per-payload idempotency key (retries of one submission share it). */
    function apiOrderRequestKey($clientId, $serviceId, string $normalizedLink, array $parts): string
    {
        return hash(
            "sha256",
            $clientId . "|" . $serviceId . "|" . $normalizedLink . "|" . implode("|", $parts),
        );
    }

    /** Rows already stored for this client + request key (idempotent retry detection). */
    function apiExistingOrderRow($conn, $clientId, string $requestKey): ?array
    {
        if ($requestKey === "") {
            return null;
        }
        $stmt = $conn->prepare(
            "SELECT order_id, order_status, order_create FROM orders
              WHERE client_id = :cid AND order_request_key = :rkey
              ORDER BY order_id DESC LIMIT 1",
        );
        $stmt->execute(["cid" => (int) $clientId, "rkey" => $requestKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Existing order id for this client + request key (0 when none). */
    function apiExistingOrderId($conn, $clientId, string $requestKey): int
    {
        $row = apiExistingOrderRow($conn, $clientId, $requestKey);
        return $row ? (int) $row["order_id"] : 0;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header("Content-Type: application/json");
        print_r(json_encode(["error" => "Method Not Allowed. Use POST."]));
        die();
    }

    // API input is data, not HTML. Escaping it here corrupts signed keys, URLs,
    // and comments before the values are stored or sent to a provider.
    // field[]=... arrives as an array: casting it to string emits a PHP warning
    // and strtotime() would throw a TypeError. Such fields read as "" and are
    // reported as invalid for "add" below.
    $apiArrayFields = [];
    $apiInput = static function (string $field, bool $trim = true) use (&$apiArrayFields): string {
        $value = $_POST[$field] ?? "";
        if (!is_scalar($value)) {
            $apiArrayFields[] = $field;
            return "";
        }
        return $trim ? trim((string) $value) : (string) $value;
    };
    $action = strtolower($apiInput("action"));
    $key = $apiInput("key");
    $orderid = $apiInput("order");
    $serviceid = $apiInput("service");
    $quantity = $apiInput("quantity");
    $link = $apiInput("link");
    $username = $apiInput("username");
    $posts = $apiInput("posts");
    $delay = $apiInput("delay");
    $otoMin = $apiInput("min");
    $otoMax = $apiInput("max");
    $oldPosts = $apiInput("old_posts");
    $comments = $apiInput("comments", false);
    $runs = $apiInput("runs");
    $interval = $apiInput("interval");
    $minimumDripfeedInterval = max(
        1,
        (int)($settings["minimum_dripfeed_interval"] ?? 1),
    );
    $expiryRaw = $apiInput("expiry");
    $expiryTimestamp = $expiryRaw !== "" ? strtotime($expiryRaw) : false;
    $expiry = $expiryTimestamp !== false ? date("Y-m-d", $expiryTimestamp) : "1970-01-01";
    $ordersRaw = $apiInput("orders");
    $refillId = $apiInput("refill");
    $subscriptions = 0;

    // Reject non-integer numeric input before any arithmetic (prevents TypeError / HTTP 500).
    $apiNumericError = null;
    if ($action === "add") {
        foreach (["quantity" => $quantity, "runs" => $runs, "interval" => $interval] as $apiField => $apiValue) {
            if ($apiValue !== "" && !preg_match('/^\d{1,9}$/', $apiValue)) {
                $apiNumericError = "Invalid value for field: " . $apiField;
                break;
            }
        }
        if ($apiNumericError === null && $apiArrayFields) {
            $apiNumericError = "Invalid value for field: " . $apiArrayFields[0];
        }
    }

    $client = $conn->prepare("SELECT * FROM clients WHERE apikey=:key ");
    $client->execute(["key" => $key]);
    $clientDetail = $client->fetch(PDO::FETCH_ASSOC);

    if (empty($action) || empty($key)):
        $output = ["error" => "Incorrect request"];
        ## actionlar başla ##
        ## sipariş geç ##
        // count custom comments

        // --- IDEMPOTENCY CHECK: Prevent duplicate API orders for same service+link ---
        // count custom comments
        // Sipariş miktarı
        /* manuel sipariş - başla */
        //$conn->beginTransaction();
        //$conn->commit();
        //$conn->rollBack();
        /* manuel sipariş - bitir */
        /* api ile sipariş - başla */
        //$conn->beginTransaction();
        // Subscription orders: only 'Subscription reselling' uses cronpending (api_subscriptions.php)
        // All other types use empty string so local_auto_orders.php can pick them up
        //$conn->commit();
        // $conn->rollBack();
        /* api ile sipariş - bitir */
        ## sipariş geç  bitti ##
    elseif (!$client->rowCount()):
        $output = ["error" => "Invalid API key", "status" => "102"];
    elseif ($clientDetail["client_type"] == 1):
        $output = ["error" => "Account is inactive", "status" => "103"];
    else:
        if ($action == "balance"):
            $output = [
                "balance" => (float) balanceFormat($clientDetail["balance"]),
                "currency" => abcus("id", $settings["site_currency"], "name"),
            ];
        elseif ($action == "status" && $ordersRaw === ""):
            $order = $conn->prepare(
                "SELECT * FROM orders WHERE order_id=:id && client_id=:client ",
            );
            $order->execute([
                "client" => $clientDetail["client_id"],
                "id" => $orderid,
            ]);
            $orderDetail = $order->fetch(PDO::FETCH_ASSOC);
            if ($order->rowCount()):
                if ($orderDetail["subscriptions_type"] == 2):
                    $output = [
                        "status" => ucwords(
                            $orderDetail["subscriptions_status"],
                        ),
                        "posts" => $orderDetail["subscriptions_posts"],
                    ];
                elseif ($orderDetail["dripfeed"] != 1):
                    $dripfeedStatus = strtolower((string) ($orderDetail["dripfeed_status"] ?? "active"));
                    $output = [
                        "charge" => (float) rateFormat($orderDetail["order_charge"]),
                        "start_count" => $orderDetail["order_start"],
                        "status" => $dripfeedStatus === "completed"
                            ? "Completed"
                            : ($dripfeedStatus === "canceled"
                                ? "Canceled"
                                : apiOrderStatusLabel($orderDetail["order_status"] === "pending"
                                    ? "inprogress" : $orderDetail["order_status"])),
                        "remains" => $orderDetail["order_remains"],
                        "currency" => abcus(
                            "id",
                            $settings["site_currency"],
                            "name",
                        ),
                    ];
                else:
                    $output = [
                        "charge" => (float) rateFormat($orderDetail["order_charge"]),
                        "start_count" => $orderDetail["order_start"],
                        "status" => apiOrderStatusLabel($orderDetail["order_status"]),
                        "remains" => $orderDetail["order_remains"],
                        "currency" => abcus(
                            "id",
                            $settings["site_currency"],
                            "name",
                        ),
                    ];
                endif;
            else:
                $output = ["error" => "Incorrect order ID", "status" => "104"];
            endif;
        elseif (($action == "orders" || $action == "status") && $ordersRaw !== ""):
            $orderIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $ordersRaw)), fn($id) => $id > 0)));
            if (empty($orderIds)):
                $output = ["error" => "No valid order IDs provided.", "status" => "104"];
            elseif (count($orderIds) > 100):
                $output = ["error" => "A maximum of 100 order IDs may be requested at once.", "status" => "107"];
            else:
                $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
                $multiStmt = $conn->prepare(
                    "SELECT order_id, order_charge, order_start, order_status, order_remains,
                            dripfeed, dripfeed_runs, dripfeed_status, subscriptions_type, subscriptions_status, subscriptions_posts
                     FROM orders
                     WHERE client_id = ? AND order_id IN ($placeholders)"
                );
                $multiStmt->execute(array_merge([$clientDetail["client_id"]], array_values($orderIds)));
                $output = [];
                foreach ($multiStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $oid = (string)$row["order_id"];
                    if ($row["subscriptions_type"] == 2):
                        $output[$oid] = [
                            "status" => ucwords($row["subscriptions_status"]),
                            "posts" => $row["subscriptions_posts"],
                        ];
                    elseif ($row["dripfeed"] != 1):
                        $rowDripfeedStatus = strtolower((string) ($row["dripfeed_status"] ?? "active"));
                        $output[$oid] = [
                            "charge" => (float) rateFormat($row["order_charge"]),
                            "start_count" => $row["order_start"],
                            "status" => $rowDripfeedStatus === "completed"
                                ? "Completed"
                                : ($rowDripfeedStatus === "canceled"
                                    ? "Canceled"
                                    : apiOrderStatusLabel($row["order_status"] === "pending"
                                        ? "inprogress" : $row["order_status"])),
                            "remains" => $row["order_remains"],
                            "currency" => abcus("id", $settings["site_currency"], "name"),
                        ];
                    else:
                        $output[$oid] = [
                            "charge" => (float) rateFormat($row["order_charge"]),
                            "start_count" => $row["order_start"],
                            "status" => apiOrderStatusLabel($row["order_status"]),
                            "remains" => $row["order_remains"],
                            "currency" => abcus("id", $settings["site_currency"], "name"),
                        ];
                    endif;
                }
                foreach ($orderIds as $oid) {
                    if (!isset($output[(string)$oid])) {
                        $output[(string)$oid] = ["error" => "Incorrect order ID"];
                    }
                }
            endif;
        elseif ($action == "refill"):
            if (empty($orderid)):
                $output = ["error" => "Order ID required.", "status" => "107"];
            else:
                $refillOrder = $conn->prepare(
                    "SELECT o.*, s.service_name, s.refill_type, s.refill_period, sa.api_key, sa.api_url
                     FROM orders o
                     LEFT JOIN services s ON s.service_id = o.service_id
                     LEFT JOIN service_api sa ON sa.id = o.order_api
                     WHERE o.order_id = :id AND o.client_id = :client
                     LIMIT 1"
                );
                $refillOrder->execute(["id" => $orderid, "client" => $clientDetail["client_id"]]);
                $refillOrderRow = $refillOrder->fetch(PDO::FETCH_ASSOC);
                if (!$refillOrderRow):
                    $output = ["error" => "Order not found.", "status" => "104"];
                elseif (($refillOrderRow["service_name"] ?? null) === null
                    || empty($refillOrderRow["api_key"])
                    || empty($refillOrderRow["api_url"])):
                    // Keep the client's historical order visible; the service/provider row is gone.
                    $output = ["error" => "Service no longer available", "status" => "104"];
                else:
                    require_once __DIR__ . "/../../lib/orders_page.php";
                    $latestRefill = $conn->prepare(
                        "SELECT id, refill_status, creation_date, status_updated
                         FROM refill_status
                         WHERE order_id = :order_id AND client_id = :client_id
                         ORDER BY id DESC LIMIT 1"
                    );
                    $latestRefill->execute([
                        "order_id" => $refillOrderRow["order_id"],
                        "client_id" => $clientDetail["client_id"],
                    ]);
                    $refillState = ordersComputeRefillState(
                        $refillOrderRow,
                        $latestRefill->fetch(PDO::FETCH_ASSOC) ?: null,
                    );
                    if ($refillState["state"] !== "available"):
                    $output = ["error" => "Order is not eligible for refill.", "status" => "118"];
                    else:
                        $lockName = "orders:refill:" . (int) $refillOrderRow["order_id"];
                        $locked = (int) $conn->query(
                            "SELECT GET_LOCK(" . $conn->quote($lockName) . ", 5)"
                        )->fetchColumn();
                        if ($locked !== 1):
                            $output = ["error" => "Refill request is already in progress.", "status" => "118"];
                        else:
                            try {
                                $latestRefill->execute([
                                    "order_id" => $refillOrderRow["order_id"],
                                    "client_id" => $clientDetail["client_id"],
                                ]);
                                if (ordersComputeRefillState($refillOrderRow, $latestRefill->fetch(PDO::FETCH_ASSOC) ?: null)["state"] !== "available") {
                                    $output = ["error" => "Order is not eligible for refill.", "status" => "118"];
                                } else {
                                    $providerResponse = (new SMMApi())->action([
                                        "key" => $refillOrderRow["api_key"],
                                        "action" => "refill",
                                        "order" => $refillOrderRow["api_orderid"],
                                    ], $refillOrderRow["api_url"]);
                                    if (is_object($providerResponse)) {
                                        $providerResponse = get_object_vars($providerResponse);
                                    }
                                    $providerError = is_array($providerResponse)
                                        ? trim((string) ($providerResponse["error"] ?? ""))
                                        : "Provider did not accept the refill.";
                                    if (!is_array($providerResponse) || $providerError !== "" || empty($providerResponse["refill"])) {
                                        $output = ["error" => $providerError !== "" ? $providerError : "Provider did not accept the refill.", "status" => "118"];
                                    } else {
                                        $now = date("Y-m-d H:i:s");
                                        $refillInsert = $conn->prepare(
                                            "INSERT INTO refill_status
                                                (client_id, order_id, refill_apiid, order_apiid, refill_status, creation_date, ending_date, order_url, service_name)
                                             VALUES
                                                (:client_id, :order_id, :refill_apiid, :order_apiid, 'Pending', :creation_date, :ending_date, :order_url, :service_name)"
                                        );
                                        $refillInsert->execute([
                                            "client_id" => $clientDetail["client_id"],
                                            "order_id" => $refillOrderRow["order_id"],
                                            "refill_apiid" => (string) $providerResponse["refill"],
                                            "order_apiid" => $refillOrderRow["api_orderid"],
                                            "creation_date" => $now,
                                            "ending_date" => date("Y-m-d H:i:s", strtotime($now) + ORDERS_REFILL_COOLDOWN_SECONDS),
                                            "order_url" => $refillOrderRow["order_url"],
                                            "service_name" => $refillOrderRow["service_name"],
                                        ]);
                                        $output = ["refill" => (string) $conn->lastInsertId()];
                                    }
                                }
                            } finally {
                                $conn->exec("SELECT RELEASE_LOCK(" . $conn->quote($lockName) . ")");
                            }
                        endif;
                    endif;
                endif;
            endif;
        elseif ($action == "refill_status"):
            if (empty($refillId)):
                $output = ["error" => "Refill ID required.", "status" => "107"];
            else:
                $refillStmt = $conn->prepare(
                    "SELECT id, refill_status FROM refill_status WHERE id = :id AND client_id = :client"
                );
                $refillStmt->execute(["id" => $refillId, "client" => $clientDetail["client_id"]]);
                $refillRow = $refillStmt->fetch(PDO::FETCH_ASSOC);
                if (!$refillRow):
                    $output = ["error" => "Refill not found.", "status" => "104"];
                else:
                    $output = ["status" => ucfirst($refillRow["refill_status"])];
                endif;
            endif;
        elseif ($action == "poll"):
            $output = ["answer_number" => "0"];
        elseif (in_array($action, ["ticket_add", "ticket_status", "ticket_reply"], true)):
            // Order-ticket forwarding for child panels (see core/lib/child_panel_tickets.php).
            require_once __DIR__ . "/../../lib/child_panel_tickets.php";
            try {
                $output = match ($action) {
                    "ticket_add" => childPanelTicketApiAdd($conn, $clientDetail, $_POST),
                    "ticket_status" => childPanelTicketApiStatus($conn, $clientDetail, $_POST),
                    "ticket_reply" => childPanelTicketApiReply($conn, $clientDetail, $_POST),
                };
            } catch (Throwable $ticketApiError) {
                Logger::error("Child panel ticket API failed", ["action" => $action, "error" => $ticketApiError->getMessage()], "tickets");
                $output = ["error" => "Ticket request failed.", "status" => "112"];
            }
        elseif ($action == "services"):
            $servicesRows = $conn->prepare(
                "SELECT *, services.name_lang as name_lang FROM services INNER JOIN categories ON categories.category_id=services.category_id WHERE categories.category_type=:type2 && services.service_type=:type  ORDER BY categories.category_line,services.service_line ASC ",
            );
            $servicesRows->execute(["type" => 2, "type2" => 2]);
            $servicesRows = $servicesRows->fetchAll(PDO::FETCH_ASSOC);

            $services = [];

            $clientServices = [];
            $csStmt = $conn->prepare("SELECT service_id FROM clients_service WHERE client_id = :cid");
            $csStmt->execute(["cid" => $clientDetail["client_id"]]);
            foreach ($csStmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                $clientServices[$sid] = true;
            }

            $clientCategories = [];
            $ccStmt = $conn->prepare("SELECT category_id FROM clients_category WHERE client_id = :cid");
            $ccStmt->execute(["cid" => $clientDetail["client_id"]]);
            foreach ($ccStmt->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                $clientCategories[$cid] = true;
            }

            // PERFORMANCE: Fetch default language once outside the loop
            $langStmt = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
            $langStmt->execute(["default" => 1]);
            $defaultLangRow = $langStmt->fetch(PDO::FETCH_ASSOC);
            $default_lang = $language_code["language_code"] ?? ($defaultLangRow["language_code"] ?? "ar");

            // Optional: average completion time of recent orders, in seconds.
            // Requested by child panels (average_time=1) when importing service details.
            $apiAverageSeconds = [];
            if ((string) ($_POST["average_time"] ?? "") === "1") {
                $avgStmt = $conn->query(
                    "SELECT service_id,
                            ROUND(AVG(TIMESTAMPDIFF(SECOND, order_create, last_check))) AS avg_seconds
                       FROM orders
                      WHERE order_status = 'completed'
                        AND last_check >= order_create
                        AND order_create >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                      GROUP BY service_id
                     HAVING COUNT(*) >= 3",
                );
                foreach ($avgStmt->fetchAll(PDO::FETCH_ASSOC) as $avgRow) {
                    $apiAverageSeconds[(int) $avgRow["service_id"]] = (int) $avgRow["avg_seconds"];
                }
            }

            foreach ($servicesRows as $serviceRow) {
                if (
                    ($serviceRow["service_secret"] == 2 ||
                        ($clientServices[$serviceRow["service_id"]] ?? false)) &&
                    ($serviceRow["category_secret"] == 2 ||
                        ($clientCategories[$serviceRow["category_id"]] ?? false))
                ):
                    $multiName = json_decode($serviceRow["name_lang"], true);
                    $multiDesc = json_decode(
                        $serviceRow["description_lang"],
                        true,
                    );

                    $name = $multiName[$default_lang] ?? null;
                    $desc = $multiDesc[$default_lang] ?? null;

                    $s["rate"] = (float) rateFormat(apiClientRate($serviceRow["service_id"], $clientDetail));
                    $s["service"] = $serviceRow["service_id"];
                    $s["category"] = $serviceRow["category_name"];
                    $s["name"] = $name ?? $serviceRow["service_name"];
                    $s["desc"] = $desc ?? $serviceRow["service_description"];
                    $s["type"] = servicePackage($serviceRow["service_package"]);
                    $s["min"] = $serviceRow["service_min"];
                    $s["max"] = $serviceRow["service_max"];
                    $s["refill"] = (int) ($serviceRow["refill_type"] ?? 1) === 2;
                    if ((string) ($_POST["average_time"] ?? "") === "1") {
                        $s["average_time"] = $apiAverageSeconds[(int) $serviceRow["service_id"]]
                            ?? (isset($serviceRow["service_avg_seconds"]) ? (int) $serviceRow["service_avg_seconds"] : null);
                    }
                    array_push($services, $s);
                endif;
            }
            $output = $services;
        elseif ($action == "add" && $apiNumericError !== null):
            $output = ["error" => $apiNumericError, "status" => 107];
        elseif ($action == "add"):
            $clientBalance = $clientDetail["balance"];
            $serviceDetail = $conn->prepare(
                "SELECT * FROM services INNER JOIN categories ON categories.category_id=services.category_id LEFT JOIN service_api ON service_api.id=services.service_api WHERE services.service_id=:id ",
            );
            $serviceDetail->execute(["id" => $serviceid]);
            $serviceDetail = $serviceDetail->fetch(PDO::FETCH_ASSOC);

            if (!$serviceDetail):
                $output = ["error" => "Service is inactive or not found", "status" => "105"];
            else:
            $search = $conn->prepare(
                "SELECT * FROM clients_service WHERE service_id=:service && client_id=:c_id ",
            );
            $search->execute([
                "service" => $serviceid,
                "c_id" => $clientDetail["client_id"],
            ]);
            $search2 = $conn->prepare(
                "SELECT * FROM clients_category WHERE category_id=:category && client_id=:c_id ",
            );
            $search2->execute([
                "category" => $serviceDetail["category_id"],
                "c_id" => $clientDetail["client_id"],
            ]);

            if (
                ($serviceDetail["service_secret"] == 2 ||
                    $search->rowCount()) &&
                $serviceDetail["category_type"] == 2 &&
                $serviceDetail["service_type"] == 2 &&
                ($serviceDetail["category_secret"] == 2 || $search2->rowCount())
            ):
                if (
                    $serviceDetail["service_package"] == 2):
                    $price = moneyNormalize(apiClientRate($serviceDetail["service_id"], $clientDetail));
                    $quantity = (int) $serviceDetail["service_min"];
                    $serviceDetail["service_min"] = $quantity;
                    $serviceDetail["service_max"] = $quantity;
                elseif (
                    $serviceDetail["service_package"] == 3 ||
                    $serviceDetail["service_package"] == 4
                ):
                    $commentLines = neworderCommentLines($comments);
                    $comments = implode("\n", $commentLines);
                    $quantity = count($commentLines);
                    $price = moneyPerThousand(apiClientRate($serviceDetail["service_id"], $clientDetail), $quantity);
                    $extras = json_encode(["comments" => $comments]);
                    $subscriptions_status = "active";
                    $subscriptions = 1;
                else:
                    // Already checked as "" or digits above; "" (omitted, or a
                    // subscription package) becomes 0 so the arithmetic cannot
                    // throw a TypeError. Empty quantity is rejected below.
                    $quantity = (int) $quantity;
                    $price = moneyPerThousand(apiClientRate($serviceDetail["service_id"], $clientDetail), $quantity);
                endif;

                if ($runs && $interval):
                    $dripfeed = 2;
                    $totalcharges = moneyMul($price, (int) $runs);
                    $totalquantity = $quantity * $runs;
                    $price = $totalcharges;
                else:
                    $dripfeed = 1;
                    $totalcharges = $price;
                    $totalquantity = $quantity;
                endif;

                $price = moneyAbs($price);

                if (($runs && empty($interval)) || ($interval && empty($runs))):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $dripfeed == 2 &&
                    ((int)$serviceDetail["service_package"] !== 1 ||
                        (int)$serviceDetail["service_dripfeed"] !== 2)
                ):
                    $output = [
                        "error" => "The selected service does not support drip-feed.",
                        "status" => 107,
                    ];
                elseif ($dripfeed == 2 && (int)$interval < $minimumDripfeedInterval):
                    $output = [
                        "error" => "Drip-feed interval must be at least {$minimumDripfeedInterval} minute(s).",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] == 1 &&
                    (empty($link) || empty($quantity))
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif ($serviceDetail["service_package"] == 2 && empty($link)):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] == 3 &&
                    (empty($link) || empty($comments))
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] == 4 &&
                    (empty($link) || empty($comments))
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    !(
                        $serviceDetail["service_package"] >= 11 &&
                        $serviceDetail["service_package"] <= 19
                    ) &&
                    (($dripfeed == 2 &&
                        $totalquantity < $serviceDetail["service_min"]) ||
                        ($dripfeed == 1 &&
                            $quantity < $serviceDetail["service_min"]))
                ):
                    $output = [
                        "error" => "You did not meet the minimum number.",
                        "status" => 108,
                    ];
                elseif (
                    !(
                        $serviceDetail["service_package"] >= 11 &&
                        $serviceDetail["service_package"] <= 19
                    ) &&
                    (($dripfeed == 2 &&
                        $totalquantity > $serviceDetail["service_max"]) ||
                        ($dripfeed == 1 &&
                            $quantity > $serviceDetail["service_max"]))
                ):
                    $output = [
                        "error" => "Maximum number exceeded.",
                        "status" => 109,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    empty($username)
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    empty($otoMin)
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    empty($otoMax)
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    empty($posts)
                ):
                    $output = [
                        "error" => "You must fill in the required fields.",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    preg_match('/^\d{1,9}$/', $otoMin) !== 1
                ):
                    $output = [
                        "error" => "Invalid value for field: min",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    preg_match('/^\d{1,9}$/', $otoMax) !== 1
                ):
                    $output = [
                        "error" => "Invalid value for field: max",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    preg_match('/^\d{1,9}$/', $posts) !== 1
                ):
                    $output = [
                        "error" => "Invalid value for field: posts",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    $oldPosts !== "" &&
                    preg_match('/^\d{1,9}$/', $oldPosts) !== 1
                ):
                    $output = [
                        "error" => "Invalid value for field: old_posts",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    $delay !== "" &&
                    preg_match('/^\d{1,9}$/', $delay) !== 1
                ):
                    $output = [
                        "error" => "Invalid value for field: delay",
                        "status" => 107,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    $otoMax < $otoMin
                ):
                    $output = [
                        "error" =>
                            "The minimum number cannot be greater than the maximum number.",
                        "status" => 110,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    $otoMin < $serviceDetail["service_min"]
                ):
                    $output = [
                        "error" => "You did not meet the minimum number.",
                        "status" => 111,
                    ];
                elseif (
                    $serviceDetail["service_package"] >= 11 &&
                    $serviceDetail["service_package"] <= 19 &&
                    $otoMax > $serviceDetail["service_max"]
                ):
                    $output = [
                        "error" => "Maximum number exceeded",
                        "status" => 112,
                    ];
                elseif (
                    (int) $clientDetail["balance_type"] === 2 &&
                    !moneyWalletCanPay($clientDetail, $price)
                ):
                    $output = [
                        "error" => "You have insufficient balance",
                        "status" => 113,
                    ];
                elseif (
                    (int) $clientDetail["balance_type"] === 1 &&
                    !moneyWalletCanPay($clientDetail, $price)
                ):
                    $output = [
                        "error" => "You have insufficient balance",
                        "status" => 113,
                    ];
                elseif (moneyCmp($price, "0") < 0):
                    $output = [
                        "error" => "You have insufficient balance",
                        "status" => 114,
                    ];
                elseif (strstr($price, "-")):
                    $output = [
                        "error" => "You have insufficient balance",
                        "status" => 115,
                    ];
                else:
                    if (!$runs):
                        $runs = 1;
                    endif;

                    if ($runs < 1) {
                        $runs = 1;
                    }

                    $normalizedLink = neworderNormalizeLink($link);

                    if (!empty($serviceDetail["deny_duplicates"]) && $normalizedLink !== ""):
                        $dupCheck = $conn->prepare(
                            "SELECT order_id FROM orders
                     WHERE client_id = :cid
                       AND service_id = :sid
                       AND TRIM(TRAILING '/' FROM order_url) = :url AND order_create >= (NOW() - INTERVAL 90 DAY)
                       AND order_status IN ('pending','processing','inprogress')
                     LIMIT 1",
                        );
                        $dupCheck->execute([
                            "cid" => $clientDetail["client_id"],
                            "sid" => $serviceid,
                            "url" => $normalizedLink,
                        ]);
                        if ($dupCheck->rowCount() > 0):
                            $output = [
                                "error" => "Duplicate order",
                                "status" => "116",
                            ];
                            print_r(json_encode($output));
                            die();
                        endif;
                    endif;

                    if (
                        $serviceDetail["service_package"] == 3 ||
                        $serviceDetail["service_package"] == 4
                    ):
                        $commentLines = neworderCommentLines($comments);
                        $comments = implode("\n", $commentLines);
                        $quantity = count($commentLines);
                        $price = moneyPerThousand(apiClientRate($serviceDetail["service_id"], $clientDetail), $quantity);
                        $extras = json_encode(["comments" => $comments]);
                        $subscriptions_status = "active";
                        $subscriptions = 1;
                    elseif (
                        $serviceDetail["service_package"] >= 11 &&
                        $serviceDetail["service_package"] <= 19
                    ):
                        $quantity = $otoMin . "-" . $otoMax;
                        $price = moneyNormalize(0);
                        $extras = json_encode([]);
                        $subscriptions = 2;
                        $subscriptions_status = "active";
                    else:
                        $posts = 0;
                        $delay = 0;
                        $expiry = "1970-01-01";
                        $extras = json_encode([]);
                        $subscriptions_status = "active";
                        $subscriptions = 1;
                    endif;

                    // Values for integer columns must already be integers: in MySQL strict
                    // mode "" and "10-20" are rejected instead of quietly truncated. A
                    // subscription's range lives in subscriptions_min/max, and its
                    // order_quantity is 0, as on the new-order page.
                    $orderQuantity = $subscriptions == 2 ? 0 : (int) $quantity;
                    $subscriptionPosts = (int) $posts;
                    $subscriptionDelay = (int) $delay;
                    $subscriptionMin = (int) $otoMin;
                    $subscriptionMax = (int) $otoMax;

                    // Idempotent retries: an identical payload within the retry window
                    // returns the order that already exists instead of charging twice.
                    $apiRequestKeyBase = apiOrderRequestKey(
                        $clientDetail["client_id"],
                        $serviceDetail["service_id"],
                        $normalizedLink,
                        [
                            (string) $quantity,
                            (string) max(1, (int) $runs),
                            (string) (int) $interval,
                            (string) $username,
                            (string) $posts,
                            (string) $otoMin,
                            (string) $otoMax,
                        ],
                    );
                    $apiRequestKey = $apiRequestKeyBase;
                    $existingApiOrderId = 0;
                    $existingApiOrder = apiExistingOrderRow($conn, $clientDetail["client_id"], $apiRequestKeyBase);
                    if ($existingApiOrder !== null):
                        $existingAgeSeconds = time() - (int) strtotime((string) ($existingApiOrder["order_create"] ?? ""));
                        if (in_array((string) $existingApiOrder["order_status"], ["pending", "processing", "inprogress"], true)
                            && $existingAgeSeconds >= 0 && $existingAgeSeconds <= 120):
                            $existingApiOrderId = (int) $existingApiOrder["order_id"];
                        else:
                            // A finished identical order must not block a genuine re-order.
                            $apiRequestKey = hash("sha256", $apiRequestKeyBase . "|" . intdiv(time(), 600));
                        endif;
                    endif;

                    if ($existingApiOrderId > 0):
                        $output = ["status" => 100, "order" => $existingApiOrderId];
                    elseif ($serviceDetail["service_api"] == 0):
                        try {
                            $conn->beginTransaction();

                            // Lock client row to prevent concurrent balance debits
                            $lockStmt = $conn->prepare(
                                "SELECT balance, spent, balance_type, debit_limit
                                 FROM clients
                                 WHERE client_id = :id
                                 FOR UPDATE",
                            );
                            $lockStmt->execute(["id" => $clientDetail["client_id"]]);
                            $lockedClient = $lockStmt->fetch(PDO::FETCH_ASSOC);
                            if (!$lockedClient) {
                                throw new RuntimeException("Client account not found.");
                            }

                            // Re-validate balance against locked row
                            $insufficient = !moneyWalletCanPay($lockedClient, $price);
                            if ($insufficient) {
                                throw new RuntimeException("Insufficient balance.");
                            }

                            $insert = $conn->prepare(
                                "INSERT INTO orders SET order_where=:order_where, order_start=:count, order_profit=:profit, order_error=:error, order_detail=:detail, client_id=:c_id, service_id=:s_id, order_extras=:extras,order_quantity=:quantity, order_charge=:price, order_url=:url, order_url_norm=:url_norm, order_request_key=:request_key, dripfeed=:dripfeed, dripfeed_runs=:runs, dripfeed_interval=:interval, dripfeed_totalcharges=:totalcharges, dripfeed_totalquantity=:totalquantity, dripfeed_delivery=0, order_create=:create, last_check=:last,
                        subscriptions_status=:s_status, subscriptions_type=:subscriptions, subscriptions_username=:username, subscriptions_posts=:posts,
                        subscriptions_old_posts=:old_posts, subscriptions_delay=:delay, subscriptions_min=:min, subscriptions_max=:max, subscriptions_expiry=:expiry ",
                            );
                            try {
                                $insert->execute([
                                    "order_where" => "api",
                                    "count" => 0,
                                    "c_id" => $clientDetail["client_id"],
                                    "error" => "-",
                                    // Local orders carry no provider state, as on the new-order page.
                                    "detail" => "",
                                    "s_id" => $serviceDetail["service_id"],
                                    "extras" => $extras,
                                    "quantity" => $orderQuantity,
                                    "price" => $price,
                                    "profit" => $price,
                                    "url" => $link,
                                    "url_norm" => $normalizedLink,
                                    "request_key" => $apiRequestKey,
                                    "dripfeed" => $dripfeed,
                                    "runs" => max(1, (int) $runs),
                                    "interval" => (int) $interval,
                                    "totalcharges" => $totalcharges,
                                    "totalquantity" => $totalquantity,
                                    "create" => date("Y.m.d H:i:s"),
                                    "last" => date("Y.m.d H:i:s"),
                                    // Same subscription fields as the provider insert below, so a
                                    // local package 11-19 order is a real subscription (type 2).
                                    "s_status" => $subscriptions_status ?? "active",
                                    "subscriptions" => $subscriptions,
                                    "username" => $username,
                                    "posts" => $subscriptionPosts,
                                    "old_posts" => $oldPosts === "" ? 0 : (int) $oldPosts,
                                    "delay" => $subscriptionDelay,
                                    "min" => $subscriptionMin,
                                    "max" => $subscriptionMax,
                                    "expiry" => $expiry,
                                ]);
                            } catch (PDOException $dupInsert) {
                                if ((string) $dupInsert->getCode() === "23000") {
                                    $raceOrderId = apiExistingOrderId($conn, $clientDetail["client_id"], $apiRequestKey);
                                    if ($raceOrderId > 0) {
                                        throw new ApiDuplicateOrderException($raceOrderId);
                                    }
                                }
                                throw $dupInsert;
                            }
                            if ($insert->rowCount() !== 1) {
                                throw new RuntimeException("Order insert failed.");
                            }
                            $last_id = (int) $conn->lastInsertId();

                            $update = $conn->prepare(
                                "UPDATE clients
                                    SET balance = balance - :balance_price,
                                        spent = spent + :spent_price
                                  WHERE client_id = :id" .
                                    ($clientDetail["balance_type"] == 2
                                        ? " AND balance >= :min_balance"
                                        : ""),
                            );
                            $params = [
                                "balance_price" => $price,
                                "spent_price" => $price,
                                "id" => $clientDetail["client_id"],
                            ];
                            if ($clientDetail["balance_type"] == 2) {
                                $params["min_balance"] = $price;
                            }
                            $update->execute($params);
                            // A zero-price order (subscriptions package 11-19, free service) is a
                            // no-op UPDATE: MySQL reports 0 changed rows even though the row matched.
                            if (moneyCmp($price, "0") > 0 && $update->rowCount() !== 1) {
                                throw new RuntimeException("Balance debit failed — possible race.");
                            }

                            $insert2 = $conn->prepare(
                                "INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ",
                            );
                            $insert2->execute([
                                "c_id" => $clientDetail["client_id"],
                                "action" =>
                                    "via API " .
                                    $price .
                                    " A new order amounting to TL has been placed.",
                                "ip" => GetIP(),
                                "date" => date("Y-m-d H:i:s"),
                            ]);
                            if ($insert2->rowCount() !== 1) {
                                throw new RuntimeException("Report insert failed.");
                            }

                            $conn->commit();
                            $output = ["status" => 100, "order" => $last_id];

                            if ($settings["alert_newmanuelservice"] == 2):
                                if ($settings["alert_type"] == 3):
                                    $sendmail = 1;
                                    $sendsms = 1;
                                elseif ($settings["alert_type"] == 2):
                                    $sendmail = 1;
                                    $sendsms = 0;
                                elseif ($settings["alert_type"] == 1):
                                    $sendmail = 0;
                                    $sendsms = 1;
                                endif;
                                if ($sendsms):
                                    SMSUser(
                                        $settings["admin_telephone"],
                                        "New order created via API. Order ID #" .
                                            $last_id .
                                            ".",
                                    );
                                endif;
                                if ($sendmail):
                                    sendMail([
                                        "subject" => "New API Order",
                                        "body" =>
                                            "A new order has been created via API. Order ID #" .
                                            $last_id .
                                            ".",
                                        "mail" => $settings["admin_mail"],
                                    ]);
                                endif;
                            endif;
                        } catch (ApiDuplicateOrderException $dup) {
                            if ($conn->inTransaction()) {
                                $conn->rollBack();
                            }
                            $output = ["status" => 100, "order" => $dup->orderId];
                        } catch (Throwable $e) {
                            if ($conn->inTransaction()) {
                                $conn->rollBack();
                            }
                            error_log("API_ORDER external error: " . $e->getMessage());
                            $output = [
                                "error" => $e instanceof RuntimeException && $e->getMessage() === "Insufficient balance."
                                    ? "You have insufficient balance"
                                    : "An error occurred while placing your order.",
                                "status" => $e instanceof RuntimeException && $e->getMessage() === "Insufficient balance." ? 113 : 114,
                            ];
                        }
                    else:
                        try {
                            $conn->beginTransaction();

                            // Lock client row to prevent concurrent balance debits
                            $lockStmt = $conn->prepare(
                                "SELECT balance, spent, balance_type, debit_limit
                                 FROM clients
                                 WHERE client_id = :id
                                 FOR UPDATE",
                            );
                            $lockStmt->execute(["id" => $clientDetail["client_id"]]);
                            $lockedClient = $lockStmt->fetch(PDO::FETCH_ASSOC);
                            if (!$lockedClient) {
                                throw new RuntimeException("Client account not found.");
                            }

                            // Re-validate balance against locked row
                            $insufficient = !moneyWalletCanPay($lockedClient, $price);
                            if ($insufficient) {
                                throw new RuntimeException("Insufficient balance.");
                            }

                            $svc_api_type = $serviceDetail["api_servicetype"] ?? "";
                            $isSub =
                                $subscriptions == 2 ||
                                in_array($serviceDetail["service_package"], [
                                    11,
                                    12,
                                    13,
                                    14,
                                    15,
                                    19,
                                ]);
                            $detail_value = "cronpending";
                            if (
                                $isSub &&
                                $svc_api_type !== "Subscription reselling"
                            ) {
                                $detail_value = "";
                            }

                            $insert = $conn->prepare("INSERT INTO orders SET order_where=:order_where, order_error=:error, order_detail=:detail, client_id=:c_id,
                        service_id=:s_id, order_quantity=:quantity, order_charge=:price, order_url=:url, order_url_norm=:url_norm, order_request_key=:request_key,
                        order_create=:create, order_extras=:extra, last_check=:last_check, order_profit=0,
                        order_api=:api, api_serviceid=:api_serviceid, subscriptions_status=:s_status,
                        subscriptions_type=:subscriptions, subscriptions_username=:username, subscriptions_posts=:posts, subscriptions_old_posts=:old_posts,
                        subscriptions_delay=:delay, subscriptions_min=:min,
                        subscriptions_max=:max, subscriptions_expiry=:expiry,
                        dripfeed=:dripfeed, dripfeed_runs=:runs, dripfeed_interval=:interval, dripfeed_totalcharges=:totalcharges,
                        dripfeed_totalquantity=:totalquantity, dripfeed_delivery=0
                        ");
                            try {
                                $insert->execute([
                                    "order_where" => "api",
                                    "c_id" => $clientDetail["client_id"],
                                    "detail" => $detail_value,
                                    "error" => "-",
                                    "s_id" => $serviceDetail["service_id"],
                                    "quantity" => $orderQuantity,
                                    // Drip-feed parents store the TOTAL charge (matches web-created
                                    // parents and cron/dripfeed.php refund math: charge/runs*remaining).
                                    "price" => $price,
                                    "url" => $link,
                                    "url_norm" => $normalizedLink,
                                    "request_key" => $apiRequestKey,
                                    "create" => date("Y.m.d H:i:s"),
                                    "extra" => $extras,
                                    "last_check" => date("Y.m.d H:i:s"),
                                    "api" => $serviceDetail["id"],
                                    "api_serviceid" => $serviceDetail["api_service"],
                                    "s_status" => $subscriptions_status ?? "active",
                                    "subscriptions" => $subscriptions,
                                    "username" => $username,
                                    "posts" => $subscriptionPosts,
                                    "old_posts" => $oldPosts === "" ? 0 : (int) $oldPosts,
                                    "delay" => $subscriptionDelay,
                                    "min" => $subscriptionMin,
                                    "max" => $subscriptionMax,
                                    "expiry" => $expiry,
                                    "dripfeed" => $dripfeed,
                                    "runs" => max(1, (int) $runs),
                                    "interval" => (int) $interval,
                                    "totalcharges" => $totalcharges,
                                    "totalquantity" => $totalquantity,
                                ]);
                            } catch (PDOException $dupInsert) {
                                if ((string) $dupInsert->getCode() === "23000") {
                                    $raceOrderId = apiExistingOrderId($conn, $clientDetail["client_id"], $apiRequestKey);
                                    if ($raceOrderId > 0) {
                                        throw new ApiDuplicateOrderException($raceOrderId);
                                    }
                                }
                                throw $dupInsert;
                            }
                            if ($insert->rowCount() !== 1) {
                                throw new RuntimeException("Order insert failed.");
                            }
                            $last_id = (int) $conn->lastInsertId();

                            $update_client = $conn->prepare(
                                "UPDATE clients
                                    SET balance = balance - :balance_price,
                                        spent = spent + :spent_price
                                  WHERE client_id = :id" .
                                    ($clientDetail["balance_type"] == 2
                                        ? " AND balance >= :min_balance"
                                        : ""),
                            );
                            $params = [
                                "balance_price" => $price,
                                "spent_price" => $price,
                                "id" => $clientDetail["client_id"],
                            ];
                            if ($clientDetail["balance_type"] == 2) {
                                $params["min_balance"] = $price;
                            }
                            $update_client->execute($params);
                            // Zero-price orders are no-op UPDATEs (0 changed rows); see manual path.
                            if (moneyCmp($price, "0") > 0 && $update_client->rowCount() !== 1) {
                                throw new RuntimeException("Balance debit failed — possible race.");
                            }

                            // Read the actual stored balance while the transaction still owns the row lock.
                            $balanceStmt = $conn->prepare("SELECT balance FROM clients WHERE client_id = :id");
                            $balanceStmt->execute(["id" => $clientDetail["client_id"]]);
                            $balanceAfter = $balanceStmt->fetchColumn();
                            if ($balanceAfter === false) {
                                throw new RuntimeException("Client account not found after debit.");
                            }
                            $insert2 = $conn->prepare(
                                "INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ",
                            );
                            $insert2->execute([
                                "c_id" => $clientDetail["client_id"],
                                "action" =>
                                    "via API " .
                                    $price .
                                    " A new order amounting to TL has been placed #" .
                                    $last_id .
                                    " Old Balance: " .
                                    $lockedClient["balance"] .
                                    " / New Balance:" .
                                    $balanceAfter,
                                "ip" => GetIP(),
                                "date" => date("Y-m-d H:i:s"),
                            ]);
                            if ($insert2->rowCount() !== 1) {
                                throw new RuntimeException("Report insert failed.");
                            }

                            $conn->commit();
                            $output = ["order" => $last_id];
                        } catch (ApiDuplicateOrderException $dup) {
                            if ($conn->inTransaction()) {
                                $conn->rollBack();
                            }
                            $output = ["status" => 100, "order" => $dup->orderId];
                        } catch (Throwable $e) {
                            if ($conn->inTransaction()) {
                                $conn->rollBack();
                            }
                            error_log("API_ORDER provider error: " . $e->getMessage());
                            $output = [
                                "error" => $e instanceof RuntimeException && $e->getMessage() === "Insufficient balance."
                                    ? "You have insufficient balance"
                                    : "An error occurred while placing your order.",
                                "status" => $e instanceof RuntimeException && $e->getMessage() === "Insufficient balance." ? 113 : 114,
                            ];
                        }
                    endif;
                endif;
            else:
                $output = [
                    "error" => "Service is inactive or not found",
                    "status" => "105",
                ];
            endif;
            endif;
        else:
            $output = ["error" => "Invalid action.", "status" => "101"];
        endif;
    endif;
    ## actionlar bitti ##
    print_r(json_encode($output));
    die();
elseif (!route(1)):
    // Menu access check — block direct URL access when menu visibility is disabled
    $menuStmt = $conn->prepare("SELECT * FROM menu WHERE tag = :tag ORDER BY menu_order ASC LIMIT 1");
    $menuStmt->execute(["tag" => "api"]);
    $menuCheck = $menuStmt->fetch(PDO::FETCH_ASSOC);
    if ($_SESSION["neira_userlogin"] != 1) {
        if (!(isset($menuCheck["status"]) && $menuCheck["status"] == 2)) {
            header("Location:" . site_url(''));
            exit();
        }
    } else {
        if (!(isset($menuCheck["public"]) && $menuCheck["public"] == 2)) {
            header("Location:" . site_url(''));
            exit();
        }
    }

    if ($_SESSION["neira_userlogin"] == 1):
        if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
            header("Location:" . site_url("verify/sms"));
            exit();
        }
        if ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
            header("Location:" . site_url("verify/mail"));
            exit();
        }
    endif;
    $title .= $languageArray["api.title"];
    $user["apikey"] = private_str($user["apikey"], 10, 12);
else:
    header("Location:" . site_url());
endif;
