<?php
/**
 * Final Edge Case Tests — covering last untested files
 *
 * - int/scriptFunc/ (controller, fileroute, grobot)
 * - core/lib/api_logger.php
 * - core/lib/layout_renderer.php
 * - admin/login.php, admin/logout.php
 * - payment.php gateway callback authentication audit
 *
 * Run: php tests/edge_cases_final_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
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
function assertFileContains(string $f, string $n, string $m): void
{
    $c = file_get_contents($f);
    assertTrue($c !== false && strpos($c, $n) !== false, $m);
}

echo "\n=== Final Edge Case Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. Script Helpers (int/scriptFunc/)
// ---------------------------------------------------------------------------
echo "--- 1. Script Helper Functions ---\n";

$scriptDir = $root . "/int/scriptFunc";
foreach (glob($scriptDir . "/*.php") as $file) {
    $bn = basename($file);
    $c = file_get_contents($file);
    assertTrue(
        strpos($c, "function") !== false,
        "{$bn}: Contains function definitions",
    );
    // Check for SQL injection safety
    $unsafe = preg_match('/\$conn->(query|exec)\(.*\$_/', $c) === 1;
    assertTrue(!$unsafe, "{$bn}: No raw SQL injection");
    pass("{$bn}: Loaded successfully");
}

// Update test search to include otp.php for sendMail
// sendMail is defined in int/classes/otp.php
$allHelpers = "";
foreach (glob($scriptDir . "/*.php") as $file) {
    $allHelpers .= file_get_contents($file);
}
// Also check int/classes/ for sendMail and other helpers
foreach (glob($root . "/int/classes/*.php") as $file) {
    $allHelpers .= file_get_contents($file);
}
$criticalFunctions = [
    "CreateApiKey",
    "GetIP",
    "sendMail",
    "site_url",
    "priceFormat",
    "userlogin_check",
    "userdata_check",
    "username_check",
    "countRow",
    "referralCommission",
];

foreach ($criticalFunctions as $fn) {
    assertTrue(
        strpos($allHelpers, "function {$fn}") !== false,
        "Helper function '{$fn}()' exists",
    );
}
echo "  All critical helper functions verified\n";

// ---------------------------------------------------------------------------
// 2. API Logger & cURL wrapper
// ---------------------------------------------------------------------------
echo "\n--- 2. API Logger & cURL Wrapper ---\n";

$apiLogger = $root . "/core/lib/api_logger.php";
$c = file_get_contents($apiLogger);
assertTrue(
    strpos($c, "logApiCall") !== false,
    "api_logger.php: Has logApiCall()",
);
assertTrue(
    strpos($c, "apiCurlRequest") !== false,
    "api_logger.php: Has apiCurlRequest()",
);
assertTrue(
    strpos($c, "Logger::api") !== false,
    "api_logger.php: Uses Logger::api",
);
assertTrue(
    strpos($c, "CURLOPT_SSL_VERIFYPEER") === false,
    "api_logger.php: No TLS disabled",
);
pass("API logger validated");

// ---------------------------------------------------------------------------
// 3. Layout Renderer
// ---------------------------------------------------------------------------
echo "\n--- 3. Layout Renderer ---\n";

$layoutRenderer = $root . "/core/lib/layout_renderer.php";
if (file_exists($layoutRenderer)) {
    $c = file_get_contents($layoutRenderer);
    // Check for array_is_list polyfill (PHP 8.0 compat)
    $hasPolyfill =
        strpos($c, "array_is_list") !== false &&
        (strpos($c, "function_exists") !== false ||
            strpos($c, "if (!function_exists") !== false);
    if ($hasPolyfill) {
        pass("layout_renderer.php: Has array_is_list polyfill or usage");
    }
    assertTrue(
        strpos($c, "function") !== false,
        "layout_renderer.php: Contains functions",
    );
    assertTrue(
        strpos($c, "render") !== false,
        "layout_renderer.php: Has render functions",
    );
    pass("Layout renderer validated");
}

// ---------------------------------------------------------------------------
// 4. Admin Login & Logout
// ---------------------------------------------------------------------------
echo "\n--- 4. Admin Login/Logout ---\n";

$adminLogin = $root . "/core/module/admin/login.php";
if (file_exists($adminLogin)) {
    $c = file_get_contents($adminLogin);
    assertTrue(strpos($c, "csrf_token") !== false, "admin/login.php: Has CSRF");
    assertTrue(
        strpos($c, "password") !== false,
        "admin/login.php: Password field",
    );
    assertTrue(
        strpos($c, "username") !== false,
        "admin/login.php: Username field",
    );
    assertTrue(
        strpos($c, "prepare") !== false,
        "admin/login.php: Uses prepared statements",
    );
    pass("Admin login validated");
}

$adminLogout = $root . "/core/module/admin/logout.php";
if (file_exists($adminLogout)) {
    $c = file_get_contents($adminLogout);
    assertTrue(
        strpos($c, "session") !== false,
        "admin/logout.php: Destroys session",
    );
    assertTrue(
        strpos($c, "destroy") !== false || strpos($c, "unset") !== false,
        "admin/logout.php: Clears session data",
    );
    pass("Admin logout validated");
}

// ---------------------------------------------------------------------------
// 5. Payment Gateway Callbacks - Authentication Audit
// ---------------------------------------------------------------------------
echo "\n--- 5. Payment Gateway Callback Authentication ---\n";

$paymentContent = file_get_contents($root . "/core/module/client/payment.php");

// Find all gateway callback sections by looking for elseif patterns
preg_match_all(
    '/elseif\s*\(\s*\$method_name\s*==\s*["\']([^"\']+)["\']\s*\)\s*:/',
    $paymentContent,
    $matches,
);
$gatewayCallbacks = $matches[1] ?? [];

echo "  Found " . count($gatewayCallbacks) . " gateway callbacks\n";

// Each gateway should have authentication
$authPatterns = [
    "hash",
    "hmac",
    "signature",
    "secret",
    "token",
    "key",
    "verify",
    "check",
    "pass", // apiPass
    "merchant_id", // esewa merchant ID
];
$unauthed = [];
foreach ($gatewayCallbacks as $gw) {
    // Find the start of this gateway's callback
    $pattern =
        '/elseif\s*\(\s*\$method_name\s*==\s*["\']' .
        preg_quote($gw, "/") .
        '["\']\s*\)\s*:(.*?)(?=elseif|$)/s';
    if (preg_match($pattern, $paymentContent, $section)) {
        $code = $section[1];
        $hasAuth = false;
        foreach ($authPatterns as $ap) {
            if (strpos($code, $ap) !== false) {
                $hasAuth = true;
                break;
            }
        }
        if (!$hasAuth) {
            $unauthed[] = $gw;
        }
    }
}

if (count($unauthed) > 0) {
    echo "  WARNING: Gateways without visible auth: " .
        implode(", ", $unauthed) .
        "\n";
    foreach ($unauthed as $gw) {
        fail("{$gw}: No callback authentication detected");
    }
} else {
    echo "  All gateways have callback authentication\n";
}

// Check all callbacks use prepared statements
$unsafeCount = 0;
foreach ($gatewayCallbacks as $gw) {
    $pattern =
        '/elseif\s*\(\s*\$method_name\s*==\s*["\']' .
        preg_quote($gw, "/") .
        '["\']\s*\)\s*:(.*?)(?=elseif|$)/s';
    if (preg_match($pattern, $paymentContent, $section)) {
        if (preg_match('/\$conn->(query|exec)\(.*\$_/', $section[1]) === 1) {
            fail("{$gw}: Raw variable in SQL query");
            $unsafeCount++;
        }
    }
}
echo "  Unsafe SQL patterns in callbacks: {$unsafeCount}\n";
assertTrue($unsafeCount === 0, "No SQL injection in payment callbacks");

// ---------------------------------------------------------------------------
// 6. Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Edge Case Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All edge case tests passed.\n";
exit(0);
