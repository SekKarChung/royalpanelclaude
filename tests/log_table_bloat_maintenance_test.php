<?php
/**
 * Log Table Bloat & Maintenance Test Suite
 *
 * SMM panels generate massive amounts of data from API logs, status checks,
 * and transaction tracking. This suite verifies your database is properly
 * indexed, log rotation works, and old data gets pruned to prevent
 * the system from grinding to a halt.
 *
 * Usage:
 *   php tests/log_table_bloat_maintenance_test.php
 *
 * Or include it via run_all_tests.php
 */

echo "
╔══════════════════════════════════════════════════════════════╗
║  Log Table Bloat & Maintenance Test Suite                   ║
╚══════════════════════════════════════════════════════════════╝
";
echo "Date: " . date("Y-m-d H:i:s") . "\n\n";

$passed = 0;
$failed = 0;

if (!function_exists("assert_test")) {
    function assert_test(
        string $name,
        bool $condition,
        string $detail = "",
    ): void {
        global $passed, $failed;
        if ($condition) {
            echo "  [PASS] $name\n";
            $passed++;
        } else {
            echo "  [FAIL] $name\n";
            if ($detail) {
                echo "         $detail\n";
            }
            $failed++;
        }
    }
}

// ============================================================================
// PART 1: Database Index Verification
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PART 1: Database Index Verification\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// 1A: Check that the Logger class has proper log file rotation
echo "--- 1A: Logger rotation mechanism (code review) ---\n";

$debugCode = file_get_contents(__DIR__ . "/../core/lib/debug.php");

assert_test(
    "Logger rotates files at size threshold",
    preg_match("/10\s*\*\s*1024\s*\*\s*1024/", $debugCode) === 1,
    "Rotation threshold is 10MB",
);

assert_test(
    "Logger has rotateFile() method",
    strpos($debugCode, "function rotateFile") !== false,
    "rotateFile method exists",
);

assert_test(
    "Logger keeps up to 5 rotated copies",
    preg_match('/for\s*\(\s*\$i\s*=\s*4\s*;/', $debugCode) === 1,
    "Rotation keeps .1.log through .5.log",
);

assert_test(
    "Logger uses LOCK_EX for safe concurrent writes",
    strpos($debugCode, "LOCK_EX") !== false,
    "File locking prevents corrupted log lines",
);

// 1B: Verify the logger categorizes logs properly (prevents a single massive file)
echo "\n--- 1B: Log categorization (avoids single-file bloat) ---\n";

assert_test(
    "Logger has separate category for API logs",
    preg_match("/'api'\\s*=>\\s*'api\\.log'/", $debugCode) === 1,
    "API logs go to api.log",
);

assert_test(
    "Logger has separate category for DB logs",
    preg_match("/'db'\\s*=>\\s*'db\\.log'/", $debugCode) === 1,
    "DB logs go to db.log",
);

assert_test(
    "Logger has separate category for cron logs",
    preg_match("/'cron'\\s*=>\\s*'cron\\.log'/", $debugCode) === 1,
    "Cron logs go to cron.log",
);

assert_test(
    "Logger has separate category for error logs",
    preg_match("/'error'\\s*=>\\s*'errors\\.log'/", $debugCode) === 1,
    "Errors go to errors.log",
);

assert_test(
    "Logger has separate category for AJAX logs",
    preg_match("/'ajax'\\s*=>\\s*'ajax\\.log'/", $debugCode) === 1,
    "AJAX logs go to ajax.log",
);

// 1C: Verify api_logger.php truncates large payloads
echo "\n--- 1C: API payload truncation (prevents log bloat) ---\n";

$apiLoggerCode = file_get_contents(__DIR__ . "/../core/lib/api_logger.php");

assert_test(
    "API logger truncates request payloads > 2048 chars",
    strpos($apiLoggerCode, "2048") !== false,
    "Request payloads capped at 2KB",
);

assert_test(
    "API logger truncates response payloads > 4096 chars",
    strpos($apiLoggerCode, "4096") !== false,
    "Response payloads capped at 4KB",
);

