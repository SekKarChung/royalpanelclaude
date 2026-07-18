<?php
// /core/module/client/cron/balance_alert.php
require_once "smmapi.php";

// Quick HEAD handler so cron-job.org probe returns immediately
header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

// Load config that returns an array
$main_config = require_once __DIR__ . "/../../../../int/config.php";
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

// DB connect
$db = $main_config["db"];
try {
    $dsn =
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db["user"], $db["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit(1);
}

// Fast ACK so cron-job.org shows success instantly
echo "OK\n";
if (function_exists("fastcgi_finish_request")) {
    fastcgi_finish_request();
} else {
    @ob_flush();
    @flush();
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/autoload.php";
require_once __DIR__ . "/../../../../int/classes/otp.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting balance_alert");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

// Settings needed for alerts
$settingsRow = $conn
    ->query(
        "SELECT * FROM settings WHERE id=1 LIMIT 1",
    )
    ->fetch();
global $settings;
$settings = $settingsRow;
$alertEnabled = (int) ($settings["alert_apibalance"] ?? 0) === 2;

// SMM client (ensure curl timeouts are set inside smmapi.php)
$smmapi = new SMMApi();

// Batch size (small and predictable)
$limit = max(1, min(50, (int) ($_GET["limit"] ?? 10)));

// Pull a small set of providers to check.
// Prefer ones least recently checked. If you don't have last_balance_check, replace ORDER BY with "ORDER BY id ASC".
$stmt = $conn->prepare("
    SELECT id, api_name, api_url, api_key, api_limit, api_alert
    FROM service_api
    WHERE api_type = 1
    ORDER BY last_balance_check ASC
    LIMIT :lim
");
$stmt->bindValue(":lim", $limit, PDO::PARAM_INT);
$stmt->execute();
$providers = $stmt->fetchAll();

// Prepared statements for updates
$updAlertToSent = $conn->prepare(
    "UPDATE service_api SET api_alert = 1 WHERE id = :id AND api_alert = 2",
);
$updAlertEnable = $conn->prepare(
    "UPDATE service_api SET api_alert = 2 WHERE id = :id AND api_alert <> 2",
);
$updTouch = $conn->prepare(
    "UPDATE service_api SET last_balance_check = :t, balance = :b WHERE id = :id",
);

foreach ($providers as $p) {
    // Get provider balance
    try {
        $res = $smmapi->action(
            ["key" => $p["api_key"], "action" => "balance"],
            $p["api_url"],
        );
    } catch (Throwable $e) {
        continue;
    }

    // Normalize to array
    if (is_object($res)) {
        $res = json_decode(json_encode($res), true);
    }
    if (!is_array($res)) {
        continue;
    }

    $bal =
        isset($res["balance"]) && is_numeric($res["balance"])
            ? (float) $res["balance"]
            : null;
    $cur = $res["currency"] ?? "";

    // Touch last check + optional cache of balance
    try {
        $updTouch->execute([
            "t" => date("Y-m-d H:i:s"),
            "b" => $bal ?? null,
            "id" => $p["id"],
        ]);
    } catch (Throwable $e) {
        // ignore touch errors
    }

    if ($bal === null) {
        continue;
    }

    // If global alerts disabled, just keep api_alert as-is and continue
    if (!$alertEnabled) {
        continue;
    }

    // Below/equal limit -> fire alert once (api_alert: 2 -> 1)
    $limitVal = (float) ($p["api_limit"] ?? 0);
    if ($bal <= $limitVal) {
        if ((int) $p["api_alert"] === 2) {
            // atomic flip: only one process sends
            $updAlertToSent->execute(["id" => $p["id"]]);
            if ($updAlertToSent->rowCount() === 1) {
                $type = (int) ($settings["alert_type"] ?? 0);
                $sendMail = $type === 2 || $type === 3;
                $sendSms = $type === 1 || $type === 3;

                if (
                    $sendSms &&
                    function_exists("SMSUser") &&
                    !empty($settings["admin_telephone"])
                ) {
                    SMSUser(
                        $settings["admin_telephone"],
                        "Provider '" .
                            $p["api_name"] .
                            "' balance is low: " .
                            $bal .
                            " " .
                            $cur,
                    );
                }
                if (
                    $sendMail &&
                    function_exists("sendMail") &&
                    !empty($settings["admin_mail"])
                ) {
                    sendMail([
                        "subject" => "Provider Balance Low",
                        "body" =>
                            "The provider '" .
                            $p["api_name"] .
                            "' balance is low: " .
                            $bal .
                            " " .
                            $cur .
                            ". Please top up to avoid service interruptions.",
                        "mail" => $settings["admin_mail"],
                    ]);
                }
            }
        }
    } else {
        // Above limit -> re-enable future alerts if needed (api_alert -> 2)
        if ((int) $p["api_alert"] !== 2) {
            $updAlertEnable->execute(["id" => $p["id"]]);
        }
    }
}

Logger::cron("Balance alert completed", [
    "providers_checked" => count($providers),
]);
