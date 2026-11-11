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
    die("DB connection failed: {$e->getMessage()}\n");
}

$outputFile = __DIR__ . "/test_users.json";

if ($cleanup) {
    cleanupLoadTestData($conn, $outputFile);
    exit(0);
}

echo "=== Seeding Load Test Data ===\n\n";

// Get existing services for realistic order data
$services = $conn
    ->query("SELECT service_id, service_min, service_max, category_id FROM services LIMIT 20")
    ->fetchAll(PDO::FETCH_ASSOC);
if (empty($services)) {
    die("No services found in database. Please seed services first.\n");
}

// Get existing categories
$categories = $conn
    ->query("SELECT category_id FROM categories LIMIT 10")
    ->fetchAll(PDO::FETCH_COLUMN);
if (empty($categories)) {
    die("No categories found in database.\n");
}

$users = [];
$orderStatuses = ["pending", "processing", "inprogress", "completed", "cancelled", "partial"];
$now = date("Y-m-d H:i:s");

echo "Creating {$count} test users...\n";

$stmtUser = $conn->prepare(
    "INSERT INTO clients SET
     first_name=:fn, last_name=:ln, username=:un, email=:em,
     password=:pw, balance=:bal, register_date=NOW(), apikey=:ak,
     timezone='0', coustm_rate=0"
);

$stmtCat = $conn->prepare(
    "INSERT IGNORE INTO clients_category SET client_id=:cid, category_id=:catid"
);

for ($i = 0; $i < $count; $i++) {
    $uid = "perf_load_" . bin2hex(random_bytes(4));
    $password = "LoadTest123!";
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
    ]);

    $clientId = $conn->lastInsertId();

    // Enable visibility for a few categories
    $visibleCats = (array) array_rand(array_flip($categories), min(3, count($categories)));
    foreach ($visibleCats as $catId) {
        $stmtCat->execute(["cid" => $clientId, "catid" => $catId]);
    }

    // Add admin access for admin page testing
    $access = json_encode([
        "admin_access" => true,
        "users" => true,
        "orders" => true,
        "services" => true,
        "payments" => true,
        "tickets" => true,
        "subscriptions" => true,
        "dripfeed" => true,
        "reports" => true,
        "settings" => true,
    ]);
    $conn->prepare("UPDATE clients SET access=:acc WHERE client_id=:id")
        ->execute(["acc" => $access, "id" => $clientId]);

    // Create 2-5 orders per user
    $orderCount = rand(2, 5);
    for ($j = 0; $j < $orderCount; $j++) {
        $svc = $services[array_rand($services)];
        $qty = rand($svc["service_min"] ?: 10, min($svc["service_max"] ?: 1000, 1000));
        $charge = round($qty * (rand(1, 50) / 1000), 2);
        $status = $orderStatuses[array_rand($orderStatuses)];
        $conn->prepare(
            "INSERT INTO orders SET
             client_id=:cid, service_id=:sid, order_quantity=:qty,
             order_charge=:chg, order_url=:url, order_status=:st,
             order_create=:dt, last_check=:dt, order_where='loadtest'"
        )->execute([
            "cid" => $clientId,
            "sid" => $svc["service_id"],
            "qty" => $qty,
            "chg" => $charge,
            "url" => "https://example.com/loadtest/" . bin2hex(random_bytes(4)),
            "st" => $status,
            "dt" => $now,
        ]);
    }

    // Create ticket for some users
    if (rand(0, 1) === 0) {
        $conn->prepare(
            "INSERT INTO tickets SET
             client_id=:cid, ticket_subject=:sub, ticket_message=:msg,
             ticket_date=:dt, ticket_status='open'"
        )->execute([
            "cid" => $clientId,
            "sub" => "Load Test Ticket #" . bin2hex(random_bytes(3)),
            "msg" => "This is an automated load test ticket.",
            "dt" => $now,
        ]);
    }

    $users[] = [
        "username" => $uid,
        "password" => $password,
        "email" => $uid . "@loadtest.local",
        "api_key" => $apiKey,
        "client_id" => (int) $clientId,
        "balance" => (float) $balance,
    ];

    if (($i + 1) % 10 === 0) {
        echo "  Created " . ($i + 1) . " users...\n";
    }
}

// Write test users JSON for k6 scripts
file_put_contents(
    $outputFile,
    json_encode(["users" => $users, "created_at" => $now, "total" => count($users)], JSON_PRETTY_PRINT)
);

echo "\n=== Seed Complete ===\n";
echo "  Users created: " . count($users) . "\n";
chmod($outputFile, 0600);
echo "  Output file: {$outputFile}\n";
echo "  Password for all users: LoadTest123!\n";
echo "\nTo cleanup, run: php tests/load_testing/seed_data.php --cleanup\n";

/**
 * Cleanup all load test data.
 */
function cleanupLoadTestData(PDO $conn, string $outputFile): void {
    echo "=== Cleaning up load test data ===\n";

    // Load test users to delete
    $userIds = [];
    if (is_file($outputFile)) {
        $data = json_decode(file_get_contents($outputFile), true);
        if (!empty($data["users"])) {
            foreach ($data["users"] as $u) {
                $userIds[] = (int) $u["client_id"];
            }
        }
    }

    // Also find any perf_load_* users directly
    $stmt = $conn->query("SELECT client_id FROM clients WHERE username LIKE 'perf_load_%'");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $userIds[] = (int) $row["client_id"];
    }

    $userIds = array_unique($userIds);

    if (empty($userIds)) {
        echo "  No load test users found.\n";
    } else {
        $idList = implode(",", $userIds);
        $tables = ["orders", "tickets", "client_report", "clients_category", "clients_service", "payments"];
        foreach ($tables as $table) {
            $affected = $conn->exec("DELETE FROM {$table} WHERE client_id IN ({$idList})");
            echo "  Cleaned {$affected} rows from {$table}\n";
        }
        $affected = $conn->exec("DELETE FROM clients WHERE client_id IN ({$idList})");
        echo "  Deleted {$affected} test users\n";
    }

    if (is_file($outputFile)) {
        unlink($outputFile);
        echo "  Removed test_users.json\n";
    }

    echo "=== Cleanup complete ===\n";
}
