<?php
// Production: suppress error display
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL & ~E_DEPRECATED); ini_set('display_errors', '0'); // log, never display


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
    if (isset($conn) && is_object($conn) && method_exists($conn, "prepare")) {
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

$timezones = require __DIR__ . '/../../lib/timezones.php';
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
    $successText= "API key has been generated: ".$_SESSION["apikey_success"];
    unset($_SESSION["apikey_success"]);
endif;

if( route(1) == "currency_preferred" ){
    // CSRF: state change must be a POST carrying the session token (never a GET link).
    if (
        ($_SERVER["REQUEST_METHOD"] ?? "") !== "POST" ||
        empty($_POST["csrf_token"]) ||
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], (string) $_POST["csrf_token"])
    ) {
        http_response_code(403);
        exit("Forbidden");
    }
    $id = (int) route(2);
    $currencyExists = $conn->prepare("SELECT 1 FROM currency WHERE id=:id");
    $currencyExists->execute(["id" => $id]);
    if ($currencyExists->fetchColumn()) {
        $update = $conn->prepare("UPDATE clients SET currency=:type WHERE client_id=:id ");
        $update->execute(["id" => $user["client_id"], "type" => $id]);
    }
// SECURITY: Validate redirect URL against internal routes allowlist to prevent open redirect
$allowedRedirects = ['neworder', 'account', 'orders', 'addfunds', 'api', 'support', ''];
$requestedUrl = $_GET['url'] ?? '';
$redirectUrl = in_array($requestedUrl, $allowedRedirects, true) ? $requestedUrl : '';
header("Location:".site_url($redirectUrl));
exit;
 }

// CSRF: every POST on the account page must carry the session token.
$accountCsrfValid = true;
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    if (
        empty($_POST["csrf_token"]) ||
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], (string) $_POST["csrf_token"])
    ) {
        $accountCsrfValid = false;
        $error = 1;
        $errorText = "Invalid security token. Please refresh the page and try again.";
    }
}

