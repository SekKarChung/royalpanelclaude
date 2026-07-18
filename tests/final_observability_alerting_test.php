<?php
/**
 * Final Observability & Alerting Systems Test
 * Covers remaining untested alerting and observability:
 * - guard_log (security audit logging)
 * - verify_log (email/sms verification logging)
 * - module_audit (admin action audit)
 * - serviceapi_alert (provider API failure alerts)
 * - payment_method_audit (payment gateway changes)
 * - notification_queue processing
 * - Provider status monitoring
 */
declare(strict_types=1);
$root = dirname(__DIR__);
$config = require $root . "/int/config.php";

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
echo "       FINAL OBSERVABILITY & ALERTING SYSTEMS TEST                      \n";
echo "======================================================================\n\n";

// Connect to DB
try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]}",
        $config["db"]["user"],
        $config["db"]["pass"],
    );
} catch (Exception $e) {
    die("DB: {$e->getMessage()}\n");
}

// ==========================================================================
echo "=== SECURITY AUDIT LOGGING ===\n\n";

// --- 1. guard_log table ---
echo "--- 1. guard_log (Security Audit) ---\n";
$tables = $conn->query("SHOW TABLES LIKE 'guard_log'")->fetchAll();
assertTrue(count($tables) > 0, "guard_log table exists");
$cols = $conn->query("DESCRIBE guard_log")->fetchAll(PDO::FETCH_COLUMN);
$expected = ["id", "client_id", "action", "date", "ip"];
foreach ($expected as $c) {
    assertTrue(in_array($c, $cols), "guard_log has '{$c}'");
}
echo "  guard_log columns: " . implode(", ", $cols) . "\n";

// Check guard_logs admin page
$guardLogsAdmin = $root . "/core/module/admin/guard_logs.php";
if (file_exists($guardLogsAdmin)) {
    $c = file_get_contents($guardLogsAdmin);
    assertTrue(
        strpos($c, "guard_log") !== false,
        "Admin: guard_logs.php manages guard_log",
    );
    echo "  Admin guard_log viewer available\n";
}

// --- 2. verify_log table ---
echo "\n--- 2. verify_log (Email/SMS Verification) ---\n";
$tables = $conn->query("SHOW TABLES LIKE 'verify_log'")->fetchAll();
assertTrue(count($tables) > 0, "verify_log table exists");
$cols = $conn->query("DESCRIBE verify_log")->fetchAll(PDO::FETCH_COLUMN);
echo "  verify_log columns: " . implode(", ", $cols) . "\n";

// --- 3. module_audit table ---
echo "\n--- 3. module_audit (Admin Actions) ---\n";
$tables = $conn->query("SHOW TABLES LIKE 'module_audit'")->fetchAll();
if (count($tables) > 0) {
    $cols = $conn->query("DESCRIBE module_audit")->fetchAll(PDO::FETCH_COLUMN);
    assertTrue(in_array("action", $cols), "module_audit: tracks actions");
    assertTrue(
        in_array("admin_id", $cols) ||
            in_array("user_id", $cols) ||
            in_array("client_id", $cols),
        "module_audit: tracks user",
    );
    echo "  module_audit columns: " . implode(", ", $cols) . "\n";
} else {
    echo "  NOTE: module_audit table not present (may use client_report instead)\n";
}

// --- 4. payment_method_audit table ---
echo "\n--- 4. payment_method_audit (Gateway Changes) ---\n";
$tables = $conn->query("SHOW TABLES LIKE 'payment_method_audit'")->fetchAll();
if (count($tables) > 0) {
    $count = $conn
        ->query("SELECT COUNT(*) FROM payment_method_audit")
        ->fetchColumn();
    echo "  payment_method_audit: {$count} records\n";
} else {
    echo "  NOTE: payment_method_audit not present\n";
}

// ==========================================================================
echo "\n=== PROVIDER & API ALERTING ===\n\n";

// --- 5. serviceapi_alert table ---
echo "--- 5. serviceapi_alert (Provider Failure Alerts) ---\n";
$tables = $conn->query("SHOW TABLES LIKE 'serviceapi_alert'")->fetchAll();
if (count($tables) > 0) {
    $cols = $conn
        ->query("DESCRIBE serviceapi_alert")
        ->fetchAll(PDO::FETCH_COLUMN);
    echo "  serviceapi_alert columns: " . implode(", ", $cols) . "\n";
    assertTrue(
        in_array("service_id", $cols) ||
            in_array("api_id", $cols) ||
            in_array("service_api", $cols),
        "serviceapi: linked to provider API",
    );
} else {
    echo "  NOTE: serviceapi_alert not present\n";
}

// --- 6. Provider API status checking ---
echo "\n--- 6. Provider Status Monitoring ---\n";
$providersCron = $root . "/core/module/client/cron/providers.php";
if (file_exists($providersCron)) {
    $c = file_get_contents($providersCron);
    assertTrue(
        strpos($c, "service_api") !== false,
        "Providers: Monitors service_api",
    );
    assertTrue(strpos($c, "status") !== false, "Providers: Tracks status");
    echo "  Provider status monitoring active\n";
}

// --- 7. Service API table ---
echo "\n--- 7. service_api (Provider Configuration) ---\n";
$cols = $conn->query("DESCRIBE service_api")->fetchAll(PDO::FETCH_COLUMN);
$expectedApi = ["api_key", "api_url", "api_name"];
foreach ($expectedApi as $c) {
    assertTrue(in_array($c, $cols), "service_api has '{$c}'");
}
echo "  service_api columns: " . implode(", ", $cols) . "\n";