assert_test(
    "API logger truncation adds '[truncated]' marker",
    strpos($apiLoggerCode, "truncated") !== false,
    "Truncation is visible in logs",
);

assert_test(
    "API logger masks sensitive data in context",
    strpos($debugCode, "maskSensitive") !== false,
    "Sensitive data masked before logging",
);

// 1D: Check the orders and client_report tables for query patterns
//     that will need indexes at scale
echo "\n--- 1D: Query pattern analysis (identifies missing indexes) ---\n";

$adminLogs = file_get_contents(__DIR__ . "/../core/module/admin/logs.php");
$guardLogs = file_get_contents(
    __DIR__ . "/../core/module/admin/guard_logs.php",
);
$adminOrders = file_get_contents(__DIR__ . "/../core/module/admin/orders.php");
$reports = file_get_contents(__DIR__ . "/../core/module/admin/reports.php");
$subscriptions = file_get_contents(
    __DIR__ . "/../core/module/admin/subscriptions.php",
);

// client_report queries
assert_test(
    "admin/logs.php queries by client_id on client_report",
    strpos($adminLogs, "client_report.client_id") !== false,
    "Uses client_report.client_id in JOIN/WHERE",
);

assert_test(
    "admin/logs.php queries by action on client_report",
    strpos($adminLogs, "client_report.action") !== false,
    "Uses client_report.action in search",
);

assert_test(
    "admin/logs.php orders by client_report.id DESC",
    strpos($adminLogs, "ORDER BY client_report.id DESC") !== false,
    "Recent-first ordering needs index on id",
);

// guard_log queries
assert_test(
    "admin/guard_logs.php queries by client_id on guard_log",
    strpos($guardLogs, "guard_log.client_id") !== false,
    "Uses guard_log.client_id in JOIN",
);

assert_test(
    "admin/guard_logs.php orders by guard_log.id DESC",
    strpos($guardLogs, "ORDER BY guard_log.id DESC") !== false,
    "Recent-first ordering needs index on id",
);

// Orders queries
assert_test(
    "admin/orders.php queries by order_create date range",
    strpos($adminOrders, "order_create") !== false,
    "Orders filtered by creation date",
);

assert_test(
    "admin/orders.php queries by service_id",
    strpos($adminOrders, "service_id") !== false,
    "Orders filtered by service",
);

assert_test(
    "admin/orders.php filters by dripfeed and subscriptions_type",
    strpos($adminOrders, "dripfeed") !== false &&
        strpos($adminOrders, "subscriptions_type") !== false,
    "Composite index needed on (dripfeed, subscriptions_type)",
);

// Reports queries
assert_test(
    "Reports query orders by order_create range with status filter",
    strpos($reports, "order_create") !== false &&
        strpos($reports, "order_status") !== false,
    "Needs index on (order_create, order_status)",
);

assert_test(
    "Reports query orders by client_id for user-specific stats",
    strpos($reports, "client_id") !== false,
    "Needs index on client_id for user reports",
);

// 1E: Check cron query patterns
echo "\n--- 1E: Cron query pattern analysis ---\n";

$apiOrders = file_get_contents(
    __DIR__ . "/../core/module/client/cron/api_orders.php",
);
$checkSubs = file_get_contents(
    __DIR__ . "/../core/module/client/cron/check_subs_status.php",
);
$siteOrders = file_get_contents(
    __DIR__ . "/../core/module/client/cron/site_orders.php",
);

assert_test(
    "api_orders.php queries by order_detail and last_error",
    strpos($apiOrders, "order_detail IN") !== false &&
        strpos($apiOrders, "last_error") !== false,
    "Needs index on (order_detail, last_error, order_status)",
);

assert_test(
    "api_orders.php queries by services.service_api for API routing",
    strpos($apiOrders, "service_api") !== false,
    "Needs index on services.service_api",
);

assert_test(
    "api_orders.php uses claim-then-process pattern (row-level locking)",
    strpos($apiOrders, "order_detail='cronprocessing'") !== false,
    "Atomic UPDATE claim prevents double-processing",
);

