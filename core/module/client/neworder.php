<?php
require_once __DIR__ . "/../../lib/neworder_page.php";
require_once __DIR__ . "/../../lib/scheduled_orders.php";

$title = $title ?? "";

/**
 * Execute a prepared statement with strict placeholder validation.
 * Throws LogicException on duplicate, missing, or extra named placeholders.
 */
function neworderExecute($statement, array $params): bool
{
    preg_match_all(
        '/(?<!:):([A-Za-z_][A-Za-z0-9_]*)/',
        (string) $statement->queryString,
        $matches,
    );
    $placeholders = $matches[1] ?? [];
    $unique = array_values(array_unique($placeholders));
    $placeholderCounts = array_count_values($placeholders);
    $duplicates = array_keys(
        array_filter(
            $placeholderCounts,
            static fn(int $count): bool => $count > 1,
        ),
    );
    $missing = array_values(array_diff($unique, array_keys($params)));
    $extra = array_values(array_diff(array_keys($params), $unique));

    if ($duplicates !== [] || $missing !== [] || $extra !== []) {
        throw new LogicException(
            "named_parameter_contract_failed:" .
            json_encode([
                "duplicates" => $duplicates,
                "missing" => $missing,
                "extra" => $extra,
            ], JSON_THROW_ON_ERROR),
        );
    }
    return $statement->execute($params);
}

function neworderLog(string $event, array $context = []): void
{
    Logger::info(
        $event,
        array_intersect_key(
            $context,
            array_flip([
                "client_id",
                "service_id",
                "category_id",
                "package",
                "order_id",
                "error_code",
                "operation",
            ]),
        ),
    );
}

function neworderOrdersHasRequestKey($conn): bool
{
    static $hasColumn = null;

    if ($hasColumn !== null) {
        return $hasColumn;
    }

    try {
        $stmt = $conn->query(
            "SELECT COUNT(*)
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'orders'
               AND COLUMN_NAME = 'order_request_key'",
        );
        $hasColumn = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        $hasColumn = false;
    }
    return $hasColumn;
}

function neworderPageUrl(): string
{
    if (!empty($_POST['schedule_order'])) {
        return site_url('scheduled-orders');
    }
    return site_url();
}

// Check if we need to clear form data from session
if (isset($_GET["clear_form"]) && $_GET["clear_form"] == 1) {
    if (isset($_SESSION["data"])) {
        // Preserve non-form keys before clearing
        $order_data = $_SESSION["data"]["order"] ?? null;
        $service_features = $_SESSION["data"]["service_features"] ?? null;

        // Clear only form-related session keys (do NOT blank the entire array)
        $formKeys = [
            "link",
            "quantity",
            "username",
            "posts",
            "old_posts",
            "delay",
            "min",
            "max",
            "expiry",
            "comments",
            "runs",
            "interval",
            "name",
            "drip-feed",
            "total_quantity",
            "neworder_error",
            "services",
            "categories",
            "dripfeed_checked",
        ];
        foreach ($formKeys as $key) {
            unset($_SESSION["data"][$key]);
        }
    }

    // If this is an AJAX request, we can stop here
    if (
        !empty($_SERVER["HTTP_X_REQUESTED_WITH"]) &&
        strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) == "xmlhttprequest"
    ) {
        header("Content-Type: application/json");
        echo json_encode(["success" => true]);
        exit();
    }

    // If not AJAX, redirect to remove the query parameter
    header("Location: " . strtok($_SERVER["REQUEST_URI"], "?"));
    exit();
}

$title .= $languageArray["neworder.title"];

// show any neworder error stored in session (set during POST validation)
if (!empty($_SESSION["data"]["neworder_error"])) {
    $error = 1;
    $errorText = (string) $_SESSION["data"]["neworder_error"];
    unset($_SESSION["data"]["neworder_error"]);
}

$smmapi = new SMMApi();

if ($_SESSION["neira_userlogin"] != 1 || $user["client_type"] == 1) {
    header("Location:" . site_url("logout"));
    exit();
}

if ($_SESSION["neira_userlogin"] == 1):
    if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
        header("Location:" . site_url("verify/sms"));
        exit();
    } elseif ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
        header("Location:" . site_url("verify/mail"));
        exit();
    }
endif;

if (0 > $user["spent"]):
    header("Location:" . site_url("logout"));
    die();
endif;

