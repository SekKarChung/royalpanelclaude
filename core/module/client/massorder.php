<?php
// My code massorder.php (Controller)
include_once 'index.php';
require_once __DIR__ . "/../../lib/neworder_page.php";
// Include necessary files and initialize your environment (Twig, DB, etc.)
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', '0'); // log, never display
ini_set('display_errors', 0);
// Use the application logger; do not write order content to web-accessible files.
if (!function_exists('massorder_log')) {
    function massorder_log(string $level, string $message, array $context = []): void {
        unset($context['raw'], $context['parts'], $context['url'], $context['trace']);
        $method = in_array($level, ['debug', 'info', 'warn', 'error'], true) ? $level : 'info';
        Logger::$method('Mass order: ' . $message, ['event' => $message] + $context, 'app');
    }
}

$title = "Mass Order";

// Instantiate your API class
$smmapi = new SMMApi();

// Check user login and verification
if( $_SESSION["neira_userlogin"] != 1  || $user["client_type"] == 1  ){
  header("Location:".site_url('logout'));
  exit;
}

if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
        exit;
    }elseif($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail'));
        exit;
    }
endif;

// Initialize variables for messages and results
$messages = [];
$order_details = [];
$massorder_input = '';
$summary_html = '';

// Correlate logs per request
$massorderRequestId = bin2hex(random_bytes(8));

// Check for session data from previous submission
if (isset($_SESSION['massorder_summary'])) {
    $summary_html = $_SESSION['massorder_summary'];
    unset($_SESSION['massorder_summary']);
}

if (isset($_SESSION['massorder_messages'])) {
    $messages = $_SESSION['massorder_messages'];
    unset($_SESSION['massorder_messages']);
}

// Ensure CSRF token and request key exist for the form (GET)
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
if (empty($_SESSION["massorder_request_key"])) {
    $_SESSION["massorder_request_key"] = bin2hex(random_bytes(32));
}

