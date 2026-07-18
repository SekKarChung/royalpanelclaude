<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// Clear all login cookies
royalpanel_setcookie("a_login", "", time() - 3600);
royalpanel_setcookie("u_id", "", time() - 3600);
royalpanel_setcookie("u_password", "", time() - 3600);
royalpanel_setcookie("u_login", "", time() - 3600);

// Redirect to login page
header("Location: " . site_url("admin/login"));
exit();