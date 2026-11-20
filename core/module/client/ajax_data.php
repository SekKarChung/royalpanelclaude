<?php
require_once __DIR__ . "/../../lib/neworder_page.php";
require_once __DIR__ . "/../../lib/neworder_legacy_markup.php";
require_once __DIR__ . "/../../lib/services_page.php";

function neworderJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    if (ob_get_length() !== false && ob_get_length() > 0) {
        ob_clean();
    }
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );
    exit();
}

function neworderRequireCsrf(): void
{
    $submitted = (string) ($_POST["csrf_token"] ?? "");
    $session = (string) ($_SESSION["csrf_token"] ?? "");
    if (
        $submitted === "" ||
        $session === "" ||
        !hash_equals($session, $submitted)
    ) {
        neworderJson(["ok" => false, "error" => "csrf"], 403);
    }
}

ini_set("display_errors", 0);

$symbol = $currency["symbol"];
$currency_value = $currency["value"];
$action = $_POST["action"] ?? "";

// Every action below assumes a logged-in client ($user is false for guests,
// int/int.php:277). The single exception is the public service detail modal used
// by the /services page: when the public service list is enabled
// (settings.service_list != 1, see core/module/client/services.php) guests may
// read it. Everything else is rejected before discount/pricing code runs.
$isLoggedIn = is_array($user) && !empty($user["client_id"]);
$allowGuestPublicDetail =
    $action === "services_public_detail" &&
    (int) ($settings["service_list"] ?? 0) !== 1;

if (!$isLoggedIn && !$allowGuestPublicDetail) {
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["ok" => false, "error" => "unauthenticated"]);
    exit();
}

$percent = $isLoggedIn ? (float) ($user["coustm_rate"] ?? 0) / 100 : 0.0;
$clientId = $isLoggedIn ? (int) $user["client_id"] : 0;
$languageCode = $isLoggedIn
    ? (string) ($user["lang"] ?? ($_SESSION["lang"] ?? "en"))
    : (string) ($_SESSION["lang"] ?? "en");

$neworderActions = [
    "services_list",
    "service_detail",
    "services_public_detail",
    "service_search",
    "service_price",
    "save_dripfeed_state",
    "client_side_error",
    "toggle_favorite",
];

$csrfExemptActions = [
    "services_list",
    "services_public_detail",
    "service_detail",
    "service_search",
    "service_price",
    "client_side_error",
];

if (in_array($action, $neworderActions, true)) {
    if (!in_array($action, $csrfExemptActions, true)) {
        neworderRequireCsrf();
    }
}

// Log incoming AJAX request
Logger::ajax($action, [
    "method" => $_SERVER["REQUEST_METHOD"] ?? "",
    "uri" => $_SERVER["REQUEST_URI"] ?? "",
    "user" => $_SESSION["neira_userid"] ?? null,
    "service" => isset($_POST["service"]) ? (int) $_POST["service"] : null,
    "category" => isset($_POST["category"]) ? (int) $_POST["category"] : null,
]);

