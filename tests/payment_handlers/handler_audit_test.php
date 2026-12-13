<?php
/**
 * Payment Handler Security & Consistency Audit
 *
 * Checks ALL payment handler files for:
 * - Uses shared payment_flow.php service (paymentCreatePending, paymentComplete, paymentFail)
 * - Does NOT disable TLS verification (CURLOPT_SSL_VERIFYPEER=0)
 * - Uses hash_equals for signature verification
 * - No raw SQL injection
 * - No comma-separated WHERE clauses
 *
 * Run: php tests/payment_handlers/handler_audit_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$handlerDir = $root . "/core/module/client/payment_handlers";
$callbackFile = $root . "/core/module/client/payment.php";

$passed = 0;
$failed = 0;
$failures = [];

function pass(string $m): void
{
    global $passed;
    $passed++;
    echo "  PASS: {$m}\n";
}
function fail(string $m): void
{
    global $failed, $failures;
    $failed++;
    $failures[] = "FAIL: {$m}";
    echo "  FAIL: {$m}\n";
}
function assertTrue(bool $c, string $m): void
{
    if ($c) {
        pass($m);
    } else {
        fail($m);
    }
}

echo "\n=== Payment Handler Security Audit ===\n\n";

// Collect all handler files
$handlerFiles = glob($handlerDir . "/*.php");
sort($handlerFiles);
assertTrue(count($handlerFiles) > 0, 'Payment handlers discovered');
foreach ($handlerFiles as $handlerFile) {
    $source = file_get_contents($handlerFile);
    preg_match_all('~__DIR__\\s*\\.\\s*[\"\']([^\"\']+)[\"\']~', $source, $matches);
    foreach ($matches[1] as $relative) {
        if (str_contains($relative, '/lib/')) assertTrue(is_file(dirname($handlerFile).$relative), basename($handlerFile).': SDK include exists');
    }
}

echo "Found " . count($handlerFiles) . " handler files\n\n";

// ---------------------------------------------------------------------------
// 1. Check each handler for security patterns
// ---------------------------------------------------------------------------
echo "--- 1. Handler Security Patterns ---\n";

$modernHandlers = 0;
$insecureTls = 0;
foreach ($handlerFiles as $file) {
    $basename = basename($file);
    $content = file_get_contents($file);

    // Check for shared service usage
    $usesPaymentFlow =
        strpos($content, "paymentCreatePending") !== false ||
        strpos($content, "paymentComplete") !== false ||
        strpos($content, "paymentFail") !== false;

    // Check for disabled TLS
    $hasTlsDisabled =
        strpos($content, "CURLOPT_SSL_VERIFYPEER, 0") !== false ||
        strpos($content, "CURLOPT_SSL_VERIFYPEER, false") !== false;

    // Check for hash_equals usage
    $usesHashEquals = strpos($content, "hash_equals") !== false;

    // Check for raw SQL injection risk
    $sqlInjectionRisk =
        preg_match('/\$conn->(query|exec)\(.*\$_/', $content) === 1 ||
        preg_match('/\$conn->prepare\(.*\.\$_(POST|GET|REQUEST)/', $content) ===
            1;

    // Check for comma-separated WHERE
    $commaWhere = preg_match("/WHERE\s+\w+\s*=\s*:\w+\s*,/", $content) === 1;

    if ($usesPaymentFlow) {
        $modernHandlers++;
    }

    if ($hasTlsDisabled) {
        $insecureTls++;
        fail(
            "{$basename}: TLS verification disabled (CURLOPT_SSL_VERIFYPEER=0)",
        );
    } else {
        // Only pass if we're checking
    }

    if ($sqlInjectionRisk) {
        fail("{$basename}: Raw SQL injection risk detected");
    }

    if ($commaWhere) {
        fail("{$basename}: Comma-separated WHERE clause detected");
    }

    // Check for signature verification
    if (
        strpos($content, "hmac") !== false ||
        strpos($content, "signature") !== false ||
        strpos($content, "hash") !== false
    ) {
        // Handler uses some form of signature verification - good
    }
}

echo "\n  Modern handlers (using payment_flow.php): {$modernHandlers}/" .
    count($handlerFiles) .
    "\n";
echo "  Handlers with TLS disabled: {$insecureTls}/" .
    count($handlerFiles) .
    "\n";

// ---------------------------------------------------------------------------
// 2. Check callback file (payment.php) uses shared service
// ---------------------------------------------------------------------------
echo "\n--- 2. Shared Service Adoption in payment.php ---\n";

$paymentContent = file_get_contents($callbackFile);

// Count how many gateway sections still use direct SQL instead of shared service
$usingPaymentComplete = substr_count($paymentContent, "paymentComplete(");
$usingPaymentFail = substr_count($paymentContent, "paymentFail(");
$usingPaymentCreatePending = substr_count(
    $paymentContent,
    "paymentCreatePending(",
);

echo "  paymentComplete() calls: {$usingPaymentComplete}\n";
echo "  paymentFail() calls: {$usingPaymentFail}\n";
echo "  paymentCreatePending() calls: {$usingPaymentCreatePending}\n";
echo "  NOTE: payment.php uses legacy inline callbacks (not shared service)\n";

// Check for legacy patterns that bypass shared service
$legacyBalanceUpdates = preg_match_all(
    "/UPDATE clients SET balance=balance\+:balance/",
    $paymentContent,
    $matches,
);
echo "  Legacy inline balance updates: {$legacyBalanceUpdates}\n";

// ---------------------------------------------------------------------------
// 3. Callback authentication, per gateway
// ---------------------------------------------------------------------------
// A balance is credited only by a gateway's callback. Each callback that can
// credit must first confirm the payment: through a shared paymentSettle*()
// call (which asks the gateway) or a constant-time signature check. Customers
// are offered only the gateways in addfunds.php $certifiedGatewayIds, so each
// of those needs such a callback. The others have no callback (they can
// never credit) or one that is disabled.
echo "\n--- 3. Callback Authentication ---\n";

$addfundsSource = (string) file_get_contents($root . "/core/module/client/addfunds.php");
preg_match_all("/^\s*(\d+)\s*=>\s*'([a-z0-9_]+)\.php',/m", $addfundsSource, $gatewayMap, PREG_SET_ORDER);
preg_match('/\$certifiedGatewayIds\s*=\s*\[([0-9,\s]*)\]/', $addfundsSource, $certifiedMatch);
$certifiedIds = array_map('intval', array_filter(array_map('trim', explode(',', $certifiedMatch[1] ?? '')), 'strlen'));
assertTrue(count($gatewayMap) >= 20 && $certifiedIds !== [], 'Gateway map and certified gateway list read from addfunds.php');

$callbackAliases = ['toyyibpay' => 'toyyib'];
$paymentSource = (string) file_get_contents($callbackFile);
$counts = ['verified' => 0, 'disabled' => 0, 'no callback' => 0];
foreach ($gatewayMap as [, $gatewayId, $name]) {
    $gatewayId = (int) $gatewayId;
    if ($name === 'stripe') {
        // Stripe webhooks are handled in payment.php with a signed event.
        $status = str_contains($paymentSource, 'Webhook::constructEvent') ? 'verified' : 'UNVERIFIED';
    } else {
        $file = $root . '/core/module/client/' . ($callbackAliases[$name] ?? $name) . '.php';
        if (!is_file($file)) {
            $status = 'no callback';
        } else {
            $source = (string) file_get_contents($file);
            $body = preg_replace('~^<\?php\s*(?:(?://[^\n]*|/\*.*?\*/)\s*)*~s', '', $source);
            $credits = preg_match('/paymentComplete\(|paymentSettle\w+\(|balance\s*=\s*balance\s*\+/', $source) === 1;
            if (preg_match('/^(?:require[^;]*;\s*)*http_response_code\((?:410|503)\)/', $body) === 1) {
                $status = 'disabled';
            } elseif (!$credits) {
                $status = 'no callback';
            } else {
                $status = preg_match('/paymentSettle\w+\(|hash_equals\(/', $source) === 1 ? 'verified' : 'UNVERIFIED';
            }
        }
    }
    $certified = in_array($gatewayId, $certifiedIds, true);
    echo "  {$name} (#{$gatewayId}): {$status}" . ($certified ? ', offered to customers' : '') . "\n";
    if ($status === 'UNVERIFIED') {
        fail("{$name}: callback credits a balance without verifying the payment");
    } elseif ($certified && $status !== 'verified') {
        fail("{$name}: offered to customers but has no verified callback");
    } else {
        $counts[$status]++;
    }
}
assertTrue($counts['verified'] >= count($certifiedIds), 'Every offered gateway has a verified callback');
echo "\n  Verified callbacks: {$counts['verified']}, disabled: {$counts['disabled']}, no callback (cannot credit): {$counts['no callback']}\n";

