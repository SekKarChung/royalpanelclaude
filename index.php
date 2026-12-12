<?php

// RoyalPanel requires PHP 8.2+ (composer.json). Fail with a readable message
// instead of the Composer platform fatal on older runtimes.
if (PHP_VERSION_ID < 80200) {
    http_response_code(503);
    header("Content-Type: text/plain; charset=utf-8");
    exit("RoyalPanel requires PHP 8.2 or newer. This server runs PHP " . PHP_VERSION . ".");
}

// Theme builder preview snapshots must respond byte-exact. The bootstrap
// includes may emit stray whitespace, so the preview branch below runs
// inside an output buffer that is discarded before the snapshot is echoed.
if (isset($_GET["bld_preview"]) && !ob_get_level()) {
    ob_start();
}

if (!headers_sent()) {
    // CSP: Enforcing (no longer Report-Only). unsafe-eval removed.
    // TODO: Phase out unsafe-inline by migrating inline scripts to nonce-based or external files.
    // Language widget hosts (translate.google.com / translate.googleapis.com /
    // translate-pa.googleapis.com, plus www.gstatic.com for its stylesheet and the
    // translate.googleapis.com XHR) and static.getbutton.io for the enabled GetButton
    // integration. Each host was added only after the browser reported it blocked.
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://www.google.com https://www.gstatic.com https://translate.google.com https://translate.googleapis.com https://translate-pa.googleapis.com https://static.getbutton.io https://code.jquery.com https://cdn.jsdelivr.net https://maxcdn.bootstrapcdn.com https://kit.fontawesome.com https://cdnjs.cloudflare.com https://gitcdn.github.io https://unpkg.com https://cdn.datatables.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://www.gstatic.com https://cdn.jsdelivr.net https://maxcdn.bootstrapcdn.com https://cdnjs.cloudflare.com https://netdna.bootstrapcdn.com https://cdn.datatables.net https://gitcdn.github.io; font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net https://maxcdn.bootstrapcdn.com https://cdnjs.cloudflare.com https://kurumedya.com https://ka-f.fontawesome.com; img-src 'self' data: *; connect-src 'self' https://kit.fontawesome.com https://ka-f.fontawesome.com https://translate.googleapis.com https://www.google.com; frame-src 'self' https://www.google.com;");
}

// ------------------------------------------------------------------
// Public uploads (builder pictures, brand images, category icons)
// The production web root is public/, which cannot serve the runtime
// files under /uploads directly, so they are delivered here with a
// strict image whitelist. Never serves PHP or unknown file types.
// ------------------------------------------------------------------
if (
    isset($_SERVER["REQUEST_URI"]) &&
    stripos((string) $_SERVER["REQUEST_URI"], "/uploads/") === 0
) {
    $uploadRel = explode(
        "?",
        rawurldecode((string) substr((string) $_SERVER["REQUEST_URI"], 9)),
        2,
    )[0];
    $uploadRel = str_replace("\\", "/", $uploadRel);
    $uploadExt = strtolower((string) pathinfo($uploadRel, PATHINFO_EXTENSION));
    $uploadTypes = [
        "png" => "image/png",
        "jpg" => "image/jpeg",
        "jpeg" => "image/jpeg",
        "gif" => "image/gif",
        "webp" => "image/webp",
        "ico" => "image/x-icon",
    ];
    $uploadPath = __DIR__ . "/uploads/" . ltrim($uploadRel, "/");
    // Only the public image folders (same as docker/nginx.conf). Ticket
    // attachments under uploads/tickets/ are private and served by tickets.php.
    if (
        preg_match('~\A/?(?:builder|category-icons)/[A-Za-z0-9_-]+\.[A-Za-z]+\z~', $uploadRel) &&
        strpos($uploadRel, "..") === false &&
        strpos($uploadRel, "\0") === false &&
        isset($uploadTypes[$uploadExt]) &&
        is_file($uploadPath)
    ) {
        if (!headers_sent()) {
            header("Content-Type: " . $uploadTypes[$uploadExt]);
            header("X-Content-Type-Options: nosniff");
            header("Cache-Control: public, max-age=604800");
            header("Content-Length: " . (string) filesize($uploadPath));
        }
        readfile($uploadPath);
        exit();
    }
    http_response_code(404);
    exit();
}

// Required files and autoloaders
require_once __DIR__ . "/core/lib/autoload.php";
require_once __DIR__ . "/int/int.php";

// HSTS: only trust X-Forwarded-Proto from configured proxies (see int/int.php).
if (!empty($isHttps) && !headers_sent()) {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains; preload");
}
// Google dependencies are provided by the root managed autoloader.
require_once __DIR__ . "/core/lib/menu_registry.php";