if ($action === "services_list") {
    $categoryId = (int) ($_POST["category"] ?? 0);
    $rows = neworderFetchVisibleServices(
        $conn,
        (int) $user["client_id"],
        $categoryId,
    );
    $services = [];
    $serviceListHtml = "";
    $hasServices = false;

    // Resolve the level discount once per request instead of per service (N+1).
    $levelDiscount = neworderResolveLevelDiscount($conn, (float) ($user["spent"] ?? 0));

    foreach ($rows as $row) {
        if ((int) $row["category_id"] !== $categoryId) {
            continue;
        }
        $hasServices = true;
        $localized = json_decode((string) ($row["name_lang"] ?? ""), true);
        $name =
            is_array($localized) && !empty($localized[$user["lang"]])
                ? (string) $localized[$user["lang"]]
                : (string) $row["service_name"];
        $baseRate = (float) $row["effective_price"];

        // Apply all client-level discounts for consistent pricing
        $discounts = neworderApplyClientDiscounts($conn, $baseRate, $user, $levelDiscount);
        $finalRate = $discounts["rate"];

        $price = round($finalRate * (float) $currency["value"], 8);

        $selected = "";
        if (isset($_SESSION["data"]["services"]) && (int)$_SESSION["data"]["services"] === (int)$row["service_id"]) {
            $selected = " selected";
        }

        $priceFormatted = $currency["symbol"] . " " . priceFormat($price);

        $services[] = [
            "id" => (int) $row["service_id"],
            "category_id" => (int) $row["category_id"],
            "name" => $name,
            "package" => (int) $row["service_package"],
            "min" => (int) $row["service_min"],
            "max" => (int) $row["service_max"],
            "qty_increment" => (int) ($row["qty_increment"] ?? 0),
            "price_per_1000" => $finalRate,
            "price_per_1000_base" => $baseRate,
            "price_formatted" => $priceFormatted,
            "link_type" => (int) ($row["want_username"] ?? 1),
            "dripfeed" => (int) $row["service_dripfeed"] === 2,
            "refill" => !in_array((int) $row["refill_type"], [0, 1], true),
            "cancel" => !in_array((int) $row["cancel_type"], [0, 1], true),
            "api_servicetype" => (string) ($row["api_servicetype"] ?? ""),
        ];

        $serviceListHtml .= "<option value='" . $row["service_id"] . "'" . $selected . ">";
        $serviceListHtml .= $row["service_id"] . " - " . htmlspecialchars($name, ENT_QUOTES, "UTF-8") . " - " . $priceFormatted . "</option>";
    }

    if (!$hasServices) {
        $serviceListHtml = "<option value='0'>Service not found in this category</option>";
    }

    neworderJson([
        "ok" => true,
        "services" => $services,
        "services_html" => $serviceListHtml
    ]);
}

if ($action === "services_public_detail") {
    $serviceId = (int) ($_POST["service"] ?? 0);
    if ($serviceId <= 0) {
        neworderJson(["ok" => false, "error" => "invalid_service"], 422);
    }

    $service = neworderFetchVisibleService($conn, $clientId, $serviceId);
    if ($service === null) {
        neworderJson(["ok" => false, "error" => "service_not_found"], 404);
    }

    $description = servicesPageLocalizedText(
        $service["description_lang"] ?? "",
        $languageCode,
        (string) ($service["service_description"] ?? ""),
    );
    $description =
        preg_replace("/<br\s*\/?>/i", "\n", $description) ?? $description;
    $description = trim(
        html_entity_decode(
            strip_tags($description),
            ENT_QUOTES | ENT_HTML5,
            "UTF-8",
        ),
    );

    neworderJson([
        "ok" => true,
        "service" => [
            "id" => $serviceId,
            "description" => $description,
        ],
    ]);
}

