<?php
/** Only remove named indexes when their complete definitions match a retained index. */
function redundantIndexPairs(): array
{
    return [
        ['orders', 'client_id', 'idx_orders_client'],
        ['orders', 'api_orderid', 'idx_orders_api_orderid'],
        ['orders', 'idx_orders_created', 'idx_orders_create'],
        ['orders', 'idx_orders_flags', 'idx_orders_dripfeed_substype'],
        ['orders', 'idx_orders_status_created', 'idx_orders_status_create'],
        ['orders', 'idx_subs_parentid', 'idx_subscriptions_parentid'],
        ['payments', 'client_id', 'idx_payments_client'],
        ['subscription_logs', 'subscription_id', 'idx_sublog_subscription_id'],
        ['subscription_logs', 'subscription_id', 'idx_subscription_id'],
        ['subscription_logs', 'idx_sub_id_url', 'idx_subscription_post'],
    ];
}
function indexDefinition(PDO $conn, string $table, string $index): array
{
    $q = $conn->prepare('SELECT * FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND INDEX_NAME=:index ORDER BY SEQ_IN_INDEX');
    $q->execute(['table' => $table, 'index' => $index]);
    $definition = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $part = [];
        // MySQL and MariaDB expose index visibility under different names.
        foreach (['NON_UNIQUE', 'INDEX_TYPE', 'SEQ_IN_INDEX', 'COLUMN_NAME', 'SUB_PART', 'COLLATION', 'IS_VISIBLE', 'IGNORED'] as $field) {
            if (array_key_exists($field, $row)) $part[$field] = $row[$field];
        }
        $definition[] = $part;
    }
    return $definition;
}
/** Check the complete ordered key, uniqueness, prefix length, and visibility. */
function indexMatches(PDO $conn, string $table, string $index, array $columns, bool $unique, array $prefixes = []): bool
{
    $parts = indexDefinition($conn, $table, $index);
    if (count($parts) !== count($columns)) return false;
    foreach ($parts as $i => $part) {
        $expectedPrefix = $prefixes[$i] ?? null;
        $actualPrefix = $part['SUB_PART'] === null ? null : (int) $part['SUB_PART'];
        if ($part['COLUMN_NAME'] !== $columns[$i] || (int) $part['NON_UNIQUE'] !== ($unique ? 0 : 1)
            || $actualPrefix !== $expectedPrefix || (isset($part['IS_VISIBLE']) && $part['IS_VISIBLE'] !== 'YES')
            || (isset($part['IGNORED']) && $part['IGNORED'] !== 'NO')) return false;
    }
    return true;
}
function orderRequestColumnsReady(PDO $conn): bool
{
    $q = $conn->query("SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME IN ('client_id','order_request_key')");
    $columns = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $columns[$row['COLUMN_NAME']] = $row;
    return isset($columns['client_id'], $columns['order_request_key'])
        && $columns['client_id']['IS_NULLABLE'] === 'NO'
        && strtolower($columns['order_request_key']['DATA_TYPE']) === 'char'
        && (int) $columns['order_request_key']['CHARACTER_MAXIMUM_LENGTH'] === 64
        && $columns['order_request_key']['IS_NULLABLE'] === 'YES';
}
function clientPriceKeyColumnsReady(PDO $conn): bool
{
    return (int) $conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients_price' AND COLUMN_NAME IN ('client_id','service_id') AND IS_NULLABLE='NO'")->fetchColumn() === 2;
}
function paymentStatusDefinition(PDO $conn): ?array
{
    $q = $conn->query("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME='payment_status'");
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
function paymentStatusReady(PDO $conn): bool
{
    $column = paymentStatusDefinition($conn);
    return $column !== null && strtolower($column['COLUMN_TYPE']) === "enum('1','2','3','4')"
        && $column['IS_NULLABLE'] === 'NO' && trim((string) $column['COLUMN_DEFAULT'], "'") === '1';
}
function paymentBonusTypeDefinition(PDO $conn): ?array
{
    $q = $conn->query("SELECT DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments_bonus' AND COLUMN_NAME='bonus_type'");
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
function paymentBonusTypeReady(PDO $conn): bool
{
    $column = paymentBonusTypeDefinition($conn);
    if ($column === null || strtolower($column['COLUMN_TYPE']) !== "enum('1','2')" || $column['IS_NULLABLE'] !== 'NO' || trim((string) $column['COLUMN_DEFAULT'], "'") !== '2') return false;
    return (int) $conn->query("SELECT COUNT(*) FROM payments_bonus WHERE bonus_type NOT IN ('1','2') OR bonus_type IS NULL")->fetchColumn() === 0;
}
function redundantIndexesPresent(PDO $conn): bool
{
    foreach (redundantIndexPairs() as [$table, $keep, $candidate]) {
        $left = indexDefinition($conn, $table, $keep);
        $right = indexDefinition($conn, $table, $candidate);
        // Unknown/functional index definitions are never considered safe to remove.
        if ($left && $right && $left === $right && !in_array(null, array_column($left, 'COLUMN_NAME'), true)) return true;
    }
    return false;
}

/** Validate the payment snapshots used to bind and settle a gateway transaction. */
function gatewaySnapshotColumnsReady(PDO $conn, bool $allowMissing = false): bool
{
    $q = $conn->query("SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME IN ('payment_gateway_object_id','payment_credit_base','payment_bonus_base','payment_base_currency','payment_expected_minor')");
    $columns = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $columns[$row['COLUMN_NAME']] = $row;
    foreach (['payment_gateway_object_id','payment_credit_base','payment_bonus_base','payment_base_currency','payment_expected_minor'] as $name) {
        if (!isset($columns[$name])) { if ($allowMissing) continue; return false; }
        $c = $columns[$name]; $type = strtolower($c['DATA_TYPE']);
        if ($c['IS_NULLABLE'] !== 'YES') return false;
        if ($name === 'payment_gateway_object_id' && ($type !== 'varchar' || (int)$c['CHARACTER_MAXIMUM_LENGTH'] !== 255)) return false;
        if (($name === 'payment_credit_base' || $name === 'payment_bonus_base') && ($type !== 'decimal' || (int)$c['NUMERIC_PRECISION'] !== 20 || (int)$c['NUMERIC_SCALE'] !== 8)) return false;
        if ($name === 'payment_base_currency' && ($type !== 'char' || (int)$c['CHARACTER_MAXIMUM_LENGTH'] !== 3)) return false;
        if ($name === 'payment_expected_minor' && ($type !== 'bigint' || !str_contains(strtolower($c['COLUMN_TYPE']), 'unsigned'))) return false;
    }
    return true;
}

function paymentMethodVisibilityReady(PDO $conn, bool $allowMissing = false): bool
{
    $row = $conn->query("SELECT DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_methods' AND COLUMN_NAME='method_visible'")->fetch(PDO::FETCH_ASSOC);
    if ($row === false) return $allowMissing;
    return strtolower($row['DATA_TYPE']) === 'tinyint' && $row['IS_NULLABLE'] === 'NO' && trim((string)$row['COLUMN_DEFAULT'], "'") === '1';
}
function paymentMethodAuditReady(PDO $conn, bool $allowMissing = false): bool
{
    $engine = $conn->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_method_audit' AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
    if ($engine === false) {
        $exists = (int)$conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_method_audit'")->fetchColumn();
        return $allowMissing && $exists === 0;
    }
    if (strcasecmp((string)$engine, 'InnoDB') !== 0) return false;
    $q = $conn->query("SELECT COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_method_audit'");
    $columns = []; foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $columns[$row['COLUMN_NAME']]=$row;
    foreach (['id','method_id','admin_id','action','changes','ip_address','created_at'] as $name) if (!isset($columns[$name])) return false;
    foreach (['id' => 'int', 'admin_id' => 'int', 'changes' => 'text', 'created_at' => 'timestamp'] as $name => $type) {
        if (strtolower($columns[$name]['DATA_TYPE']) !== $type) return false;
    }
    foreach (['id', 'method_id', 'admin_id', 'action', 'created_at'] as $name) if ($columns[$name]['IS_NULLABLE'] !== 'NO') return false;
    foreach (['changes', 'ip_address'] as $name) if ($columns[$name]['IS_NULLABLE'] !== 'YES') return false;
    foreach (['method_id' => 50, 'action' => 50, 'ip_address' => 45] as $name => $length) {
        if (strtolower($columns[$name]['DATA_TYPE']) !== 'varchar' || (int)$columns[$name]['CHARACTER_MAXIMUM_LENGTH'] !== $length) return false;
    }
    if (!str_contains(strtolower($columns['id']['EXTRA']), 'auto_increment')) return false;
    return indexMatches($conn,'payment_method_audit','PRIMARY',['id'],true)
        && indexMatches($conn,'payment_method_audit','idx_method_id',['method_id'],false)
        && indexMatches($conn,'payment_method_audit','idx_admin_id',['admin_id'],false)
        && indexMatches($conn,'payment_method_audit','idx_created_at',['created_at'],false);
}

function orderCounterColumns(): array
{
    return ['order_quantity','dripfeed_id','subscriptions_id','dripfeed_runs','dripfeed_delivery','dripfeed_interval','dripfeed_totalquantity','order_start','order_finish','order_remains','subscriptions_posts','subscriptions_delivery','subscriptions_delay','subscriptions_min','subscriptions_max'];
}
function orderCounterColumnsReady(PDO $conn): bool
{
    $q=$conn->query("SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders'");
    $columns=[]; foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $columns[$row['COLUMN_NAME']]=strtolower($row['DATA_TYPE']);
    foreach (orderCounterColumns() as $name) if (($columns[$name] ?? '') !== 'bigint') return false;
    return true;
}

/** Builder writes rely on exact unique keys for draft, publication and history isolation. */
function builderLayoutIndexesReady(PDO $conn): bool
{
    foreach ([
        ['theme_layouts','idx_theme_page_status',['theme_name','page_slug','status']],
        ['theme_layout_versions','idx_theme_page_version',['theme_name','page_slug','version']],
        ['theme_builder_theme_settings','uq_builder_theme_settings_status',['theme_name','status']],
        ['theme_builder_theme_setting_versions','uq_builder_theme_setting_version',['theme_name','version']],
    ] as [$table,$index,$columns]) if (!indexMatches($conn,$table,$index,$columns,true)) return false;
    return true;
}
