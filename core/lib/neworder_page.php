<?php
declare(strict_types=1);

require_once __DIR__ . '/money.php';

function neworderNormalizeInput(array $post): array
{
    $nullableInt = static function (string $key) use ($post): ?int {
        if (
            !array_key_exists($key, $post) ||
            trim((string) $post[$key]) === ""
        ) {
            return null;
        }
        $value = filter_var($post[$key], FILTER_VALIDATE_INT);
        return $value === false ? null : (int) $value;
    };

    $link = trim((string) ($post["link"] ?? ""));
    $link = rtrim($link, "/");

    return [
        "service_id" => (int) ($post["services"] ?? 0),
        "category_id" => (int) ($post["categories"] ?? 0),
        "link" => $link,
        "quantity" => $nullableInt("quantity"),
        "comments" => trim((string) ($post["comments"] ?? "")),
        "username" => neworderNormalizeUsername(
            (string) ($post["username"] ?? ""),
        ),
        "posts" => $nullableInt("posts"),
        "old_posts" => $nullableInt("old_posts"),
        "min" => $nullableInt("min"),
        "max" => $nullableInt("max"),
        "delay" => $nullableInt("delay") ?? 0,
        "expiry_raw" => trim((string) ($post["expiry"] ?? "")),
        "runs" => $nullableInt("runs"),
        "interval" => $nullableInt("interval"),
        "dripfeed" => isset($post["drip-feed"]),
        "schedule_order" => isset($post["schedule_order"]),
        "scheduled_for_raw" => trim((string) ($post["scheduled_for"] ?? "")),
        "schedule_timezone" => trim((string) ($post["schedule_timezone"] ?? "")),
        "terms_accepted" => ($post["neworder_check"] ?? "") === "on",
        "request_key" => trim((string) ($post["order_request_key"] ?? "")),
    ];
}

function neworderNormalizeUsername(string $value): string
{
    $value = trim($value);
    if (preg_match("#youtube\.com/@([^/?\s]+)#i", $value, $matches) === 1) {
        return $matches[1];
    }
    // Profile URLs -> bare handle (Post URLs such as /p/, /reel/, /tv/ are left untouched).
    if (
        preg_match(
            "#^(?:https?://)?(?:www\.|m\.)?(?:instagram\.com|tiktok\.com|threads\.net|t\.me)/@?([A-Za-z0-9._]+)/?(?:[?\#].*)?$#i",
            $value,
            $matches,
        ) === 1 &&
        !in_array(strtolower($matches[1]), ["p", "reel", "reels", "tv", "stories", "s"], true)
    ) {
        return $matches[1];
    }
    return ltrim($value, "@");
}

function neworderNormalizeLink(string $value): string
{
    // Exact-link matching: ignore only surrounding whitespace and trailing slashes.
    return rtrim(trim($value), "/");
}

function neworderCommentLines(string $comments): array
{
    $comments = str_replace("\\n", "\n", $comments);
    $lines = preg_split("/\R/u", $comments) ?: [];
    $lines = array_map(static fn(string $line): string => trim($line), $lines);
    return array_values(
        array_filter($lines, static fn(string $line): bool => $line !== ""),
    );
}

function neworderEffectiveQuantity(array $input, array $service): int
{
    $package = (int) $service["service_package"];
    if ($package === 2) {
        return (int) $service["service_min"];
    }
    if (in_array($package, [3, 4], true)) {
        return count(neworderCommentLines((string) $input["comments"]));
    }
    return max(0, (int) ($input["quantity"] ?? 0));
}

/**
 * Order charge as an exact DECIMAL(20,8) string (see money.php): bind it to
 * SQL as is. Pass the exact rate (neworderApplyClientDiscounts()['rate_exact']).
 */
function neworderCalculateCharge(
    float|string $rate,
    int $package,
    int $quantity,
    int $runs = 1,
): string {
    if ($package >= 11 && $package <= 19) {
        return moneyNormalize(0);
    }
    if ($package === 2) {
        return moneyNormalize($rate);
    }
    return moneyPerThousand($rate, $quantity, $runs);
}