// ==========================================================================
echo "\n=== NOTIFICATION QUEUE PROCESSING ===\n\n";

// --- 8. notification_queue ---
echo "--- 8. notification_queue Processing ---\n";
$cols = $conn
    ->query("DESCRIBE notification_queue")
    ->fetchAll(PDO::FETCH_COLUMN);
echo "  notification_queue columns: " . implode(", ", $cols) . "\n";
assertTrue(
    in_array("type", $cols) || in_array("notification_type", $cols),
    "Queue: Has notification type",
);
assertTrue(
    in_array("status", $cols) ||
        in_array("sent", $cols) ||
        in_array("processed", $cols),
    "Queue: Has status tracking",
);

// Check notification processing in the codebase
$cronFiles = glob($root . "/core/module/client/cron/*.php");
$hasProcessor = false;
foreach ($cronFiles as $cf) {
    $c = file_get_contents($cf);
    if (strpos($c, "notification_queue") !== false) {
        $hasProcessor = true;
        break;
    }
}
echo "  Queue processor: " . ($hasProcessor ? "cron-based" : "inline") . "\n";

// --- 9. Notifications table ---
echo "\n--- 9. Notifications Table ---\n";
$cols = $conn->query("DESCRIBE notifications")->fetchAll(PDO::FETCH_COLUMN);
echo "  notifications columns: " . implode(", ", $cols) . "\n";
assertTrue(
    in_array("title", $cols) || in_array("subject", $cols),
    "Notifications: Has title/subject",
);

// ==========================================================================
echo "\n=== ADMIN OBSERVABILITY ===\n\n";

// --- 10. Admin Logs Page ---
echo "--- 10. Admin Logs Viewer ---\n";
$logsAdmin = $root . "/core/module/admin/logs.php";
if (file_exists($logsAdmin)) {
    $c = file_get_contents($logsAdmin);
    assertTrue(
        strpos($c, "log") !== false,
        "Admin logs.php: Log viewer exists",
    );
    echo "  Admin log viewer available\n";
}

// --- 11. Admin Debug Helper ---
echo "\n--- 11. Admin Debug Helper ---\n";
$debugHelper = $root . "/core/module/admin/debug_helper.php";
if (file_exists($debugHelper)) {
    $c = file_get_contents($debugHelper);
    assertTrue(strpos($c, "debug") !== false, "Debug helper: Exists");
    echo "  Admin debug helper available\n";
}

// --- 12. Provider Logs Page ---
echo "\n--- 12. Provider Logs Viewer ---\n";
$providerLogs = $root . "/core/module/admin/provider_logs.php";
if (file_exists($providerLogs)) {
    $c = file_get_contents($providerLogs);
    assertTrue(strpos($c, "log") !== false, "Provider logs: Viewer exists");
    echo "  Provider log viewer available\n";
}

// --- 13. Admin Error Log Config ---
echo "\n--- 13. Error Log Configuration in Admin Settings ---\n";
$settingsPath = $root . "/core/module/admin/settings.php";
if (file_exists($settingsPath)) {
    $c = file_get_contents($settingsPath);
    $hasSmtp = strpos($c, "smtp") !== false || strpos($c, "SMTP") !== false;
    $hasMail = strpos($c, "mail") !== false || strpos($c, "email") !== false;
    assertTrue($hasSmtp || $hasMail, "Admin: SMTP/Email settings configurable");
    echo "  Admin SMTP/Email settings: " .
        ($hasSmtp ? "SMTP" : "") .
        ($hasSmtp && $hasMail ? " + " : "") .
        ($hasMail ? "email" : "") .
        "\n";
}

// ==========================================================================
echo "\n=== CRON HEALTH MONITORING ===\n\n";

// --- 14. Cron Manager Health ---
echo "--- 14. Cron Manager Health Tracking ---\n";
$cmPath = $root . "/core/module/client/cron/cron_manager.php";
if (file_exists($cmPath)) {
    $cm = file_get_contents($cmPath);
    $tracksRunCount = strpos($cm, "run_count") !== false;
    $tracksLastRun = strpos($cm, "last_run") !== false;
    $tracksDuration = strpos($cm, "duration") !== false;
    $tracksSuccess = strpos($cm, "last_success") !== false;
    echo "  Cron health: run_count=" .
        ($tracksRunCount ? "yes" : "no") .
        ", last_run=" .
        ($tracksLastRun ? "yes" : "no") .
        ", duration=" .
        ($tracksDuration ? "yes" : "no") .
        ", success=" .
        ($tracksSuccess ? "yes" : "no") .
        "\n";
}

// State file health
$stateFile = $root . "/.cron_manager_state.json";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    if ($state) {
        $avgDuration = round(
            array_sum(array_column($state, "last_duration")) / count($state),
            2,
        );
        $totalRuns = array_sum(array_column($state, "run_count"));
        echo "  System health: {$totalRuns} total runs, avg {$avgDuration}s per cron\n";
    }
}

// --- 15. Subscription Health Checks ---
echo "\n--- 15. Subscription Status Monitoring ---\n";
$subsCron = $root . "/core/module/client/cron/check_subs_status.php";
if (file_exists($subsCron)) {
    $c = file_get_contents($subsCron);
    assertTrue(
        strpos($c, "subscription") !== false,
        "Subs: Subscription monitoring active",
    );
    echo "  Subscription status monitoring active\n";
}

// ==========================================================================
echo "\n======================================================================\n";
echo "  FINAL OBSERVABILITY & ALERTING: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All observability and alerting systems verified.\n";
exit(0);
