<?php
// Suppress deprecation warnings from legacy Twig library
error_reporting(0);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

// Required files and autoloaders
require_once __DIR__.'/core/lib/autoload.php';
require_once __DIR__.'/int/int.php';
require_once __DIR__.'/core/google/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

$mail = new PHPMailer();

// Ensure these variables are defined (they may be set via your autoloads or configuration)
$settings = $settings ?? [];
$user     = $user ?? [];
$conn     = $conn ?? null;
$twig     = $twig ?? null; // Twig instance (assumed to be created earlier)

// Start session and define defaults for session variables
if (session_status() !== PHP_SESSION_ACTIVE) {
    // Set session cookie lifetime to 2 hours (7200 seconds)
    session_set_cookie_params(7200);
    session_start();
}

$_SESSION['neira_userlogin'] = $_SESSION['neira_userlogin'] ?? false;
$_SESSION['data']            = $_SESSION['data'] ?? [];
$_SESSION['lang']            = $_SESSION['lang'] ?? '';
$_SESSION['referral']        = $_SESSION['referral'] ?? null;
$_SESSION['kashier_code']    = $_SESSION['kashier_code'] ?? '';

// -------------------------------
// Process the Request URI and GET parameters
// -------------------------------
$first_route = explode('?', $_SERVER['REQUEST_URI']);
$gets = [];
if (isset($first_route[1])) {
    $gets = explode('&', $first_route[1]);
}
foreach ($gets as $get) {
    $parts = explode('=', $get);
    if (count($parts) == 2) {
        $_GET[$parts[0]] = $parts[1];
    }
}
$routes = array_filter(explode('/', $first_route[0]));
$route = [];
foreach ($routes as $index => $value) {
    // Note: this creates negative indices for the first element.
    $route[$index - 1] = $value;
}

// Retrieve settings with null coalescing to avoid notices
$cr_onn = $settings['cr_onn'] ?? '';
$google = $settings['google'] ?? '';

// -------------------------------
// Language selection
// -------------------------------
if (isset($_GET['lang']) && $_GET['lang'] && (!isset($user['auth']) || $user['auth'] != 1)) {
    if (countRow([
            'table' => 'languages',
            'where' => ['language_type' => 2, 'language_code' => $_GET['lang']]
        ])) {
        unset($_SESSION['lang']);
        $_SESSION['lang'] = $_GET['lang'];
        include 'core/language/' . $_GET['lang'] . '.php';
    } else {
        $_SESSION['lang'] = $_GET['lang'];
        include 'core/language/' . $_GET['lang'] . '.php';
    }
    $selectedLang = $_SESSION['lang'];
    header('Location:' . site_url());
    exit();
} else {
    if (!empty($_SESSION['lang']) && (!isset($user['auth']) || $user['auth'] != 1)) {
        $language = $_SESSION['lang'];
    } elseif (!isset($user['auth']) || $user['auth'] != 1) {
        $stmt = $conn->prepare('SELECT * FROM languages WHERE default_language=:default');
        $stmt->execute(['default' => 1]);
        $langRow = $stmt->fetch(PDO::FETCH_ASSOC);
        $language = $langRow['language_code'] ?? 'en';
    } else {
        if (getRow(['table' => 'languages', 'where' => ['language_code' => $user['lang']]])) {
            $language = $user['lang'];
        } else {
            $stmt = $conn->prepare('SELECT * FROM languages WHERE default_language=:default');
            $stmt->execute(['default' => 1]);
            $langRow = $stmt->fetch(PDO::FETCH_ASSOC);
            $language = $langRow['language_code'] ?? 'en';
        }
    }
    include 'core/language/' . $language . '.php';
    $selectedLang = $language;
}

// -------------------------------
// Determine the current route and route type
// -------------------------------
if (!isset($route[0]) && $_SESSION['neira_userlogin'] == true) {
    $route[0] = 'neworder';
    $routeType = 0;
} elseif (!isset($route[0]) && $_SESSION['neira_userlogin'] == false) {
    $route[0] = 'auth';
    $routeType = 1;
} elseif ($route[0] == 'auth' && $_SESSION['neira_userlogin'] == false) {
    $routeType = 1;
} else {
    $routeType = 0;
}