// Theme builder preview snapshots (F05): a preview token resolves to an
// immutable inert document and exits BEFORE client controllers, request
// logging or session-driven draft branches run. Tokens are not client login
// credentials and never activate draft rendering on any other route.
if (array_key_exists("bld_preview", $_GET)) {
    $previewMethod = $_SERVER["REQUEST_METHOD"] ?? "GET";
    $previewStatus = 200;
    $previewBody = "";

    if (!is_string($_GET["bld_preview"])) {
        $previewStatus = 404;
        $previewBody =
            "<!DOCTYPE html><html><head><title>Not Found</title></head><body><h1>Not Found</h1></body></html>";
    } elseif ($previewMethod !== "GET" && $previewMethod !== "HEAD") {
        $previewStatus = 405;
        $previewBody =
            "<!DOCTYPE html><html><head><title>Method Not Allowed</title></head><body><h1>Method Not Allowed</h1></body></html>";
        if (!headers_sent()) {
            header("Allow: GET, HEAD");
        }
    } else {
        $previewSnapshot = null;
        try {
            require_once __DIR__ . "/core/lib/theme_builder_preview_link.php";
            // $conn is PDO or the app's LoggedPDO wrapper; both expose prepare().
            if (is_object($conn ?? null)) {
                $previewSnapshot = themeBuilderPreviewSnapshotFind(
                    $conn,
                    (string) $_GET["bld_preview"],
                );
            }
        } catch (Throwable $previewError) {
            $previewStatus = 503;
            $previewBody =
                "<!DOCTYPE html><html><head><title>Preview Unavailable</title></head><body><h1>Preview Unavailable</h1></body></html>";
        }
        if ($previewStatus === 200 && $previewSnapshot === null) {
            $previewStatus = 404;
            $previewBody =
                "<!DOCTYPE html><html><head><title>Preview Expired</title></head><body><h1>Preview expired or unavailable</h1></body></html>";
        }
        if ($previewStatus === 200) {
            $previewBody = (string) ($previewSnapshot["document_html"] ?? "");
        }
    }

    if ($previewStatus === 200) {
        if (ob_get_level() > 0) {
            // Drop bootstrap whitespace so the snapshot is byte-identical.
            ob_end_clean();
        }
        if (!headers_sent()) {
            header("Content-Type: text/html; charset=utf-8");
            header("Cache-Control: no-store, private");
            header("X-Robots-Tag: noindex, nofollow");
            header("Referrer-Policy: no-referrer");
            // Strict CSP only for snapshot documents; the theme cannot
            // override it because this branch exits before theme rendering.
            header(
                "Content-Security-Policy: default-src 'none'; script-src 'none'; connect-src 'none'; form-action 'none'; object-src 'none'; frame-src 'none'; base-uri 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:; frame-ancestors 'self'",
            );
        }
        http_response_code(200);
        if ($previewMethod === "GET") {
            echo $previewBody;
        }
        exit();
    }

    if (!headers_sent()) {
        header("Content-Type: text/html; charset=utf-8");
        header("Cache-Control: no-store, private");
        header("X-Robots-Tag: noindex, nofollow");
        header("Referrer-Policy: no-referrer");
    }
    http_response_code($previewStatus);
    if ($previewMethod !== "HEAD") {
        echo $previewBody;
    }
    exit();
}

// ------------------------------------------------------------------
// Request-level logging for frontend entry point
// ------------------------------------------------------------------
$requestStartTime = microtime(true);
$requestUri = $_SERVER["REQUEST_URI"] ?? "unknown";
$requestMethod = $_SERVER["REQUEST_METHOD"] ?? "unknown";

Logger::info(
    "Frontend request started",
    [
        "uri" => $requestUri,
        "method" => $requestMethod,
        "query" => $_GET,
        "agent" => substr($_SERVER["HTTP_USER_AGENT"] ?? "", 0, 255),
        "ip" => $_SERVER["REMOTE_ADDR"] ?? "unknown",
    ],
    "app",
);

use PHPMailer\PHPMailer\PHPMailer;

$mail = new PHPMailer();

// Ensure these variables are defined (they may be set via your autoloads or configuration)
$settings = $settings ?? [];
$user = $user ?? [];
$conn = $conn ?? null;
$twig = $twig ?? null; // Twig instance (assumed to be created earlier)

// The session is started and configured once in int/int.php (cookie lifetime,
// SameSite, Secure). Do not reconfigure it here: a second config would be
// silently ignored or contradict the first.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_SESSION["neira_userlogin"] = $_SESSION["neira_userlogin"] ?? false;
$_SESSION["data"] = $_SESSION["data"] ?? [];
$_SESSION["lang"] = $_SESSION["lang"] ?? "";
$_SESSION["referral"] = $_SESSION["referral"] ?? null;
$_SESSION["kashier_code"] = $_SESSION["kashier_code"] ?? "";

// -------------------------------
// Process the Request URI and GET parameters
// -------------------------------
$first_route = explode("?", $_SERVER["REQUEST_URI"]);
$gets = [];
if (isset($first_route[1])) {
    $gets = explode("&", $first_route[1]);
}
foreach ($gets as $get) {
    $parts = explode("=", $get, 2);
    if (count($parts) == 2) {
        $key = urldecode($parts[0]);
        $val = urldecode($parts[1]);
        $_GET[$key] = $val;
    }
}
$routes = array_filter(explode("/", $first_route[0]));
$route = [];
foreach ($routes as $index => $value) {
    // Note: this creates negative indices for the first element.
    $route[$index - 1] = $value;
}
$requestedRouteSlug = $route[0] ?? null;

// Retrieve settings with null coalescing to avoid notices
$cr_onn = $settings["cr_onn"] ?? "";
$google = $settings["google"] ?? "";

// -------------------------------
// Language selection
// -------------------------------
if (
    isset($_GET["lang"]) &&
    $_GET["lang"] &&
    (!isset($user["auth"]) || $user["auth"] != 1)
) {
    // SECURITY: Validate lang against installed languages before including file
    $requestedLang = trim($_GET["lang"]);
    $langValid = false;
    if (preg_match('/^[a-zA-Z0-9_-]+$/', $requestedLang)) {
        $langStmt = $conn->prepare(
            "SELECT COUNT(*) FROM languages WHERE language_code = :code"
        );
        $langStmt->execute(["code" => $requestedLang]);
        $langValid = (int)$langStmt->fetchColumn() > 0;
    }
    if ($langValid) {
        unset($_SESSION["lang"]);
        $_SESSION["lang"] = $requestedLang;
        include "core/language/" . $requestedLang . ".php";
    } else {
        $_SESSION["lang"] = "en";
        include "core/language/en.php";
    }
    $selectedLang = $_SESSION["lang"];
    header("Location:" . site_url());
    exit();
} else {
    if (
        !empty($_SESSION["lang"]) &&
        (!isset($user["auth"]) || $user["auth"] != 1)
    ) {
        $language = $_SESSION["lang"];
    } elseif (!isset($user["auth"]) || $user["auth"] != 1) {
        $stmt = $conn->prepare(
            "SELECT * FROM languages WHERE default_language=:default",
        );
        $stmt->execute(["default" => 1]);
        $langRow = $stmt->fetch(PDO::FETCH_ASSOC);
        $language = $langRow["language_code"] ?? "en";
    } else {
        if (
            getRow([
                "table" => "languages",
                "where" => ["language_code" => $user["lang"]],
            ])
        ) {
            $language = $user["lang"];
        } else {
            $stmt = $conn->prepare(
                "SELECT * FROM languages WHERE default_language=:default",
            );
            $stmt->execute(["default" => 1]);
            $langRow = $stmt->fetch(PDO::FETCH_ASSOC);
            $language = $langRow["language_code"] ?? "en";
        }
    }
    include "core/language/" . $language . ".php";
    $selectedLang = $language;
}