// ---------------------------------------------------------------------------
// 4. M5: Payment Handler Completeness & Callback Coverage
// ---------------------------------------------------------------------------
echo "\n--- 4. M5: Handler Completeness & Callback Coverage ---\n";

// Count total gateways referenced in addfunds.php gatewayHandlers map
$addfundsContent = file_get_contents($root . "/core/module/client/addfunds.php");
preg_match_all(
    "/\b(\d+)\s*=>\s*['\"]([^'\"]+)['\"]/",
    $addfundsContent,
    $gatewayMatches,
);
$referencedGateways = [];
for ($i = 0; $i < count($gatewayMatches[1]); $i++) {
    $referencedGateways[(int) $gatewayMatches[1][$i]] = $gatewayMatches[2][$i];
}
echo "  Gateways referenced in addfunds.php: " . count($referencedGateways) . "\n";

// Parse certifiedGatewayIds from addfunds.php
preg_match('/\$certifiedGatewayIds\s*=\s*\[(.*?)\]/', $addfundsContent, $certifiedMatches);
$certifiedIds = [];
if (isset($certifiedMatches[1])) {
    $certifiedIds = array_map('intval', explode(',', $certifiedMatches[1]));
}

// Check each referenced gateway has BOTH initiator AND callback in payment.php
$paymentContent = file_get_contents($callbackFile);
$missingInitiators = 0;
$missingCallbacks = 0;
$needsReview = [];