/**
 * Resolve the User Level System discount for a spent amount.
 * Extracted so AJAX loops can compute it once instead of twice per service.
 *
 * @param PDO|LoggedPDO $conn
 * @return array{name: string, discount_percent: float}
 */
function neworderResolveLevelDiscount($conn, float $userSpent): array
{
    $levelName = "Default";
    $levelDiscountPct = 0.0;

    $levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
    $levelModuleQuery->execute();
    $levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);

    if ($levelModule && (int) $levelModule["status"] === 2) {
        $levelStmt = $conn->prepare("SELECT name, discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
        $levelStmt->execute(["spent" => $userSpent]);
        $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
        if ($userLevel) {
            $levelName = $userLevel["name"];
            $levelDiscountPct = (float) $userLevel["discount_percent"];
        }
    }

    return ["name" => $levelName, "discount_percent" => $levelDiscountPct];
}

/**
 * Apply all client-level discounts (coustm_rate + level system) to a base rate.
 * Returns the discounted rate and discount metadata for display.
 *
 * @param PDO|LoggedPDO $conn
 * @param float $baseRate  The effective_price before client-level discounts
 * @param array $user      The user session array (must contain coustm_rate, spent, client_id)
 * @param array{name: string, discount_percent: float}|null $levelDiscount
 *        Optional pre-computed neworderResolveLevelDiscount() result; when supplied the
 *        two level-system SELECTs are skipped (avoids N+1 queries in AJAX loops).
 * @return array{rate: float, coustmRatePct: float, levelName: string, levelDiscountPct: float}
 */
/**
 * "rate" is a float for display; "rate_exact" is the same rate as a decimal
 * string (16 decimals, not yet rounded) for charging.
 */
function neworderApplyClientDiscounts($conn, float|string $baseRate, array $user, ?array $levelDiscount = null): array
{
    $rateExact = moneyNormalize($baseRate, MONEY_WORK_SCALE);
    $coustmRatePct = (float) ($user["coustm_rate"] ?? 0);

    // Apply per-client coustm_rate (percentage discount)
    if ($coustmRatePct > 0.0) {
        $rateExact = moneyPercentOff($rateExact, (string) ($user["coustm_rate"]));
    }

    // Apply User Level System discount
    if ($levelDiscount === null) {
        $levelDiscount = neworderResolveLevelDiscount($conn, (float) ($user["spent"] ?? 0));
    }

    $levelName = (string) ($levelDiscount["name"] ?? "Default");
    $levelDiscountPct = (float) ($levelDiscount["discount_percent"] ?? 0.0);

    if ($levelDiscountPct > 0.0) {
        $rateExact = moneyPercentOff($rateExact, $levelDiscount["discount_percent"]);
    }

    return [
        "rate" => (float) $rateExact,
        "rate_exact" => $rateExact,
        "coustmRatePct" => $coustmRatePct,
        "levelName" => $levelName,
        "levelDiscountPct" => $levelDiscountPct,
    ];
}

function neworderProviderQuantity(array $service, int $quantity): int
{
    if (
        (int) ($service["service_api"] ?? 0) === 0 ||
        (int) $service["service_package"] !== 1
    ) {
        return $quantity;
    }

    $overflow = max(0.0, (float) ($service["overflow_pct"] ?? 0));
    if ($overflow === 0.0) {
        return $quantity;
    }

    $providerQuantity = (int) ceil($quantity * (1 + $overflow / 100));
    $step = (int) ($service["qty_increment"] ?? 0);
    if ($step > 0) {
        $providerQuantity = (int) (ceil($providerQuantity / $step) * $step);
    }
    return min($providerQuantity, (int) $service["service_max"]);
}

function neworderBuildOrderExtras(
    int $package,
    array $comments,
    int $providerQuantity,
    int $clientQuantity,
): string {
    $extras = [];
    if (in_array($package, [3, 4], true)) {
        $extras["comments"] = array_values($comments);
    }
    if ($providerQuantity !== $clientQuantity) {
        $extras["provider_quantity"] = $providerQuantity;
    }
    return $extras === []
        ? ""
        : json_encode(
            $extras,
            JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR,
        );
}

function neworderDecodeOrderExtras(string $value): array
{
    if (trim($value) === "") {
        return [];
    }
    try {
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        return [];
    }
    return is_array($decoded) ? $decoded : [];
}

