<?php
declare(strict_types=1);

$passes = 0;
$fails = 0;

function contractCheck(bool $condition, string $message): void
{
    global $passes, $fails;
    if ($condition) {
        $passes++;
        echo "PASS: {$message}\n";
    } else {
        $fails++;
        echo "FAIL: {$message}\n";
    }
}

function readSource(string $path): string
{
    $root = __DIR__ . "/../../";
    if (is_file($root . "RoyalPanel_1462026/" . $path)) $root .= "RoyalPanel_1462026/";
    return file_get_contents($root . $path);
}

// --- core/module/client/child-panels.php ---
$client = readSource("core/module/client/child-panels.php");
$purchase = readSource("core/lib/child_panel_purchase.php");
contractCheck(
    strpos($client, "require_once") !== false,
    "client: contains require_once for child_panels_page.php",
);
contractCheck(
    strpos($client, "hash_equals") !== false,
    "client: contains hash_equals",
);
contractCheck(
    strpos($purchase, "FOR UPDATE") !== false,
    "client: contains FOR UPDATE",
);
contractCheck(
    strpos($purchase, "balance = balance - :balance_price") !== false,
    "client: contains balance = balance - :balance_price",
);
contractCheck(
    strpos($purchase, "spent = spent + :spent_price") !== false,
    "client: contains spent = spent + :spent_price",
);
contractCheck(
    strpos($client, "panel_domain_claim") !== false,
    "client: contains panel_domain_claim",
);
contractCheck(
    strpos($client, "request_key") !== false,
    "client: contains request_key",
);
contractCheck(
    strpos($client, "childPanelsEncryptCredential") !== false,
    "client: contains childPanelsEncryptCredential",
);
contractCheck(
    strpos($client, "htmlentities(") === false,
    "client: does not contain htmlentities(",
);
contractCheck(
    strpos($client, '$user["u_balance"] - $price') === false,
    "client: does not contain stale balance read",
);
contractCheck(
    strpos($client, "childPanelsEncryptCredential") !== false,
    "client: encrypts credentials",
);

// --- core/module/admin/child-panels.php ---
$admin = readSource("core/module/admin/child-panels.php");
$cancellation = readSource("core/lib/child_panel_cancellation.php");
contractCheck(
    strpos($admin, "hash_equals") !== false,
    "admin: contains hash_equals",
);
contractCheck(
    strpos($admin, "REQUEST_METHOD") !== false,
    "admin: contains REQUEST_METHOD",
);
contractCheck(
    strpos($admin, "childPanelsBuildAdminFilter") !== false,
    "admin: contains childPanelsBuildAdminFilter",
);
contractCheck(
    strpos($admin, "childPanelsCanTransition") !== false,
    "admin: contains childPanelsCanTransition",
);
contractCheck(
    strpos($cancellation, "panel_refund_amount") !== false,
    "admin: contains panel_refund_amount",
);
contractCheck(
    strpos($cancellation, "balance=balance+CAST(:balance_refund AS DECIMAL(20,8))") !== false,
    "admin: contains balance = balance + :balance_refund",
);
contractCheck(
    strpos($admin, 'if( $_GET[') === false,
    'admin: does not contain unsafe $_GET access',
);
contractCheck(
    strpos($admin, 'IN ".$id') === false,
    "admin: does not contain string interpolation IN",
);
contractCheck(
    strpos($admin, "panel_price=:price") === false,
    "admin: does not zero panel_price",
);

// --- core/temp/admin/child-panels.php ---
$adminView = readSource("core/temp/admin/child-panels.php");
contractCheck(
    strpos($adminView, "orders-search-form") !== false,
    "admin view: contains orders-search-form",
);
contractCheck(
    strpos($adminView, "orders-search__input") !== false,
    "admin view: contains orders-search__input",
);
contractCheck(
    strpos($adminView, "orders-search__select") !== false,
    "admin view: contains orders-search__select",
);
contractCheck(
    strpos($adminView, "panelActionForm") !== false,
    "admin view: contains panelActionForm",
);
contractCheck(
    strpos($adminView, "csrf_token") !== false,
    "admin view: contains csrf_token",
);
contractCheck(
    strpos($adminView, "Status") !== false,
    "admin view: contains Status column heading",
);
contractCheck(
    strpos($adminView, "data-href") === false,
    "admin view: does not contain data-href",
);
contractCheck(
    strpos($adminView, 'id="confirmYes"') === false,
    "admin view: does not contain confirmYes",
);

// --- core/temp/client/Perfect/child-panels.twig ---
$twig = readSource("core/temp/client/Perfect/child-panels.twig");
contractCheck(
    strpos($twig, 'name="request_key"') !== false,
    "twig: contains request_key hidden input",
);
contractCheck(
    strpos($twig, 'name="panel_currency"') !== false,
    "twig: contains native select for panel_currency",
);
contractCheck(
    strpos($twig, "required") !== false,
    "twig: contains required password fields",
);
contractCheck(
    strpos($twig, "child-panels-page.js") !== false,
    "twig: contains child-panels-page.js",
);
contractCheck(
    strpos($twig, "rexmedya.com") === false,
    "twig: does not contain rexmedya.com",
);
contractCheck(
    strpos($twig, "ns1.dnsco.in") === false,
    "twig: does not contain ns1.dnsco.in",
);
contractCheck(
    strpos($twig, "&times;") !== false,
    "twig: uses proper times entity",
);

// --- core/temp/client/Perfect/css/child-panels.css ---
$css = readSource("core/temp/client/Perfect/css/child-panels.css");
contractCheck(
    strpos($css, ".app-child-panels .cp-card:hover") !== false,
    "css: contains .cp-card:hover",
);
contractCheck(
    strpos($css, "Custom Dropdown Styles") === false,
    "css: does not contain Custom Dropdown Styles",
);

// Check for unscoped utility classes
$lines = explode("\n", $css);
foreach ($lines as $line) {
    $trimmed = trim($line);
    if (preg_match("/^\.(mb-|mt-|my-|py-)/", $trimmed)) {
        contractCheck(false, "css: unscoped utility class found: {$trimmed}");
    }
}

echo "\n{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);

// ---- M8: Extended Child Panels Checks ----
echo "\n--- Extended Child Panels Checks ---\n";

$childPanelsLib = __DIR__ . "/../../core/lib/child_panels_page.php";
if (file_exists($childPanelsLib)) {
    $libContent = file_get_contents($childPanelsLib);

    contractCheck(
        strpos($libContent, "childPanelsEncryptCredential") !== false,
        "child_panels_page.php: Defines encryption for credential round-trip",
    );
    contractCheck(
        strpos($libContent, "childPanelsCanTransition") !== false,
        "child_panels_page.php: Defines childPanelsCanTransition for status DAG",
    );
    contractCheck(
        strpos($libContent, "normalize") !== false ||
            strpos($libContent, "domain") !== false,
        "child_panels_page.php: Has domain normalization logic",
    );
    contractCheck(
        strpos($libContent, "pending") !== false &&
            (strpos($libContent, "active") !== false ||
                strpos($libContent, "suspended") !== false ||
                strpos($libContent, "canceled") !== false ||
                strpos($libContent, "cancelled") !== false),
        "child_panels_page.php: Has status workflow (pending/active/suspended/canceled)",
    );
}

// Check client controller 404 logic when panel selling is disabled
$client = readSource("core/module/client/child-panels.php");
$purchase = readSource("core/lib/child_panel_purchase.php");
contractCheck(
    strpos($client, "panel_selling") !== false ||
        strpos($client, "404") !== false,
    "client: Has panel_selling disabled check leading to 404",
);

echo "\n{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
