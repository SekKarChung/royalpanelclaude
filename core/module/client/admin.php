<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(0);

// If OTP is enabled globally and the user is an admin, check OTP status
if ($settings["otp"] == 2 && !empty($user["access"]["admin_access"])) {
    // If the OTP has not been verified yet, redirect to the OTP page
    if (!isset($_SESSION['otp_verified']) || $_SESSION['otp_verified'] !== true) {
        // But if they aren't even logged in, send them to the login page first.
        if (!isset($_SESSION["neira_adminlogin"])) {
             header('Location:'.site_url('admin/login'));
             exit;
        }
        header('Location:' . site_url('otp'));
        exit;
    }
}

// Check for valid admin session
// Removed strict IP check which causes redirect loops when switching between client/admin
if (
    !empty($user["access"]["admin_access"]) &&
    isset($_SESSION["neira_adminlogin"]) &&
    $_SESSION["neira_adminlogin"] &&
    $user["client_type"] == 2
) {
    if (!route(1)) {
        $route[1] = "index";
    }

    if (!file_exists(admin_controller(route(1)))) {
        $route[1] = "index";
    }

    require admin_controller(route(1));
} else {
    // If not a valid admin, send to login
    $route[1] = "login";
    require admin_controller(route(1));
}