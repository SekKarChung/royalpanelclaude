<?php

putenv('APP_ENV=development');

define('PATH', dirname(__DIR__, 2));
define('URL', 'http://127.0.0.1:8080');
define('ADMIN_URL', 'admin');

require_once PATH . '/core/lib/autoload.php';
require_once PATH . '/core/lib/Database.php';

$config = require PATH . '/int/config.php';
$pdo = new PDO(
    "mysql:host=" . $config["db"]["host"] . ";dbname=" . $config["db"]["name"] . ";charset=" . $config["db"]["charset"],
    $config["db"]["user"],
    $config["db"]["pass"],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$clientRow = $pdo->query("SELECT client_id, auth_version FROM clients WHERE client_id = 27")->fetch();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION['neira_userid'] = 27;
$_SESSION['neira_adminlogin'] = 1;
$_SESSION['neira_userlogin'] = 1;
$_SESSION['auth_version'] = (int) ($clientRow['auth_version'] ?? 1);

require_once PATH . '/int/int.php';

// Verify user is logged in as admin
if (!$user || empty($user['access']['admin_access'])) {
    fwrite(STDERR, "Admin user 27 not loaded properly\n");
    exit(1);
}

// Test 1: Refill controller
$route = [0 => 'admin', 1 => 'refill'];
ob_start();
require PATH . '/core/module/admin/refill.php';
$refillOutput = ob_get_clean();

// Check if template rendered
if (strpos($refillOutput, 'Refill') === false) {
    fwrite(STDERR, "Refill page did not render expected content\n");
    exit(1);
}
echo "PASS: /admin/refill loaded successfully (" . strlen($refillOutput) . " bytes)\n";

// Test 2: Broadcasts controller
$route = [0 => 'admin', 1 => 'broadcasts'];
ob_start();
require PATH . '/core/module/admin/broadcasts.php';
$broadcastsOutput = ob_get_clean();

if (strpos($broadcastsOutput, 'Broadcast') === false && strpos($broadcastsOutput, 'broadcast') === false) {
    fwrite(STDERR, "Broadcasts page did not render expected content\n");
    exit(1);
}
echo "PASS: /admin/broadcasts loaded successfully (" . strlen($broadcastsOutput) . " bytes)\n";

// Clean up any compiled Twig cache from tests
$cacheDir = PATH . '/core/temp/cache';
if (is_dir($cacheDir)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cacheDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        if ($file->isFile() && $file->getFilename() !== '.gitkeep') {
            @unlink($file->getPathname());
        } elseif ($file->isDir()) {
            @rmdir($file->getPathname());
        }
    }
}

echo "ALL ADMIN PAGES ACCESS TESTS PASSED\n";
