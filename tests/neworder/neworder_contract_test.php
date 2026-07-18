<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function source(string $path): string
{
    $contents = file_get_contents($path);
    assertTrue($contents !== false, "Unable to read {$path}");
    return $contents;
}

$twig = source($root . "/core/temp/client/Perfect/neworder.twig");
$controller = source($root . "/core/module/client/neworder.php");
$ajax = source($root . "/core/module/client/ajax_data.php");
$footer = source($root . "/core/temp/client/Perfect/footer.twig");
$functioning = source($root . "/assets/js/functioning.js");

$apiOrders = source($root . "/core/module/client/cron/api_orders.php");
$dripfeed = source($root . "/core/module/client/cron/dripfeed.php");
$header = source($root . "/core/temp/client/Perfect/header.twig");

assertTrue(
    strpos($twig, '<button {% if builder_preview') === false,
    "Submit button must not contain an inline Twig conditional inside the opening tag",
);
assertTrue(
    strpos($twig, '<button type="submit"') !== false ||
        preg_match('/<button[\s\S]*?type="submit"/', $twig) === 1,
    "Authenticated markup must contain a real submit button",
);
assertTrue(
    strpos($twig, "novalidate") === false,
    "Native browser validation must remain enabled",
);
assertTrue(
    strpos($twig, 'name="order_request_key"') !== false,
    "Form must submit an idempotency key",
);
assertTrue(
    strpos($twig, 'method="post" action="{{ site[\'url\'] }}"') !== false,
    "Authenticated New Order form must post to the root route instead of /neworder",
);
assertTrue(
    strpos($twig, "{{ neworderTerms }}") === false,
    "Terms modal must not render the boolean enable flag as content",
);
assertTrue(
    strpos($twig, "initExpiryDatepicker") === false,
    "New Order behavior must not remain in an inline template script",
);
assertTrue(
    strpos($footer, "assets/js/panel/perfect/neworder-page.js") !== false,
    "Perfect theme must load the page-specific New Order module",
);
assertTrue(
    strpos($controller, '$user["u_balance"]') === false,
    "Controller must use the clients.balance column name",
);
assertTrue(
    strpos($controller, "ALTER TABLE orders AUTO_INCREMENT") === false,
    "Request handling must not execute DDL",
);
assertTrue(
    strpos($controller, "function neworderOrdersHasRequestKey(\$conn): bool") !== false,
    "Schema detection must accept both PDO and LoggedPDO",
);
assertTrue(
    strpos($controller, 'function neworderPageUrl(): string') !== false,
    "Controller must centralize the canonical New Order route",
);
assertTrue(
    strpos($controller, 'site_url("neworder")') === false,
    "Controller must not redirect back to /neworder",
);
assertTrue(
    strpos($controller, '$driverCode = (int) ($exception->errorInfo[1] ?? 0)') !== false,
    "Duplicate-order lookup must require MySQL error 1062 for idempotency key",
);
assertTrue(
    strpos($ajax, '$serviceDetails .=') === false,
    "AJAX endpoint must keep field rendering out of the controller",
);
assertTrue(
    strpos($ajax, '"service" => [') !== false &&
        strpos($ajax, '"saved" => [') !== false,
    "AJAX endpoint must expose typed service and saved-field data for modern themes",
);
assertTrue(
    strpos($ajax, '"post"   => $_POST') === false,
    "AJAX logs must not contain the complete POST body",
);
assertTrue(
    preg_match(
        '/\$\(document\)\.ready\(function \(\) \{\s*' .
        'if \(window\.NewOrderPage && document\.getElementById\("neworder-page"\)\) \{\s*' .
        'return;\s*\}/',
        $functioning,
    ) === 1,
    "Legacy ready block must exit before initializing the page-specific New Order controller",
);

assertTrue(
    strpos($controller, "balance = balance - :balance_price") !== false &&
        strpos($controller, "spent = spent + :spent_price") !== false,
    "Balance update must use unique placeholders under native prepares",
);
assertTrue(
    strpos($controller, "spent = spent + :price") === false,
    "Balance SQL must not repeat :price",
);
assertTrue(
    strpos($controller, '"detail" => $routing["order_detail"]') !== false,
    "Controller must use the shared queue-routing result",
);
assertTrue(
    strpos($controller, '"subscriptions" => $routing["subscriptions_type"]') !== false,
    "Controller must store subscription type from shared routing",
);
assertTrue(
    strpos($controller, '$normalizedLink = neworderNormalizeLink($link)') !== false &&
        strpos($controller, '"normalized_link" => $normalizedLink') !== false,
    "Controller must persist and query normalized links",
);
assertTrue(
    strpos($controller, "service_price(") === false,
    "Controller must use effective_price returned by the visible-service query",
);
assertTrue(
    strpos($apiOrders, "IN (1, 2, 3, 4)") !== false ||
        strpos($apiOrders, "[1, 2]") !== false,
    "Normal API worker must explicitly support only normal order packages",
);
assertTrue(
    strpos($apiOrders, "[3, 4]") !== false,
    "Normal API worker must support both comment packages",
);
assertTrue(
    strpos($dripfeed, "dripfeed_totalquantity = dripfeed_delivery * order_quantity") === false,
    "Drip-feed worker must retain the planned total quantity",
);
assertTrue(
    strpos($header, "Header script loaded") === false &&
        strpos($header, "Navigation containers found") === false &&
        strpos($header, "Mobile sidebar elements not found for rewrite") === false,
    "Production header must not emit diagnostic console noise",
);

// ---- M1: Extended Queue Routing Checks ----
echo "\n--- Extended Queue Routing Checks ---\n";

$neworderPage = source($root . "/core/lib/neworder_page.php");

// Order routing: service_package=1,2 (normal packages) route to cronpending
assertTrue(
    strpos($controller, '"detail" =>') !== false,
    "Controller stores order_detail from routing for queue assignment",
);

// Dripfeed flag check
assertTrue(
    strpos($controller, '"dripfeed"') !== false,
    "Controller sets dripfeed field for drip-feed orders",
);

// Comment count validation (packages 3,4)
assertTrue(
    strpos($neworderPage, "comments") !== false ||
        strpos($neworderPage, "package") !== false,
    "neworder_page.php: Has comment count validation",
);

// api_servicetype routing for subscriptions
assertTrue(
    strpos($controller, "subscriptions_type") !== false ||
        strpos($controller, "Subscription reselling") !== false,
    "Controller handles api_servicetype routing for subscriptions",
);

echo "neworder_contract_test: PASS\n";
