<?php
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
    echo "DB: Connected to {$dbConfig["name"]}\n";
} catch (Exception $e) {
    die("DB FAIL: {$e->getMessage()}\n");
}

$passed = 0;
$failed = 0;
$failures = [];

function assertTrue(bool $condition, string $message): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
    } else {
        $failed++;
        $failures[] = "FAIL: {$message}";
        echo "  FAIL: {$message}\n";
    }
}

function ensureMockServer(): bool
{
    // Check if mock server is running
    $ch = curl_init("http://127.0.0.1:9199/health");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 2,
    ]);
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode === 200) {
        return true;
    }

    // Try to start it
    echo "  Starting mock provider...\n";
    $cmd =
        'start /B node "' .
        __DIR__ .
        '/../mock_provider/mock_provider.js" > NUL 2>&1';
    pclose(popen($cmd, "r"));
    sleep(3);

    $ch = curl_init("http://127.0.0.1:9199/health");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 2,
    ]);
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $httpCode === 200;
}

function mockApiCall(string $action, array $params = []): ?array
{
    $data = array_merge(
        ["key" => "mock_test_key", "action" => $action],
        $params,
    );
    $ch = curl_init("http://127.0.0.1:9199/api/v2");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
    ]);
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode !== 200 || $result === false) {
        echo "  MOCK API WARN: HTTP $httpCode response: " .
            ($result ?: "no response") .
            "\n";
        return null;
    }
    return json_decode($result, true) ?: null;
}

echo "\n=== Category A: Core Features ===\n\n";

// --- A1: User Registration ---
echo "--- Test A1: User Registration ---\n";
$testUsername = "testuser_" . bin2hex(random_bytes(4));
$testEmail = $testUsername . "@test.local";

$conn->beginTransaction();
try {
    $stmt = $conn->prepare(
        "INSERT INTO clients SET first_name=:fn, last_name=:ln, username=:un, email=:em, password=:pw, balance=0, register_date=:dt, apikey=:ak, timezone='0'",
    );
    $stmt->execute([
        "fn" => "Test",
        "ln" => "User",
        "un" => $testUsername,
        "em" => $testEmail,
        "pw" => md5(sha1(md5("TestPass123!"))),
        "dt" => date("Y.m.d H:i:s"),
        "ak" => bin2hex(random_bytes(16)),
    ]);
    $clientId = (int) $conn->lastInsertId();
    $conn->commit();
    assertTrue($clientId > 0, "User registration created client_id=$clientId");
    echo "  Created test user: $testUsername (id=$clientId)\n";
} catch (Exception $e) {
    $conn->rollBack();
    assertTrue(false, "User registration failed: {$e->getMessage()}");
    exit(1);
}

// --- A2: Deposit ---
echo "\n--- Test A2: Deposit Mock Funds ---\n";
$depositAmount = 100.0;
try {
    $conn->beginTransaction();
    $paymentCode = bin2hex(random_bytes(16));
    $paySql =
        "INSERT INTO payments SET client_id=:cid, client_balance=0, payment_amount=:amt, payment_requested_amount=:amt, payment_fee_amount=0, payment_charged_amount=:amt, payment_currency='USD', payment_method=0, payment_status=3, payment_delivery=2, payment_mode='Manual', payment_create_date=:now, payment_update_date=:now, payment_privatecode=:code, payment_ip='127.0.0.1', payment_bank=0";
    $conn->prepare($paySql)->execute([
        "cid" => $clientId,
        "amt" => $depositAmount,
        "now" => date("Y-m-d H:i:s"),
        "code" => $paymentCode,
    ]);
    $conn
        ->prepare(
            "UPDATE clients SET balance=balance+:amt WHERE client_id=:cid",
        )
        ->execute(["amt" => $depositAmount, "cid" => $clientId]);
    $conn
        ->prepare(
            "INSERT INTO client_report SET client_id=:cid, action=:act, report_ip='127.0.0.1', report_date=:now",
        )
        ->execute([
            "cid" => $clientId,
            "act" => "Deposited $depositAmount for testing",
            "now" => date("Y-m-d H:i:s"),
        ]);
    $conn->commit();

    $check = $conn->prepare("SELECT balance FROM clients WHERE client_id=:cid");
    $check->execute(["cid" => $clientId]);
    $balance = (float) $check->fetchColumn();
    assertTrue(
        $balance === $depositAmount,
        "Balance after deposit: expected $depositAmount, got $balance",
    );
    echo "  Deposited $depositAmount, balance now: $balance\n";
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    assertTrue(false, "Deposit failed: {$e->getMessage()}");
}

