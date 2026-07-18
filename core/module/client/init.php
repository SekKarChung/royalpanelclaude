<?php
/**
 * DEPRECATED: Legacy initialization file for cron/CLI contexts only.
 * The main web initialization is handled by int/int.php.
 * Do NOT add new features here — consolidate into int/int.php when possible.
 */

// Fallback cookie helper for CLI/cron contexts where int/int.php is not loaded
if (!function_exists("royalpanel_setcookie")) {
    function royalpanel_setcookie(string $name, string $value, int $expiry = 0): void {
        $isHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
        if (PHP_VERSION_ID >= 70300) {
            setcookie($name, $value, [
                'expires' => $expiry,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Strict'
            ]);
        } else {
            $secureFlag = $isHttps ? "; Secure" : "";
            header('Set-Cookie: ' . rawurlencode($name) . '=' . rawurlencode($value) . '; expires=' . gmdate('D, d M Y H:i:s T', $expiry) . '; path=/; HttpOnly; SameSite=Strict' . $secureFlag, false);
        }
    }
}

// Determine HTTPS for session cookie security
$initIsHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
    || ((!empty($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https")
        && function_exists("royalpanel_is_trusted_proxy") && royalpanel_is_trusted_proxy());

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 10800,        // 3 hours
        'path' => '/',
        'domain' => '',
        'secure' => $initIsHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Implement session timeout mechanism (3 hours of inactivity)
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 10800)) {
    // last request was more than 3 hours ago
    session_unset();
    session_destroy();

    // Clear cookies to prevent auto-login via "Remember Me"
    if (isset($_COOKIE['u_id'])) {
        royalpanel_setcookie('u_id', '', time() - 3600);
        unset($_COOKIE['u_id']);
    }
    if (isset($_COOKIE['u_password'])) {
        royalpanel_setcookie('u_password', '', time() - 3600);
        unset($_COOKIE['u_password']);
    }
    if (isset($_COOKIE['u_login'])) {
        royalpanel_setcookie('u_login', '', time() - 3600);
        unset($_COOKIE['u_login']);
    }
}
$_SESSION['LAST_ACTIVITY'] = time();

ob_start();


foreach ( glob(__DIR__.'/include/*.php') as $include ) {
  require $include;
}

$config = require __DIR__.'/config.php';

// Initialize Logger for cron/CLI context with default config
if (!class_exists('Logger', false)) {
    require_once __DIR__ . '/../../lib/debug.php';
}
if (!Logger::elapsed()) {
    Logger::init($config['debug'] ?? []);
}

// Use LoggedPDO wrapper for query logging
require_once __DIR__ . '/../../lib/Database.php';

try {
    $conn = new LoggedPDO("mysql:host=" . $config["db"]["host"] . ";dbname=" . $config["db"]["name"] . ";charset=" . $config["db"]["charset"], $config["db"]["user"], $config["db"]["pass"]);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(Exception $e) {
    Logger::error("Database connection failed (client init)", ["error" => $e->getMessage()], "db");
    die("Database connection failed: " . ($config['debug']['display_errors'] ?? false ? $e->getMessage() : "Please check your database configuration"));
}

// SECURITY: Legacy password-cookie auto-login removed.
// Password hashes must NEVER be stored in cookies.
// The secure token-based remember-me in int/int.php handles auto-login safely.
// If a stale u_password cookie exists, clear it.
if (isset($_COOKIE['u_password'])) {
    royalpanel_setcookie('u_password', '', time() - 3600);
}

$settings = $conn->prepare('SELECT * FROM settings WHERE id=:id');
$settings->execute(array('id'=>1));
$settings = $settings->fetch(PDO::FETCH_ASSOC);





if(isset($_SESSION['theme'])):
   $settings['site_theme'] = $_SESSION['theme'];
endif;

define('THEME', $settings['site_theme']);

$loader   = new \Twig\Loader\FilesystemLoader('core/temp/client/'.THEME);
// SECURITY: Twig autoescape defaults to 'html' — never disable for client-facing templates
$twig     = new \Twig\Environment($loader);



$user = $conn->prepare('SELECT * FROM clients WHERE client_id=:id');
$user->execute(array('id'=>$_SESSION['neira_userid'] ));
$user = $user->fetch(PDO::FETCH_ASSOC);
$user['auth']     = $_SESSION['neira_userlogin'];
$user['access']   = json_decode($user['access'],true);
$user['u_balance'] = $user['balance'];


$currency = [];



    $define = filter_var($_SESSION["curid"] ?? null, FILTER_VALIDATE_INT);


    if($define){
        $currency = $conn->prepare("SELECT * FROM currency WHERE id=:id AND status='1' AND nouse='2' AND value>0");
    $currency->execute(array("id"=>$define));
    $currency = $currency->fetch(PDO::FETCH_ASSOC);

    }else{
      $currency = $conn->prepare("SELECT * FROM currency WHERE id=:id AND status='1' AND nouse='2' AND value>0");
    $currency->execute(array("id"=>$settings['site_currency']));
    $currency = $currency->fetch(PDO::FETCH_ASSOC);

    }
    if (!$currency) {
      unset($_SESSION['curid']);
      $fallbackCurrency = $conn->prepare("SELECT * FROM currency WHERE id=:id AND status='1' AND nouse='2' AND value>0");
      $fallbackCurrency->execute(['id'=>(int)$settings['site_currency']]);
      $currency = $fallbackCurrency->fetch(PDO::FETCH_ASSOC);
    }
    if (!$currency) {
      $currency = ['id'=>0, 'name'=>'USD', 'symbol'=>'$', 'value'=>1.0, 'inverse_value'=>1.0];
    }




$currencies = $conn->prepare('SELECT * FROM currency WHERE status=:status AND nouse=\'2\' AND value>0 ORDER BY CASE WHEN id=' . (int)$settings['site_currency'] . ' THEN 0 ELSE 1 END, sort_order ASC, name ASC');
$currencies->execute(array(
    'status' => 1
));
$currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);

foreach ( glob(__DIR__.'/scriptFunc/*.php') as $helper ) {
  require $helper;
}

if ($user !== false) {
  $convertedBalance = (float)($user['u_balance'] ?? 0) * (float)($currency['value'] ?? 1);
  $user['balance_display'] = function_exists('balanceFormat')
    ? balanceFormat($convertedBalance)
    : number_format($convertedBalance, 2, '.', '');
}

foreach ( glob(__DIR__.'/classes/*.php') as $class ) {
  require $class;
}


$timezones  = require __DIR__ . '/../../lib/timezones.php';
