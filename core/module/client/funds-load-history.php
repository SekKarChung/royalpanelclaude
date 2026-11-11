<?php
// DEPRECATED legacy page: /addfunds supersedes this route (S-PAY-02). POST is retired.

  //unset($_SESSION["kashier_code"]);

$title .= $languageArray["addfunds.title"];

if (empty($_SESSION["neira_userlogin"]) || (int) ($user["client_type"] ?? 0) === 1) {
    header("Location:" . site_url("logout"));
    exit();
}
// addfunds.php supersedes this legacy page. Never let it create payments.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    http_response_code(410);
    exit("This endpoint has been retired. Use /addfunds.");
}

if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
    header("Location:" . site_url("verify/sms"));
    exit();
}
if ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
    header("Location:" . site_url("verify/mail"));
    exit();
}

// This retired route has no client template; send browsers to the supported page.
header("Location:" . site_url("addfunds"));
exit();
