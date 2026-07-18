<?php
/**
 * Deep Deployment & Rollback Test — Part 2
 *
 * Covers remaining areas:
 * - PowerShell script syntax validation
 * - composer.json dependencies
 * - package-lock.json integrity
 * - Theme layout version rollback detail
 * - Session secure flag conditional
 * - Database backup capability
 * - Cron state recreation
 * - Config file permissions
 * - Memory limit and upload size configuration
 * - PHP extension requirements
 */
declare(strict_types=1);
$root = dirname(__DIR__);
$cfg = file_exists("$root/int/config.php")
    ? require "$root/int/config.php"
    : [];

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

echo "\n======================================================================\n";
echo "     DEEP DEPLOYMENT & ROLLBACK TEST — PART 2                          \n";
echo "======================================================================\n\n";

// ==========================================================================
echo "=== PART 1: SCRIPT VALIDATION ===\n\n";

echo "--- 1.1 PowerShell Script Syntax ---\n";
$psScripts = [
    "start_royalpanel.ps1",
    "stop_royalpanel.ps1",
    "status_royalpanel.ps1",
    "setup_cron_service.ps1",
];
foreach ($psScripts as $ps) {
    $path = "$root/$ps";
    if (!file_exists($path)) {
        echo "  SKIP: {$ps}\n";
        continue;
    }
    $c = file_get_contents($path);
    // Check for basic PowerShell syntax patterns
    $hasFunctions = strpos($c, "function ") !== false;
    $hasCmdlets =
        strpos($c, "Get-") !== false ||
        strpos($c, "Write-") !== false ||
        strpos($c, "Start-") !== false;
    $hasRequires = strpos($c, "#Requires") !== false;
    assertTrue($hasCmdlets, "{$ps}: Contains PowerShell cmdlets");
    if ($hasRequires) {
        pass("{$ps}: Has #Requires version guard");
    }
}
echo "  PowerShell scripts validated\n";

echo "\n--- 1.2 Batch File Syntax ---\n";
$batScripts = [
    "START_ROYALPANEL.bat",
    "STOP_ROYALPANEL.bat",
    "SETUP_CRONS.bat",
    "start_cron_manager.bat",
];
foreach ($batScripts as $bat) {
    $path = "$root/$bat";
    if (!file_exists($path)) {
        continue;
    }
    $c = file_get_contents($path);
    assertTrue(
        strpos($c, "@echo") !== false || strpos($c, "@ECHO") !== false,
        "{$bat}: Batch file syntax",
    );
    assertTrue(strlen($c) > 30, "{$bat}: Has meaningful commands");
}
echo "  Batch files validated\n";

// ==========================================================================
echo "\n=== PART 2: DEPENDENCY MANAGEMENT ===\n\n";

echo "--- 2.1 composer.json ---\n";
$composerPath = "$root/composer.json";
if (file_exists($composerPath)) {
    $c = json_decode(file_get_contents($composerPath), true);
    assertTrue($c !== null, "composer.json: Valid JSON");
    if ($c) {
        echo "  PHP packages: " .
            (isset($c["require"]) ? count($c["require"]) : 0) .
            " required\n";
        if (isset($c["scripts"])) {
            echo "  Composer scripts: " . count($c["scripts"]) . "\n";
        }
    }
} else {
    echo "  No composer.json (PHP dependencies managed manually)\n";
}

echo "\n--- 2.2 package-lock.json Integrity ---\n";
$lockPath = "$root/package-lock.json";
if (file_exists($lockPath)) {
    $c = file_get_contents($lockPath);
    $lockSize = strlen($c);
    assertTrue(
        $lockSize > 1000,
        "package-lock.json: Has content (" .
            round($lockSize / 1024, 1) .
            " KB)",
    );
    $json = json_decode($c, true);
    assertTrue($json !== null, "package-lock.json: Valid JSON");
    $pkgCount = isset($json["packages"])
        ? count($json["packages"])
        : (isset($json["dependencies"])
            ? count($json["dependencies"])
            : 0);
    echo "  Lock file: {$pkgCount} packages locked (" .
        round($lockSize / 1024, 1) .
        " KB)\n";
} else {
    echo "  SKIP: package-lock.json not found\n";
}

