<?php

if ((int) ($settings["google"] ?? 1) !== 2) {
    http_response_code(404);
    require PATH . '/core/temp/404.php';
    exit;
}
function sir($username){
    global $conn;

     $row    = $conn->prepare("SELECT * FROM clients WHERE username=:username");
        $row  -> execute(array("username"=>$username));
        $row    = $row->fetch(PDO::FETCH_ASSOC);
        return $row['client_id'];

}

function generateRandomUsernamePassword($usernameLength = 8, $passwordLength = 12) {
     $usernameChars = 'abcdefghijklmnopqrstuvwxyz0123456789';
     $passwordChars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+-={}[]|:;"<>,.?/';

     $username = '';
     $password = '';

     for ($i = 0; $i < $usernameLength; $i++) {
        $username .= $usernameChars[random_int(0, strlen($usernameChars) - 1)];
     }

     for ($i = 0; $i < $passwordLength; $i++) {
        $password .= $passwordChars[random_int(0, strlen($passwordChars) - 1)];
     }

     return array('username' => $username, 'password' => $password);
}
function generateApiKeys() {
  $length = 32;
  $bytes = random_bytes($length);
  $hex = bin2hex($bytes);
  return $hex;
}
function convertEmailToUsername($email) {
   $username = strstr($email, '@', true);

   $username = str_replace('.', '', $username);

  return $username;
}
 $client = new \Google\Client();
 $client->setClientId($settings["gsecret"]);
 $client->setClientSecret($settings["gkey"]);
 $client->setRedirectUri(site_url("google"));

 $client->addScope("email");
$client->addScope("profile");