// Process the form when submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    $submittedCsrf = (string) ($_POST["csrf_token"] ?? "");
    $sessionCsrf = (string) ($_SESSION["csrf_token"] ?? "");
    if ($submittedCsrf === "" || $sessionCsrf === "" || !hash_equals($sessionCsrf, $submittedCsrf)) {
        massorder_log('warn', 'CSRF validation failed', ['requestId' => $massorderRequestId]);
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        $_SESSION['massorder_messages'] = ["Your session expired. Reload the form and try again."];
        header("Location: " . site_url('massorder'));
        exit;
    }

    // Validate request key (idempotency)
    $submittedKey = (string) ($_POST["massorder_request_key"] ?? "");
    $sessionKey = (string) ($_SESSION["massorder_request_key"] ?? "");
    if ($submittedKey === "" || $sessionKey === "" || !hash_equals($sessionKey, $submittedKey)) {
        massorder_log('warn', 'Request key validation failed (possible double-submit)', ['requestId' => $massorderRequestId]);
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        $_SESSION['massorder_messages'] = ["The form was already submitted. Check your orders before trying again."];
        header("Location: " . site_url('massorder'));
        exit;
    }
    // Invalidate the request key immediately to prevent race/replay
    $_SESSION["massorder_request_key"] = bin2hex(random_bytes(32));

    massorder_log('info', 'massorder POST received', [
        'requestId' => $massorderRequestId,
        'clientId'  => $user['client_id'] ?? null,
        'ip'        => GetIP(),
    ]);
    $massorder_input = isset($_POST["mass"]) ? trim($_POST["mass"]) : "";

    if (empty($massorder_input)) {
        $messages[] = "Field cannot be blank.";
        massorder_log('warn', 'empty massorder input', [ 'requestId' => $massorderRequestId ]);
    } else {
        // Split the input by lines
        $lines = array_filter(array_map('trim', explode("\n", $massorder_input)));
        massorder_log('info', 'parsed massorder lines', [ 'requestId' => $massorderRequestId, 'lineCount' => count($lines) ]);
        $lineNumber = 0;

        foreach ($lines as $line) {
            $lineNumber++;
            massorder_log('debug', 'processing line', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'raw' => $line ]);
            $parts = array_map('trim', explode("|", $line));

            // Validate that each line has exactly 3 parts
            if (count($parts) !== 3) {
                $order_details[] = [
                    'service_id' => isset($parts[0]) ? $parts[0] : '',
                    'url'        => isset($parts[1]) ? $parts[1] : '',
                    'quantity'   => isset($parts[2]) ? $parts[2] : '',
                    'message'    => "Bad format. Please use: Service ID | URL | Quantity."
                ];
                massorder_log('warn', 'bad format', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'parts' => $parts ]);
                continue;
            }

            list($service_id, $url, $quantity) = $parts;
            massorder_log('debug', 'parsed parts', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'serviceId' => $service_id, 'url' => $url, 'quantity' => $quantity ]);

            // Validate that no field is blank
            if (empty($service_id) || empty($url) || empty($quantity)) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Field cannot be blank."
                ];
                massorder_log('warn', 'blank field', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber ]);
                continue;
            }

            // Validate numeric fields
            if (!ctype_digit((string)$service_id)) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Incorrect service (Service ID must be numeric)."
                ];
                massorder_log('warn', 'service id not numeric', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'serviceId' => $service_id ]);
                continue;
            }
            $service_id = (int)$service_id;
            $quantityInt = filter_var($quantity, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
            if ($quantityInt === false) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Invalid quantity."
                ];
                massorder_log('warn', 'invalid quantity', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'quantity' => $quantity ]);
                continue;
            }
            $quantity = $quantityInt;

            // Remove trailing slash from URL if present
            if (substr($url, -1) === "/") {
                $url = rtrim($url, "/");
            }

            // Fetch service details with per-client visibility rules
            $service_detail = neworderFetchVisibleService($conn, (int)$user["client_id"], $service_id);
            if (!$service_detail) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Incorrect service. Service ID $service_id does not exist or is not available to you."
                ];
                massorder_log('warn', 'service not found or not visible', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'serviceId' => $service_id ]);
                continue;
            }

            // Reject unsupported service types (only package 1 quantity-based and package 2 flat-price)
            $package = (int)$service_detail["service_package"];
            if (!in_array($package, [1, 2], true)) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Service '" . htmlspecialchars($service_detail["service_name"]) . "' is not supported for mass order."
                ];
                massorder_log('warn', 'unsupported service package for massorder', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'package' => $package ]);
                continue;
            }

            // Validate quantity limits
            if ($quantity < $service_detail["service_min"]) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Minimum quantity for '" . htmlspecialchars($service_detail["service_name"]) . "' is " . $service_detail["service_min"] . "."
                ];
                massorder_log('warn', 'below min', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'min' => $service_detail['service_min'], 'quantity' => $quantity ]);
                continue;
            }
            if ($quantity > $service_detail["service_max"]) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Maximum quantity for '" . htmlspecialchars($service_detail["service_name"]) . "' is " . $service_detail["service_max"] . "."
                ];
                massorder_log('warn', 'above max', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'max' => $service_detail['service_max'], 'quantity' => $quantity ]);
                continue;
            }

            // Validate quantity increment step (package 1 only)
            if ($package === 1) {
                $qtyInc = (int)($service_detail["qty_increment"] ?? 0);
                if ($qtyInc > 0 && ($quantity % $qtyInc) !== 0) {
                    $firstValid = (int)(ceil($service_detail["service_min"] / $qtyInc) * $qtyInc);
                    $order_details[] = [
                        'service_id' => $service_id,
                        'url'        => $url,
                        'quantity'   => $quantity,
                        'message'    => "Quantity must be a multiple of " . $qtyInc . "; the first valid quantity is " . $firstValid . "."
                    ];
                    massorder_log('warn', 'invalid quantity increment', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'quantity' => $quantity, 'increment' => $qtyInc ]);
                    continue;
                }
            }

            // Check for duplicate active orders (same client, same service, same URL)
            $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM orders WHERE client_id = :cid AND service_id = :sid AND order_url = :url AND order_status IN ('pending','processing','inprogress')");
            $stmt->execute(["cid" => $user["client_id"], "sid" => $service_id, "url" => $url]);
            $duplicate = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($duplicate["cnt"] > 0) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "You have an active order for this service and link. Please wait until it is completed."
                ];
                massorder_log('info', 'duplicate active order blocked', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'serviceId' => $service_id, 'url' => $url ]);
                continue;
            }

            // Calculate the price with package-aware pricing and client-level discounts
            $effectiveRate = (float)$service_detail["effective_price"];
            $discounts = neworderApplyClientDiscounts($conn, $effectiveRate, $user);
            $rate = $discounts["rate"];
            $price = neworderCalculateCharge($rate, $package, $quantity);

            massorder_log('debug', 'price calculated', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'effectiveRate' => $effectiveRate, 'discountedRate' => $rate, 'package' => $package, 'quantity' => $quantity, 'price' => $price ]);

            // Check client funds
            if ($user["balance_type"] == 2 && $price > $user["balance"]) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Not enough fund for '" . htmlspecialchars($service_detail["service_name"]) . "' order."
                ];
                massorder_log('warn', 'insufficient balance', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'balanceType' => 2, 'balance' => $user['balance'], 'price' => $price ]);
                continue;
            }
            if ($user["balance_type"] == 1 && ($user["balance"] - $price) < -$user["debit_limit"]) {
                $order_details[] = [
                    'service_id' => $service_id,
                    'url'        => $url,
                    'quantity'   => $quantity,
                    'message'    => "Not enough fund for '" . htmlspecialchars($service_detail["service_name"]) . "' order."
                ];
                massorder_log('warn', 'insufficient balance with debit limit', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'balanceType' => 1, 'balance' => $user['balance'], 'debitLimit' => $user['debit_limit'], 'price' => $price ]);
                continue;
            }

            // Process order locally or via API based on the service setting
            if ($service_detail["service_api"] == 0) {
                try {
                    $conn->beginTransaction();

                    // Re-check funds under a row lock before any debit (S-ORD-03).
                    $lockStmt = $conn->prepare(
                        "SELECT balance, debit_limit, balance_type FROM clients WHERE client_id = :cid FOR UPDATE"
                    );
                    $lockStmt->execute(["cid" => $user["client_id"]]);
                    $locked = $lockStmt->fetch(PDO::FETCH_ASSOC);
                    $insufficient = !$locked
                        || ((int) $locked["balance_type"] === 2 && $price > (float) $locked["balance"])
                        || ((int) $locked["balance_type"] === 1 && (float) $locked["balance"] - $price < -1 * (float) $locked["debit_limit"]);
                    if ($insufficient) {
                        $conn->rollBack();
                        $order_details[] = [
                            'service_id' => $service_id,
                            'url' => $url,
                            'quantity' => $quantity,
                            'message' => "Not enough fund for '" . htmlspecialchars($service_detail["service_name"]) . "' order."
                        ];
                        massorder_log('warn', 'insufficient balance (locked re-check)', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'price' => $price ]);
                        continue;
                    }

                    // Insert order locally
                    $stmt = $conn->prepare("INSERT INTO orders SET
                        order_start = :start,
                        order_profit = :profit,
                        order_error = :error,
                        order_detail = :detail,
                        client_id = :cid,
                        service_id = :sid,
                        order_quantity = :quantity,
                        order_charge = :price,
                        order_url = :url,
                        order_url_norm = :url_norm,
                        order_request_key = :request_key,
                        order_create = :create,
                        order_extras = :extras,
                        last_check = :last,
                        order_where = :order_where
                    ");
                    $result = $stmt->execute([
                        "start"    => 0,
                        "profit"   => $price,
                        "error"    => "-",
                        "detail"   => "-",
                        "cid"      => $user["client_id"],
                        "sid"      => $service_detail["service_id"],
                        "quantity" => $quantity,
                        "price"    => $price,
                        "url"      => $url,
                        "url_norm" => neworderNormalizeLink($url),
                        "request_key" => hash("sha256", ($_SESSION["massorder_request_key"] ?? ($_SESSION["csrf_token"] ?? "")) . "|" . $lineNumber),
                        "create"   => date("Y-m-d H:i:s"),
                        "extras"   => "",
                        "last"     => date("Y-m-d H:i:s"),
                        "order_where" => "site"
                    ]);

                    if ($result) {
                        $order_last_id = $conn->lastInsertId();

                        // Update client funds and record the report
                        $stmt = $conn->prepare("UPDATE clients SET balance = balance - :price1, spent = spent + :price2 WHERE client_id = :cid");
                        $stmt->execute(["price1" => $price, "price2" => $price, "cid" => $user["client_id"]]);

                        $stmt = $conn->prepare("INSERT INTO client_report SET client_id = :cid, action = :action, report_ip = :ip, report_date = :date");
                        $stmt->execute([
                            "cid"    => $user["client_id"],
                            "action" => $price . " New Order #" . $order_last_id . ".",
                            "ip"     => GetIP(),
                            "date"   => date("Y-m-d H:i:s")
                        ]);
                        $conn->commit();
                        massorder_log('info', 'local order created', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'orderId' => $order_last_id, 'price' => $price ]);

                        $order_details[] = [
                            'service_id' => $service_id,
                            'url'        => $url,
                            'quantity'   => $quantity,
                            'message'    => "Your order received"
                        ];

                        // Refresh user info
                        $stmt = $conn->prepare("SELECT * FROM clients WHERE client_id = :cid");
                        $stmt->execute(["cid" => $user["client_id"]]);
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    } else {
                        $conn->rollBack();
                        massorder_log('error', 'local order insert failed', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber ]);
                        $order_details[] = [
                            'service_id' => $service_id,
                            'url'        => $url,
                            'quantity'   => $quantity,
                            'message'    => "Failed to process order for '" . htmlspecialchars($service_detail["service_name"]) . "'."
                        ];
                    }
                } catch (Throwable $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    massorder_log('error', 'exception in local order', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'exception' => $e->getMessage(), 'trace' => $e->getTraceAsString() ]);
                    $order_details[] = [
                        'service_id' => $service_id,
                        'url'        => $url,
                        'quantity'   => $quantity,
                        // The exception text is logged above; never show it to the customer.
                        'message'    => "Could not process this order. Please try again or contact support."
                    ];
                }
            } else {
                // Process orders via API (queue for cron)
                try {
                    $conn->beginTransaction();

                    // Re-check funds under a row lock before any debit (S-ORD-03).
                    $lockStmt = $conn->prepare(
                        "SELECT balance, debit_limit, balance_type FROM clients WHERE client_id = :cid FOR UPDATE"
                    );
                    $lockStmt->execute(["cid" => $user["client_id"]]);
                    $locked = $lockStmt->fetch(PDO::FETCH_ASSOC);
                    $insufficient = !$locked
                        || ((int) $locked["balance_type"] === 2 && $price > (float) $locked["balance"])
                        || ((int) $locked["balance_type"] === 1 && (float) $locked["balance"] - $price < -1 * (float) $locked["debit_limit"]);
                    if ($insufficient) {
                        $conn->rollBack();
                        $order_details[] = [
                            'service_id' => $service_id,
                            'url' => $url,
                            'quantity' => $quantity,
                            'message' => "Not enough fund for '" . htmlspecialchars($service_detail["service_name"]) . "' order."
                        ];
                        massorder_log('warn', 'insufficient balance (locked re-check, api)', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'price' => $price ]);
                        continue;
                    }

                    // Retrieve API details
                    $stmt_api = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
                    $stmt_api->execute(["id" => $service_detail["service_api"]]);
                    $api_detail = $stmt_api->fetch(PDO::FETCH_ASSOC);

                    if (!$api_detail) {
                        massorder_log('error', 'api detail missing', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'serviceApiId' => $service_detail['service_api'] ]);
                        $order_details[] = [
                            'service_id' => $service_id,
                            'url'        => $url,
                            'quantity'   => $quantity,
                            'message'    => "API service details not found for '" . htmlspecialchars($service_detail["service_name"]) . "'."
                        ];
                        $conn->rollBack();
                        continue;
                    }

                    // --- Queue for cron: do not call provider here ---
                    $order_api_id = 0;
                    $order_error  = "-";
                    $api_charge   = 0;
                    $profit       = 0; // Profit will be calculated by the cron job later.

                    $stmt = $conn->prepare("INSERT INTO orders SET
                        order_error    = :error,
                        order_detail   = :detail,
                        client_id      = :cid,
                        api_orderid    = :api_orderid,
                        service_id     = :sid,
                        order_quantity = :quantity,
                        order_charge   = :price,
                        order_url      = :url,
                        order_url_norm = :url_norm,
                        order_request_key = :request_key,
                        order_create   = :create,
                        order_extras   = :extras,
                        last_check     = :last,
                        order_api      = :api,
                        api_serviceid  = :api_serviceid,
                        api_charge     = :api_charge,
                        order_profit   = :profit,
                        order_where    = :order_where
                    ");
                    $result = $stmt->execute([
                        "error"         => $order_error,
                        "detail"        => "cronpending", // Queued for cron
                        "cid"           => $user["client_id"],
                        "api_orderid"   => $order_api_id,
                        "sid"           => $service_detail["service_id"],
                        "quantity"      => $quantity,
                        "price"         => $price,
                        "url"           => $url,
                        "url_norm"      => neworderNormalizeLink($url),
                        "request_key"   => hash("sha256", ($_SESSION["massorder_request_key"] ?? ($_SESSION["csrf_token"] ?? "")) . "|" . $lineNumber),
                        "create"        => date("Y-m-d H:i:s"),
                        "extras"        => "",
                        "last"          => date("Y-m-d H:i:s"),
                        "api"           => $api_detail["id"],
                        "api_serviceid" => $service_detail["api_service"],
                        "api_charge"    => $api_charge,
                        "profit"        => $profit,
                        "order_where"   => "site"
                    ]);

                    if ($result) {
                        $order_last_id = $conn->lastInsertId();
                        $stmt = $conn->prepare("UPDATE clients SET balance = balance - :price1, spent = spent + :price2 WHERE client_id = :cid");
                        $stmt->execute(["price1" => $price, "price2" => $price, "cid" => $user["client_id"]]);

                        $stmt = $conn->prepare("INSERT INTO client_report SET client_id = :cid, action = :action, report_ip = :ip, report_date = :date");
                        $stmt->execute([
                            "cid"    => $user["client_id"],
                            "action" => $price . " New Order #" . $order_last_id . ".",
                            "ip"     => GetIP(),
                            "date"   => date("Y-m-d H:i:s")
                        ]);
                        $conn->commit();
                        massorder_log('info', 'api order queued (cronpending)', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'orderId' => $order_last_id, 'price' => $price ]);
                        $user = $conn->prepare("SELECT * FROM clients WHERE client_id=:id");
                        $user->execute(array("id"=>$_SESSION["neira_userid"] ));
                        $user = $user->fetch(PDO::FETCH_ASSOC);
                        $user['auth'] = $_SESSION["neira_userlogin"];

                        $order_details[] = [
                            'service_id' => $service_id,
                            'url'        => $url,
                            'quantity'   => $quantity,
                            'message'    => "Your order received"
                        ];

                        // Refresh user info
                        $stmt = $conn->prepare("SELECT * FROM clients WHERE client_id = :id");
                        $stmt->execute(["id" => $_SESSION["neira_userid"]]);
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);
                        $user['auth'] = $_SESSION["neira_userlogin"];
                    } else {
                        $conn->rollBack();
                        massorder_log('error', 'api order insert failed', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber ]);
                        $order_details[] = [
                            'service_id' => $service_id,
                            'url'        => $url,
                            'quantity'   => $quantity,
                            'message'    => "Failed to process API order for '" . htmlspecialchars($service_detail["service_name"]) . "'."
                        ];
                    }
                } catch (Throwable $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    massorder_log('error', 'exception while queuing api order', [ 'requestId' => $massorderRequestId, 'lineNumber' => $lineNumber, 'exception' => $e->getMessage(), 'trace' => $e->getTraceAsString() ]);
                    $order_details[] = [
                        'service_id' => $service_id,
                        'url'        => $url,
                        'quantity'   => $quantity,
                        'message'    => "Could not process this API order. Please try again or contact support."
                    ];
                }
            }
        } // End foreach

        // Count successes and errors for the summary
        $success_count = 0;
        $error_count = 0;
        foreach ($order_details as $detail) {
            if ($detail['message'] === "Your order received") {
                $success_count++;
            } else {
                $error_count++;
            }
        }
        massorder_log('info', 'massorder processing complete', [ 'requestId' => $massorderRequestId, 'success' => $success_count, 'errors' => $error_count ]);
        if (count($order_details) > 0) {
            $summary_header = ($success_count > 0) ? "Your orders received" : "Failed";
            $randomId = bin2hex(random_bytes(8));
            $_SESSION['massorder_details'][$randomId] = $order_details;

            // CSS styles for the summary box
            $summary_html = "";

            // Added a container div to help with clean removal of the entire summary
            $summary_html .= "<div id='summary-container-{$randomId}' class='summary-container'>";

            // Add success/error class based on the result
            $statusClass = ($success_count > 0) ? "success" : "error";
            $summary_html .= "<div class='summary {$statusClass}'>";

            // Add the close button with JavaScript to remove the summary
            $summary_html .= "<div class='summary-close' onclick=\"document.getElementById('summary-container-{$randomId}').remove();\">×</div>";

            $summary_html .= "<h4>{$summary_header}</h4>";
            $summary_html .= "Total orders: {$success_count}<br>";
            $summary_html .= "Total errors: {$error_count}<br>";
            $summary_html .= "<a href='massorder_details?id={$randomId}' target='_blank'>Details</a>";
            $summary_html .= "</div>"; // Close summary div
            $summary_html .= "</div>"; // Close container div
        }
    }

    // Store results in session and redirect to prevent resubmission
    $_SESSION['massorder_summary'] = $summary_html;
    $_SESSION['massorder_messages'] = $messages;

    // Redirect to the same page using GET
    header("Location: " . site_url('massorder'));
    exit;
}

// Prepare data for Twig
$data = [
    'title'               => $title,
    'messages'            => $messages,
    'summary_html'        => $summary_html,
    'massorder_input'     => $massorder_input,
    'massorder_request_key' => $_SESSION['massorder_request_key'] ?? '',
    'user'                => $user,
    'settings'            => $settings
];

// Render and output the Twig template
$GLOBALS['controllerData'] = $data;
?>