if ($action === "service_detail") {
    $serviceId = (int) ($_POST["service"] ?? 0);
    $service = neworderFetchVisibleService(
        $conn,
        (int) $user["client_id"],
        $serviceId,
    );
    if ($service === null) {
        neworderJson(["ok" => false, "error" => "service_not_found"], 404);
    }

    $localized = json_decode(
        (string) ($service["description_lang"] ?? ""),
        true,
    );
    $description =
        is_array($localized) && !empty($localized[$user["lang"]])
            ? (string) $localized[$user["lang"]]
            : (string) ($service["service_description"] ?? "");

    $descriptionText =
        preg_replace("/<br\s*\/?>/i", "\n", $description) ?? $description;
    $descriptionText = trim(
        html_entity_decode(
            strip_tags($descriptionText),
            ENT_QUOTES | ENT_HTML5,
            "UTF-8",
        ),
    );

    $timeStmt = $conn->prepare(
        "SELECT
            order_quantity,
            TIMESTAMPDIFF(SECOND, order_create, last_check) AS duration_seconds
         FROM orders
         WHERE service_id = :service_id
           AND order_status = 'completed'
           AND last_check >= order_create
           AND order_quantity > 0
         ORDER BY order_id DESC
         LIMIT 10",
    );
    $timeStmt->execute(["service_id" => $serviceId]);
    $normalizedSeconds = [];
    foreach ($timeStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $normalizedSeconds[] =
            ((int) $row["duration_seconds"] * 1000) /
            max(1, (int) $row["order_quantity"]);
    }
    $averageSeconds =
        $normalizedSeconds === []
            ? null
            : (int) round(
                array_sum($normalizedSeconds) / count($normalizedSeconds),
            );
    // An average time imported from the main panel (child panels) wins.
    if (($service["service_avg_seconds"] ?? null) !== null) {
        $averageSeconds = max(0, (int) $service["service_avg_seconds"]);
    }

    $package = (int) $service["service_package"];
    $isReselling =
        ($service["api_servicetype"] ?? "") === "Subscription reselling";

    // The client renders fields from the typed service and saved values below.

    $rate = (float) $service["effective_price"];
    // Apply all client-level discounts (coustm_rate + level system) for consistent pricing
    $discounts = neworderApplyClientDiscounts($conn, $rate, $user);
    $discountedRate = $discounts["rate"];

    $priceFormatted = $currency["symbol"] . " " . priceFormat(round($discountedRate * (float) $currency["value"], 8));
    $savedOrderData = $_SESSION["data"] ?? [];
    $legacyDetails = neworderLegacyDetails(
        $service,
        $description,
        $averageSeconds === null ? null : convertSecToStr($averageSeconds),
        $savedOrderData,
        (int) ($settings["minimum_dripfeed_interval"] ?? 1),
    );

    neworderJson([
        "ok" => true,
        // Compatibility payload for legacy bundled themes. Modern themes use
        // the typed `service` and `saved` fields below.
        "details" => $legacyDetails,
        "price" => $priceFormatted,
        "service" => [
            "id" => $serviceId,
            "package" => $package,
            "min" => (int) $service["service_min"],
            "max" => (int) $service["service_max"],
            "qty_increment" => (int) ($service["qty_increment"] ?? 0),
            "price_per_1000" => $discountedRate,
            "link_label" =>
                (int) ($service["want_username"] ?? 1) === 2
                    ? "Username"
                    : "Link",
            "description" => $descriptionText,
            "average_time" =>
                $averageSeconds === null
                    ? null
                    : convertSecToStr($averageSeconds),
            "dripfeed" => (int) $service["service_dripfeed"] === 2,
            "refill" => !in_array((int) $service["refill_type"], [0, 1], true),
            "cancel" => !in_array((int) $service["cancel_type"], [0, 1], true),
            "api_servicetype" => (string) ($service["api_servicetype"] ?? ""),
            "requires" => [
                "link" => in_array($package, [1, 2, 3, 4], true),
                "quantity" => $package === 1,
                "comments" => in_array($package, [3, 4], true),
                "subscription" => $package >= 11 && $package <= 19,
                "posts" => $package >= 11 && $package <= 19 && !$isReselling,
                "old_posts" => $package >= 11 && $package <= 19,
                "expiry" => $package >= 11 && $package <= 19 && !$isReselling,
            ],
        ],
        "saved" => [
            "link" => (string) ($_SESSION["data"]["link"] ?? ""),
            "quantity" => (string) ($_SESSION["data"]["quantity"] ?? ""),
            "comments" => (string) ($_SESSION["data"]["comments"] ?? ""),
            "username" => (string) ($_SESSION["data"]["username"] ?? ""),
            "posts" => (string) ($_SESSION["data"]["posts"] ?? ""),
            "old_posts" => (string) ($_SESSION["data"]["old_posts"] ?? ""),
            "min" => (string) ($_SESSION["data"]["min"] ?? ""),
            "max" => (string) ($_SESSION["data"]["max"] ?? ""),
            "delay" => (string) ($_SESSION["data"]["delay"] ?? "0"),
            "expiry" => (string) ($_SESSION["data"]["expiry"] ?? ""),
            "runs" => (string) ($_SESSION["data"]["runs"] ?? ""),
            "interval" => (string) ($_SESSION["data"]["interval"] ?? ""),
            "dripfeed" => !empty($_SESSION["data"]["dripfeed_checked"]),
        ],
    ]);
}

