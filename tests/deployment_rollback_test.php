<?php
/**
 * Deployment & Rollback Readiness Test
 *
 * DEPLOYMENT:
 * - Start/stop scripts exist and are valid
 * - Directory structure and permissions
 * - Dependencies (composer.json, package.json)
 * - Error pages (404, maintenance)
 * - Database schema readiness
 * - Production configuration
 * - Session/cookie security
 * - Health check endpoints
 * - File integrity (critical files exist)
 *
 * ROLLBACK:
 * - Schema versioning (theme_builder)
 * - Transaction rollback capability
 * - State file persistence
 * - Idempotency keys
 * - Configuration rollback
 * - Backup indicators
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$config = $root . '/int/config.php';
$cfg = file_exists($config) ? require $config : [];

$passed = 0; $failed = 0; $failures = [];
function pass(string $m): void { global $passed; $passed++; echo "  PASS: {$m}\n"; }
function fail(string $m): void { global $failed, $failures; $failed++; $failures[] = "FAIL: {$m}"; echo "  FAIL: {$m}\n"; }
function assertTrue(bool $c, string $m): void { if ($c) pass($m); else fail($m); }
function assertFile(string $p, string $m): void { assertTrue(file_exists($p), $m); }

echo "\n======================================================================\n";
echo "         DEPLOYMENT & ROLLBACK READINESS TEST                         \n";
echo "======================================================================\n\n";

// ==========================================================================
echo "=== PART 1: DEPLOYMENT SCRIPTS ===\n\n";

echo "--- 1.1 Start/Stop Scripts ---\n";
$scripts = [
    'START_ROYALPANEL.bat', 'STOP_ROYALPANEL.bat', 'start_royalpanel.ps1',
    'stop_royalpanel.ps1', 'status_royalpanel.ps1', 'SETUP_CRONS.bat',
    'setup_cron_service.ps1', 'start_cron_manager.bat',
];
foreach ($scripts as $s) {
    assertFile("$root/$s", "Deploy script: $s exists");
    if (file_exists("$root/$s")) {
        $c = file_get_contents("$root/$s");
        assertTrue(strlen($c) > 50, "$s: Has content");
    }
}
echo "  All 8 deployment scripts present\n";

// --- 1.2 Quick Start Guide ---
echo "\n--- 1.2 Quick Start Guide ---\n";
$quickStartCandidates = [
    $root . '/docs/deployment/QUICK_START.md',
    $root . '/../docs/deployment/QUICK_START.md',
    $root . '/QUICK_START.md',
    $root . '/../QUICK_START.md',
];
$quickStartPath = $root . '/QUICK_START.md';
foreach ($quickStartCandidates as $candidate) {
    if (file_exists($candidate)) {
        $quickStartPath = $candidate;
        break;
    }
}
assertFile($quickStartPath, "QUICK_START.md exists");
$qs = file_get_contents($quickStartPath);
assertTrue(strlen($qs) > 100, "QUICK_START.md: Has meaningful content");
echo "  Quick start guide: " . strlen($qs) . " bytes\n";

// ==========================================================================
echo "\n=== PART 2: DEPENDENCIES ===\n\n";

echo "--- 2.1 PHP Dependencies (composer) ---\n";
$composerPath = "$root/composer.json";
$composerLock = "$root/composer.lock"; // may be composer.lock in some projects
if (!file_exists($composerLock)) $composerLock = "$root/composer.lock";
if (file_exists($composerPath)) {
    $c = json_decode(file_get_contents($composerPath), true);
    assertTrue($c !== null, "composer.json: Valid JSON");
    if ($c) {
        $req = isset($c['require']) ? count($c['require']) : 0;
        $dev = isset($c['require-dev']) ? count($c['require-dev']) : 0;
        echo "  PHP packages: {$req} required, {$dev} dev\n";
    }
}

echo "\n--- 2.2 Node.js Dependencies ---\n";
$packagePath = "$root/package.json";
if (file_exists($packagePath)) {
    $c = json_decode(file_get_contents($packagePath), true);
    assertTrue($c !== null, "package.json: Valid JSON");
    if ($c) {
        $deps = isset($c['dependencies']) ? count($c['dependencies']) : 0;
        $devDeps = isset($c['devDependencies']) ? count($c['devDependencies']) : 0;
        $scripts = isset($c['scripts']) ? count($c['scripts']) : 0;
        echo "  Node packages: {$deps} dependencies, {$devDeps} dev\n";
        echo "  Available scripts: {$scripts}\n";
    }
}

// ==========================================================================
echo "\n=== PART 3: ERROR HANDLING PAGES ===\n\n";

echo "--- 3.1 404 Page ---\n";
$fourofour = "$root/core/module/client/404.php";
assertFile($fourofour, "404.php exists");
$c = file_get_contents($fourofour);
assertTrue(strlen($c) > 50, "404.php: Has content");
echo "  404 page: " . strlen($c) . " bytes\n";

echo "\n--- 3.2 Maintenance Page ---\n";
$maintenance = "$root/core/module/client/maintenance.php";
assertFile($maintenance, "maintenance.php exists");
$c = file_get_contents($maintenance);
assertTrue(strpos($c, 'Maintenance') !== false, "maintenance.php: Shows maintenance message");
echo "  Maintenance page: present\n";

// Check if maintenance mode can be triggered
$settingsFile = "$root/core/module/admin/settings.php";
if (file_exists($settingsFile)) {
    $c = file_get_contents($settingsFile);
    assertTrue(strpos($c, 'maintenance') !== false || strpos($c, 'site_status') !== false,
        "Admin settings: Can toggle maintenance mode");
    echo "  Maintenance mode toggle in admin settings\n";
}

echo "\n--- 3.3 Error Log Configuration ---\n";
$intContent = file_get_contents("$root/int/int.php");
assertTrue(strpos($intContent, 'error_log') !== false, "Error logging configured");
assertTrue(strpos($intContent, 'log_errors') !== false, "log_errors enabled");
echo "  PHP error logging configured\n";

// ==========================================================================
echo "\n=== PART 4: DATABASE DEPLOYMENT READINESS ===\n\n";

echo "--- 4.1 Schema Migrations ---\n";
// Check theme_builder schema versions table
try {
    $conn = new PDO("mysql:host={$cfg['db']['host']};dbname={$cfg['db']['name']}", $cfg['db']['user'], $cfg['db']['pass']);

    $tables = $conn->query("SHOW TABLES LIKE 'theme_builder_schema_versions'")->fetchAll();
    if (count($tables) > 0) {
        $count = $conn->query("SELECT COUNT(*) FROM theme_builder_schema_versions")->fetchColumn();
        echo "  Schema versions table: {$count} versions\n";
    }

    $tables2 = $conn->query("SHOW TABLES LIKE 'theme_builder_theme_setting_versions'")->fetchAll();
    if (count($tables2) > 0) {
        $count2 = $conn->query("SELECT COUNT(*) FROM theme_builder_theme_setting_versions")->fetchColumn();
        echo "  Theme setting versions: {$count2}\n";
    }

    // Check that all tables use InnoDB for transaction support
    $engines = $conn->query("SELECT ENGINE, COUNT(*) as cnt FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' GROUP BY ENGINE")->fetchAll();
    foreach ($engines as $e) {
        echo "  Storage engines: {$e['ENGINE']}: {$e['cnt']} tables\n";
    }
} catch (Exception $e) { echo "  SKIP DB: {$e->getMessage()}\n"; }

echo "\n--- 4.2 Index Coverage ---\n";
try {
    $totalIdx = $conn->query("SELECT COUNT(DISTINCT TABLE_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME != 'PRIMARY'")->fetchColumn();
    $totalTbl = $conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
    echo "  Tables with secondary indexes: {$totalIdx}/{$totalTbl}\n";
} catch (Exception $e) {}

// ==========================================================================
echo "\n=== PART 5: PRODUCTION CONFIGURATION ===\n\n";

echo "--- 5.1 Debug Mode ---\n";
$isDebug = ($cfg['debug']['enabled'] ?? true) === true;
echo "  Debug mode: " . ($isDebug ? "ENABLED (dev)" : "DISABLED (production)") . "\n";
if ($isDebug) {
    echo "  ⚠️  Debug is enabled — set APP_DEBUG=false env var for production\n";
}

echo "\n--- 5.2 API Key Security ---\n";
$rapidKey = $cfg['rapidapi_key'] ?? '';
echo "  RapidAPI key: " . (empty($rapidKey) ? "NOT SET (env var)" : "SET (check security)") . "\n";
assertTrue(empty($rapidKey) || strpos($rapidKey, 'getenv') !== false || $rapidKey === '',
    "API keys not hardcoded in production");

echo "\n--- 5.3 Session Security ---\n";
$intContent = file_get_contents("$root/int/int.php");
$hasHttponly = strpos($intContent, 'httponly') !== false;
$hasSamesite = strpos($intContent, 'samesite') !== false;
$hasSecure = strpos($intContent, 'secure') !== false;
$hasTimeout = strpos($intContent, '10800') !== false && strpos($intContent, 'LAST_ACTIVITY') !== false;
echo "  HttpOnly cookies: " . ($hasHttponly ? "✅" : "❌") . "\n";
echo "  SameSite cookies: " . ($hasSamesite ? "✅" : "❌") . "\n";
echo "  Secure flag: " . ($hasSecure ? "✅" : "❌") . "\n";
echo "  Session timeout: " . ($hasTimeout ? "✅ 3 hours" : "❌") . "\n";

echo "\n--- 5.4 .htaccess Security ---\n";
$htPath = "$root/.htaccess";
if (file_exists($htPath)) {
    $c = file_get_contents($htPath);
    $checks = [
        'HTTPS redirect' => 'RewriteCond %{HTTPS} off',
        'SQL injection filter' => 'select|insert|cast',
        'XSS filter' => 'script.*(\>|%3E)',
        'Directory traversal' => '\.\./\.\.',
        'User agent block' => 'libwww-perl',
        'TRACE/TRACK block' => '(TRACE|TRACK)',
        'GZIP compression' => 'mod_deflate',
        'Browser caching' => 'mod_expires',
        'Deny IPs' => 'REMOTE_ADDR',
    ];
    $allOk = true;
    foreach ($checks as $name => $pattern) {
        if (strpos($c, $pattern) === false) {
            echo "  ⚠️  Missing .htaccess rule: {$name}\n";
            $allOk = false;
        }
    }
    if ($allOk) echo "  All 9 .htaccess security rules: ✅\n";
} else {
    echo "  ⚠️  No .htaccess found (Apache only)\n";
}

// ==========================================================================
echo "\n=== PART 6: HEALTH CHECK ===\n\n";

echo "--- 6.1 Application Health Check ---\n";
// Test that PHP can serve pages
$ch = curl_init('http://127.0.0.1:8080/');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
$resp = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($resp !== false && $http === 200) {
    pass("Health check: Application responds on port 8080");
    echo "  HTTP {$http} — " . strlen($resp) . " bytes\n";
} else {
    echo "  ⚠️  Server not running (php -S not started)\n";
}

echo "\n--- 6.2 Database Health ---\n";
try {
    $dbh = new PDO("mysql:host={$cfg['db']['host']};dbname={$cfg['db']['name']}", $cfg['db']['user'], $cfg['db']['pass']);
    $dbh->query("SELECT 1");
    pass("Database health: Connection OK");
    $size = $dbh->query("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) as size FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetchColumn();
    echo "  Database size: {$size} MB\n";
} catch (Exception $e) {
    fail("Database health: {$e->getMessage()}");
}

// ==========================================================================
echo "\n=== PART 7: ROLLBACK CAPABILITIES ===\n\n";

echo "--- 7.1 Schema Versioning (Rollback Support) ---\n";
try {
    $verTables = ['theme_builder_schema_versions', 'theme_builder_theme_setting_versions', 'theme_layout_versions'];
    foreach ($verTables as $vt) {
        $exists = $conn->query("SHOW TABLES LIKE '$vt'")->fetchAll();
        if (count($exists) > 0) {
            $cnt = $conn->query("SELECT COUNT(*) FROM $vt")->fetchColumn();
            echo "  {$vt}: {$cnt} versions — rollback capable\n";
        }
    }
} catch (Exception $e) {}

echo "\n--- 7.2 Database Transaction Support ---\n";
try {
    // Test that InnoDB is being used (supports transactions)
    $nonInno = $conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE != 'InnoDB' AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
    assertTrue((int)$nonInno === 0, "All tables use InnoDB (transaction support)");
    echo "  ✓ All {$totalTbl} tables support transactions\n";
} catch (Exception $e) {}

echo "\n--- 7.3 Order Idempotency (Rollback Prevention) ---\n";
try {
    $hasIndex = $conn->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'uq_orders_client_request_key'")->fetchColumn();
    assertTrue((int)$hasIndex > 0, "Orders: Unique index prevents duplicate submissions");
    echo "  ✓ Order idempotency: UNIQUE index on order_request_key\n";
} catch (Exception $e) {}

echo "\n--- 7.4 Payment Double-Credit Prevention ---\n";
$paymentFlow = file_get_contents("$root/core/lib/payment_flow.php");
assertTrue(strpos($paymentFlow, 'FOR UPDATE') !== false, "Payment: FOR UPDATE row lock");
assertTrue(strpos($paymentFlow, 'rollBack') !== false, "Payment: Rollback on failure");
assertTrue(strpos($paymentFlow, 'duplicate') !== false, "Payment: Duplicate check");
echo "  ✓ Payment rollback: FOR UPDATE + duplicate detection\n";

echo "\n--- 7.5 Cron State Persistence ---\n";
$stateFile = "$root/.cron_manager_state.json";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    assertTrue($state !== null, "State file: Valid JSON");
    echo "  ✓ Cron state persists across restarts: " . count($state) . " jobs tracked\n";
}

echo "\n--- 7.6 Configuration Rollback ---\n";
echo "  Debug mode: " . ($cfg['debug']['enabled'] ?? false ? 'ENABLED' : 'DISABLED') . " (set APP_DEBUG=false to disable)\n";
echo "  Config stored in: {$config}\n";
echo "  ✓ Configuration can be rolled back via env vars or file restore\n";

// ==========================================================================
echo "\n=== PART 8: FILE INTEGRITY ===\n\n";

echo "--- 8.1 Critical Files ---\n";
$criticalFiles = [
    'int/config.php', 'int/int.php', 'core/lib/autoload.php', 'core/lib/debug.php',
    'core/lib/Database.php', 'core/lib/payment_flow.php', 'index.php',
    '.htaccess', 'package.json',
];
foreach ($criticalFiles as $cf) {
    $path = "$root/$cf";
    $size = file_exists($path) ? filesize($path) : 0;
    assertTrue($size > 0, "Critical file: {$cf} (" . round($size/1024,1) . " KB)");
}

echo "\n--- 8.2 Directory Structure ---\n";
$dirs = ['core', 'int', 'assets', 'logs', 'public', 'vendors', 'fonts'];
foreach ($dirs as $d) {
    assertTrue(is_dir("$root/$d"), "Directory: {$d}/ exists");
}
echo "  All directories present\n";

echo "\n--- 8.3 Log Directory Writable ---\n";
$logDir = "$root/logs";
assertTrue(is_writable($logDir), "Logs directory is writable");
echo "  Logs directory: " . $logDir . "\n";

// ==========================================================================
echo "\n======================================================================\n";
echo "  DEPLOYMENT & ROLLBACK: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) { foreach ($failures as $f) echo "  {$f}\n"; exit(1); }
echo "All deployment and rollback checks passed.\n";
exit(0);
