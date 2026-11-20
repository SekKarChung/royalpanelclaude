<?php
// services.php controller file
header("Content-Type: text/html; charset=utf-8");

if (!function_exists('debug_subscription_log')) {
    function debug_subscription_log($message, $data = []) {
        // Request payloads and subscription parameters can contain private data.
        Logger::debug('Subscription operation', ['event' => $message], 'app');
    }
}

// At the very top of your file
ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', '0'); // log, never display
ini_set('log_errors', 1);

// Add global error handler for fatal errors (log details privately, show generic message)
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) {
        error_log("[FATAL ERROR] " . $error['message'] . " in " . $error['file'] . ":" . $error['line']);
        echo "<h1>An unexpected error occurred</h1>";
        echo "<p>Please check the PHP error log for details.</p>";
    }
});

// Optional but recommended: use output buffering
ob_start();

$titleAdmin = "Services";

// Only these POST keys may become local variables in the legacy form handlers.
if (!defined('SERVICES_FORM_FIELDS')) {
    define('SERVICES_FORM_FIELDS', [
        'category', 'package', 'min', 'max', 'mode', 'provider', 'service',
        'secret', 'want_username', 'price', 'dripfeed', 'speed',
        'cancel_type', 'refill_type', 'refill_time',
        'autopost', 'autotime', 'limited_min', 'limited_price',
    ]);
}

// Force PDO to throw exceptions so we see the real DB error
try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Throwable $e) {
    error_log("[BOOT] Failed to set ERRMODE_EXCEPTION: ".$e->getMessage());
}

//

// Check user access
if ($user["access"]["services"] != 1) {
    header("Location:" . site_url("admin"));
    exit();
}

// Initialize CSRF token
if (empty($_SESSION["csrf_token"])):
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
endif;
$csrf_token = $_SESSION["csrf_token"];

// Initialize safe defaults
$success     = 0;
$error       = 0;
$successText = '';
$errorText   = '';

// CSRF validation helper
$csrf_ok = function () use ($csrf_token): bool {
    $submitted = (string) ($_POST["csrf_token"] ?? "");
    return $submitted !== "" && hash_equals($csrf_token, $submitted);
};

// Routing must be resolved before checking mutation routes.  Keeping this
// here prevents state-changing endpoints from falling through as GET requests.
$action = null;
if (!route(2)) {
    $page = 1;
} elseif (is_numeric(route(2))) {
    $page = route(2);
} else {
    $action = str_replace('_', '-', route(2));
}

// Purely-mutation route names (no GET form display; POST + CSRF required centrally)
$mutationRoutes = [
    "sort-services", "service-active", "service-deactive", "del-price",
    "category-active", "category-deactive", "multi-action", "duplicate",
    "delete", "del-cate", "upload-category-icon", "get-service-add", "get-services-add",
    "edit-description", "edit-subscription", "bulk-edit-rates-data", "provider-capabilities"
];

// Enforce POST + CSRF for purely-mutation routes BEFORE any action logic runs
if (isset($action) && in_array($action, $mutationRoutes, true)):
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"):
        header("Location:" . site_url("admin/services"));
        exit();
    endif;
    if (!$csrf_ok()):
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'):
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Security token invalid or expired. Please reload and try again.']);
            exit();
        endif;
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Security token invalid or expired. Please reload and try again.";
        header("Location:" . site_url("admin/services"));
        exit();
    endif;
endif;

// Helper to enforce CSRF inside modal form handlers (where GET serves form, POST processes)
$require_csrf = function () use ($csrf_ok) {
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"):
        return false;
    endif;
    if (!$csrf_ok()):
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(["t" => "error", "m" => "Security token invalid or expired. Please reload and try again.", "s" => "error"]);
        exit();
    endif;
    return true;
};

// Load session data if available
if (isset($_SESSION["client"]) && isset($_SESSION["client"]["data"]) && $_SESSION["client"]["data"]) {
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
        $$key = $value;
    }
    unset($_SESSION["client"]);
}

/**
 * Execute a prepared statement and log full error details (with parameters) if it fails.
 */
