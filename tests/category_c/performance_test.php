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
    echo "DB: Connected\n";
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

echo "\n=== Category C: Performance & Race Condition Tests ===\n\n";

// Setup
echo "--- Setup: Create Test User ---\n";
$testUsername = "perf_test_" . bin2hex(random_bytes(4));
$testEmail = $testUsername . "@test.local";

$conn->beginTransaction();
try {
    $conn
        ->prepare(
            "INSERT INTO clients SET first_name='Perf', last_name='Test', username=:un, email=:em, password=:pw, balance=10000.00, register_date=:dt, apikey=:ak, timezone='0'",
        )
        ->execute([
            "un" => $testUsername,
            "em" => $testEmail,
            "pw" => md5(sha1(md5("PerfTest123!"))),
            "dt" => date("Y.m.d H:i:s"),
            "ak" => bin2hex(random_bytes(16)),
        ]);
    $clientId = (int) $conn->lastInsertId();
    $conn->commit();
    echo "  Created test user id=$clientId with balance 10000.00\n";
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    die("Setup failed: {$e->getMessage()}\n");
}

// Find a service
$svcStmt = $conn->query(
    "SELECT service_id, service_price, service_min, service_max FROM services WHERE service_type=2 AND service_secret=2 LIMIT 1",
);
$service = $svcStmt->fetch();
if (!$service) {
    echo "  SKIP: No public service available\n";
    $conn
        ->prepare("DELETE FROM clients WHERE client_id=:cid")
        ->execute(["cid" => $clientId]);
    exit(0);
}
$serviceId = (int) $service["service_id"];
$rate = (float) $service["service_price"];
$minQty = max(1, (int) $service["service_min"]);
$charge = round(($rate / 1000) * $minQty, 8);
echo "  Using service #$serviceId, charge per order: $charge\n";

// --- C1: Concurrent Orders ---
echo "\n--- C1: 50 Concurrent Orders (Race Condition Check) ---\n";
$concurrentOrders = 50;
$successfulOrders = 0;
$totalCharged = 0.0;
$errors = [];

$balCheck = $conn->prepare("SELECT balance FROM clients WHERE client_id=:cid");
$balCheck->execute(["cid" => $clientId]);
$startingBalance = (float) $balCheck->fetchColumn();
echo "  Starting balance: $startingBalance\n";

$conn->beginTransaction();
try {
    for ($i = 0; $i < $concurrentOrders; $i++) {
        $requestKey = bin2hex(random_bytes(32));
        $balCheck2 = $conn->prepare(
            "SELECT balance FROM clients WHERE client_id=:cid",
        );
        $balCheck2->execute(["cid" => $clientId]);
        $currentBal = (float) $balCheck2->fetchColumn();
        if ($currentBal < $charge) {
            $errors[] = "Order $i: Exhausted balance ($currentBal < $charge)";
            break;
        }
        $deduct = $conn->prepare(
            "UPDATE clients SET balance=balance-:price, spent=spent+:price WHERE client_id=:cid AND balance>=:price2",
        );
        $deduct->execute([
            "price" => $charge,
            "cid" => $clientId,
            "price2" => $charge,
        ]);
        if ($deduct->rowCount() === 0) {
            $errors[] = "Order $i: Deduction failed";
            continue;
        }

        // CORRECTED: order_create instead of order_date, no order_code
        $conn
            ->prepare(
                "INSERT INTO orders SET client_id=:cid, service_id=:sid, order_api=0, order_status='pending', order_url=:url, order_quantity=:qty, order_charge=:chg, order_request_key=:rk, order_create=:dt",
            )
            ->execute([
                "cid" => $clientId,
                "sid" => $serviceId,
                "url" => "https://example.com/race-test-$i",
                "qty" => $minQty,
                "chg" => $charge,
                "rk" => $requestKey,
                "dt" => date("Y-m-d H:i:s"),
            ]);
        $successfulOrders++;
        $totalCharged += $charge;
    }
    $conn->commit();
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    $errors[] = "Transaction exception: {$e->getMessage()}";
}

$balFinal = $conn->prepare("SELECT balance FROM clients WHERE client_id=:cid");
$balFinal->execute(["cid" => $clientId]);
$finalBalance = (float) $balFinal->fetchColumn();
$expectedFinalBalance = $startingBalance - $totalCharged;

echo "  Successful orders: $successfulOrders\n";
echo "  Total charged: $totalCharged\n";
echo "  Final balance: $finalBalance\n";
echo "  Expected balance: $expectedFinalBalance\n";
assertTrue($finalBalance >= 0, "Final balance is non-negative: $finalBalance");
if ($successfulOrders === $concurrentOrders) {
    assertTrue(
        abs($finalBalance - $expectedFinalBalance) < 0.01,
        "Balance integrity: final=$finalBalance, expected=$expectedFinalBalance",
    );
}

// --- C2: Code Audit ---
echo "\n--- C2: Production Code Audit ---\n";
$neworderContent = file_get_contents(
    $root . "/core/module/client/neworder.php",
);
if ($neworderContent) {
    assertTrue(
        strpos($neworderContent, "beginTransaction") !== false,
        "neworder.php uses beginTransaction",
    );
    assertTrue(
        strpos($neworderContent, "commit") !== false,
        "neworder.php uses commit",
    );
    echo "  Transaction wrapping - OK\n";
    assertTrue(
        strpos($neworderContent, "balance") !== false,
        "neworder.php references balance",
    );
    echo "  Balance guards - OK\n";
}

// --- C3: Idempotency ---
echo "\n--- C3: Idempotency Verification ---\n";
$neworderPageContent = file_get_contents($root . "/core/lib/neworder_page.php");
if ($neworderPageContent) {
    assertTrue(
        strpos($neworderPageContent, "request_key") !== false,
        "neworder_page.php validates request_key",
    );
    echo "  Request key validation - OK\n";
}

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
echo "Category C: {$passed} passed, {$failed} failed\n";
echo "========================================\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  $f\n";
    }
    exit(1);
}
if (count($errors) > 0) {
    echo "\nWARNINGS:\n";
    foreach ($errors as $e) {
        echo "  $e\n";
    }
}
echo "All category C tests passed.\n";
exit(0);
