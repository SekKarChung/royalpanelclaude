<?php
declare(strict_types=1);

$mode = $argv[1] ?? "--check";
if (!in_array($mode, ["--check", "--apply"], true)) {
    fwrite(STDERR, "Usage: php neworder_integrity_002.php [--check|--apply]\n");
    exit(2);
}
$apply = $mode === "--apply";

$config = require __DIR__ . "/../../../../int/config.php";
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

$issues = 0;

// 1. Check for duplicate clients_price rows
$dupCheck = $conn->query(
    "SELECT client_id, service_id, COUNT(*) AS row_count
     FROM clients_price
     GROUP BY client_id, service_id
     HAVING COUNT(*) > 1"
);
$duplicates = $dupCheck->fetchAll(PDO::FETCH_ASSOC);
if ($duplicates !== []) {
    echo "DUPLICATE clients_price groups found:\n";
    foreach ($duplicates as $dup) {
        echo "  client_id={$dup["client_id"]} service_id={$dup["service_id"]} count={$dup["row_count"]}\n";
    }
    echo "Resolve duplicates manually before applying this migration.\n";
    exit(1);
}
echo "OK: No duplicate clients_price rows\n";

// 2. Check/create uq_clients_price_client_service index
$indexCheck = $conn->query(
    "SELECT COUNT(*)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'clients_price'
       AND INDEX_NAME = 'uq_clients_price_client_service'"
);
$hasPriceIndex = (int) $indexCheck->fetchColumn() > 0;
if (!$hasPriceIndex) {
    if (!$apply) {
        echo "MISSING index: uq_clients_price_client_service\n";
        $issues++;
    } else {
        $conn->exec(
            "CREATE UNIQUE INDEX uq_clients_price_client_service
             ON clients_price (client_id, service_id)"
        );
        echo "Created index: uq_clients_price_client_service\n";
        $hasPriceIndex = true;
    }
} else {
    echo "OK index: uq_clients_price_client_service\n";
}

// 3. Count orders missing order_url_norm
$missingNorm = $conn->query(
    "SELECT COUNT(*)
     FROM orders
     WHERE COALESCE(order_url, '') <> ''
       AND (order_url_norm IS NULL OR order_url_norm = '')"
);
$missingNormCount = (int) $missingNorm->fetchColumn();
echo "Orders missing normalized URL: {$missingNormCount}\n";
if ($missingNormCount > 0) {
    if (!$apply) {
        $issues++;
    } else {
        $backfilled = $conn->exec(
            "UPDATE orders
             SET order_url_norm = REPLACE(
                 REPLACE(
                     REPLACE(
                         LOWER(
                             TRIM(TRAILING '/' FROM
                                 SUBSTRING_INDEX(
                                     SUBSTRING_INDEX(order_url, '#', 1),
                                     '?',
                                     1
                                 )
                             )
                         ),
                         'http://',
                         ''
                     ),
                     'https://',
                     ''
                 ),
                 'www.',
                 ''
             )
             WHERE COALESCE(order_url, '') <> ''
               AND (order_url_norm IS NULL OR order_url_norm = '')"
        );
        echo "Backfilled order_url_norm: {$backfilled} rows\n";
    }
}

// 4. Count stalled normal API queue rows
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
$stalledCount = (int) $stalledCheck->fetchColumn();
echo "Stalled normal API queue rows: {$stalledCount}\n";
if ($stalledCount > 0) {
    if (!$apply) {
        $issues++;
    } else {
        $repaired = $conn->exec(
            "UPDATE orders o
             INNER JOIN services s ON s.service_id = o.service_id
             SET o.order_detail = 'cronpending',
                 o.last_check = NOW()
             WHERE s.service_api > 0
               AND s.service_package IN (1, 2, 3, 4)
               AND o.dripfeed = '1'
               AND o.subscriptions_type = '1'
               AND o.order_status = 'pending'
               AND o.order_error = '-'
               AND COALESCE(o.api_orderid, '') IN ('', '0')
               AND (o.order_detail = '' OR o.order_detail REGEXP '^[0-9]+$')"
        );
        echo "Repaired stalled queue markers: {$repaired} rows\n";
    }
}

// 5. Identify subscription-package orders that have no parent link. Legitimate
// child dispatches use subscriptions_type=1, so only rows without a parent
// need manual business review.
$subTypeCheck = $conn->query(
    "SELECT COUNT(*)
     FROM orders o
     INNER JOIN services s ON s.service_id = o.service_id
     WHERE s.service_package >= 11
       AND s.service_package <= 19
       AND o.subscriptions_type = '1'
       AND o.subscriptions_status = 'active'
       AND (o.subscriptions_parentid = 0 OR o.subscriptions_parentid IS NULL)"
);
$subTypeCount = (int) $subTypeCheck->fetchColumn();
echo "Active subscription-package orders missing a parent link (manual review): {$subTypeCount}\n";

// Re-check after apply
if ($apply) {
    // Verify price index
    $verifyIndex = $conn->query(
        "SELECT COUNT(*)
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'clients_price'
           AND INDEX_NAME = 'uq_clients_price_client_service'"
    );
    if ((int) $verifyIndex->fetchColumn() === 0) {
        echo "ERROR: uq_clients_price_client_service was not created\n";
        $issues++;
    }

    // Verify no missing url_norm
    $verifyNorm = $conn->query(
        "SELECT COUNT(*)
         FROM orders
         WHERE COALESCE(order_url, '') <> ''
           AND (order_url_norm IS NULL OR order_url_norm = '')"
    );
    $verifyNormCount = (int) $verifyNorm->fetchColumn();
    if ($verifyNormCount > 0) {
        echo "ERROR: {$verifyNormCount} orders still missing order_url_norm\n";
        $issues++;
    }

    // Verify no stalled queue rows
    $verifyStalled = $conn->query(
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
    $verifyStalledCount = (int) $verifyStalled->fetchColumn();
    if ($verifyStalledCount > 0) {
        echo "ERROR: {$verifyStalledCount} stalled queue rows remain\n";
        $issues++;
    }

    if ($issues > 0) {
        exit(1);
    }
}

if (!$apply && $issues > 0) {
    exit(1);
}
echo "neworder_integrity_002: COMPLETE\n";
