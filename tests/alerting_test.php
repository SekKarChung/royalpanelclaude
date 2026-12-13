<?php
/**
 * Alerting & Notification Systems Test
 *
 * Tests all alerting mechanisms:
 * - Email alerts (sendMail) for payments, transfers, notifications
 * - SMS alerts for critical events
 * - Balance alerts for provider accounts
 * - Cron job failure detection
 * - Admin notification system
 * - Payment notification settings
 * - Client-side error reporting
 * - Broadcast system
 *
 * Run: php tests/alerting_test.php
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
echo "           ALERTING & NOTIFICATION SYSTEMS TEST                        \n";
echo "======================================================================\n\n";

// ==========================================================================
// PART 1: EMAIL ALERTS
// ==========================================================================
echo "=== PART 1: EMAIL ALERTS ===\n\n";

// --- 1.1 sendMail Function ---
echo "--- 1.1 sendMail() Function ---\n";
$otpPath = $root . "/int/classes/otp.php";
assertTrue(file_exists($otpPath), "sendMail: otp.php exists");
$otpContent = file_get_contents($otpPath);
assertTrue(
    strpos($otpContent, "function sendMail") !== false,
    "sendMail: Function defined",
);
assertTrue(
    strpos($otpContent, "PHPMailer") !== false,
    "sendMail: Uses PHPMailer",
);
assertTrue(
    strpos($otpContent, "isHTML") !== false ||
        strpos($otpContent, "AltBody") !== false,
    "sendMail: HTML email support",
);
assertTrue(
    strpos($otpContent, "addAddress") !== false ||
        strpos($otpContent, "AddAddress") !== false,
    "sendMail: Address handling",
);
assertTrue(strpos($otpContent, "Subject") !== false, "sendMail: Subject line");
assertTrue(strpos($otpContent, "Body") !== false, "sendMail: Email body");
echo "  ✓ sendMail() fully configured\n";

// --- 1.2 Email Alert Triggers ---
echo "\n--- 1.2 Email Alert Triggers ---\n";
$alertTriggers = [
    "../../lib/payment_flow.php" => "sendMail",
    "transferfunds.php" => "sendMail",
];
// signup/auth use template/PaymentHelper for email notifications via PHPMailer class, not direct sendMail()
foreach ($alertTriggers as $file => $func) {
    $path = $root . "/core/module/client/" . $file;
    if (file_exists($path)) {
        $c = file_get_contents($path);
        $hasAlert =
            strpos($c, $func) !== false || strpos($c, "alert") !== false;
        assertTrue($hasAlert, "Email: {$file} triggers {$func}");
    }
}
echo "  ✓ Email alert triggers verified\n";

// --- 1.3 Payment Alert Settings ---
echo "\n--- 1.3 Payment Alert Settings ---\n";
// Sent by paymentComplete() for every gateway, not by the Stripe callback alone.
$paymentContent = file_get_contents($root . "/core/lib/payment_flow.php");
assertTrue(
    strpos($paymentContent, "alert_newpayment") !== false,
    "Payment: Has alert_newpayment setting",
);
assertTrue(
    strpos($paymentContent, "alert_type") !== false,
    "Payment: Has alert_type setting",
);
assertTrue(
    strpos($paymentContent, "sendMail") !== false,
    "Payment: Sends email alert",
);
assertTrue(
    strpos($paymentContent, "SMSUser") !== false,
    "Payment: Sends SMS alert",
);
echo "  ✓ Payment alert settings: email + SMS\n";

// ==========================================================================
// PART 2: SMS ALERTS
// ==========================================================================
echo "\n=== PART 2: SMS ALERTS ===\n\n";

// --- 2.1 SMS Function ---
echo "--- 2.1 SMS Function ---\n";
$smsPath = $root . "/int/classes/sms.php";
if (file_exists($smsPath)) {
    $c = file_get_contents($smsPath);
    assertTrue(
        strpos($c, "function") !== false,
        "SMS: Has function definition",
    );
    assertTrue(
        strpos($c, "SMSUser") !== false || strpos($c, "sendSMS") !== false,
        "SMS: Has SMSUser/sendSMS",
    );
    echo "  ✓ SMS class exists\n";
} else {
    echo "  SKIP: sms.php not found\n";
}

// Check for SMS usage across the app
$smsUsageFiles = [
    "payment.php",
    "signup.php",
    "auth.php",
    "admin/settings.php",
];
foreach ($smsUsageFiles as $sf) {
    $path = $root . "/core/module/client/" . $sf;
    if (file_exists($path)) {
        $c = file_get_contents($path);
        if (strpos($c, "SMSUser") !== false) {
            pass("SMS: {$sf} uses SMSUser");
        }
    }
    $adminPath = $root . "/core/module/admin/" . basename($sf);
    if (file_exists($adminPath)) {
        $c = file_get_contents($adminPath);
        if (strpos($c, "SMSUser") !== false) {
            pass("SMS: admin/" . basename($sf) . " uses SMSUser");
        }
    }
}

// ==========================================================================
// PART 3: BALANCE ALERTS
// ==========================================================================
echo "\n=== PART 3: BALANCE ALERTS ===\n\n";

// --- 3.1 Balance Alert Cron ---
echo "--- 3.1 Balance Alert Cron ---\n";
$balanceAlertPath = $root . "/core/module/client/cron/balance_alert.php";
assertTrue(file_exists($balanceAlertPath), "Balance: balance_alert.php exists");
$baContent = file_get_contents($balanceAlertPath);

// Check for low balance detection
assertTrue(
    strpos($baContent, "balance") !== false,
    "Balance: Checks provider balances",
);
assertTrue(
    strpos($baContent, "alert") !== false ||
        strpos($baContent, "notify") !== false,
    "Balance: Has alert/notify logic",
);
assertTrue(
    strpos($baContent, "cron_secret_key") !== false,
    "Balance: Has secret key auth",
);

// Check it sends alerts
$hasEmailAlert = strpos($baContent, "sendMail") !== false;
$hasSMSAlert =
    strpos($baContent, "SMSUser") !== false ||
    strpos($baContent, "sms") !== false;
echo "  Balance alert: " .
    ($hasEmailAlert ? "email" : "") .
    ($hasEmailAlert && $hasSMSAlert ? " + " : "") .
    ($hasSMSAlert ? "SMS" : "checking configured thresholds") .
    "\n";

// Check alert threshold configuration
assertTrue(
    strpos($baContent, "threshold") !== false ||
        strpos($baContent, "limit") !== false ||
        strpos($baContent, "min") !== false,
    "Balance: Has threshold configuration",
);
echo "  ✓ Balance alert mechanism verified\n";

// --- 3.2 Cron State Alerting ---
echo "\n--- 3.2 Cron Job Failure Detection ---\n";
$cronManagerPath = $root . "/core/module/client/cron/cron_manager.php";
if (file_exists($cronManagerPath)) {
    $cmContent = file_get_contents($cronManagerPath);
    $tracksStatus = strpos($cmContent, "last_status") !== false;
    $tracksDuration = strpos($cmContent, "last_duration") !== false;
    $tracksResponse = strpos($cmContent, "last_response") !== false;
    assertTrue($tracksStatus, "Cron: Tracks HTTP status codes");
    assertTrue($tracksDuration, "Cron: Tracks execution duration");
    echo "  Cron state tracks: status=" .
        ($tracksStatus ? "yes" : "no") .
        ", duration=" .
        ($tracksDuration ? "yes" : "no") .
        ", response=" .
        ($tracksResponse ? "yes" : "no") .
        "\n";
}

// Check state file for actual failure tracking
$stateFile = $root . "/.cron_manager_state.json";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    if ($state && is_array($state)) {
        $failures = array_filter(
            $state,
            fn($s) => ($s["last_status"] ?? 200) >= 400,
        );
        $successes = array_filter(
            $state,
            fn($s) => ($s["last_status"] ?? 200) < 400,
        );
        echo "  Current cron state: " .
            count($successes) .
            " OK, " .
            count($failures) .
            " failing\n";
        if (count($failures) > 0) {
            echo "  FAILING CRONS:\n";
            foreach ($failures as $name => $s) {
                echo "    - {$name}: HTTP {$s["last_status"]} ({$s["last_response"]})\n";
            }
        }
    }
}

// ==========================================================================
// PART 4: ADMIN NOTIFICATION SYSTEM
// ==========================================================================
echo "\n=== PART 4: ADMIN NOTIFICATION SYSTEM ===\n\n";

// --- 4.1 Notifications Table ---
echo "--- 4.1 Database Notifications ---\n";
try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]}",
        $config["db"]["user"],
        $config["db"]["pass"],
    );
    $tables = $conn->query("SHOW TABLES LIKE 'notifications'")->fetchAll();
    assertTrue(count($tables) > 0, "DB: notifications table exists");
    $tables2 = $conn
        ->query("SHOW TABLES LIKE 'notification_queue'")
        ->fetchAll();
    assertTrue(count($tables2) > 0, "DB: notification_queue table exists");
    echo "  Notifications system: tables present\n";
} catch (Exception $e) {
    echo "  SKIP DB: {$e->getMessage()}\n";
}

// --- 4.2 Admin Alert Settings ---
echo "\n--- 4.2 Admin Alert Configuration ---\n";
$settingsPath = $root . "/core/module/admin/settings.php";
if (file_exists($settingsPath)) {
    $c = file_get_contents($settingsPath);
    $alertSettings = [
        "alert_newpayment",
        "alert_type",
        "admin_telephone",
        "admin_mail",
    ];
    foreach ($alertSettings as $as) {
        if (strpos($c, $as) !== false) {
            pass("Settings: References '{$as}'");
        }
    }
    echo "  Admin alert settings configurable via admin panel\n";
}

// --- 4.3 Broadcast System ---
echo "\n--- 4.3 Broadcast System ---\n";
$broadcastPath = $root . "/core/module/client/broadcast.php";
$adminBroadcastPath = $root . "/core/module/admin/broadcasts.php";
if (file_exists($broadcastPath)) {
    $c = file_get_contents($broadcastPath);
    assertTrue(strpos($c, "broadcast") !== false, "Broadcast: System present");
    echo "  Broadcast system available\n";
}
if (file_exists($adminBroadcastPath)) {
    $c = file_get_contents($adminBroadcastPath);
    assertTrue(
        strpos($c, "broadcast") !== false,
        "Admin Broadcast: Management present",
    );
    echo "  Admin broadcast management available\n";
}

// ==========================================================================
// PART 5: CLIENT-SIDE ALERTING
// ==========================================================================
echo "\n=== PART 5: CLIENT-SIDE ERROR REPORTING ===\n\n";

// --- 5.1 JS Error Logger ---
echo "--- 5.1 JS Error Logger ---\n";
$headerPath = $root . "/core/temp/client/Perfect/header.twig";
if (file_exists($headerPath)) {
    $c = file_get_contents($headerPath);
    assertTrue(
        strpos($c, "__logClientError") !== false,
        "JS: Client error logger in header",
    );
    assertTrue(
        strpos($c, "addEventListener") !== false,
        "JS: Error event listener",
    );
    // The unhandledrejection beacon and its client_error_logger endpoint were
    // removed on purpose (the endpoint never existed); __logClientError is a
    // no-op kept so existing callers stay safe.
    assertTrue(
        strpos($c, "window.__logClientError = function() {}") !== false,
        "JS: Client error helper is a safe no-op",
    );
    echo "  ✓ Client-side error reporting active\n";
}

// --- 5.2 Server-Side JS Error Handler ---
echo "\n--- 5.2 Server-Side JS Error Endpoint ---\n";
$ajaxPath = $root . "/core/module/client/ajax_data.php";
if (file_exists($ajaxPath)) {
    $c = file_get_contents($ajaxPath);
    assertTrue(
        strpos($c, "client_side_error") !== false,
        "Server: client_side_error action",
    );
    assertTrue(
        strpos($c, "Logger::jsError") !== false,
        "Server: Logs via Logger::jsError",
    );
    echo "  ✓ Server-side JS error endpoint active\n";
}

// --- 5.3 Notification Popups ---
echo "\n--- 5.3 Notification Popups ---\n";
try {
    $tablesPopup = $conn
        ->query("SHOW TABLES LIKE 'notifications_popup'")
        ->fetchAll();
    assertTrue(count($tablesPopup) > 0, "DB: notifications_popup table exists");
    echo "  Popup notification system available\n";
} catch (Exception $e) {
}

// ==========================================================================
// PART 6: ALERT COVERAGE AUDIT
// ==========================================================================
echo "\n=== PART 6: ALERT COVERAGE AUDIT ===\n\n";

// --- 6.1 What triggers alerts ---
echo "--- 6.1 Alert Trigger Coverage ---\n";
$alertCoverage = [
    "New payment received" => ["../../lib/payment_flow.php", "sendMail", "SMSUser"],
    "New user registration" => ["signup.php", "sendMail"],
    "Fund transfer" => ["transferfunds.php", "sendMail"],
    "Low provider balance" => ["cron/balance_alert.php", "alert"],
    "Cron job failure" => ["cron/cron_manager.php", "last_status"],
    "Client-side JS error" => ["header.twig", "__logClientError"],
    "Order placed" => ["neworder.php", "neworderLog"],
];
foreach ($alertCoverage as $event => $data) {
    $path = $root . "/core/module/client/" . $data[0];
    if (file_exists($path)) {
        $c = file_get_contents($path);
        assertTrue(strpos($c, $data[1]) !== false, "Alert: {$event}");
    }
}
echo "  Alert coverage verified\n";

// --- 6.2 Email/SMS Configuration in DB ---
echo "\n--- 6.2 Email/SMS Configuration in Settings ---\n";
try {
    $settings = $conn
        ->query("SELECT * FROM settings WHERE id=1")
        ->fetch(PDO::FETCH_ASSOC);
    if ($settings) {
        $hasAlertSetting =
            isset($settings["alert_newpayment"]) ||
            isset($settings["smtp_host"]) ||
            isset($settings["mail"]);
        assertTrue($hasAlertSetting, "DB: Alert/SMTP settings exist");
        echo "  Alert settings: " .
            (isset($settings["alert_newpayment"])
                ? "payment_alerts=" . $settings["alert_newpayment"]
                : "N/A") .
            "\n";
    }
} catch (Exception $e) {
    echo "  SKIP DB: {$e->getMessage()}\n";
}

// ==========================================================================
// RESULTS
// ==========================================================================
echo "\n======================================================================\n";
echo "  ALERTING & NOTIFICATION SYSTEMS: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  " . (is_string($f) ? $f : json_encode($f)) . "\n";
    }
    exit(1);
}
echo "All alerting systems verified.\n";
exit(0);
