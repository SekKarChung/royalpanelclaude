<?php
// Client-side Updates Page Controller
if ($_SESSION["neira_userlogin"] != 1 || ($user["client_type"] ?? 0) == 1) {
    header("Location:" . site_url("logout"));
    exit();
}

if ((int)($settings["sms_verify"] ?? 0) === 2 && (int)($user["sms_verify"] ?? 0) !== 2) {
    header("Location:" . site_url("verify/sms"));
    exit();
}

if ((int)($settings["mail_verify"] ?? 0) === 2 && (int)($user["mail_verify"] ?? 0) !== 2) {
    header("Location:" . site_url("verify/mail"));
    exit();
}

$updatesModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 8 LIMIT 1");
$updatesModuleQuery->execute();
$updatesModule = $updatesModuleQuery->fetch(PDO::FETCH_ASSOC);

if (!$updatesModule || (int)$updatesModule["status"] !== 2) {
    require PATH . '/core/temp/404.php';
    exit();
}

$title = "Service Updates";

$stmt = $conn->query("SELECT * FROM service_updates ORDER BY id DESC LIMIT 50");
$updatesList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$GLOBALS['controllerData'] = [
    "updatesList" => $updatesList
];
