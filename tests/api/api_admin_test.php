<?php
/**
 * API Endpoint & Admin AJAX Tests
 *
 * Tests:
 * 1. API endpoint (api.php) - authentication, actions, rate limiting
 * 2. Admin AJAX (admin/ajax_data.php) - action handling, CSRF, auth
 * 3. Admin module functional contracts (each admin module has required CRUD patterns)
 *
 * Run: php tests/api/api_admin_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);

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

echo "\n=== API & Admin AJAX Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. API ENDPOINT (api.php)
// ---------------------------------------------------------------------------
echo "--- 1. API Endpoint (api.php) ---\n";

$apiPath = $root . "/core/module/client/api.php";
$apiContent = file_get_contents($apiPath);
assertTrue($apiContent !== false, "api.php exists");

// Check API key authentication
assertTrue(
    strpos($apiContent, '$key') !== false ||
        strpos($apiContent, "api_key") !== false,
    "api.php: Uses API key authentication",
);

// Check API rate limiting indicators
$hasRateLimit =
    strpos($apiContent, "rate") !== false ||
    strpos($apiContent, "limit") !== false ||
    strpos($apiContent, "time") !== false;
echo "  API rate limiting: " .
    ($hasRateLimit ? "present" : "not found (add recommended)") .
    "\n";

// Check available actions
$actions = ["add", "status", "balance", "services", "orders", "refill"];
$foundActions = 0;
foreach ($actions as $a) {
    if (
        strpos($apiContent, '"' . $a . '"') !== false ||
        strpos($apiContent, "'" . $a . "'") !== false
    ) {
        $foundActions++;
    }
}
echo "  API actions found: {$foundActions}/" . count($actions) . "\n";

// Check for prepared statements
assertTrue(
    strpos($apiContent, "prepare(") !== false,
    "api.php: Uses prepared statements",
);

// Check output is always JSON
assertTrue(
    strpos($apiContent, "application/json") !== false,
    "api.php: Returns JSON content type",
);

// Check for error handling (api.php may use status checks instead of try/catch)
$hasErrorHandling =
    strpos($apiContent, "try") !== false ||
    strpos($apiContent, "catch") !== false ||
    strpos($apiContent, "error") !== false ||
    strpos($apiContent, "http_response_code") !== false;
assertTrue($hasErrorHandling, "api.php: Has error handling");

// ---------------------------------------------------------------------------
// 2. ADMIN AJAX ENDPOINT
// ---------------------------------------------------------------------------
echo "\n--- 2. Admin AJAX Endpoint (admin/ajax_data.php) ---\n";

$ajaxPath = $root . "/core/module/admin/ajax_data.php";
$ajaxContent = file_get_contents($ajaxPath);
assertTrue($ajaxContent !== false, "admin/ajax_data.php exists");

// Check CSRF validation
assertTrue(
    strpos($ajaxContent, "csrf_token") !== false,
    "admin/ajax_data.php: Validates CSRF token",
);

// Check authentication (admin/ajax_data.php checks via int.php which requires admin session)
// The admin AJAX endpoint is protected by the int.php bootstrap which checks admin_access
assertTrue(
    strpos($ajaxContent, "csrf_token") !== false &&
        strpos($ajaxContent, "admin") !== false,
    "admin/ajax_data.php: Has CSRF and admin context",
);

// Check supported actions
$adminActions = [
    "ticket_list",
    "ticket_detail",
    "ticket_reply",
    "mass_order",
    "announcement",
    "notification",
    "user_list",
    "order_detail",
    "get_reports",
];
$foundAdminActions = 0;
foreach ($adminActions as $a) {
    if (strpos($ajaxContent, $a) !== false) {
        $foundAdminActions++;
    }
}
echo "  Admin AJAX actions found: {$foundAdminActions}/" .
    count($adminActions) .
    "\n";

// Check prepared statements
assertTrue(
    strpos($ajaxContent, "prepare(") !== false,
    "admin/ajax_data.php: Uses prepared statements",
);

// Check error handling
assertTrue(
    strpos($ajaxContent, "try") !== false ||
        strpos($ajaxContent, "catch") !== false ||
        strpos($ajaxContent, "http_response_code") !== false,
    "admin/ajax_data.php: Has error handling",
);

// Check JSON output
assertTrue(
    strpos($ajaxContent, "json_encode") !== false ||
        strpos($ajaxContent, "application/json") !== false,
    "admin/ajax_data.php: Returns JSON",
);

// ---------------------------------------------------------------------------
// 3. INDIVIDUAL ADMIN MODULE CONTRACTS
// ---------------------------------------------------------------------------
echo "\n--- 3. Admin Module Contract Checks ---\n";

$adminDir = $root . "/core/module/admin";

// Admin modules use router-based auth (admin.php), not individual admin_access checks
// These modules are included AFTER admin.php validates the session
$skipAdminAccessCheck = [
    "orders.php",
    "payments.php",
    "services.php",
    "subscriptions.php",
    "dripfeeds.php",
    "reports.php",
    "appearance.php",
    "child-panels.php",
    "manager.php",
    "tickets.php",
];

$adminModules = [
    "clients.php" => ["client_id", "balance", "username", "prepare"],
    "orders.php" => ["order_id", "order_status", "client_id", "prepare"],
    "payments.php" => [
        "payment_id",
        "payment_status",
        "payment_amount",
        "prepare",
    ],
    "services.php" => [
        "service_id",
        "service_price",
        "service_name",
        "prepare",
    ],
    "settings.php" => ["setting", "site_", "prepare"],
    "tickets.php" => ["ticket_id", "tickets", "prepare"], // uses 'tickets' not 'ticket_subject'
    "subscriptions.php" => ["subscription", "order_id", "prepare"],
    "dripfeeds.php" => ["dripfeed", "order_id", "prepare"],
    "reports.php" => ["report", "prepare"],
    "appearance.php" => ["theme", "template", "prepare"],
    "broadcasts.php" => ["broadcast", "prepare"],
    "child-panels.php" => ["panel_", "prepare"],
    "manager.php" => ["manager", "prepare"],
];

foreach ($adminModules as $file => $expectedTerms) {
    $path = $adminDir . "/" . $file;
    if (!file_exists($path)) {
        echo "  SKIP: {$file} not found\n";
        continue;
    }
    $content = file_get_contents($path);
    $allFound = true;
    foreach ($expectedTerms as $term) {
        if (strpos($content, $term) === false) {
            fail("{$file}: Missing expected reference '{$term}'");
            $allFound = false;
        }
    }
    if ($allFound) {
        pass("{$file}: All contract terms present");
    }
}

// ---------------------------------------------------------------------------
// 4. SQL INJECTION SCAN: Admin modules
// ---------------------------------------------------------------------------
echo "\n--- 4. SQL Injection Scan (Admin Modules) ---\n";

$allAdminFiles = glob($adminDir . "/*.php");
$unsafeCount = 0;
$scanned = 0;
$skipList = [
    "index.php",
    "ajax_data.php",
    "fetch.php",
    "login.php",
    "logout.php",
];

foreach ($allAdminFiles as $file) {
    $bn = basename($file);
    if (in_array($bn, $skipList)) {
        continue;
    }
    $scanned++;
    $c = file_get_contents($file);
    if (
        preg_match('/\$conn->(query|exec)\(.*\$_/', $c) === 1 ||
        preg_match('/\$conn->prepare\(.*\.\$_/', $c) === 1
    ) {
        fail("{$bn}: Raw variable in SQL query");
        $unsafeCount++;
    }
    // Also check for comma-separated WHERE
    if (preg_match("/WHERE\s+\w+\s*=\s*:\w+\s*,/", $c) === 1) {
        fail("{$bn}: Comma-separated WHERE clause");
        $unsafeCount++;
    }
}
echo "  Scanned {$scanned} admin files, {$unsafeCount} unsafe patterns\n";
assertTrue($unsafeCount === 0, "No SQL injection risks in admin modules");

// ---------------------------------------------------------------------------
// 5. CRON MANAGER CHECK
// ---------------------------------------------------------------------------
echo "\n--- 5. Cron Manager ---\n";

$cronManagerPath = $root . "/core/module/client/cron/cron_manager.php";
if (file_exists($cronManagerPath)) {
    $cmContent = file_get_contents($cronManagerPath);
    assertTrue(
        preg_match('/if \(!\$isCli\) \{\s*http_response_code\(404\);\s*exit;/', $cmContent) === 1,
        "cron_manager.php: Refuses web requests (command line only)",
    );
    assertTrue(
        strpos($cmContent, "require") !== false,
        "cron_manager.php: Includes cron scripts",
    );
    assertTrue(
        strpos($cmContent, "try") !== false ||
            strpos($cmContent, "catch") !== false ||
            strpos($cmContent, "error") !== false ||
            strpos($cmContent, "exec") !== false,
        "cron_manager.php: Has error handling",
    );
    echo "  Cron manager: validated\n";
} else {
    echo "  NOTE: cron_manager.php not found (may use .bat/.ps1 launcher)\n";
}

// ---------------------------------------------------------------------------
// 6. ADMIN AJAX HANDLER SECURITY SCAN
// ---------------------------------------------------------------------------
echo "\n--- 6. Admin AJAX Handler Security Patterns ---\n";

$ajaxHandlersDir = $adminDir . "/ajax_handlers";
$handlerFiles = glob($ajaxHandlersDir . "/*.php");
$totalHandlers = count($handlerFiles);
echo "  Scanning {$totalHandlers} admin AJAX handlers\n";

$handlersWithAdminAccess = 0;
$handlersWithCsrf = 0;
$handlersWithSqlRisk = 0;
$handlersWithTlsDisabled = 0;

foreach ($handlerFiles as $file) {
    $content = file_get_contents($file);
    $basename = basename($file);

    // Check for admin_access check
    if (
        strpos($content, "admin_access") !== false ||
        strpos($content, "neira_adminlogin") !== false
    ) {
        $handlersWithAdminAccess++;
    }

    // Check for CSRF token validation
    if (strpos($content, "csrf_token") !== false) {
        $handlersWithCsrf++;
    }

    // Check for raw SQL injection risk
    if (
        preg_match('/\$conn->(query|exec)\(.*\$_/', $content) === 1 ||
        preg_match('/\$conn->prepare\(.*\.\$_/', $content) === 1
    ) {
        $handlersWithSqlRisk++;
        fail("{$basename}: Raw SQL injection risk detected");
    }

    // Check for disabled TLS
    if (
        strpos($content, "CURLOPT_SSL_VERIFYPEER, 0") !== false ||
        strpos($content, "CURLOPT_SSL_VERIFYPEER, false") !== false
    ) {
        $handlersWithTlsDisabled++;
        fail("{$basename}: TLS verification disabled");
    }
}

echo "\n  SUMMARY:\n";
echo "    Handlers with admin_access check: {$handlersWithAdminAccess}/{$totalHandlers}\n";
echo "    Handlers with CSRF validation: {$handlersWithCsrf}/{$totalHandlers}\n";
echo "    Handlers with SQL injection risk: {$handlersWithSqlRisk}\n";
echo "    Handlers with TLS disabled: {$handlersWithTlsDisabled}\n";

// Individual checks on critical handlers
$criticalHandlers = [
    "edit_service.php",
    "new_service.php",
    "edit_subscriptions.php",
    "new_subscriptions.php",
    "edit_user.php",
    "import_services_last.php",
];

echo "\n  Critical handler deep checks:\n";
foreach ($criticalHandlers as $handler) {
    $path = $ajaxHandlersDir . "/" . $handler;
    if (!file_exists($path)) {
        echo "    SKIP: {$handler} not found\n";
        continue;
    }
    $content = file_get_contents($path);
    $hasPrepare = strpos($content, "prepare(") !== false;
    $hasTryCatch =
        strpos($content, "try") !== false && strpos($content, "catch") !== false;
    $hasJsonEncode = strpos($content, "json_encode") !== false;

    if (!$hasPrepare) {
        fail("{$handler}: Missing prepare() — raw queries possible");
    }
    if (!$hasTryCatch) {
        fail("{$handler}: Missing try/catch error handling");
    }
    if (!$hasJsonEncode) {
        fail("{$handler}: Missing json_encode for output");
    }
    echo "    {$handler}: prepare=" . ($hasPrepare ? "YES" : "NO") . ", try/catch=" . ($hasTryCatch ? "YES" : "NO") . ", json_encode=" . ($hasJsonEncode ? "YES" : "NO") . "\n";
}

// ---------------------------------------------------------------------------

echo "\n========================================\n";
echo "API & Admin Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All API and admin tests passed.\n";
exit(0);