function neworderOrderRouting(array $service): array
{
    $package = (int) $service["service_package"];
    $isApi = (int) ($service["service_api"] ?? 0) !== 0;
    $isSubscription = $package >= 11 && $package <= 19;
    $isProviderSubscription =
        $isApi &&
        $isSubscription &&
        (string) ($service["api_servicetype"] ?? "") ===
            "Subscription reselling";

    return [
        "is_api" => $isApi,
        "is_subscription" => $isSubscription,
        "subscriptions_type" => $isSubscription ? 2 : 1,
        "order_detail" =>
            $isApi && !$isSubscription
                ? "cronpending"
                : ($isProviderSubscription
                    ? "cronpending"
                    : ""),
    ];
}

function neworderFirstValidQuantity(int $minimum, int $step): int
{
    if ($step <= 0) {
        return $minimum;
    }
    return (int) (ceil($minimum / $step) * $step);
}

function neworderParseExpiry(
    string $value,
    ?DateTimeImmutable $today = null,
): ?string {
    $value = trim($value);
    if ($value === "") {
        return null;
    }

    $today = ($today ?? new DateTimeImmutable("today"))->setTime(0, 0);
    foreach (["!d/m/Y", "!d/m/y", "!Y-m-d"] as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        $valid =
            $date !== false &&
            ($errors === false ||
                ((int) $errors["warning_count"] === 0 &&
                    (int) $errors["error_count"] === 0));
        if ($valid && $date >= $today) {
            return $date->format("Y-m-d");
        }
    }
    return null;
}

function neworderValidateInput(
    array $input,
    array $service,
    bool $termsRequired,
    int $minimumDripfeedInterval = 1,
): array {
    $errors = [];
    $package = (int) $service["service_package"];
    $minimum = (int) $service["service_min"];
    $maximum = (int) $service["service_max"];
    $step = (int) ($service["qty_increment"] ?? 0);
    $quantity = neworderEffectiveQuantity($input, $service);

    $add = static function (
        string $code,
        string $field,
        array $params = [],
    ) use (&$errors): void {
        $errors[] = ["code" => $code, "field" => $field, "params" => $params];
    };

    if ($termsRequired && !$input["terms_accepted"]) {
        $add("terms_required", "neworder_check");
    }

    if (in_array($package, [1, 2, 3, 4], true) && $input["link"] === "") {
        $add("link_required", "link");
    }

    if (
        in_array($package, [1, 2, 3, 4], true) &&
        strlen($input["link"]) > 700
    ) {
        $add("link_too_long", "link", ["max" => 700]);
    }

    if (in_array($package, [3, 4], true) && $input["comments"] === "") {
        $add("comments_required", "comments");
    }

    if (in_array($package, [1, 3, 4], true)) {
        $quantityField = in_array($package, [3, 4], true)
            ? "comments"
            : "quantity";
        if ($quantity <= 0) {
            $add("quantity_positive", $quantityField);
        } elseif ($quantity < $minimum) {
            $add("quantity_min", $quantityField, ["min" => $minimum]);
        } elseif ($quantity > $maximum) {
            $add("quantity_max", $quantityField, ["max" => $maximum]);
        } elseif ($step > 0 && $package === 1 && $quantity % $step !== 0) {
            $add("quantity_increment", $quantityField, [
                "step" => $step,
                "first" => neworderFirstValidQuantity($minimum, $step),
            ]);
        }
    }

    if ($input["dripfeed"]) {
        if ($package !== 1 || (int) ($service["service_dripfeed"] ?? 1) !== 2) {
            $add("dripfeed_not_supported", "drip-feed");
        }
        if ($input["runs"] === null || $input["runs"] < 1) {
            $add("runs_positive", "runs");
        }
        $minimumDripfeedInterval = max(1, $minimumDripfeedInterval);
        if (
            $input["interval"] === null ||
            $input["interval"] < $minimumDripfeedInterval
        ) {
            $add("interval_minimum", "interval", [
                "min" => $minimumDripfeedInterval,
            ]);
        }
        if ($input["runs"] !== null && $input["runs"] > 1000) {
            $add("runs_too_large", "runs", ["max" => 1000]);
        }
        if ($input["interval"] !== null && $input["interval"] > 44640) {
            $add("interval_too_large", "interval", ["max" => 44640]);
        }
    }

    if ($package >= 11 && $package <= 19) {
        if (
            !in_array(
                $input["delay"],
                [0, 300, 600, 900, 1800, 3600, 5400],
                true,
            )
        ) {
            $add("delay_invalid", "delay");
        }
        if ($input["username"] === "") {
            $add("username_required", "username");
        } elseif (
            // Subscriptions scrape an account, so anything that is not a plain handle
            // (post/reel links, other URLs, spaces) is rejected.
            preg_match('/^[\p{L}\p{N}._-]{1,100}$/u', (string) $input["username"]) !== 1
        ) {
            $add("username_invalid", "username");
        }
        if ($input["min"] === null || $input["max"] === null) {
            $add("subscription_range_required", "min");
        } elseif ($input["min"] > $input["max"]) {
            $add("subscription_range_order", "min");
        } elseif ($input["min"] < $minimum) {
            $add("quantity_min", "min", ["min" => $minimum]);
        } elseif ($input["max"] > $maximum) {
            $add("quantity_max", "max", ["max" => $maximum]);
        }

        $isReselling =
            ($service["api_servicetype"] ?? "") === "Subscription reselling";
        if ($isReselling) {
            if ($input["old_posts"] === null || $input["old_posts"] < 1) {
                $add("old_posts_positive", "old_posts");
            }
            if (($input["posts"] ?? 0) !== 0) {
                $add("reselling_posts_unsupported", "posts");
            }
        } else {
            if ($input["posts"] === null || $input["old_posts"] === null) {
                $add("subscription_posts_required", "posts");
            } elseif ($input["posts"] === 0 && $input["old_posts"] === 0) {
                $add("subscription_posts_zero", "posts");
            } elseif ($input["posts"] < 0 || $input["old_posts"] < 0) {
                $add("subscription_posts_negative", "posts");
            }
        }
    }

    if (
        $input["expiry_raw"] !== "" &&
        neworderParseExpiry($input["expiry_raw"]) === null
    ) {
        $add("expiry_invalid", "expiry");
    }

    if (!preg_match("/\A[a-f0-9]{64}\z/", $input["request_key"])) {
        $add("request_key_invalid", "order_request_key");
    }

    return $errors;
}

