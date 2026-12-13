<?php
/** Runs one POST /api/v2 request through core/module/client/api.php under MySQL 8 strict mode. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/bootstrap.php';

$conn = backend_test_connection();
// The default sql_mode of MySQL 8.0, which docker-compose.yml deploys.
$conn->exec("SET SESSION sql_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
$GLOBALS['conn'] = $conn;

$settings = ['alert_newmanuelservice' => 1, 'site_currency' => 1, 'minimum_dripfeed_interval' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);

function route($index) { return $index === 1 ? 'v2' : ''; }
function GetIP() { return '127.0.0.1'; }
function client_price($service, $userid)
{
    $stmt = $GLOBALS['conn']->prepare('SELECT service_price FROM services WHERE service_id = :id');
    $stmt->execute(['id' => $service]);
    return (float) $stmt->fetchColumn();
}
function applyLevelDiscount($conn, $price, $userSpent) { return $price; }

require __DIR__ . '/../../core/module/client/api.php';
