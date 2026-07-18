<?php
// Respect APP_DEBUG so developers can see fatal errors during development.
if (getenv("APP_DEBUG") === "true") {
    error_reporting(E_ALL);
    ini_set("display_errors", "1");
    ini_set("display_startup_errors", "1");
} else {
    error_reporting(0);
    ini_set("display_errors", "0");
    ini_set("display_startup_errors", "0");
}

// If OTP is enabled globally and the user is an admin, check OTP status
if ($settings["otp"] == 2 && !empty($user["access"]["admin_access"])) {
    // Don't redirect AJAX data endpoints - they need to return JSON, not HTML
    $otpBypassRoutes = ['ajax_data', 'ajax_log'];
    if (!in_array(route(1), $otpBypassRoutes, true)) {
        // If the OTP has not been verified yet, redirect to the OTP page
        if (!isset($_SESSION['otp_verified']) || $_SESSION['otp_verified'] !== true) {
            // But if they aren't even logged in, send them to the login page first.
            if (!isset($_SESSION["neira_adminlogin"])) {
                 // Avoid redirect loop if already on the login page
                 if (route(1) !== 'login') {
                     header('Location:'.site_url('admin/login'));
                     exit;
                 }
            } else {
                 // Only redirect to OTP if they are actually logged in to the admin side
                 if (route(0) !== 'otp') {
                     header('Location:' . site_url('otp'));
                     exit;
                 }
            }
        }
    }
}
$themeBuilderJsonActions = [
    "csrf",
    "preview",
    "block-data",
    "load",
    "save",
    "validate",
    "publish",
    "status",
    "revert",
];

$isThemeBuilderJsonRequest =
    route(1) === "appearance" &&
    route(2) === "themes" &&
    route(4) === "builder" &&
    in_array((string) route(5), $themeBuilderJsonActions, true);

$hasValidAdminSession =
    !empty($user["access"]["admin_access"]) &&
    !empty($_SESSION["neira_adminlogin"]);

if ($isThemeBuilderJsonRequest && !$hasValidAdminSession) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "success" => false,
        "code" => "AUTH_EXPIRED",
        "message" => "Your admin session expired. Sign in again before saving or publishing.",
    ]);
    exit();
}

// Check for valid admin session
// Removed strict IP check which causes redirect loops when switching between client/admin
if (
    !empty($user["access"]["admin_access"]) &&
    isset($_SESSION["neira_adminlogin"]) &&
    $_SESSION["neira_adminlogin"]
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