// -------------------------------
// Determine the current route and route type
// -------------------------------
if (!isset($route[0]) && $_SESSION["neira_userlogin"] == true) {
    $route[0] = "neworder";
    $routeType = 0;
} elseif (!isset($route[0]) && $_SESSION["neira_userlogin"] == false) {
    $route[0] = "auth";
    $routeType = 1;
} elseif ($route[0] == "auth" && $_SESSION["neira_userlogin"] == false) {
    $routeType = 1;
} else {
    $routeType = 0;
}

// The admin panel always operates in the base currency configured in Settings.
// A client's optional display-currency session must never leak into admin pages.
if (($route[0] ?? '') === 'admin') {
    $adminCurrencyStmt = $conn->prepare(
        "SELECT * FROM currency WHERE id=:id AND status='1' AND nouse='2' AND value>0 LIMIT 1"
    );
    $adminCurrencyStmt->execute(['id' => (int)($settings['site_currency'] ?? 0)]);
    $adminBaseCurrency = $adminCurrencyStmt->fetch(PDO::FETCH_ASSOC);
    if ($adminBaseCurrency) {
        $currency = $adminBaseCurrency;
        if ($user !== false) {
            $user['balance_display'] = function_exists('balanceFormat')
                ? balanceFormat((float)($user['balance'] ?? 0))
                : number_format((float)($user['balance'] ?? 0), 2, '.', '');
        }
    }
}

// -------------------------------
// Process theme selection if applicable
// -------------------------------
if (function_exists("route") && route(0) == "select-theme") {
    if (
        !countRow([
            "table" => "themes",
            "where" => ["theme_dirname" => route(1)],
        ])
    ) {
        header("Location:" . site_url());
        exit();
    }
    $_SESSION["theme"] = route(1);
    header("Location:" . site_url());
    exit();
}

// -------------------------------
// Referral processing
// -------------------------------
if (function_exists("route") && route(0) == "ref") {
    $ref = route(1);
    if ($ref) {
        $refStmt = $conn->prepare(
            "SELECT * FROM clients WHERE referral_code=:code",
        );
        $refStmt->execute(["code" => $ref]);
        $refCount = $refStmt->rowCount();

        if (!isset($_SESSION["referral"])) {
            $rowStmt = $conn->prepare(
                "SELECT * FROM clients WHERE referral_code=:code",
            );
            $rowStmt->execute(["code" => $ref]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $update = $conn->prepare(
                    "UPDATE clients SET total_click=:click WHERE referral_code=:code",
                );
                $update->execute([
                    "code" => $ref,
                    "click" => ($row["total_click"] ?? 0) + 1,
                ]);
            }
        }
        if ($refCount) {
            $_SESSION["referral"] = $ref;
        }
    }
    header("Location:" . site_url());
    exit();
}

// -------------------------------
// Check if the requested controller file exists; if not, use 404
// -------------------------------
royalpanel_menu_sync_system_rows($conn);

if (!file_exists(controller($route[0]))) {
    $customPageStmt = $conn->prepare("SELECT * FROM pages WHERE page_get = :slug");
    $customPageStmt->execute(["slug" => $route[0]]);
    $customPage = $customPageStmt->fetch(PDO::FETCH_ASSOC);

    if ($customPage) {
        $route[0] = "custom";
    } else {
        // Check if a non-system custom menu item exists for this tag.
        // Custom menu items without a dedicated controller or page
        // still need to resolve to the custom template so they don't 404.
        $menuCheckStmt = $conn->prepare(
            "SELECT * FROM menu WHERE tag = :tag AND edit = 0 LIMIT 1"
        );
        $menuCheckStmt->execute(["tag" => $route[0]]);
        $menuCheck = $menuCheckStmt->fetch(PDO::FETCH_ASSOC);
        if (
            $menuCheck &&
            !royalpanel_menu_is_system_tag((string) ($menuCheck["tag"] ?? ""))
        ) {
            $route[0] = "custom";
        } else {
            Logger::warn(
                "Route not found, falling back to 404",
                [
                    "route" => $route[0],
                    "uri" => $requestUri,
                ],
                "app",
            );
            $route[0] = "404";
        }
    }
}

$resolvedMenuTag = royalpanel_menu_resolve_active_tag(
    $route,
    $requestedRouteSlug,
    !empty($_SESSION["neira_userlogin"]),
);
$managedMenuRow = royalpanel_menu_fetch_by_tag($conn, $resolvedMenuTag);
if (
    $managedMenuRow &&
    !royalpanel_menu_is_enabled_for_audience(
        $managedMenuRow,
        !empty($_SESSION["neira_userlogin"]) ? "auth" : "guest",
    )
) {
    header("Location:" . site_url(""));
    exit();
}

// -------------------------------
// Get client IP (assuming GetIP() is defined)
// -------------------------------
$ip = GetIP();

// -------------------------------
// Maintenance mode check
// -------------------------------
if (
    function_exists("route") &&
    route(0) != "admin" &&
    route(0) != "otp" &&
    ($settings["site_maintenance"] ?? 0) == 1
) {
    Logger::warn(
        "Maintenance mode active - blocking request",
        [
            "route" => $route[0] ?? "",
            "uri" => $requestUri,
        ],
        "app",
    );
    include "core/temp/maintenance.php";
    die();
}

// -------------------------------
// Set additional site options from settings
// -------------------------------
$serviceList = ($settings["service_list"] ?? 0) == 2 ? 1 : 0;
$registerPage = ($settings["register_page"] ?? 0) == 2 ? 1 : 0;

// -------------------------------
// Require the controller file (which now only prepares data)
// -------------------------------
require controller($route[0]);
// (Your controller file—for example, massorder.php—should prepare data and assign it to $GLOBALS['controllerData'])

// -------------------------------
// Set recaptcha flag if available
// -------------------------------
$captcha = in_array((string) ($route[0] ?? ''), ['resetpassword', 'signup'], true)
    ? ((int) ($settings['recaptcha'] ?? 1) === 2 && !empty($settings['recaptcha_key']))
    : isset($_SESSION["recaptcha"]);

