<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(10800); // 3 hours
    session_start();
}

// Implement session timeout mechanism (3 hours of inactivity)
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 10800)) {
    // last request was more than 3 hours ago
    session_unset();
    session_destroy();

    // Clear cookies to prevent auto-login via "Remember Me"
    if (isset($_COOKIE['u_id'])) {
        setcookie('u_id', '', time() - 3600, '/', null, null, true);
        unset($_COOKIE['u_id']);
    }
    if (isset($_COOKIE['u_password'])) {
        setcookie('u_password', '', time() - 3600, '/', null, null, true);
        unset($_COOKIE['u_password']);
    }
    if (isset($_COOKIE['u_login'])) {
        setcookie('u_login', '', time() - 3600, '/', null, null, true);
        unset($_COOKIE['u_login']);
    }
}
$_SESSION['LAST_ACTIVITY'] = time();

ob_start();
 

foreach ( glob(__DIR__.'/include/*.php') as $include ) {
  require $include;
}
 
$config = require __DIR__.'/config.php';

try {
    $conn = new PDO("mysql:host=" . $config["db"]["host"] . ";dbname=" . $config["db"]["name"] . ";charset=" . $config["db"]["charset"], $config["db"]["user"], $config["db"]["pass"]);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // PHP 8 compatible settings
    $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Database connection failed: " . (ini_get('display_errors') ? $e->getMessage() : "Please check your database configuration"));
}

 ini_set('log_errors',0);
  
if (!isset($_SESSION['neira_userlogin']) && isset($_COOKIE['u_id'], $_COOKIE['u_login'], $_COOKIE['u_password'])):

  $row      = $conn->prepare('SELECT * FROM clients WHERE client_id=:id');
  $row      ->execute(array('id'=>$_COOKIE['u_id'] ));
  $row      = $row->fetch(PDO::FETCH_ASSOC);
  $access   = json_decode($row['access'],true);
  $password = $row['password'];

  if( isset($_COOKIE['u_password']) && $_COOKIE['u_password'] == $password ):
    $_SESSION['neira_userlogin']      = 1;
    $_SESSION['neira_userid']         = $row['client_id'];
    $_SESSION['neira_userpass']       = $row['password'];
    //   if( $access['admin_access'] ):
    //     $_SESSION['neira_adminlogin'] = 1;
    //   endif;
  else:
    unset($_SESSION['neira_userlogin']);
    unset($_SESSION['neira_userid']);
    unset($_SESSION['neira_userpass']);
    unset($_SESSION['neira_adminlogin']);
    unset($_SESSION);
    setcookie('u_id', $row['client_id'], time()-(60*60*24*7), '/', null, null, true );
    setcookie('u_password', $row['password'], time()-(60*60*24*7), '/', null, null, true );
    setcookie('u_login', 'ok', time()-(60*60*24*7), '/', null, null, true );
    session_destroy();
  endif;

endif;

$settings = $conn->prepare('SELECT * FROM settings WHERE id=:id');
$settings->execute(array('id'=>1));
$settings = $settings->fetch(PDO::FETCH_ASSOC);


if(isset($_GET['preview_theme'])):
   $settings['site_theme'] = $_GET['preview_theme'];
elseif(isset($_SESSION['theme'])):
   $settings['site_theme'] = $_SESSION['theme'];
endif;

define('THEME', $settings['site_theme']);

$loader   = new \Twig\Loader\FilesystemLoader('core/temp/client/'.THEME);
$twig     = new \Twig\Environment($loader, ['autoescape' => false, 'debug' => true]);
if (!isset($twig->getExtensions()['Twig\Extension\DebugExtension'])) {
    $twig->addExtension(new \Twig\Extension\DebugExtension());
}

// Decoration Settings
try {
    $decorationSettings = $conn->query("SELECT * FROM decoration WHERE id=1")->fetch(PDO::FETCH_ASSOC);
    if($decorationSettings) {
        // Ensure is_active is an integer to avoid Twig/JS falsy issues with "0"
        $decorationSettings['is_active'] = (int)$decorationSettings['is_active'];
        $twig->addGlobal('decoration', $decorationSettings);
    }
} catch (Exception $e) {
    // Ignore if table doesn't exist yet
}



