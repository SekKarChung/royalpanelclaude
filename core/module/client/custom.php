<?php
// Context: Client page controller for custom dynamic routes
// Imports: Global $conn, $user, $settings, $languageArray

$customPageStmt = $conn->prepare("SELECT page_name FROM pages WHERE page_get = :slug");
$customPageStmt->execute(["slug" => route(0)]);
$customPageTitle = $customPageStmt->fetchColumn() ?: "Page";

$title .= htmlspecialchars($customPageTitle, ENT_QUOTES, 'UTF-8');

if ($user["client_type"] == 1) {
    header("Location:" . site_url('logout'));
    exit();
}

if ($_SESSION["neira_userlogin"] == 1) {
    if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
        header("Location:" . site_url('verify/sms'));
        exit();
    }
    if ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
        header("Location:" . site_url('verify/mail'));
        exit();
    }
}