// Preselect a service (and its category) when arriving from the Services page.
// The category may be omitted by older links, so resolve it from the service row
// instead of writing NULL into the session form state.
if (!empty($_GET["select_service_id"])) {
    $selectedServiceId = filter_var(
        $_GET["select_service_id"],
        FILTER_VALIDATE_INT,
    );
    $selectedCategoryId = filter_var(
        $_GET["category_id"] ?? null,
        FILTER_VALIDATE_INT,
    );
    if ($selectedServiceId !== false && (int) $selectedServiceId > 0) {
        $selectedServiceId = (int) $selectedServiceId;
        $selectedCategoryId =
            $selectedCategoryId !== false ? (int) $selectedCategoryId : 0;
        if ($selectedCategoryId <= 0) {
            $categoryLookup = $conn->prepare(
                "SELECT category_id
                 FROM services
                 WHERE service_id = :service_id
                 LIMIT 1",
            );
            $categoryLookup->execute(["service_id" => $selectedServiceId]);
            $selectedCategoryId = (int) ($categoryLookup->fetchColumn() ?: 0);
        }
        $_SESSION["data"]["services"] = $selectedServiceId;
        if ($selectedCategoryId > 0) {
            $_SESSION["data"]["categories"] = $selectedCategoryId;
        }
    }
}