$user = $conn->prepare('SELECT * FROM clients WHERE client_id=:id');
$user->execute(array('id'=>$_SESSION['neira_userid'] ));
$user = $user->fetch(PDO::FETCH_ASSOC);
$user['auth']     = $_SESSION['neira_userlogin'];
$user['access']   = json_decode($user['access'],true);

// Admins should never be forced through frontend mail/sms verification
if (!empty($user['access']['admin_access'])) {
    $user['mail_verify'] = 2;
    $user['sms_verify']  = 2;
}

// --- Timezone priority: User > Site > Default ---
$final_timezone_offset = null;
if (isset($user['timezone'])) {
    // User timezone is stored as an offset string in the database (e.g. "-18000" for EST)
    $final_timezone_offset = $user['timezone'];
} elseif (!empty($settings['site_timezone'])) {
    $final_timezone_offset = $settings['site_timezone'];
}

if ($final_timezone_offset !== null) {
    // Attempt to find a timezone name that matches the offset
    $timezone_identifiers = DateTimeZone::listIdentifiers();
    $timezone_set = false;
    
    // Optimization: Check if offset matches common timezones directly if possible or just iterate
    foreach ($timezone_identifiers as $identifier) {
        $date_time_zone = new DateTimeZone($identifier);
        $date_time = new DateTime('now', $date_time_zone);
        
        // Check if the offset matches
        if ($date_time_zone->getOffset($date_time) == $final_timezone_offset) {
            date_default_timezone_set($identifier);
            $timezone_set = true;
            break;
        }
    }
    
    if (!$timezone_set) {
        date_default_timezone_set('Asia/Kolkata'); // Fallback if offset not found
    }
} else {
    date_default_timezone_set('Asia/Kolkata'); // Fallback if no timezone is set
}
// --- End Timezone ---

$user['u_balance'] = $user['balance'];
$currencySuffix = is_array($currency ?? null) ? ($currency['symbol'] ?? '') : ((string)($currency ?? ''));
$user['balance'] = $user['balance'] . $currencySuffix;


$currency = [];
    
    
   
    $define =$_SESSION["curid"];

    
    if($define){
        $currency = $conn->prepare("SELECT * FROM currency WHERE id=:id");
    $currency->execute(array("id"=>$_SESSION["curid"]));
    $currency = $currency->fetch(PDO::FETCH_ASSOC);
  
    }else{
      $currency = $conn->prepare("SELECT * FROM currency WHERE id=:id");
    $currency->execute(array("id"=>$settings['site_currency']));
    $currency = $currency->fetch(PDO::FETCH_ASSOC);
     
    }
     
     
    
     
$currencies = $conn->prepare('SELECT * FROM currency WHERE status=:status ORDER BY CASE WHEN id="'.$settings['site_currency'].'" THEN 0 ELSE 1 END, name ASC');
$currencies->execute(array(
    'status' => 1
));
$currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);

foreach ( glob(__DIR__.'/scriptFunc/*.php') as $helper ) {
  require $helper;
}

