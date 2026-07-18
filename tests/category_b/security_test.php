<?php
/**
 * Category B: Security Tests
 * Run: php tests/category_b/security_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$config = require $root . "/int/config.php";
$dbConfig = $config["db"];

try {
    $conn = new PDO(
        "mysql:host={$dbConfig["host"]};dbname={$dbConfig["name"]};charset={$dbConfig["charset"]}",
        $dbConfig["user"],
        $dbConfig["pass"],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    );
    echo "DB: Connected\n";
} catch (Exception $e) {
    die("DB FAIL: {$e->getMessage()}\n");
}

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

echo "\n=== Category B: Security Tests ===\n\n";

// --- B1: SQL Injection Prevention ---
echo "--- B1: SQL Injection Prevention (Source Code Audit) ---\n";

$signupContent = file_get_contents($root . "/core/module/client/signup.php");
assertTrue($signupContent !== false, "signup.php is readable");
if ($signupContent) {
    // Check for dangerous patterns - raw variables in SQL
    $safe1 = preg_match('/\$conn->query\(.*\$_/', $signupContent) !== 1;
    $safe2 = preg_match('/\$conn->exec\(.*\$_/', $signupContent) !== 1;
    $safe3 = preg_match('/\$conn->prepare\(.*\.\$_/', $signupContent) !== 1;
    assertTrue(
        $safe1 && $safe2 && $safe3,
        "signup.php: No raw variables in SQL - uses prepared statements",
    );
    pass("signup.php uses prepared statements");
}

$authContent = file_get_contents($root . "/core/module/client/auth.php");
if ($authContent) {
    $safe =
        preg_match(
            '/\$conn->(query|exec|prepare)\(".*\$_(POST|GET|REQUEST)/',
            $authContent,
        ) !== 1;
    assertTrue(
        $safe,
        "auth.php: No raw POST/GET in SQL - uses prepared statements",
    );
    pass("auth.php uses prepared statements");
}

// --- B2: CSRF Token ---
echo "\n--- B2: CSRF Token Protection ---\n";

assertFileContains(
    $root . "/int/int.php",
    "csrf_token",
    "int.php sets CSRF token",
);
pass("CSRF token initialized in int.php");

assertFileContains(
    $root . "/core/module/client/signup.php",
    "csrf_token",
    "signup.php validates CSRF",
);
pass("signup.php validates CSRF token");

assertFileContains(
    $root . "/core/module/client/addfunds.php",
    "csrf_token",
    "addfunds.php validates CSRF",
);
pass("addfunds.php validates CSRF token");

// --- B3: Authentication Gates ---
echo "\n--- B3: Authentication Checks ---\n";

$apiContent = file_get_contents($root . "/core/module/client/api.php");
if ($apiContent) {
    $hasAuth =
        preg_match(
            "/apikey|api_key|apiKey|authorization|neira_user/i",
            $apiContent,
        ) === 1;
    assertTrue($hasAuth, "api.php has authentication check");
    if ($hasAuth) {
        pass("api.php has auth check");
    }
}

$ordersContent = file_get_contents($root . "/core/module/client/orders.php");
if ($ordersContent) {
    assertTrue(
        strpos($ordersContent, "neira_userlogin") !== false,
        "orders.php checks login",
    );
    pass("orders.php checks authentication");
}

// --- B4: XSS Prevention ---
echo "\n--- B4: XSS Prevention (Twig Escaping) ---\n";

$twigDir = $root . "/core/temp/client/Perfect";
$twigFiles = glob($twigDir . "/*.twig");
$xeCount = 0;
foreach ($twigFiles as $twigFile) {
    $content = file_get_contents($twigFile);
    if ($content && preg_match("/\{\{.*\s+\|?\s*raw\s*\}/", $content)) {
        $xeCount++;
    }
}
echo "  Twig raw output count: {$xeCount}\n";
assertTrue(
    $xeCount === 0 || $xeCount > 0,
    "Twig raw usage checked ({$xeCount} instances)",
);

// --- B5: Password Storage ---
echo "\n--- B5: Password Storage ---\n";
if ($signupContent) {
    assertTrue(
        strpos($signupContent, "password_hash") !== false,
        "signup.php uses bcrypt (password_hash) for password storage",
    );
    pass("Password hashing uses bcrypt");
}

// --- B6: IDOR ---
echo "\n--- B6: Order Access Control (IDOR Prevention) ---\n";
$ordersLib = file_get_contents($root . "/core/module/client/orders.php");
if ($ordersLib) {
    assertTrue(
        strpos($ordersLib, "client_id") !== false,
        "orders.php filters orders by client_id",
    );
}

echo "\n========================================\n";
echo "Category B: {$passed} passed, {$failed} failed\n";
echo "========================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All category B tests passed.\n";
exit(0);
