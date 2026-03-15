<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h1>Database Connection Debugger</h1>";

$config = require __DIR__ . '/int/config.php';

echo "<pre>";
print_r($config['db']);
echo "</pre>";

try {
    $dsn = "mysql:host=" . $config["db"]["host"] . ";dbname=" . $config["db"]["name"] . ";charset=" . $config["db"]["charset"];
    echo "Attempting connection to: $dsn<br>";
    
    $conn = new PDO($dsn, $config["db"]["user"], $config["db"]["pass"]);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "<h2 style='color:green'>Connection Successful!</h2>";
    
    // Test a query
    $stmt = $conn->query("SELECT count(*) FROM clients");
    $count = $stmt->fetchColumn();
    echo "Client count: $count";
    
} catch(PDOException $e) {
    echo "<h2 style='color:red'>Connection Failed!</h2>";
    echo "<strong>Error Message:</strong> " . $e->getMessage() . "<br>";
    echo "<strong>Error Code:</strong> " . $e->getCode() . "<br>";
}
