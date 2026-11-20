<?php
/**
 * Child-panel installer and monthly billing (main panel only).
 * - installs paid, pending child panels
 * - keeps each child panel's provider API key current
 * - renews or suspends panels whose paid month has ended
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

require_once $root . "/core/lib/child_panel_provision.php";
if (royalpanelIsChildPanel()) {
    exit(json_encode(["status" => "ok", "skipped" => "main panel only"]));
}

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit(json_encode(["status" => "ok", "skipped" => "already running"]));
}

try {
    $db = $cfg["db"];
    $main = royalpanelTenantMainConnection($db);
    $main->exec("SET time_zone = '" . date("P") . "'");

    $report = ["status" => "ok", "installed" => [], "failed" => [], "renewed" => [], "suspended" => []];

    if (!childPanelProvisionConfigured()) {
        $waiting = (int) $main->query("SELECT COUNT(*) FROM child_panels WHERE panel_status = 'pending' AND panel_db_name IS NULL")->fetchColumn();
        $report["skipped"] = "automatic install is not configured";
        if ($waiting > 0) {
            // Paid orders are waiting: surface this as a failing job, not a quiet skip.
            $report["status"] = "error";
            $report["error"] = "{$waiting} paid child panel(s) are waiting but CHILD_PANEL_DB_ADMIN_USER/PASS are not set";
        }
    } else {
        $schemaSql = file_get_contents($root . "/db/schema.sql");
        if ($schemaSql === false || $schemaSql === "") {
            throw new RuntimeException("Base schema file is missing.");
        }
        $migrationNames = array_keys(require $root . "/core/module/admin/migrations/migration_registry.php");
        [$installed, $failed] = childPanelProvisionPending($main, $db, $schemaSql, $migrationNames);
        $report["installed"] = $installed;
        $report["failed"] = $failed;
        if ($failed) {
            $report["status"] = "error";
            $report["error"] = "install failed for panel(s): " . implode(",", array_keys($failed));
        }
        $report["api_keys_updated"] = childPanelProvisionSyncApiKeys($main, $db);
    }

    $billing = childPanelBillingRun($main);
    $report["renewed"] = $billing["renewed"];
    $report["suspended"] = $billing["suspended"];

    echo json_encode($report);
    exit($report["status"] === "ok" ? 0 : 1);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "error" => substr($e->getMessage(), 0, 300)]);
    exit(1);
}
