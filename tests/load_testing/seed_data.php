<?php
/**
 * Test Data Seeding Script for Load Testing
 *
 * Creates test users, orders, tickets, and service visibility records
 * for load testing scenarios. Outputs test_users.json for k6 scripts.
 *
 * Usage:
 *   php tests/load_testing/seed_data.php [count=50]
 *   php tests/load_testing/seed_data.php --cleanup
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !preg_match('/\Aroyalpanel_(?:backend_test|load_test)_[a-z0-9_]+\z/', (string)getenv('DB_NAME'))) {
    fwrite(STDERR, "Load fixtures require an explicitly named disposable royalpanel_load_test_* or royalpanel_backend_test_* database.\n");
    exit(1);
}
$root = dirname(__DIR__, 2);
require_once $root . '/core/lib/neworder_page.php';
$config = require $root . "/int/config.php";

// Parse arguments
$count = 50;
$cleanup = false;
for ($i = 1; $i < $argc; $i++) {
    if ($argv[$i] === "--cleanup") {
        $cleanup = true;
    } elseif (is_numeric($argv[$i])) {
        $count = (int) $argv[$i];
    }
}

try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
        $config["db"]["user"],
        $config["db"]["pass"],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
} catch (Exception $e) {
    throw new RuntimeException("Cannot connect to the fixture database", 0, $e);
}

if ($conn->query("SELECT DATABASE()")->fetchColumn() !== getenv('DB_NAME')) {
    throw new RuntimeException('Refusing an unexpected database');
}
$outputFile = __DIR__ . "/test_users.json";

if ($cleanup) {
    cleanupLoadTestData($conn, $outputFile);
    exit(0);
}

echo "=== Seeding Load Test Data ===\n\n";

// Get existing services for realistic order data
$services = $conn
    ->query("SELECT service_id, service_min, service_max, category_id FROM services WHERE service_api=0 LIMIT 20")
    ->fetchAll(PDO::FETCH_ASSOC);
if (empty($services)) {
    throw new RuntimeException("Seed a local service first");
}

// Get existing categories
$categories = $conn
    ->query("SELECT category_id FROM categories LIMIT 10")
    ->fetchAll(PDO::FETCH_COLUMN);
if (empty($categories)) {
    throw new RuntimeException("Seed a category first");
}

if ($count < 1 || is_file($outputFile)) {
    throw new RuntimeException('Use a positive count and clean up any previous fixtures before seeding');
}

$users = [];
$orderStatuses = ["pending", "processing", "inprogress", "completed", "canceled", "partial"];
$now = date("Y-m-d H:i:s");

echo "Creating {$count} test users...\n";

$conn->beginTransaction();
$stmtUser = $conn->prepare(
    "INSERT INTO clients SET
     first_name=:fn, last_name=:ln, username=:un, email=:em,
     password=:pw, balance=:bal, register_date=NOW(), apikey=:ak,
     timezone='0', coustm_rate=0, debit_limit=0, login_ip='', register_ip='127.0.0.1', referral_code=:ref"
);

$stmtCat = $conn->prepare(
    "INSERT IGNORE INTO clients_category SET client_id=:cid, category_id=:catid"
);

for ($i = 0; $i < $count; $i++) {
    $uid = "perf_load_" . bin2hex(random_bytes(4));
    $password = bin2hex(random_bytes(18));
    $hashedPw = password_hash($password, PASSWORD_BCRYPT);
    $apiKey = bin2hex(random_bytes(16));
    $balance = rand(100, 10000) / 10;

    $stmtUser->execute([
        "fn" => "Load",
        "ln" => "TestUser{$i}",
        "un" => $uid,
        "em" => $uid . "@loadtest.local",
        "pw" => $hashedPw,
        "bal" => $balance,
        "ak" => $apiKey,
        "ref" => bin2hex(random_bytes(8)),
    ]);

    $clientId = $conn->lastInsertId();

    // Enable visibility for a few categories
    $visibleCats = (array) array_rand(array_flip($categories), min(3, count($categories)));
    foreach ($visibleCats as $catId) {
        $stmtCat->execute(["cid" => $clientId, "catid" => $catId]);
    }

    // Create 2-5 orders per user
    $orderCount = rand(2, 5);
    for ($j = 0; $j < $orderCount; $j++) {
        $svc = $services[array_rand($services)];
        $minimum = max(1, (int)$svc["service_min"]);
        $qty = random_int($minimum, max($minimum, min((int)$svc["service_max"], 1000)));
        $charge = round($qty * (rand(1, 50) / 1000), 2);
        $status = $orderStatuses[array_rand($orderStatuses)];
        $url = "https://example.invalid/loadtest/" . bin2hex(random_bytes(4));
        $conn->prepare(
            "INSERT INTO orders SET
             client_id=:cid, service_id=:sid, order_quantity=:qty,
             order_charge=:chg, order_url=:url, order_url_norm=:normalized, order_status=:st,
             order_error='-', order_detail='{}', order_profit=0, order_extras='{}',
             order_create=NOW(), last_check=NOW(), order_where='site'"
        )->execute([
            "cid" => $clientId,
            "sid" => $svc["service_id"],
            "qty" => $qty,
            "chg" => $charge,
            "url" => $url,
            "normalized" => neworderNormalizeLink($url),
            "st" => $status,
        ]);
    }

    $orderId = (int)$conn->lastInsertId();

    // Always exercise the ticket path at least once.
    if ($i === 0 || rand(0, 1) === 0) {
        $conn->prepare(
            "INSERT INTO tickets SET
             client_id=:cid, subject=:sub, time=NOW(), lastupdate_time=NOW(), status='pending'"
        )->execute([
            "cid" => $clientId,
            "sub" => "Load Test Ticket #" . bin2hex(random_bytes(3)),
        ]);
        $conn->prepare("INSERT INTO ticket_reply SET ticket_id=?, client_id=?, support_team='', time=NOW(), message=?")
            ->execute([
                (int)$conn->lastInsertId(), $clientId, "Automated fixture ticket",
            ]);
    }

    $users[] = [
        "username" => $uid,
        "password" => $password,
        "email" => $uid . "@loadtest.local",
        "api_key" => $apiKey,
        "order_id" => $orderId,
        "service_id" => (int)$svc["service_id"],
        "client_id" => (int) $clientId,
        "balance" => (float) $balance,
    ];

    if (($i + 1) % 10 === 0) {
        echo "  Created " . ($i + 1) . " users...\n";
    }
}

// Publish credentials only after every synthetic record has been prepared.
$stream = fopen($outputFile, 'xb');
if (!$stream) throw new RuntimeException('Clean up previous test fixtures before seeding');
try {
    if (!chmod($outputFile, 0600)) throw new RuntimeException("Could not restrict fixture permissions");
    $json = json_encode(["users" => $users, "created_at" => $now, "total" => count($users)], JSON_THROW_ON_ERROR);
    if (fwrite($stream, $json) !== strlen($json)) throw new RuntimeException('Incomplete test fixture');
    fclose($stream);
    $conn->commit();
} catch (Throwable $e) {
    if (is_resource($stream)) fclose($stream);
    unlink($outputFile);
    throw $e;
}

echo "\n=== Seed Complete ===\n";
echo "  Users created: " . count($users) . "\n";
echo "  Output file: {$outputFile}\n";
echo "\nTo cleanup, run: php tests/load_testing/seed_data.php --cleanup\n";

/**
 * Cleanup all load test data.
 */
function cleanupLoadTestData(PDO $conn, string $outputFile): void {
    echo "=== Cleaning up load test data ===\n";

    $conn->beginTransaction();
    $userIds = $conn->query("SELECT client_id FROM clients
        WHERE username REGEXP '^perf_load_[0-9a-f]{8}$' AND email=CONCAT(username,'@loadtest.local') FOR UPDATE")
        ->fetchAll(PDO::FETCH_COLUMN);

    if (empty($userIds)) {
        echo "  No load test users found.\n";
    } else {
        $idList = implode(",", $userIds);
        $tables = ["orders", "ticket_reply", "tickets", "client_report", "clients_category", "clients_service", "payments"];
        foreach ($tables as $table) {
            $affected = $conn->exec("DELETE FROM {$table} WHERE client_id IN ({$idList})");
            echo "  Cleaned {$affected} rows from {$table}\n";
        }
        $affected = $conn->exec("DELETE FROM clients WHERE client_id IN ({$idList})");
        echo "  Deleted {$affected} test users\n";
    }

    $conn->commit();
    if (is_file($outputFile)) {
        unlink($outputFile);
        echo "  Removed test_users.json\n";
    }

    echo "=== Cleanup complete ===\n";
}
