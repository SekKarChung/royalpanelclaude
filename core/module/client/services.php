<?php
declare(strict_types=1);

require_once __DIR__ . "/../../lib/services_page.php";

$title .= $languageArray["services.title"] ?? "Services";

if (
    (int) ($settings["service_list"] ?? 0) === 1 &&
    empty($_SESSION["neira_userlogin"])
) {
    header("Location:" . site_url());
    exit();
}

if (!empty($_SESSION["neira_userlogin"])) {
    if (
        (int) ($settings["sms_verify"] ?? 0) === 2 &&
        (int) ($user["sms_verify"] ?? 0) !== 2
    ) {
        header("Location:" . site_url("verify/sms"));
        exit();
    }
    if (
        (int) ($settings["mail_verify"] ?? 0) === 2 &&
        (int) ($user["mail_verify"] ?? 0) !== 2
    ) {
        header("Location:" . site_url("verify/mail"));
        exit();
    }
}

$clientId = is_array($user) ? (int) ($user["client_id"] ?? 0) : 0;
$languageCode = is_array($user) ? (string) ($user["lang"] ?? ($_SESSION["lang"] ?? "en")) : ($_SESSION["lang"] ?? "en");
$avarageTime = (int) ($settings["avarage"] ?? 0) === 2;

$categories = servicesPageFetchCatalog(
    $conn,
    $clientId,
    $languageCode,
    is_array($currency) ? $currency : ["value" => 1, "symbol" => ""],
    $avarageTime,
    $languageArray["monitor.error"] ?? "Not Enough Data",
    is_array($user) ? $user : null,
);

$GLOBALS["controllerData"] = array_merge($GLOBALS["controllerData"] ?? [], [
    "serviceCategory" => $categories,
    "categories" => $categories,
    "avarageTime" => $avarageTime,
]);

// Fetch client's favorite services (safe — wrapped in try/catch for missing table)
$favorites = [];
if (is_array($user) && !empty($user["client_id"])) {
    try {
        $favStmt = $conn->prepare("SELECT service_id FROM client_favorites WHERE client_id = :cid");
        $favStmt->execute(["cid" => (int)$user["client_id"]]);
        $favorites = $favStmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        // Table might not exist yet — ignore silently
        $favorites = [];
    }
}
$GLOBALS["controllerData"]["favorite_services"] = array_map('intval', $favorites);
@file_put_contents(PATH . "/logs/favorite_debug.log", date('[Y-m-d H:i:s]') . " services.php: favorites count=" . count($favorites) . " ids=" . json_encode($favorites) . " user=" . ((int)($user["client_id"] ?? 0)) . " is_logged_in=" . ($_SESSION["neira_userlogin"] ? 'YES' : 'NO') . "\n", FILE_APPEND);
