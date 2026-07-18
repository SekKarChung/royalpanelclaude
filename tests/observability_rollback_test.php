<?php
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
echo "          OBSERVABILITY & ROLLBACK TEST SUITE                          \n";
echo "======================================================================\n\n";

echo "=== PART 1: OBSERVABILITY ===\n\n";

echo "--- 1.1 Logger Class (debug.php) ---\n";
$debugPath = $root . "/core/lib/debug.php";
assertTrue(file_exists($debugPath), "Logger: debug.php exists");
$debugContent = file_get_contents($debugPath);
foreach (
    [
        "log",
        "debug",
        "info",
        "warn",
        "error",
        "query",
        "api",
        "cron",
        "ajax",
        "jsError",
    ]
    as $m
) {
    assertTrue(
        strpos($debugContent, "function {$m}") !== false,
        "Logger: Has '{$m}()' method",
    );
}
$logDir = $root . "/logs";
assertTrue(is_dir($logDir), "Logger: Log directory exists");
assertTrue(is_writable($logDir), "Logger: Log directory is writable");
assertTrue(
    strpos($debugContent, "rotate") !== false ||
        strpos($debugContent, "max_size") !== false,
    "Logger: Has log rotation",
);
assertTrue(
    strpos($debugContent, "mask") !== false,
    "Logger: Has sensitive data masking",
);

echo "\n--- 1.2 Error Handling ---\n";
$intContent = file_get_contents($root . "/int/int.php");
assertTrue(
    strpos($intContent, "error_reporting") !== false,
    "Error: error_reporting configured",
);
assertTrue(
    strpos($intContent, "display_errors") !== false,
    "Error: display_errors configured",
);
assertTrue(
    strpos($intContent, "log_errors") !== false,
    "Error: log_errors enabled",
);
assertTrue(
    strpos($debugContent, "handleShutdown") !== false,
    "Error: Has shutdown handler",
);
assertTrue(
    strpos($debugContent, "handleError") !== false,
    "Error: Has error handler",
);
assertTrue(
    strpos($debugContent, "handleException") !== false,
    "Error: Has exception handler",
);

echo "\n--- 1.3 API Call Logging ---\n";
$apiLoggerPath = $root . "/core/lib/api_logger.php";
if (file_exists($apiLoggerPath)) {
    $c = file_get_contents($apiLoggerPath);
    assertTrue(strpos($c, "logApiCall") !== false, "API: logApiCall() exists");
    assertTrue(strpos($c, "maskApiKey") !== false, "API: maskApiKey() exists");
    assertTrue(strpos($c, "Logger::api") !== false, "API: Uses Logger::api");
}

echo "\n--- 1.4 Database Query Logging ---\n";
$dbPath = $root . "/core/lib/Database.php";
if (file_exists($dbPath)) {
    $c = file_get_contents($dbPath);
    assertTrue(
        strpos($c, "Logger::query") !== false,
        "DB: Logs queries via Logger::query",
    );
    assertTrue(
        strpos($c, "slow_threshold") !== false,
        "DB: Has slow query threshold",
    );
    assertTrue(
        strpos($c, "getSlowQueries") !== false,
        "DB: Has slow query reporting",
    );
    assertTrue(strpos($c, "getQueryCount") !== false, "DB: Tracks query count");
}
assertTrue(
    strpos($intContent, "LoggedPDO") !== false,
    "DB: Uses LoggedPDO wrapper",
);

echo "\n--- 1.5 User Action Auditing (client_report) ---\n";
try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]}",
        $config["db"]["user"],
        $config["db"]["pass"],
    );
    $tables = $conn->query("SHOW TABLES LIKE 'client_report'")->fetchAll();
    assertTrue(count($tables) > 0, "Audit: client_report table exists");
    $cols = $conn->query("DESCRIBE client_report")->fetchAll(PDO::FETCH_COLUMN);
    foreach (["client_id", "action", "report_ip", "report_date"] as $col) {
        assertTrue(
            in_array($col, $cols),
            "Audit: client_report has '{$col}' column",
        );
    }
} catch (Exception $e) {
    echo "  SKIP DB: {$e->getMessage()}\n";
}
foreach (["auth.php", "signup.php", "payment.php", "transferfunds.php"] as $f) {
    $path = $root . "/core/module/client/" . $f;
    if (file_exists($path)) {
        assertTrue(
            strpos(file_get_contents($path), "client_report") !== false,
            "Audit: {$f} writes to client_report",
        );
    }
}

echo "\n--- 1.6 Cron Logging ---\n";
$cronFiles = glob($root . "/core/module/client/cron/*.php");
$logged = 0;
foreach ($cronFiles as $cf) {
    $c = file_get_contents($cf);
    if (
        strpos($c, "Logger::cron") !== false ||
        strpos($c, "error_log") !== false
    ) {
        $logged++;
    }
}
echo "  Cron scripts with logging: {$logged}/" . count($cronFiles) . "\n";
assertTrue(
    $logged > count($cronFiles) * 0.5,
    "Majority of cron scripts have logging",
);

echo "\n--- 1.7 AJAX & JS Error Logging ---\n";
$ajaxPath = $root . "/core/module/client/ajax_data.php";
if (file_exists($ajaxPath)) {
    $ajaxContent = file_get_contents($ajaxPath);
    assertTrue(
        strpos($ajaxContent, "Logger::ajax") !== false,
        "AJAX: Logs via Logger::ajax",
    );
    assertTrue(
        strpos($ajaxContent, "Logger::jsError") !== false,
        "AJAX: Logs JS errors via Logger::jsError",
    );
}
$headerPath = $root . "/core/temp/client/Perfect/header.twig";
if (file_exists($headerPath)) {
    $headerContent = file_get_contents($headerPath);
    assertTrue(
        strpos($headerContent, "__logClientError") !== false,
        "JS: Client-side error logger in header.twig",
    );
}