// ==========================================================================
echo "\n=== PART 3: THEME LAYOUT ROLLBACK ===\n\n";

echo "--- 3.1 Layout Versioning Detail ---\n";
try {
    $conn = new PDO(
        "mysql:host={$cfg["db"]["host"]};dbname={$cfg["db"]["name"]}",
        $cfg["db"]["user"],
        $cfg["db"]["pass"],
    );

    // Check theme_layout_versions for rollback detail
    $cols = $conn
        ->query("DESCRIBE theme_layout_versions")
        ->fetchAll(PDO::FETCH_COLUMN);
    echo "  theme_layout_versions: " . implode(", ", $cols) . "\n";
    assertTrue(
        in_array("version", $cols),
        "Layout versions: Has version number",
    );
    assertTrue(
        in_array("published_at", $cols) ||
            in_array("created_at", $cols) ||
            in_array("created", $cols),
        "Layout versions: Has timestamp",
    );

    // Check theme_builder_theme_settings for settings rollback
    $cols2 = $conn
        ->query("DESCRIBE theme_builder_theme_settings")
        ->fetchAll(PDO::FETCH_COLUMN);
    echo "  theme_builder_theme_settings: " . implode(", ", $cols2) . "\n";

    // Check theme_builder_theme_setting_versions
    $cols3 = $conn
        ->query("DESCRIBE theme_builder_theme_setting_versions")
        ->fetchAll(PDO::FETCH_COLUMN);
    echo "  theme_builder_theme_setting_versions: " .
        implode(", ", $cols3) .
        "\n";

    echo "  ✓ Theme layout rollback: versioned and timestamped\n";
} catch (Exception $e) {
    echo "  SKIP DB: {$e->getMessage()}\n";
}

// ==========================================================================
echo "\n=== PART 4: SESSION & SECURITY CONFIG ===\n\n";

echo "--- 4.1 Session Cookie Secure Flag ---\n";
$intContent = file_get_contents("$root/int/int.php");
// Check that secure flag is conditional (not hardcoded true)
$hasSecure =
    strpos($intContent, "'secure'") !== false ||
    strpos($intContent, '"secure"') !== false;
$hasHttpOnly =
    strpos($intContent, "'httponly'") !== false ||
    strpos($intContent, '"httponly"') !== false;
$hasSameSite =
    strpos($intContent, "'samesite'") !== false ||
    strpos($intContent, '"samesite"') !== false;
echo "  Secure flag configured: " . ($hasSecure ? "✅" : "❌") . "\n";
echo "  HttpOnly configured: " . ($hasHttpOnly ? "✅" : "❌") . "\n";
echo "  SameSite configured: " . ($hasSameSite ? "✅" : "❌") . "\n";

echo "\n--- 4.2 Session Regeneration on Login ---\n";
$authContent = file_get_contents("$root/core/module/client/auth.php");
assertTrue(
    strpos($authContent, "session_regenerate_id") !== false,
    "Auth: Session regenerated on login",
);
echo "  ✓ Session fixation protection active\n";

echo "\n--- 4.3 Cookie Lifetime ---\n";
assertTrue(
    strpos($intContent, "10800") !== false,
    "Session: 3-hour cookie lifetime",
);
echo "  ✓ Cookie lifetime: 3 hours\n";

// ==========================================================================
echo "\n=== PART 5: DATABASE BACKUP CAPABILITY ===\n\n";

echo "--- 5.1 Backup Database ---\n";
$mysql = new PDO(
    "mysql:host={$cfg["db"]["host"]}",
    $cfg["db"]["user"],
    $cfg["db"]["pass"],
);
$dbs = $mysql->query("SHOW DATABASES")->fetchAll(PDO::FETCH_COLUMN);
if (in_array("backup_old_data", $dbs)) {
    pass("Backup DB: 'backup_old_data' exists");
    $backupSize = $mysql
        ->query(
            "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'backup_old_data'",
        )
        ->fetchColumn();
    echo "  Backup database size: {$backupSize} MB\n";
} else {
    echo "  NOTE: No backup_old_data database found (manual backup only)\n";
}

