<?php
/**
 * Migration 20261206_orders_child_uniq_strict on a disposable database.
 * Needs DB_HOST, DB_USER, DB_PASS (a user that may create
 * royalpanel_backend_test_* databases). The database is dropped afterwards.
 * Run: php tests/backend/orders_child_uniq_test.php
 */
declare(strict_types=1);

foreach (['DB_HOST', 'DB_USER', 'DB_PASS'] as $field) {
    if (getenv($field) === false) throw new RuntimeException('Explicit test DB environment required');
}
$host = (string) getenv('DB_HOST');
if (strpbrk($host, ";\r\n") !== false) throw new RuntimeException('Invalid test host');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$server = new PDO('mysql:host=' . $host . ';charset=utf8mb4', (string) getenv('DB_USER'), (string) getenv('DB_PASS'), $options);
$name = 'royalpanel_backend_test_childuniq_' . bin2hex(random_bytes(6));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4");

$failures = 0;
function expect(bool $ok, string $label): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . "  {$label}\n";
    if (!$ok) $failures++;
}

/** Store a provider order id the way the crons and api_orders.php do. */
function storeProviderId(PDO $db, int $id, string $providerId): ?int
{
    try {
        $q = $db->prepare('UPDATE orders SET api_orderid = :orderid WHERE order_id = :id');
        $q->execute(['orderid' => $providerId, 'id' => $id]);
        return null;
    } catch (PDOException $e) {
        return (int) ($e->errorInfo[1] ?? 0);
    }
}

try {
    $db = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4', (string) getenv('DB_USER'), (string) getenv('DB_PASS'), $options);
    $db->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    // The orders columns involved, with the generated column as the old schema.sql defined it.
    $db->exec("CREATE TABLE orders (order_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, api_orderid INT NOT NULL DEFAULT 0, subscriptions_parentid INT DEFAULT NULL,
        idx_child_uniq varchar(128) GENERATED ALWAYS AS (case when `api_orderid` is not null and `api_orderid` <> 0 and `api_orderid` <> '' then concat(`subscriptions_parentid`,'_',`api_orderid`) else NULL end) STORED,
        UNIQUE KEY idx_subscription_child (idx_child_uniq)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec('INSERT INTO orders (subscriptions_parentid) VALUES (10), (10), (NULL), (11)');

    require_once __DIR__ . '/../../core/module/admin/migrations/20261206_orders_child_uniq_strict.php';

    expect(!ordersChildUniqReady($db), 'old expression is detected as not ready');
    // Checked before any non-strict session touches the table: MariaDB keeps the
    // SQL mode of the session that first opened it for generated-column evaluation.
    // MySQL can accept the legacy expression or report a different conversion
    // error. Always require a real change after migration, even if it worked here.
    $legacyResult = storeProviderId($db, 1, '8881');
    $maria = stripos($db->getAttribute(PDO::ATTR_SERVER_VERSION), 'MariaDB') !== false;
    expect($maria ? $legacyResult === 1292 : in_array($legacyResult, [null, 1292, 1366], true),
        'legacy expression reproduces MariaDB error 1292 or a known MySQL outcome');
    if ($legacyResult === null) $db->exec('UPDATE orders SET api_orderid = 0 WHERE order_id = 1');
    // Live data was written in non-strict mode, where the old expression only warned.
    $db->exec("SET SESSION sql_mode = ''");
    $db->exec('UPDATE orders SET api_orderid = 500 WHERE order_id = 4');
    $db->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

    ob_start();
    migration_20261206_orders_child_uniq_strict($db);
    migration_20261206_orders_child_uniq_strict($db);
    ob_end_clean();
    expect(ordersChildUniqReady($db), 'migration rebuilds the column and is idempotent');
    expect((string) $db->query('SELECT idx_child_uniq FROM orders WHERE order_id = 4')->fetchColumn() === '11_500', 'existing values are kept');

    expect(storeProviderId($db, 1, '8881') === null, 'provider id update succeeds under strict mode');
    expect((string) $db->query('SELECT idx_child_uniq FROM orders WHERE order_id = 1')->fetchColumn() === '10_8881', 'child key is computed');
    expect(storeProviderId($db, 2, '8881') === 1062, 'a second child of the same parent with the same provider id is rejected (1062)');
    expect(storeProviderId($db, 3, '8881') === null, 'orders without a subscription parent are unaffected');
    expect($db->query('SELECT idx_child_uniq FROM orders WHERE order_id = 2')->fetchColumn() === null, 'api_orderid 0 leaves the key NULL');

    // A database that never had the column gets it, unless duplicates exist.
    $db->exec('ALTER TABLE orders DROP KEY idx_subscription_child, DROP COLUMN idx_child_uniq');
    $db->exec('UPDATE orders SET api_orderid = 8881 WHERE order_id = 2');
    $message = '';
    try {
        ob_start();
        migration_20261206_orders_child_uniq_strict($db);
    } catch (RuntimeException $e) {
        $message = $e->getMessage();
    } finally {
        ob_end_clean();
    }
    expect(str_contains($message, 'parent 10 provider order 8881 x2') && ordersChildUniqColumn($db) === null, 'duplicates stop the migration before any change');
    $db->exec('UPDATE orders SET api_orderid = 8882 WHERE order_id = 2');
    ob_start();
    migration_20261206_orders_child_uniq_strict($db);
    ob_end_clean();
    expect(ordersChildUniqReady($db), 'missing column is added with its unique key');

    expect(ordersChildUniqComparesEmptyString("case when (`api_orderid` <> _utf8mb4\\'\\') then 1 end"), 'MySQL 8 stored form of the old expression is detected');
    $schema = (string) file_get_contents(__DIR__ . '/../../db/schema.sql');
    expect(preg_match('/`idx_child_uniq`[^\n]*/', $schema, $m) === 1 && !ordersChildUniqComparesEmptyString($m[0]), 'db/schema.sql defines the strict-safe expression');
} finally {
    $server->exec("DROP DATABASE IF EXISTS `{$name}`");
}
exit($failures === 0 ? 0 : 1);
