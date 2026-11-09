<?php
// S-RT-02: the provider catalogue sync now runs only from the cron jobs
// (core/module/client/cron/providers.php + sync.php). This admin page is a
// read-only status page plus a manual "queue a pass now" flag.
// The previous implementation looped 20 services x up to 2 provider HTTP calls
// from a GET request, had no time limit, and aborted on malformed provider
// data, so one slow provider produced a fatal.

if (empty($user["access"]["services"])) {
    header("Location:" . site_url("admin"));
    exit();
}

// Flash messages (same convention as the other admin pages).
$success     = 0;
$error       = 0;
$successText = "";
$errorText   = "";
if (isset($_SESSION["client"], $_SESSION["client"]["data"]) && is_array($_SESSION["client"]["data"])) {
    $flash = $_SESSION["client"]["data"];
    foreach (["success", "error", "successText", "errorText"] as $flashKey) {
        if (array_key_exists($flashKey, $flash)) {
            $$flashKey = $flash[$flashKey];
        }
    }
    unset($_SESSION["client"]);
}

// Manual "queue now" request. The actual sync stays in the cron jobs and is
// never executed from the web request.
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    if (empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
        header("Location:" . site_url("admin/cron-sync"));
        exit();
    }
    if ((int) ($_POST["queue_sync"] ?? 0) === 1) {
        try {
            $conn->prepare("UPDATE settings SET ser_sync_request=1 WHERE id=1")->execute();
            $_SESSION["client"]["data"] = ["success" => 1, "successText" => "Provider sync queued. The next cron pass will run it."];
        } catch (Throwable $e) {
            Logger::warn("cron-sync queue flag failed", ["error" => $e->getMessage()], "app");
            $_SESSION["client"]["data"] = ["error" => 1, "errorText" => "Could not queue the sync. Apply the ser_sync_request migration first."];
        }
        header("Location:" . site_url("admin/cron-sync"));
        exit();
    }
}

// Read-only status.
$lastProviderRun = (string) ($conn->query("SELECT MAX(provider_lastcheck) FROM services")->fetchColumn() ?? "");
$lastPriceRun    = (string) ($conn->query("SELECT MAX(sync_lastcheck) FROM services")->fetchColumn() ?? "");
$syncRequested   = (int) ($settings["ser_sync_request"] ?? 0);

require admin_view("cron-sync");