function pdo_exec_debug(PDOStatement $stmt, array $params, string $where): bool {
    try {
        $ok = $stmt->execute($params);
        if (!$ok) {
            $err = $stmt->errorInfo();
            error_log("[PDO FAIL][$where] SQLSTATE={$err[0]} CODE={$err[1]} MSG={$err[2]} PARAMS=" . json_encode($params, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        }
        return $ok;
    } catch (Throwable $e) {
        error_log("[PDO EXCEPTION][$where] ".$e->getMessage()." PARAMS=" . json_encode($params, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        throw $e; // bubble up to your outer try/catch
    }
}

/**
 * Build one consistent currency context for the services table and its AJAX
 * row refreshes. Admin service prices always use the canonical base currency
 * selected in Settings; client display-currency preferences never apply here.
 */
if (!function_exists('adminServiceCurrencyContext')) {
    function adminServiceCurrencyContext($conn, array $settings): array
    {
        $rows = $conn->query(
            "SELECT id, name, symbol, value, inverse_value, status, `default`
             FROM currency
             WHERE nouse='2' AND value>0 AND inverse_value>0
             ORDER BY sort_order ASC, name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        $base = null;
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) $row['name']));
            if (!preg_match('/^[A-Z]{3}$/', $code)) {
                continue;
            }
            $entry = [
                'id' => (int) $row['id'],
                'name' => $code,
                'symbol' => (string) $row['symbol'],
                'default' => (int) $row['default'] === 1,
                'status' => (int) $row['status'],
                'rate' => (float) $row['value'],
                'inverse' => (float) $row['inverse_value'],
            ];
            $map[$code] = $entry;
            if ($entry['default']) {
                $base = $entry;
            }
        }

        if (!$base) {
            $baseId = (int) ($settings['site_currency'] ?? 0);
            foreach ($map as $entry) {
                if ($entry['id'] === $baseId) {
                    $base = $entry;
                    break;
                }
            }
        }
        if (!$base) {
            $base = [
                'id' => 0,
                'name' => 'USD',
                'symbol' => (string) ($settings['site_symbol'] ?? '$'),
                'default' => true,
                'status' => 1,
                'rate' => 1.0,
                'inverse' => 1.0,
            ];
        }

        return [
            'currencies' => $rows,
            'currencyMap' => $map,
            'defaultCurrency' => $base,
            'serviceDisplayCurrency' => $base,
        ];
    }
}

/**
 * Look up one service on a provider using the 180 s catalogue cache. Never throws.
 * 'rate' is in the PROVIDER's currency; 'currency' is its code ('' if unknown).
 */
if (!function_exists('svcFetchProviderServiceInfo')) {
    function svcFetchProviderServiceInfo(array $api, string $serviceId): array
    {
        $out = ['found' => false, 'detail' => '', 'rate' => null, 'currency' => '',
                'min' => 0.0, 'max' => 0.0, 'refill' => false, 'cancel' => false];
        try {
            require_once __DIR__ . '/../../lib/provider_api_cache.php';
            $smmapi = new SMMApi();
            $index = providerServicesIndex(providerApiCachedAction($smmapi, $api, 'services', 180));
            $svc = $index[trim($serviceId)] ?? null;
            if (!$svc) {
                return $out;
            }
            $currency = '';
            try {
                $balance = providerApiCachedAction($smmapi, $api, 'balance', 180);
                if (is_object($balance) && isset($balance->currency)) {
                    $currency = strtoupper(trim((string) $balance->currency));
                }
            } catch (Throwable $e) {
                // balance is optional
            }
            $falsy = static function ($v): bool {
                return $v === false || $v === 0 || $v === '0' || $v === 'false' || $v === null;
            };
            $out['found']    = true;
            $out['rate']     = is_numeric($svc->rate ?? null) ? (float) $svc->rate : null;
            $out['currency'] = $currency;
            $out['min']      = (float) ($svc->min ?? 0);
            $out['max']      = (float) ($svc->max ?? 0);
            $out['refill']   = !$falsy($svc->refill ?? false);
            $out['cancel']   = !$falsy($svc->cancel ?? false);
            $out['detail']   = json_encode([
                'min' => $svc->min ?? 0, 'max' => $svc->max ?? 0,
                'rate' => $svc->rate ?? 0, 'currency' => $currency,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            error_log('[services] provider lookup failed: ' . $e->getMessage());
        }
        return $out;
    }
}

/** Convert a provider-currency amount into the site base currency. */
if (!function_exists('svcConvertProviderRate')) {
    function svcConvertProviderRate(float $rate, string $providerCurrency, array $currencyMap, array $defaultCurrency): float
    {
        $code = strtoupper(trim($providerCurrency));
        if ($code === '' || $code === strtoupper((string) ($defaultCurrency['name'] ?? '')) || !isset($currencyMap[$code])) {
            return $rate;
        }
        $inverse = (float) $currencyMap[$code]['inverse'];
        return $inverse > 0 ? $rate * $inverse : $rate;
    }
}

/** price = base + fixed + base * percent / 100, rounded to store precision, never below one unit of it. */
if (!function_exists('svcComputeAutoPrice')) {
    function svcComputeAutoPrice(float $baseSitePrice, float $fixed, float $percent): float
    {
        $precision = settingPrecision('rate_rounding_precision', 4, 4);
        $price = $baseSitePrice + $fixed + ($baseSitePrice * $percent / 100.0);
        $floor = $precision > 0 ? 1 / (10 ** $precision) : 1.0;
        return max($floor, round($price, $precision));
    }
}

if (!function_exists('svcCategoryExists')) {
    function svcCategoryExists($conn, $id): bool
    {
        $s = $conn->prepare("SELECT 1 FROM categories WHERE category_id = :id LIMIT 1");
        $s->execute(['id' => (int) $id]);
        return (bool) $s->fetchColumn();
    }
}
if (!function_exists('svcProviderExists')) {
    function svcProviderExists($conn, $id): bool
    {
        $s = $conn->prepare("SELECT 1 FROM service_api WHERE id = :id LIMIT 1");
        $s->execute(['id' => (int) $id]);
        return (bool) $s->fetchColumn();
    }
}

/** service_line = 1..n for the given ids in order. Caller owns the transaction. */
if (!function_exists('svcRenumber')) {
    function svcRenumber($conn, array $orderedServiceIds): void
    {
        $upd = $conn->prepare("UPDATE services SET service_line = :l WHERE service_id = :id");
        $n = 1;
        foreach ($orderedServiceIds as $sid) {
            $upd->execute(['l' => $n, 'id' => (int) $sid]);
            $n++;
        }
    }
}

/** Close gaps / repair negative lines of one category. Caller owns the transaction. */
if (!function_exists('svcReindexCategory')) {
    function svcReindexCategory($conn, int $categoryId): void
    {
        $s = $conn->prepare("SELECT service_id FROM services WHERE category_id = :c ORDER BY service_line ASC, service_id ASC");
        $s->execute(['c' => $categoryId]);
        svcRenumber($conn, $s->fetchAll(PDO::FETCH_COLUMN));
    }
}

// =====================================================
// SORT SERVICES ACTION BLOCK (Handled immediately)
// =====================================================
if (isset($action) && $action == "sort-services") {
    header('Content-Type: application/json; charset=utf-8');

    $sort       = $_POST['sort'] ?? 'rate-asc';
    $categoryId = (int)($_POST['category'] ?? 0);

    if ($categoryId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid category']);
        exit();
    }

    if (!in_array($sort, ['rate-asc', 'rate-desc'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid sort option']);
        exit();
    }
    $order = ($sort === "rate-asc") ? "ASC" : "DESC";

    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :category ORDER BY service_price $order, service_id ASC");
        $stmt->execute(['category' => $categoryId]);
        svcRenumber($conn, $stmt->fetchAll(PDO::FETCH_COLUMN));

        $conn->commit();

        // Fetch sorted services with full details for UI update
        $stmt = $conn->prepare("SELECT services.*, categories.category_name, service_api.api_name FROM services LEFT JOIN categories ON categories.category_id = services.category_id LEFT JOIN service_api ON service_api.id = services.service_api WHERE services.category_id = :cat ORDER BY services.service_line ASC");
        $stmt->execute(['cat' => $categoryId]);
        $services = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($services)) {
            $currencyContext = adminServiceCurrencyContext($conn, $settings);
            $currencies = $currencyContext['currencies'];
            $currencyMap = $currencyContext['currencyMap'];
            $defaultCurrency = $currencyContext['defaultCurrency'];
            $serviceDisplayCurrency = $currencyContext['serviceDisplayCurrency'];

            $c = "{C}";
            $category = $services[0]['category_name'];

            ob_start();
            foreach ($services as $service) {
                if (file_exists('core/temp/admin/service_row.php')) {
                    include 'core/temp/admin/service_row.php';
                } elseif (file_exists('../temp/admin/service_row.php')) {
                    include '../temp/admin/service_row.php';
                }
            }
            $html = ob_get_clean();

            echo json_encode(['success' => true, 'message' => 'Services sorted successfully.', 'html' => $html, 'category_id' => $categoryId]);
        } else {
             echo json_encode(['success' => true, 'message' => 'Services sorted (no services found to render).']);
        }

    } catch (Exception $e) {
        try { if ($conn->inTransaction()) { $conn->rollBack(); } } catch (Throwable $er2) {}
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
}

if (empty($action)):

    // --- FILTER ---
    $service_type = $_GET['service_type'] ?? 'all';
    $provider_filter = $_GET['provider'] ?? 'all';
    $status_filter = $_GET['status'] ?? 'all';
    $service_name_filter = $_GET['service_name'] ?? 'all';

    // Define platforms early
    $platforms = [
        'TikTok', 'Instagram', 'Facebook', 'Telegram', 'Youtube', 'Twitter',
        'Threads', 'Shopee', 'Linkedin', 'Backlink', 'Spotify', 'SoundCloud',
        'Pinterest', 'Discord', 'Twitch', 'Google'
    ];

    // --- QUERY MODIFICATION ---
    $where_extra = '';
    $where_params = [];

    // Service Type Filter
    if ($service_type === 'subs') {
        $where_extra .= ' AND services.service_package BETWEEN 11 AND 19';
    } elseif ($service_type !== 'all' && in_array($service_type, ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'], true)) {
        $where_extra .= ' AND services.service_package = :service_package';
        $where_params[':service_package'] = $service_type;
    }

    // Provider Filter
    if ($provider_filter !== 'all') {
        if ($provider_filter === 'manual') {
            $where_extra .= ' AND services.service_api = 0';
        } elseif (is_numeric($provider_filter)) {
            $where_extra .= ' AND services.service_api = :service_api';
            $where_params[':service_api'] = (int)$provider_filter;
        }
    }

    // Status Filter
    if ($status_filter !== 'all' && in_array($status_filter, ['1', '2'])) {
        $where_extra .= ' AND services.service_type = :service_type_status';
        $where_params[':service_type_status'] = $status_filter;
    }

    if ($service_name_filter !== 'all') {
        if ($service_name_filter === 'Other') {
            $notLikeClauses = [];
            foreach ($platforms as $i => $platform) {
                $notLikeClauses[] = "services.service_name NOT LIKE :other_platform_{$i}";
                $where_params[":other_platform_{$i}"] = '%' . $platform . '%';
            }
            $where_extra .= ' AND (' . implode(' AND ', $notLikeClauses) . ')';
        } elseif (in_array($service_name_filter, $platforms, true)) {
            $where_extra .= ' AND services.service_name LIKE :service_name';
            $where_params[':service_name'] = '%' . $service_name_filter . '%';
        }
    }

    // --- Get Counts for Filters ---
    $totalServices = $conn->query("SELECT COUNT(*) FROM services")->fetchColumn();

    $serviceTypeCounts = $conn->query("SELECT service_package, COUNT(*) as count FROM services GROUP BY service_package")->fetchAll(PDO::FETCH_KEY_PAIR);
    $serviceTypeCounts['subs'] = 0;
    foreach ($serviceTypeCounts as $pkg => $cnt) {
        if (is_numeric($pkg) && (int) $pkg >= 11 && (int) $pkg <= 19) {
            $serviceTypeCounts['subs'] += (int) $cnt;
        }
    }

    $providerCountsResult = $conn->query("SELECT s.service_api, sa.api_name, COUNT(*) as count
                                           FROM services s
                                           LEFT JOIN service_api sa ON s.service_api = sa.id
                                           GROUP BY s.service_api, sa.api_name")
                                ->fetchAll(PDO::FETCH_ASSOC);

    $providerCounts = ['manual' => 0];
    foreach ($providerCountsResult as $row) {
        if ($row['service_api'] == 0) {
            $providerCounts['manual'] = $row['count'];
        } else {
            $providerCounts[$row['service_api']] = $row['count'];
        }
    }

    $statusCounts = $conn->query("SELECT service_type, COUNT(*) as count FROM services GROUP BY service_type")->fetchAll(PDO::FETCH_KEY_PAIR);

    // --- Service Name Filter Counts (single query) ---
    $selectParts = [];
    $countParams = [];
    $anyParts = [];
    foreach ($platforms as $i => $platform) {
        $selectParts[] = "COALESCE(SUM(service_name LIKE :cp{$i}), 0) AS p{$i}";
        $countParams[":cp{$i}"] = '%' . $platform . '%';
        $anyParts[] = "service_name LIKE :cq{$i}";
        $countParams[":cq{$i}"] = '%' . $platform . '%';
    }
    $selectParts[] = "COALESCE(SUM(NOT (" . implode(' OR ', $anyParts) . ")), 0) AS other_count";
    $countStmt = $conn->prepare("SELECT " . implode(', ', $selectParts) . " FROM services");
    $countStmt->execute($countParams);
    $platformCountRow = $countStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $platformCounts = [];
    foreach ($platforms as $i => $platform) {
        $platformCounts[$platform] = (int) ($platformCountRow["p{$i}"] ?? 0);
    }
    $platformCounts['Other'] = (int) ($platformCountRow['other_count'] ?? 0);


    $providers = $conn->query("SELECT id, api_name FROM service_api ORDER BY api_name ASC")->fetchAll(PDO::FETCH_ASSOC);


    $services_query = "SELECT * FROM services
                       RIGHT JOIN categories ON categories.category_id = services.category_id
                       LEFT JOIN service_api ON service_api.id = services.service_api
                       WHERE 1=1 {$where_extra}
                       ORDER BY categories.category_line, categories.category_id, services.service_line, services.service_id";

    $services = $conn->prepare($services_query);
    $services->execute($where_params);
    $services = $services->fetchAll(PDO::FETCH_ASSOC);
    $serviceList = [];
    foreach ($services as $svcRow) {
        $serviceList[(int) $svcRow['category_id']][] = $svcRow;
    }

    $currencyContext = adminServiceCurrencyContext($conn, $settings);
    $currencies = $currencyContext['currencies'];
    $currencyMap = $currencyContext['currencyMap'];
    $defaultCurrency = $currencyContext['defaultCurrency'];
    $serviceDisplayCurrency = $currencyContext['serviceDisplayCurrency'];

    require admin_view('services');

elseif ($action == "new-service"):
    if ($_POST):
        $require_csrf();
        $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
        $language->execute(array("default" => 1));
        $language = $language->fetch(PDO::FETCH_ASSOC);
        extract(array_merge(array_fill_keys(SERVICES_FORM_FIELDS, null), array_intersect_key($_POST, array_flip(SERVICES_FORM_FIELDS))), EXTR_OVERWRITE);

        $cat = intval(isset($_POST["category"]) ? $_POST["category"] : 0);

        if (!$cat) $cat = $category;
        $name = mb_convert_encoding($_POST["name"][$language["language_code"]], "UTF-8", "UTF-8");
        $multiName = json_encode($_POST["name"]);
        // Pricing/auto fields and increments (keep parity with edit-service)
        $fix_amount_increment = $_POST["fix_amount_increment"] ?? "0";
        $percentage_increment = $_POST["percentage_increment"] ?? 0;
        $fix_amount_increment = number_format((float)$fix_amount_increment, 4, '.', '');
        $fix_amount_increment = rtrim(rtrim($fix_amount_increment, '0'), '.');
        if ($fix_amount_increment === '') $fix_amount_increment = "0";
        $percentage_increment = intval($percentage_increment);

        $auto_min   = isset($_POST["auto_min"]) ? 1 : 0;
        $auto_max   = isset($_POST["auto_max"]) ? 1 : 0;
        $auto_price = isset($_POST["auto_price"]) ? 1 : 0;
        $sync_rate  = isset($_POST["sync_rate"]) ? (int)$_POST["sync_rate"] : 0;

        // New fields for duplicates, increment, overflow
        $deny_duplicates = !empty($_POST['deny_duplicates']) ? 1 : 0;
        $qty_increment   = isset($_POST['qty_increment']) ? (int)$_POST['qty_increment'] : 0;
        $overflow_pct    = isset($_POST['overflow_pct']) ? (float)$_POST['overflow_pct'] : 0.0;

        // price_api and calculated_price may come from JS when auto pricing is used
        $price_api = $_POST['price_api'] ?? 0;
        $calculated_price = $_POST['calculated_price'] ?? null;
        if ($package == 2): $max = $min; endif;

        if (empty($name)):
            $error = 1; $errorText = "Service name is required."; $icon = "error";
        elseif (empty($package)):
            $error = 1; $errorText = "Service type is required."; $icon = "error";
        elseif (empty($category)):
            $error = 1; $errorText = "Category is required."; $icon = "error";
        elseif (!is_numeric($min)):
            $error = 1; $errorText = "Minimum order must be a number."; $icon = "error";
        elseif ($package != 2 && !is_numeric($max)):
            $error = 1; $errorText = "Maximum order must be a number."; $icon = "error";
        elseif ($min > $max):
            $error = 1; $errorText = "Minimum order cannot exceed maximum order."; $icon = "error";
        elseif ($mode != 1 && empty($provider)):
            $error = 1; $errorText = "Provider is required."; $icon = "error";
        elseif ($mode != 1 && empty($service)):
            $error = 1; $errorText = "Provider service is required."; $icon = "error";
        elseif (empty($secret)):
            $error = 1; $errorText = "Visibility is required."; $icon = "error";
        elseif (empty($want_username)):
            $error = 1; $errorText = "Order link type is required."; $icon = "error";
        elseif (!is_numeric($price) || (float) $price <= 0):
            $error = 1; $errorText = "Product price must be greater than zero"; $icon = "error";
        elseif ((float) $price > 1000000):
            $error = 1; $errorText = "Product price is unrealistically high (maximum 1,000,000)."; $icon = "error";
        elseif ((float) $min > (float) $max):
            $error = 1; $errorText = "Minimum order quantity cannot exceed the maximum."; $icon = "error";
        elseif (!svcCategoryExists($conn, $cat)):
            $error = 1; $errorText = "Selected category does not exist."; $icon = "error";
        elseif ($mode != 1 && !svcProviderExists($conn, $provider)):
            $error = 1; $errorText = "Selected provider does not exist."; $icon = "error";
        else:
            $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
            $api->execute(array("id" => $provider));
            $api = $api->fetch(PDO::FETCH_ASSOC);
            $detail = "";
            $providerRate = null;
            $providerCurrencyCode = '';
            if ($mode == 2 && $api && (int) $api["api_type"] === 1):
                $info = svcFetchProviderServiceInfo($api, (string) $service);
                if ($info['found']) {
                    $detail = $info['detail'];
                    $providerRate = $info['rate'];
                    $providerCurrencyCode = $info['currency'];
                    if (!$info['refill'] && ($_POST['refill_type'] ?? '1') === '2') { $_POST['refill_type'] = '1'; $refill_type = '1'; }
                    if (!$info['cancel'] && ($_POST['cancel_type'] ?? '1') === '2') { $_POST['cancel_type'] = '1'; $cancel_type = '1'; }
                }
            endif;
            if ($mode == 1): $provider = 0; $service = 0; endif;

            // Server-side auto price (same formula as the modal JS and edit-service)
            if ($auto_price && $providerRate !== null):
                $ctx = adminServiceCurrencyContext($conn, $settings);
                $basePrice = svcConvertProviderRate((float) $providerRate, $providerCurrencyCode, $ctx['currencyMap'], $ctx['defaultCurrency']);
                if ($basePrice > 0) {
                    $price = svcComputeAutoPrice($basePrice, (float) $fix_amount_increment, (float) $percentage_increment);
                }
            endif;
            $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
            $rowStmt->execute(["cat" => $cat]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            $conn->beginTransaction();
            // Read plain-text description from POST for the default language (multi-lang compatible)
            $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
            $language->execute(["default" => 1]);
            $language = $language->fetch(PDO::FETCH_ASSOC);

            $desc = '';
            if (!empty($_POST['description']) && is_array($_POST['description'])) {
                $desc = $_POST['description'][$language['language_code']] ?? '';
            }

            // Keep JSON for all languages if provided, else seed with default
            $desc_lang = json_encode(
                $_POST['description'] ?? [$language['language_code'] => $desc],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            // ensure valid speed enum
            if (!isset($speed) || !in_array((string)$speed, ['1','2','3','4'], true)) {
                $speed = '1';
            }

            // ensure enums never go NULL
            $dripfeed = (isset($dripfeed) && $dripfeed==='2') ? '2' : '1';
            $want_username = (isset($want_username) && $want_username==='2') ? '2' : '1';
            $cancel_type = (isset($cancel_type) && ($cancel_type==='1' || $cancel_type==='2')) ? $cancel_type : '1';
            $refill_type = (isset($refill_type) && ($refill_type==='1' || $refill_type==='2')) ? $refill_type : '1';

            $insert = $conn->prepare("INSERT INTO services SET
                name_lang=:multiName,
                service_secret=:secret,
                service_api=:api,
                service_dripfeed=:dripfeed,
                api_service=:api_service,
                api_detail=:detail,
                category_id=:category,
                service_line=:line,
                api_servicetype=:api_type,
                service_type=:service_type,
                service_package=:package,
                service_name=:name,
                service_description=:desc,
                description_lang=:desc_lang,
                service_price=:price,
                sync_price=:sync_price,
                sync_rate=:sync_rate,
                service_min=:min,
                sync_min=:sync_min,
                service_max=:max,
                sync_max=:sync_max,
                want_username=:want_username,
                service_speed=:speed,
                cancel_type=:cancel_type,
                refill_type=:refill_type,
                refill_time=:refill_time,
                price_type=:price_type,
                price_cal=:price_cal,
                start_count=:start_count,
                instagram_private=:instagram_private,
                fix_amount_increment=:fix_amount,
                percentage_increment=:percentage,
                deny_duplicates=:deny_duplicates,
                qty_increment=:qty_increment,
                overflow_pct=:overflow_pct
            ");
            $params = array(
                "secret" => $secret,
                "multiName" => $multiName,
                "dripfeed" => $dripfeed,
                "api" => $provider,
                "api_service" => $service,
                "detail" => $detail,
                "category" => $cat,
                "line" => (isset($row["service_line"]) ? $row["service_line"] + 1 : 1),
                "api_type" => 2,
                "service_type" => 2,
                "package" => $package,
                "name" => $name,
                "desc" => $desc,
                "desc_lang" => $desc_lang,
                "price" => $price,
                "sync_price" => $auto_price,
                "sync_rate" => $sync_rate,
                "min" => $min,
                "sync_min" => $auto_min,
                "max" => $max,
                "sync_max" => $auto_max,
                "want_username" => $want_username,
                "speed" => $speed,
                "cancel_type" => $cancel_type,
                "refill_type" => $refill_type,
                "refill_time" => $refill_time,
                "price_type" => 'normal',
                "price_cal" => '',
                "start_count" => 'none',
                "instagram_private" => '2',
                "fix_amount" => $fix_amount_increment,
                "percentage" => $percentage_increment,
                "deny_duplicates" => $deny_duplicates,
                "qty_increment" => $qty_increment,
                "overflow_pct" => $overflow_pct
            );

            // Execute insert
            $insertOk = false;
            try { $insertOk = $insert->execute($params); } catch (Throwable $e) { try { if ($conn->inTransaction()) { $conn->rollBack(); } } catch (Throwable $er2) {} $insertOk = false; $error = 1; $errorText = 'Database error.'; $icon = 'error'; }

            if ($insertOk):
                $conn->commit();
                $referrer = site_url("admin/services");
                $error = 1; $errorText = "Saved successfully"; $icon = "success";
            else:
                if ($conn->inTransaction()) { $conn->rollBack(); }
                $error = 1; $errorText = "Save failed"; $icon = "error";
            endif;
        endif;
        $resp = ["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer ?? null];
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($resp);
        exit;
    endif;

elseif ($action == "edit-service"):

    $service_id = route(3);
    if (!countRow(["table" => "services", "where" => ["service_id" => $service_id]])) {
        header("Location:" . site_url("admin/services"));
        exit();
    }

    if ($_POST):
        $require_csrf();
        // Initialize response variables
        $error = 0;
        $errorText = "";
        $icon = "";
        $referrer = "";
        $detail = "";

        $stmt = $conn->prepare("SELECT * FROM languages WHERE default_language = :default");
        $stmt->execute(["default" => 1]);
        $language = $stmt->fetch(PDO::FETCH_ASSOC);

        $category      = $_POST["category"]       ?? null;
        $package       = $_POST["package"]        ?? null;
        $min           = $_POST["min"]            ?? null;
        $max           = $_POST["max"]            ?? null;
        $mode          = $_POST["mode"]           ?? null;
        $provider      = $_POST["provider"]       ?? null;
        $service       = $_POST["service"]        ?? null;
        $price         = $_POST["price"]          ?? null;
        $dripfeed      = $_POST["dripfeed"]       ?? '1';
        $want_username = $_POST["want_username"]  ?? '1';
        $speed         = $_POST["speed"]          ?? '1';
        $sync_rate     = $_POST["sync_rate"]      ?? 0;
        $cancel_type   = $_POST["cancel_type"]    ?? '1';
        $refill_type   = $_POST["refill_type"]    ?? '1';
        $refill_time   = $_POST["refill_time"]    ?? '0';
        $price_api     = $_POST["price_api"]      ?? null;
        $calculated_price = $_POST["calculated_price"] ?? null;

        $fix_amount_increment = $_POST["fix_amount_increment"] ?? "0";
        $percentage_increment = $_POST["percentage_increment"] ?? 0;

        $fix_amount_increment = number_format((float)$fix_amount_increment, 4, '.', '');
        $fix_amount_increment = rtrim(rtrim($fix_amount_increment, '0'), '.');
        if ($fix_amount_increment === '') $fix_amount_increment = "0";
        $percentage_increment = intval($percentage_increment);

        $auto_min   = isset($_POST["auto_min"]) ? 1 : 0;
        $auto_max   = isset($_POST["auto_max"]) ? 1 : 0;
        $auto_price = isset($_POST["auto_price"]) ? 1 : 0;

        // New fields for duplicates, increment, overflow
        $deny_duplicates = !empty($_POST['deny_duplicates']) ? 1 : 0;
        $qty_increment   = isset($_POST['qty_increment']) && $_POST['qty_increment'] !== '' ? (int)$_POST['qty_increment'] : 0;
        $overflow_pct    = isset($_POST['overflow_pct']) && $_POST['overflow_pct'] !== '' ? (float)$_POST['overflow_pct'] : 0.0;

        // Accept either a simple string (new modal) or the legacy array
        if (isset($_POST["name"]) && !is_array($_POST["name"])) {
            $name = mb_convert_encoding($_POST["name"], 'UTF-8', 'UTF-8');
            $multiName = json_encode([$language["language_code"] => $name], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } else {
            $name = mb_convert_encoding($_POST["name"][$language["language_code"]] ?? '', 'UTF-8', 'UTF-8');
            $multiName = json_encode($_POST["name"] ?? [$language["language_code"] => $name], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }

        if ($package == 2): $max = $min; endif;

        // Use LEFT JOIN to handle manual services (no service_api)
        $stmt = $conn->prepare("SELECT * FROM services LEFT JOIN service_api ON service_api.id = services.service_api WHERE service_id = :id");
        $stmt->execute(["id" => $service_id]);
        $serviceInfo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (empty($name)):
            $error = 1; $errorText = "Service name is required."; $icon = "error";
        elseif (empty($package)):
            $error = 1; $errorText = "Service type is required."; $icon = "error";
        elseif (empty($category)):
            $error = 1; $errorText = "Category is required."; $icon = "error";
        elseif (!is_numeric($min) || $min < 0):
            $error = 1; $errorText = "Minimum order must be a valid positive number."; $icon = "error";
        elseif ($package != 2 && (!is_numeric($max) || $max < 0)):
            $error = 1; $errorText = "Maximum order must be a valid positive number."; $icon = "error";
        elseif ($min > $max):
            $error = 1; $errorText = "Minimum order cannot exceed maximum order."; $icon = "error";
        elseif ($mode == 2 && empty($provider)):
            $error = 1; $errorText = "Provider is required for API mode."; $icon = "error";
        elseif ($mode == 2 && empty($service)):
            $error = 1; $errorText = "Provider service is required for API mode."; $icon = "error";
        elseif (!is_numeric($price) || $price <= 0):
            $error = 1; $errorText = "Price must be a valid positive number."; $icon = "error";
        else:
            $detail = "";
            $providerRate = null;
            $providerCurrencyCode = '';
            $api = false;

            if ($mode == 2) {
                $stmtApi = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
                $stmtApi->execute(["id" => $provider]);
                $api = $stmtApi->fetch(PDO::FETCH_ASSOC);
                if (!$api) {
                    $error = 1; $errorText = "Selected provider does not exist."; $icon = "error";
                } elseif ((int) $api["api_type"] === 1) {
                    $info = svcFetchProviderServiceInfo($api, (string) $service);
                    if ($info['found']) {
                        $detail = $info['detail'];
                        $providerRate = $info['rate'];
                        $providerCurrencyCode = $info['currency'];
                        if ($auto_min == 0 && (float) $min < $info['min']) {
                            $error = 1; $errorText = "Minimum value cannot be less than provider's minimum ({$info['min']})."; $icon = "error";
                        } elseif ($auto_max == 0 && (float) $max > $info['max']) {
                            $error = 1; $errorText = "Maximum value cannot exceed provider's maximum ({$info['max']})."; $icon = "error";
                        }
                        if (!$info['refill'] && $refill_type == 2) { $refill_type = 1; }
                        if (!$info['cancel'] && $cancel_type == 2) { $cancel_type = 1; }
                    }
                }
            }
            if (!svcCategoryExists($conn, $category)) {
                $error = 1; $errorText = "Selected category does not exist."; $icon = "error";
            }

            if (!$error):
                if ($mode == 1): $provider = 0; $service = 0; endif;


                if ($serviceInfo["category_id"] != $category):
                    $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
                    $rowStmt->execute(["cat" => (int)$category]);
                    $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
                    $last_category = $serviceInfo["category_id"];
                    $last_line = $serviceInfo["service_line"];
                    $line = isset($row["service_line"]) ? $row["service_line"] + 1 : 1;
                else:
                    $line = $serviceInfo["service_line"];
                    $last_category = $serviceInfo["category_id"];
                    $last_line = $serviceInfo["service_line"];
                endif;

                if ($auto_price):
                    // Same formula as the modal JS: price = base + fixed + base * percent / 100
                    $ctx = adminServiceCurrencyContext($conn, $settings);
                    if ($providerRate !== null) {
                        $basePrice = svcConvertProviderRate((float) $providerRate, $providerCurrencyCode, $ctx['currencyMap'], $ctx['defaultCurrency']);
                    } elseif (is_numeric($price_api) && (float) $price_api > 0) {
                        $basePrice = (float) $price_api; // modal already converts to site currency
                    } else {
                        $basePrice = 0.0;
                    }
                    if ($basePrice > 0) {
                        $price = svcComputeAutoPrice($basePrice, (float) $fix_amount_increment, (float) $percentage_increment);
                    }
                endif;

                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE services
                    SET api_detail = :detail,
                        name_lang = :multiName,
                        service_dripfeed = :dripfeed,
                        api_servicetype = :type,
                        service_api = :api,
                        api_service = :api_service,
                        category_id = :category,
                        service_line = :line,
                        service_package = :package,
                        service_name = :name,
                        service_price = :price,
                        service_min = :min,
                        service_secret = :secret,
                        service_max = :max,
                        want_username = :want_username,
                        service_speed = :speed,
                        sync_min = :sync_min,
                        sync_max = :sync_max,
                        sync_rate = :sync_rate,
                        sync_price = :auto_price,
                        cancel_type = :cancel_type,
                        refill_type = :refill_type,
                        refill_time = :refill_time,
                        fix_amount_increment = :fix_amount,
                        percentage_increment = :percentage,
                        deny_duplicates = :deny_duplicates,
                        qty_increment = :qty_increment,
                        overflow_pct = :overflow_pct
                    WHERE service_id = :id");

                $secret = in_array((string) ($_POST["secret"] ?? '2'), ['1', '2'], true) ? (string) $_POST["secret"] : '2';

                try {
                $updateResult = $update->execute([
                    "id"            => $service_id,
                    "multiName"     => $multiName,
                    "secret"        => $secret,
                    "type"          => 2,
                    "detail"        => $detail ?? '',
                    "dripfeed"      => $dripfeed,
                    "api"           => $provider,
                    "api_service"   => $service,
                    "category"      => $category,
                    "line"          => $line,
                    "package"       => $package,
                    "name"          => $name,
                    "price"         => $price,
                    "min"           => $min,
                    "max"           => $max,
                    "want_username" => $want_username ?? '1',
                    "speed"         => $speed ?? '1',
                    "sync_min"      => $auto_min,
                    "sync_max"      => $auto_max,
                    "sync_rate"     => $sync_rate,
                    "auto_price"    => $auto_price,
                    "cancel_type"   => $cancel_type ?? '1',
                    "refill_type"   => $refill_type ?? '1',
                    "refill_time"   => $refill_time ?? '0',
                    "fix_amount"    => $fix_amount_increment,
                    "percentage"    => $percentage_increment,
                    "deny_duplicates" => $deny_duplicates,
                    "qty_increment"   => $qty_increment,
                    "overflow_pct"    => $overflow_pct
                ]);
                } catch (Throwable $e) {
                    if ($conn->inTransaction()) { $conn->rollBack(); }
                    error_log("[services] edit-service update failed: " . $e->getMessage());
                    $updateResult = false;
                    $error = 1; $errorText = "A database error occurred."; $icon = "error";
                }

                if ($updateResult):
                    $conn->commit();

                    // Close the gap left in the previous category
                    if ($serviceInfo["category_id"] != $category):
                        try {
                            $conn->beginTransaction();
                            svcReindexCategory($conn, (int) $last_category);
                            $conn->commit();
                        } catch (Throwable $e) {
                            if ($conn->inTransaction()) { $conn->rollBack(); }
                            error_log("[services] reindex failed: " . $e->getMessage());
                        }
                    endif;

                    $error = 1;
                    $errorText = "Service updated successfully";
                    $icon = "success";
                    $referrer = site_url("admin/services");
                else:
                    if ($conn->inTransaction()) { $conn->rollBack(); }
                    $error = 1;
                    $errorText = "Update failed";
                    $icon = "error";
                endif;
            endif;
        endif;

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            "t" => $icon,
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer ?? ""
        ]);
        exit;
    endif;

elseif ($action == "edit-description"):
    $service_id = (int) route(3);
    if (!countRow(["table" => "services", "where" => ["service_id" => $service_id]])): header("Location:" . site_url("admin/services")); exit(); endif;
    if ($_POST):
        $require_csrf();
        header('Content-Type: application/json; charset=utf-8');
        $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
        $language->execute(array("default" => 1));
        $language = $language->fetch(PDO::FETCH_ASSOC);
        $descInput = $_POST["description"] ?? [];
        if (!is_array($descInput)) {
            $descInput = [$language["language_code"] => (string) $descInput];
        }
        $descInput = array_map('strval', $descInput);
        $description = $descInput[$language["language_code"]] ?? '';
        $multiDesc = json_encode($descInput, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $update = $conn->prepare("UPDATE services SET service_description=:description, description_lang=:multi WHERE service_id=:id ");
            $ok = $update->execute(array("id" => $service_id, "multi" => $multiDesc, "description" => $description));
            $errorText = $ok ? "Description saved" : "Save failed";
            $icon = $ok ? "success" : "error";
        } catch (Throwable $e) {
            error_log("[services] edit-description failed: " . $e->getMessage());
            $errorText = "A database error occurred."; $icon = "error";
        }
        echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon]);
        exit;
    endif;

elseif ($action == "new-category"):
    if ($_POST):
        $require_csrf();
        $name = $_POST["name"];
        $category_icon = $_POST["category_icon"] ?? null;
        $category_position = $_POST["category_position"] ?? "Bottom";

        if (empty($name)):
            $error = 1; $errorText = "Category name is required."; $icon = "error";
        else:
            try {
                $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
                $language->execute(array("default" => 1));
                $language = $language->fetch(PDO::FETCH_ASSOC);
                $siteLang = $language['language_code'];
                $name_lang = json_encode([$siteLang => $name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $line = 1; // Default line
                switch ($category_position) {
                    case "Top":
                        $top_row = $conn->query("SELECT category_line FROM categories ORDER BY category_line ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                        $line = $top_row ? $top_row["category_line"] - 1 : 0;
                        break;
                    case "Bottom":
                        $bottom_row = $conn->query("SELECT category_line FROM categories ORDER BY category_line DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                        $line = $bottom_row ? $bottom_row["category_line"] + 1 : 1;
                        break;
                    // You can add a case for "Other" if you want to handle it differently.
                    // For now, it will default to the bottom.
                }

                $conn->beginTransaction();

                $insert = $conn->prepare("INSERT INTO categories SET
                    category_name=:name,
                    category_icon=:category_icon,
                    name_lang=:name_lang,
                    category_line=:line,
                    category_type=:category_type,
                    category_secret=:category_secret,
                    category_position=:category_position
                ");

                $insert = $insert->execute(array(
                    "name" => $name,
                    "category_icon" => $category_icon,
                    "name_lang" => $name_lang,
                    "line" => $line,
                    "category_type" => "2",
                    "category_secret" => "2",
                    "category_position" => $category_position
                ));

                if ($insert):
                    $conn->commit();
                    unset($_SESSION["data"]);
                    $error = 1; $errorText = "Saved successfully"; $icon = "success";
                    $referrer = site_url("admin/services");
                else:
                    $conn->rollBack();
                    $error = 1; $errorText = "Save failed"; $icon = "error";
                endif;
            } catch (PDOException $e) {
                $conn->rollBack();
                // You can log the error message for debugging: error_log($e->getMessage());
                $error = 1; $errorText = "A database error occurred."; $icon = "error";
            }
        endif;
        echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer ?? null]);
        exit;
    endif;

elseif ($action == "edit-category"):
    $category_id = route(3);
    if (!countRow(["table" => "categories", "where" => ["category_id" => $category_id]])): header("Location:" . site_url("admin/services")); exit(); endif;
    $row = getRow(["table" => "categories", "where" => ["category_id" => $category_id]]);
    if ($_POST):
        $require_csrf();
        $name = $_POST["name"];
        $category_icon = $_POST["category_icon"] ?? null;

        if (empty($name)):
            $error = 1; $errorText = "Category name is required."; $icon = "error";
        else:
            $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
            $language->execute(array("default" => 1));
            $language = $language->fetch(PDO::FETCH_ASSOC);
            $siteLang = $language['language_code'];
            $name_lang = json_encode([$siteLang => $name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE categories SET
                category_name=:name,
                category_icon=:category_icon,
                name_lang=:name_lang
                WHERE category_id=:id
            ");
            $update = $update->execute(array(
                "name" => $name,
                "category_icon" => $category_icon,
                "name_lang" => $name_lang,
                "id" => $category_id
            ));
            if ($update):
                $conn->commit();
                $referrer = site_url("admin/services");
                $error = 1; $errorText = "Saved successfully"; $icon = "success";
            else:
                $conn->rollBack();
                $error = 1; $errorText = "Save failed"; $icon = "error";
            endif;
        endif;
        echo json_encode([
            "t" => $icon,
            "m" => $errorText,
            "s" => $icon,
            "r" => $referrer ?? null,
            "name" => $name,
            "icon" => $category_icon,
            "id" => $category_id
        ]);
        exit;
    endif;

elseif ($action == "new-subscription"):
    if ($_POST):
        $require_csrf();
        debug_subscription_log("[NEW-SUBSCRIPTION] Request received", $_POST);

        try {
            $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
        $language->execute(array("default" => 1));
        $language = $language->fetch(PDO::FETCH_ASSOC);
        extract(array_merge(array_fill_keys(SERVICES_FORM_FIELDS, null), array_intersect_key($_POST, array_flip(SERVICES_FORM_FIELDS))), EXTR_OVERWRITE);
        $detail = "";
        $cat = intval(isset($_POST["category"]) ? $_POST["category"] : 0);
        if (!$cat) $cat = $category;
        $name = mb_convert_encoding($_POST["name"][$language["language_code"]], "UTF-8", "UTF-8");
        $multiName = json_encode($_POST["name"]);

        if (empty($name)):
            $error = 1; $errorText = "Service name is required."; $icon = "error";
        elseif (empty($package)):
            $error = 1; $errorText = "Service type is required."; $icon = "error";
        elseif (empty($category)):
            $error = 1; $errorText = "Category is required."; $icon = "error";
        elseif (($mode ?? 2) != 1 && empty($provider)):
            $error = 1; $errorText = "Provider is required."; $icon = "error";
        elseif (($mode ?? 2) != 1 && empty($service)):
            $error = 1; $errorText = "Provider service is required."; $icon = "error";
        elseif (empty($secret)):
            $error = 1; $errorText = "Visibility is required."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && !is_numeric($price)):
            $error = 1; $errorText = "Price must be a number."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && !is_numeric($min)):
            $error = 1; $errorText = "Minimum order must be a number."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && !is_numeric($max)):
            $error = 1; $errorText = "Maximum order must be a number."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && $min > $max):
            $error = 1; $errorText = "Minimum order cannot exceed maximum order."; $icon = "error";
        elseif (($package == 14 || $package == 15 || $package == 16) && !is_numeric($autopost)):
            $error = 1; $errorText = "Post quantity is required."; $icon = "error";
        elseif (($package == 14 || $package == 15 || $package == 16) && !is_numeric($limited_min)):
            $error = 1; $errorText = "Order amount is required."; $icon = "error";
        elseif (($package == 14 || $package == 15 || $package == 16) && !is_numeric($autotime)):
            $error = 1; $errorText = "Package duration is required."; $icon = "error";
        else:
            error_log("[NEW-SUBSCRIPTION] Validation passed. Processing logic...");

            // Process auto-pricing fields
            $fix_amount_increment = $_POST["fix_amount_increment"] ?? "0";
            $percentage_increment = $_POST["percentage_increment"] ?? 0;
            $fix_amount_increment = number_format((float)$fix_amount_increment, 4, '.', '');
            $fix_amount_increment = rtrim(rtrim($fix_amount_increment, '0'), '.');
            if ($fix_amount_increment === '') $fix_amount_increment = "0";
            $percentage_increment = intval($percentage_increment);

            $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
            $api->execute(array("id" => $provider));
            $api = $api->fetch(PDO::FETCH_ASSOC);
            if ($mode == 1): $provider = 0; $service = 0; endif;
            if ($mode == 2 && $api["api_type"] == 1) {
                $smmapi = new SMMApi();
                try {
                    $services = $smmapi->action(array('key' => $api["api_key"], 'action' => 'services'), $api["api_url"]);
                    $balance = $smmapi->action(array('key' => $api["api_key"], 'action' => 'balance'), $api["api_url"]);
                } catch (Exception $e) {
                    error_log("[NEW-SUBSCRIPTION] API Error: " . $e->getMessage());
                    $services = [];
                }

                if (is_array($services) || is_object($services)) {
                    foreach ($services as $apiService) {
                        if ($service == $apiService->service) {
                            $detail = json_encode([
                                "min" => $apiService->min,
                                "max" => $apiService->max,
                                "rate" => $apiService->rate,
                                "currency" => $balance->currency ?? '',
                            ]);
                        }
                    }
                }
            } else {
                $detail = "";
            }
            if ($package == 14 || $package == 15 || $package == 16): $min = $limited_min; $max = $min; $price = $limited_price; endif;
            // right before $conn->beginTransaction();
            $desc = '';
            $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
            $language->execute(array("default" => 1));
            $language = $language->fetch(PDO::FETCH_ASSOC);
            $siteLang = $language['language_code'];
            $desc_lang = json_encode([$siteLang => $desc], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            // ensure valid speed enum
            if (!isset($speed) || !in_array((string)$speed, ['1','2','3','4'], true)) {
                $speed = '1';
            }

            // ensure enums never go NULL
            $cancel_type = (isset($cancel_type) && ($cancel_type==='1' || $cancel_type==='2')) ? $cancel_type : '1';
            $refill_type = (isset($refill_type) && ($refill_type==='1' || $refill_type==='2')) ? $refill_type : '1';

            // ensure autotime/autopost have default values for unlimited packages
            if (!isset($autotime) || $autotime === '') $autotime = 0;
            if (!isset($autopost) || $autopost === '') $autopost = 0;

            // Process advanced fields
            $deny_duplicates = isset($_POST['deny_duplicates']) && $_POST['deny_duplicates'] == '1' ? 1 : 0;
            $qty_increment = isset($_POST['qty_increment']) && is_numeric($_POST['qty_increment']) ? (int)$_POST['qty_increment'] : null;
            $overflow_pct = isset($_POST['overflow_pct']) && is_numeric($_POST['overflow_pct']) ? (float)$_POST['overflow_pct'] : null;

            $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
            $rowStmt->execute(["cat" => $cat]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);

            error_log("[NEW-SUBSCRIPTION] Preparing INSERT...");

            $conn->beginTransaction();
            $insert = $conn->prepare("INSERT INTO services SET
                name_lang=:multiName,
                service_speed=:speed,
                service_api=:api,
                api_service=:api_service,
                api_detail=:detail,
                category_id=:category,
                service_line=:line,
                api_servicetype=:api_servicetype,
                service_type=:service_type,
                service_package=:package,
                service_name=:name,
                service_description=:desc,
                description_lang=:desc_lang,
                service_price=:price,
                sync_price=:sync_price,
                sync_rate=:sync_rate,
                service_min=:min,
                sync_min=:sync_min,
                service_max=:max,
                sync_max=:sync_max,
                service_autotime=:autotime,
                service_autopost=:autopost,
                service_secret=:secret,
                price_type=:price_type,
                price_cal=:price_cal,
                start_count=:start_count,
                instagram_private=:instagram_private,
                cancel_type=:cancel_type,
                refill_type=:refill_type,
                refill_time=:refill_time,
                fix_amount_increment=:fix_amount,
                percentage_increment=:percentage,
                deny_duplicates=:deny_duplicates,
                qty_increment=:qty_increment,
                overflow_pct=:overflow_pct
            ");
            $params = array(
                "api" => $provider,
                "multiName" => $multiName,
                "speed" => $speed,
                "detail" => $detail,
                "api_service" => $service,
                "category" => $cat,
                "line" => (isset($row["service_line"]) ? $row["service_line"] + 1 : 1),
                "api_servicetype" => 2,
                "service_type" => 2,
                "package" => $package,
                "name" => $name,
                "desc" => $desc,
                "desc_lang" => $desc_lang,
                "price" => $price,
                "sync_price" => 0,
                "sync_rate" => 0,
                "min" => $min,
                "sync_min" => 1,
                "max" => $max,
                "sync_max" => 1,
                "autotime" => $autotime,
                "autopost" => $autopost,
                "secret" => $secret,
                "price_type" => 'normal',
                "price_cal" => '',
                "start_count" => 'none',
                "instagram_private" => '2',
                "cancel_type" => $cancel_type,
                "refill_type" => $refill_type,
                "refill_time" => 0,
                "fix_amount" => $fix_amount_increment,
                "percentage" => $percentage_increment,
                "deny_duplicates" => $deny_duplicates,
                "qty_increment" => $qty_increment,
                "overflow_pct" => $overflow_pct
            );

            // Use debug wrapper so any DB error logs with parameters
            debug_subscription_log("[NEW-SUBSCRIPTION] Insert Parameters", $params);
            $insertOk = pdo_exec_debug($insert, $params, 'new-subscription:insert');

            if ($insertOk):
                $conn->commit();
                error_log("[NEW-SUBSCRIPTION] Success!");
                $error = 1; $errorText = "Saved successfully"; $referrer = site_url("admin/services"); $icon = "success";
            else:
                $conn->rollBack();
                error_log("[NEW-SUBSCRIPTION] Insert Failed.");
                $error = 1; $errorText = "Save failed"; $icon = "error";
            endif;
        endif;
        echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer ?? null]);
        exit;

        } catch (Throwable $e) {
            error_log("[NEW-SUBSCRIPTION] CRITICAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
            if ($conn->inTransaction()) $conn->rollBack();
            echo json_encode(["t" => "error", "m" => "System Error: " . $e->getMessage(), "s" => "error"]);
            exit;
        }
    endif;

elseif ($action == "edit-subscription"):
    if ($_POST):
        $require_csrf();
        header('Content-Type: application/json; charset=utf-8');
        debug_subscription_log("[EDIT-SUBSCRIPTION] Request received", $_POST);
        $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
        $language->execute(array("default" => 1));
        $language = $language->fetch(PDO::FETCH_ASSOC);
        extract(array_merge(array_fill_keys(SERVICES_FORM_FIELDS, null), array_intersect_key($_POST, array_flip(SERVICES_FORM_FIELDS))), EXTR_OVERWRITE);
        $detail = "";
        $cat = intval(@$_POST["category"]);
        $name = $_POST["name"][$language["language_code"]];
        $multiName = json_encode($_POST["name"]);
        $serviceInfo = $conn->prepare("SELECT * FROM services LEFT JOIN service_api ON service_api.id = services.service_api WHERE service_id=:id ");
        $serviceInfo->execute(array("id" => route(3)));
        $serviceInfo = $serviceInfo->fetch(PDO::FETCH_ASSOC);

        if (!$serviceInfo) {
            echo json_encode(["t" => "error", "m" => "Service not found", "s" => "error"]);
            exit;
        }

        // Use the NEW package from POST, not the old one from DB
        $package = isset($package) ? (int)$package : (int)$serviceInfo["service_package"];

        if (empty($name)):
            $error = 1; $errorText = "Service name is required."; $icon = "error";
        elseif (empty($category)):
            $error = 1; $errorText = "Category is required."; $icon = "error";
        elseif (($mode ?? 2) != 1 && empty($provider)):
            $error = 1; $errorText = "Provider is required."; $icon = "error";
        elseif (($mode ?? 2) != 1 && empty($service)):
            $error = 1; $errorText = "Provider service is required."; $icon = "error";
        elseif (empty($secret)):
            $error = 1; $errorText = "Visibility is required."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && !is_numeric($price)):
            $error = 1; $errorText = "Price must be a number."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && !is_numeric($min)):
            $error = 1; $errorText = "Minimum order must be a number."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && !is_numeric($max)):
            $error = 1; $errorText = "Maximum order must be a number."; $icon = "error";
        elseif (($package == 11 || $package == 12 || $package == 13) && $min > $max):
            $error = 1; $errorText = "Minimum order cannot exceed maximum order."; $icon = "error";
        elseif (($package == 14 || $package == 15 || $package == 16) && !is_numeric($autopost)):
            $error = 1; $errorText = "Post quantity is required."; $icon = "error";
        elseif (($package == 14 || $package == 15 || $package == 16) && !is_numeric($limited_min)):
            $error = 1; $errorText = "Order amount is required."; $icon = "error";
        elseif (($package == 14 || $package == 15 || $package == 16) && !is_numeric($autotime)):
            $error = 1; $errorText = "Package duration is required."; $icon = "error";
        else:
            // Process auto-pricing fields
            $fix_amount_increment = $_POST["fix_amount_increment"] ?? "0";
            $percentage_increment = $_POST["percentage_increment"] ?? 0;
            $fix_amount_increment = number_format((float)$fix_amount_increment, 4, '.', '');
            $fix_amount_increment = rtrim(rtrim($fix_amount_increment, '0'), '.');
            if ($fix_amount_increment === '') $fix_amount_increment = "0";
            $percentage_increment = intval($percentage_increment);

            $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
            $api->execute(array("id" => $provider));
            $api = $api->fetch(PDO::FETCH_ASSOC);
            if ($mode == 1): $provider = 0; $service = 0; endif;
            if ($mode == 2 && $api["api_type"] == 1):
                $smmapi = new SMMApi();
                $services = $smmapi->action(array('key' => $api["api_key"], 'action' => 'services'), $api["api_url"]);
                $balance = $smmapi->action(array('key' => $api["api_key"], 'action' => 'balance'), $api["api_url"]);
                foreach ($services as $apiService):
                    if ($service == $apiService->service):
                        $detail = json_encode([
                            "min" => $apiService->min,
                            "max" => $apiService->max,
                            "rate" => $apiService->rate,
                            "currency" => $balance->currency ?? '',
                        ]);
                    endif;
                endforeach;
            else:
                $detail = "";
            endif;
            if ($package == 14 || $package == 15 || $package == 16): $min = $limited_min; $max = $min; $price = $limited_price; endif;

            if ($serviceInfo["category_id"] != $category):
                $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
                $rowStmt->execute(["cat" => (int)$category]);
                $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
                $last_category = $serviceInfo["category_id"];
                $last_line = $serviceInfo["service_line"];
                $line = isset($row["service_line"]) ? $row["service_line"] + 1 : 1;
            else:
                $line = $serviceInfo["service_line"];
            endif;

            // ensure enums never go NULL
            $dripfeed = (isset($dripfeed) && $dripfeed==='2') ? '2' : '1';
            $want_username = (isset($want_username) && $want_username==='2') ? '2' : '1';
            $cancel_type = (isset($cancel_type) && ($cancel_type==='1' || $cancel_type==='2')) ? $cancel_type : '1';
            $refill_type = (isset($refill_type) && ($refill_type==='1' || $refill_type==='2')) ? $refill_type : '1';

            // ensure autotime/autopost have default values for unlimited packages
            if (!isset($autotime) || $autotime === '') $autotime = 0;
            if (!isset($autopost) || $autopost === '') $autopost = 0;

            // Process advanced fields
            $deny_duplicates = isset($_POST['deny_duplicates']) && $_POST['deny_duplicates'] == '1' ? 1 : 0;
            $qty_increment = isset($_POST['qty_increment']) && is_numeric($_POST['qty_increment']) ? (int)$_POST['qty_increment'] : null;
            $overflow_pct = isset($_POST['overflow_pct']) && is_numeric($_POST['overflow_pct']) ? (float)$_POST['overflow_pct'] : null;

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE services SET
                service_speed=:speed,
                service_api=:api,
                api_servicetype=:type,
                api_service=:api_service,
                api_detail=:detail,
                category_id=:category,
                service_name=:name,
                service_price=:price,
                service_min=:min,
                service_max=:max,
                service_autotime=:autotime,
                service_autopost=:autopost,
                name_lang=:name_lang,
                service_secret=:secret,
                service_package=:package,
                cancel_type=:cancel_type,
                refill_type=:refill_type,
                refill_time=:refill_time,
                service_dripfeed=:dripfeed,
                want_username=:want_username,
                fix_amount_increment=:fix_amount,
                percentage_increment=:percentage,
                deny_duplicates=:deny_duplicates,
                qty_increment=:qty_increment,
                overflow_pct=:overflow_pct
                WHERE service_id=:id ");
            $params = array(
                "id" => route(3),
                "type" => 2,
                "speed" => $speed,
                "detail" => $detail,
                "api" => $provider,
                "api_service" => $service,
                "category" => $category,
                "name" => $name,
                "price" => $price,
                "min" => $min,
                "max" => $max,
                "autotime" => $autotime,
                "autopost" => $autopost,
                "name_lang" => $multiName,
                "secret" => $secret,
                "package" => $package,
                "cancel_type" => $cancel_type,
                "refill_type" => $refill_type,
                "refill_time" => $refill_time,
                "dripfeed" => $dripfeed,
                "want_username" => $want_username,
                "fix_amount" => $fix_amount_increment,
                "percentage" => $percentage_increment,
                "deny_duplicates" => $deny_duplicates,
                "qty_increment" => $qty_increment,
                "overflow_pct" => $overflow_pct
            );

            // Use debug wrapper so any DB error logs with parameters
            debug_subscription_log("[EDIT-SUBSCRIPTION] Update Parameters", $params);
            $updateOk = pdo_exec_debug($update, $params, 'edit-subscription:update');
            if ($updateOk):
                $conn->commit();
                if ($serviceInfo["category_id"] != $category) {
                    $rows = $conn->prepare("SELECT * FROM services WHERE category_id=:c_id && service_line>=:line ");
                    $rows->execute(array("c_id" => $last_category, "line" => $last_line));
                    $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $row):
                        $update = $conn->prepare("UPDATE services SET service_line=:line WHERE service_id=:id ");
                        $update->execute(array("line" => $row["service_line"] - 1, "id" => $row["service_id"]));
                    endforeach;
                }
                $error = 1; $errorText = "Saved successfully"; $referrer = site_url("admin/services"); $icon = "success";
            else:
                $conn->rollBack();
                $error = 1; $errorText = "Save failed"; $icon = "error";
            endif;
        endif;
        echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer ?? null]);
        exit;
    endif;

elseif ($action == "service-active"):
    $service_id = route(3);

    // Fetch service info to check if it's an API service
    $stmt = $conn->prepare("SELECT * FROM services WHERE service_id = :id");
    $stmt->execute(['id' => $service_id]);
    $serviceInfo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$serviceInfo) {
        if (isset($_GET['ajax'])) {
             echo json_encode(['success'=>false, 'message'=>'Service not found']); exit();
        }
        header("Location:" . site_url("admin/services")); exit();
    }

    // Check if already active
    if ($serviceInfo['service_type'] == 2) {
        if(isset($_GET['ajax'])) {
             echo json_encode(['success'=>true, 'message'=>'Already active']); exit();
        }
        header("Location:" . site_url("admin/services")); exit();
    }

    // API Check
    if ($serviceInfo['service_api'] != 0) {
        $apiStmt = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
        $apiStmt->execute(['id' => $serviceInfo['service_api']]);
        $apiInfo = $apiStmt->fetch(PDO::FETCH_ASSOC);

        if ($apiInfo) {
             // Initialize SMMApi (assumed available)
             $smmapi = new SMMApi();

             // Fetch services from provider
             // We use a try-catch block to prevent crashing if API is down,
             // though we ideally want to warn if we can't verify.
             try {
                 $providerServices = $smmapi->action(['key' => $apiInfo['api_key'], 'action' => 'services'], $apiInfo['api_url']);

                 $found = false;
                 if (is_array($providerServices) || is_object($providerServices)) {
                     foreach ($providerServices as $pService) {
                         // Handle object (standard) or array response
                         $rid = is_object($pService) ? ($pService->service ?? null) : ($pService['service'] ?? null);
                         if ($rid == $serviceInfo['api_service']) {
                             $found = true;
                             break;
                         }
                     }
                 }

                 if (!$found) {
                     // Service not found on provider
                     if (isset($_GET['ajax'])) {
                         echo json_encode([
                             'success' => false,
                             'message' => 'This service no longer exists on the provider side. Activation blocked.',
                             'warning_modal' => true
                         ]);
                         exit();
                     }
                     $_SESSION["client"]["data"]["error"] = 1;
                     $_SESSION["client"]["data"]["errorText"] = "This service no longer exists on the provider side. Activation blocked.";
                     header("Location:" . site_url("admin/services")); exit();
                 } else {
                     // Service found, ensure api_servicetype is set to 2 (Active/OK)
                     // This clears the 'red exclamation' flag if it was set by cron
                     $conn->prepare("UPDATE services SET api_servicetype = 2 WHERE service_id = :id")->execute(['id' => $service_id]);
                 }
             } catch (Exception $e) {
                 error_log("API Check Failed in service-active: " . $e->getMessage());
                 // If API check fails (connection error), we generally allow activation
                 // or we could warn. For now, we proceed but log the error.
             }
        }
    }

    $update = $conn->prepare("UPDATE services SET service_type=:type WHERE service_id=:id ");
    $okExec = $update->execute(array("type" => 2, "id" => $service_id));

    if(isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        if ($okExec) {
             echo json_encode(['success'=>true, 'message'=>'Service activated']);
        } else {
             echo json_encode(['success'=>false, 'message'=>'Failed to activate service']);
        }
        exit();
    }

    if ($okExec):
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Saved successfully";
    else:
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Save failed";
    endif;
    header("Location:" . site_url("admin/services"));
    exit();

elseif ($action == "service-deactive"):
    $service_id = route(3);
    if (countRow(["table" => "services", "where" => ["service_id" => $service_id, "service_type" => 1]])) {
        if(isset($_GET['ajax'])) {
             echo json_encode(['success'=>true, 'message'=>'Already inactive']); exit();
        }
        header("Location:" . site_url("admin/services")); exit();
    }
    $update = $conn->prepare("UPDATE services SET service_type=:type WHERE service_id=:id ");
    $okExec = $update->execute(array("type" => 1, "id" => $service_id));

    if(isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        if ($okExec) {
             echo json_encode(['success'=>true, 'message'=>'Service deactivated']);
        } else {
             echo json_encode(['success'=>false, 'message'=>'Failed to deactivate service']);
        }
        exit();
    }

    if ($okExec):
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Saved successfully";
    else:
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Save failed";
    endif;
    header("Location:" . site_url("admin/services"));
    exit();

elseif ($action == "del-price"):
    $service_id = route(3);
    if (!countRow(["table" => "clients_price", "where" => ["service_id" => $service_id]])):
        if(isset($_GET['ajax'])) {
             echo json_encode(['success'=>false, 'message'=>'Servise ait fiyatlandırma bulunamadı.']); exit();
        }
        $_SESSION["client"]["data"]["error"] = 1; $_SESSION["client"]["data"]["errorText"] = "No custom prices found for this service."; header("Location:" . site_url("admin/services")); exit();
    endif;
    $delete = $conn->prepare("DELETE FROM clients_price  WHERE service_id=:id ");
    $okExec = $delete->execute(array("id" => $service_id));

    if(isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        if ($okExec) {
             echo json_encode(['success'=>true, 'message'=>'Discounts reset']);
        } else {
             echo json_encode(['success'=>false, 'message'=>'Failed to reset discounts']);
        }
        exit();
    }

    if ($okExec):
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Saved successfully";
    else:
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Save failed";
    endif;
    header("Location:" . site_url("admin/services"));
    exit();

elseif ($action == "category-active"):
    $category_id = route(3);
    $update = $conn->prepare("UPDATE categories SET category_type=:type WHERE category_id=:id ");
    $okExec = $update->execute(array("type" => 2, "id" => $category_id));
    if ($okExec):
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Saved successfully";
    else:
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Save failed";
    endif;

    if (isset($_REQUEST['ajax'])) {
        header('Content-Type: application/json');
        $success = $_SESSION["client"]["data"]["success"] ?? 0;
        $msg = $_SESSION["client"]["data"]["successText"] ?? $_SESSION["client"]["data"]["errorText"] ?? '';
        unset($_SESSION["client"]["data"]["success"], $_SESSION["client"]["data"]["successText"], $_SESSION["client"]["data"]["error"], $_SESSION["client"]["data"]["errorText"]);
        echo json_encode(['success' => ($success == 1), 'message' => $msg]);
        exit();
    }

    header("Location:" . site_url("admin/services"));
    exit();

elseif ($action == "category-deactive"):
    $category_id = route(3);
    $update = $conn->prepare("UPDATE categories SET category_type=:type WHERE category_id=:id ");
    $okExec = $update->execute(array("type" => 1, "id" => $category_id));
    if ($okExec):
        $_SESSION["client"]["data"]["success"] = 1;
        $_SESSION["client"]["data"]["successText"] = "Saved successfully";
    else:
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Save failed";
    endif;

    if (isset($_REQUEST['ajax'])) {
        header('Content-Type: application/json');
        $success = $_SESSION["client"]["data"]["success"] ?? 0;
        $msg = $_SESSION["client"]["data"]["successText"] ?? $_SESSION["client"]["data"]["errorText"] ?? '';
        unset($_SESSION["client"]["data"]["success"], $_SESSION["client"]["data"]["successText"], $_SESSION["client"]["data"]["error"], $_SESSION["client"]["data"]["errorText"]);
        echo json_encode(['success' => ($success == 1), 'message' => $msg]);
        exit();
    }

    header("Location:" . site_url("admin/services"));
    exit();

elseif ($action == "multi-action"):
    // Prefer clearer variable name for selected services
    $selectedServices = $_POST["service"] ?? [];
    $bulk = $_POST["bulkStatus"] ?? '';

    // Guard: nothing selected — allow exception for the new commit endpoint which posts explicit rates
    if (empty($selectedServices) && $bulk !== 'bulk_edit_rates_commit') {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Please select at least one service.";
        header("Location:" . site_url("admin/services"));
        exit();
    }

    // keep backward-compatibility for existing loops below
    $services = [];
    foreach ((array) $selectedServices as $rawId => $_unused) {
        $sidClean = (int) $rawId;
        if ($sidClean > 0) {
            $services[$sidClean] = 1;
        }
    }
    if (count($services) > 2000) {
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Too many services selected (maximum 2000).";
        $bulk = '__blocked__';
    }
    $bulkWritesData = in_array($bulk, ['active','deactive','secret','desecret','del_price','del_service','assign_category','bulk_drip','bulk_sort','bulk_edit_rates','bulk_edit_rates_commit'], true);
    if ($bulkWritesData) { $conn->beginTransaction(); }
    try {

    switch ($bulk) {
        case 'active':
            $stmt = $conn->prepare("UPDATE services SET service_type = 2 WHERE service_id = :id AND NOT (service_api <> 0 AND api_servicetype = 1)");
            $activated = 0;
            foreach ($services as $id => $_) {
                $stmt->execute([":id" => (int)$id]);
                $activated += $stmt->rowCount();
            }
            $skipped = count($services) - $activated;
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services activated: {$activated}." . ($skipped > 0 ? " Skipped {$skipped} (already active or removed by provider)." : "");
            break;

        case 'deactive':
            $stmt = $conn->prepare("UPDATE services SET service_type = :type WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $stmt->execute([":type" => 1, ":id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services disabled.";
            break;

        case 'secret':
            $stmt = $conn->prepare("UPDATE services SET service_secret = :secret WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $stmt->execute([":secret" => 1, ":id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services marked secret.";
            break;

        case 'desecret':
            $stmt = $conn->prepare("UPDATE services SET service_secret = :secret WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $stmt->execute([":secret" => 2, ":id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services unmarked as secret.";
            break;

        case 'del_price':
            $stmt = $conn->prepare("DELETE FROM clients_price WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $stmt->execute([":id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Client prices reset.";
            break;

        case 'del_service':
            if ($settings["guard_services_status"] == 2 && $settings["guard_system_status"] == 2) {
                if ($settings["guard_services_type"] == 2) {
                    guardDeleteAllRoles();
                    $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
                    $insert->execute(["c_id" => $user["client_id"], "action" => "<strong>Servis silme</strong> İşlemi yapıldığı için tüm yetkileri alındı.", "date" => date("Y-m-d H:i:s"), "ip" => GetIP()]);
                } elseif ($settings["guard_services_type"] == 1) {
                    guardLogout();
                    $insert = $conn->prepare("INSERT INTO guard_log SET client_id=:c_id, action=:action, date=:date, ip=:ip ");
                    $insert->execute(["c_id" => $user["client_id"], "action" => "<strong>Servis silme</strong> İşlemi yapıldığı için oturumu sonlandırıldı.", "date" => date("Y-m-d H:i:s"), "ip" => GetIP()]);
                }
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Deletion blocked by the Guard security module.";
                break;
            } else {
                $ids = array_map("intval", array_keys($services));
                if (!empty($ids)) {
                    $inClause = implode(',', array_fill(0, count($ids), '?'));
                    $fetchStmt = $conn->prepare("SELECT service_id, service_name FROM services WHERE service_id IN ($inClause)");
                    $fetchStmt->execute($ids);
                    $servicesToLog = $fetchStmt->fetchAll(PDO::FETCH_ASSOC);

                    // S-RT-03: never hard-delete a service referenced by an order.
                    // Referenced services are soft-disabled so historical orders keep
                    // their service row/name; only unreferenced services are removed.
                    $refStmt = $conn->prepare("SELECT DISTINCT service_id FROM orders WHERE service_id IN ($inClause)");
                    $refStmt->execute($ids);
                    $referencedIds = array_flip(array_map("intval", $refStmt->fetchAll(PDO::FETCH_COLUMN)));
                    $softDisableStmt = $conn->prepare("UPDATE services SET service_type=1, api_servicetype=1 WHERE service_id=:id");

                    $deleteIds = [];
                    $disabledIds = [];
                    foreach ($ids as $sid) {
                        if (isset($referencedIds[$sid])) {
                            $softDisableStmt->execute(["id" => $sid]);
                            $disabledIds[] = $sid;
                        } else {
                            $deleteIds[] = $sid;
                        }
                    }

                    if (!empty($deleteIds)) {
                        $delIn = str_repeat("?,", count($deleteIds) - 1) . "?";

                        $stmtDelPrice = $conn->prepare("DELETE FROM clients_price WHERE service_id IN ($delIn)");
                        $stmtDelPrice->execute($deleteIds);

                        $stmtDelFav = $conn->prepare("DELETE FROM clients_service WHERE service_id IN ($delIn)");
                        $stmtDelFav->execute($deleteIds);

                        $stmt = $conn->prepare("DELETE FROM services WHERE service_id IN ($delIn)");
                        $stmt->execute($deleteIds);
                    }

                    foreach ($servicesToLog as $sLog) {
                        $wasDeleted = in_array((int) $sLog["service_id"], $deleteIds, true);
                        logServiceUpdate(
                            $conn,
                            $sLog["service_id"],
                            $sLog["service_name"],
                            $wasDeleted ? "deleted" : "disabled (order history)",
                        );
                    }
                }
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services processed. Services referenced by orders were disabled instead of deleted.";
            $_SESSION["client"]["data"]["disabled_ids"] = $disabledIds ?? [];
            break;

        case 'assign_category':
            $targetCategory = (int)($_POST["target_category"] ?? 0);
            if ($targetCategory <= 0) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "No target category selected.";
                break;
            }

            if (!svcCategoryExists($conn, $targetCategory)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Target category does not exist.";
                break;
            }
            $rowStmt = $conn->prepare("SELECT service_line FROM services WHERE category_id = :cat ORDER BY service_line DESC LIMIT 1");
            $rowStmt->execute(["cat" => (int)$targetCategory]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            $line = $row ? ((float)$row["service_line"] + 1) : 1.0;

            $currentData = [];
            $sids = array_map("intval", array_keys($services));
            if (!empty($sids)) {
                $inClause = implode(',', array_fill(0, count($sids), '?'));
                $fetchStmt = $conn->prepare("SELECT service_id, category_id, service_line FROM services WHERE service_id IN ($inClause)");
                $fetchStmt->execute($sids);
                while ($r = $fetchStmt->fetch(PDO::FETCH_ASSOC)) {
                    $currentData[(int)$r["service_id"]] = $r;
                }
            }

            $sourceCategories = [];
            foreach ($services as $id => $v) {
                $sid = (int)$id;
                $cur = $currentData[$sid] ?? null;
                if ($cur) {
                    $sourceCategories[(int)$cur["category_id"]] = true;
                }

                $conn->prepare("UPDATE services SET category_id = :c, service_line = :l WHERE service_id = :id")
                     ->execute([":c" => $targetCategory, ":l" => $line, ":id" => $sid]);
                $line += 1;
            }

            unset($sourceCategories[$targetCategory]);
            foreach (array_keys($sourceCategories) as $srcCatId) {
                svcReindexCategory($conn, (int) $srcCatId);
            }
            svcReindexCategory($conn, (int) $targetCategory);
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Services moved to the selected category.";
            break;

        case 'bulk_drip':
            $val = ($_POST["drip_value"] ?? "1") === "2" ? "2" : "1";
            $stmt = $conn->prepare("UPDATE services SET service_dripfeed = :v WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $stmt->execute([":v" => $val, ":id" => (int)$id]);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Drip-feed updated for selected services.";
            break;

        case 'bulk_sort':
            $order = strtolower($_POST["sort_order"] ?? "asc") === "desc" ? "DESC" : "ASC";
            $ids = array_map('intval', array_keys($services));
            $updates = [];

            if (!empty($ids)) {
                $in = implode(',', $ids);
                $cats = $conn->query("SELECT DISTINCT category_id FROM services WHERE service_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);

                $currencyContext = adminServiceCurrencyContext($conn, $settings);
                $currencies = $currencyContext['currencies'];
                $currencyMap = $currencyContext['currencyMap'];
                $defaultCurrency = $currencyContext['defaultCurrency'];
                $serviceDisplayCurrency = $currencyContext['serviceDisplayCurrency'];

                foreach ($cats as $catId) {
                    // Sort in DB
                    $stmt = $conn->prepare("SELECT service_id FROM services WHERE category_id = :c ORDER BY service_price $order, service_id ASC");
                    $stmt->execute([":c" => (int)$catId]);
                    svcRenumber($conn, $stmt->fetchAll(PDO::FETCH_COLUMN));

                    // Fetch Render
                    $stmt = $conn->prepare("SELECT services.*, categories.category_name, service_api.api_name FROM services LEFT JOIN categories ON categories.category_id = services.category_id LEFT JOIN service_api ON service_api.id = services.service_api WHERE services.category_id = :cat ORDER BY services.service_line ASC");
                    $stmt->execute(['cat' => (int)$catId]);
                    $catServices = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    if (!empty($catServices)) {
                        $c = "{C}";
                        $category = $catServices[0]['category_name'];
                        ob_start();
                        foreach ($catServices as $service) {
                            if (file_exists('core/temp/admin/service_row.php')) {
                                include 'core/temp/admin/service_row.php';
                            } elseif (file_exists('../temp/admin/service_row.php')) {
                                include '../temp/admin/service_row.php';
                            }
                        }
                        $html = ob_get_clean();
                        $updates[] = ['id' => $catId, 'html' => $html];
                    }
                }
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Categories sorted by price.";
            $_SESSION["client"]["data"]["updates"] = $updates;
            break;

        case 'bulk_edit_rates':
            $op    = $_POST["rate_op"] ?? null;
            $val   = $_POST["rate_value"] ?? null;
            $round = (($_POST["rate_round"] ?? "0") === "1");

            if ($op === null || $val === null || $val === '') {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Choose an operation and enter a value.";
                header("Location:" . site_url("admin/services"));
                exit();
            }

            if (!in_array($op, ['set','inc_percent','dec_percent','inc_amount','dec_amount'], true)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Unknown rate operation.";
                break;
            }
            $val = (float)$val;

            $selStmt = $conn->prepare("SELECT service_name, service_price FROM services WHERE service_id = :id");
            $updStmt = $conn->prepare("UPDATE services SET service_price = :p WHERE service_id = :id");
            foreach ($services as $id => $_) {
                $sid = (int)$id;

                $selStmt->execute([":id" => $sid]);
                $row = $selStmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) continue;

                $price = (float)$row["service_price"];

                switch ($op) {
                    case "set":         $price = $val; break;
                    case "inc_percent": $price = $price * (1 + $val / 100.0); break;
                    case "dec_percent": $price = $price * (1 - $val / 100.0); break;
                    case "inc_amount":  $price = $price + $val; break;
                    case "dec_amount":  $price = $price - $val; break;
                    default:
                        continue 2; // skip invalid op
                }

                if ($round) $price = round($price, 2);
                if ($price < 0.01) $price = 0.01;

                $updStmt->execute([":p" => $price, ":id" => $sid]);
                logServiceUpdate($conn, $sid, $row["service_name"], ((float)$row["service_price"] < $price) ? "price_increased" : "price_decreased", $row["service_price"], $price);
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = "Prices updated for selected services.";
            break;

        case 'bulk_edit_rates_commit':
            // expects POST rates[service_id] = price
            $rates = $_POST['rates'] ?? [];
            if (empty($rates) || !is_array($rates)) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "No prices to update.";
                break;
            }

            $count = 0;
            $sids = array_map("intval", array_keys($rates));
            if (!empty($sids)) {
                $inClause = implode(',', array_fill(0, count($sids), '?'));
                $origStmt = $conn->prepare("SELECT service_id, service_name, service_price FROM services WHERE service_id IN ($inClause)");
                $origStmt->execute($sids);
                $origServices = [];
                while ($row = $origStmt->fetch(PDO::FETCH_ASSOC)) {
                    $origServices[(int)$row["service_id"]] = $row;
                }

                $upd = $conn->prepare("UPDATE services SET service_price = :p WHERE service_id = :id");
                foreach ($rates as $id => $p) {
                    $sid = (int)$id;
                    if ($sid <= 0 || !isset($origServices[$sid])) {
                        continue;
                    }

                    // normalize numeric
                    $price = (float)str_replace(',', '.', (string)$p);
                    if (!is_finite($price)) {
                        continue;
                    }

                    // enforce minimum
                    if ($price < 0.01) {
                        $price = 0.01;
                    }

                    $oldPrice = (float)$origServices[$sid]["service_price"];
                    if (abs($price - $oldPrice) > 1e-6) {
                        $upd->execute([':p' => $price, ':id' => $sid]);
                        $action = $price > $oldPrice ? "price_increased" : "price_decreased";
                        logServiceUpdate($conn, $sid, $origServices[$sid]["service_name"], $action, $oldPrice, $price);
                        $count++;
                    }
                }
            }
            if ($count > 0) {
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = "Updated prices for {$count} services.";
            } else {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "No prices were updated.";
            }
            break;

        default:
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Unknown bulk action.";
            break;
    }
    if (!empty($bulkWritesData) && $conn->inTransaction()) {
        if (!empty($_SESSION["client"]["data"]["error"]) && empty($_SESSION["client"]["data"]["success"])) {
            $conn->rollBack();
        } else {
            $conn->commit();
        }
    }
    } catch (Throwable $bulkErr) {
        if ($conn->inTransaction()) { $conn->rollBack(); }
        error_log("[services] bulk failed: " . $bulkErr->getMessage());
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Bulk action failed; no changes were saved.";
        unset($_SESSION["client"]["data"]["success"]);
    }

    if (isset($_REQUEST['ajax'])) {
        header('Content-Type: application/json');
        $success = $_SESSION["client"]["data"]["success"] ?? 0;
        $error = $_SESSION["client"]["data"]["error"] ?? 0;
        $msg = $_SESSION["client"]["data"]["successText"] ?? $_SESSION["client"]["data"]["errorText"] ?? 'Action completed';
        $updates = $_SESSION["client"]["data"]["updates"] ?? null;
        $disabledIdsOut = $_SESSION["client"]["data"]["disabled_ids"] ?? [];

        // Clear flash data
        unset($_SESSION["client"]["data"]["success"], $_SESSION["client"]["data"]["successText"], $_SESSION["client"]["data"]["error"], $_SESSION["client"]["data"]["errorText"], $_SESSION["client"]["data"]["updates"], $_SESSION["client"]["data"]["disabled_ids"]);

        echo json_encode(['success' => ($success == 1), 'message' => $msg, 'updates' => $updates, 'disabled_ids' => $disabledIdsOut]);
        exit();
    }

    header("Location:" . site_url("admin/services"));

// =====================================================
// DUPLICATE SERVICE ACTION
// =====================================================
elseif ($action == "duplicate"):
    $service_id = route(3);
    $original = $conn->prepare("SELECT * FROM services WHERE service_id = :id");
    $original->execute(["id" => $service_id]);
    $service = $original->fetch(PDO::FETCH_ASSOC);
    if (!$service) {
        header("Location:" . site_url("admin/services"));
        exit();
    }

    $original_service_line = $service["service_line"];
    $category_id = $service["category_id"];
    unset($service["service_id"]);

    try {
        $conn->beginTransaction();

        // Increment service_line for all services after the original service
        $updateStmt = $conn->prepare("UPDATE services SET service_line = service_line + 1 WHERE category_id = :cat AND service_line > :line");
        $updateStmt->execute([
            "cat" => $category_id,
            "line" => $original_service_line
        ]);

        // Set the new service line to be right after the original
        $service["service_line"] = $original_service_line + 1;

        $columns = array_keys($service);
        $placeholders = array_map(function ($col) { return ":$col"; }, $columns);
        $sql = "INSERT INTO services (" . implode(",", $columns) . ") VALUES (" . implode(",", $placeholders) . ")";
        $stmt = $conn->prepare($sql);
        $stmt->execute($service);

        $conn->commit();
        $isSuccess = true;
    } catch (Exception $e) {
        $conn->rollBack();
        $isSuccess = false;
    }

    if (isset($_REQUEST['ajax'])) {
        header('Content-Type: application/json');
        if ($isSuccess) {
            // Fetch the new service data for UI update
            $newServiceId = $conn->lastInsertId();
            $stmt = $conn->prepare("SELECT services.*, categories.category_name, service_api.api_name FROM services LEFT JOIN categories ON categories.category_id = services.category_id LEFT JOIN service_api ON service_api.id = services.service_api WHERE services.service_id = :id");
            $stmt->execute(['id' => $newServiceId]);
            $service = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($service) {
                $currencyContext = adminServiceCurrencyContext($conn, $settings);
                $currencies = $currencyContext['currencies'];
                $currencyMap = $currencyContext['currencyMap'];
                $defaultCurrency = $currencyContext['defaultCurrency'];
                $serviceDisplayCurrency = $currencyContext['serviceDisplayCurrency'];

                // Render the row
                $c = "{C}"; // Placeholder for category index
                $category = $service['category_name'];

                ob_start();
                // Include relative to the project root (assuming index.php is root)
                if (file_exists('core/temp/admin/service_row.php')) {
                    include 'core/temp/admin/service_row.php';
                } elseif (file_exists('../temp/admin/service_row.php')) {
                    include '../temp/admin/service_row.php';
                }
                $html = ob_get_clean();

                echo json_encode(['success' => true, 'message' => 'Service duplicated successfully', 'html' => $html, 'category_id' => $service['category_id']]);
            } else {
                echo json_encode(['success' => true, 'message' => 'Service duplicated, but could not fetch new data (refresh to see)']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Duplicate failed']);
        }
        exit();
    }

    header("Location:" . site_url("admin/services"));
    exit();

// =====================================================
// BULK EDIT RATES - FETCH DATA FOR SELECTED IDS (AJAX)
// =====================================================
elseif ($action == "bulk-edit-rates-data"):
    // Always return JSON
    header('Content-Type: application/json; charset=utf-8');

    $ids = $_POST['ids'] ?? [];
    if (empty($ids) || !is_array($ids)) {
        echo json_encode(['success' => false, 'message' => 'No service IDs supplied.']);
        exit();
    }

    // sanitize to integers and remove invalids
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function($v){ return $v > 0; })));
    if (empty($ids)) {
        echo json_encode(['success' => false, 'message' => 'No valid service IDs.']);
        exit();
    }

    // Build IN clause safely using placeholders
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT service_id, service_name, service_price FROM services WHERE service_id IN ($placeholders) ORDER BY service_id ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($ids);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([ 'success' => true, 'items' => $items ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();

// =====================================================
// PROVIDER CAPABILITIES - GET MIN/MAX + REFILL/CANCEL
// =====================================================
elseif (isset($action) && $action === 'provider-capabilities'):
    header('Content-Type: application/json; charset=utf-8');

    $providerId = (int)($_POST['provider'] ?? 0);
    $apiService = (int)($_POST['api_service'] ?? 0);

    if ($providerId <= 0 || $apiService <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid provider or service id']);
        exit;
    }

    try {
        $apiRow = $conn->prepare("SELECT * FROM service_api WHERE id=:id");
        $apiRow->execute(['id'=>$providerId]);
        $api = $apiRow->fetch(PDO::FETCH_ASSOC);
        if (!$api) {
            echo json_encode(['success'=>false,'message'=>'Provider not found']);
            exit;
        }

        $smmapi = new SMMApi();
        $list   = $smmapi->action(['key'=>$api['api_key'],'action'=>'services'], $api['api_url']);

        $found = null;
        foreach ($list as $svc) {
            if ((int)$svc->service === $apiService) { $found = $svc; break; }
        }
        if (!$found) {
            echo json_encode(['success'=>false,'message'=>'Service not found on provider']);
            exit;
        }

        // Normalize boolean values for various vendor formats
        $refillCap = isset($found->refill) ? $found->refill : false;
        $cancelCap = isset($found->cancel) ? $found->cancel : false;

        // Convert various falsey representations to proper booleans
        $refillCap = !($refillCap === false || $refillCap === 0 || $refillCap === "0" || $refillCap === "false");
        $cancelCap = !($cancelCap === false || $cancelCap === 0 || $cancelCap === "0" || $cancelCap === "false");

        echo json_encode([
            'success' => true,
            'min'     => (float)$found->min,
            'max'     => (float)$found->max,
            'refill'  => $refillCap,
            'cancel'  => $cancelCap,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    }
    exit();
endif;

if ($action == "get-service-add"):
    // CRITICAL: Add basic error handling before anything else
    ini_set('display_errors', 1);
    error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', '0'); // log, never display

    // DEBUG: Log the start of function execution
    error_log("[DEBUG] get_service_add function started - URL: " . $_SERVER['REQUEST_URI']);
    error_log("[DEBUG] User Agent: " . $_SERVER['HTTP_USER_AGENT']);

    // DEBUG: Log all request parameters
    error_log("[DEBUG] REQUEST METHOD: " . $_SERVER['REQUEST_METHOD']);
    error_log("[DEBUG] POST DATA COUNT: " . count($_POST));
    error_log("[DEBUG] GET DATA COUNT: " . count($_GET));

    // Check if this is an AJAX request
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    error_log("[DEBUG] Is AJAX request: " . ($isAjax ? 'YES' : 'NO'));

    if (!$isAjax) {
        error_log("[WARNING] Direct access to get_service_add endpoint detected - should be AJAX only");
        // For debugging, show some info instead of blank page
        echo "<h1>Direct Access to Service Import Endpoint</h1>";
        echo "<p>This endpoint should only be accessed via AJAX from the service import form.</p>";
        echo "<p>If you're seeing this, the AJAX request failed and fell back to form submission.</p>";
        echo "<p><strong>Debug Info:</strong></p>";
        echo "<ul>";
        echo "<li>Request Method: " . $_SERVER['REQUEST_METHOD'] . "</li>";
        echo "<li>POST Data Count: " . count($_POST) . "</li>";
        echo "<li>GET Data Count: " . count($_GET) . "</li>";
        echo "</ul>";
        echo "<p><strong>Check your PHP error log for the actual error that caused the AJAX failure.</strong></p>";
        exit;
    }

    // Harden JSON output
    while (ob_get_level()) { ob_end_clean(); }

    // Convert PHP warnings/notices into exceptions so we can JSON them
    set_error_handler(function($severity, $message, $file, $line) {
        error_log("[ERROR HANDLER] PHP Warning/Error: $message in $file:$line");
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    $send = function($status, $message, $redirect = null, $redirectTime = 0) {
        while (ob_get_level()) { ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode([
            't' => $status,
            's' => $status,
            'm' => $message,
            'r' => $redirect,
            'time' => $redirectTime,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };

    $jobId = null;
    try {
        // ---- structured audit logger for the import endpoint
        $import_audit = function (string $level, string $message, array $context = []) {
            static $recent = [];
            $now = microtime(true);
            $key = md5($level . $message);
            // Rate-limit: skip identical messages within 2 seconds
            if (isset($recent[$key]) && ($now - $recent[$key]) < 2.0) {
                return;
            }
            $recent[$key] = $now;
            // Prune old entries every 100 calls
            if (count($recent) > 100) {
                $cutoff = $now - 10;
                foreach ($recent as $k => $ts) { if ($ts < $cutoff) unset($recent[$k]); }
            }
            $entry = [
                'ts' => date('Y-m-d H:i:s'),
                'lvl' => $level,
                'msg' => $message,
            ];
            if ($context) $entry['ctx'] = $context;
            @file_put_contents(
                __DIR__ . '/../../../logs/import_services.log',
                json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
                FILE_APPEND | LOCK_EX
            );
        };

        // Check if required functions and variables exist
        $import_audit('info', 'Checking required functions and variables');
        if (!function_exists('site_url')) {
            error_log("[ERROR] site_url function not available");
            throw new Exception("site_url function not available");
        }
        if (!isset($conn) || (!($conn instanceof PDO) && !($conn instanceof LoggedPDO))) {
            error_log("[ERROR] Database connection not available");
            throw new Exception("Database connection not available");
        }

        // ============================================================
        // Extend PHP limits for imports (capped for safety)
        // ============================================================
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');
        @ini_set('memory_limit', '256M');
        @ini_set('mysql.connect_timeout', '60');
        @ini_set('default_socket_timeout', '60');

        $referrer = site_url("admin/services");
        $import_audit('info', 'Referrer URL', ['url' => $referrer]);

        // ---- validate inputs early
        $services     = $_POST["servicesList"] ?? [];
        $expectedCount = isset($_POST['expected_service_count']) ? (int)$_POST['expected_service_count'] : 0;
        $maxInputVars = (int) ini_get('max_input_vars');

        // Try to decode from JSON first (preferred method for large imports)
        if (empty($services) && isset($_POST['services_data_json'])) {
            $jsonData = $_POST['services_data_json'];
            error_log("[DEBUG] services_data_json length: " . strlen($jsonData));

            $services = json_decode($jsonData, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $jsonError = json_last_error_msg();
                error_log("[ERROR] Invalid JSON in services_data_json: " . $jsonError);
                $services = [];
                $send("error", "Invalid service data submitted (JSON error: $jsonError). Try importing fewer services.", $referrer);
            }
        }
        if (!is_array($services)) {
            $send("error", "Invalid service data submitted. Please reopen the import wizard and try again.", $referrer);
        }

        $provider_id  = (int)($_POST["provider"] ?? 0);
        $actualCount = count($services);

        $import_audit('info', 'Validation', ['expected' => $expectedCount, 'actual' => $actualCount, 'provider_id' => $provider_id]);

        // Check for truncation (PHP limit issue)
        if ($expectedCount > 0 && $actualCount < $expectedCount) {
            $truncatedCount = $expectedCount - $actualCount;
            $import_audit('warn', 'POST data truncated', ['expected' => $expectedCount, 'actual' => $actualCount, 'max_input_vars' => $maxInputVars]);

            $send("error", "Import truncated: Only $actualCount of $expectedCount services were received. This is likely due to PHP limits (max_input_vars=$maxInputVars). Please contact your hosting provider to increase this limit, or import services in smaller batches (under 500 at a time).", $referrer);
        }

        if ($provider_id <= 0) {
            error_log("[ERROR] No provider selected");
            $send("error", "No provider selected", $referrer);
        }
        if (empty($services)) {
            error_log("[ERROR] No services selected for import");
            // Check if services_data_json was also empty or invalid
            if (isset($_POST['services_data_json'])) {
                 $import_audit('info', 'services_data_json dump', ['preview' => mb_substr($_POST['services_data_json'], 0, 200)]);
            }
            $send("error", "No services selected for import", $referrer);
        }

        $global_fixed = isset($_POST["global_fixed"]) ? $_POST["global_fixed"] : "0";
        $global_percent = isset($_POST["global_percent"]) ? $_POST["global_percent"] : "0";
        $global_fixed = is_numeric($global_fixed) && (float)$global_fixed >= 0 ? $global_fixed : "0";
        $global_percent = is_numeric($global_percent) && (float)$global_percent >= 0 ? $global_percent : "0";
        $global_fixed = number_format((float)$global_fixed, 4, '.', '');
        $global_fixed = rtrim(rtrim($global_fixed, '0'), '.');
        $global_percent = rtrim(rtrim(number_format((float)$global_percent, 2, '.', ''), '0'), '.');

        // ---- fetch provider + API data (already in your code)
        $import_audit('info', 'Fetching currency settings');
        $currencyStmt = $conn->prepare("SELECT * FROM settings WHERE id=:id");
        $currencyStmt->execute(array("id" => "1"));
        $currency = $currencyStmt->fetch(PDO::FETCH_ASSOC);

        $import_audit('info', 'Creating SMMApi instance');
        if (!class_exists('SMMApi')) {
            error_log("[ERROR] SMMApi class not available");
            throw new Exception("SMMApi class not available - check if it's properly autoloaded");
        }
        $smmapi = new SMMApi();
        $import_audit('info', 'SMMApi instance created');

        $import_audit('info', 'Fetching provider data', ['provider_id' => $provider_id]);
        $providerStmt = $conn->prepare("SELECT * FROM service_api WHERE id=:id");
        $providerStmt->execute(array("id" => $provider_id));
        $provider = $providerStmt->fetch(PDO::FETCH_ASSOC);

        if (!$provider) {
            error_log("[ERROR] Provider not found for ID: $provider_id");
            $send("error", "Provider not found", $referrer);
        }

        $languageStmt = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
        $languageStmt->execute(array("default" => 1));
        $language = $languageStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $siteLang = (string) ($language['language_code'] ?? 'en');

        function resolveOrCreateCategoryByName($conn, string $name, string $siteLang): int {
            $stmt = $conn->prepare("SELECT category_id FROM categories WHERE category_name = :name LIMIT 1");
            $stmt->execute(["name" => $name]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) return (int)$row["category_id"];

            $last = $conn->query("SELECT category_line FROM categories ORDER BY category_line DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            $new_line = $last ? ((int)$last["category_line"] + 1) : 1;

            $name_lang_json = json_encode([$siteLang => $name], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $ins = $conn->prepare("INSERT INTO categories SET category_name=:name, category_line=:line, category_type='2', category_secret='2', name_lang=:lang");
            $ins->execute(["name" => $name, "line" => $new_line, "lang" => $name_lang_json]);

            return (int)$conn->lastInsertId();
        }

        // ---- fetch API data with error handling
        try {
            require_once __DIR__ . '/../../lib/provider_api_cache.php';
            $import_audit('info', 'Fetching API services');
            $apiServices = providerApiCachedAction($smmapi, $provider, 'services', 180);
            $apiSvcCount = is_array($apiServices) ? count($apiServices) : 0;
            $import_audit('info', 'API services fetched', ['count' => $apiSvcCount]);

            // Balance is optional — some providers only expose a services endpoint.
            $balance = null;
            try {
                $import_audit('info', 'Fetching API balance');
                $balance = providerApiCachedAction($smmapi, $provider, 'balance', 180);
                // Log balance summary only (redact any sensitive fields)
                if (is_object($balance) || is_array($balance)) {
                    $balanceLog = is_object($balance) ? (array)$balance : $balance;
                    if (isset($balanceLog['api_key'])) $balanceLog['api_key'] = '***REDACTED***';
                    if (isset($balanceLog['key'])) $balanceLog['key'] = '***REDACTED***';
                    $import_audit('info', 'API balance fetched', ['fields' => array_keys($balanceLog)]);
                } else {
                    $import_audit('info', 'API balance fetched');
                }
            } catch (Throwable $balanceErr) {
                $import_audit('warn', 'Balance API unavailable (non-fatal)', ['error' => $balanceErr->getMessage()]);
                $balance = null;
            }

            if (!$apiServices || (is_object($apiServices) && isset($apiServices->error)) || (is_array($apiServices) && isset($apiServices['error']))) {
                error_log("[ERROR] API services is empty");
                $apiError = is_object($apiServices) ? ($apiServices->error ?? '') : (is_array($apiServices) ? ($apiServices['error'] ?? '') : '');
                throw new Exception("Could not connect to provider API" . ($apiError ? ': ' . $apiError : ''));
            }
            $import_audit('info', 'API connection established');

            // Optimization: Map API services by ID for O(1) lookup
            $apiServicesMap = providerServicesIndex($apiServices);
            if (!$apiServicesMap) throw new Exception("Provider returned an invalid services list");
        } catch (Exception $e) {
            error_log("[ERROR] API connection failed: " . $e->getMessage());
            $send("error", "Error connecting to provider API: " . $e->getMessage(), $referrer);
        }

        $category_mappings = is_array($_POST["category_mapping"] ?? null) ? $_POST["category_mapping"] : [];
        $all_mappings_json = isset($_POST["all_category_mappings"]) ? $_POST["all_category_mappings"] : '';
        if (!empty($all_mappings_json)) {
            try {
                $additional_mappings = json_decode($all_mappings_json, true);
                if (is_array($additional_mappings)) {
                    $category_mappings = array_merge($category_mappings, $additional_mappings);
                }
            } catch (Exception $e) {
                // Ignore JSON decode errors
            }
        }
        $service_category = is_array($_POST["service_category"] ?? null) ? $_POST["service_category"] : [];

        function serviceTypeGetList2($type) {
            switch ($type) {
                case "Default": return 1;
                case "Package": return 2;
                case "Custom Comments": return 3;
                case "Custom Comments Package": return 4;
                case "Mentions": return 5;
                case "Mentions with hashtags": return 6;
                case "Mentions custom list": return 7;
                case "Mentions user likers": return 8;
                case "Mentions user followers": return 9;
                case "Mentions media likers": return 10;
                case "Subscriptions": return 11;
                default: return 1;
            }
        }

        // ---- USE SAFE CURRENCY HELPERS
        $getSiteCurrencyName = function($conn, array $settingsRow) {
            // If abcus() exists use it; otherwise fall back to DB query or return as-is
            if (function_exists('abcus')) {
                return abcus("id", $settingsRow["site_currency"], "name");
            }
            // fallback: return settings value assuming it already stores the currency code
            return $settingsRow["site_currency"];
        };

        $convertFromProvider = function($amount, $providerCurrency, $siteCurrency) {
            if ($providerCurrency === $siteCurrency) return (float)$amount;
            if (function_exists('abcus')) {
                $inverse = abcus("name", $providerCurrency, "inverse_value");
                return (float)$amount * (float)$inverse;
            }
            // If no helper, return amount unchanged (or $send('error', 'Currency helper missing'))
            return (float)$amount;
        };

        // your import loop...
        $totalSuccess = 0;
        $totalErrors = 0;
        $errorMessages = [];

        // Use batched transactions to improve performance and reliability on large imports
        $inTransaction = false;
        try { if (!$conn->inTransaction()) { $conn->beginTransaction(); $inTransaction = true; } } catch (Throwable $e) { $inTransaction = false; }
        $batchCounter = 0;
        $batchSize = 200; // commit every N inserts

        // ---- import job tracking
        $jobId = null;
        $processedIndex = 0;
        $jobTotal = count($services);
        $adminId = (int)($_SESSION["client"]["data"]["client_id"] ?? 0);
        try {
            $jobInsert = $conn->prepare("INSERT INTO import_jobs (provider_id, admin_id, status, total_services, started_at) VALUES (:pid, :aid, 'running', :total, NOW())");
            $jobInsert->execute(["pid" => $provider_id, "aid" => $adminId, "total" => $jobTotal]);
            $jobId = (int)$conn->lastInsertId();
            $import_audit('info', 'Import job created', ['job_id' => $jobId, 'provider_id' => $provider_id, 'total' => $jobTotal]);
        } catch (Throwable $jobErr) {
            $import_audit('warn', 'Could not create import_jobs record', ['error' => $jobErr->getMessage()]);
        }

        // Per-category line planning: if category has existing services, insert new ones on top
        $categoryLinePlan = [];
        $categoryExistence = [];

        $import_audit('info', 'Starting service processing loop', ['count' => count($services)]);

        // Defaults for potentially missing fields
        $qty_increment = 0;
        $overflow_pct = 0;
        $deny_duplicates = 0;

        foreach ($services as $serviceId => $serviceData):
            $serviceId = (string) $serviceId;
            if ($serviceId === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $serviceId)) {
                $totalErrors++;
                $errorMessages[] = "Invalid provider service identifier";
                continue;
            }
            // Per-service detail logged only when errors occur; success is tracked via counters
            // error_log("[DEBUG] Service data: " . print_r($serviceData, true)); // Reduced logging

            // Duplicate Check
            $check = $conn->prepare("SELECT service_id FROM services WHERE service_api = :api AND api_service = :service LIMIT 1");
            $check->execute(["api" => $provider_id, "service" => $serviceId]);
            if ($check->fetch()) {
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: Already exists in database (Skipped)";
                continue;
            }

            $price = is_array($serviceData) && isset($serviceData['price']) ? $serviceData['price'] : $serviceData;
            $customName = is_array($serviceData) && isset($serviceData['name']) ? $serviceData['name'] : null;
            $customDescription = is_array($serviceData) && isset($serviceData['description']) ? $serviceData['description'] : null;
            $dripfeed = is_array($serviceData) && isset($serviceData['dripfeed']) ? $serviceData['dripfeed'] : "0";
            $refill = is_array($serviceData) && isset($serviceData['refill']) ? $serviceData['refill'] : "0";
            $cancel = is_array($serviceData) && isset($serviceData['cancel']) ? $serviceData['cancel'] : "0";
            $serviceCategory = is_array($serviceData) && isset($serviceData['category']) ? $serviceData['category'] : null;

            if (!is_numeric($price) || (float)$price < 0) {
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: Invalid service price";
                continue;
            }

            // Use Map for O(1) lookup
            $apiService = $apiServicesMap[$serviceId] ?? null;

            if (!$apiService) {
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: Not found in provider API data";
                continue;
            }

            $apiCategoryName = trim((string) ($apiService->category ?? 'Uncategorized'));

            if (empty($apiCategoryName)):
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: Could not determine category";
                continue;
            endif;

            $targetCategoryId = null;

            if (isset($service_category[$serviceId]) && is_numeric($service_category[$serviceId])) {
                $targetCategoryId = (int)$service_category[$serviceId];
            } elseif ($serviceCategory !== null) {
                if (is_numeric($serviceCategory)) {
                    $targetCategoryId = (int)$serviceCategory;
                } else {
                    $targetCategoryId = resolveOrCreateCategoryByName($conn, (string)$serviceCategory, $siteLang);
                }
            } elseif (isset($category_mappings[$apiCategoryName]) && !empty($category_mappings[$apiCategoryName]) && is_numeric($category_mappings[$apiCategoryName])) {
                $targetCategoryId = (int)$category_mappings[$apiCategoryName];
            } else {
                $check = $conn->prepare("SELECT category_id FROM categories WHERE category_name = :name LIMIT 1");
                $check->execute(["name" => $apiCategoryName]);
                $row = $check->fetch(PDO::FETCH_ASSOC);
                if ($row) $targetCategoryId = (int)$row["category_id"];
                else      $targetCategoryId = resolveOrCreateCategoryByName($conn, $apiCategoryName, $siteLang);
            }

            if (empty($targetCategoryId) || !is_numeric($targetCategoryId)) {
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: No valid category determined";
                continue;
            }

            if (!array_key_exists($targetCategoryId, $categoryExistence)) {
                $categoryExists = $conn->prepare("SELECT 1 FROM categories WHERE category_id = :id LIMIT 1");
                $categoryExists->execute(["id" => $targetCategoryId]);
                $categoryExistence[$targetCategoryId] = (bool)$categoryExists->fetchColumn();
            }
            if (!$categoryExistence[$targetCategoryId]) {
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: Target category no longer exists";
                continue;
            }

            // Compute next service_line for this category
            if (!isset($categoryLinePlan[$targetCategoryId])) {
                $lineQuery = $conn->prepare("SELECT MIN(service_line) AS min_line, MAX(service_line) AS max_line FROM services WHERE category_id = :category_id");
                $lineQuery->execute(["category_id" => $targetCategoryId]);
                $lineResult = $lineQuery->fetch(PDO::FETCH_ASSOC) ?: [];
                $hasExisting = isset($lineResult['min_line']) && $lineResult['min_line'] !== null;
                if ($hasExisting) {
                    // Insert on top: start just above current top (smaller number first if ASC sort)
                    $nextLine = ((float)$lineResult['min_line']) - 1;
                    $delta = -1.0;
                } else {
                    // Empty category: append from bottom as usual
                    $base = isset($lineResult['max_line']) && $lineResult['max_line'] !== null ? (float)$lineResult['max_line'] : 0.0;
                    $nextLine = $base + 1.0;
                    $delta = 1.0;
                }
                $categoryLinePlan[$targetCategoryId] = [
                    'hasExisting' => $hasExisting,
                    'nextLine' => $nextLine,
                    'delta' => $delta,
                ];
            }
            $serviceLine = $categoryLinePlan[$targetCategoryId]['nextLine'];
            $categoryLinePlan[$targetCategoryId]['nextLine'] += $categoryLinePlan[$targetCategoryId]['delta'];

            // $apiService is already found
            $detail["min"] = $apiService->min;
            $detail["max"] = $apiService->max;
            $detail["rate"] = $apiService->rate;
            $detail["currency"] = $balance && isset($balance->currency) ? $balance->currency : $getSiteCurrencyName($conn, $currency);

            $dripfeedValue = ($dripfeed == "1") ? "2" : "1";
            $refillType = ($refill == "1") ? "2" : "1";
            $cancelType = ($cancel == "1") ? "2" : "1";

            $package = serviceTypeGetList2($apiService->type);

            $apiServiceImplType = 2;
            if ($apiService->type == 'Subscriptions') {
                $apiServiceImplType = 'Subscription reselling';
            }

            $name2 = $customName ?? mb_convert_encoding($apiService->name, "UTF-8", "auto");
            if ($customDescription !== null) {
                $desc = $customDescription;
            } else {
                $desc = mb_convert_encoding($apiService->desc ?? "", "UTF-8", "auto");
            }

            $name3 = json_encode([$siteLang => $name2]);
            $desc_lang = json_encode([$siteLang => $desc]);

            // Step 3 converts provider rates into the Settings currency before
            // the administrator edits or submits them. Never convert a second time.
            $siteCur = $getSiteCurrencyName($conn, $currency);
            $submittedPriceCurrency = currencyNormaliseCode($_POST['price_currency'] ?? '');
            if ($submittedPriceCurrency !== currencyNormaliseCode($siteCur)) {
                throw new RuntimeException('Import price currency does not match the Settings currency. Reopen the import wizard.');
            }
            $calculatedPrice = floatval($price);

            $pricePrecision = settingPrecision('rate_rounding_precision', 4, 4);
            $calculatedPrice = round($calculatedPrice, $pricePrecision);

            try {
                // Fixed INSERT to include missing columns
                if ($package == 11):
                    $insert = $conn->prepare("INSERT INTO services SET
                        service_api=:api,
                        api_service=:api_service,
                        api_servicetype=:api_servicetype,
                        api_detail=:detail,
                        category_id=:category,
                        service_line=:line,
                        service_type=:type,
                        service_package=:package,
                        service_name=:name,
                        name_lang=:lang,
                        service_description=:desc,
                        description_lang=:lang2,
                        service_price=:price,
                        sync_price=:sync_price,
                        sync_rate=:sync_rate,
                        service_min=:min,
                        sync_min=:sync_min,
                        service_max=:max,
                        sync_max=:sync_max,
                        service_dripfeed=:dripfeed,
                        service_autotime=:autotime,
                        service_autopost=:autopost,
                        service_speed=:speed,
                        want_username=:want_username,
                        service_secret=:secret,
                        price_type=:price_type,
                        price_cal=:price_cal,
                        start_count=:start_count,
                        instagram_private=:instagram_private,
                        cancel_type=:cancel_type,
                        refill_type=:refill_type,
                        refill_time=:refill_time,
                        fix_amount_increment=:fix_amount,
                        percentage_increment=:percentage,
                        qty_increment=:qty_increment,
                        overflow_pct=:overflow_pct,
                        deny_duplicates=:deny_duplicates");
                    $params = array(
                        "api" => $provider_id,
                        "api_service" => $serviceId,
                        "api_servicetype" => $apiServiceImplType,
                        "detail" => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        "category" => $targetCategoryId,
                        "line" => $serviceLine,
                        "type" => 2,
                        "package" => $package,
                        "name" => $name2,
                        "lang" => $name3,
                        "lang2" => $desc_lang,
                        "desc" => $desc,
                        "price" => $calculatedPrice,
                        "sync_price" => 0,
                        "sync_rate" => 0,
                        "min" => $apiService->min,
                        "sync_min" => 1,
                        "max" => $apiService->max,
                        "sync_max" => 1,
                        "dripfeed" => $dripfeedValue,
                        "autotime" => 0,
                        "autopost" => 0,
                        "speed" => '1',
                        "want_username" => '1',
                        "secret" => '2',
                        "price_type" => 'normal',
                        "price_cal" => '',
                        "start_count" => 'none',
                        "instagram_private" => '2',
                        "cancel_type" => $cancelType,
                        "refill_type" => $refillType,
                        "refill_time" => 0,
                        "fix_amount" => $global_fixed,
                        "percentage" => $global_percent,
                        "qty_increment" => $qty_increment,
                        "overflow_pct" => $overflow_pct,
                        "deny_duplicates" => $deny_duplicates
                    );

                    $result = pdo_exec_debug($insert, $params, 'get_service_add:insert:package11');
                else:
                    $insert = $conn->prepare("INSERT INTO services SET
                        service_api=:api,
                        api_service=:api_service,
                        api_servicetype=:api_servicetype,
                        api_detail=:detail,
                        category_id=:category,
                        service_line=:line,
                        service_type=:type,
                        service_package=:package,
                        service_name=:name,
                        name_lang=:lang,
                        service_description=:desc,
                        description_lang=:lang2,
                        service_price=:price,
                        sync_price=:sync_price,
                        sync_rate=:sync_rate,
                        service_min=:min,
                        sync_min=:sync_min,
                        service_max=:max,
                        sync_max=:sync_max,
                        service_dripfeed=:dripfeed,
                        service_autotime=:autotime,
                        service_autopost=:autopost,
                        service_speed=:speed,
                        want_username=:want_username,
                        service_secret=:secret,
                        price_type=:price_type,
                        price_cal=:price_cal,
                        start_count=:start_count,
                        instagram_private=:instagram_private,
                        cancel_type=:cancel_type,
                        refill_type=:refill_type,
                        refill_time=:refill_time,
                        fix_amount_increment=:fix_amount,
                        percentage_increment=:percentage,
                        qty_increment=:qty_increment,
                        overflow_pct=:overflow_pct,
                        deny_duplicates=:deny_duplicates");
                    $params = array(
                        "api" => $provider_id,
                        "api_service" => $serviceId,
                        "api_servicetype" => $apiServiceImplType,
                        "detail" => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        "category" => $targetCategoryId,
                        "line" => $serviceLine,
                        "type" => 2,
                        "package" => $package,
                        "name" => $name2,
                        "lang" => $name3,
                        "desc" => $desc,
                        "lang2" => $desc_lang,
                        "price" => $calculatedPrice,
                        "sync_price" => 0,
                        "sync_rate" => 0,
                        "min" => $apiService->min,
                        "sync_min" => 1,
                        "max" => $apiService->max,
                        "sync_max" => 1,
                        "dripfeed" => $dripfeedValue,
                        "autotime" => 0,
                        "autopost" => 0,
                        "speed" => '1',
                        "want_username" => '1',
                        "secret" => '2',
                        "price_type" => 'normal',
                        "price_cal" => '',
                        "start_count" => 'none',
                        "instagram_private" => '2',
                        "cancel_type" => $cancelType,
                        "refill_type" => $refillType,
                        "refill_time" => 0,
                        "fix_amount" => $global_fixed,
                        "percentage" => $global_percent,
                        "qty_increment" => $qty_increment,
                        "overflow_pct" => $overflow_pct,
                        "deny_duplicates" => $deny_duplicates
                    );

                    $result = pdo_exec_debug($insert, $params, 'get_service_add:insert:package_other');
                endif;

                if ($result) {
                    $totalSuccess++;
                    $batchCounter++;
                    $processedIndex++;
                    if ($inTransaction && $batchCounter % $batchSize === 0) {
                        try { $conn->commit(); $conn->beginTransaction(); } catch (Throwable $e) { error_log("[WARN] Commit/rebegin failed mid-batch: ".$e->getMessage()); }
                        // Update job progress after batch commit
                        if ($jobId) {
                            try {
                                $jobUpdate = $conn->prepare("UPDATE import_jobs SET success_count=:sc, error_count=:ec, last_processed_index=:lpi WHERE id=:id");
                                $jobUpdate->execute(["sc" => $totalSuccess, "ec" => $totalErrors, "lpi" => $processedIndex, "id" => $jobId]);
                            } catch (Throwable $jobUpdErr) {}
                        }
                    }
                } else {
                    $err = $insert->errorInfo();
                    $errorMsg = "DB Error: " . ($err[2] ?? "Unknown error");
                    $totalErrors++;
                    $errorMessages[] = "Service $serviceId: $errorMsg";
                }
            } catch (PDOException $e) {
                error_log("[ERROR] PDO Exception for service $serviceId: " . $e->getMessage());
                $totalErrors++;
                $errorMessages[] = "Service $serviceId: " . $e->getMessage();
            }
        endforeach;

        // Final commit after loop
        if ($inTransaction && $conn->inTransaction()) {
            try { $conn->commit(); } catch (Throwable $e) { error_log("[WARN] Final commit failed: ".$e->getMessage()); }
        }

        // ---- mark job completed
        if ($jobId) {
            $skippedDups = count(array_filter($errorMessages, function($m) { return strpos($m, 'Already exists') !== false; }));
            try {
                $jobDone = $conn->prepare("UPDATE import_jobs SET status='completed', success_count=:sc, error_count=:ec, skipped_count=:sk, last_processed_index=:lpi, completed_at=NOW() WHERE id=:id");
                $jobDone->execute(["sc" => $totalSuccess, "ec" => $totalErrors - $skippedDups, "sk" => $skippedDups, "lpi" => $processedIndex, "id" => $jobId]);
            } catch (Throwable $jobDoneErr) {}
        }

        // ---- after processing:
        $skippedDupCount = count(array_filter($errorMessages, function($m) { return strpos($m, 'Already exists') !== false; }));
        $import_audit('info', 'Processing complete', ['success' => $totalSuccess, 'errors' => $totalErrors, 'skipped_duplicates' => $skippedDupCount]);
        if (count($errorMessages) > 0) {
            $import_audit('warn', 'Error details', ['errors' => array_slice($errorMessages, 0, 10)]);
        }

        // Count skipped duplicates separately
        $skippedDuplicates = count(array_filter($errorMessages, function($m) { return strpos($m, 'Already exists') !== false; }));
        $actualErrors = $totalErrors - $skippedDuplicates;

        if ($actualErrors > 0 && $totalSuccess > 0) {
            $import_audit('info', 'Partial success response', ['imported' => $totalSuccess, 'skipped' => $skippedDuplicates, 'errors' => $actualErrors]);
            $msg = "Imported $totalSuccess services";
            if ($skippedDuplicates > 0) $msg .= ", skipped $skippedDuplicates duplicates";
            if ($actualErrors > 0) $msg .= ", $actualErrors errors";
            $send("warning", $msg, $referrer);
        }
        if ($totalSuccess > 0) {
            $import_audit('info', 'Success response', ['imported' => $totalSuccess, 'skipped' => $skippedDuplicates]);
            $msg = "Successfully imported $totalSuccess services";
            if ($skippedDuplicates > 0) $msg .= " ($skippedDuplicates duplicates skipped)";
            $send("success", $msg, $referrer);
        }
        if ($totalErrors > 0) {
            $summary = implode("; ", array_slice($errorMessages, 0, 3));
            if (count($errorMessages) > 3) $summary .= "... and " . (count($errorMessages) - 3) . " more";
            $import_audit('warn', 'Error response', ['summary' => $summary]);
            $send("error", "Failed to import services: $summary", $referrer);
        }
        $import_audit('warn', 'No services were processed');
        $send("error", "No services were processed", $referrer);

    } catch (Throwable $e) {
        error_log("[CRITICAL ERROR] get_service_add: ".$e->getMessage()." in ".$e->getFile().":".$e->getLine());
        error_log("[CRITICAL ERROR] Stack trace: " . $e->getTraceAsString());
        // Attempt rollback if a transaction is active
        try { if (($conn instanceof PDO || $conn instanceof LoggedPDO) && $conn->inTransaction()) { $conn->rollBack(); } } catch (Throwable $rollbackErr) { error_log("[WARN] Rollback failed: ".$rollbackErr->getMessage()); }
        // Mark job as failed
        if ($jobId) {
            try {
                $errMsg = $e->getMessage();
                if (mb_strlen($errMsg) > 2000) $errMsg = mb_substr($errMsg, 0, 2000) . '...';
                $jobFail = $conn->prepare("UPDATE import_jobs SET status='failed', error_summary=:err, completed_at=NOW() WHERE id=:id");
                $jobFail->execute(["err" => $errMsg, "id" => $jobId]);
            } catch (Throwable $jobFailErr) {}
        }
        $send("error", "Server error: ".$e->getMessage(), site_url("admin/services"));
    } finally {
        restore_error_handler();
    }
endif;

if ($action == "get-services-add"):
    $services     = $_POST["servicesList"] ?? [];
    if (!is_array($services)) { $services = []; }
    header('Content-Type: application/json; charset=utf-8');
    $provider_id  = $_POST["provider"];
    $smmapi       = new SMMApi();
    $provider     = $conn->prepare("SELECT * FROM service_api WHERE id=:id");
    $provider->execute(array("id" => $provider_id));
    $cat = intval(@$_POST["category"]);
    $provider     = $provider->fetch(PDO::FETCH_ASSOC);
    $apiServices  = $smmapi->action(array('key' => $provider["api_key"], 'action' => 'services'), $provider["api_url"]);
    try {
        $balance = $smmapi->action(array('key' => $provider["api_key"], 'action' => 'balance'), $provider["api_url"]);
    } catch (Throwable $balanceErr) {
        $balance = null;
    }

    // Fetch currency for conversion in this branch (was missing before)
    $currencyStmt = $conn->prepare("SELECT * FROM settings WHERE id=:id");
    $currencyStmt->execute(["id" => "1"]);
    $currency = $currencyStmt->fetch(PDO::FETCH_ASSOC);

    function serviceTypeGetList2_lower($type) {
        switch ($type) {
            case "Default": return 1;
            case "Package": return 2;
            case "Custom Comments": return 3;
            case "Custom Comments Package": return 4;
            case "Mentions": return 5;
            case "Mentions with hashtags": return 6;
            case "Mentions custom list": return 7;
            case "Mentions user likers": return 8;
            case "Mentions user followers": return 9;
            case "Mentions media likers": return 10;
            case "Subscriptions": return 11;
            default: return 1;
        }
    }

    if (count($services)):
        // Defaults
        $qty_increment = 0; $overflow_pct = 0; $deny_duplicates = 0; $fix_amount = 0; $percentage = 0;

        // Optimization
        $apiServicesMap = [];
        if (is_array($apiServices) || is_object($apiServices)) {
            foreach ($apiServices as $s) {
                $apiServicesMap[$s->service] = $s;
            }
        }

        foreach ($services as $serviceId => $serviceData):
            // Handle array vs single value
            $price = is_array($serviceData) ? ($serviceData['price'] ?? 0) : $serviceData;
            // Retrieve other edited fields
            $customName = is_array($serviceData) ? ($serviceData['name'] ?? null) : null;
            $customDesc = is_array($serviceData) ? ($serviceData['description'] ?? null) : null;
            // Retrieve flags (defaults to "0" if missing, convert to "2" if "1" or true)
            $dripfeedVal = (is_array($serviceData) && !empty($serviceData['dripfeed'])) ? "2" : "1";
            $refillVal   = (is_array($serviceData) && !empty($serviceData['refill'])) ? "2" : "1";
            $cancelVal   = (is_array($serviceData) && !empty($serviceData['cancel'])) ? "2" : "1";

            // Duplicate Check
            $check = $conn->prepare("SELECT service_id FROM services WHERE service_api = :api AND api_service = :service LIMIT 1");
            $check->execute(["api" => $provider_id, "service" => $serviceId]);
            if ($check->fetch()) continue;

            $apiService = $apiServicesMap[$serviceId] ?? null;
            if ($apiService):
                $detail["min"] = $apiService->min;
                $detail["max"] = $apiService->max;
                $detail["rate"] = $apiService->rate;
                $detail["currency"] = $balance && isset($balance->currency) ? $balance->currency : (abcus("id", $currency["site_currency"], "name") ?: ($currency["site_currency"] ?? 'USD'));

                $language = $conn->prepare("SELECT * FROM languages WHERE default_language=:default");
                $language->execute(array("default" => 1));
                $language = $language->fetch(PDO::FETCH_ASSOC);
                $siteLang = $language['language_code'];

                $package = serviceTypeGetList2_lower($apiService->type);

                $apiServiceImplType = 2;
                if ($apiService->type == 'Subscriptions') {
                    $apiServiceImplType = 'Subscription reselling';
                }

                $name2 = $customName ?: mb_convert_encoding($apiService->name, "UTF-8", "auto");
                $desc  = $customDesc ?: mb_convert_encoding($apiService->desc ?? "", "UTF-8", "auto");

                $name3 = json_encode([$siteLang => $name2]);
                $desc_lang = json_encode([$siteLang => $desc]);

                // Currency conversion
                $priceVal = floatval($price);
                if ($detail["currency"] != abcus("id", $currency["site_currency"], "name")) {
                    $priceVal = $priceVal * abcus("name", $detail["currency"], "inverse_value");
                }
                $pricePrecision2 = settingPrecision('rate_rounding_precision', 4, 4);
                $priceVal = round($priceVal, $pricePrecision2);

                $insert = $conn->prepare("INSERT INTO services SET
                                service_name=:name,
                                service_api=:api,
                                api_service=:api_service,
                                api_servicetype=:api_servicetype,
                                api_detail=:detail,
                                category_id=:category,
                                service_line=:line,
                                service_type=:type,
                                service_package=:package,
                                service_speed=:speed,
                                service_autotime=:autotime,
                                service_autopost=:autopost,
                                service_dripfeed=:dripfeed,
                                service_secret=:secret,
                                price_type=:price_type,
                                price_cal=:price_cal,
                                start_count=:start_count,
                                instagram_private=:instagram_private,
                                refill_type=:refill_type,
                                refill_time=:refill_time,
                                cancel_type=:cancel_type,
                                service_min=:min,
                                service_max=:max,
                                sync_min=:sync_min,
                                sync_max=:sync_max,
                                sync_rate=:sync_rate,
                                sync_price=:sync_price,
                                qty_increment=:qty_increment,
                                overflow_pct=:overflow_pct,
                                deny_duplicates=:deny_duplicates,
                                fix_amount_increment=:fix_amount,
                                percentage_increment=:percentage,
                                service_price=:price,
                                name_lang=:lang,
                                service_description=:desc,
                                description_lang=:lang2");
                $params = array(
                    "api" => $provider_id,
                    "api_service" => $serviceId,
                    "api_servicetype" => $apiServiceImplType,
                    "detail" => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    "category" => $cat,
                    "line" => 1,
                    "type" => 2,
                    "package" => $package,
                    "name" => $name2,
                    "lang" => $name3,
                    "lang2" => $desc_lang,
                    "desc" => $desc,
                    "price" => $priceVal,
                    "sync_price" => 0,
                    "sync_rate" => 0,
                    "min" => $apiService->min,
                    "sync_min" => 1,
                    "max" => $apiService->max,
                    "sync_max" => 1,
                    "speed" => '1',
                    "autotime" => $autotime,
                    "autopost" => $autopost,
                    "dripfeed" => $dripfeedVal,
                    "secret" => $secret,
                    "price_type" => 'normal',
                    "price_cal" => '',
                    "start_count" => 'none',
                    "instagram_private" => '2',
                    "refill_type" => $refillVal,
                    "refill_time" => 0,
                    "cancel_type" => $cancelVal,
                    "qty_increment" => $qty_increment,
                    "overflow_pct" => $overflow_pct,
                    "deny_duplicates" => $deny_duplicates,
                    "fix_amount" => $fix_amount,
                    "percentage" => $percentage
                );

                // Use debug wrapper so any DB error logs with parameters
                pdo_exec_debug($insert, $params, 'get_services_add:insert:package11');
            endif;
        endforeach;
        echo json_encode(["t" => "success", "m" => "Saved successfully", "s" => "success", "r" => site_url("admin/services"), "time" => 0]);
        exit;
    else:
        echo json_encode(["t" => "error", "m" => "Please select at least one service to add.", "s" => "error"]);
        exit;
    endif;
endif;

// =====================================================
// DELETE SERVICE
// =====================================================
if (route(2) == "delete"):
    if ($settings["guard_services_status"] == 2 && $settings["guard_system_status"] == 2) {
        if ($settings["guard_services_type"] == 2) {
            guardDeleteAllRoles();
        } elseif ($settings["guard_services_type"] == 1) {
            guardLogout();
        }
        if (isset($_REQUEST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Deletion blocked by the Guard security module.']);
        } else {
            header("Location:" . site_url("admin/services"));
        }
        exit();
    } else {
        $id = (int) route(3);

        // S-RT-03: a service referenced by orders must not be hard-deleted, otherwise
        // historical orders lose their service row/name (1,963/2,746 rows already do).
        // Disable it instead and leave the dependents (client prices/favorites) intact.
        $referencedStmt = $conn->prepare("SELECT 1 FROM orders WHERE service_id=:id LIMIT 1");
        $referencedStmt->execute(["id" => $id]);
        $isReferenced = (bool) $referencedStmt->fetchColumn();

        if ($isReferenced) {
            $disableStmt = $conn->prepare("UPDATE services SET service_type=1, api_servicetype=1 WHERE service_id=:id");
            $disableStmt->execute(["id" => $id]);
            logServiceUpdate($conn, $id, "", "disabled (order history)");
            $disabledMessage = "Service is referenced by orders and was disabled instead of deleted.";
            if (isset($_REQUEST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => $disabledMessage, 'disabled' => true]);
                exit();
            }
            $_SESSION["client"]["data"]["success"] = 1;
            $_SESSION["client"]["data"]["successText"] = $disabledMessage;
            header("Location:" . site_url("admin/services"));
            exit();
        }

        // Three dependent deletes: run them atomically so a mid-flight failure
        // cannot leave orphan clients_price / clients_service rows behind.
        $conn->beginTransaction();
        try {
            // Clean up related records first (clients_price, clients_service) to prevent orphans
            $deletePrice = $conn->prepare("DELETE FROM clients_price WHERE service_id = :id");
            $deletePrice->execute(["id" => $id]);
            $deleteFav = $conn->prepare("DELETE FROM clients_service WHERE service_id = :id");
            $deleteFav->execute(["id" => $id]);

            $delete = $conn->prepare("DELETE FROM services WHERE service_id=:id ");
            $delete->execute(array("id" => $id));

            $conn->commit();
            logServiceUpdate($conn, $id, "", "deleted");
        } catch (Throwable $e) {
            try { if ($conn->inTransaction()) { $conn->rollBack(); } } catch (Throwable $er2) {}
            error_log("[services] delete failed for service_id=$id: " . $e->getMessage());
            if (isset($_REQUEST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Service delete failed. Please try again.']);
                exit();
            }
            $_SESSION["client"]["data"]["error"] = 1;
            $_SESSION["client"]["data"]["errorText"] = "Service delete failed. Please try again.";
            header("Location:" . site_url("admin/services"));
            exit();
        }

        if (isset($_REQUEST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Service deleted successfully']);
            exit();
        }

        header("Location:" . site_url("admin/services"));
    }
endif;

// =====================================================
// DELETE CATEGORY (Single block)
// =====================================================
if (route(2) == "del_cate") {
    $id = route(3);

    // Reject deletion if category still has services
    $count = $conn->prepare("SELECT COUNT(*) FROM services WHERE category_id = :id");
    $count->execute(["id" => $id]);
    if ($count->fetchColumn() > 0) {
        if (isset($_REQUEST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Cannot delete category: it still contains services. Move or delete the services first.']);
            exit();
        }
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Cannot delete category: it still contains services.";
        header("Location:" . site_url("admin/services"));
        exit();
    }

    // Category row and its per-client secret grants must disappear together,
    // otherwise a failed second delete leaves orphan grants.
    $conn->beginTransaction();
    try {
        $delete = $conn->prepare("DELETE FROM categories WHERE category_id = :id");
        $delete->execute(["id" => $id]);

        // Drop per-client secret grants for this category so no orphans remain.
        $deleteGrants = $conn->prepare("DELETE FROM clients_category WHERE category_id = :id");
        $deleteGrants->execute(["id" => $id]);

        $conn->commit();
    } catch (Throwable $e) {
        try { if ($conn->inTransaction()) { $conn->rollBack(); } } catch (Throwable $er2) {}
        error_log("[services] del_cate failed for category_id=$id: " . $e->getMessage());
        if (isset($_REQUEST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Category delete failed. Please try again.']);
            exit();
        }
        $_SESSION["client"]["data"]["error"] = 1;
        $_SESSION["client"]["data"]["errorText"] = "Category delete failed. Please try again.";
        header("Location:" . site_url("admin/services"));
        exit();
    }

    if (isset($_REQUEST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Category deleted successfully']);
        exit();
    }

    header("Location:" . site_url("admin/services"));
    exit();
}

/*
 * (Removed erroneous <script> block that contained PHP helpers.)
 * If you need PHP helpers, define them here in PHP, not inside <script>.
 */

// Optional PHP helpers (not required by controller flow)
/*
function cache_get($key, $ttl, callable $cb) {
    $file = sys_get_temp_dir() . '/ajax_cache_' . md5($key);
    if (file_exists($file) && (filemtime($file) + $ttl > time())) {
        return unserialize(file_get_contents($file));
    }
    $data = $cb();
    file_put_contents($file, serialize($data));
    return $data;
}
function h($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
*/

// Optional: flush the output buffer for debugging
if (ob_get_level()) { ob_end_flush(); }

if ($action == "upload-category-icon"):
    // This is the new home for the upload logic
    header('Content-Type: application/json; charset=utf-8');
    $targetDir = null;
    try {
        $docRoot = dirname(__DIR__, 3);
        // Validate project root looks correct
        $targetDir = $docRoot . '/uploads/category-icons';
        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0755, true)) {
                $parentDir = dirname($targetDir);
                if (!is_writable($parentDir)) {
                    throw new RuntimeException('Cannot create upload directory.');
                }
                throw new RuntimeException('Failed to create upload directory.');
            }
        }
        if (!is_writable($targetDir)) {
            throw new RuntimeException('Upload directory is not writable.');
        }
        if (!isset($_FILES['file'])) {
            throw new RuntimeException('No file uploaded.');
        }
        $f = $_FILES['file'];
        if (!isset($f['error']) || is_array($f['error'])) {
            throw new RuntimeException('Invalid parameters.');
        }
        switch ($f['error']) {
            case UPLOAD_ERR_OK: break;
            case UPLOAD_ERR_NO_FILE: throw new RuntimeException('No file sent.');
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE: throw new RuntimeException('Exceeded filesize limit.');
            default: throw new RuntimeException('Unknown upload error.');
        }
        $maxBytes = 512 * 1024;
        if ((int)$f['size'] > $maxBytes) {
            throw new RuntimeException('File too large (max 512 KB).');
        }
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif'];
        if (!class_exists('finfo')) {
            throw new RuntimeException('Server cannot verify image type (fileinfo extension missing).');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($f['tmp_name']);
        $ext = $allowed[$mime] ?? null;
        if ($ext === null || @getimagesize($f['tmp_name']) === false) {
            throw new RuntimeException('Only PNG/JPG/GIF images are allowed.');
        }
        $slug = bin2hex(random_bytes(8));
        $filename = $slug . '.' . $ext;
        $path = $targetDir . '/' . $filename;
        if (!move_uploaded_file($f['tmp_name'], $path)) {
            throw new RuntimeException('Failed to save file.');
        }
        $url = rtrim(site_url(), '/') . '/uploads/category-icons/' . rawurlencode($filename);

        // Save to files table
        $stmt = $conn->prepare("INSERT INTO files (link, `date`) VALUES (:link, :date)");
        $stmt->execute(['link' => $url, 'date' => date('Y-m-d H:i:s')]);

        echo json_encode(['ok' => true, 'url' => $url]);
    } catch (Throwable $e) {
        error_log('Upload script error: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'msg' => ($e instanceof RuntimeException) ? $e->getMessage() : 'Upload failed.']);
    }
    exit;
endif;

if ($action == "list-category-icons"):
    header('Content-Type: application/json; charset=utf-8');
    try {
        // Fetch from DB
        $stmt = $conn->prepare("SELECT link FROM files ORDER BY `date` DESC");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // If DB is empty or you want to fallback/sync with file system (optional, but requested behavior is DB)
        // We will return what's in DB.
        echo json_encode(['files' => $rows]);
    } catch (Throwable $e) {
        error_log('List icons error: ' . $e->getMessage());
        echo json_encode(['files' => [], 'error' => $e->getMessage()]);
    }
    exit;
endif;
