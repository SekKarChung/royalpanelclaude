<?php

$title .= $languageArray["signup.title"];

if( $_SESSION["neira_userlogin"]){
  Header("Location:".site_url(''));
  exit;
}
elseif( $settings["register_page"] == 1 ){
  include 'themes/404.php';
die();
}
  $referral       = $_SESSION['referral'];

  if( $_POST ){
    // CSRF Token Validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
      $error      = 1;
      $errorText  = "Invalid security token. Please refresh the page and try again.";
      // Do not store POST data on CSRF failure
    } else {
      foreach ($_POST as $key => $value) {
        if ($key === 'password' || $key === 'password_again' || $key === 'csrf_token' || $key === 'g-recaptcha-response') {
          continue;
        }
        $_SESSION["data"][$key]  = $value;
      }
    }

  if( !$error && $_POST ){

  $first_name     = htmlentities(trim($_POST["first_name"]));
  $last_name      = htmlentities(trim($_POST["last_name"]));
  $email          = mb_strtolower(htmlentities(trim($_POST["email"])));
  $username       = mb_strtolower(htmlentities(trim($_POST["username"])));
  $phone          = htmlentities(trim($_POST["telephone"]));
  $pass           = (string) $_POST["password"];
  $pass_again     = (string) $_POST["password_again"];
  $terms          = htmlentities($_POST["terms"]);
  $captcha        = $_POST['g-recaptcha-response'] ?? '';
  $googlesecret   = $settings["recaptcha_secret"];
  $captcha_enabled = (int) ($settings['recaptcha'] ?? 1) === 2;
  if( $captcha_enabled ){
    $captcha_control = robot("https://www.google.com/recaptcha/api/siteverify?secret=" . rawurlencode((string) $googlesecret) . "&response=" . rawurlencode((string) $captcha) . "&remoteip=" . rawurlencode((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
    $captcha_control = json_decode($captcha_control);
  }else{
    $captcha_control = (object)['success' => true];
  }
  if( $captcha_enabled && (empty($googlesecret) || empty($captcha) || empty($captcha_control->success)) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.recaptcha"];
  }elseif( $settings["name_secret"] == 2 && empty($first_name) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.name"];
  }elseif( $settings["name_secret"] == 2 && empty($last_name) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.name"];
  }elseif( !email_check($email) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.email"];
  }elseif( userdata_check("email",$email) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.email.used"];
  }elseif( !username_check($username) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.username.character"];
  }elseif( userdata_check("username",$username) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.username.used"];
  }elseif( $settings["skype_area"] == 2 && empty($phone)){
    $error      = 1;
    $errorText  = $languageArray["error.signup.telephone"];
  }elseif( $settings["skype_area"] == 2 && !empty($phone) && !preg_match('/^\+?[0-9]{7,15}$/', preg_replace('/[\s\-\(\)]/', '', $phone)) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.telephone"];
  }elseif( (strlen($pass) < 8 || strlen($pass) > 72 || strpos($pass, "\0") !== false) ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.password"];
  }elseif( $pass != $pass_again ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.password.notmatch"];
  }elseif( $settings["terms_checkbox"] == 2 && !$terms ){
    $error      = 1;
    $errorText  = $languageArray["error.signup.terms"];
  }else{
    $apikey = CreateApiKey($_POST);
    $referral_code = substr(bin2hex(random_bytes(8)), 0, 8);

    $conn->beginTransaction();
    $insert = $conn->prepare("INSERT INTO clients SET
    first_name=:first_name,
    last_name=:last_name,
    username=:username,
    email=:email,
    password=:pass,
    lang=:lang,
    telephone=:phone,
    register_date=:date,
    apikey=:key,
    timezone=:timezone,
    referral=:referral,
    referral_code=:referral_code
    ");
    $insert = $insert-> execute(array(
        "lang"=>$selectedLang,
        "first_name"=>$first_name,
        "last_name"=>$last_name,
        "username"=>$username,
        "email"=>$email,
        "pass"=>password_hash($pass, PASSWORD_BCRYPT),
        "phone"=>$phone,
        "date"=>date("Y.m.d H:i:s"),
        'key'=>$apikey,
        "timezone"=>$settings["site_timezone"],
        "referral"=>$referral,
        "referral_code"=>$referral_code
        ));

      if( $insert ): $client_id = $conn->lastInsertId(); endif;
      if( $referral ): $ref = $referral; endif;

    if($settings["free_balance"] == 2):
        $freeAmount = (float) $settings["free_amount"];
        $update = $conn->prepare("UPDATE clients SET balance=:balance WHERE client_id=:id ");
        $update->execute(array("id"=>$client_id,"balance"=>$freeAmount));
        // Create payment record so it shows in admin/payments
        $freePayInsert = $conn->prepare(
            "INSERT INTO payments SET
             client_id=:client_id,
             client_balance=0,
             payment_amount=:amount,
             payment_method=-1,
             payment_status=3,
             payment_delivery=2,
             payment_mode='Manual',
             payment_create_date=:now,
             payment_update_date=:now2,
             payment_note='Free balance on signup',
             payment_bank=0,
             payment_ip=:ip"
        );
        $freePayInsert->execute([
            "client_id" => $client_id,
            "amount" => $freeAmount,
            "now" => date("Y-m-d H:i:s"),
            "now2" => date("Y-m-d H:i:s"),
            "ip" => GetIP(),
        ]);
    endif;

    $insert2= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
    $insert2= $insert2->execute(array("c_id"=>$client_id,"action"=>"User registration made.","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));


      if( $insert && $insert2 ):
        $conn->commit();
        unset($_SESSION["data"]);
        $success    = 1;
        $successText= $languageArray["error.signup.success"];

        // Admin alert: notify on new user registration
        if (class_exists("Logger")) {
            Logger::info(
                "New user registration",
                [
                    "client_id" => $client_id,
                    "username" => $username,
                    "email" => $email,
                    "ip" => GetIP(),
                ],
                "app",
            );
        }
        // Insert notification for admin dashboard
        try {
            $notifStmt = $conn->prepare(
                "INSERT INTO notifications (type, title, message, client_id, created_at) VALUES (:type, :title, :message, :client_id, NOW())"
            );
            $notifStmt->execute([
                "type" => "registration",
                "title" => "New User Registered",
                "message" => "User '{$username}' ({$email}) has registered.",
                "client_id" => $client_id,
            ]);
        } catch (Exception $e) {
            // Notifications table may not exist yet — log and continue
            if (class_exists("Logger")) {
                Logger::warn("Failed to insert registration notification", ["error" => $e->getMessage()], "app");
            }
        }
        // Send admin email alert
        if (function_exists("sendMail") && !empty($settings["admin_mail"])) {
            sendMail([
                "subject" => "New User Registered: {$username}",
                "body" => "A new user has registered on your panel.<br><br>Username: {$username}<br>Email: {$email}<br>IP: " . GetIP(),
                "mail" => $settings["admin_mail"],
            ]);
        }

        echo '<script>setTimeout(function(){window.location="'.site_url('').'"},2000)</script>';
      else:
        $conn->rollBack();
        $error      = 1;
        $errorText  = $languageArray["error.signup.fail"];
      endif;
  }

  }
}