/** @param PDO|LoggedPDO $conn */
function neworderFetchVisibleService(
    $conn,
    int $clientId,
    int $serviceId,
): ?array {
    $stmt = $conn->prepare(
        "SELECT DISTINCT s.*,
                c.category_type,
                COALESCE(cp.service_price, s.service_price) AS effective_price
         FROM services s
         INNER JOIN categories c
            ON c.category_id = s.category_id
           AND c.category_type = 2
         LEFT JOIN clients_service cs
            ON cs.service_id = s.service_id
           AND cs.client_id = :service_client_id
         LEFT JOIN clients_category cc
            ON cc.category_id = c.category_id
           AND cc.client_id = :category_client_id
         LEFT JOIN clients_price cp
            ON cp.service_id = s.service_id
           AND cp.client_id = :price_client_id
         WHERE s.service_id = :service_id
           AND s.service_type = 2
           AND (s.service_secret = 2 OR cs.client_id IS NOT NULL)
           AND (c.category_secret = 2 OR cc.client_id IS NOT NULL)
         LIMIT 1",
    );
    $stmt->execute([
        "service_client_id" => $clientId,
        "category_client_id" => $clientId,
        "price_client_id" => $clientId,
        "service_id" => $serviceId,
    ]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);
    return $service ?: null;
}

