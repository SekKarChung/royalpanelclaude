<?php
// Import the centralized config file
$config = require __DIR__ . '/../../../../int/config.php';

if (!defined('PATH')) {
    define('PATH', realpath('.'));
}
if (!defined('SUBFOLDER')) {
    define('SUBFOLDER', false);
}
if (!defined('URL')) {
    define('URL', 'http://127.0.0.1:8080');
}
if (!defined('ADMIN_URL')) {
    define('ADMIN_URL', 'admin');
}

ini_set('display_errors', 0);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kuala_Lumpur');

// Create the Data Source Name (DSN)
$dsn = "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset={$config['db']['charset']}";

// Establish a PDO connection
try {
    $conn = new PDO($dsn, $config['db']['user'], $config['db']['pass']);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage();
    exit();
}