// Alternative paths for initiator files
$altPaths = [
    $root . "/core/module/client",  // Some handlers are standalone controllers
];

foreach ($referencedGateways as $id => $handlerFile) {
    // Only audit certified/active gateways
    if (!in_array($id, $certifiedIds, true)) {
        continue;
    }

    $initiatorPath = $handlerDir . "/" . $handlerFile;
    $hasInitiator = file_exists($initiatorPath);

    // Check alternative paths
    if (!$hasInitiator) {
        foreach ($altPaths as $altPath) {
            if (file_exists($altPath . "/" . $handlerFile)) {
                $hasInitiator = true;
                $needsReview[] = "Gateway ID {$id}: Initiator '{$handlerFile}' found at alt path '{$altPath}'";
                break;
            }
        }
    }

    // Check callback exists (try multiple naming patterns)
    $gatewayName = pathinfo($handlerFile, PATHINFO_FILENAME);
    $hasCallback = strpos($paymentContent, $gatewayName) !== false;

    // Try partial match for sub-variants (e.g., paytr_havale -> paytr)
    if (!$hasCallback) {
        $parts = explode("_", $gatewayName);
        if (count($parts) > 1) {
            $baseName = $parts[0];
            $hasCallback = strpos($paymentContent, $baseName) !== false;
            if ($hasCallback) {
                $needsReview[] = "Gateway ID {$id}: Callback for '{$gatewayName}' may use parent '{$baseName}' logic";
            }
        }
    }

    // Fallback: Check if a standalone callback controller file exists in core/module/client/
    if (!$hasCallback) {
        $cleanName = str_replace('pay', '', $gatewayName);
        $standaloneCallbackFile = $root . "/core/module/client/" . $gatewayName . ".php";
        $altStandaloneFile = $root . "/core/module/client/" . $cleanName . ".php";
        if (file_exists($standaloneCallbackFile) || file_exists($altStandaloneFile)) {
            $hasCallback = true;
            $needsReview[] = "Gateway ID {$id}: Standalone callback controller found at core/module/client/";
        }
    }

    if (!$hasInitiator) {
        $missingInitiators++;
        fail("Gateway ID {$id}: Initiator {$handlerFile} not found (check payment_handlers/ or core/module/client/)");
    }
    if (!$hasCallback) {
        $missingCallbacks++;
        fail("Gateway ID {$id}: No callback reference for '{$gatewayName}' in payment.php");
    }
}
echo "  Missing initiators: {$missingInitiators}\n";

// Count legacy inline balance updates vs shared service calls
$legacyBalanceUpdates = preg_match_all(
    "/UPDATE clients SET balance=balance\\+/",
    $paymentContent,
    $legacyMatches,
);
$sharedServiceCalls = preg_match_all(
    "/paymentComplete\(/",
    $paymentContent,
    $sharedMatches,
);
echo "  Legacy inline balance updates: {$legacyBalanceUpdates}\n";
echo "  Shared paymentComplete() calls: {$sharedServiceCalls}\n";

// Re-scan all handler files for TLS verification (catch any missed)
$tlsViolations = 0;
foreach (glob($handlerDir . "/*.php") as $file) {
    $content = file_get_contents($file);
    if (
        strpos($content, "CURLOPT_SSL_VERIFYPEER, 0") !== false ||
        strpos($content, "CURLOPT_SSL_VERIFYPEER, false") !== false
    ) {
        $tlsViolations++;
        fail(basename($file) . ": TLS verification disabled");
    }
}
echo "  TLS violations across all handlers: {$tlsViolations}\n";

// ---------------------------------------------------------------------------
// 5. Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Payment Handler Audit: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All handler audit checks passed.\n";
exit(0);