// -------------------------------
// Process theme selection if applicable
// -------------------------------
if (function_exists('route') && route(0) == 'select-theme') {
    if (!countRow(['table' => 'themes', 'where' => ['theme_dirname' => route(1)]])) {
        header("Location:" . site_url());
        exit();
    }
    $_SESSION['theme'] = route(1);
    header('Location:' . site_url());
    exit();
}

// -------------------------------
// Referral processing
// -------------------------------
if (function_exists('route') && route(0) == 'ref') {
    $ref = route(1);
    if ($ref) {
        $refStmt = $conn->prepare('SELECT * FROM clients WHERE referral_code=:code');
        $refStmt->execute(['code' => $ref]);
        $refCount = $refStmt->rowCount();

        if (!isset($_SESSION['referral'])) {
            $rowStmt = $conn->prepare('SELECT * FROM clients WHERE referral_code=:code');
            $rowStmt->execute(['code' => $ref]);
            $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $update = $conn->prepare("UPDATE clients SET total_click=:click WHERE referral_code=:code");
                $update->execute([
                    "code"  => $ref,
                    "click" => ($row["total_click"] ?? 0) + 1
                ]);
            }
        }
        if ($refCount) {
            $_SESSION['referral'] = $ref;
        }
    }
    header('Location:' . site_url());
    exit();
}

// -------------------------------
// Check if the requested controller file exists; if not, use 404
// -------------------------------
if (!file_exists(controller($route[0]))) {
    $route[0] = '404';
}

// -------------------------------
// Get client IP (assuming GetIP() is defined)
// -------------------------------
$ip = GetIP();

// -------------------------------
// Maintenance mode check
// -------------------------------
if (function_exists('route') && route(0) != 'admin' && route(0) != 'otp' &&
    (($settings['site_maintenance'] ?? 0) == 1) &&
    (($user['username'] ?? '') != "medyabenim")
) {
    include 'core/temp/maintenance.php';
    die();
}

// -------------------------------
// Set additional site options from settings
// -------------------------------
$serviceList  = (($settings['service_list'] ?? 0) == 2) ? 1 : 0;
$registerPage = (($settings['register_page'] ?? 0) == 2) ? 1 : 0;

// -------------------------------
// Require the controller file (which now only prepares data)
// -------------------------------
require controller($route[0]);
// (Your controller file—for example, massorder.php—should prepare data and assign it to $GLOBALS['controllerData'])

// -------------------------------
// Set recaptcha flag if available
// -------------------------------
$captcha = isset($_SESSION['recaptcha']) ? true : false;

// -------------------------------
// Blog Menu: Determine blog page status based on user login and menu settings
// -------------------------------
$menuStmt = $conn->prepare('SELECT * FROM menu WHERE tag=:tag ORDER BY menu_order ASC LIMIT 1');
$menuStmt->execute(['tag' => 'blog']);
$menu = $menuStmt->fetch(PDO::FETCH_ASSOC);

if ($_SESSION['neira_userlogin'] != 1) {
    $blogPage = (countRow(['table' => 'blogs']) > 0 && isset($menu['status']) && $menu['status'] == 2) ? true : false;
} else {
    $blogPage = (countRow(['table' => 'blogs']) > 0 && isset($menu['public']) && $menu['public'] == 2) ? true : false;
}

// -------------------------------
// API Menu
// -------------------------------
$menuStmt = $conn->prepare('SELECT * FROM menu WHERE tag=:tag ORDER BY menu_order ASC LIMIT 1');
$menuStmt->execute(['tag' => 'api']);
$menu = $menuStmt->fetch(PDO::FETCH_ASSOC);
if ($_SESSION['neira_userlogin'] != 1) {
    $apiPage = (isset($menu['status']) && $menu['status'] == 2) ? true : false;
} else {
    $apiPage = (isset($menu['public']) && $menu['public'] == 2) ? true : false;
}