if( route(1) == "newapikey" ){
    if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && $accountCsrfValid) {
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
    }
    $_SESSION['account_active_tab'] = 'api';
    header('Location:'.site_url('account'));
    exit;
}elseif( route(1) == "change_lang" && $_POST && $accountCsrfValid ){
    $lang     = $_POST["lang"];

     $_SESSION['lang'] = $lang;

    if($user['auth']){
    $update = $conn->prepare("UPDATE clients SET lang=:lang WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"lang"=>$lang ));

     $_SESSION['account_active_tab'] = 'settings';
     header("Location:".site_url('account'));
     exit;
    }
    else{
          header("Location:".site_url(''));
          exit;
    }



}elseif( route(1) == "timezone" && $_POST && $accountCsrfValid ){
    $timezone = $_POST["timezone"];
    $update   = $conn->prepare("UPDATE clients SET timezone=:timezone WHERE client_id=:id ");
    $update   = $update->execute(array("id"=>$user["client_id"],"timezone"=>$timezone ));

    $_SESSION['account_active_tab'] = 'settings';
    header("Location:".site_url('account'));
    exit;
}elseif( route(1) == "profile" && $_POST && $accountCsrfValid ){
    $company  = isset($_POST["company"]) ? trim($_POST["company"]) : '';
    $update   = $conn->prepare("UPDATE clients SET company=:company WHERE client_id=:id ");
    $update   = $update->execute(array("id"=>$user["client_id"],"company"=>$company ));

    $_SESSION['account_active_tab'] = 'profile';
    header("Location:".site_url('account'));
    exit;
}elseif( route(0) == "account" && $_POST && $accountCsrfValid ){

  $pass     = $_POST["current_password"];
  $new_pass = $_POST["password"];
  $new_again= $_POST["confirm_password"];

  require_once PATH . '/core/lib/passwords.php';
  $currentPwOk = royalpanel_verify_password($conn, $user, (string) $pass);
  if( !$currentPwOk ){
    $error    = 1;
    $errorText= $languageArray["error.account.password.notmach"];
  }elseif( (strlen($new_pass) < 8 || strlen($new_pass) > 72 || strpos($new_pass, "\0") !== false) ){
    $error    = 1;
    $errorText= $languageArray["error.account.password.length"];
  }elseif( $new_pass != $new_again ){
    $error    = 1;
    $errorText= $languageArray["error.account.passwords.notmach"];
  }else{
    $conn->beginTransaction();
      $insert= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
      $insert= $insert->execute(array("c_id"=>$user["client_id"],"action"=>"User password changed","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
      $update = $conn->prepare("UPDATE clients SET password=:pass, auth_version=auth_version+1, remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:id ");
      $update = $update->execute(array("id"=>$user["client_id"],"pass"=>password_hash($new_pass, PASSWORD_BCRYPT) ));
        if( $update && $insert ):
          // SECURITY: Password hash is never stored in cookies or session.
          // The secure remember-me token in int/int.php handles persistent login.

          $conn->commit();
          $_SESSION['auth_version'] = (int) $user['auth_version'] + 1;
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

$levelModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 7 LIMIT 1");
$levelModuleQuery->execute();
$levelModule = $levelModuleQuery->fetch(PDO::FETCH_ASSOC);

$userLevelName = "Default";
$userDiscountPercent = 0;
$nextLevelName = "";
$neededForNextLevel = 0;
$levelSystemActive = 0;
$progressPercent = 0.0;

if ($levelModule && (int)$levelModule["status"] === 2) {
    $levelSystemActive = 1;
    $levelStmt = $conn->prepare("SELECT name, min_spent, discount_percent FROM user_levels WHERE min_spent <= :spent ORDER BY min_spent DESC LIMIT 1");
    $levelStmt->execute(["spent" => (float)$user["spent"]]);
    $userLevel = $levelStmt->fetch(PDO::FETCH_ASSOC);
    $currentMinSpent = 0.0;
    if ($userLevel) {
        $userLevelName = $userLevel["name"];
        $userDiscountPercent = (float)$userLevel["discount_percent"];
        $currentMinSpent = (float)$userLevel["min_spent"];
    }

    $nextLevelStmt = $conn->prepare("SELECT name, min_spent FROM user_levels WHERE min_spent > :spent ORDER BY min_spent ASC LIMIT 1");
    $nextLevelStmt->execute(["spent" => (float)$user["spent"]]);
    $nextLevel = $nextLevelStmt->fetch(PDO::FETCH_ASSOC);
    $progressPercent = 100.0;
    if ($nextLevel) {
        $nextLevelName = $nextLevel["name"];
        $nextMinSpent = (float)$nextLevel["min_spent"];
        $neededForNextLevel = $nextMinSpent - (float)$user["spent"];
        $range = $nextMinSpent - $currentMinSpent;
        if ($range > 0.0) {
            $progressPercent = min(100.0, max(0.0, (((float)$user["spent"] - $currentMinSpent) / $range) * 100));
        } else {
            $progressPercent = 0.0;
        }
    }

    // Fetch all tiers to display in a progress list/timeline
    $allTiersStmt = $conn->prepare("SELECT name, min_spent, discount_percent FROM user_levels ORDER BY min_spent ASC");
    $allTiersStmt->execute();
    $allTiers = $allTiersStmt->fetchAll(PDO::FETCH_ASSOC);
}

$GLOBALS['controllerData'] = array_merge($GLOBALS['controllerData'] ?? [], [
    'userLevelName' => $userLevelName,
    'userDiscountPercent' => $userDiscountPercent,
    'nextLevelName' => $nextLevelName,
    'neededForNextLevel' => $neededForNextLevel,
    'levelSystemActive' => $levelSystemActive,
    'progressPercent' => round($progressPercent, 1),
    'allTiers' => $allTiers ?? []
]);
