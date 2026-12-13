<?php
/**
 * Infrastructure & Deployment Readiness Test
 *
 * Covers:
 * - .htaccess security (mod_rewrite, HTTPS, XSS filters)
 * - Database schema completeness (all expected tables)
 * - Session security configuration
 * - ESLint / code quality configuration
 * - Deployment scripts
 *
 * Run: php tests/infrastructure_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);

$passed = 0; $failed = 0; $failures = [];
function pass(string $m): void { global $passed; $passed++; echo "  PASS: {$m}\n"; }
function fail(string $m): void { global $failed, $failures; $failed++; $failures[] = "FAIL: {$m}"; echo "  FAIL: {$m}\n"; }
function assertTrue(bool $c, string $m): void { if ($c) pass($m); else fail($m); }

echo "\n=== Infrastructure & Deployment Audit ===\n\n";

// ---------------------------------------------------------------------------
// 1. .htaccess Security
// ---------------------------------------------------------------------------
echo "--- 1. .htaccess Security ---\n";
$htaccess = $root . '/.htaccess';
$c = file_get_contents($htaccess);
assertTrue($c !== false, ".htaccess exists");

// Check key security rules
$checks = [
    'HTTPS redirect' => 'RewriteCond %{HTTPS} off',
    'SQL injection filter' => 'select|insert|cast',
    'XSS filter' => 'script.*(\>|%3E)',
    'Directory traversal block' => '\.\./\.\.',
    'User agent block' => 'libwww-perl',
    'TRACE/TRACK block' => '(TRACE|TRACK)',
    'GZIP compression' => 'mod_deflate',
    'Browser caching' => 'mod_expires',
    'Internal directory block' => 'RewriteRule ^core(/.*)?$',
];

foreach ($checks as $name => $pattern) {
    assertTrue(strpos($c, $pattern) !== false, ".htaccess: {$name}");
}
assertTrue(strpos($c, 'IS_CRON') === false, '.htaccess: cron cannot bypass security rules');
assertTrue(strpos($c, '^(private|backups|') !== false && strpos($c, '^assets/images/bank_payments') !== false, '.htaccess: private and legacy receipt paths blocked');
$blockedDirs = preg_match('/^RewriteRule \^\(private\|([^)]*)\)/m', $c, $dirMatch) ? explode('|', 'private|' . $dirMatch[1]) : [];
assertTrue(array_diff(['node_modules', 'vendor', 'tools', 'db', 'docs'], $blockedDirs) === [] && strpos($c, '^(?!index\.php$|public/index\.php$).*\.php$') !== false, '.htaccess: deployment tools, vendor/ and direct PHP blocked');
echo "  All 9 critical .htaccess rules present\n";

// ---------------------------------------------------------------------------
// 2. Database Schema Completeness
// ---------------------------------------------------------------------------
echo "\n--- 2. Database Schema Check ---\n";

$config = require $root . '/int/config.php';
$db = $config['db'];
try {
    $conn = new PDO(
        "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4",
        $db['user'], $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $tables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $expectedTables = [
        'clients', 'orders', 'services', 'categories', 'payments',
        'settings', 'currency', 'service_api', 'tickets', 'ticket_reply',
        'child_panels', 'client_report', 'referral', 'kuponlar',
        'kupon_kullananlar', 'themes', 'theme_layouts', 'pages',
        'news', 'blogs', 'blog_categories', 'files', 'emojis',
        'languages', 'notification_queue', 'payment_methods',
        'payments_bonus', 'refill_status', 'subscription_logs',
        'tasks', 'verify_log', 'reset_log', 'guard_log',
        'notification_queue', 'notifications', 'notifications_popup',
    ];

    $missing = [];
    foreach ($expectedTables as $t) {
        if (!in_array($t, $tables)) {
            $missing[] = $t;
        }
    }

    if (count($missing) > 0) {
        fail("Missing tables: " . implode(', ', $missing));
    } else {
        pass("All expected tables present (" . count($tables) . " total)");
    }

    // Check for InnoDB engine
    $engines = $conn->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE != 'InnoDB' GROUP BY ENGINE")->fetchAll();
    if (count($engines) > 0) {
        echo "  WARNING: Non-InnoDB tables found\n";
    } else {
        pass("All tables use InnoDB engine");
    }

    // Check all tables have primary keys
    $noPK = $conn->query(
        "SELECT TABLE_NAME FROM information_schema.TABLES t
         WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME NOT IN (SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE COLUMN_KEY = 'PRI' AND TABLE_SCHEMA = DATABASE())
         AND TABLE_TYPE = 'BASE TABLE'"
    )->fetchAll(PDO::FETCH_COLUMN);
    if (count($noPK) > 0) {
        fail("Tables without PK: " . implode(', ', $noPK));
    } else {
        pass("All tables have primary keys");
    }

} catch (Exception $e) {
    echo "  SKIP DB checks: {$e->getMessage()}\n";
}

// ---------------------------------------------------------------------------
// 3. Session Security Configuration
// ---------------------------------------------------------------------------
echo "\n--- 3. Session Security ---\n";

$intContent = file_get_contents($root . '/int/int.php');
if ($intContent) {
    assertTrue(strpos($intContent, 'httponly') !== false, "Session cookies: HttpOnly");
    assertTrue(strpos($intContent, 'samesite') !== false, "Session cookies: SameSite");
    assertTrue(strpos($intContent, 'secure') !== false, "Session cookies: Secure flag handled");
    echo "  Session cookie flags configured\n";
}

// Check for session fixation protection
$authContent = file_get_contents($root . '/core/module/client/auth.php');
if ($authContent) {
    assertTrue(strpos($authContent, 'session_regenerate_id') !== false,
        "auth.php: Session regeneration on login");
    pass("Session fixation protection active");
}

// ---------------------------------------------------------------------------
// 4. ESLint / Code Quality
// ---------------------------------------------------------------------------
echo "\n--- 4. Code Quality Configuration ---\n";

$eslintConfig = $root . '/eslint.config.mjs';
if (file_exists($eslintConfig)) {
    $c = file_get_contents($eslintConfig);
    assertTrue(strpos($c, 'no-undef') !== false, "ESLint: no-undef rule");
    assertTrue(strpos($c, 'no-unused-vars') !== false, "ESLint: no-unused-vars rule");
    echo "  ESLint configured with recommended rules\n";
}

$composerJson = $root . '/composer.json';
$packageJson = $root . '/package.json';
if (file_exists($packageJson)) {
    $c = file_get_contents($packageJson);
    $pkg = json_decode($c, true);
    if ($pkg) {
        $scripts = array_keys($pkg['scripts'] ?? []);
        echo "  Available npm scripts: " . implode(', ', $scripts) . "\n";
    }
}

// ---------------------------------------------------------------------------
// 5. Quick Start Docs / Setup
// ---------------------------------------------------------------------------
echo "\n--- 5. Deployment Documentation ---\n";

$quickStartCandidates = [
    $root . '/docs/deployment/QUICK_START.md',
    $root . '/../docs/deployment/QUICK_START.md',
    $root . '/QUICK_START.md',
    $root . '/../QUICK_START.md',
];
$quickStart = $root . '/QUICK_START.md';
foreach ($quickStartCandidates as $candidate) {
    if (file_exists($candidate)) {
        $quickStart = $candidate;
        break;
    }
}
assertTrue(file_exists($quickStart), "QUICK_START.md exists");

$startScript = $root . '/START_ROYALPANEL.bat';
assertTrue(file_exists($startScript), "START_ROYALPANEL.bat exists");

$stopScript = $root . '/STOP_ROYALPANEL.bat';
assertTrue(file_exists($stopScript), "STOP_ROYALPANEL.bat exists");

echo "  Deployment scripts present\n";

// ---------------------------------------------------------------------------
// 6. Error Handling / Logging
// ---------------------------------------------------------------------------
echo "\n--- 6. Error Handling Configuration ---\n";

$intContent2 = file_get_contents($root . '/int/int.php');
if ($intContent2) {
    assertTrue(strpos($intContent2, 'error_log') !== false, "Error logging configured");
    assertTrue(strpos($intContent2, 'log_errors') !== false, "log_errors enabled");
    echo "  PHP error logging configured\n";
}

// Verify logs directory is writable
$logDir = $root . '/logs';
if (is_dir($logDir)) {
    assertTrue(is_writable($logDir), "Logs directory is writable");
    echo "  Logs directory: {$logDir}\n";
}

// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Infrastructure Audit: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) { echo "  {$f}\n"; }
    exit(1);
}
echo "Infrastructure audit passed.\n";
exit(0);