// -------------------------------
// Menu and module availability
// -------------------------------
// Make sure every system menu row exists and locked rows are forced visible
// (sync is otherwise only triggered from the admin pages).
royalpanel_menu_sync_system_rows($conn);
$menuRowsStmt = $conn->query("SELECT * FROM menu WHERE edit = 0 ORDER BY menu_order ASC");
$menuRowsRaw = $menuRowsStmt ? $menuRowsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
$menuRowsByTag = [];
foreach ($menuRowsRaw as $row) {
    $tag = (string) ($row["tag"] ?? "");
    if ($tag !== "" && !isset($menuRowsByTag[$tag])) {
        $menuRowsByTag[$tag] = $row;
    }
}
$menuRows = array_values($menuRowsByTag);
$isGuest = $_SESSION["neira_userlogin"] != 1;

// Blog Menu: Determine blog page status based on user login and menu settings
$blogMenu = $menuRowsByTag["blog"] ?? [];

if ($isGuest) {
    $blogPage =
        countRow(["table" => "blogs"]) > 0 &&
        isset($blogMenu["status"]) &&
        $blogMenu["status"] == 2
            ? true
            : false;
} else {
    $blogPage =
        countRow(["table" => "blogs"]) > 0 &&
        isset($blogMenu["public"]) &&
        $blogMenu["public"] == 2
            ? true
            : false;
}

// -------------------------------
// API Menu
// -------------------------------
$apiMenu = $menuRowsByTag["api"] ?? [];
if ($isGuest) {
$apiPage = isset($apiMenu["status"]) && $apiMenu["status"] == 2 ? true : false;
} else {
$apiPage = isset($apiMenu["public"]) && $apiMenu["public"] == 2 ? true : false;
}

// -------------------------------
// FAQ Menu
// -------------------------------
$faqMenu = $menuRowsByTag["faq"] ?? [];
if ($isGuest) {
$faqPage = isset($faqMenu["status"]) && $faqMenu["status"] == 2 ? true : false;
} else {
$faqPage = isset($faqMenu["public"]) && $faqMenu["public"] == 2 ? true : false;
}

// -------------------------------
// Terms Menu
// -------------------------------
$termsMenu = $menuRowsByTag["terms"] ?? [];
if ($isGuest) {
$termsPage = isset($termsMenu["status"]) && $termsMenu["status"] == 2 ? true : false;
} else {
$termsPage = isset($termsMenu["public"]) && $termsMenu["public"] == 2 ? true : false;
}

// -------------------------------
// Updates Module Menu
// -------------------------------
$moduleStatusStmt = $conn->prepare(
    "SELECT id, status FROM modules WHERE id IN (8, 12, 13, 14)",
);
$moduleStatusStmt->execute();
$moduleStatus = [];
foreach ($moduleStatusStmt->fetchAll(PDO::FETCH_ASSOC) as $moduleRow) {
    $moduleStatus[(int) $moduleRow["id"]] = (int) $moduleRow["status"];
}
$updatesPage = ($moduleStatus[8] ?? 0) === 2;
$completedOrdersPage = ($moduleStatus[12] ?? 0) === 2;
$scheduledOrdersPage = ($moduleStatus[13] ?? 0) === 2;
$massOrderFormatterPage = ($moduleStatus[14] ?? 0) === 2;

// -------------------------------
// Dynamic Menu Export (reuses the same rows fetched above)
// -------------------------------
$allDynamicMenus = $menuRowsRaw;

$activeDynamicMenus = [];
foreach ($allDynamicMenus as $m) {
    $isActive = false;
    if ($_SESSION["neira_userlogin"] != 1) {
        if (isset($m["status"]) && $m["status"] == 2) {
            $isActive = true;
        }
    } else {
        if (isset($m["public"]) && $m["public"] == 2) {
            $isActive = true;
        }
    }

    // Prevent unpopulated blog checks from overriding the strict blogPage check above
    if ($m["tag"] == "blog" && countRow(["table" => "blogs"]) == 0) {
        $isActive = false;
    }

    if ($isActive) {
        $activeDynamicMenus[] = [
            "name" => $m["name"],
            "tag" => $m["tag"],
            "url" => site_url($m["tag"]),
            "icon_class" => royalpanel_menu_sanitize_icon_class(
                $m["icon_class"] ?? ""
            ),
        ];
    }
}

$activeDynamicMenus = array_values(array_filter($activeDynamicMenus, function (array $menu): bool {
    return !royalpanel_menu_is_system_tag((string) ($menu["tag"] ?? ""));
}));

// -------------------------------
// Set active menu (using route function if available)
// -------------------------------
$active_menu = function_exists("route") ? route(0) : "";
$active_menu = royalpanel_menu_resolve_active_tag(
    $route,
    $requestedRouteSlug,
    !empty($_SESSION["neira_userlogin"]),
);

