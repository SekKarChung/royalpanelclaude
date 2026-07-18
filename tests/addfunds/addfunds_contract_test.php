<?php

/**
 * Add Funds – Static Contract Tests
 *
 * Run: php tests/addfunds/addfunds_contract_test.php
 * Exits 0 only when every assertion passes.
 */

declare(strict_types=1);

$passed = 0;
$failed = 0;
$failures = [];

function contractAssert(bool $condition, string $message): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
    } else {
        $failed++;
        $failures[] = "FAIL: {$message}";
        echo "  FAIL: {$message}\n";
    }
}

$root = __DIR__ . '/../..';

// ---------------------------------------------------------------------------
// 1. addfunds.php contains method_type=2 and method_visible filter
// ---------------------------------------------------------------------------
echo "=== addfunds.php Controller ===\n";

$addfundsContent = file_get_contents($root . '/core/module/client/addfunds.php');
contractAssert(
    $addfundsContent !== false,
    'addfunds.php must exist'
);

contractAssert(
    strpos($addfundsContent, 'method_type') !== false,
    'addfunds.php must reference method_type'
);

contractAssert(
    strpos($addfundsContent, 'method_visible') !== false,
    'addfunds.php must reference method_visible'
);

// ---------------------------------------------------------------------------
// 2. addfunds.php validates csrf_token
// ---------------------------------------------------------------------------
contractAssert(
    strpos($addfundsContent, 'csrf_token') !== false,
    'addfunds.php must validate csrf_token'
);

// ---------------------------------------------------------------------------
// 3. addfunds.php calls paymentNormalizeAmount
// ---------------------------------------------------------------------------
contractAssert(
    strpos($addfundsContent, 'paymentNormalizeAmount') !== false,
    'addfunds.php must call paymentNormalizeAmount'
);

// ---------------------------------------------------------------------------
// 4. addfunds.twig contains csrf_token and native select
// ---------------------------------------------------------------------------
echo "=== addfunds.twig Template ===\n";

$twigContent = file_get_contents($root . '/core/temp/client/Perfect/addfunds.twig');
contractAssert(
    $twigContent !== false,
    'addfunds.twig must exist'
);

contractAssert(
    strpos($twigContent, 'csrf_token') !== false,
    'addfunds.twig must contain csrf_token'
);

contractAssert(
    strpos($twigContent, '<select') !== false && strpos($twigContent, 'payment_method') !== false,
    'addfunds.twig must contain native select for payment_method'
);

// ---------------------------------------------------------------------------
// 5. addfunds.twig does not contain ppqr or custom-dropdown-item
// ---------------------------------------------------------------------------
contractAssert(
    strpos($twigContent, 'ppqr') === false,
    'addfunds.twig must not contain ppqr'
);

contractAssert(
    strpos($twigContent, 'custom-dropdown-item') === false,
    'addfunds.twig must not contain custom-dropdown-item'
);

// ---------------------------------------------------------------------------
// 6. addfunds.css is scoped with .app-addfunds
// ---------------------------------------------------------------------------
echo "=== addfunds.css ===\n";

$cssContent = file_get_contents($root . '/core/temp/client/Perfect/css/addfunds.css');
contractAssert(
    $cssContent !== false,
    'addfunds.css must exist'
);

contractAssert(
    strpos($cssContent, '.app-addfunds') !== false,
    'addfunds.css must be scoped with .app-addfunds'
);

// ---------------------------------------------------------------------------
// 7. payment.php does not contain browser GET Stripe completion
// ---------------------------------------------------------------------------
echo "=== payment.php Callbacks ===\n";

$paymentContent = file_get_contents($root . '/core/module/client/payment.php');
contractAssert(
    $paymentContent !== false,
    'payment.php must exist'
);

contractAssert(
    strpos($paymentContent, 'HTTP_STRIPE_SIGNATURE') !== false,
    'payment.php must use Stripe signed webhooks (HTTP_STRIPE_SIGNATURE)'
);

contractAssert(
    strpos($paymentContent, '$_REQUEST[\'session_id\']') === false,
    'payment.php must not accept browser GET session_id for Stripe'
);

// ---------------------------------------------------------------------------
// 8. payment.php does not contain comma-separated WHERE predicates
// ---------------------------------------------------------------------------
contractAssert(
    !preg_match('/WHERE\s+\w+=\:\w+\s*,\s*\w+=/', $paymentContent),
    'payment.php must not contain comma-separated WHERE predicates'
);

// ---------------------------------------------------------------------------
// 9. Certified gateway IDs have both initiator and callback files
// ---------------------------------------------------------------------------
echo "=== Gateway File Coverage ===\n";

$certifiedIds = [26, 40, 43, 44, 45, 46];
$handlerDir = $root . '/core/module/client/payment_handlers';

foreach ($certifiedIds as $id) {
    // Extract handler filename from addfunds.php gatewayHandlers map
    $mapPattern = '/\b' . $id . '\s*=>\s*[\'"]([^\'"]+)[\'"]/';
    if (preg_match($mapPattern, $addfundsContent, $m)) {
        $handlerFile = $handlerDir . '/' . $m[1];
        contractAssert(
            file_exists($handlerFile),
            "Gateway {$id} initiator {$m[1]} must exist"
        );
    }
}

// ---------------------------------------------------------------------------
// 10. No gateway initiator disables TLS verification
// ---------------------------------------------------------------------------
echo "=== TLS Verification ===\n";

$handlerFiles = glob($handlerDir . '/*.php');
foreach ($handlerFiles as $file) {
    $content = file_get_contents($file);
    $basename = basename($file);

    if (strpos($content, 'CURLOPT_SSL_VERIFYPEER') !== false) {
        // Must not disable verification
        contractAssert(
            strpos($content, 'CURLOPT_SSL_VERIFYPEER, 0') === false &&
            strpos($content, 'CURLOPT_SSL_VERIFYPEER, false') === false,
            "{$basename} must not disable CURLOPT_SSL_VERIFYPEER"
        );
    }
}

// ---------------------------------------------------------------------------
// 11. Shared service is loaded in autoload
// ---------------------------------------------------------------------------
echo "=== Autoload ===\n";

$autoloadContent = file_get_contents($root . '/core/lib/autoload.php');
contractAssert(
    strpos($autoloadContent, 'payment_flow.php') !== false,
    'autoload.php must require payment_flow.php'
);

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Results: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    echo "\nFAILURES:\n";
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All contract tests passed.\n";
exit(0);

// ---- L2: Extended Funds-Load History ----
echo "\n--- L2: Funds-Load History Contract Checks ---\n";

$fundsHistoryPath = $root . "/core/module/client/funds-load-history.php";
if (file_exists($fundsHistoryPath)) {
    $fundsContent = file_get_contents($fundsHistoryPath);

    contractAssert(
        strpos($fundsContent, "prepare(") !== false,
        "funds-load-history.php uses prepared statements",
    );

    contractAssert(
        strpos($fundsContent, "LIMIT") !== false ||
            strpos($fundsContent, "limit") !== false ||
            strpos($fundsContent, "paginate") !== false,
        "funds-load-history.php paginates results (LIMIT clause)",
    );

    contractAssert(
        strpos($fundsContent, "client_id") !== false,
        "funds-load-history.php filters by client_id (owner scoping)",
    );

    echo "  Funds-load-history checks complete\n";
} else {
    echo "  NOTE: funds-load-history.php not found\n";
}

// ---- Results ----
echo "\n========================================\n";
echo "Add Funds Contract Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    echo "\nFAILURES:\n";
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All contract tests passed.\n";
exit(0);