// -------------------------------
// FAQ Menu
// -------------------------------
$menuStmt = $conn->prepare('SELECT * FROM menu WHERE tag=:tag ORDER BY menu_order ASC LIMIT 1');
$menuStmt->execute(['tag' => 'faq']);
$menu = $menuStmt->fetch(PDO::FETCH_ASSOC);
if ($_SESSION['neira_userlogin'] != 1) {
    $faqPage = (isset($menu['status']) && $menu['status'] == 2) ? true : false;
} else {
    $faqPage = (isset($menu['public']) && $menu['public'] == 2) ? true : false;
}

// -------------------------------
// Terms Menu
// -------------------------------
$menuStmt = $conn->prepare('SELECT * FROM menu WHERE tag=:tag ORDER BY menu_order ASC LIMIT 1');
$menuStmt->execute(['tag' => 'terms']);
$menu = $menuStmt->fetch(PDO::FETCH_ASSOC);
if ($_SESSION['neira_userlogin'] != 1) {
    $termsPage = (isset($menu['status']) && $menu['status'] == 2) ? true : false;
} else {
    $termsPage = (isset($menu['public']) && $menu['public'] == 2) ? true : false;
}

// -------------------------------
// Set active menu (using route function if available)
// -------------------------------
$active_menu = function_exists('route') ? route(0) : '';

