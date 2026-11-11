<?php

$pageTitle = "Admin Account - Change Password";
$success = false;
$error = false;
$successText = "";
$errorText = "";

// Generate CSRF token if not exists
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if( $_POST ){
    // Validate CSRF token
    if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || (!is_string($_SESSION["csrf_token"] ?? null) || !is_string($_POST["csrf_token"] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]))) {
        $error = 1;
        $errorText = "Invalid security token. Please refresh the page and try again.";
    } else {

  $pass     = $_POST["current_password"];
  $new_pass = $_POST["password"];
  $new_again= $_POST["confirm_password"];

  // Verify current password (bcrypt-first with legacy MD5 fallback)
  // Shared helper: constant-time compare and transparent upgrade of legacy hashes.
  $currentPwOk = royalpanel_verify_password($conn, $user, (string) $pass);

if(empty($pass) || empty($new_pass) || empty($new_again)){
         $error    = 1;
    $errorText= "Do not leave any blank space.";
  }elseif( !$currentPwOk ){
    $error    = 1;
    $errorText= "Your old password is incorrect.";
  }elseif( strlen($new_pass) < 8 ){
    $error    = 1;
    $errorText= "Your password is too short.";
  }elseif( $new_pass != $new_again ){
    $error    = 1;
    $errorText= "The new passwords did not match.";
  }else{
      // Log the password change
      $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
      $insert->execute(array(
          "c_id" => $user["client_id"],
          "action" => "Admin changed password",
          "ip" => GetIP(),
          "date" => date("Y-m-d H:i:s")
      ));

      // Update password and set cookies
      $update = $conn->prepare("UPDATE clients SET password=:pass WHERE client_id=:id ");
      $update = $update->execute(array("id"=>$user["client_id"],"pass"=>password_hash($new_pass, PASSWORD_BCRYPT) ));

      // SECURITY: Password hash is never stored in cookies or session.
      // The secure remember-me token in int/int.php handles persistent login.

      $success = 1;
      $successText = "Password changed successfully.";
    }
  }
}

require admin_view('account');