// -------------------------------
// If not in admin or ajax mode, load additional site data and render template
// -------------------------------
if (
    function_exists("route") &&
    route(0) != "admin" &&
    route(0) != "ajax_data"
) {
    // Languages list
    $langStmt = $conn->prepare(
        "SELECT * FROM languages WHERE language_type=:type",
    );
    $langStmt->execute(["type" => 2]);
    $languages = $langStmt->fetchAll(PDO::FETCH_ASSOC);
    $languagesL = [];
    foreach ($languages as $language) {
        $l = [];
        $l["name"] = $language["language_name"] ?? "";
        $l["code"] = $language["language_code"] ?? "";
        if (
            isset($_SESSION["lang"]) &&
            $_SESSION["lang"] == ($language["language_code"] ?? "")
        ) {
            $l["active"] = 1;
        } elseif (
            empty($_SESSION["lang"]) &&
            ($language["default_language"] ?? 0) == 1
        ) {
            $l["active"] = $language["default_language"];
            $_SESSION["lang"] = $language["language_code"] ?? "";
        } else {
            $l["active"] = 0;
        }
        $languagesL[] = $l;
    }

    // Currencies list
    $currStmt = $conn->prepare(
        "SELECT * FROM currency WHERE status=:status AND nouse='2' AND value>0 ORDER BY CASE WHEN id=:site_currency THEN 0 ELSE 1 END, sort_order ASC, name ASC",
    );
    $currStmt->execute([
        "status" => 1,
        "site_currency" => $settings["site_currency"] ?? 0,
    ]);
    $currencies = $currStmt->fetchAll(PDO::FETCH_ASSOC);
    $currenciesL = [];
    foreach ($currencies as $curr) {
        $l = [];
        $l["name"] = $curr["name"] ?? "";
        $l["id"] = $curr["id"] ?? "";
        $currenciesL[] = $l;
    }

    // Themes list
    $themeStmt = $conn->prepare("SELECT * FROM themes");
    $themeStmt->execute();
    $themes = $themeStmt->fetchAll(PDO::FETCH_ASSOC);
    $themesL = [];
    foreach ($themes as $thm) {
        $l = [];
        $l["name"] = $thm["theme_name"] ?? "";
        $l["dirname"] = $thm["theme_dirname"] ?? "";
        $themesL[] = $l;
    }

    // Set default template directory if not set already
    $templateDir =
        $templateDir ??
        (function_exists("route") ? route($routeType) : "default");

    if (function_exists("account_debug")) {
        account_debug("Index.php TemplateDir: " . $templateDir);
    }
    if ($templateDir == "login") {
        $contentGet = "login";
    } else {
        $contentGet = $templateDir;
    }

    // Get page content
    $contentStmt = $conn->prepare("SELECT * FROM pages WHERE page_get=:get");
    $contentStmt->execute(["get" => $contentGet]);
    $pageContent = $contentStmt->fetch(PDO::FETCH_ASSOC);
    $content = $pageContent["page_content"] ?? "";

    // Get the next auto-increment value from orders table
    $sql = "SHOW TABLE STATUS LIKE 'orders'";
    $result = $conn->query($sql);
    $row = $result ? $result->fetch(PDO::FETCH_ASSOC) : null;
    $current_auto_increment_value = $row["Auto_increment"] ?? 0;
    $ordersCount = $current_auto_increment_value;

    $headerCode = ""; // Initialize to an empty string to prevent PHP warnings

    // Menus: choose based on user authentication status
    if (($user["auth"] ?? 0) == 1) {
        $menusStmt = $conn->prepare(
            "SELECT * FROM menus WHERE visible=:visible ORDER BY menu_line ASC",
        );
        $menusStmt->execute(["visible" => "Internal"]);
        $menus = $menusStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $menusStmt = $conn->prepare(
            "SELECT * FROM menus WHERE visible=:visible ORDER BY menu_line ASC",
        );
        $menusStmt->execute(["visible" => "External"]);
        $menus = $menusStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $menuslug = isset($menus[0]["slug"]) ? $menus[0]["slug"] : "";

    // Set defaults for variables used in the template rendering
    $currency = $currency ?? "";
    $stylesheet = $stylesheet ?? ["stylesheets" => [], "scripts" => []];
    $resetStep = $resetStep ?? "";
    $resetToken = $resetToken ?? "";
    $resetPage = $resetPage ?? "";
    $panelSelling = $panelSelling ?? false;
    $ticketPage = $ticketPage ?? false;
    $categories = $categories ?? [];
    $error = $error ?? "";
    $errorText = $errorText ?? "";
    $success = $success ?? "";
    $resetType = $resetType ?? "";
    $successText = $successText ?? "";
    $title = $title ?? "Default Title";
    $avarageTime = $avarageTime ?? 0;
    $paginationArr = $paginationArr ?? [];
    $blogList = $blogList ?? [];
    $languageArray = $languageArray ?? [];
    $timezones = $timezones ?? [];
    $khalti_code = $khalti_code ?? "";
    $success_msg = $success_msg ?? "";
    $error_msg = $error_msg ?? "";
    $ticketList = $ticketList ?? [];
    $messageList = $messageList ?? [];
    $methodList = $methodList ?? [];
    $lastPaymentsList = $lastPaymentsList ?? [];
    $bankPayment = $bankPayment ?? ["method_type" => ""];
    $bankPaymentsEnabled = $bankPaymentsEnabled ?? false;
    $bankList = $bankList ?? [];
    $newsList = $newsList ?? [];
    $ordersList = $ordersList ?? [];

    // Apply published visual-builder layouts before rendering any Twig page.
    $applyBuilderLayout = function (array $finalData, string $templateDir) use (
        $conn,
        $twig,
        $user,
        $settings,
        $currency,
        $categories,
        $newsList,
        $requestedRouteSlug,
    ): array {
        $themeName = defined("THEME")
            ? THEME
            : $settings["site_theme"] ?? "Perfect";

        require_once __DIR__ . "/core/lib/theme_builder_pages.php";
        $templateToPageSlug = themeBuilderTemplateToSlug();

        $fetchPublishedLayout = function (string $pageSlug) use (
            $conn,
            $themeName,
        ): ?array {
            $pageSlug = themeBuilderNormalizePageSlug($pageSlug);
            $layoutStatusSql = "status = 'published'";
            $layoutOrderSql = "updated_at DESC, id DESC";
            $stmt = $conn->prepare(
                "SELECT layout_json
                 FROM theme_layouts
                 WHERE theme_name = :theme_name
                   AND page_slug = :page_slug
                   AND " . $layoutStatusSql . "
                 ORDER BY " . $layoutOrderSql . "
                 LIMIT 1",
            );
            $stmt->execute([
                "theme_name" => $themeName,
                "page_slug" => $pageSlug,
            ]);
            $layoutJson = $stmt->fetchColumn();
            if (!is_string($layoutJson) || trim($layoutJson) === "") {
                return null;
            }

            $layout = json_decode($layoutJson, true);
            if (!is_array($layout)) {
                return null;
            }

            $layoutPage = themeBuilderNormalizePageSlug(
                $layout["bld-page"] ?? $pageSlug,
            );

            if (
                !themeBuilderIsRuntimeLayoutSupported($layout) ||
                $layoutPage !== $pageSlug
            ) {
                return null;
            }

            return $layout;
        };

        $builderServices = [];
        foreach ($finalData["serviceCategory"] ?? [] as $category) {
            foreach ($category["services"] ?? [] as $service) {
                $builderServices[] = array_merge(
                    [
                        "category_name" => $category["category_name"] ?? "",
                        "category_icon" => $category["category_icon"] ?? "",
                    ],
                    $service,
                );
            }
        }

        $rendererData = [
            "user" => $user ?? [],
            "site" => $settings ?? [],
            "balance" => $user["balance_display"] ?? balanceFormat($user["u_balance"] ?? 0),
            "currency" => $currency ?? "",
            "total_spent" => $finalData["total_spent"] ?? 0,
            "active_orders" => $finalData["active_orders"] ?? 0,
            "total_orders" => $finalData["total_orders"] ?? 0,
            "_recent_orders" => $finalData["orders"] ?? [],
            "_services" => $builderServices,
            "_faq_items" => $finalData["faqList"] ?? themeBuilderFallbackFaqItems(),
            "_news_items" => $newsList ?? [],
            "categories" => $categories ?? [],
        ];

        $builderThemeColors = [];
        try {
            $themeSettingsStmt = $conn->prepare(
                "SELECT color_vars_json
                             FROM theme_builder_theme_settings
                             WHERE theme_name=:theme
                               AND status = 'published'
                             LIMIT 1",
            );
            $themeSettingsStmt->execute(["theme" => $themeName]);
            $themeSettingsJson = $themeSettingsStmt->fetchColumn();
            if (is_string($themeSettingsJson) && $themeSettingsJson !== "") {
                $decodedThemeColors = json_decode($themeSettingsJson, true);
                if (is_array($decodedThemeColors)) {
                    $builderThemeColors = $decodedThemeColors;
                }
            }
        } catch (Throwable $e) {
            error_log(
                "[builder] Failed to load theme colors: " . $e->getMessage(),
            );
        }

        if (!$builderThemeColors) {
            $legacySlug =
                $route[0] === "custom"
                    ? themeBuilderResolvePageSlug($requestedRouteSlug)
                    : themeBuilderResolvePageSlug($templateDir);
            $legacyLayout = $legacySlug !== null
                ? $fetchPublishedLayout($legacySlug)
                : null;
            $legacyColorVars = is_array($legacyLayout)
                ? $legacyLayout["bld-color-vars"] ?? []
                : [];
            if (is_array($legacyColorVars)) {
                $builderThemeColors = $legacyColorVars;
            }
        }

        $finalData["builder_sections"] = [];
        $finalData["builder_header_sections"] = [];
        $finalData["builder_footer_sections"] = [];
        $finalData["builder_node_overrides"] = [];
        $finalData["builder_header_node_overrides"] = [];
        $finalData["builder_footer_node_overrides"] = [];
        $finalData["builder_css"] = "";
        $builderCssParts = [];

        try {
            require_once __DIR__ . "/core/lib/layout_renderer.php";

            $builderCssParts = [
                renderBuilderThemeColorCss($builderThemeColors),
                renderBuilderThemeStyleExtras($builderThemeColors),
            ];

            if (!function_exists("renderBuilderSectionFragments")) {
                throw new RuntimeException(
                    "renderBuilderSectionFragments is not defined after loading core/lib/layout_renderer.php",
                );
            }

            $pageSlug =
                $route[0] === "custom"
                    ? themeBuilderResolvePageSlug($requestedRouteSlug)
                    : themeBuilderResolvePageSlug($templateDir);
            if ($pageSlug === null && $templateDir !== "custom") {
                // Keep any legacy non-builder render path; never silently
                // fall back to the dashboard (F02).
                $pageSlug = null;
            }
            if ($pageSlug !== null) {
                $contentLayout = $fetchPublishedLayout($pageSlug);
            } else {
                $contentLayout = null;
            }
            if ($contentLayout !== null) {
                $finalData["builder_sections"] = renderBuilderSectionFragments(
                    $contentLayout,
                    $rendererData,
                    $twig,
                );
                $finalData[
                    "builder_node_overrides"
                ] = renderBuilderNodeOverrides($contentLayout);
                $builderCssParts[] = renderBuilderLayoutCss($contentLayout);
            }

            // Header layout
            $headerLayout = $fetchPublishedLayout("header");
            if ($headerLayout !== null) {
                $finalData[
                    "builder_header_sections"
                ] = renderBuilderSectionFragments(
                    $headerLayout,
                    $rendererData,
                    $twig,
                );
                $finalData[
                    "builder_header_node_overrides"
                ] = renderBuilderNodeOverrides($headerLayout);
                $builderCssParts[] = renderBuilderLayoutCss($headerLayout);
            }

            // Footer layout
            $footerLayout = $fetchPublishedLayout("footer");
            if ($footerLayout !== null) {
                $finalData[
                    "builder_footer_sections"
                ] = renderBuilderSectionFragments(
                    $footerLayout,
                    $rendererData,
                    $twig,
                );
                $finalData[
                    "builder_footer_node_overrides"
                ] = renderBuilderNodeOverrides($footerLayout);
                $builderCssParts[] = renderBuilderLayoutCss($footerLayout);
            }

            $finalData["builder_css"] = implode(
                "\n",
                array_values(
                    array_unique(
                        array_filter(
                            $builderCssParts,
                            static fn($css) => trim((string) $css) !== "",
                        ),
                    ),
                ),
            );
        } catch (Throwable $e) {
            if (class_exists("Logger")) {
                Logger::warn("Builder layout render skipped", [
                    "theme" => $themeName,
                    "template" => $templateDir,
                    "error" => $e->getMessage(),
                ]);
            }
        }

        return $finalData;
    };

    // -------------------------------
    // Render the Twig template
    // -------------------------------
    // Merge any data prepared by the controller (for example, from massorder.php)
    $controllerData = $GLOBALS["controllerData"] ?? [];

    // Fetch invoice module status for use in payment history
    $invoiceModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 11 LIMIT 1");
    $invoiceModuleQuery->execute();
    $invoiceModule = $invoiceModuleQuery->fetch(PDO::FETCH_ASSOC);
    $invoices_active = $invoiceModule ? (int)$invoiceModule["status"] : 1;

    if (
        $_SESSION["neira_userlogin"] != 1 ||
        ($user["client_type"] ?? 1) == 1 ||
        isset($_GET["preview_theme"])
    ) {
        $guestMenuAvailability = [
            "login" => true,
            "signup" => $registerPage == 1,
            "services" => (int) ($settings["service_list"] ?? 0) !== 1,
            "faq" => $faqPage,
            "blog" => $blogPage,
            "terms" => $termsPage,
            "api" => $apiPage,
        ];
        $guestMenuItems = royalpanel_menu_build_navigation(
            $menuRows,
            "guest",
            $guestMenuAvailability,
        );
        $guestMenuGroups = royalpanel_menu_split_by_placement($guestMenuItems);
        $guestNavigationMenus = $guestMenuGroups["guest_nav"] ?? [];
        $guestActionMenus = $guestMenuGroups["guest_action"] ?? [];
        $guestLoginMenu = royalpanel_menu_find_item($guestActionMenus, "login");
        $guestSignupMenu = royalpanel_menu_find_item($guestActionMenus, "signup");

        // Data for non-authenticated or specific client type users
        $indexData = [
            "site" => [
                "url" => URL,
                "favicon" => $settings["favicon"] ?? "",
                "logo" => $settings["site_logo"] ?? "",
                "site_name" => $settings["site_name"] ?? "",
                "server_timezone" => date_default_timezone_get(),
                "server_time" => date("c"),
                "languages" => $languagesL,
                "currencies" => $currenciesL,
                "themes" => $themesL,
            ],
            "csrf_token" => $_SESSION["csrf_token"] ?? "",
            "menus" => $menus,
            "currency" => $currency,
            "styleList" => $stylesheet["stylesheets"],
            "scriptList" => $stylesheet["scripts"],
            "captchaKey" => $settings["recaptcha_key"] ?? "",
            "captcha" => $captcha,
            "resetStep" => $resetStep,
            "resetToken" => $resetToken,
            "resetPage" => $resetPage,
            "blogPage" => $blogPage,
            "panelSelling" => $panelSelling,
            "invoices_active" => $invoices_active,
            "ticketPage" => $ticketPage,
            "apiPage" => $apiPage,
            "faqPage" => $faqPage,
            "termsPage" => $termsPage,
            "dynamicMenus" => $activeDynamicMenus,
            "guestNavigationMenus" => $guestNavigationMenus,
            "guestLoginMenu" => $guestLoginMenu,
            "guestSignupMenu" => $guestSignupMenu,
            "serviceCategory" => $categories,
            "categories" => $categories,
            "error" => $error,
            "errorText" => $errorText,
            "success" => $success,
            "servicesPage" => $serviceList,
            "registerPage" => $registerPage,
            "resetType" => $resetType,
            "successText" => $successText,
            "title" => $title,
            "keywords" => $settings["site_keywords"] ?? "",
            "description" => $settings["site_description"] ?? "",
            "data" => $_SESSION["data"] ?? [],
            "settings" => $settings,
            "search" => (isset($_GET["search"]) && is_string($_GET["search"])) ? $_GET["search"] : "",
            "active_menu" => $active_menu,
            "avarageTime" => $avarageTime,
            "ordersCount" => $ordersCount,
            "status" => $route[1] ?? "",
            "pagination" => $paginationArr,
            "blogList" => $blogList,
            "google" => $google,
            "contentText" => $content,
            "headerCode" => $headerCode,
            "footerCode" => $settings["custom_footer"] ?? "",
            "lang" => $languageArray,
            "timezones" => $timezones,
            "custom_lang" => $_SESSION["lang"],
            "kashier_code" => $_SESSION["kashier_code"] ?? "",
            "khalti_code" => $khalti_code,
            "unset_kashier_code" => null,
            "success_msg" => $success_msg,
            "error_msg" => $error_msg,
            "newsList" => $newsList,
        ];
        // Merge with controller data, if any
        $finalData = array_merge($indexData, $controllerData);
        $finalData = $applyBuilderLayout($finalData, $templateDir);
        echo $twig->render($templateDir . ".twig", $finalData);
    } else {
        // For authenticated users
        $uye_id = $user["client_id"] ?? 0;
        $ref_code = $user["referral_code"] ?? "";
        $refCount = countRow([
            "table" => "clients",
            "where" => ["referral" => $ref_code],
        ]);

        $panelSelling = ($settings["panel_selling"] ?? 1) == 2 ? true : false;
        $referral = ($settings["referral"] ?? 1) == 2 ? true : false;
        $neworder_terms =
            ($settings["neworder_terms"] ?? 1) == 2 ? true : false;

        if (empty($_SESSION["neworder_request_key"])) {
            $_SESSION["neworder_request_key"] = bin2hex(random_bytes(32));
        }
        $orderRequestKey = $_SESSION["neworder_request_key"];

        $dripfeedQuery = $conn->query(
            "SELECT * FROM orders WHERE client_id=" .
                intval($uye_id) .
                " and dripfeed=2",
        );
        $dripfeedcount =
            $dripfeedQuery && $dripfeedQuery->rowCount() > 0 ? 1 : 0;

        $subscriptionsQuery = $conn->query(
            "SELECT * FROM orders WHERE client_id=" .
                intval($uye_id) .
                " and subscriptions_type=2",
        );
        $subscriptionscount =
            $subscriptionsQuery && $subscriptionsQuery->rowCount() > 0 ? 1 : 0;

        if (($settings["ticket_system"] ?? 0) == 2) {
            $ticketPage = 1;
        }

        $authMenuAvailability = [
            "neworder" => true,
            "massorder" => true,
            "services" => true,
            "orders" => true,
            "refill" => true,
            // All sidebar items are "Always enabled" for logged-in users.
            "dripfeeds" => true,
            "subscriptions" => true,
            "addfunds" => true,
            "kupon" => true,
            "transferfunds" => true,
            "affiliates" => true,
            "child-panels" => true,
            "api" => true,
            "tickets" => true,
            "blog" => true,
            "faq" => true,
            "terms" => true,
            "updates" => true,
            "completed-orders" => true,
            "scheduled-orders" => true,
            "mass-order-formatter" => true,
        ];
        $authNavigationMenus = royalpanel_menu_build_navigation(
            $menuRows,
            "auth",
            $authMenuAvailability,
        );

        $indexData = [
            "site" => [
                "url" => URL,
                "favicon" => $settings["favicon"] ?? "",
                "logo" => $settings["site_logo"] ?? "",
                "site_name" => $settings["site_name"] ?? "",
                "server_timezone" => date_default_timezone_get(),
                "server_time" => date("c"),
                "currencies" => $currenciesL,
                "languages" => $languagesL,
                "themes" => $themesL,
                "dripfeedcount" => $dripfeedcount,
                "subscriptionscount" => $subscriptionscount,
            ],
            "csrf_token" => $_SESSION["csrf_token"] ?? "",
            "orderRequestKey" => $orderRequestKey,
            "currency" => $currency,
            "menus" => $menus,
            "styleList" => $stylesheet["stylesheets"],
            "scriptList" => $stylesheet["scripts"],
            "captchaKey" => $settings["recaptcha_key"] ?? "",
            "captcha" => $captcha,
            "resetPage" => $resetPage,
            "refCount" => $refCount,
            "google" => $google,
            "blogPage" => $blogPage,
            "affiliates" => $referral,
            "invoices_active" => $invoices_active,
            "panelSelling" => $panelSelling,
            "serviceCategory" => $categories,
            "categories" => $categories,
            "error" => $error,
            "errorText" => $errorText,
            "success" => $success,
            "servicesPage" => $serviceList,
            "registerPage" => $registerPage,
            "apiPage" => $apiPage,
            "updatesPage" => $updatesPage,
            "scheduledOrdersPage" => $scheduledOrdersPage,
            "massOrderFormatterPage" => $massOrderFormatterPage,
            "neworderTerms" => $neworder_terms,
            "faqPage" => $faqPage,
            "termsPage" => $termsPage,
            "dynamicMenus" => $activeDynamicMenus,
            "authNavigationMenus" => $authNavigationMenus,
            "ticketPage" => $ticketPage,
            "resetType" => $resetType,
            "successText" => $successText,
            "title" => $title,
            "keywords" => $settings["site_keywords"] ?? "",
            "description" => $settings["site_description"] ?? "",
            "user" => $user,
            "impersonation" => is_array($_SESSION["admin_impersonation"] ?? null)
                ? array_merge(
                    $_SESSION["admin_impersonation"],
                    ["exit_url" => site_url("admin/clients/exit_impersonation")]
                )
                : null,
            "data" => $_SESSION["data"] ?? [],
            "newsList" => $newsList,
            "ordersCount" => $ordersCount,
            "orders" => $ordersList,
            "settings" => $settings,
            "search" => (isset($_GET["search"]) && is_string($_GET["search"])) ? $_GET["search"] : "",
            "active_menu" => $active_menu,
            "ticketList" => $ticketList,
            "blogList" => $blogList,
            "messageList" => $messageList,
            "ticketCount" => countRow([
                "table" => "tickets",
                "where" => [
                    "client_id" => $user["client_id"] ?? 0,
                    "support_new" => 2,
                ],
            ]),
            "avarageTime" => $avarageTime,
            "paymentsList" => $methodList,
            "lastPaymentsList" => $lastPaymentsList,
            "bankPayment" => $bankPayment["method_type"] ?? "",
            "bankPaymentsEnabled" => $bankPaymentsEnabled ?? false,
            "bankList" => $bankList,
            "status" => $route[1] ?? "",
            "pagination" => $paginationArr,
            "contentText" => $content,
            "headerCode" => $headerCode,
            "footerCode" => $settings["custom_footer"] ?? "",
            "verify" => $verify ?? false,
            "lang" => $languageArray,
            "timezones" => $timezones,
            "refillButton" => $refillButton ?? "",
            "cancelButton" => $cancelButton ?? "",
            "paymentHistory" => $paymentsHistory ?? [],
            "custom_lang" => $_SESSION["lang"],
            "kashier_code" => $_SESSION["kashier_code"] ?? "",
            "unset_kashier_code" => null,
            "khalti_code" => $khalti_code,
            "success_msg" => $success_msg,
            "totalorders" => countRow(["table" => "orders"]),
            "PaytmQRimage" => $PaytmQRimage ?? "",
            "cronn" => $cr_onn,
            "error_msg" => $error_msg,
        ];
        // Merge with controller data, if any
        $finalData = array_merge($indexData, $controllerData);

        // Apply custom visual-builder layouts for this page, header, and footer.
        $finalData = $applyBuilderLayout($finalData, $templateDir);

        echo $twig->render($templateDir . ".twig", $finalData);
    }
}

// -------------------------------
// Unset session data if not on certain pages
// -------------------------------
if (
    function_exists("route") &&
    route(0) != "neworder" &&
    route(0) != "404" &&
    route(0) != "ajax_data" &&
    (route(0) != "admin" && route(1) != "services")
) {
    unset($_SESSION["data"]);
}

// -------------------------------
// Output integrations if not in admin or ajax mode
// -------------------------------
if (
    function_exists("route") &&
    route(0) != "admin" &&
    route(0) != "ajax_data"
) {
    $audienceVisibility = $_SESSION["neira_userlogin"] != 1 ? 2 : 3;
    $integrationsStmt = $conn->prepare(
        "SELECT * FROM integrations WHERE status=:status AND visibility IN (:all, :audience)",
    );
    $integrationsStmt->execute([
        "status" => 2,
        "all" => 1,
        "audience" => $audienceVisibility,
    ]);
    $visible_integrations = $integrationsStmt->fetchAll(PDO::FETCH_ASSOC);
    $announcekit_active = false;

    foreach ($visible_integrations as $int) {
        if (!empty($int["code"])) {
            // Integration code is admin-managed HTML/JS — protected by admin CSRF + auth guard.
            // Audit marker for traceability.
            echo '<!-- integration:id=' . (int)($int["id"] ?? 0) . ' -->';
            echo $int["code"];
        }
        if ((int) $int["id"] === 30) {
            $announcekit_active = true;
        }
    }

    // If AnnounceKit is active and user is logged in, push user data
    if (
        $announcekit_active &&
        ($_SESSION["neira_userlogin"] ?? false) == true &&
        isset($user["auth"])
    ) {
        // json_encode (with HEX flags) is the safe way to embed values in a JS
        // string; htmlspecialchars leaves backslashes and newlines unescaped.
        $announceUser = json_encode([
            "id" => (string) $user["client_id"],
            "email" => (string) $user["email"],
            "name" => (string) $user["name"],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        echo '<script>if (window.announcekit) { window.announcekit.push({ user: ' . $announceUser . ' }); }</script>';
    }
}

// ------------------------------------------------------------------
// Request completion logging
// ------------------------------------------------------------------
$executionTime = microtime(true) - $requestStartTime;
Logger::info(
    "Frontend request completed",
    [
        "uri" => $requestUri,
        "method" => $requestMethod,
        "status" => http_response_code(),
        "time_ms" => round($executionTime * 1000, 2),
        "route" => $route[0] ?? "",
        "template" => $templateDir ?? "",
        "logged_in" => $_SESSION["neira_userlogin"] ?? false,
    ],
    "app",
);
?>
