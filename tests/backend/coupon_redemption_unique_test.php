<?php
/**
 * Migration 20261205_coupon_redemption_unique on a disposable database.
 * Needs DB_HOST, DB_USER, DB_PASS (a user that may create
 * royalpanel_backend_test_* databases). The database is dropped afterwards.
 * Run: php tests/backend/coupon_redemption_unique_test.php
 */
declare(strict_types=1);

foreach (['DB_HOST', 'DB_USER', 'DB_PASS'] as $field) {
    if (getenv($field) === false) throw new RuntimeException('Explicit test DB environment required');
}
$host = (string) getenv('DB_HOST');
if (strpbrk($host, ";\r\n") !== false) throw new RuntimeException('Invalid test host');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$server = new PDO('mysql:host=' . $host . ';charset=utf8mb4', (string) getenv('DB_USER'), (string) getenv('DB_PASS'), $options);
$name = 'royalpanel_backend_test_coupon_' . bin2hex(random_bytes(6));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4");

$failures = 0;
function expect(bool $ok, string $label): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . "  {$label}\n";
    if (!$ok) $failures++;
}

try {
    $db = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4', (string) getenv('DB_USER'), (string) getenv('DB_PASS'), $options);
    $db->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    // The table as 20261204_coupon_lifecycle leaves it: a non-unique lookup key.
    $db->exec('CREATE TABLE kupon_kullananlar (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, uye_id INT NOT NULL, kuponadi VARCHAR(255) NOT NULL, tutar DOUBLE NOT NULL,
        created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_kupon_user_code (uye_id, kuponadi)) ENGINE=InnoDB DEFAULT CHARSET=latin1');
    $db->exec("INSERT INTO kupon_kullananlar (uye_id, kuponadi, tutar) VALUES (1, 'WELCOME', 5), (1, 'WELCOME', 5), (2, 'WELCOME', 5), (1, 'SPRING', 3)");

    require_once __DIR__ . '/../../core/module/admin/migrations/20261205_coupon_redemption_unique.php';
    require_once __DIR__ . '/../../core/module/admin/migrations/20261204_coupon_lifecycle.php';

    $message = '';
    try {
        ob_start();
        migration_20261205_coupon_redemption_unique($db);
    } catch (RuntimeException $e) {
        $message = $e->getMessage();
    } finally {
        ob_end_clean();
    }
    expect(str_contains($message, 'client 1 x2') && str_contains($message, 'Nothing was changed'), 'duplicate redemptions stop the migration with a clear message');
    expect((int) $db->query('SELECT COUNT(*) FROM kupon_kullananlar')->fetchColumn() === 4, 'no redemption rows are deleted');
    expect(indexMatches($db, 'kupon_kullananlar', 'idx_kupon_user_code', ['uye_id', 'kuponadi'], false) && !couponRedemptionUniqueReady($db), 'indexes unchanged after the refusal');

    $db->exec("DELETE FROM kupon_kullananlar WHERE uye_id = 1 AND kuponadi = 'WELCOME' ORDER BY id DESC LIMIT 1");
    ob_start();
    migration_20261205_coupon_redemption_unique($db);
    migration_20261205_coupon_redemption_unique($db);
    ob_end_clean();
    expect(couponRedemptionUniqueReady($db), 'unique key created after duplicates are resolved');
    expect(indexDefinition($db, 'kupon_kullananlar', 'idx_kupon_user_code') === [], 'old non-unique lookup key replaced, not duplicated');
    expect(couponLifecycleLookupKeyReady($db), '20261204 postcondition still satisfied by the unique key');

    $blocked = false;
    try {
        $db->exec("INSERT INTO kupon_kullananlar (uye_id, kuponadi, tutar) VALUES (2, 'WELCOME', 5)");
    } catch (PDOException $e) {
        $blocked = (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
    expect($blocked, 'database rejects a second redemption of the same coupon (1062)');
    $db->exec("INSERT INTO kupon_kullananlar (uye_id, kuponadi, tutar) VALUES (3, 'WELCOME', 5)");
    expect(true, 'a different client can still redeem it');
} finally {
    $server->exec("DROP DATABASE IF EXISTS `{$name}`");
}
exit($failures === 0 ? 0 : 1);