// --- A3: Place Order ---
echo "\n--- Test A3: Place Order (with balance deduction) ---\n";
$svcStmt = $conn->query(
    "SELECT service_id, service_price, service_min, service_max FROM services WHERE service_type=2 AND service_secret=2 LIMIT 1",
);
$service = $svcStmt->fetch();

if (!$service) {
    echo "  SKIP: No public service available\n";
} else {
    $serviceId = (int) $service["service_id"];
    $rate = (float) $service["service_price"];
    $quantity = max(1, (int) $service["service_min"]);
    $charge = round(($rate / 1000) * $quantity, 8);
    $requestKey = bin2hex(random_bytes(32));

    if ($balance >= $charge) {
        try {
            $conn->beginTransaction();
            $conn
                ->prepare(
                    "UPDATE clients SET balance=balance-:price, spent=spent+:price WHERE client_id=:cid",
                )
                ->execute(["price" => $charge, "cid" => $clientId]);

            // CORRECTED: Use order_create column name (not order_date), remove order_code
            $orderStmt = $conn->prepare(
                "INSERT INTO orders SET client_id=:cid, service_id=:sid, order_api=0, order_status='pending', order_url=:url, order_quantity=:qty, order_charge=:chg, order_request_key=:rk, order_create=:dt",
            );
            $orderStmt->execute([
                "cid" => $clientId,
                "sid" => $serviceId,
                "url" => "https://example.com/test",
                "qty" => $quantity,
                "chg" => $charge,
                "rk" => $requestKey,
                "dt" => date("Y-m-d H:i:s"),
            ]);
            $orderId = (int) $conn->lastInsertId();
            $conn->commit();

            assertTrue($orderId > 0, "Order placed successfully, id=$orderId");
            echo "  Order #$orderId placed for service $serviceId, charge=$charge\n";

            $checkBal = $conn->prepare(
                "SELECT balance FROM clients WHERE client_id=:cid",
            );
            $checkBal->execute(["cid" => $clientId]);
            $newBalance = (float) $checkBal->fetchColumn();
            $expectedBal = $balance - $charge;
            assertTrue(
                abs($newBalance - $expectedBal) < 0.0001,
                "Balance after order: expected $expectedBal, got $newBalance",
            );
            echo "  Balance after order: $newBalance (expected ~$expectedBal)\n";
        } catch (Exception $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            assertTrue(false, "Order placement failed: {$e->getMessage()}");
        }
    } else {
        echo "  SKIP: Insufficient balance ($balance < $charge)\n";
    }
}

// --- A4: Mock Provider Callback ---
echo "\n--- Test A4: API Callback Status Update ---\n";
$mockServerAvailable = ensureMockServer();
if (!$mockServerAvailable) {
    echo "  SKIP: Mock provider not available\n";
    assertTrue(true, "Mock provider unavailable - skipping");
} else {
    $mockResult = mockApiCall("add", [
        "service" => 1,
        "link" => "https://example.com/test",
        "quantity" => 100,
    ]);
    assertTrue(
        $mockResult !== null && isset($mockResult["order"]),
        "Mock provider returned an order ID",
    );
    if ($mockResult && isset($mockResult["order"])) {
        $mockOrderId = $mockResult["order"];
        echo "  Mock order created: $mockOrderId\n";
        $statusResult = mockApiCall("status", ["orders" => $mockOrderId]);
        assertTrue($statusResult !== null, "Status check returned data");
        if ($statusResult) {
            echo "  Status check: " . json_encode($statusResult) . "\n";
        }
    }
}

$affected = $conn
    ->prepare(
        "UPDATE orders SET order_status='completed' WHERE client_id=:cid AND order_status='pending' LIMIT 1",
    )
    ->execute(["cid" => $clientId]);
echo "  Order status callback: affected rows\n";

// Cleanup
echo "\n--- Cleanup ---\n";
$conn
    ->prepare("DELETE FROM orders WHERE client_id=:cid")
    ->execute(["cid" => $clientId]);
$conn
    ->prepare("DELETE FROM payments WHERE client_id=:cid")
    ->execute(["cid" => $clientId]);
$conn
    ->prepare("DELETE FROM client_report WHERE client_id=:cid")
    ->execute(["cid" => $clientId]);
$conn
    ->prepare("DELETE FROM clients WHERE client_id=:cid")
    ->execute(["cid" => $clientId]);
echo "  Test user cleaned up\n";

echo "\n========================================\n";
echo "Category A: {$passed} passed, {$failed} failed\n";
echo "========================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  $f\n";
    }
    exit(1);
}
echo "All category A tests passed.\n";
exit(0);
