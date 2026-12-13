<?php
/**
 * Make orders.idx_child_uniq safe under strict SQL mode.
 *
 * The generated column used to compare the integer api_orderid with ''. Under
 * STRICT_TRANS_TABLES (the MySQL 8 and MariaDB default) that comparison raises
 * error 1292 "Truncated incorrect DECIMAL value: ''", so every UPDATE that
 * stored a provider order id failed after the order had already been sent to
 * the provider. For an integer, `<> ''` meant the same as `<> 0`, so dropping
 * it leaves every stored value unchanged and cannot create new duplicates.
 *
 * The column (and its unique key idx_subscription_child) stops a subscription
 * parent from getting two child orders for the same provider order id.
 * Databases that never had the column get it here; if they already hold such
 * duplicates the migration stops and changes nothing, so an admin can review
 * them first.
 *
 * Runner: core/module/admin/migrations/run_migration_cli.php
 */
require_once __DIR__ . '/index_cleanup_helpers.php';

const ORDERS_CHILD_UNIQ_EXPRESSION = "case when `api_orderid` is not null and `api_orderid` <> 0 then concat(`subscriptions_parentid`,'_',`api_orderid`) else NULL end";

function ordersChildUniqColumn(PDO $conn): ?array
{
    $q = $conn->query("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, GENERATION_EXPRESSION, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='idx_child_uniq'");
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** True when a generated-column expression still compares a value with an empty string literal. */
function ordersChildUniqComparesEmptyString(string $expression): bool
{
    // MariaDB stores '' ; MySQL 8 stores _utf8mb4\'\' (with optional spaces).
    return (bool) preg_match("/<>\\s*(_[a-z0-9]+)?\\s*\\\\?'\\\\?'/i", $expression);
}

function ordersChildUniqReady(PDO $conn): bool
{
    $column = ordersChildUniqColumn($conn);
    if ($column === null) return false;
    $expression = (string) ($column['GENERATION_EXPRESSION'] ?? '');
    $extra = (string) $column['EXTRA'];
    $stored = stripos($extra, 'STORED') !== false || stripos($extra, 'PERSISTENT') !== false;
    if ($expression === '' || !$stored) return false;
    if (ordersChildUniqComparesEmptyString($expression)) return false;
    return indexMatches($conn, 'orders', 'idx_subscription_child', ['idx_child_uniq'], true);
}

/** [parent_id, api_orderid, count] for subscription children sharing one provider order id. */
function ordersChildUniqDuplicates(PDO $conn, int $limit = 20): array
{
    $q = $conn->query('SELECT subscriptions_parentid, api_orderid, COUNT(*) AS n FROM orders WHERE subscriptions_parentid IS NOT NULL AND api_orderid <> 0 GROUP BY subscriptions_parentid, api_orderid HAVING COUNT(*) > 1 ORDER BY n DESC LIMIT ' . max(1, $limit));
    return $q->fetchAll(PDO::FETCH_NUM);
}

function migration_20261206_orders_child_uniq_strict(PDO $conn): void
{
    if (ordersChildUniqReady($conn)) {
        echo "[OK] orders.idx_child_uniq is strict-mode safe\n";
        return;
    }
    $definition = 'varchar(128) GENERATED ALWAYS AS (' . ORDERS_CHILD_UNIQ_EXPRESSION . ') STORED';
    $column = ordersChildUniqColumn($conn);
    $hasKey = indexDefinition($conn, 'orders', 'idx_subscription_child') !== [];
    if ($hasKey && !indexMatches($conn, 'orders', 'idx_subscription_child', ['idx_child_uniq'], true)) {
        throw new RuntimeException('orders.idx_subscription_child has an unexpected definition; inspect it before retrying.');
    }
    if ($column === null) {
        $duplicates = ordersChildUniqDuplicates($conn);
        if ($duplicates) {
            $sample = implode(', ', array_map(static fn(array $d): string => "parent {$d[0]} provider order {$d[1]} x{$d[2]}", array_slice($duplicates, 0, 5)));
            throw new RuntimeException(
                'Some subscription orders share a provider order id (' . $sample . '). Nothing was changed. '
                . 'Review them with: SELECT subscriptions_parentid, api_orderid, COUNT(*) FROM orders WHERE subscriptions_parentid IS NOT NULL AND api_orderid <> 0 '
                . 'GROUP BY subscriptions_parentid, api_orderid HAVING COUNT(*) > 1; then resolve them before retrying.'
            );
        }
        $sql = "ALTER TABLE `orders` ADD COLUMN `idx_child_uniq` {$definition}";
    } else {
        if ($column['GENERATION_EXPRESSION'] === null || $column['GENERATION_EXPRESSION'] === '') {
            throw new RuntimeException('orders.idx_child_uniq exists but is not a generated column; inspect it before retrying.');
        }
        // Same values for every row (int <> '' == int <> 0), so the unique key stays valid.
        $sql = "ALTER TABLE `orders` MODIFY `idx_child_uniq` {$definition}";
    }
    if (!$hasKey) $sql .= ', ADD UNIQUE KEY `idx_subscription_child` (`idx_child_uniq`)';
    $conn->exec($sql);
    if (!ordersChildUniqReady($conn)) {
        throw new RuntimeException('orders.idx_child_uniq was not rebuilt as expected.');
    }
    echo "[OK] orders.idx_child_uniq rebuilt without the empty-string comparison\n";
}
