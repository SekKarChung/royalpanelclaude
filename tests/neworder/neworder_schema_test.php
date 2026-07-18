<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$config = require $root . "/int/config.php";
$db = $config["db"];
$conn = new PDO(
    "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4"),
    $db["user"],
    $db["pass"],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

function schemaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

// order_request_key column exists as CHAR(64)
$colCheck = $conn->query(
    "SELECT COLUMN_TYPE
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'orders'
       AND COLUMN_NAME = 'order_request_key'"
);
$colType = $colCheck->fetchColumn();
schemaAssert(
    $colType !== false && stripos((string) $colType, "char(64)") !== false,
    "orders.order_request_key must exist as CHAR(64)",
);
echo "OK: orders.order_request_key exists as CHAR(64)\n";

// uq_orders_client_request_key index
$idxCheck = $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'orders'
       AND INDEX_NAME = 'uq_orders_client_request_key'
       AND NON_UNIQUE = 0"
);
schemaAssert(
    (int) $idxCheck->fetchColumn() > 0,
    "uq_orders_client_request_key must exist and be unique",
);
echo "OK: uq_orders_client_request_key exists\n";

// uq_clients_price_client_service index
$priceIdxCheck = $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'clients_price'
       AND INDEX_NAME = 'uq_clients_price_client_service'
       AND NON_UNIQUE = 0"
);
schemaAssert(
    (int) $priceIdxCheck->fetchColumn() > 0,
    "uq_clients_price_client_service must exist and be unique",
);
echo "OK: uq_clients_price_client_service exists\n";

// order_url_norm column exists
$normColCheck = $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'orders'
       AND COLUMN_NAME = 'order_url_norm'"
);
schemaAssert(
    (int) $normColCheck->fetchColumn() > 0,
    "orders.order_url_norm must exist",
);
echo "OK: orders.order_url_norm exists\n";

// Zero rows with non-empty order_url but empty order_url_norm
$missingNorm = $conn->query(
    "SELECT COUNT(*)
     FROM orders
     WHERE COALESCE(order_url, '') <> ''
       AND (order_url_norm IS NULL OR order_url_norm = '')"
);
schemaAssert(
    (int) $missingNorm->fetchColumn() === 0,
    "All orders with a URL must have a normalized URL",
);
echo "OK: No orders missing order_url_norm\n";

// Zero stalled normal API queue rows
$stalledCheck = $conn->query(
    "SELECT COUNT(*)
     FROM orders o
     INNER JOIN services s ON s.service_id = o.service_id
     WHERE s.service_api > 0
       AND s.service_package IN (1, 2, 3, 4)
       AND o.dripfeed = '1'
       AND o.subscriptions_type = '1'
       AND o.order_status = 'pending'
       AND o.order_error = '-'
       AND COALESCE(o.api_orderid, '') IN ('', '0')
       AND (o.order_detail = '' OR o.order_detail REGEXP '^[0-9]+$')"
);
schemaAssert(
    (int) $stalledCheck->fetchColumn() === 0,
    "Zero normal API queue rows must have stalled markers",
);
echo "OK: No stalled normal API queue rows\n";

echo "neworder_schema_test: PASS\n";
