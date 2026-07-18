<?php
/**
 * Standalone Migration Runner - Command Line Version
 * Run with: php core/module/admin/migrations/run_migration_cli.php
 */

if (PHP_SAPI !== 'cli') {
    die("This script can only be run from the command line.\n");
}

// Ensure nested migrations run in apply mode
$argv = ['run_migration_cli.php', '--apply'];
$_SERVER['argv'] = $argv;

define('PATH', realpath(__DIR__ . '/../../../..'));

// Ensure PATH is loaded correctly
if (!file_exists(PATH . '/int/config.php')) {
    die("Error: Config file not found at " . PATH . "/int/config.php\n");
}

$config = require PATH . '/int/config.php';

$db_host = $config['db']['host'] ?? 'localhost';
$db_name = $config['db']['name'] ?? 'chung_royalpanel';
$db_user = $config['db']['user'] ?? 'root';
$db_pass = $config['db']['pass'] ?? '';

try {
    $conn = new PDO(
        "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    echo "Connected to database successfully!\n\n";

    // Ensure schema_migrations table exists
    $conn->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        migration_name VARCHAR(255) NOT NULL UNIQUE,
        executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Get all migration files
    $migrationsDir = __DIR__;
    $files = glob($migrationsDir . '/*.php');
    sort($files);

    foreach ($files as $file) {
        $migrationFileName = basename($file);
        if ($migrationFileName === 'run_migration_cli.php') {
            continue;
        }

        // Check if migration has already run
        $stmt = $conn->prepare("SELECT COUNT(*) FROM schema_migrations WHERE migration_name = :name");
        $stmt->execute(['name' => $migrationFileName]);
        if ((int)$stmt->fetchColumn() > 0) {
            continue; // Already executed
        }

        echo "Running migration: $migrationFileName...\n";

        // Execute migration
        try {
            require $file;

            // If the migration defined a function, call it
            $funcName = 'migration_' . pathinfo($migrationFileName, PATHINFO_FILENAME);
            if (function_exists($funcName)) {
                $funcName($conn);
            }

            // Record execution
            $ins = $conn->prepare("INSERT INTO schema_migrations (migration_name) VALUES (:name)");
            $ins->execute(['name' => $migrationFileName]);

            echo "[OK] Applied $migrationFileName\n\n";
        } catch (Exception $e) {
            echo "[FAIL] Migration $migrationFileName failed: " . $e->getMessage() . "\n";
            exit(1);
        }
    }

    echo "\n[MIGRATIONS RUN COMPLETED]\n";

} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage() . "\n";
    exit(1);
}
