<?php
/**
 * Child panels only: send queued Order tickets to the main panel, push
 * customer replies up and pull support replies back down.
 * On the main panel this job has nothing to do and reports OK.
 */
header("Content-Type: application/json");

$root = realpath(__DIR__ . "/../../../../");
$cfg = require $root . "/int/config.php";
if (!is_array($cfg) || empty($cfg["db"])) {
    http_response_code(500);
    exit(json_encode(["status" => "error", "error" => "Config invalid"]));
}
if (empty($_GET["key"]) || !hash_equals((string) ($cfg["cron_secret_key"] ?? ""), (string) $_GET["key"])) {
    http_response_code(401);
    exit(json_encode(["status" => "error", "error" => "Unauthorized access"]));
}

require_once $root . "/core/lib/tenant.php";
if (!royalpanelIsChildPanel()) {
    exit(json_encode(["status" => "ok", "skipped" => "child panels only"]));
}

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit(json_encode(["status" => "ok", "skipped" => "already running"]));
}

try {
    require_once $root . "/core/lib/child_panel_tickets.php";
    require_once __DIR__ . "/smmapi.php";

    $db = $cfg["db"];
    $conn = new PDO(
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" . ($db["charset"] ?? "utf8mb4"),
        $db["user"],
        $db["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false],
    );
    $conn->exec("SET time_zone = '" . date("P") . "'");

    $provider = childPanelTicketParentProvider($conn, royalpanelTenantParentUrl());
    if ($provider === null) {
        exit(json_encode(["status" => "error", "error" => "Main panel provider row is missing"]));
    }

    $api = new SMMApi();
    $call = static function (array $fields) use ($api, $provider): array {
        $fields["key"] = (string) $provider["api_key"];
        $response = $api->action($fields, (string) $provider["api_url"]);
        $decoded = json_decode((string) json_encode($response), true);
        return is_array($decoded) ? $decoded : [];
    };

    $stats = childPanelTicketSync($conn, $call, (string) ROYALPANEL_TENANT_DOMAIN);
    echo json_encode(["status" => "ok"] + $stats);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "error" => substr($e->getMessage(), 0, 300)]);
    exit(1);
}