// Existing migration evidence
echo "\n--- 1F: Existing migration coverage ---\n";

$subIndexMigration = file_get_contents(
    __DIR__ .
        "/../core/module/admin/migrations/add_subscription_logs_indexes.php",
);

assert_test(
    "subscription_logs has index on (subscription_id, post_type)",
    strpos($subIndexMigration, "subscription_id") !== false &&
        strpos($subIndexMigration, "post_type") !== false,
    "Composite index exists for subscription log lookups",
);

assert_test(
    "subscription_logs has index on (subscription_id, post_url)",
    preg_match("/`?subscription_id`?,\\s*`?post_url`?/", $subIndexMigration) ===
        1,
    "Composite index exists for URL-based lookups",
);

$paymentMethodsMigration = file_get_contents(
    __DIR__ . "/../core/module/admin/migrations/payment_methods_fix_001.php",
);

assert_test(
    "Payment methods have index on method_visible",
    strpos($paymentMethodsMigration, "idx_method_visible") !== false,
    "Index exists for filtering visible methods",
);

assert_test(
    "Payment methods have index on method_type",
    strpos($paymentMethodsMigration, "idx_method_type") !== false,
    "Index exists for filtering by method type",
);

// ============================================================================
// PART 2: Log Rotation & Pruning Verification
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PART 2: Log Rotation & Pruning Verification\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 2A: Existing log file audit ---\n";

// Check current log directory
$logDir = __DIR__ . "/../logs";
$logFiles = glob($logDir . "/*.log*");
$totalLogSize = 0;
$logSizes = [];

foreach ($logFiles as $lf) {
    $size = filesize($lf);
    $totalLogSize += $size;
    $basename = basename($lf);
    $logSizes[$basename] = $size;
    $sizeFormatted =
        $size > 1048576
            ? round($size / 1048576, 2) . " MB"
            : ($size > 1024
                ? round($size / 1024, 1) . " KB"
                : $size . " B");
    echo "    {$basename}: {$sizeFormatted}\n";
}

echo "\n    Total log storage: " . round($totalLogSize / 1048576, 2) . " MB\n";

// A fresh installation has no history. Exercise the real writer on a private
// fixture instead of requiring the deployment to have accumulated 10 MB.
require_once __DIR__ . '/../core/lib/debug.php';
$rotationDir = sys_get_temp_dir() . '/rp_rotation_' . bin2hex(random_bytes(8));
if (!mkdir($rotationDir, 0700)) throw new RuntimeException('Cannot create log fixture');
$directory = new ReflectionProperty(Logger::class, 'logDir');
$originalDir = $directory->getValue();
try {
    $directory->setValue(null, $rotationDir);
    $fixture = $rotationDir . '/app.log';
    $handle = fopen($fixture, 'xb');
    if (!$handle || !ftruncate($handle, 10 * 1024 * 1024 + 1)) throw new RuntimeException('Cannot seed oversized log');
    fclose($handle);
    file_put_contents($fixture . '.1.log', 'older');
    (new ReflectionMethod(Logger::class, 'writeLog'))->invoke(null, 'app', 'next');
    clearstatcache();
    assert_test(
        "Active log rotates before the next write and retains earlier history",
        file_get_contents($fixture) === 'next'
            && filesize($fixture . '.1.log') === 10 * 1024 * 1024 + 1
            && file_get_contents($fixture . '.2.log') === 'older',
        "New and rotated log files contain the expected data",
    );
} finally {
    $directory->setValue(null, $originalDir);
    foreach (glob($rotationDir . '/app.log*') as $file) unlink($file);
    rmdir($rotationDir);
}

assert_test(
    "No single log file exceeds 50MB (danger zone)",
    max(array_merge([0], array_map("filesize", $logFiles))) < 50 * 1048576,
    "All log files are below 50MB threshold",
);

echo "\n--- 2B: API response payload pruning assessment ---\n";

