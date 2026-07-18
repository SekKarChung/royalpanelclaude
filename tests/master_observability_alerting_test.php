<?php
/**
 * RoyalPanel - Master Observability & Alerting Systems Test
 *
 * Comprehensive end-to-end validation of ALL observability infrastructure
 * and alerting mechanisms across the entire SMM panel.
 *
 * Coverage:
 *   Phase 1 - Logging Infrastructure (Logger class, rotation, retrieval)
 *   Phase 2 - Database Observability (query logging, slow queries, indexes)
 *   Phase 3 - API & Provider Observability (call logging, error tracking)
 *   Phase 4 - Cron Health Monitoring (state, locks, failure detection)
 *   Phase 5 - Alerting Systems (email, SMS, balance, notifications)
 *   Phase 6 - Security Observability (guard_log, audit, CSRF, sessions)
 *   Phase 7 - Client-Side Observability (JS errors, AJAX, popups)
 *   Phase 8 - Log File Integrity & Rotation Validation
 *   Phase 9 - Real-Time Health Score & Recommendations
 *
 * Usage:
 *   php tests/master_observability_alerting_test.php
 *
 * Exit codes:
 *   0 - All checks pass (or non-critical warnings only)
 *   1 - Critical checks failed
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$config = require $root . "/int/config.php";
$startTime = microtime(true);

// ============================================================================
// Test Harness
// ============================================================================
$passed = 0;
$failed = 0;
$warnings = 0;
$failures = [];
$warnMessages = [];

function pass(string $m): void {
    global $passed;
    $passed++;
    echo "  \033[32m✓\033[0m {$m}\n";
}

function warn(string $m): void {
    global $warnings, $warnMessages;
    $warnings++;
    $warnMessages[] = "WARN: {$m}";
    echo "  \033[33m⚠\033[0m {$m}\n";
}

function fail(string $m): void {
    global $failed, $failures;
    $failed++;
    $failures[] = "FAIL: {$m}";
    echo "  \033[31m✗\033[0m {$m}\n";
}

function assertTrue(bool $c, string $m): void {
    $c ? pass($m) : fail($m);
}

function assertWarn(bool $c, string $passMsg, string $warnMsg): void {
    $c ? pass($passMsg) : warn($warnMsg);
}

// ============================================================================
// UTILITY: Connect to DB
// ============================================================================
try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset={$config["db"]["charset"]}",
        $config["db"]["user"],
        $config["db"]["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $dbOk = true;
} catch (Exception $e) {
    echo "  \033[33m⚠ DB unavailable: {$e->getMessage()}\033[0m\n";
    $dbOk = false;
}

echo "\n";
echo "╔══════════════════════════════════════════════════════════════════════╗\n";
echo "║       ROYALPANEL MASTER OBSERVABILITY & ALERTING TEST               ║";
echo "\n╚══════════════════════════════════════════════════════════════════════╝\n";
echo "  Date:    " . date("Y-m-d H:i:s") . "\n";
echo "  PHP:     " . PHP_VERSION . "\n";
echo "  DB:      " . ($dbOk ? "connected" : "unavailable") . "\n";
echo "  Log dir: " . realpath($root . "/logs") . "\n";
echo "  State:   " . (is_file($root . "/.cron_manager_state.json") ? "present" : "missing") . "\n";
echo "\n";

// ============================================================================
// PHASE 1: LOGGING INFRASTRUCTURE
// ============================================================================
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 1: LOGGING INFRASTRUCTURE\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$debugPath = $root . "/core/lib/debug.php";
$debugContent = file_get_contents($debugPath);

echo "--- 1.1 Logger Class Existence ---\n";
assertTrue(file_exists($debugPath), "Logger: debug.php exists");

$loggerMethods = ["log", "debug", "info", "warn", "error", "query", "api", "cron", "ajax", "jsError"];
foreach ($loggerMethods as $m) {
    assertTrue(strpos($debugContent, "function {$m}") !== false, "Logger: Has '{$m}()' method");
}

echo "\n--- 1.2 Log Categories (avoid single-file bloat) ---\n";
$categories = [
    "'app'   => 'app.log'",
    "'error' => 'errors.log'",
    "'db'    => 'db.log'",
    "'api'   => 'api.log'",
    "'cron'  => 'cron.log'",
    "'ajax'  => 'ajax.log'",
    "'js'    => 'js_errors.log'",
];
foreach ($categories as $cat) {
    assertTrue(strpos($debugContent, $cat) !== false, "Category: {$cat}");
}

echo "\n--- 1.3 Log Level Filtering ---\n";
$levels = ['DEBUG', 'INFO', 'WARN', 'ERROR', 'FATAL'];
foreach ($levels as $l) {
    assertTrue(strpos($debugContent, "'{$l}'") !== false || strpos($debugContent, "\"{$l}\"") !== false,
        "Level constant: {$l}");
}
assertTrue(strpos($debugContent, "shouldLog") !== false, "shouldLog() exists");
assertTrue(strpos($debugContent, "levelOrder") !== false, "levelOrder priority array exists");

echo "\n--- 1.4 Log File Rotation ---\n";
assertTrue(strpos($debugContent, "rotateFile") !== false, "rotateFile() method exists");
assertTrue(strpos($debugContent, "LOCK_EX") !== false, "LOCK_EX safe concurrent writes");

// Check rotation keeps 5 files
$rotationLoops = preg_match('/\$i\s*=\s*4\s*;/', $debugContent) === 1 ||
                  preg_match('/\$i\s*=\s*4\s*\)/', $debugContent) === 1;
assertTrue($rotationLoops, "Rotation keeps up to 5 rotated copies");

echo "\n--- 1.5 Sensitive Data Masking ---\n";
assertTrue(strpos($debugContent, "maskSensitive") !== false, "maskSensitive() exists");
$maskingTargets = ['password', 'api_key', 'secret', 'token'];
foreach ($maskingTargets as $t) {
    if (strpos($debugContent, $t) !== false) {
        pass("Masking covers: {$t}");
    }
}

echo "\n--- 1.6 Error/Exception Handling ---\n";
assertTrue(strpos($debugContent, "handleError") !== false, "Error handler registered");
assertTrue(strpos($debugContent, "handleException") !== false, "Exception handler registered");
assertTrue(strpos($debugContent, "handleShutdown") !== false, "Shutdown handler registered");

$intContent = file_get_contents($root . "/int/int.php");
assertTrue(strpos($intContent, "error_reporting") !== false, "error_reporting configured");
assertTrue(strpos($intContent, "log_errors") !== false, "log_errors enabled");
assertTrue(strpos($intContent, "ini_set") !== false, "ini_set for display_errors configured");

echo "\n--- 1.7 Log Retrieval & Monitoring ---\n";
assertTrue(strpos($debugContent, "getRecentLogs") !== false, "getRecentLogs() for log viewing");
assertTrue(strpos($debugContent, "getLogCount") !== false, "getLogCount() for stats");
assertTrue(strpos($debugContent, "getLogFileSizes") !== false, "getLogFileSizes() for disk monitoring");

echo "\n--- 1.8 Log Directory Health ---\n";
$logDir = $root . "/logs";
assertTrue(is_dir($logDir), "Logs directory exists");
assertTrue(is_writable($logDir), "Logs directory is writable");

// ============================================================================
// PHASE 2: DATABASE OBSERVABILITY
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 2: DATABASE OBSERVABILITY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$dbPath = $root . "/core/lib/Database.php";
if (file_exists($dbPath)) {
    $dbContent = file_get_contents($dbPath);
    assertTrue(strpos($dbContent, "Logger::query") !== false, "DB: Queries logged via Logger::query");
    assertTrue(strpos($dbContent, "slow_threshold") !== false, "DB: Slow query threshold configured");
    assertTrue(strpos($dbContent, "getSlowQueries") !== false, "DB: Slow query reporting");
    assertTrue(strpos($dbContent, "getQueryCount") !== false, "DB: Query count tracking");
    assertTrue(strpos($dbContent, "totalQueryTime") !== false, "DB: Total query time tracking");
    assertTrue(strpos($intContent, "LoggedPDO") !== false, "DB: LoggedPDO wrapper in use");
}

echo "\n--- 2.1 DB Tables for Observability ---\n";
if ($dbOk) {
    $obsTables = [
        'client_report' => 'User action audit trail',
        'guard_log' => 'Security audit logging',
        'verify_log' => 'Email/SMS verification log',
        'module_audit' => 'Admin action audit',
        'notification_queue' => 'Notification queue',
        'notifications' => 'Notifications table',
        'notifications_popup' => 'Popup notifications',
        'serviceapi_alert' => 'Provider failure alerts',
        'service_api' => 'Provider API configuration',
        'payment_method_audit' => 'Payment gateway changes',
    ];
    foreach ($obsTables as $table => $purpose) {
        $check = $conn->query("SHOW TABLES LIKE '{$table}'")->fetchAll();
        assertWarn(count($check) > 0, "DB: {$table} exists ({$purpose})", "DB: {$table} missing ({$purpose})");
    }
}

echo "\n--- 2.2 client_report Column Structure ---\n";
if ($dbOk) {
    $colCheck = $conn->query("SHOW TABLES LIKE 'client_report'")->fetchAll();
    if (count($colCheck) > 0) {
        $cols = $conn->query("DESCRIBE client_report")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['client_id', 'action', 'report_ip', 'report_date'] as $c) {
            assertTrue(in_array($c, $cols), "client_report has '{$c}'");
        }
    }
}

echo "\n--- 2.3 User Action Reporting Modules ---\n";
$auditFiles = ['auth.php', 'signup.php', 'payment.php', 'transferfunds.php'];
foreach ($auditFiles as $f) {
    $path = $root . "/core/module/client/" . $f;
    if (file_exists($path)) {
        assertTrue(strpos(file_get_contents($path), "client_report") !== false,
            "Audit: {$f} writes to client_report");
    }
}

// ============================================================================
// PHASE 3: API & PROVIDER OBSERVABILITY
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 3: API & PROVIDER OBSERVABILITY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$apiLoggerPath = $root . "/core/lib/api_logger.php";
if (file_exists($apiLoggerPath)) {
    $apiLoggerContent = file_get_contents($apiLoggerPath);
    assertTrue(strpos($apiLoggerContent, "logApiCall") !== false, "API: logApiCall() function exists");
    assertTrue(strpos($apiLoggerContent, "maskApiKey") !== false, "API: maskApiKey() function exists");
    assertTrue(strpos($apiLoggerContent, "Logger::api") !== false, "API: Uses Logger::api");
    assertTrue(strpos($apiLoggerContent, "apiCurlRequest") !== false, "API: apiCurlRequest() wrapper exists");

    // Payload truncation checks
    assertTrue(strpos($apiLoggerContent, "2048") !== false, "API: Request payloads truncated at 2KB");
    assertTrue(strpos($apiLoggerContent, "4096") !== false, "API: Response payloads truncated at 4KB");
    assertTrue(strpos($apiLoggerContent, "truncated") !== false, "API: Truncation marker added");
    assertTrue(strpos($apiLoggerContent, "Logger::error") !== false, "API: Failed calls logged as errors");
}

echo "\n--- 3.1 Provider Status Monitoring ---\n";
$providersCron = $root . "/core/module/client/cron/providers.php";
if (file_exists($providersCron)) {
    $pc = file_get_contents($providersCron);
    assertTrue(strpos($pc, "service_api") !== false, "Providers: Monitors service_api endpoints");
    assertTrue(strpos($pc, "status") !== false, "Providers: Tracks provider status");
    assertTrue(strpos($pc, "Logger::cron") !== false, "Providers: Logs via Logger::cron");
}

echo "\n--- 3.2 SMM API Class Error Handling ---\n";
$smmapi = $root . "/int/classes/smmapi.php";
if (file_exists($smmapi)) {
    $sc = file_get_contents($smmapi);
    assertTrue(strpos($sc, "curl_errno") !== false, "SMMApi: Logs curl errors");
    assertTrue(strpos($sc, "curl_error") !== false, "SMMApi: Captures curl error messages");
}

echo "\n--- 3.3 serviceapi_alert for Failure Tracking ---\n";
if ($dbOk) {
    $alertCheck = $conn->query("SHOW TABLES LIKE 'serviceapi_alert'")->fetchAll();
    if (count($alertCheck) > 0) {
        $count = $conn->query("SELECT COUNT(*) FROM serviceapi_alert")->fetchColumn();
        echo "  serviceapi_alert records: {$count}\n";
        $recent = $conn->query(
            "SELECT COUNT(*) FROM serviceapi_alert WHERE servicealert_date >= NOW() - INTERVAL 7 DAY"
        )->fetchColumn();
        echo "  Alerts in last 7 days: {$recent}\n";
    }
}

// ============================================================================
// PHASE 4: CRON HEALTH MONITORING
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 4: CRON HEALTH MONITORING\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 4.1 Cron Manager Infrastructure ---\n";
$cmPath = $root . "/core/module/client/cron/cron_manager.php";
assertTrue(file_exists($cmPath), "Cron Manager: cron_manager.php exists");
$cmContent = file_get_contents($cmPath);
assertTrue(strpos($cmContent, "CRON_JOBS") !== false, "Cron Manager: CRON_JOBS array defined");
assertTrue(strpos($cmContent, ".cron_manager_state.json") !== false, "Cron Manager: References state file");
assertTrue(strpos($cmContent, "last_run") !== false, "Cron Manager: Tracks last_run");
assertTrue(strpos($cmContent, "last_status") !== false, "Cron Manager: Tracks HTTP status");
assertTrue(strpos($cmContent, "last_duration") !== false, "Cron Manager: Tracks execution duration");
assertTrue(strpos($cmContent, "last_response") !== false, "Cron Manager: Tracks response output");
assertTrue(strpos($cmContent, "call_cron") !== false, "Cron Manager: call_cron() execution function");

echo "\n--- 4.2 Cron Lock Mechanism ---\n";
$lockPath = $root . "/core/module/client/cron/cron_lock.php";
assertTrue(file_exists($lockPath), "Cron Lock: cron_lock.php exists");
$lockContent = file_get_contents($lockPath);
assertTrue(strpos($lockContent, "CronLock") !== false, "Cron Lock: CronLock class defined");
assertTrue(strpos($lockContent, "acquire") !== false, "Cron Lock: acquire() method");
assertTrue(strpos($lockContent, "release") !== false, "Cron Lock: release() method");

echo "\n--- 4.3 Cron State File Analysis ---\n";
$stateFile = $root . "/.cron_manager_state.json";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    if ($state && is_array($state)) {
        $totalJobs = count($state);
        $healthy = 0;
        $failing = 0;
        $totalRuns = 0;
        $jobDetails = [];

        foreach ($state as $name => $info) {
            $totalRuns += $info['run_count'] ?? 0;
            $status = ($info['last_status'] ?? 200) < 400;
            $status ? $healthy++ : $failing++;
            $jobDetails[] = [
                'name' => $name,
                'ok' => $status,
                'status' => $info['last_status'] ?? 'N/A',
                'runs' => $info['run_count'] ?? 0,
                'last' => isset($info['last_run']) ? date('Y-m-d H:i:s', $info['last_run']) : 'never',
                'duration' => $info['last_duration'] ?? 0,
            ];
        }

        echo "  Total cron jobs tracked: {$totalJobs}\n";
        echo "  Healthy: {$healthy}, Failing: {$failing}\n";
        echo "  Total executions: {$totalRuns}\n\n";

        echo "  Job Status Breakdown:\n";
        foreach ($jobDetails as $j) {
            $icon = $j['ok'] ? "\033[32m✓\033[0m" : "\033[31m✗\033[0m";
            echo "    {$icon} {$j['name']}: HTTP {$j['status']}, last: {$j['last']}, "
                . "duration: {$j['duration']}s, runs: {$j['runs']}\n";
        }

        assertTrue($healthy > 0, "At least some cron jobs are healthy");
        if ($failing > 0) {
            warn("{$failing} cron job(s) are failing — check cron_manager_state.json");
        }
    }
} else {
    warn("State file not yet created (expected after first cron cycle)");
}

echo "\n--- 4.4 Log Prune Cron ---\n";
$logPrunePath = $root . "/core/module/client/cron/log_prune.php";
assertTrue(file_exists($logPrunePath), "Log Prune: log_prune.php exists");
$lpContent = file_get_contents($logPrunePath);
assertTrue(strpos($lpContent, "log_rotation.php") !== false, "Log Prune: References log_rotation utility");
assertTrue(strpos($lpContent, "Logger::cron") !== false, "Log Prune: Logs via Logger::cron");

echo "\n--- 4.5 Balance Alert Cron ---\n";
$balancePath = $root . "/core/module/client/cron/balance_alert.php";
assertTrue(file_exists($balancePath), "Balance Alert: balance_alert.php exists");
$baContent = file_get_contents($balancePath);
assertTrue(strpos($baContent, "balance") !== false, "Balance: Checks provider balance");
assertTrue(strpos($baContent, "alert") !== false || strpos($baContent, "notify") !== false,
    "Balance: Alert/notify logic present");
assertTrue(strpos($baContent, "threshold") !== false || strpos($baContent, "limit") !== false,
    "Balance: Threshold configuration present");

echo "\n--- 4.6 Subscription Health Monitoring ---\n";
$subsCron = $root . "/core/module/client/cron/check_subs_status.php";
if (file_exists($subsCron)) {
    $sc = file_get_contents($subsCron);
    assertTrue(strpos($sc, "subscription") !== false, "Subs: Subscription monitoring active");
    assertTrue(strpos($sc, "Logger::cron") !== false, "Subs: Logs via Logger::cron");
}

echo "\n--- 4.7 API Orders Claim Mechanism (Concurrency Protection) ---\n";
$apiOrders = $root . "/core/module/client/cron/api_orders.php";
if (file_exists($apiOrders)) {
    $ao = file_get_contents($apiOrders);
    assertTrue(strpos($ao, "order_detail='cronprocessing'") !== false,
        "Cron: Atomic claim prevents double-processing");
    assertTrue(strpos($ao, "rowCount") !== false, "Cron: Checks claim success before processing");
}

// ============================================================================
// PHASE 5: ALERTING SYSTEMS
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 5: ALERTING SYSTEMS\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 5.1 Email Alerting ---\n";
$otpPath = $root . "/int/classes/otp.php";
assertTrue(file_exists($otpPath), "Email: otp.php exists");
$otpContent = file_get_contents($otpPath);
assertTrue(strpos($otpContent, "function sendMail") !== false, "Email: sendMail() function defined");
assertTrue(strpos($otpContent, "PHPMailer") !== false, "Email: Uses PHPMailer library");
assertTrue(strpos($otpContent, "isHTML") !== false || strpos($otpContent, "AltBody") !== false,
    "Email: HTML email support");
assertTrue(strpos($otpContent, "addAddress") !== false || strpos($otpContent, "AddAddress") !== false,
    "Email: Address handling");
assertTrue(strpos($otpContent, "Subject") !== false, "Email: Subject line configured");
assertTrue(strpos($otpContent, "Body") !== false, "Email: Body content configured");

echo "\n--- 5.2 Payment Alerting ---\n";
$paymentPath = $root . "/core/module/client/payment.php";
if (file_exists($paymentPath)) {
    $payContent = file_get_contents($paymentPath);
    assertTrue(strpos($payContent, "alert_newpayment") !== false, "Payment: alert_newpayment setting");
    assertTrue(strpos($payContent, "alert_type") !== false, "Payment: alert_type setting");
    assertTrue(strpos($payContent, "sendMail") !== false, "Payment: Sends email on payment");
    assertTrue(strpos($payContent, "SMSUser") !== false, "Payment: Sends SMS on payment");
}

echo "\n--- 5.3 SMS Alerting ---\n";
$smsPath = $root . "/int/classes/sms.php";
if (file_exists($smsPath)) {
    $smsContent = file_get_contents($smsPath);
    assertTrue(strpos($smsContent, "function") !== false, "SMS: Function defined");
    assertWarn(strpos($smsContent, "SMSUser") !== false || strpos($smsContent, "sendSMS") !== false,
        "SMS: SMSUser/sendSMS present", "SMS: No SMSUser/sendSMS found");
}

echo "\n--- 5.4 Admin Alert Configuration ---\n";
$settingsPath = $root . "/core/module/admin/settings.php";
if (file_exists($settingsPath)) {
    $settingsContent = file_get_contents($settingsPath);
    foreach (['alert_newpayment', 'alert_type', 'admin_telephone', 'admin_mail'] as $s) {
        assertWarn(strpos($settingsContent, $s) !== false,
            "Settings: References '{$s}'", "Settings: Missing '{$s}' reference");
    }
}

echo "\n--- 5.5 Notification Queue System ---\n";
if ($dbOk) {
    $nqCheck = $conn->query("SHOW TABLES LIKE 'notification_queue'")->fetchAll();
    if (count($nqCheck) > 0) {
        $cols = $conn->query("DESCRIBE notification_queue")->fetchAll(PDO::FETCH_COLUMN);
        assertTrue(in_array("type", $cols) || in_array("notification_type", $cols),
            "Queue: Has notification type");
        assertTrue(in_array("status", $cols) || in_array("sent", $cols) || in_array("processed", $cols),
            "Queue: Has status tracking");
        assertTrue(in_array("created_at", $cols), "Queue: Has created_at timestamp");
        assertTrue(in_array("processed_at", $cols), "Queue: Has processed_at timestamp");
    }

    $notifCheck = $conn->query("SHOW TABLES LIKE 'notifications'")->fetchAll();
    if (count($notifCheck) > 0) {
        $cols = $conn->query("DESCRIBE notifications")->fetchAll(PDO::FETCH_COLUMN);
        assertTrue(in_array("title", $cols) || in_array("subject", $cols),
            "Notifications: Has title/subject");
        assertTrue(in_array("client_id", $cols), "Notifications: Linked to client");
    }
}

echo "\n--- 5.6 Broadcast System ---\n";
$broadcastPath = $root . "/core/module/client/broadcast.php";
$adminBroadcastPath = $root . "/core/module/admin/broadcasts.php";
assertWarn(file_exists($broadcastPath), "Broadcast: Client broadcast exists",
    "Broadcast: Client broadcast not found");
assertWarn(file_exists($adminBroadcastPath), "Broadcast: Admin broadcast management exists",
    "Broadcast: Admin broadcast management not found");

// ============================================================================
// PHASE 6: SECURITY OBSERVABILITY
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 6: SECURITY OBSERVABILITY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 6.1 Security Audit Logging (guard_log) ---\n";
$guardPath = $root . "/core/module/admin/guard_logs.php";
if (file_exists($guardPath)) {
    $gc = file_get_contents($guardPath);
    assertTrue(strpos($gc, "guard_log") !== false, "Guard Logs: Admin viewer manages guard_log table");
}
if ($dbOk) {
    $glCheck = $conn->query("SHOW TABLES LIKE 'guard_log'")->fetchAll();
    if (count($glCheck) > 0) {
        $cols = $conn->query("DESCRIBE guard_log")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['id', 'client_id', 'action', 'date', 'ip'] as $c) {
            assertTrue(in_array($c, $cols), "guard_log has '{$c}' column");
        }
    }
}

echo "\n--- 6.2 Verification Logging (verify_log) ---\n";
if ($dbOk) {
    $vlCheck = $conn->query("SHOW TABLES LIKE 'verify_log'")->fetchAll();
    if (count($vlCheck) > 0) {
        $cols = $conn->query("DESCRIBE verify_log")->fetchAll(PDO::FETCH_COLUMN);
        echo "  verify_log columns: " . implode(", ", $cols) . "\n";
    }
}

echo "\n--- 6.3 Admin Action Auditing (module_audit) ---\n";
if ($dbOk) {
    $maCheck = $conn->query("SHOW TABLES LIKE 'module_audit'")->fetchAll();
    if (count($maCheck) > 0) {
        $cols = $conn->query("DESCRIBE module_audit")->fetchAll(PDO::FETCH_COLUMN);
        assertTrue(in_array("action", $cols), "module_audit: Tracks actions");
        assertTrue(in_array("admin_id", $cols) || in_array("user_id", $cols) || in_array("client_id", $cols),
            "module_audit: Tracks user");
    }
}

echo "\n--- 6.4 Payment Gateway Auditing ---\n";
if ($dbOk) {
    $pmaCheck = $conn->query("SHOW TABLES LIKE 'payment_method_audit'")->fetchAll();
    if (count($pmaCheck) > 0) {
        $count = $conn->query("SELECT COUNT(*) FROM payment_method_audit")->fetchColumn();
        echo "  payment_method_audit: {$count} records\n";
    }
}

echo "\n--- 6.5 Session Security Observability ---\n";
assertTrue(strpos($intContent, "LAST_ACTIVITY") !== false, "Session: Last activity tracking");
assertTrue(strpos($intContent, "10800") !== false, "Session: 3-hour timeout configured");
assertTrue(strpos($intContent, "session_destroy") !== false, "Session: Destroys on timeout");

assertTrue(strpos($intContent, "csrf_token") !== false, "CSRF: Token generated in int.php");
assertTrue(strpos($intContent, "random_bytes") !== false, "CSRF: Uses secure random bytes");

// Check CSRF on critical actions
foreach (['signup.php', 'addfunds.php', 'auth.php'] as $af) {
    $c = @file_get_contents($root . "/core/module/client/" . $af);
    if ($c !== false) {
        assertWarn(strpos($c, "csrf_token") !== false, "CSRF: {$af} validates CSRF",
            "CSRF: {$af} may not validate CSRF");
    }
}

echo "\n--- 6.6 API Key Authentication ---\n";
$apiPath = $root . "/core/module/client/api.php";
if (file_exists($apiPath)) {
    $apiContent = file_get_contents($apiPath);
    assertTrue(strpos($apiContent, '$key') !== false, "API: Validates API key");
    assertTrue(strpos($apiContent, "error") !== false, "API: Returns error on auth failure");
}

// ============================================================================
// PHASE 7: CLIENT-SIDE OBSERVABILITY
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 7: CLIENT-SIDE OBSERVABILITY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 7.1 JS Error Logger in Frontend ---\n";
$headerPath = $root . "/core/temp/client/Perfect/header.twig";
if (file_exists($headerPath)) {
    $headerContent = file_get_contents($headerPath);
    assertTrue(strpos($headerContent, "__logClientError") !== false,
        "JS: Client error logger present in header");
    assertTrue(strpos($headerContent, "addEventListener") !== false,
        "JS: Error event listener registered");
    assertTrue(strpos($headerContent, "unhandledrejection") !== false,
        "JS: Unhandled promise rejection caught");
    assertTrue(strpos($headerContent, "client_error_logger") !== false,
        "JS: Error logger endpoint configured");
}

echo "\n--- 7.2 Server-Side JS Error Endpoint ---\n";
$ajaxPath = $root . "/core/module/client/ajax_data.php";
if (file_exists($ajaxPath)) {
    $ajaxContent = file_get_contents($ajaxPath);
    assertTrue(strpos($ajaxContent, "client_side_error") !== false,
        "Server: client_side_error action handler");
    assertTrue(strpos($ajaxContent, "Logger::jsError") !== false,
        "Server: Logs via Logger::jsError");
    assertTrue(strpos($ajaxContent, "Logger::ajax") !== false,
        "Server: AJAX logging via Logger::ajax");
}

echo "\n--- 7.3 Popup Notifications ---\n";
if ($dbOk) {
    $popupCheck = $conn->query("SHOW TABLES LIKE 'notifications_popup'")->fetchAll();
    if (count($popupCheck) > 0) {
        echo "  notifications_popup: table exists\n";
    }
}

// ============================================================================
// PHASE 8: LOG FILE INTEGRITY & ROTATION VALIDATION
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 8: LOG FILE INTEGRITY & DISK MANAGEMENT\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "--- 8.1 Log File Audit ---\n";
$logFiles = glob($logDir . "/*.log*");
$totalLogSize = 0;
$fileDetails = [];
$corruptCount = 0;
$emptyCount = 0;

foreach ($logFiles as $lf) {
    $size = filesize($lf);
    $totalLogSize += $size;
    $basename = basename($lf);
    $sizeFormatted = $size > 1048576 ? round($size / 1048576, 2) . " MB"
        : ($size > 1024 ? round($size / 1024, 1) . " KB" : $size . " B");

    // Check if file is valid JSON-lines format
    $sample = @file_get_contents($lf, false, null, 0, min(1024, $size));
    $isJson = $sample !== false && (strpos($sample, '{') === 0 || $size === 0);

    $fileDetails[] = [
        'name' => $basename,
        'size' => $size,
        'size_fmt' => $sizeFormatted,
        'valid' => $isJson,
    ];

    if ($size === 0) {
        $emptyCount++;
    }
    if (!$isJson && $size > 0) {
        $corruptCount++;
    }
}

// Sort by size descending
usort($fileDetails, fn($a, $b) => $b['size'] - $a['size']);

echo "  Log File Summary:\n";
foreach ($fileDetails as $fd) {
    $icon = $fd['valid'] ? '' : ' ⚠';
    echo "    {$fd['name']}: {$fd['size_fmt']}{$icon}\n";
}
echo "\n  Total log storage: " . round($totalLogSize / 1048576, 2) . " MB\n";
echo "  Total files: " . count($logFiles) . " (including " . $emptyCount . " empty)\n";

assertWarn($totalLogSize < 500 * 1048576,
    "Total log storage under 500MB (" . round($totalLogSize / 1048576, 2) . " MB)",
    "Total log storage exceeds 500MB — consider running log_prune");

assertWarn($corruptCount === 0,
    "All log files have valid JSON format", "{$corruptCount} log files may have invalid format");

echo "\n--- 8.2 Log Rotation Effectiveness ---\n";
$rotatedFiles = preg_grep('/\.\d+\.log$/', $logFiles);
assertWarn(count($rotatedFiles) > 0,
    "Rotated log files exist (rotation has occurred)",
    "No rotated log files found - rotation may not be working");

$largestFile = $fileDetails[0]['size'] ?? 0;
assertWarn($largestFile < 50 * 1048576,
    "No single log file exceeds 50MB (largest: " . ($fileDetails[0]['size_fmt'] ?? 'N/A') . ")",
    "A log file exceeds 50MB: {$fileDetails[0]['name']} ({$fileDetails[0]['size_fmt']})");

echo "\n--- 8.3 Log Rotation Script Utility ---\n";
$rotationScript = $root . "/core/lib/log_rotation.php";
assertTrue(file_exists($rotationScript), "Log rotation CLI utility exists");
$rotationContent = file_get_contents($rotationScript);
assertTrue(strpos($rotationContent, "RETENTION_DAYS") !== false, "Rotation: Retention period configurable");
assertTrue(strpos($rotationContent, "MAX_LOG_FILE_SIZE") !== false, "Rotation: Max file size configurable");

echo "\n--- 8.4 Request-Level Frontend Logging ---\n";
$indexContent = file_get_contents($root . "/index.php");
assertTrue(strpos($indexContent, "Logger::info") !== false, "Request: Logger.info() in index.php");
assertTrue(strpos($indexContent, "requestStartTime") !== false, "Request: Start time tracked");
assertTrue(strpos($indexContent, "Logger::info") !== false, "Request: Completion logged");
assertTrue(strpos($indexContent, "time_ms") !== false, "Request: Duration captured");

// ============================================================================
// PHASE 9: ADMIN OBSERVABILITY PAGES
// ============================================================================
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  PHASE 9: ADMIN OBSERVABILITY PAGES\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$adminPages = [
    'logs.php' => 'Log file viewer',
    'guard_logs.php' => 'Security audit log viewer',
    'debug_helper.php' => 'Debug/health helper',
    'provider_logs.php' => 'Provider API log viewer',
    'reports.php' => 'Reports & analytics',
    'manager.php' => 'Dashboard with charts',
];
foreach ($adminPages as $page => $desc) {
    $path = $root . "/core/module/admin/" . $page;
    if (file_exists($path)) {
        pass("Admin: {$page} exists ({$desc})");
    } else {
        warn("Admin: {$page} missing ({$desc})");
    }
}

echo "\n--- 9.1 SMTP/Email Configuration in Admin Settings ---\n";
if (file_exists($settingsPath)) {
    $sc = file_get_contents($settingsPath);
    assertWarn(strpos($sc, "smtp") !== false || strpos($sc, "SMTP") !== false,
        "Admin: SMTP settings configurable", "Admin: SMTP settings may not be configurable");
    assertWarn(strpos($sc, "mail") !== false || strpos($sc, "email") !== false,
        "Admin: Email settings configurable", "Admin: Email settings may not be configurable");
}

echo "\n--- 9.2 Admin Action Logging Coverage ---\n";
$adminFiles = glob($root . "/core/module/admin/*.php");
$loggedCount = 0;
$totalAdminFiles = count($adminFiles);
foreach ($adminFiles as $af) {
    $c = file_get_contents($af);
    if (strpos($c, "Logger") !== false || strpos($c, "client_report") !== false) {
        $loggedCount++;
    }
}
echo "  Admin modules with direct logging: {$loggedCount}/{$totalAdminFiles}\n";

// ============================================================================
// FINAL SCORING & REPORT
// ============================================================================
$elapsed = round(microtime(true) - $startTime, 2);

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "  FINAL OBSERVABILITY & ALERTING HEALTH REPORT\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$totalChecks = $passed + $failed + $warnings;
$score = $totalChecks > 0 ? round(($passed / $totalChecks) * 100, 1) : 0;

echo "  Test completed in {$elapsed}s\n";
echo "  Total checks: {$totalChecks}\n";
echo "  \033[32mPassed: {$passed}\033[0m\n";
echo "  \033[33mWarnings: {$warnings}\033[0m\n";
echo "  \033[31mFailed: {$failed}\033[0m\n";
echo "  Health Score: {$score}%\n\n";

// Health score interpretation
if ($score >= 90) {
    echo "  Status: \033[32mEXCELLENT\033[0m — Observability and alerting systems are healthy.\n";
} elseif ($score >= 75) {
    echo "  Status: \033[33mGOOD\033[0m — Most systems are in place, minor gaps exist.\n";
} elseif ($score >= 50) {
    echo "  Status: \033[33mFAIR\033[0m — Significant observability gaps need attention.\n";
} else {
    echo "  Status: \033[31mPOOR\033[0m — Critical observability infrastructure missing.\n";
}

if ($warnings > 0) {
    echo "\n  \033[33mWarnings:\033[0m\n";
    foreach ($warnMessages as $wm) {
        echo "    ⚠ {$wm}\n";
    }
}

if ($failed > 0) {
    echo "\n  \033[31mFailures:\033[0m\n";
    foreach ($failures as $fm) {
        echo "    ✗ {$fm}\n";
    }
}

echo "\n";
echo "╔══════════════════════════════════════════════════════════════════════╗\n";
echo "║                    RECOMMENDED ACTIONS                              ║";
echo "\n╚══════════════════════════════════════════════════════════════════════╝\n";

$recommendations = [];

if ($failed > 0) {
    $recommendations[] = "🔴 Fix {$failed} failed check(s) listed above before deploying";
}
if ($warnings > 0) {
    $recommendations[] = "🟡 Address {$warnings} warning(s) for improved observability";
}

// Check if there are failing cron jobs
if (isset($failing) && $failing > 0) {
    $recommendations[] = "🔴 {$failing} cron job(s) are failing — check cron_manager_state.json for details";
}

// Check log storage
if ($totalLogSize > 300 * 1048576) {
    $recommendations[] = "🟡 Log storage is at " . round($totalLogSize / 1048576, 2)
        . " MB — run 'php core/lib/log_rotation.php --execute' to prune";
}

// Check if expire_payments has the Logger fix
$epContent = file_get_contents($root . "/core/module/client/cron/expire_payments.php");
if (strpos($epContent, "Pre-load Logger class") === false) {
    $recommendations[] = "🔴 expire_payments.php needs Logger pre-load fix";
}

// PM2 logs
$pm2Logs = glob($logDir . "/pm2-*.log");
if (count($pm2Logs) > 0) {
    $recommendations[] = "ℹ️  PM2 process logs found (" . count($pm2Logs)
        . " files) — monitor for application-level crashes";
}

$recommendations[] = "📋 Run 'php tests/log_table_bloat_maintenance_test.php' for detailed index analysis";
$recommendations[] = "📋 Run 'php core/lib/log_rotation.php --dry-run' to preview log pruning";
$recommendations[] = "📋 Set APP_DEBUG=true in environment for detailed debug logging during development";

echo "\n";
foreach ($recommendations as $i => $r) {
    echo "  " . ($i + 1) . ". {$r}\n";
}
echo "\n";

exit($failed > 0 ? 1 : 0);
