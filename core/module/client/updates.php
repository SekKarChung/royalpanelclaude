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

// Visibility mirrors neworderFetchVisibleServices() in core/lib/neworder_page.php:
// only active (service_type = 2) services in visible (category_type = 2) categories
// are shown, and secret services/categories (secret != 2) are only shown to the
// clients they are explicitly assigned to via clients_service / clients_category.
$clientId = (int) ($user["client_id"] ?? 0);

$hasClientsService = false;
$tableCheck = $conn->query("SHOW TABLES LIKE 'clients_service'");
if ($tableCheck && $tableCheck->rowCount() > 0) {
    $hasClientsService = true;
}

$hasClientsCategory = false;
$tableCheck = $conn->query("SHOW TABLES LIKE 'clients_category'");
if ($tableCheck && $tableCheck->rowCount() > 0) {
    $hasClientsCategory = true;
}

$joinClauses = [];
$whereClauses = [];

if ($hasClientsService) {
    $joinClauses[] = "LEFT JOIN clients_service cs ON cs.service_id = s.service_id AND cs.client_id = :service_client_id";
    $whereClauses[] = "(s.service_secret = 2 OR cs.client_id IS NOT NULL)";
} else {
    $whereClauses[] = "s.service_secret = 2";
}

if ($hasClientsCategory) {
    $joinClauses[] = "LEFT JOIN clients_category cc ON cc.category_id = c.category_id AND cc.client_id = :category_client_id";
    $whereClauses[] = "(c.category_secret = 2 OR cc.client_id IS NOT NULL)";
} else {
    $whereClauses[] = "c.category_secret = 2";
}

$updatesSql = "SELECT su.*
     FROM service_updates su
     INNER JOIN services s ON s.service_id = su.service_id AND s.service_type = 2
     INNER JOIN categories c ON c.category_id = s.category_id AND c.category_type = 2
     " . implode("\n     ", $joinClauses) . "
     WHERE " . implode("\n       AND ", $whereClauses) . "
     ORDER BY su.id DESC
     LIMIT 50";

$stmt = $conn->prepare($updatesSql);
$updatesParams = ["service_client_id" => $clientId];
if ($hasClientsCategory) {
    $updatesParams["category_client_id"] = $clientId;
}
$stmt->execute($updatesParams);
$updatesList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$GLOBALS['controllerData'] = [
    "updatesList" => $updatesList
];