// The api_logger truncates payloads, but we also need a strategy
// to archive/delete old log files
assert_test(
    "Logger::getLogFileSizes() provides monitoring data",
    strpos($debugCode, "function getLogFileSizes") !== false,
    "Can monitor log size from dashboard",
);

assert_test(
    "Logger::getRecentLogs() reads from end of file (efficient at scale)",
    strpos($debugCode, "position = filesize") !== false,
    "Efficient tail-reading prevents full file scans",
);

echo "\n--- 2C: Log pruning schedule verification ---\n";

// Check if there's any existing cron for log pruning
$cronManager = file_get_contents(
    __DIR__ . "/../core/module/client/cron/cron_manager.php",
);

assert_test(
    "Cron manager exists for scheduled tasks",
    strpos($cronManager, "CRON_JOBS") !== false,
    "Unified cron manager is the right place to add log pruning",
);

// Check for any existing log pruning mechanism
$allCronFiles = glob(__DIR__ . "/../core/module/client/cron/*.php");
$hasLogPruner = false;
foreach ($allCronFiles as $cf) {
    $content = file_get_contents($cf);
    if (
        preg_match(
            "/(log.*prune|log.*rotate|log.*archive|log.*clean|purge.*log)/i",
            $content,
        )
    ) {
        $hasLogPruner = true;
        break;
    }
}

assert_test(
    "Dedicated log pruning cron job exists (recommended: 'log_prune.php')",
    $hasLogPruner,
    "If this fails, add a log_prune.php cron job - see the log_rotation.php utility",
);

// ============================================================================
// PART 3: Query Performance at Scale (Code Review)
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PART 3: Query Performance at Scale (100K+ rows)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 3A: Admin dashboard queries ---\n";

// Read admin manager page
$managerPage = file_get_contents(__DIR__ . "/../core/module/admin/manager.php");

assert_test(
    "Manager page queries orders by MONTH and YEAR (needs index on order_create)",
    strpos($managerPage, "YEAR(order_create)") !== false,
    "Add index on orders.order_create for dashboard aggregation queries",
);

assert_test(
    "Manager page queries client_report by MONTH and YEAR",
    strpos($managerPage, "YEAR(report_date)") !== false,
    "Add index on client_report.report_date for aggregation queries",
);

echo "\n--- 3B: Provider log queries ---\n";

$providerLogs = file_get_contents(
    __DIR__ . "/../core/module/admin/provider_logs.php",
);

assert_test(
    "Provider logs query orders by id DESC without WHERE (ORDER BY id DESC on large table)",
    strpos($providerLogs, "ORDER BY id DESC") !== false,
    "serviceapi_alert table needs index on id for efficient DESC ordering (PK already serves this)",
);

echo "\n--- 3C: Subscription log queries ---\n";

// Check subscription admin page for query patterns
assert_test(
    "Subscriptions query by client_id on orders table",
    strpos($subscriptions, "orders.client_id") !== false,
    "Add index on orders.client_id for subscription lookups",
);

assert_test(
    "Subscriptions query by subscriptions_type and dripfeed",
    strpos($subscriptions, "subscriptions_type") !== false &&
        strpos($subscriptions, "dripfeed") !== false,
    "Composite index on (subscriptions_type, dripfeed) needed",
);

// ============================================================================
// SUMMARY
// ============================================================================
echo "\n══════════════════════════════════════════════════════════\n";
echo "  RESULTS: $passed passed, $failed failed\n";
echo "══════════════════════════════════════════════════════════\n\n";

if ($failed > 0) {
    echo "  ⚠ Some checks failed. Review the FAIL lines above.\n";
    echo "  ⚠ Run: php core/module/admin/migrations/run_log_index_migration.php\n";
    echo "  ⚠ Deploy the log rotation utility: core/lib/log_rotation.php\n";
    echo "  ⚠ Add 'log_prune.php' as a cron job in cron_manager.php\n";
} else {
    echo "  ✓ All log table bloat and maintenance checks passed.\n";
}

echo "\n";

return $failed;