if (empty($_POST)):
    // The success banner is only meaningful right after placing an order; successful orders
    // redirect to /order/{id}, so any leftover value here came from viewing an order page.
    unset($_SESSION["data"]["order"]);

    // Ensure CSRF token exists for the form
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }

    $news = $conn->prepare("SELECT * FROM news ORDER BY news_date DESC LIMIT 20");
    $news->execute([]);
    $news = $news->fetchAll(PDO::FETCH_ASSOC);
    $newsList = [];
    foreach ($news as $new) {
        foreach ($new as $key => $value) {
            $t[$key] = $value;
        }
        array_push($newsList, $t);
    }

    $visibleRows = neworderFetchVisibleServices(
        $conn,
        (int) $user["client_id"],
    );
    $categoriesById = [];
    $allServicesInfo = [];

    foreach ($visibleRows as $row) {
        $categoryId = (int) $row["category_id"];
        if (!isset($categoriesById[$categoryId])) {
            $categoriesById[$categoryId] = [
                "category_id" => $categoryId,
                "category_name" => (string) $row["category_name"],
                "category_icon" => (string) $row["category_icon"],
                "services" => [],
            ];
        }
        $localized = json_decode((string) ($row["name_lang"] ?? ""), true);
        $name =
            is_array($localized) && !empty($localized[$user["lang"]])
                ? (string) $localized[$user["lang"]]
                : (string) $row["service_name"];
        $serviceId = (int) $row["service_id"];
        $categoriesById[$categoryId]["services"][] = [
            "service_id" => $serviceId,
            "service_name" => $name,
            "service_price" => round((float) $row["effective_price"] * (float) $currency["value"], 8),
            "service_min" => (int) $row["service_min"],
            "service_max" => (int) $row["service_max"],
        ];
        $allServicesInfo[$serviceId] = [
            "dripfeed" => (int) $row["service_dripfeed"] === 2,
            "refill" => !in_array((int) $row["refill_type"], [0, 1], true),
            "cancel" => !in_array((int) $row["cancel_type"], [0, 1], true),
        ];
    }

    $categories = array_values($categoriesById);
    $data = is_array($data ?? null) ? $data : [];
    $data["service_features"] = $allServicesInfo;

    // Fetch client's favorite services
    $favoritesClientId = (int) ($user["client_id"] ?? 0);
    $favorites = [];
    if ($favoritesClientId > 0) {
        $favStmt = $conn->prepare("SELECT service_id FROM client_favorites WHERE client_id = :cid");
        $favStmt->execute(["cid" => $favoritesClientId]);
        $favorites = $favStmt->fetchAll(PDO::FETCH_COLUMN);
    }
    $GLOBALS["controllerData"]["favorite_services"] = array_map('intval', $favorites);

    // Fetch full service details for favorites (used by "Favourite Services" category).
    // Mirrors neworderFetchVisibleServices(): active category, visible service type, and
    // secret service/category rows only for the clients they are assigned to. Client-level
    // discounts are applied exactly like the checkout path so displayed prices match what
    // will be charged.
    $favoriteServiceDetails = [];
    if (!empty($favorites)) {
        $favPlaceholders = implode(',', array_fill(0, count($favorites), '?'));
        $favDetailStmt = $conn->prepare("
            SELECT s.service_id, s.service_name, s.service_package, s.service_min, s.service_max,
                   s.service_price, s.want_username, s.service_dripfeed,
                   s.refill_type, s.cancel_type, s.qty_increment, s.api_servicetype,
                   s.category_id, c.category_name, s.name_lang,
                   COALESCE(cp.service_price, s.service_price) AS effective_price
            FROM services s
            JOIN categories c
              ON c.category_id = s.category_id
             AND c.category_type = 2
            LEFT JOIN clients_service cs
              ON cs.service_id = s.service_id
             AND cs.client_id = ?
            LEFT JOIN clients_category cc
              ON cc.category_id = c.category_id
             AND cc.client_id = ?
            LEFT JOIN clients_price cp
              ON cp.service_id = s.service_id
             AND cp.client_id = ?
            WHERE s.service_id IN ({$favPlaceholders})
              AND s.service_type = 2
              AND (s.service_secret = 2 OR cs.client_id IS NOT NULL)
              AND (c.category_secret = 2 OR cc.client_id IS NOT NULL)
            ORDER BY s.service_id ASC
        ");
        $params = array_merge(
            [$favoritesClientId, $favoritesClientId, $favoritesClientId],
            $favorites,
        );
        $favDetailStmt->execute($params);
        $favRows = $favDetailStmt->fetchAll(PDO::FETCH_ASSOC);
        $favLevelDiscount = neworderResolveLevelDiscount(
            $conn,
            (float) ($user["spent"] ?? 0),
        );
        foreach ($favRows as $row) {
            $localized = json_decode((string) ($row["name_lang"] ?? ""), true);
            $name = is_array($localized) && !empty($localized[$user["lang"]])
                ? (string) $localized[$user["lang"]]
                : (string) $row["service_name"];
            $discounts = neworderApplyClientDiscounts(
                $conn,
                (float) $row["effective_price"],
                $user,
                $favLevelDiscount,
            );
            $baseRate = (float) $discounts["rate"];
            $favoriteServiceDetails[] = [
                "id" => (int) $row["service_id"],
                "category_id" => (int) $row["category_id"],
                "name" => $name,
                "package" => (int) $row["service_package"],
                "min" => (int) $row["service_min"],
                "max" => (int) $row["service_max"],
                "price_per_1000" => $baseRate,
                "price_formatted" => $currency["symbol"] . " " . priceFormat(round($baseRate * (float) $currency["value"], 8)),
                "link_type" => (int) ($row["want_username"] ?? 1),
                "dripfeed" => (int) $row["service_dripfeed"] === 2,
                "refill" => !in_array((int) $row["refill_type"], [0, 1], true),
                "cancel" => !in_array((int) $row["cancel_type"], [0, 1], true),
                "qty_increment" => (int) ($row["qty_increment"] ?? 0),
                "api_servicetype" => (string) ($row["api_servicetype"] ?? ""),
            ];
        }
    }
    $GLOBALS["controllerData"]["favorite_service_details"] = $favoriteServiceDetails;
    // Get User Level System discount details for display on new order page
    $levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
    $levelModuleQuery->execute();
    $levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);

    $userLevelName = "Default";
    $userDiscountPercent = 0;
    $levelSystemActive = 0;

    if ($levelModule && (int)$levelModule["status"] === 2) {
        $levelSystemActive = 1;
        $levelStmt = $conn->prepare("SELECT name, discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
        $levelStmt->execute(["spent" => (float)$user["spent"]]);
        $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
        if ($userLevel) {
            $userLevelName = $userLevel["name"];
            $userDiscountPercent = (float)$userLevel["discount_percent"];
        }
    }

    $GLOBALS["controllerData"]["levelSystemActive"] = $levelSystemActive;
    $GLOBALS["controllerData"]["userLevelName"] = $userLevelName;
    $GLOBALS["controllerData"]["userDiscountPercent"] = $userDiscountPercent;

endif; // End of empty($_POST) block

if ($_POST):
    $submittedCsrf = (string) ($_POST["csrf_token"] ?? "");
    $sessionCsrf = (string) ($_SESSION["csrf_token"] ?? "");
    if (
        $submittedCsrf === "" ||
        $sessionCsrf === "" ||
        !hash_equals($sessionCsrf, $submittedCsrf)
    ) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        $_SESSION["data"]["neworder_error"] =
            "Your session expired. Reload the form and try again.";
        header("Location: " . neworderPageUrl());
        exit();
    }

    if (!empty($_POST["password"])) {
        header("Location: " . site_url());
        exit();
    }

    $input = neworderNormalizeInput($_POST);
    $serviceDetail = neworderFetchVisibleService(
        $conn,
        (int) $user["client_id"],
        (int) $input["service_id"],
    );
    // S-RT-03: an order may only be accepted for an existing, active service. The
    // lookup already filters on service_type/category_type; this explicit guard keeps
    // the contract visible and turns a soft-disabled or stale row into the normal
    // validation error instead of a pricing warning/fatal (no extra query added).
    if (
        $serviceDetail === null ||
        (int) ($serviceDetail["service_type"] ?? 0) !== 2 ||
        (int) ($serviceDetail["category_type"] ?? 0) !== 2
    ) {
        $_SESSION["data"]["neworder_error"] =
            $languageArray["error.neworder.service.not_found"] ??
            "The selected service is unavailable.";
        header("Location: " . neworderPageUrl());
        exit();
    }

    $termsRequired = (int) ($settings["neworder_terms"] ?? 1) === 2;
    $validationErrors = neworderValidateInput(
        $input,
        $serviceDetail,
        $termsRequired,
        max(1, (int)($settings["minimum_dripfeed_interval"] ?? 1)),
    );
    if ($validationErrors !== []) {
        $persistKeys = [
            "categories",
            "services",
            "link",
            "quantity",
            "comments",
            "username",
            "posts",
            "old_posts",
            "min",
            "max",
            "delay",
            "expiry",
            "runs",
            "interval",
        ];
        foreach ($persistKeys as $key) {
            if (array_key_exists($key, $_POST)) {
                $_SESSION["data"][$key] = $_POST[$key];
            }
        }
        $_SESSION["data"]["dripfeed_checked"] = isset($_POST["drip-feed"])
            ? 1
            : 0;
        $_SESSION["data"]["neworder_error"] = neworderErrorMessage(
            $validationErrors[0],
            $languageArray,
        );
        header("Location: " . neworderPageUrl());
        exit();
    }

    $package = (int) $serviceDetail["service_package"];
    $link = $input["link"];
    $commentLines = neworderCommentLines((string) $input["comments"]);
    $quantity = neworderEffectiveQuantity($input, $serviceDetail);
    $username = $input["username"];
    $posts = $input["posts"] ?? 0;
    $oldPosts = $input["old_posts"] ?? 0;
    $minimum = $input["min"] ?? 0;
    $maximum = $input["max"] ?? 0;
    $delay = $input["delay"];
    $expiry = neworderParseExpiry($input["expiry_raw"]);
    $dripfeedOn = $input["dripfeed"] ? 2 : 1;
    $runs = $input["dripfeed"] ? (int) $input["runs"] : 1;
    $interval = $input["dripfeed"] ? (int) $input["interval"] : 0;
    $requestKey = $input["request_key"];
    $ordersHasRequestKey = neworderOrdersHasRequestKey($conn);

    if (!$ordersHasRequestKey) {
        neworderLog("neworder_schema_unavailable", [
            "client_id" => (int) $user["client_id"],
            "service_id" => (int) $serviceDetail["service_id"],
            "operation" => "schema_preflight",
            "error_code" => "missing_order_request_key",
        ]);
        $_SESSION["data"]["neworder_error"] =
            "Order placement is temporarily unavailable while a database update is completed.";
        header("Location: " . neworderPageUrl());
        exit();
    }

    $routing = neworderOrderRouting($serviceDetail);
    $providerQuantity = neworderProviderQuantity($serviceDetail, $quantity);
    $orderExtras = neworderBuildOrderExtras(
        $package,
        $commentLines,
        $providerQuantity,
        $quantity,
    );
    $effectiveRate = (float) $serviceDetail["effective_price"];
    // Apply all client-level discounts (coustm_rate + level system) for consistent pricing
    $discounts = neworderApplyClientDiscounts($conn, $effectiveRate, $user);
    $discountedRate = $discounts["rate"];
    $price = neworderCalculateCharge(
        $discountedRate,
        $package,
        $quantity,
        $dripfeedOn === 2 ? $runs : 1,
    );

    if ($input['schedule_order']) {
        if (!scheduledOrdersModuleEnabled($conn)) {
            $_SESSION["data"]["neworder_error"] = "Scheduled orders are currently unavailable.";
            header("Location: " . neworderPageUrl());
            exit();
        }

        $scheduledFor = scheduledOrdersParseDateTime($input['scheduled_for_raw'], $input['schedule_timezone']);
        if ($scheduledFor === null) {
            $_SESSION["data"]["neworder_error"] = "Choose a future schedule time at least one minute from now.";
            header("Location: " . neworderPageUrl());
            exit();
        }

        $scheduledPayload = [
            'service_id' => (int) $serviceDetail['service_id'],
            'service_name' => (string) $serviceDetail['service_name'],
            'service_api' => (int) ($serviceDetail['service_api'] ?? 0),
            'api_service' => (int) ($serviceDetail['api_service'] ?? 0),
            'package' => $package,
            'link' => $link,
            'normalized_link' => neworderNormalizeLink($link),
            'order_extras' => $orderExtras,
            'quantity' => $quantity,
            'price' => $price,
            'username' => $username,
            'posts' => $posts,
            'old_posts' => $oldPosts,
            'minimum' => $minimum,
            'maximum' => $maximum,
            'delay' => $delay,
            'expiry' => $expiry,
            'dripfeed' => $dripfeedOn,
            'runs' => $runs,
            'interval' => $interval,
            'schedule_timezone' => $input['schedule_timezone'],
            'is_api' => (bool) $routing['is_api'],
            'is_subscription' => (bool) $routing['is_subscription'],
            'subscriptions_type' => (int) $routing['subscriptions_type'],
            'order_detail' => (string) $routing['order_detail'],
            'deny_duplicates' => !empty($serviceDetail['deny_duplicates']),
        ];

        try {
            $scheduleId = scheduledOrdersCreate(
                $conn,
                $user,
                $serviceDetail,
                $scheduledPayload,
                $price,
                $scheduledFor,
                $requestKey,
            );
        } catch (DomainException $exception) {
            $_SESSION["data"]["neworder_error"] = match ($exception->getMessage()) {
                'duplicate_order' => $languageArray['error.neworder.there.order'] ?? 'An active or scheduled order already exists for this link.',
                'request_key_conflict' => 'This request was already used for a different scheduled order. Refresh the page and try again.',
                default => $languageArray['error.neworder.balance.notenough'] ?? 'You have insufficient balance.',
            };
            header("Location: " . neworderPageUrl());
            exit();
        } catch (Throwable $exception) {
            error_log('[SCHEDULED-ORDER] ' . $exception->getMessage());
            $_SESSION["data"]["neworder_error"] = 'Unable to schedule this order. Please try again.';
            header("Location: " . neworderPageUrl());
            exit();
        }

        $_SESSION['scheduled_orders_success'] = 'Order #' . $scheduleId . ' has been scheduled for ' . $scheduledFor . '.';
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        $_SESSION["neworder_request_key"] = bin2hex(random_bytes(32));
        header('Location: ' . site_url('scheduled-orders'));
        exit();
    }

    $normalizedLink = neworderNormalizeLink($link);
    $chargeImmediately = !$routing["is_subscription"];

    if (
        ($serviceDetail["api_servicetype"] ?? "") ===
        "Subscription reselling"
    ) {
        $posts = 0;
        $expiry = $expiry ?? date("Y-m-d", strtotime("+3 days"));
    }

    $operation = "begin";
    try {
        $conn->beginTransaction();

        $operation = "lock_client";
        $lock = $conn->prepare(
            "SELECT balance, debit_limit, balance_type
             FROM clients
             WHERE client_id = :client_id
             FOR UPDATE",
        );
        neworderExecute($lock, ["client_id" => (int) $user["client_id"]]);
        $lockedUser = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$lockedUser) {
            throw new RuntimeException("client_not_found");
        }

        $operation = "duplicate_check";
        if (!empty($serviceDetail["deny_duplicates"])) {
            $duplicate = $conn->prepare(
                "SELECT order_id
                 FROM orders
                 WHERE client_id = :client_id
                   AND service_id = :service_id
                   AND TRIM(TRAILING '/' FROM order_url) = :link
                   AND order_status IN ('pending','processing','inprogress')
                   AND order_create >= (NOW() - INTERVAL 90 DAY)
                 LIMIT 1"
            );
            neworderExecute($duplicate, [
                "client_id" => (int) $user["client_id"],
                "service_id" => (int) $serviceDetail["service_id"],
                "link" => $link,
            ]);
            if ($duplicate->fetchColumn() !== false) {
                throw new DomainException("duplicate_order");
            }
        }

        if ($chargeImmediately) {
            $insufficient =
                ((int) $lockedUser["balance_type"] === 2 &&
                    $price > (float) $lockedUser["balance"]) ||
                ((int) $lockedUser["balance_type"] === 1 &&
                    (float) $lockedUser["balance"] - $price <
                        -1 * (float) $lockedUser["debit_limit"]);
            if ($insufficient) {
                throw new DomainException("insufficient_balance");
            }
        }

        // ---- UNIFIED INSERT ----
        if ($routing["is_subscription"]) {
            // Subscription packages 11-19 (local or API)
            $operation = "insert_subscription";
            $insert = $conn->prepare(
                "INSERT INTO orders SET
                    order_request_key=:request_key,
                    order_url_norm=:normalized_link,
                    order_extras=:extra,
                    order_where='site',
                    client_id=:c_id,
                    order_start=:count,
                    order_error=:error,
                    order_detail=:detail,
                    api_orderid=0,
                    service_id=:s_id,
                    order_quantity=:quantity,
                    order_charge=:price,
                    order_url=:url,
                    order_create=:create,
                    last_check=:last_check,
                    order_api=:api,
                    api_serviceid=:api_serviceid,
                    subscriptions_status=:s_status,
                    subscriptions_type=:subscriptions,
                    subscriptions_username=:username,
                    subscriptions_posts=:posts,
                    subscriptions_old_posts=:old_posts,
                    subscriptions_delay=:delay,
                    subscriptions_min=:min,
                    subscriptions_max=:max,
                    subscriptions_expiry=:expiry,
                    dripfeed_id=0,
                    dripfeed=1,
                    subscriptions_delivery=0,
                    api_charge=0,
                    api_currencycharge=1,
                    order_profit=0"
            );
            neworderExecute($insert, [
                "request_key" => $requestKey,
                "normalized_link" => $normalizedLink,
                "extra" => $orderExtras,
                "c_id" => (int) $user["client_id"],
                "count" => "0",
                "error" => "-",
                "detail" => $routing["order_detail"],
                "s_id" => (int) $serviceDetail["service_id"],
                "quantity" => $quantity,
                "price" => 0,
                "url" => $link,
                "create" => date("Y.m.d H:i:s"),
                "last_check" => date("Y.m.d H:i:s"),
                "api" => $routing["is_api"] ? (int) $serviceDetail["service_api"] : 0,
                "api_serviceid" => $routing["is_api"] ? (int) $serviceDetail["api_service"] : 0,
                "s_status" => "active",
                "subscriptions" => $routing["subscriptions_type"],
                "username" => $username,
                "posts" => $posts,
                "old_posts" => $oldPosts,
                "delay" => $delay,
                "min" => $minimum,
                "max" => $maximum,
                "expiry" => $expiry,
            ]);
        } elseif ($dripfeedOn == 2) {
            // API drip-feed parent (package 1 only)
            $operation = "insert_dripfeed_parent";
            $dripfeedTotalQuantity = $quantity * $runs;
            $insert = $conn->prepare(
                "INSERT INTO orders SET
                    order_request_key=:request_key,
                    order_url_norm=:normalized_link,
                    order_extras=:extra,
                    order_where='site',
                    order_start=:count,
                    order_error=:error,
                    client_id=:c_id,
                    api_orderid=0,
                    service_id=:s_id,
                    order_quantity=:quantity,
                    order_charge=:price,
                    order_url=:url,
                    order_create=:create,
                    last_check=:last_check,
                    order_api=:api,
                    api_serviceid=:api_serviceid,
                    dripfeed=:drip,
                    dripfeed_totalcharges=:totalcharges,
                    dripfeed_runs=:runs,
                    dripfeed_interval=:interval,
                    dripfeed_totalquantity=:totalquantity,
                    dripfeed_delivery=0,
                    subscriptions_type=:subscriptions,
                    order_detail=:detail,
                    order_profit=0"
            );
            neworderExecute($insert, [
                "request_key" => $requestKey,
                "normalized_link" => $normalizedLink,
                "extra" => $orderExtras,
                "count" => "0",
                "error" => "-",
                "c_id" => (int) $user["client_id"],
                "s_id" => (int) $serviceDetail["service_id"],
                "quantity" => $quantity,
                "price" => $price,
                "url" => $link,
                "create" => date("Y.m.d H:i:s"),
                "last_check" => date(
                    "Y-m-d H:i:s",
                    time() - $interval * 60 - 10,
                ),
                "api" => (int) $serviceDetail["service_api"],
                "api_serviceid" => (int) $serviceDetail["api_service"],
                "drip" => $dripfeedOn,
                "totalcharges" => $price,
                "runs" => $runs,
                "interval" => $interval,
                "totalquantity" => $dripfeedTotalQuantity,
                "subscriptions" => $routing["subscriptions_type"],
                "detail" => $routing["order_detail"],
            ]);
            $lastId = (int) $conn->lastInsertId();
        } elseif ($routing["is_api"]) {
            // Normal API order (packages 1-4, non-dripfeed)
            $operation = "insert_api_order";
            $insert = $conn->prepare(
                "INSERT INTO orders SET
                    order_request_key=:request_key,
                    order_url_norm=:normalized_link,
                    order_extras=:extra,
                    order_where='site',
                    order_start=:count,
                    order_error=:error,
                    order_detail=:detail,
                    client_id=:c_id,
                    api_orderid=0,
                    service_id=:s_id,
                    order_quantity=:quantity,
                    order_charge=:price,
                    order_url=:url,
                    order_create=:create,
                    last_check=:last_check,
                    order_api=:api,
                    api_serviceid=:api_serviceid,
                    subscriptions_type=:subscriptions,
                    dripfeed_id=0,
                    dripfeed=1,
                    api_charge=0,
                    api_currencycharge=1,
                    order_profit=0"
            );
            neworderExecute($insert, [
                "request_key" => $requestKey,
                "normalized_link" => $normalizedLink,
                "extra" => $orderExtras,
                "count" => "0",
                "error" => "-",
                "detail" => $routing["order_detail"],
                "c_id" => (int) $user["client_id"],
                "s_id" => (int) $serviceDetail["service_id"],
                "quantity" => $quantity,
                "price" => $price,
                "url" => $link,
                "create" => date("Y.m.d H:i:s"),
                "last_check" => date("Y.m.d H:i:s"),
                "api" => (int) $serviceDetail["service_api"],
                "api_serviceid" => (int) $serviceDetail["api_service"],
                "subscriptions" => $routing["subscriptions_type"],
            ]);
        } else {
            // Local/manual order (non-API, non-subscription)
            $operation = "insert_manual";
            $insert = $conn->prepare(
                "INSERT INTO orders SET
                    order_request_key=:request_key,
                    order_url_norm=:normalized_link,
                    order_extras=:extra,
                    order_where='site',
                    order_start=:count,
                    order_error=:error,
                    order_detail=:detail,
                    client_id=:c_id,
                    service_id=:s_id,
                    order_quantity=:quantity,
                    order_charge=:price,
                    order_url=:url,
                    order_create=:create,
                    last_check=:last_check,
                    order_api=0,
                    order_profit=:profit,
                    subscriptions_type=:subscriptions,
                    dripfeed=1"
            );
            neworderExecute($insert, [
                "request_key" => $requestKey,
                "normalized_link" => $normalizedLink,
                "extra" => $orderExtras,
                "count" => "0",
                "error" => "-",
                "detail" => $routing["order_detail"],
                "c_id" => (int) $user["client_id"],
                "s_id" => (int) $serviceDetail["service_id"],
                "quantity" => $quantity,
                "price" => $price,
                "url" => $link,
                "create" => date("Y.m.d H:i:s"),
                "last_check" => date("Y.m.d H:i:s"),
                "profit" => $price,
                "subscriptions" => $routing["subscriptions_type"],
            ]);
        }

        $lastId = (int) ($lastId ?? $conn->lastInsertId());

        if ($chargeImmediately) {
            $operation = "update_balance";
            // A free order changes no row, and MySQL reports 0 affected rows for
            // an unchanged row, so only a non-zero charge must update one client.
            $isFreeOrder = (float) $price == 0.0;
            $balanceUpdate = $conn->prepare(
                "UPDATE clients
                 SET balance = balance - :balance_price,
                     spent = spent + :spent_price
                 WHERE client_id = :client_id",
            );
            if (!$isFreeOrder) {
                neworderExecute($balanceUpdate, [
                    "balance_price" => $price,
                    "spent_price" => $price,
                    "client_id" => (int) $user["client_id"],
                ]);
                if ($balanceUpdate->rowCount() !== 1) {
                    throw new RuntimeException("balance_update_failed");
                }
            }

            $operation = "insert_client_report";
            $report = $conn->prepare(
                "INSERT INTO client_report
                 SET client_id=:client_id,
                     action=:action,
                     report_ip=:ip,
                     report_date=:date",
            );
            neworderExecute($report, [
                "client_id" => (int) $user["client_id"],
                "action" =>
                    $price . " balance charged for new order #" . $lastId . ".",
                "ip" => GetIP(),
                "date" => date("Y-m-d H:i:s"),
            ]);
            if ($report->rowCount() !== 1) {
                throw new RuntimeException("client_report_insert_failed");
            }
        }

        $operation = "commit";
        $conn->commit();
    } catch (DomainException $exception) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("[NEWORDER-DIAG] DomainException: " . $exception->getMessage());
        neworderLog("neworder_domain_exception", [
            "error_code" => $exception->getMessage(),
            "operation" => $operation,
        ]);
        if ($exception->getMessage() === "duplicate_order") {
            $_SESSION["data"]["neworder_error"] =
                $languageArray["error.neworder.there.order"] ??
                "An active order already exists for this link.";
        } elseif ($exception->getMessage() === "insufficient_balance") {
            $_SESSION["data"]["neworder_error"] =
                $languageArray["error.neworder.balance.notenough"] ??
                "You have insufficient balance.";
        } else {
            $_SESSION["data"]["neworder_error"] =
                $languageArray["error.neworder.fail"] ??
                "An error occurred while placing your order, please try again later.";
        }
        header("Location: " . neworderPageUrl());
        exit();
    } catch (PDOException $exception) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($exception->getCode() === "23000" && $driverCode === 1062 && $ordersHasRequestKey) {
            $existing = $conn->prepare(
                "SELECT order_id, service_id, order_url_norm, order_quantity
                 FROM orders
                 WHERE client_id = :client_id
                   AND order_request_key = :request_key
                 LIMIT 1",
            );
            $existing->execute([
                "client_id" => (int) $user["client_id"],
                "request_key" => $requestKey,
            ]);
            $existingRow = $existing->fetch(PDO::FETCH_ASSOC);
            if ($existingRow) {
                $sameOrder =
                    (int) $existingRow["service_id"] ===
                        (int) $serviceDetail["service_id"] &&
                    (string) $existingRow["order_url_norm"] === $normalizedLink &&
                    (int) $existingRow["order_quantity"] === $quantity;
                if ($sameOrder) {
                    // Genuine double-submit of the same form: show the original order.
                    header(
                        "Location: " .
                            site_url("order/" . (int) $existingRow["order_id"]),
                    );
                    exit();
                }
                // Same key, different order (e.g. second browser tab): do NOT pretend success.
                $_SESSION["data"]["neworder_error"] =
                    "This order form was already used. Reload the page and submit again.";
                header("Location: " . neworderPageUrl());
                exit();
            }
        }
        error_log("[NEWORDER-DIAG] PDOException [" . $exception->getCode() . "]: " . $exception->getMessage() . " | pkg=$package api=" . ($serviceDetail["service_api"] ?? "?") . " drip=$dripfeedOn hasKey=" . ($ordersHasRequestKey ? "1" : "0"));
        neworderLog("neworder_pdo_exception", [
            "error_code" => $exception->getCode(),
            "client_id" => (int) $user["client_id"],
            "service_id" => (int) $serviceDetail["service_id"],
            "operation" => $operation,
        ]);
        neworderLog("neworder_database_failure", [
            "client_id" => (int) $user["client_id"],
            "service_id" => (int) $serviceDetail["service_id"],
            "error_code" => $exception->getCode(),
            "operation" => $operation,
        ]);
        $_SESSION["data"]["neworder_error"] =
            $languageArray["error.neworder.fail"];
        header("Location: " . neworderPageUrl());
        exit();
    } catch (Throwable $exception) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("[NEWORDER-DIAG] Throwable [" . get_class($exception) . "]: " . $exception->getMessage() . " at " . $exception->getFile() . ":" . $exception->getLine());
        neworderLog("neworder_throwable", [
            "error_code" => get_class($exception) . ": " . $exception->getMessage(),
            "operation" => $operation,
        ]);
        neworderLog("neworder_unexpected_failure", [
            "client_id" => (int) $user["client_id"],
            "service_id" => (int) $serviceDetail["service_id"],
            "error_code" => get_class($exception),
            "operation" => $operation,
        ]);
        $_SESSION["data"]["neworder_error"] =
            $languageArray["error.neworder.fail"];
        header("Location: " . neworderPageUrl());
        exit();
    }

    $clientStmt = $conn->prepare(
        "SELECT balance
         FROM clients
         WHERE client_id = :client_id",
    );
    $clientStmt->execute(["client_id" => (int) $user["client_id"]]);
    $currentBalance = (float) $clientStmt->fetchColumn();

    $_SESSION["data"]["order"] = [
        "success" => 1,
        "id" => $lastId,
        "service_id" => (int) $serviceDetail["service_id"],
        "service" => (string) $serviceDetail["service_name"],
        "link" => $link,
        "quantity" => $quantity,
        "price" => rateFormat($price * (float)($currency["value"] ?? 1)),
        "balance" => $currentBalance,
        "username" => $username,
        "posts" => $posts,
        "old_posts" => $oldPosts,
        "delay" => $delay,
        "min" => $minimum,
        "max" => $maximum,
        "expiry" => $expiry,
    ];

    foreach (
        [
            "link",
            "quantity",
            "username",
            "posts",
            "old_posts",
            "delay",
            "min",
            "max",
            "expiry",
            "comments",
            "runs",
            "interval",
            "neworder_error",
            "dripfeed_checked",
        ]
        as $key
    ) {
        unset($_SESSION["data"][$key]);
    }

    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    $_SESSION["neworder_request_key"] = bin2hex(random_bytes(32));
    header("Location: " . site_url("order/" . $lastId));
    exit();
endif;
