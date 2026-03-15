<?php
$success = false;
$error = false;
$successText = "";
$errorText = "";

if (!isset($settings['recaptcha'])) {
    $settings['recaptcha'] = 1;
}

if (!isset($_SESSION["recaptcha"])) {
    $_SESSION["recaptcha"] = false;
}

if( $_POST ){

  $username       = htmlentities($_POST["username"] ?? "");
  $pass           = htmlentities($_POST["password"] ?? "");
  $captcha        = $_POST['g-recaptcha-response'] ?? '';
  $remember       = isset($_POST["remember"]) ? htmlentities($_POST["remember"]) : null;
  $googlesecret   = $settings["recaptcha_secret"];
   

  $captcha_control= robot("https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" . $captcha . "&remoteip=" . $_SERVER['REMOTE_ADDR']);
  $captcha_control= json_decode($captcha_control);

  if( $settings["recaptcha"] == 2 && $captcha_control->success == false && !empty($_SESSION["recaptcha"])  ){
    $error      = 1;
    $errorText  = "Please verify that you are not a robot.";
      if( $settings["recaptcha"] == 2 ){ $_SESSION["recaptcha"]  = true; }
  }elseif( !userdata_check("username",$username) ){
    $error      = 1;
    $errorText  = "The username you entered was found on the system.";
      if( $settings["recaptcha"] == 2 ){ $_SESSION["recaptcha"]  = true; }
  }elseif( !userlogin_check($username,$pass) ){
    $error      = 1;
    $errorText  = "Your information does not match.";
      if( $settings["recaptcha"] == 2 ){ $_SESSION["recaptcha"]  = true; }
  }elseif( countRow(["table"=>"clients","where"=>["username"=>$username,"client_type"=>1]]) ){
    $error      = 1;
    $errorText  = "Your account is passive.";
      if( $settings["recaptcha"] == 2 ){ $_SESSION["recaptcha"]  = true; }
  }else{
    $row    = $conn->prepare("SELECT * FROM clients WHERE username=:username && password=:password ");
    $row  -> execute(array("username"=>$username,"password"=>md5(sha1(md5($pass))) ));
    $row    = $row->fetch(PDO::FETCH_ASSOC);
    $access = json_decode($row["access"],true);
    
    $currentIp     = GetIP();
    $lastLoginIp   = !empty($row["login_ip"]) ? $row["login_ip"] : "";
    $otpEnabled    = isset($settings['otp']) && $settings['otp'] == 2;
    
    // Normalize IPs for comparison
    $currentIp = trim((string)$currentIp);
    $lastLoginIp = trim((string)$lastLoginIp);
    
    $ipIsTrusted   = !empty($lastLoginIp) && ($lastLoginIp === $currentIp);

    // Debug logging removed
    
      if( !empty($access["admin_access"]) ):
        // If OTP is enabled, only require it if the IP has changed
        if( $otpEnabled && !$ipIsTrusted ){
    	    $_SESSION["neira_userpass"]       = md5(sha1(md5($pass)));

   $otp_code = rand(100000, 999999);

    $_SESSION['otp'] = $otp_code;
 
    
               $email = $row["email"];
               $_SESSION['email']=$email;
     
     if (sendMail(["subject" => "Your OTP Code", "body" => "Your OTP code is: " . $otp_code, "mail" => $email])) {
  header("Location:".site_url("otp"));
     } else {
  header("Location:".site_url("otp"));

    }
 }else{
  
         $_SESSION["neira_adminlogin"] = 1;
	    $_SESSION["neira_userlogin"]      = 1;
	    $_SESSION["neira_userid"]         = $row["client_id"];
	    $_SESSION["neira_userpass"]       = md5(sha1(md5($pass)));
	    $_SESSION["recaptcha"]                = false;

        // Automatically verify OTP if trusted IP
        if ($ipIsTrusted) {
            $_SESSION['otp_verified'] = true;
        }

	    if( $remember ):
	      if( !empty($access["admin_access"]) ):
	        setcookie("a_login", 'ok', time()+(60*60*24*7), '/', null, null, true );
	      endif;
	      setcookie("u_id", $row["client_id"], time()+(60*60*24*7), '/', null, null, true );
	      setcookie("u_password", $row["password"], time()+(60*60*24*7), '/', null, null, true );
	      setcookie("u_login", 'ok', time()+(60*60*24*7), '/', null, null, true );
	    endif;

	    
 	      $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
	      $insert->execute(array("c_id"=>$row["client_id"],"action"=>"Admin logged in.","ip"=>$currentIp,"date"=>date("Y-m-d H:i:s") ));
	      $update = $conn->prepare("UPDATE clients SET login_date=:date, login_ip=:ip WHERE client_id=:c_id ");
	      $update->execute(array("c_id"=>$row["client_id"],"date"=>date("Y.m.d H:i:s"),"ip"=>$currentIp ));
     header("Location:".site_url("admin"));
  
 }
	   else:
	   	$error      = 1;
    	$errorText  = "Administrator account registered with this information was found.";
      endif;
    
      
  }
          
      

}




if( !empty($user["access"]["admin_access"]) && isset($_SESSION["neira_adminlogin"]) && $_SESSION["neira_adminlogin"] && $user["client_type"] == 2 && isset($_COOKIE["a_login"]) && $_COOKIE["a_login"] && $user["login_ip"] == GetIP()):
  header("Location:".site_url("admin"));
	exit();
else:
	require admin_view('login');
endif;