if(isset($_REQUEST['code'])):

    // OAuth CSRF protection: the callback state must match the session value
    // created when the authorize URL was issued (S-AUTH-04).
    $returnedState = (string) ($_GET["state"] ?? "");
    if (empty($_SESSION["google_oauth_state"])
        || !hash_equals((string) $_SESSION["google_oauth_state"], $returnedState)) {
        unset($_SESSION["google_oauth_state"]);
        header("Location:" . site_url(""));
        exit();
    }
    unset($_SESSION["google_oauth_state"]);

    $remember = isset($_POST['remember']) ? true : false;

    $token = $client->fetchAccessTokenWithAuthCode($_REQUEST['code']);

    if(!isset($token["error"])){

        $client->setAccessToken($token['access_token']);

         $google_oauth = new \Google\Service\Oauth2($client);
        $google_account_info = $google_oauth->userinfo->get();

            $_SESSION['login_id'] = (string)$google_account_info->id;
           $name= $google_account_info->name;


  $email=$google_account_info->email;
        if (!$google_account_info->verifiedEmail || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            header('Location:'.site_url('auth/login')); exit;
        }

        if(userdata_check("email",$email) ){
          $row    = $conn->prepare("SELECT * FROM clients WHERE email=:email");
        $row  -> execute(array("email"=>$email));
        $row    = $row->fetch(PDO::FETCH_ASSOC);
        $access = json_decode($row["access"] ?? "{}",true) ?: [];

        unset($_SESSION["recaptcha"]);

        session_regenerate_id(true);
        if ((int) ($row["client_type"] ?? 0) === 1) {
            header("Location:" . site_url("logout"));
            exit();
        }
        $_SESSION["neira_userlogin"]      = 1;
        $_SESSION["neira_userid"]         = $row["client_id"];
        $_SESSION["auth_version"] = (int) $row["auth_version"];
        unset($_SESSION["otp_verified"], $_SESSION["admin_otp"], $_SESSION["neira_adminlogin"]);
        $_SESSION["recaptcha"]                = false;
        if( !empty($access["admin_access"]) ):
            $_SESSION["neira_adminlogin"] = 1;
        endif;
        if( $remember ){
            if(!empty($access["admin_access"])):
                royalpanel_setcookie("a_login", 'ok', strtotime('+7 days'));
            endif;
            royalpanel_setcookie("u_id", $row["client_id"], strtotime('+7 days'));
            royalpanel_setcookie("u_login", 'ok', strtotime('+7 days'));
        }else{
            royalpanel_setcookie("u_id", $row["client_id"], strtotime('+7 days'));
            royalpanel_setcookie("u_login", 'ok', strtotime('+7 days'));
        }


        $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
        $insert->execute(array("c_id"=>$row["client_id"],"action"=>"Member logged in.","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
        $update = $conn->prepare("UPDATE clients SET login_date=:date, login_ip=:ip WHERE client_id=:c_id ");
        $update->execute(array("c_id"=>$row["client_id"],"date"=>date("Y-m-d H:i:s"),"ip"=>GetIP() ));
        header('Location:'.site_url(''));
        exit;

    }else{
       $credentials = generateRandomUsernamePassword();
$base_username = convertEmailToUsername($email);
$username = $base_username;
$suffix = 1;
$max_attempts = 100;
while (userdata_check("username", $username) && $suffix <= $max_attempts) {
    $username = $base_username . $suffix;
    $suffix++;
}
// If all 100 suffix attempts are taken, generate a random username
if (userdata_check("username", $username)) {
    $username = 'user_' . bin2hex(random_bytes(6));
    while (userdata_check("username", $username)) {
        $username = 'user_' . bin2hex(random_bytes(6));
    }
}
$pass = $credentials['password'];

  $referral       = ($_SESSION['referral'] ?? '');

        if( userdata_check("email",$email) ){
          header('Location:'.site_url('')); exit;


     }else{

    $apikey = generateApiKeys();
    $referral_code = bin2hex(random_bytes(8));

    $conn->beginTransaction();
    $insert = $conn->prepare("INSERT INTO clients SET
       first_name=:first_name,
       username=:username,
       email=:email,
       password=:password,
       register_date=:date,
       debit_limit=0, coustm_rate=0, login_ip=:login_ip, login_date=:login_date, register_ip=:register_ip,
       apikey=:key,
       timezone=:timezone,
       referral=:referral,
       referral_code=:referral_code
    ");
$insert = $insert->execute(array(
        "first_name"=>$name,
        "username"=>$username,
        "email"=>$email,
        "password"=>password_hash($pass, PASSWORD_BCRYPT),
        "date"=>date("Y-m-d H:i:s"),
        "register_ip"=>GetIP(),
        "login_ip"=>GetIP(),
        "login_date"=>date("Y-m-d H:i:s"),
        'key'=>$apikey,
        "timezone"=>$settings["site_timezone"],
        "referral"=>$referral,
        "referral_code"=>$referral_code
));
      if( $insert ):
                  $conn->commit();

          $client_id = sir($username);

       session_regenerate_id(true);
       $_SESSION["neira_userlogin"]      = 1;
        $_SESSION["neira_userid"]         = $client_id;
        $versionStmt = $conn->prepare("SELECT auth_version FROM clients WHERE client_id=:id");
        $versionStmt->execute(["id" => $client_id]);
        $_SESSION["auth_version"] = (int) $versionStmt->fetchColumn();
        unset($_SESSION["otp_verified"], $_SESSION["admin_otp"], $_SESSION["neira_adminlogin"]);
        $_SESSION["recaptcha"]                = false;


            royalpanel_setcookie("u_id", $client_id, strtotime('+7 days'));
            royalpanel_setcookie("u_login", 'ok', strtotime('+7 days'));


           $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
        $insert->execute(array("c_id"=>$client_id,"action"=>"Login with google.","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
               header('Location:'.site_url('')); exit;
else:
            $conn->rollBack();
               header('Location:'.site_url('')); exit;

          endif;



    }

    }

            }
            else{
        header('Location:'.site_url('')); exit;
 }



else:

                    $_SESSION["google_oauth_state"] = bin2hex(random_bytes(16));
                    $client->setState($_SESSION["google_oauth_state"]);
                    header('location:'.$client->createAuthUrl()); exit;



  endif; ?>