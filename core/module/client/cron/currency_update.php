<?php
// LOAD the main website config file
$main_config = require_once __DIR__ . "/../../../../int/config.php";

// Security check for cron execution
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/debug.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting currency_update");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

$db_config = $main_config["db"];

// ESTABLISH a new database connection for this cron script
try {
    $dsn =
        "mysql:host={$db_config["host"]};dbname={$db_config["name"]};charset=" .
        ($db_config["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db_config["user"], $db_config["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    error_log(
        "currency_update.php cron DB connection failed: " . $e->getMessage(),
    );
    exit(1);
}

// Load settings from the database
$stmt = $conn->prepare("SELECT * FROM settings WHERE id = 1 LIMIT 1");
$stmt->execute();
$settings = $stmt->fetch();

if (!$settings) {
    error_log("currency_update.php: Settings not found in the database.");
    exit(1);
}

require_once __DIR__ . "/../../../lib/currency.php";

try {
    $conn->beginTransaction();
    $result = currencyApplyFloatrates($conn, (int) $settings["site_currency"], true);
    $conn->commit();
    Logger::cron("Currency update completed", $result);
    echo json_encode([
        "status" => "ok",
        "processed" => $result["updated"],
        "missing" => $result["missing"],
        "provider_date" => $result["date"],
        "message" => "Currency update completed",
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    Logger::cron("Currency update failed", ["error" => $e->getMessage()]);
    http_response_code(502);
    echo json_encode(["status" => "error", "message" => "Currency update failed"]), PHP_EOL;
    exit(1);
}
