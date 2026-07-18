<?php
declare(strict_types=1);

/**
 * Migration: add catalog and average-time indexes for the services page.
 *
 * Usage:
 *   php core/module/admin/migrations/services_page_performance_001.php --check
 *   php core/module/admin/migrations/services_page_performance_001.php --apply
 *
 * Exit codes:
 *   0 - success (or nothing to do on --check)
 *   1 - failure / duplicates found
 */

if (PHP_SAPI !== "cli") {
    echo "This script must be run from the CLI.\n";
    exit(1);
}

$checkFlag = in_array("--check", $argv, true);
$applyFlag = in_array("--apply", $argv, true);

if (!$checkFlag && !$applyFlag) {
    echo "Usage: php services_page_performance_001.php --check|--apply\n";
    exit(1);
}

// ---------------------------------------------------------------------------
// Database connection (mirror neworder_integrity_002.php pattern)
// ---------------------------------------------------------------------------
$configPath = __DIR__ . "/../../../../int/config.php";
if (!file_exists($configPath)) {
    echo "config.php not found.\n";
    exit(1);
}

$dbConfig = require $configPath;
if (!is_array($dbConfig) || empty($dbConfig["db"])) {
    echo "config.php must return an array with a 'db' key.\n";
    exit(1);
}

$db = $dbConfig["db"];

$dsn = sprintf(
    "mysql:host=%s;port=%d;dbname=%s;charset=%s",
    $db["host"] ?? "127.0.0.1",
    (int) ($db["port"] ?? 3306),
    $db["name"] ?? "",
    $db["charset"] ?? "utf8mb4",
);

try {
    $pdo = new PDO($dsn, $db["user"] ?? "", $db["pass"] ?? "", [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage() . "\n";
    exit(1);
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function migrationMessage(string $msg): void
{
    echo "[" . date("H:i:s") . "] " . $msg . "\n";
}

function migrationIndexExists(PDO $pdo, string $table, string $indexName): bool
{
    $stmt = $pdo->prepare(
        "SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table
           AND INDEX_NAME = :index
         LIMIT 1",
    );
    $stmt->execute(["table" => $table, "index" => $indexName]);
    return (bool) $stmt->fetchColumn();
}

function migrationCreateIndex(
    PDO $pdo,
    string $table,
    string $indexName,
    string $sql,
): void {
    migrationMessage("Creating index $indexName on $table ...");
    $pdo->exec($sql);
    migrationMessage("Index $indexName created.");
}

// ---------------------------------------------------------------------------
// Define indexes
// ---------------------------------------------------------------------------

$indexes = [
    [
        "name" => "idx_categories_catalog",
        "table" => "categories",
        "sql" =>
            "CREATE INDEX idx_categories_catalog ON categories (category_type, category_line, category_id)",
    ],
    [
        "name" => "idx_services_catalog",
        "table" => "services",
        "sql" =>
            "CREATE INDEX idx_services_catalog ON services (category_id, service_type, service_line, service_id)",
    ],
    [
        "name" => "uq_clients_service_client_service",
        "table" => "clients_service",
        "unique" => true,
        "duplicateCheck" =>
            "SELECT client_id, service_id, COUNT(*) AS row_count FROM clients_service GROUP BY client_id, service_id HAVING COUNT(*) > 1",
        "sql" =>
            "CREATE UNIQUE INDEX uq_clients_service_client_service ON clients_service (client_id, service_id)",
    ],
    [
        "name" => "uq_clients_category_client_category",
        "table" => "clients_category",
        "unique" => true,
        "duplicateCheck" =>
            "SELECT client_id, category_id, COUNT(*) AS row_count FROM clients_category GROUP BY client_id, category_id HAVING COUNT(*) > 1",
        "sql" =>
            "CREATE UNIQUE INDEX uq_clients_category_client_category ON clients_category (client_id, category_id)",
    ],
    [
        "name" => "idx_orders_service_status_id",
        "table" => "orders",
        "sql" =>
            "CREATE INDEX idx_orders_service_status_id ON orders (service_id, order_status, order_id)",
    ],
];

// ---------------------------------------------------------------------------
// Check phase
// ---------------------------------------------------------------------------

$allCreated = true;
$hasDuplicates = false;

foreach ($indexes as $index) {
    if (migrationIndexExists($pdo, $index["table"], $index["name"])) {
        migrationMessage("OK  - {$index["name"]} exists on {$index["table"]}.");
        continue;
    }

    $allCreated = false;

    if (isset($index["unique"]) && $index["unique"]) {
        migrationMessage(
            "CHECK - {$index["name"]} does not exist. Checking for duplicates ...",
        );
        $dupStmt = $pdo->query($index["duplicateCheck"]);
        $duplicates = $dupStmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($duplicates) > 0) {
            $hasDuplicates = true;
            migrationMessage(
                "ERROR - Duplicate rows found in {$index["table"]}:",
            );
            foreach ($duplicates as $dup) {
                $keys = [];
                foreach ($dup as $col => $val) {
                    $keys[] = "$col = $val";
                }
                echo "  " . implode(", ", $keys) . "\n";
            }
        }
    }

    if (!$checkFlag) {
        migrationMessage("MISSING - {$index["name"]} on {$index["table"]}.");
    }
}

if ($checkFlag) {
    if ($hasDuplicates) {
        echo "\nPlease resolve the duplicate mappings above before running --apply.\n";
        throw new Exception("Duplicate mappings detected");
    }
    if ($allCreated) {
        migrationMessage("All indexes already exist.");
        return;
    }
    echo "\nRun --apply to create missing indexes.\n";
    throw new Exception("Missing indexes, run with --apply");
}

// ---------------------------------------------------------------------------
// Apply phase
// ---------------------------------------------------------------------------

if ($applyFlag) {
    if ($hasDuplicates) {
        echo "\nDuplicate mappings detected. Please resolve them before applying.\n";
        throw new Exception("Duplicate mappings detected");
    }

    foreach ($indexes as $index) {
        if (migrationIndexExists($pdo, $index["table"], $index["name"])) {
            continue;
        }

        try {
            migrationCreateIndex(
                $pdo,
                $index["table"],
                $index["name"],
                $index["sql"],
            );
        } catch (PDOException $e) {
            migrationMessage("FAILED - {$index["name"]}: " . $e->getMessage());
            throw $e;
        }
    }

    migrationMessage("All indexes created successfully.");
    return;
}
