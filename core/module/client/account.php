<?php
// Enable all error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(0);

// Initialize variables
if (!function_exists('account_debug')) {
    function account_debug($msg) {
        $logFile = __DIR__ . '/../../../debug_account.log';
        $entry = date('Y-m-d H:i:s') . " [IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'Unknown') . "] " . $msg . PHP_EOL;
        @file_put_contents($logFile, $entry, FILE_APPEND);
    }
}

account_debug("--- Account Page Accessed ---");
account_debug("Route(0): " . (function_exists('route') ? route(0) : 'undef'));
account_debug("Route(1): " . (function_exists('route') ? route(1) : 'undef'));
account_debug("Method: " . $_SERVER['REQUEST_METHOD']);
account_debug("POST: " . print_r($_POST, true));
account_debug("Active Tab Session: " . ($_SESSION['account_active_tab'] ?? 'NULL'));


$title = '';
$languageArray = $languageArray ?? [];
$user = $user ?? ['timezone' => '0', 'apikey' => ''];
$settings = $settings ?? [];

// Initialize site array with languages
if (!isset($site) || !is_array($site)) {
    $site = [];
}
if (!isset($site['languages']) || !is_array($site['languages'])) {
    $site['languages'] = [];
    
    // Get languages from database if possible
    if (isset($conn) && $conn instanceof PDO) {
        try {
            $langStmt = $conn->prepare('SELECT * FROM languages WHERE language_type=:type');
            $langStmt->execute(['type' => 2]);
            $languages = $langStmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($languages as $language) {
                $l = [];
                $l['name'] = $language['language_name'] ?? '';
                $l['code'] = $language['language_code'] ?? '';
                $site['languages'][] = $l;
            }
        } catch (Exception $e) {
            // Silently fail if database query fails
        }
    }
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
$title .= $languageArray["account.title"];

// Determine active tab after redirects
$active_tab = null;
if (isset($_SESSION['account_active_tab'])) {
    $active_tab = $_SESSION['account_active_tab'];
    unset($_SESSION['account_active_tab']);
}
$GLOBALS['controllerData']['active_tab'] = $active_tab;

if( !isset($_SESSION["neira_userlogin"]) || $_SESSION["neira_userlogin"] != 1  || !isset($user["client_type"]) || $user["client_type"] == 1  ){
  Header("Location:".site_url('logout'));
  exit;
}

if(isset($_SESSION["neira_userlogin"]) && $_SESSION["neira_userlogin"] == 1 ):
if(isset($settings["sms_verify"]) && $settings["sms_verify"] == 2 && isset($user["sms_verify"]) && $user["sms_verify"] != 2){
    header("Location:".site_url('verify/sms'));
    exit;
}
if(isset($settings["mail_verify"]) && $settings["mail_verify"] == 2 && isset($user["mail_verify"]) && $user["mail_verify"] != 2 ){
    header("Location:".site_url('verify/mail'));
    exit;
}
endif;

if (isset($user["apikey"]) && function_exists('private_str')) {
    $user["apikey"] = private_str($user["apikey"], 10, 12);
} else {
    $user["apikey"] = $user["apikey"] ?? '';
}

if(isset($_SESSION["apikey_success"])):
    $success    = 1;
    $successText= "API key has been generated: <br>".$_SESSION["apikey_success"];
    unset($_SESSION["apikey_success"]);
endif;    

if( route(1) == "currency_preferred" ){
    
  
$conn->beginTransaction();
    $id = route(2);
    $update = $conn->prepare("UPDATE clients SET currency=:type WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"type"=>$id ));
    $conn->commit();
$redirectUrl = (isset($_GET['url']) && $_GET['url'] == 'neworder') ? '' : (isset($_GET['url']) ? $_GET['url'] : '');
header("Location:".site_url($redirectUrl));
exit;
 } 
 
if( route(1) == "newapikey" ){
    $conn->beginTransaction();
    $insert= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
    $insert= $insert->execute(array("c_id"=>$user["client_id"],"action"=>"API Key değiştirildi","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
    $apikey = CreateApiKey(["email"=>$user["email"],"username"=>$user["username"]]);
    $update = $conn->prepare("UPDATE clients SET apikey=:key WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"key"=>$apikey ));
    if( $update && $insert ):
      $conn->commit();
      $_SESSION["apikey_success"] = $apikey;
    else:
      $conn->rollBack();
    endif;
    $_SESSION['account_active_tab'] = 'api';
    account_debug("API Key updated. Redirecting to: " . site_url('account'));
    header('Location:'.site_url('account'));
    exit;
}elseif( route(1) == "change_lang" && $_POST ){
    $lang     = $_POST["lang"];
    
     $_SESSION['lang'] = $lang;
     
    if($user['auth']){
    $update = $conn->prepare("UPDATE clients SET lang=:lang WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"lang"=>$lang ));
    
     $_SESSION['account_active_tab'] = 'settings';
     account_debug("Language updated. Redirecting to: " . site_url('account'));
     header("Location:".site_url('account'));
     exit;
    }
    else{
          header("Location:".site_url(''));
          exit;
    }
    
   
   
}elseif( route(1) == "timezone" && $_POST ){
    $timezone = $_POST["timezone"];
    $update   = $conn->prepare("UPDATE clients SET timezone=:timezone WHERE client_id=:id ");
    $update   = $update->execute(array("id"=>$user["client_id"],"timezone"=>$timezone ));
    
    $_SESSION['account_active_tab'] = 'settings';
    account_debug("Timezone updated. Redirecting to: " . site_url('account'));
    header("Location:".site_url('account'));
    exit;
}elseif( route(0) == "account" && $_POST ){

  $pass     = $_POST["current_password"];
  $new_pass = $_POST["password"];
  $new_again= $_POST["confirm_password"];

  if( !userdata_check('password',md5(sha1(md5($pass)))) ){
    $error    = 1;
    $errorText= $languageArray["error.account.password.notmach"];
  }elseif( strlen($new_pass) < 8 ){
    $error    = 1;
    $errorText= $languageArray["error.account.password.length"];
  }elseif( $new_pass != $new_again ){
    $error    = 1;
    $errorText= $languageArray["error.account.passwords.notmach"];
  }else{
    $conn->beginTransaction();
      $insert= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
      $insert= $insert->execute(array("c_id"=>$user["client_id"],"action"=>"User password changed","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
      $update = $conn->prepare("UPDATE clients SET password=:pass WHERE client_id=:id ");
      $update = $update->execute(array("id"=>$user["client_id"],"pass"=>md5(sha1(md5($new_pass))) ));
        if( $update && $insert ):
          $_SESSION["neira_userpass"]       = md5(sha1(md5($new_pass)));
          setcookie("u_password", md5(sha1(md5($new_pass))), time()+(60*60*24*7), '/', null, null, true );

          $conn->commit();
          $success    = 1;
          $successText= $languageArray["error.account.password.success"];

        else:
          $conn->rollBack();
          $error    = 1;
          $errorText= $languageArray["error.account.password.fail"];
        endif;
  }
  $active_tab = 'security';
  $_SESSION['account_active_tab'] = 'security';
  $GLOBALS['controllerData']['active_tab'] = 'security';

}
