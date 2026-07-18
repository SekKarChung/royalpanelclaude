<?php

$title .= $languageArray["faq.title"] ?? "FAQ";

if (($user["client_type"] ?? 0) == 1) {
    header("Location:" . site_url("logout"));
    exit();
}

// Match the existing menu visibility rules used by the other system pages.
$menuStmt = $conn->prepare(
    "SELECT * FROM menu WHERE tag = :tag ORDER BY menu_order ASC LIMIT 1",
);
$menuStmt->execute(["tag" => "faq"]);
$menuCheck = $menuStmt->fetch(PDO::FETCH_ASSOC);

if ($_SESSION["neira_userlogin"] != 1) {
    if (!(isset($menuCheck["status"]) && $menuCheck["status"] == 2)) {
        header("Location:" . site_url(""));
        exit();
    }
} else {
    if (!(isset($menuCheck["public"]) && $menuCheck["public"] == 2)) {
        header("Location:" . site_url(""));
        exit();
    }
}

if ($_SESSION["neira_userlogin"] == 1) {
    if (($settings["sms_verify"] ?? 0) == 2 && ($user["sms_verify"] ?? 0) != 2) {
        header("Location:" . site_url("verify/sms"));
        exit();
    }

    if (($settings["mail_verify"] ?? 0) == 2 && ($user["mail_verify"] ?? 0) != 2) {
        header("Location:" . site_url("verify/mail"));
        exit();
    }
}