/** @param PDO|LoggedPDO $conn */
function neworderFetchVisibleServices(
    $conn,
    int $clientId,
    ?int $categoryId = null,
): array {
    // Simple static cache to avoid repeated DB queries within same request
    static $cache = [];
    $cacheKey = $clientId . ":" . ($categoryId === null ? "all" : $categoryId);
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }
    $categoryClause =
        $categoryId === null ? "" : " AND s.category_id = :category_id";

    $stmt = $conn->prepare(
        "SELECT DISTINCT
            s.service_id, s.category_id, s.service_name, s.service_type,
            s.service_price, s.service_min, s.service_max, s.service_package,
            s.service_line, s.service_secret, s.service_dripfeed,
            s.service_description, s.refill_type, s.cancel_type,
            s.want_username, s.service_api, s.api_servicetype, s.overflow_pct,
            s.qty_increment, s.name_lang, s.description_lang, s.service_speed,
            c.category_name, c.category_icon, c.category_line,
            COALESCE(cp.service_price, s.service_price) AS effective_price
         FROM services s
         INNER JOIN categories c
            ON c.category_id = s.category_id
           AND c.category_type = 2
         LEFT JOIN clients_service cs
            ON cs.service_id = s.service_id
           AND cs.client_id = :service_client_id
         LEFT JOIN clients_category cc
            ON cc.category_id = c.category_id
           AND cc.client_id = :category_client_id
         LEFT JOIN clients_price cp
            ON cp.service_id = s.service_id
           AND cp.client_id = :price_client_id
         WHERE s.service_type = 2
           AND (s.service_secret = 2 OR cs.client_id IS NOT NULL)
           AND (c.category_secret = 2 OR cc.client_id IS NOT NULL)" .
            $categoryClause .
            "
         ORDER BY c.category_line ASC, s.service_line ASC",
    );
    $params = [
        "service_client_id" => $clientId,
        "category_client_id" => $clientId,
        "price_client_id" => $clientId,
    ];
    if ($categoryId !== null) {
        $params["category_id"] = $categoryId;
    }
    $stmt->execute($params);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $cache[$cacheKey] = $result;
    return $result;
}

function neworderErrorMessage(array $error, array $language): string
{
    $params = $error["params"] ?? [];
    return match ($error["code"]) {
        "username_invalid" => $language["error.neworder.username"] ??
            "Incorrect username",
        "terms_required" => $language["error.neworder.check"] ??
            "Accept the terms to continue.",
        "link_required",
        "comments_required",
        "username_required",
        "subscription_range_required",
        "subscription_posts_required"
            => $language["error.neworder.empty"] ??
            "Complete all required fields.",
        "quantity_positive" => "Quantity must be a positive whole number.",
        "quantity_min" => str_replace(
            "{min}",
            (string) ($params["min"] ?? 0),
            $language["error.neworder.min"] ?? "Minimum quantity is {min}.",
        ),
        "quantity_max" => str_replace(
            "{max}",
            (string) ($params["max"] ?? 0),
            $language["error.neworder.max"] ?? "Maximum quantity is {max}.",
        ),
        "quantity_increment"
            => "Quantity must be a multiple of {$params["step"]}; the first valid quantity is {$params["first"]}.",
        "dripfeed_not_supported"
            => "The selected service does not support drip-feed.",
        "link_too_long" => "Link must be at most " .
            (string) ($params["max"] ?? 700) .
            " characters.",
        "delay_invalid" => "Choose one of the listed order delay values.",
        "runs_too_large" => "Drip-feed runs cannot exceed " .
            (string) ($params["max"] ?? 1000) .
            ".",
        "interval_too_large" => "Drip-feed interval cannot exceed " .
            (string) ($params["max"] ?? 44640) .
            " minutes.",
        "runs_positive" => "Drip-feed runs must be at least 1.",
        "interval_minimum" => "Drip-feed interval must be at least " .
            (string)($params["min"] ?? 1) .
            " minute(s).",
        "subscription_range_order" => $language[
            "error.neworder.min.largest.max"
        ] ?? "Minimum cannot exceed maximum.",
        "old_posts_positive"
            => "Old Posts must be at least 1 for Subscription reselling.",
        "reselling_posts_unsupported"
            => "Subscription reselling does not support New Posts.",
        "subscription_posts_zero"
            => "New Posts and Old Posts cannot both be 0.",
        "subscription_posts_negative"
            => "New Posts and Old Posts cannot be negative.",
        "expiry_invalid"
            => "Expiry must be today or later in DD/MM/YYYY format.",
        "request_key_invalid"
            => "The order form expired. Reload the page and try again.",
        default => $language["error.neworder.fail"] ??
            "Order validation failed.",
    };
}
