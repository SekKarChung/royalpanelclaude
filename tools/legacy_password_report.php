<?php
/**
 * Finds accounts still stored with a legacy unsalted MD5-style password hash.
 * Those hashes upgrade to bcrypt only when the user logs in, so dormant accounts
 * stay crackable if the database ever leaks.
 *
 *   php tools/legacy_password_report.php             # report only (default)
 *   php tools/legacy_password_report.php --invalidate --inactive-days=90
 *       Replaces the hash of legacy accounts that have not logged in for N days
 *       with an unusable random bcrypt hash. Those users must use "forgot
 *       password". Active users are never touched. Back up the DB first.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/project_paths.php';
$appRoot = royalpanelApplicationRoot();
chdir($appRoot);

$invalidate = in_array('--invalidate', $argv, true);
$days = 90;
foreach ($argv as $arg) {
    if (preg_match('/^--inactive-days=(\d+)$/', $arg, $m)) {
        $days = max(1, (int) $m[1]);
    }
}

$config = require $appRoot . '/int/config.php';
$pdo = new PDO(
    "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset=utf8mb4",
    $config['db']['user'],
    $config['db']['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$legacy = "password REGEXP '^[0-9a-fA-F]{32}$'";
$total = (int) $pdo->query("SELECT COUNT(*) FROM clients WHERE {$legacy}")->fetchColumn();
$cutoff = date('Y-m-d H:i:s', time() - $days * 86400);

$stale = $pdo->prepare(
    "SELECT COUNT(*) FROM clients WHERE {$legacy} AND (login_date IS NULL OR login_date < :cutoff)"
);
$stale->execute(['cutoff' => $cutoff]);
$staleCount = (int) $stale->fetchColumn();

echo "Accounts with legacy hashes:            {$total}\n";
echo "  of which inactive for {$days}+ days:     {$staleCount}\n";

if (!$invalidate) {
    echo "Report only. Re-run with --invalidate to lock the inactive ones.\n";
    exit(0);
}

$ids = $pdo->prepare(
    "SELECT client_id FROM clients WHERE {$legacy} AND (login_date IS NULL OR login_date < :cutoff)"
);
$ids->execute(['cutoff' => $cutoff]);
$update = $pdo->prepare('UPDATE clients SET password = :p WHERE client_id = :id AND ' . $legacy);
$done = 0;
foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $update->execute(['p' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'id' => $id]);
    $done += $update->rowCount();
}
echo "Invalidated {$done} inactive legacy account(s).\n";
