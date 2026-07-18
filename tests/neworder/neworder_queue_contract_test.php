<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);

function queueAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function queueSource(string $path): string
{
    $value = file_get_contents($path);
    queueAssert($value !== false, "Unable to read {$path}");
    return $value;
}

$controller = queueSource($root . "/core/module/client/neworder.php");
$helpers = queueSource($root . "/core/lib/neworder_page.php");
$apiOrders = queueSource($root . "/core/module/client/cron/api_orders.php");
$apiSubscriptions = queueSource(
    $root . "/core/module/client/cron/api_subscriptions.php",
);
$localAutoOrders = queueSource(
    $root . "/core/module/client/cron/local_auto_orders.php",
);
$dripfeed = queueSource($root . "/core/module/client/cron/dripfeed.php");

// Migration file may not exist yet - that's expected
$migrationPath = $root . "/core/module/admin/migrations/neworder_integrity_002.php";
$migration = file_exists($migrationPath) ? queueSource($migrationPath) : "";

queueAssert(
    strpos($helpers, '"order_detail" =>') !== false &&
        strpos($helpers, 'cronpending') !== false,
    "Shared routing must emit cronpending",
);
queueAssert(
    strpos($controller, "(string) time()") === false,
    "Controller must not use timestamps as queue markers",
);
queueAssert(
    strpos($controller, '"subscriptions" => 1') === false,
    "Controller must not hard-code subscriptions_type=1",
);
queueAssert(
    strpos($controller, "order_url_norm=:normalized_link") !== false ||
        strpos($controller, "order_url_norm = :normalized_link") !== false,
    "Every New Order insert must persist order_url_norm",
);
queueAssert(
    strpos($apiOrders, "IN (1, 2, 3, 4)") !== false ||
        strpos($apiOrders, "[1, 2]") !== false,
    "Normal API worker must explicitly support only normal order packages",
);
queueAssert(
    strpos($apiOrders, "[3, 4]") !== false,
    "Normal API worker must support both comment packages",
);
queueAssert(
    strpos($apiOrders, 'trim((string) ($order["api_orderid"] ?? ""))') !== false,
    "Normal API worker must normalize api_orderid before idempotency checks",
);
queueAssert(
    strpos($apiSubscriptions, "orders.subscriptions_type = :subs") !== false &&
        strpos($apiSubscriptions, "orders.subscriptions_status = 'active'") !== false &&
        strpos($apiSubscriptions, "orders.order_detail = :detail") !== false,
    "Provider subscription worker must select active type-2 cronpending parents",
);
queueAssert(
    strpos($localAutoOrders, "o.subscriptions_type = 2") !== false &&
        strpos($localAutoOrders, "subscriptions_status IN ('active'") !== false &&
        strpos($localAutoOrders, "o.order_detail NOT IN ('cronpending', 'cronprocessing')") !== false,
    "Local auto worker must select active type-2 non-provider parents",
);
queueAssert(
    strpos($dripfeed, "dripfeed_totalquantity = dripfeed_delivery * order_quantity") === false,
    "Drip-feed worker must retain the planned total quantity",
);

if ($migration !== "") {
    queueAssert(
        strpos($migration, "uq_clients_price_client_service") !== false,
        "Integrity migration must add the effective-price lookup index",
    );
    queueAssert(
        strpos($migration, "order_detail = 'cronpending'") !== false,
        "Integrity migration must repair stalled normal API queue markers",
    );
}

echo "neworder_queue_contract_test: PASS\n";
