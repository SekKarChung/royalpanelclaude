<?php
error_reporting(E_ALL);
ini_set("display_errors", "1");
define("PATH", __DIR__);

// Minimal bootstrap
require_once __DIR__ . "/int/int.php";

// Simulate the reports page query
$year = (int)date("Y");
$dateStart = $year . "-01-01 00:00:00";
$dateEnd   = $year . "-12-31 23:59:59";

$orderDateClause = "order_create >= :date_start AND order_create <= :date_end";
$filterParams = ["date_start" => $dateStart, "date_end" => $dateEnd];

echo "Testing reports query...\n";
$query = "SELECT o.service_id, s.service_name, COUNT(*) as count FROM orders o LEFT JOIN services s ON o.service_id = s.service_id WHERE $orderDateClause GROUP BY o.service_id ORDER BY count DESC LIMIT 5";
echo "SQL: $query\n";

try {
    $stmt = $conn->prepare($query);
    $stmt->execute($filterParams);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Success! Got " . count($rows) . " rows.\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
}