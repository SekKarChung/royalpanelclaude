<?php
// LOAD the main website config file
$main_config = require_once __DIR__ . '/../../../../int/config.php';

// Security check for cron execution
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

$db_config = $main_config['db'];

// ESTABLISH a new database connection for this cron script
try {
    $dsn  = "mysql:host={$db_config['host']};dbname={$db_config['name']};charset=" . ($db_config['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db_config['user'], $db_config['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    error_log("currency_update.php cron DB connection failed: " . $e->getMessage());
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

// Include the helper functions
require_once __DIR__ . '/../../../../int/scriptFunc/controller.php';

$currencies = $conn->prepare('SELECT * FROM currency WHERE status=:status');
$currencies->execute(array(
    'status' => 1
));
$currencies = $currencies->fetchAll();

$settings = abcus("id", $settings["site_currency"], "name");
$url = "http://www.floatrates.com/daily/" . strtolower($settings) . ".json";
$ab = fspcurlwithoutpost($url);
$floatrates_array = json_decode($ab, true);

foreach ($currencies as $currency) {
    if ($currency["rate"] == 2) {
        $currency_code = $currency["name"];
        $lower_case_currency_code = strtolower($currency_code);
        $currency_rate = $floatrates_array[$lower_case_currency_code]["rate"];
        $currency_rate = number_format($currency_rate, 3, '.', '');
         $inverse_value = $floatrates_array[$lower_case_currency_code]["inverseRate"];
        $inverse_value = number_format($inverse_value, 3, '.', '');
        if ($currency_rate == 0.000) {
           $currency_rate = 1;
                 $inverse_value = 1;
       }
        $conn->beginTransaction();
        $update = $conn->prepare("UPDATE currency SET value=:value,inverse_value=:inverse_value WHERE name=:name");
       $update = $update->execute(array("value" => $currency_rate,"inverse_value" => $inverse_value, "name" => $currency_code));
        $conn->commit();
   }
}