if ($action === "service_search") {
    $normalizedQuery = mb_strtolower(trim((string) ($_POST["query"] ?? "")));
    if ($normalizedQuery === "") {
        neworderJson(["ok" => true, "results" => []]);
    }
    $matches = [];
    // Resolve the level discount once per request instead of per matched service (N+1).
    $levelDiscount = neworderResolveLevelDiscount($conn, (float) ($user["spent"] ?? 0));
    foreach (
        neworderFetchVisibleServices($conn, (int) $user["client_id"])
        as $row
    ) {
        $localized = json_decode((string) ($row["name_lang"] ?? ""), true);
        $name =
            is_array($localized) && !empty($localized[$user["lang"]])
                ? (string) $localized[$user["lang"]]
                : (string) $row["service_name"];
        $idText = (string) $row["service_id"];
        if (
            $normalizedQuery !== "" &&
            strpos($idText, $normalizedQuery) !== 0 &&
            mb_strpos(mb_strtolower($name), $normalizedQuery) === false
        ) {
            continue;
        }
        // Apply all client-level discounts for consistent pricing
        $discounts = neworderApplyClientDiscounts($conn, (float) $row["effective_price"], $user, $levelDiscount);
        $finalRate = $discounts["rate"];
        $matches[] = [
            "service_id" => (int) $row["service_id"],
            "category_id" => (int) $row["category_id"],
            "name" => $name,
            "price" =>
                $currency["symbol"] .
                " " .
                priceFormat(
                    round(
                        $finalRate *
                            (float) $currency["value"],
                        8,
                    ),
                ),
        ];
        if (count($matches) === 25) {
            break;
        }
    }
    neworderJson(["ok" => true, "results" => $matches]);
}

if ($action === "service_price") {
    $serviceId = (int) ($_POST["service"] ?? 0);
    $service = neworderFetchVisibleService(
        $conn,
        (int) $user["client_id"],
        $serviceId,
    );
    if ($service === null) {
        neworderJson(["ok" => false, "error" => "service_not_found"], 404);
    }

    $input = neworderNormalizeInput([
        "quantity" => $_POST["quantity"] ?? "",
        "comments" => $_POST["comments"] ?? "",
    ]);
    $package = (int) $service["service_package"];
    $quantity = neworderEffectiveQuantity($input, $service);
    $dripfeed =
        ($_POST["dripfeed"] ?? "") === "var" &&
        $package === 1 &&
        (int) $service["service_dripfeed"] === 2;
    $runs = $dripfeed ? min(1000, max(1, (int) ($_POST["runs"] ?? 1))) : 1;

    // Apply all client-level discounts (coustm_rate + level system) for consistent pricing
    $discounts = neworderApplyClientDiscounts($conn, (float) $service["effective_price"], $user);
    $discountedRate = $discounts["rate"];
    $charge = neworderCalculateCharge(
        $discountedRate,
        $package,
        $quantity,
        $runs,
    );

    // Compute original (pre-discount) charge for feedback display
    $originalCharge = neworderCalculateCharge(
        (float) $service["effective_price"],
        $package,
        $quantity,
        $runs,
    );
    $discountAmount = $originalCharge - $charge;

    $converted = round($charge * (float) $currency["value"], 8);
    $convertedOriginal = round($originalCharge * (float) $currency["value"], 8);
    $convertedDiscount = round($discountAmount * (float) $currency["value"], 8);

    // Total discount percent for display (combined coustm_rate + level)
    $totalDiscountPct =
        $originalCharge > 0
            ? round((1 - $charge / $originalCharge) * 100, 2)
            : 0.0;

    neworderJson([
        "ok" => true,
        "price" =>
            $package >= 11 && $package <= 19
                ? ""
                : $currency["symbol"] . " " . priceFormat($converted),
        "originalPrice" => $currency["symbol"] . " " . priceFormat($convertedOriginal),
        "discountAmount" => $currency["symbol"] . " " . priceFormat($convertedDiscount),
        "discountPercent" => $totalDiscountPct,
        "levelName" => $discounts["levelName"],
        "coustmRatePct" => $discounts["coustmRatePct"],
        "commentsCount" => in_array($package, [3, 4], true) ? $quantity : 0,
        "totalQuantity" => $quantity * $runs,
    ]);
}

