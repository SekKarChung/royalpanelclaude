<?php
// Context: Client page controller for custom dynamic routes
// Imports: Global $conn, $user, $settings, $languageArray, $requestedRouteSlug

// Custom routes are remapped to this controller; the requested slug was
// captured before remapping. Never query the literal "custom" controller
// name and never substitute the dashboard (F02).
$customRequestedSlug = strtolower(
    trim((string) ($requestedRouteSlug ?? "")),
);
if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $customRequestedSlug)) {
    include controller("404");
    return;
}

$customPageStmt = $conn->prepare(
    "SELECT page_name FROM pages WHERE page_get = :slug",
);
$customPageStmt->execute(["slug" => $customRequestedSlug]);
$customPageRow = $customPageStmt->fetch(PDO::FETCH_ASSOC);
if (!$customPageRow) {
    include controller("404");
    return;
}
$customPageTitle = (string) ($customPageRow["page_name"] ?? "");
if ($customPageTitle === "") {
    $customPageTitle = "Page";
}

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