foreach ( glob(__DIR__.'/classes/*.php') as $class ) {
  require $class;
}

 
$timezones = [
  ['label'=>'(UTC -12:00) Baker/Howland Island','timezone'=>'-43200'],
  ['label'=>'(UTC -11:00) Niue','timezone'=>'-39600'],
  ['label'=>'(UTC -10:00) Hawaii-Aleutian Standard Time, Cook Islands, Tahiti','timezone'=>'-36000'],
  ['label'=>'(UTC -9:30) Marquesas Islands','timezone'=>'-34200'],
  ['label'=>'(UTC -9:00) Alaska Standard Time, Gambier Islands','timezone'=>'-32400'],
  ['label'=>'(UTC -8:00) Pacific Standard Time, Clipperton Island','timezone'=>'-28800'],
  ['label'=>'(UTC -7:00) Mountain Standard Time','timezone'=>'-25200'],
  ['label'=>'(UTC -6:00) Central Standard Time','timezone'=>'-21600'],
  ['label'=>'(UTC -5:00) Eastern Standard Time, Western Caribbean Standard Time','timezone'=>'-18000'],
  ['label'=>'(UTC -4:30) Venezuelan Standard Time','timezone'=>'-16200'],
  ['label'=>'(UTC -4:00) Atlantic Standard Time, Eastern Caribbean Standard Time','timezone'=>'-14400'],
  ['label'=>'(UTC -3:30) Newfoundland Standard Time','timezone'=>'-12600'],
  ['label'=>'(UTC -3:00) Argentina, Brazil, French Guiana, Uruguay','timezone'=>'-10800'],
  ['label'=>'(UTC -2:00) South Georgia/South Sandwich Islands','timezone'=>'-7200'],
  ['label'=>'(UTC -1:00) Azores, Cape Verde Islands','timezone'=>'-3600'],
  ['label'=>'(UTC) Greenwich Mean Time, Western European Time','timezone'=>'0'],
  ['label'=>'(UTC +1:00) Central European Time, West Africa Time','timezone'=>'3600'],
  ['label'=>'(UTC +2:00) Central Africa Time, Eastern European Time, Kaliningrad Time','timezone'=>'7200'],
  ['label'=>'(UTC +3:00) Moscow Time, East Africa Time, Arabia Standard Time','timezone'=>'10800'],
  ['label'=>'(UTC +3:30) Iran Standard Time','timezone'=>'12600'],
  ['label'=>'(UTC +4:00) Azerbaijan Standard Time, Samara Time','timezone'=>'14400'],
  ['label'=>'(UTC +4:30) Afghanistan','timezone'=>'16200'],
  ['label'=>'(UTC +5:00) Pakistan Standard Time, Yekaterinburg Time','timezone'=>'18000'],
  ['label'=>'(UTC +5:30) Indian Standard Time, Sri Lanka Time','timezone'=>'19800'],
  ['label'=>'(UTC +5:45) Nepal Time','timezone'=>'20700'],
  ['label'=>'(UTC +6:00) Bangladesh Standard Time, Bhutan Time, Omsk Time','timezone'=>'21600'],
  ['label'=>'(UTC +6:30) Cocos Islands, Myanmar','timezone'=>'23400'],
  ['label'=>'(UTC +7:00) Krasnoyarsk Time, Cambodia, Laos, Thailand, Vietnam','timezone'=>'25200'],
  ['label'=>'(UTC +8:00) Australian Western Standard Time, Beijing Time, Irkutsk Time','timezone'=>'28800'],
  ['label'=>'(UTC +8:45) Australian Central Western Standard Time','timezone'=>'31500'],
  ['label'=>'(UTC +9:00) Japan Standard Time, Korea Standard Time, Yakutsk Time','timezone'=>'32400'],
  ['label'=>'(UTC +9:30) Australian Central Standard Time','timezone'=>'34200'],
  ['label'=>'(UTC +10:00) Australian Eastern Standard Time, Vladivostok Time','timezone'=>'36000'],
  ['label'=>'(UTC +10:30) Lord Howe Island','timezone'=>'37800'],
  ['label'=>'(UTC +11:00) Srednekolymsk Time, Solomon Islands, Vanuatu','timezone'=>'39600'],
  ['label'=>'(UTC +11:30) Norfolk Island','timezone'=>'41400'],
  ['label'=>'(UTC +12:00) Fiji, Gilbert Islands, Kamchatka Time, New Zealand Standard Time','timezone'=>'43200'],
  ['label'=>'(UTC +12:45) Chatham Islands Standard Time','timezone'=>'45900'],
  ['label'=>'(UTC +13:00) Samoa Time Zone, Phoenix Islands Time, Tonga','timezone'=>'46800'],
  ['label'=>'(UTC +14:00) Line Islands','timezone'=>'50400']
];

