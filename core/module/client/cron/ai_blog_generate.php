<?php
/**
 * AI auto-blog: writes and publishes the next due scheduled post.
 * One post per run; schedules are managed at admin/appearance/blog/ai.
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

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit(json_encode(["status" => "ok", "skipped" => "already running"]));
}

try {
    require_once $root . "/core/lib/ai_blog.php";

    $db = $cfg["db"];
    $conn = new PDO(
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" . ($db["charset"] ?? "utf8mb4"),
        $db["user"],
        $db["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
    );
    $conn->exec("SET time_zone = '" . date("P") . "'");

    if (!aiBlogTablesInstalled($conn)) {
        exit(json_encode(["status" => "ok", "skipped" => "ai blog tables not installed"]));
    }

    $siteName = "";
    try {
        $siteName = (string) $conn->query("SELECT site_name FROM settings WHERE id=1")->fetchColumn();
    } catch (Throwable $e) {
        // The site name only improves the prompt.
    }
    $siteUrl = defined("ROYALPANEL_TENANT_DOMAIN") && ROYALPANEL_TENANT_DOMAIN
        ? "https://" . ROYALPANEL_TENANT_DOMAIN
        : (string) ($cfg["site_url"] ?? "");

    // The cron manager kills this job after 240s (see cron_schedule.php).
    $stats = aiBlogRunDue($conn, [
        "root" => $root,
        "secret" => (string) $cfg["cron_secret_key"],
        "site" => ["name" => $siteName, "url" => $siteUrl],
        "budget" => 200,
    ]);
    echo json_encode(["status" => "ok"] + $stats);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "error" => substr($e->getMessage(), 0, 300)]);
    exit(1);
}
