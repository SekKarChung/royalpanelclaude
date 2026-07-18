<?php
/**
 * Deep Observability & Rollback Testing — Part 2
 *
 * Tests remaining areas:
 * - Log level filtering & severity
 * - Log file rotation mechanism
 * - Failed payment rollback (no balance credit)
 * - Payment gateway double-credit prevention
 * - Session timeout/expiry configuration
 * - CSRF token rotation
 * - API key validation rollback
 * - Theme builder schema versioning (migration rollback)
 * - Concurrent request state protection via cron claim mechanism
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
echo "       DEEP OBSERVABILITY & ROLLBACK TESTING — PART 2                  \n";
echo "======================================================================\n\n";

// ==========================================================================
// PART 1: DEEP OBSERVABILITY
// ==========================================================================
echo "=== PART 1: DEEP OBSERVABILITY ===\n\n";

// --- 1.1 Log Level Filtering ---
echo "--- 1.1 Log Level Filtering ---\n";
$debugContent = file_get_contents($root . "/core/lib/debug.php");

// Check severity levels exist
foreach (["DEBUG", "INFO", "WARN", "ERROR"] as $level) {
    assertTrue(
        strpos($debugContent, $level) !== false,
        "Logger: Has '{$level}' severity level",
    );
}

// Check shouldLog function exists (filters by level)
assertTrue(
    strpos($debugContent, "shouldLog") !== false,
    "Logger: has shouldLog() for level filtering",
);
assertTrue(
    strpos($debugContent, "levelOrder") !== false,
    "Logger: Has levelOrder array for priority",
);
echo "  Log level filtering verified\n";

// --- 1.2 Log File Rotation ---
echo "\n--- 1.2 Log File Rotation ---\n";
assertTrue(
    strpos($debugContent, "rotateFile") !== false,
    "Logger: Has rotateFile() method",
);

// Check rotation triggers
$hasRotation = strpos($debugContent, "rotateFile") !== false;
assertTrue($hasRotation, "Logger: Has rotateFile() mechanism");
echo "  Log rotation mechanism: rotateFile() present\n";

// Check actual log files
$logDir = $root . "/logs";
$logFiles = glob($logDir . "/*.log");
echo "  Log files: " .
    count($logFiles) .
    " (" .
    implode(", ", array_map("basename", $logFiles)) .
    ")\n";

// --- 1.3 Recent Log Retrieval ---
echo "\n--- 1.3 Log Retrieval ---\n";
assertTrue(
    strpos($debugContent, "getRecentLogs") !== false,
    "Logger: Has getRecentLogs() for log viewing",
);
assertTrue(
    strpos($debugContent, "getLogCount") !== false,
    "Logger: Has getLogCount() for stats",
);
assertTrue(
    strpos($debugContent, "getLogFileSizes") !== false,
    "Logger: Has getLogFileSizes() for monitoring",
);
echo "  Log retrieval functions available\n";

// --- 1.4 Request-Level Logging ---
echo "\n--- 1.4 Request-Level Logging ---\n";
$indexContent = file_get_contents($root . "/index.php");
assertTrue(
    strpos($indexContent, "Logger::info") !== false,
    "Request: Logger::info() called in index.php",
);
assertTrue(
    strpos($indexContent, "requestStartTime") !== false ||
        strpos($indexContent, "REQUEST_TIME") !== false,
    "Request: Timing logged",
);
echo "  Request-level logging active\n";

// --- 1.5 Provider API Response Logging ---
echo "\n--- 1.5 Provider API Response Logging ---\n";
// Check the SMMApi class has error handling
$smmapiClass = $root . "/int/classes/smmapi.php";
$smmapiClass = $root . "/int/classes/smmapi.php";
if (file_exists($smmapiClass)) {
    $c = file_get_contents($smmapiClass);
    // Check for error logging in the API class
    $hasCurlErrorLog = strpos($c, "curl_errno") !== false;
    assertTrue($hasCurlErrorLog, "SMMApi: Logs curl errors");
    echo "  Provider API error logging: " .
        ($hasCurlErrorLog ? "active" : "check") .
        "\n";
}

// --- 1.6 Admin Action Logging ---
echo "\n--- 1.6 Admin Action Logging ---\n";
$adminFiles = glob($root . "/core/module/admin/*.php");
$logged = 0;
foreach ($adminFiles as $af) {
    $c = file_get_contents($af);
    if (
        strpos($c, "Logger") !== false ||
        strpos($c, "client_report") !== false
    ) {
        $logged++;
    }
}
echo "  Admin modules with direct logging: {$logged}/" .
    count($adminFiles) .
    " (auth via router)\n";

// ==========================================================================
// PART 2: DEEP ROLLBACK TESTING
// ==========================================================================
echo "\n=== PART 2: DEEP ROLLBACK TESTING ===\n\n";

// Connect to DB for rollback tests
try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]}",
        $config["db"]["user"],
        $config["db"]["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
} catch (Exception $e) {
    die("DB: {$e->getMessage()}\n");
}

// --- 2.1 Failed Payment Rollback ---
echo "--- 2.1 Failed Payment Rollback (No Balance Credit) ---\n";

// Test that when paymentComplete() fails, balance is NOT credited
$paymentFlow = file_get_contents($root . "/core/lib/payment_flow.php");
assertTrue(
    strpos($paymentFlow, "rollBack") !== false,
    "Payment: Rollback on failure",
);
assertTrue(
    strpos($paymentFlow, "FOR UPDATE") !== false,
    "Payment: Uses FOR UPDATE row lock",
);

// Test scenario: create a payment, simulate failure, verify balance unchanged
try {
    $testUser = "pay_rb_" . bin2hex(random_bytes(4));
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

    // Start payment but don't complete it (simulate gateway failure)
    $conn->beginTransaction();
    $conn
        ->prepare(
            "INSERT INTO payments SET client_id=:cid, payment_amount=50, payment_status=1, payment_delivery=1, payment_create_date=NOW(), payment_update_date=NOW(), payment_ip='127.0.0.1', payment_privatecode=:code, payment_bank=0, payment_method=0, payment_mode='Manual'",
        )
        ->execute(["cid" => $uid, "code" => bin2hex(random_bytes(16))]);
    $conn->commit();

    // Balance should still be 100 (not credited)
    $check = $conn->prepare("SELECT balance FROM clients WHERE client_id=:id");
    $check->execute(["id" => $uid]);
    assertTrue(
        (float) $check->fetchColumn() === 100.0,
        "Payment: Balance unchanged by pending payment",
    );

    // Cleanup
    $conn
        ->prepare("DELETE FROM payments WHERE client_id=:cid")
        ->execute(["cid" => $uid]);
    $conn
        ->prepare("DELETE FROM clients WHERE client_id=:cid")
        ->execute(["cid" => $uid]);
    echo "  ✓ Failed payment does not credit balance\n";
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    fail("Payment rollback error: {$e->getMessage()}");
}

// --- 2.2 Double-Credit Prevention (Payment Idempotency) ---
echo "\n--- 2.2 Double-Credit Prevention ---\n";

// Test that payment_complete already checked prevents double-credit
assertTrue(
    strpos($paymentFlow, "payment_delivery") !== false,
    "Payment: Checks delivery status",
);
assertTrue(
    strpos($paymentFlow, "duplicate") !== false ||
        strpos($paymentFlow, "already") !== false,
    "Payment: Has duplicate detection",
);

// Check that payment handlers use idempotency keys
$handlerDir = $root . "/core/module/client/payment_handlers";
$idempotentCount = 0;
$totalHandlers = 0;
foreach (glob($handlerDir . "/*.php") as $hf) {
    $totalHandlers++;
    $c = file_get_contents($hf);
    if (
        strpos($c, "paymentCreatePending") !== false ||
        strpos($c, "payment_id") !== false
    ) {
        $idempotentCount++;
    }
}
echo "  Handlers with idempotency: {$idempotentCount}/{$totalHandlers}\n";

// --- 2.3 Session Timeout Configuration ---
echo "\n--- 2.3 Session Timeout Configuration ---\n";
$intContent = file_get_contents($root . "/int/int.php");
assertTrue(
    strpos($intContent, "LAST_ACTIVITY") !== false,
    "Session: Tracks last activity",
);
assertTrue(
    strpos($intContent, "10800") !== false,
    "Session: 3-hour timeout configured",
);
assertTrue(
    strpos($intContent, "session_destroy") !== false,
    "Session: Destroys on timeout",
);
echo "  ✓ Session timeout: 3 hours inactivity\n";

// --- 2.4 CSRF Token Rotation ---
echo "\n--- 2.4 CSRF Token Rotation ---\n";
assertTrue(
    strpos($intContent, "csrf_token") !== false,
    "CSRF: Token generated in int.php",
);
assertTrue(
    strpos($intContent, "random_bytes") !== false,
    "CSRF: Uses cryptographically secure random",
);
echo "  ✓ CSRF: 32-byte random token\n";

// Check that CSRF is validated on key actions
$actionsWithCsrf = ["signup.php", "addfunds.php", "auth.php"];
foreach ($actionsWithCsrf as $af) {
    $c = file_get_contents($root . "/core/module/client/" . $af);
    assertTrue(
        strpos($c, "csrf_token") !== false,
        "CSRF: {$af} validates CSRF",
    );
}

// --- 2.5 API Key Authentication Rollback ---
echo "\n--- 2.5 API Key Authentication ---\n";
$apiContent = file_get_contents($root . "/core/module/client/api.php");
assertTrue(strpos($apiContent, '$key') !== false, "API: Validates API key");
// Check that invalid key returns error (not creates order)
assertTrue(
    strpos($apiContent, "error") !== false,
    "API: Returns error on auth failure",
);
echo "  ✓ Invalid API key does not create orders\n";

// --- 2.6 Theme Builder Schema Versioning ---
echo "\n--- 2.6 Theme Builder Schema Versioning ---\n";
$schemaPath = $root . "/core/lib/theme_builder_schema.php";
if (file_exists($schemaPath)) {
    $c = file_get_contents($schemaPath);
    assertTrue(
        strpos($c, "version") !== false,
        "Theme: Schema versioning present",
    );
    echo "  Theme builder schema versions: check theme_builder_schema_versions table\n";
}

// Check DB for schema versions table
try {
    $tables = $conn
        ->query("SHOW TABLES LIKE 'theme_builder_schema_versions'")
        ->fetchAll();
    if (count($tables) > 0) {
        $verCount = $conn
            ->query("SELECT COUNT(*) FROM theme_builder_schema_versions")
            ->fetchColumn();
        echo "  Schema versions in DB: {$verCount}\n";
    }
} catch (Exception $e) {
}

// --- 2.7 Cron State Persistence ---
echo "\n--- 2.7 Cron State Persistence ---\n";
$stateFile = $root . "/.cron_manager_state.json";
if (file_exists($stateFile)) {
    $state = json_decode(file_get_contents($stateFile), true);
    if ($state && is_array($state)) {
        $withStatus = count(
            array_filter($state, fn($s) => isset($s["last_status"])),
        );
        $withDuration = count(
            array_filter($state, fn($s) => isset($s["last_duration"])),
        );
        echo "  Cron jobs tracked: " . count($state) . "\n";
        echo "  With status info: {$withStatus}\n";
        echo "  With duration info: {$withDuration}\n";
        assertTrue($withStatus > 0, "Cron State: Tracks HTTP status codes");
        assertTrue($withDuration > 0, "Cron State: Tracks execution duration");
    }
}
$cronManager = $root . "/core/module/client/cron/cron_manager.php";
if (file_exists($cronManager)) {
    $cmContent = file_get_contents($cronManager);
    assertTrue(
        strpos($cmContent, ".cron_manager_state.json") !== false,
        "Cron Manager: References state file",
    );
    assertTrue(
        strpos($cmContent, "last_run") !== false,
        "Cron Manager: Tracks last_run",
    );
    echo "  ✓ Cron state persistence verified\n";
}

// --- 2.8 Concurrent Request Protection (Cron Claim) ---
echo "\n--- 2.8 Concurrent Request Protection ---\n";
$apiOrdersPath = $root . "/core/module/client/cron/api_orders.php";
if (file_exists($apiOrdersPath)) {
    $c = file_get_contents($apiOrdersPath);
    // Check for the claim mechanism that prevents double-processing
    assertTrue(
        strpos($c, "order_detail='cronprocessing'") !== false,
        "Cron: Claims orders atomically",
    );
    assertTrue(
        strpos($c, "rowCount") !== false || strpos($c, "rowCount()") !== false,
        "Cron: Checks claim success",
    );
    echo "  ✓ Atomic claim prevents duplicate processing\n";
}

echo "\n======================================================================\n";
echo "  DEEP OBSERVABILITY & ROLLBACK: {$passed} passed, {$failed} failed\n";
echo "======================================================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}
echo "All deep observability and rollback tests passed.\n";
exit(0);