if ($action === "save_dripfeed_state") {
    $checked = (int) ($_POST["checked"] ?? 0) === 1;
    $_SESSION["data"]["dripfeed_checked"] = $checked ? 1 : 0;
    neworderJson(["ok" => true]);
}

if ($action === "client_side_error") {
    $errorWindowStart = (int) ($_SESSION["client_error_window"] ?? 0);
    if (time() - $errorWindowStart > 60) {
        $_SESSION["client_error_window"] = time();
        $_SESSION["client_error_count"] = 0;
    }
    $_SESSION["client_error_count"] = (int) ($_SESSION["client_error_count"] ?? 0) + 1;
    if ($_SESSION["client_error_count"] > 5) {
        neworderJson(["ok" => true, "throttled" => true]);
    }
    Logger::jsError(mb_substr((string) ($_POST["error"] ?? ""), 0, 500), [
        "stack" => mb_substr((string) ($_POST["stack"] ?? ""), 0, 4000),
        "url" => mb_substr((string) ($_POST["url"] ?? ""), 0, 500),
        "line" => (int) ($_POST["line"] ?? 0),
        "col" => (int) ($_POST["col"] ?? 0),
        "userAgent" => mb_substr((string) ($_POST["userAgent"] ?? ""), 0, 500),
        "user" => $_SESSION["neira_userid"] ?? null,
    ]);
    neworderJson(["ok" => true]);
}

if ($action === "toggle_favorite") {
    $serviceId = (int)($_POST["service"] ?? 0);

    if ($serviceId <= 0 || $clientId <= 0) {
        neworderJson(["ok" => false, "error" => "invalid_request"], 400);
    }

    try {
        $stmt = $conn->prepare("SELECT id FROM client_favorites WHERE client_id = :cid AND service_id = :sid");
        $stmt->execute(["cid" => $clientId, "sid" => $serviceId]);
        $exists = $stmt->fetchColumn();

        if ($exists) {
            $del = $conn->prepare("DELETE FROM client_favorites WHERE client_id = :cid AND service_id = :sid");
            $del->execute(["cid" => $clientId, "sid" => $serviceId]);
            neworderJson(["ok" => true, "favorited" => false]);
        } else {
            if (neworderFetchVisibleService($conn, $clientId, $serviceId) === null) {
                neworderJson(["ok" => false, "error" => "service_not_found"], 404);
            }
            $ins = $conn->prepare("INSERT IGNORE INTO client_favorites (client_id, service_id) VALUES (:cid, :sid)");
            $ins->execute(["cid" => $clientId, "sid" => $serviceId]);
            neworderJson(["ok" => true, "favorited" => true]);
        }
    } catch (Exception $e) {
        error_log("toggle_favorite failed: " . $e->getMessage());
        neworderJson(["ok" => false, "error" => "db_error"], 500);
    }
}

neworderJson(["ok" => false, "error" => "unknown_action"], 400);