// -------------------------------
// If not in admin or ajax mode, load additional site data and render template
// -------------------------------
if (function_exists('route') && route(0) != 'admin' && route(0) != 'ajax_data') {
    // Languages list
    $langStmt = $conn->prepare('SELECT * FROM languages WHERE language_type=:type');
    $langStmt->execute(['type' => 2]);
    $languages = $langStmt->fetchAll(PDO::FETCH_ASSOC);
    $languagesL = [];
    foreach ($languages as $language) {
        $l = [];
        $l['name'] = $language['language_name'] ?? '';
        $l['code'] = $language['language_code'] ?? '';
        if (isset($_SESSION['lang']) && $_SESSION['lang'] == ($language['language_code'] ?? '')) {
            $l['active'] = 1;
        } elseif (empty($_SESSION['lang']) && ($language['default_language'] ?? 0) == 1) {
            $l['active'] = $language['default_language'];
            $_SESSION['lang'] = $language['language_code'] ?? '';
        } else {
            $l['active'] = 0;
        }
        $languagesL[] = $l;
    }
    
    // Currencies list
    $currStmt = $conn->prepare('SELECT * FROM currency WHERE status=:status ORDER BY CASE WHEN id=:site_currency THEN 0 ELSE 1 END, name ASC');
    $currStmt->execute([
        'status'        => 1,
        'site_currency' => $settings['site_currency'] ?? 0
    ]);
    $currencies = $currStmt->fetchAll(PDO::FETCH_ASSOC);
    $currenciesL = [];
    foreach ($currencies as $curr) {
        $l = [];
        $l['name'] = $curr['name'] ?? '';
        $l['id']   = $curr['id'] ?? '';
        $currenciesL[] = $l;
    }
    
    // Themes list
    $themeStmt = $conn->prepare('SELECT * FROM themes');
    $themeStmt->execute();
    $themes = $themeStmt->fetchAll(PDO::FETCH_ASSOC);
    $themesL = [];
    foreach ($themes as $thm) {
        $l = [];
        $l['name']    = $thm['theme_name'] ?? '';
        $l['dirname'] = $thm['theme_dirname'] ?? '';
        $themesL[] = $l;
    }
    
    // Set default template directory if not set already
    $templateDir = $templateDir ?? (function_exists('route') ? route($routeType) : 'default');
    
    if (function_exists('account_debug')) {
        account_debug("Index.php TemplateDir: " . $templateDir);
    }
    if ($templateDir == 'login') {
        $contentGet = 'auth';
    } else {
        $contentGet = $templateDir;
    }
    
    // Get page content
    $contentStmt = $conn->prepare('SELECT * FROM pages WHERE page_get=:get');
    $contentStmt->execute(['get' => $contentGet]);
    $pageContent = $contentStmt->fetch(PDO::FETCH_ASSOC);
    $content = $pageContent['page_content'] ?? '';
    
    // Get the next auto-increment value from orders table
    $sql = "SHOW TABLE STATUS LIKE 'orders'";
    $result = $conn->query($sql);
    $row = $result ? $result->fetch(PDO::FETCH_ASSOC) : null;
    $current_auto_increment_value = $row['Auto_increment'] ?? 0;
    $ordersCount = $current_auto_increment_value;
    
    $headerCode = ''; // Initialize to an empty string to prevent PHP warnings
    
    // Menus: choose based on user authentication status
    if (($user['auth'] ?? 0) == 1) {
        $menusStmt = $conn->prepare("SELECT * FROM menus WHERE visible=:visible ORDER BY menu_line ASC");
        $menusStmt->execute(['visible' => "Internal"]);
        $menus = $menusStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $menusStmt = $conn->prepare("SELECT * FROM menus WHERE visible=:visible ORDER BY menu_line ASC");
        $menusStmt->execute(['visible' => "External"]);
        $menus = $menusStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $menuslug = isset($menus[0]['slug']) ? $menus[0]['slug'] : '';
    
    // Set defaults for variables used in the template rendering
    $currency       = $currency       ?? '';
    $stylesheet     = $stylesheet     ?? ['stylesheets' => [], 'scripts' => []];
    $resetStep      = $resetStep      ?? '';
    $resetPage      = $resetPage      ?? '';
    $panelSelling   = $panelSelling   ?? false;
    $ticketPage     = $ticketPage     ?? false;
    $categories     = $categories     ?? [];
    $error          = $error          ?? '';
    $errorText      = $errorText      ?? '';
    $success        = $success        ?? '';
    $resetType      = $resetType      ?? '';
    $successText    = $successText    ?? '';
    $title          = $title          ?? 'Default Title';
    $avarageTime    = $avarageTime    ?? 0;
    $paginationArr  = $paginationArr  ?? [];
    $blogList       = $blogList       ?? [];
    $languageArray  = $languageArray  ?? [];
    $timezones      = $timezones      ?? [];
    $khalti_code    = $khalti_code    ?? '';
    $success_msg    = $success_msg    ?? '';
    $error_msg      = $error_msg      ?? '';
    $ticketList     = $ticketList     ?? [];
    $messageList    = $messageList    ?? [];
    $methodList     = $methodList     ?? [];
    $lastPaymentsList = $lastPaymentsList ?? [];
    $bankPayment    = $bankPayment    ?? ['method_type' => ''];
    $bankList       = $bankList       ?? [];
    $newsList       = $newsList       ?? [];
    $ordersList     = $ordersList     ?? [];
    
    // -------------------------------
    // Render the Twig template
    // -------------------------------
    // Merge any data prepared by the controller (for example, from massorder.php)
    $controllerData = $GLOBALS['controllerData'] ?? [];
    
    if (($_SESSION['neira_userlogin'] != 1) || (($user['client_type'] ?? 1) == 1) || isset($_GET['preview_theme'])) {
        // Data for non-authenticated or specific client type users
        $indexData = [
            'site' => [
                'url'        => URL,
                'favicon'    => $settings['favicon'] ?? '',
                'logo'       => $settings['site_logo'] ?? '',
                'site_name'  => $settings['site_name'] ?? '',
                'server_timezone' => date_default_timezone_get(),
                'server_time' => date('c'),
                'languages'  => $languagesL,
                'currencies' => $currenciesL,
                'themes'     => $themesL,
            ],
            'menus'          => $menus,
            'currency'       => $currency,
            'styleList'      => $stylesheet['stylesheets'],
            'scriptList'     => $stylesheet['scripts'],
            'captchaKey'     => $settings['recaptcha_key'] ?? '',
            'captcha'        => $captcha,
            'resetStep'      => $resetStep,
            'resetPage'      => $resetPage,
            'blogPage'       => $blogPage,
            'panelSelling'   => $panelSelling,
            'ticketPage'     => $ticketPage,
            'apiPage'        => $apiPage,
            'faqPage'        => $faqPage,
            'termsPage'      => $termsPage,
            'serviceCategory'=> $categories,
            'categories'     => $categories,
            'error'          => $error,
            'errorText'      => $errorText,
            'success'        => $success,
            'servicesPage'   => $serviceList,
            'registerPage'   => $registerPage,
            'resetType'      => $resetType,
            'successText'    => $successText,
            'title'          => $title,
            'keywords'       => $settings['site_keywords'] ?? '',
            'description'    => $settings['site_description'] ?? '',
            'data'           => $_SESSION['data'],
            'settings'       => $settings,
            'search'         => urldecode($_GET['search'] ?? ''),
            'active_menu'    => $active_menu,
            'avarageTime'    => $avarageTime,
            'ordersCount'    => $ordersCount,
            'status'         => $route[1] ?? '',
            'pagination'     => $paginationArr,
            'blogList'       => $blogList,
            'google'         => $google,
            'contentText'    => $content,
            'headerCode'     => $headerCode,
            'footerCode'     => $settings['custom_footer'] ?? '',
            'lang'           => $languageArray,
            'timezones'      => $timezones,
            'custom_lang'    => $_SESSION['lang'],
            'kashier_code'   => $_SESSION['kashier_code'] ?? '',
            'khalti_code'    => $khalti_code,
            'unset_kashier_code' => null,
            'success_msg'    => $success_msg,
            'error_msg'      => $error_msg,
            'newsList'       => $newsList
        ];
        // Merge with controller data, if any
        $finalData = array_merge($indexData, $controllerData);
        echo $twig->render($templateDir . '.twig', $finalData);
    } else {
        // For authenticated users
        $uye_id = $user['client_id'] ?? 0;
        $ref_code = $user['referral_code'] ?? '';
        $refCount = countRow(["table" => "clients", "where" => ["referral" => $ref_code]]);
        
        $panelSelling = (($settings['panel_selling'] ?? 1) == 2) ? true : false;
        $referral     = (($settings['referral'] ?? 1) == 2) ? true : false;
        $neworder_terms = (($settings['neworder_terms'] ?? 1) == 2) ? true : false;
        
        $dripfeedQuery = $conn->query("SELECT * FROM orders WHERE client_id=" . intval($uye_id) . " and dripfeed=2");
        $dripfeedcount = ($dripfeedQuery && $dripfeedQuery->rowCount() > 0) ? 1 : 0;
        
        $subscriptionsQuery = $conn->query("SELECT * FROM orders WHERE client_id=" . intval($uye_id) . " and subscriptions_type=2");
        $subscriptionscount = ($subscriptionsQuery && $subscriptionsQuery->rowCount() > 0) ? 1 : 0;
        
        if (($settings['ticket_system'] ?? 0) == 2) {
            $ticketPage = 1;
        }
        
        $indexData = [
            'site' => [
                'url'         => URL,
                'favicon'     => $settings['favicon'] ?? '',
                'logo'        => $settings['site_logo'] ?? '',
                'site_name'   => $settings['site_name'] ?? '',
                'server_timezone' => date_default_timezone_get(),
                'server_time' => date('c'),
                'currencies'  => $currenciesL,
                'languages'   => $languagesL,
                'themes'      => $themesL,
                'dripfeedcount'       => $dripfeedcount,
                'subscriptionscount'  => $subscriptionscount
            ],
            'currency'      => $currency,
            'menus'         => $menus,
            'styleList'     => $stylesheet['stylesheets'],
            'scriptList'    => $stylesheet['scripts'],
            'captchaKey'    => $settings['recaptcha_key'] ?? '',
            'captcha'       => $captcha,
            'resetPage'     => $resetPage,
            'refCount'      => $refCount,
            'google'        => $google,
            'blogPage'      => $blogPage,
            'affiliates'    => $referral,
            'panelSelling'  => $panelSelling,
            'serviceCategory' => $categories,
            'categories'    => $categories,
            'error'         => $error,
            'errorText'     => $errorText,
            'success'       => $success,
            'servicesPage'  => $serviceList,
            'registerPage'  => $registerPage,
            'apiPage'       => $apiPage,
            'neworderTerms' => $neworder_terms,
            'faqPage'       => $faqPage,
            'termsPage'     => $termsPage,
            'ticketPage'    => $ticketPage,
            'resetType'     => $resetType,
            'successText'   => $successText,
            'title'         => $title,
            'keywords'      => $settings['site_keywords'] ?? '',
            'description'   => $settings['site_description'] ?? '',
            'user'          => $user,
            'data'          => $_SESSION['data'],
            'newsList'      => $newsList,
            'ordersCount'   => $ordersCount,
            'orders'        => $ordersList,
            'settings'      => $settings,
            'search'        => urldecode($_GET['search'] ?? ''),
            'active_menu'   => $active_menu,
            'ticketList'    => $ticketList,
            'blogList'      => $blogList,
            'messageList'   => $messageList,
            'ticketCount'   => countRow(["table" => "tickets", "where" => ["client_id" => $user['client_id'] ?? 0, "support_new" => 2]]),
            'avarageTime'   => $avarageTime,
            'paymentsList'  => $methodList,
            'lastPaymentsList' => $lastPaymentsList,
            'bankPayment'   => $bankPayment['method_type'] ?? '',
            'bankList'      => $bankList,
            'status'        => $route[1] ?? '',
            'pagination'    => $paginationArr,
            'contentText'   => $content,
            'headerCode'    => $headerCode,
            'footerCode'    => $settings['custom_footer'] ?? '',
            'verify'        => $verify ?? false,
            'lang'          => $languageArray,
            'timezones'     => $timezones,
            'refillButton'  => $refillButton ?? '',
            'cancelButton'  => $cancelButton ?? '',
            'paymentHistory'=> $paymentsHistory ?? [],
            'custom_lang'   => $_SESSION['lang'],
            'kashier_code'  => $_SESSION['kashier_code'] ?? '',
            'unset_kashier_code' => null,
            'khalti_code'   => $khalti_code,
            'success_msg'   => $success_msg,
            'totalorders'   => countRow(["table" => "orders"]),
            'PaytmQRimage'  => $PaytmQRimage ?? '',
            'cronn'         => $cr_onn,
            'error_msg'     => $error_msg
        ];
        // Merge with controller data, if any
        $finalData = array_merge($indexData, $controllerData);
        echo $twig->render($templateDir . '.twig', $finalData);
    }
}

// -------------------------------
// Unset session data if not on certain pages
// -------------------------------
if (function_exists('route') &&
    route(0) != 'neworder' &&
    route(0) != '404' &&
    route(0) != 'ajax_data' &&
    (route(0) != 'admin' && route(1) != 'services')
) {
    unset($_SESSION['data']);
}

// -------------------------------
// Output integrations if not in admin or ajax mode
// -------------------------------
if (function_exists('route') && route(0) != 'admin' && route(0) != 'ajax_data') {
    $int1 = $conn->prepare('SELECT * FROM integrations WHERE status=:status AND visibility=:visibility');
    $int1->execute(['status' => 2, 'visibility' => 1]);
    $active_integrations_all = $int1 ? $int1->fetchAll(PDO::FETCH_ASSOC) : [];

    $int2_data = [];
    if ($_SESSION['neira_userlogin'] != 1) {
        $int2 = $conn->prepare('SELECT * FROM integrations WHERE status=:status AND visibility=:visibility');
        $int2->execute(['status' => 2, 'visibility' => 2]);
        $int2_data = $int2 ? $int2->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    $int3_data = [];
    if ($_SESSION['neira_userlogin'] == 1) {
        $int3 = $conn->prepare('SELECT * FROM integrations WHERE status=:status AND visibility=:visibility');
        $int3->execute(['status' => 2, 'visibility' => 3]);
        $int3_data = $int3 ? $int3->fetchAll(PDO::FETCH_ASSOC) : [];
    }
    
    $visible_integrations = array_merge($active_integrations_all, $int2_data, $int3_data);
    $announcekit_active = false;

    foreach ($visible_integrations as $int) {
        if (!empty($int['code'])) {
            echo $int['code'];
        }
        if ((int)$int['id'] === 30) {
            $announcekit_active = true;
        }
    }

    // If AnnounceKit is active and user is logged in, push user data
    if ($announcekit_active && ($_SESSION['neira_userlogin'] ?? false) == true && isset($user['auth'])) {
        echo '<script>
  if (window.announcekit) {
    window.announcekit.push({
      user: {
        id: "' . htmlspecialchars($user['client_id'], ENT_QUOTES, 'UTF-8') . '",
        email: "' . htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') . '",
        name: "' . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . '"
      }
    });
  }
</script>';
    }
}
?>
