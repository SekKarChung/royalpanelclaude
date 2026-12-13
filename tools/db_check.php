<?php
/**
 * Database connection check for start_royalpanel.ps1.
 * Uses the same configuration as the app (int/config.php, which reads .env).
 * Prints "DB CONNECTED SUCCESSFULLY" and exits 0, or exits 1 with the reason.
 * Run: php tools/db_check.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$config = require __DIR__ . '/../int/config.php';
$db = $config['db'];
try {
    $conn = new PDO(
        'mysql:host=' . $db['host'] . ';dbname=' . $db['name'] . ';charset=' . $db['charset'],
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
    );
    $conn->query('SELECT 1');
    echo "DB CONNECTED SUCCESSFULLY ({$db['name']} on {$db['host']})\n";
    exit(0);
} catch (PDOException $e) {
    fwrite(STDERR, 'DB CONNECTION FAILED: ' . $e->getMessage() . "\n");
    exit(1);
}