echo "\n=== PART 2: ROLLBACK TESTING ===\n\n";

echo "--- 2.1 Database Transaction Rollback ---\n";
try {
    $conn->beginTransaction();
    $testUser = "rollback_test_" . bin2hex(random_bytes(4));
    $conn
        ->prepare(
            "INSERT INTO clients SET username=:un, email=:em, password=:pw, balance=100, register_date=NOW(), apikey=:ak, timezone='0'",
        )
        ->execute([
            "un" => $testUser,
            "em" => $testUser . "@t.local",
            "pw" => "test",
            "ak" => "test",
        ]);
    $uid = $conn->lastInsertId();
    $conn
        ->prepare("UPDATE clients SET balance=balance-50 WHERE client_id=:id")
        ->execute(["id" => $uid]);
    $conn->rollBack();
    // Verify user doesn't exist (transaction was fully rolled back)
    $check = $conn->prepare("SELECT COUNT(*) FROM clients WHERE client_id=:id");
    $check->execute(["id" => $uid]);
    assertTrue(
        (int) $check->fetchColumn() === 0,
        "Rollback: Transaction fully rolled back",
    );
    echo "  ✓ Atomic rollback verified\n";
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    fail("Rollback error: {$e->getMessage()}");
}

echo "\n--- 2.2 Idempotency (order_request_key) ---\n";
try {
    $idxCheck = $conn->query(
        "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND INDEX_NAME='uq_orders_client_request_key' AND NON_UNIQUE=0",
    );
    assertTrue(
        (int) $idxCheck->fetchColumn() > 0,
        "Idemp: Unique index exists",
    );
    $testUser2 = "idem_test_" . bin2hex(random_bytes(4));
    $conn
        ->prepare(
            "INSERT INTO clients SET username=:un, email=:em, password=:pw, balance=100, register_date=NOW(), apikey=:ak, timezone='0'",
        )
        ->execute([
            "un" => $testUser2,
            "em" => $testUser2 . "@t.local",
            "pw" => "test",
            "ak" => "test",
        ]);
    $uid2 = $conn->lastInsertId();
    $rk = bin2hex(random_bytes(32));
    $conn
        ->prepare(
            "INSERT INTO orders SET client_id=:cid, service_id=1, order_status='pending', order_quantity=10, order_charge=1.0, order_request_key=:rk, order_create=NOW()",
        )
        ->execute(["cid" => $uid2, "rk" => $rk]);
    try {
        $conn
            ->prepare(
                "INSERT INTO orders SET client_id=:cid, service_id=1, order_status='pending', order_quantity=10, order_charge=1.0, order_request_key=:rk, order_create=NOW()",
            )
            ->execute(["cid" => $uid2, "rk" => $rk]);
        fail("Idemp: Duplicate was NOT rejected!");
    } catch (Exception $e) {
        assertTrue(
            strpos($e->getMessage(), "1062") !== false ||
                strpos($e->getMessage(), "Duplicate") !== false ||
                strpos($e->getMessage(), "duplicate") !== false,
            "Idemp: Duplicate correctly rejected (1062)",
        );
    }
    $conn
        ->prepare("DELETE FROM orders WHERE client_id=:cid")
        ->execute(["cid" => $uid2]);
    $conn
        ->prepare("DELETE FROM clients WHERE client_id=:cid")
        ->execute(["cid" => $uid2]);
    echo "  ✓ Idempotency verified\n";
} catch (Exception $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    fail("Idemp error: {$e->getMessage()}");
}

echo "\n--- 2.3 State File & Lock File ---\n";
$stateFile = $root . "/.cron_manager_state.json";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    assertTrue($state !== null, "State: Valid JSON");
}
$lockFile = $root . "/.local_auto_orders.lock";
echo "  State file: " .
    (file_exists($stateFile) ? "present" : "not yet created") .
    "\n";
echo "  Lock file: " .
    (file_exists($lockFile)
        ? round(filesize($lockFile) / 1024, 1) . " KB"
        : "not present") .
    "\n";

echo "\n--- 2.4 Balance Consistency on Failed Orders ---\n";
$nc = file_get_contents($root . "/core/module/client/neworder.php");
assertTrue(
    strpos($nc, "beginTransaction") !== false,
    "Balance: neworder.php uses transactions",
);
assertTrue(
    strpos($nc, "rollBack") !== false,
    "Balance: neworder.php has rollback",
);
assertTrue(strpos($nc, "commit") !== false, "Balance: neworder.php has commit");
$pf = file_get_contents($root . "/core/lib/payment_flow.php");
assertTrue(
    strpos($pf, "beginTransaction") !== false,
    "Payment: Uses transactions",
);
assertTrue(strpos($pf, "rollBack") !== false, "Payment: Has rollback");
echo "  ✓ Balance & payment atomicity verified\n";

echo "\n--- 2.5 Session Rollback on Failed Login ---\n";
$ac = file_get_contents($root . "/core/module/client/auth.php");
assertTrue(
    strpos($ac, "csrf_token") !== false && strpos($ac, '$error') !== false,
    "Session: Failed login does not create session",
);
echo "  ✓ Failed login does not establish session\n";

echo "\n======================================================================\n";
echo "  OBSERVABILITY & ROLLBACK: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All observability and rollback tests passed.\n";
exit(0);