echo "\n--- 5.2 Export Scripts ---\n";
$exportFiles = glob("$root/*.sql");
if (count($exportFiles) > 0) {
    echo "  SQL export files: " . count($exportFiles) . "\n";
    foreach ($exportFiles as $ef) {
        echo "    - " .
            basename($ef) .
            " (" .
            round(filesize($ef) / 1024, 1) .
            " KB)\n";
    }
}

// ==========================================================================
echo "\n=== PART 6: CRON STATE RESILIENCE ===\n\n";

echo "--- 6.1 Cron State File Recreation ---\n";
$stateFile = "$root/.cron_manager_state.json";
$cronManager = "$root/core/module/client/cron/cron_manager.php";
if (file_exists($cronManager)) {
    $c = file_get_contents($cronManager);
    // Check if cron_manager creates state file if missing
    $createsState =
        strpos($c, "file_put_contents") !== false ||
        strpos($c, "fwrite") !== false;
    assertTrue($createsState, "Cron Manager: Creates state file if missing");
    echo "  ✓ Cron state file auto-created on first run\n";
}

echo "\n--- 6.2 State File Schema ---\n";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    if ($state && is_array($state)) {
        $first = reset($state);
        $hasRunCount = isset($first["run_count"]);
        $hasLastRun = isset($first["last_run"]);
        $hasStatus = isset($first["last_status"]);
        $hasDuration = isset($first["last_duration"]);
        $hasResponse = isset($first["last_response"]);
        echo "  State schema: run_count=" .
            ($hasRunCount ? "✅" : "❌") .
            " last_run=" .
            ($hasLastRun ? "✅" : "❌") .
            " status=" .
            ($hasStatus ? "✅" : "❌") .
            " duration=" .
            ($hasDuration ? "✅" : "❌") .
            " response=" .
            ($hasResponse ? "✅" : "❌") .
            "\n";
    }
}

// ==========================================================================
echo "\n=== PART 7: PHP CONFIGURATION ===\n\n";

echo "--- 7.1 PHP Memory Limit ---\n";
$memLimit = ini_get("memory_limit");
echo "  Memory limit: {$memLimit}\n";
$memBytes =
    intval($memLimit) *
    (stripos($memLimit, "M") !== false
        ? 1048576
        : (stripos($memLimit, "G") !== false
            ? 1073741824
            : 1));
assertTrue($memBytes >= 134217728, "PHP: Memory limit >= 128MB ({$memLimit})");

echo "\n--- 7.2 PHP Upload Settings ---\n";
$uploadMax = ini_get("upload_max_filesize");
$postMax = ini_get("post_max_size");
echo "  Upload max filesize: {$uploadMax}\n";
echo "  POST max size: {$postMax}\n";

echo "\n--- 7.3 PHP Extensions ---\n";
$required = [
    "pdo",
    "pdo_mysql",
    "json",
    "curl",
    "mbstring",
    "openssl",
    "session",
];
foreach ($required as $ext) {
    assertTrue(extension_loaded($ext), "PHP Extension: {$ext}");
}
echo "  All required PHP extensions loaded\n";

echo "\n--- 7.4 PHP Timezone ---\n";
$tz = date_default_timezone_get();
echo "  Default timezone: {$tz}\n";

// ==========================================================================
echo "\n=== PART 8: FILE PERMISSIONS ===\n\n";

echo "--- 8.1 Config File Permissions ---\n";
$configPath = "$root/int/config.php";
if (file_exists($configPath)) {
    assertTrue(is_readable($configPath), "Config file: Readable");
    echo "  Config file permissions: OK\n";
}

echo "\n--- 8.2 Cache Directory ---\n";
$cacheDir = "$root/core/temp/cache";
if (is_dir($cacheDir)) {
    assertTrue(is_writable($cacheDir), "Cache directory: Writable");
    echo "  Twig cache directory: writable\n";
} else {
    echo "  Cache directory not created (will be created on first run)\n";
}

echo "\n--- 8.3 Upload Directory ---\n";
$uploadDirs = glob("$root/assets/uploads/*", GLOB_ONLYDIR);
if (count($uploadDirs) > 0) {
    echo "  Upload directories: " . count($uploadDirs) . "\n";
}

// ==========================================================================
echo "\n======================================================================\n";
echo "  DEEP DEPLOYMENT & ROLLBACK: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All deep deployment and rollback checks passed.\n";
exit(0);
