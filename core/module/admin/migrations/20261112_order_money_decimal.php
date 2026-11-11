<?php
/** Convert order monetary amounts to fixed precision. Back up and rehearse on a copy first. */
function migration_20261112_order_money_decimal(PDO $conn): void
{
    $targets = ['api_charge', 'api_currencycharge', 'order_charge', 'order_profit', 'dripfeed_totalcharges'];
    $info = $conn->prepare("SELECT DATA_TYPE, COLUMN_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME=:column");
    $changes = [];
    // Preflight every column before making any DDL changes (MySQL DDL commits implicitly).
    foreach ($targets as $column) {
        $info->execute(['column' => $column]);
        $row = $info->fetch(PDO::FETCH_ASSOC);
        if (!$row || !in_array(strtolower($row['DATA_TYPE']), ['float', 'double', 'decimal'], true)) {
            throw new RuntimeException("Unsupported or missing monetary column orders.{$column}");
        }
        if (strtolower($row['DATA_TYPE']) === 'decimal' && (int) $row['NUMERIC_PRECISION'] === 20 && (int) $row['NUMERIC_SCALE'] === 8) continue;
        if ($row['EXTRA'] !== '' || $row['COLUMN_COMMENT'] !== '') throw new RuntimeException("Monetary column orders.{$column} has unexpected metadata; inspect it before retrying.");
        if ((int) $conn->query("SELECT COUNT(*) FROM orders WHERE ABS(`{$column}`) >= 1000000000000 OR ABS(ROUND(`{$column}`, 8)) >= 1000000000000")->fetchColumn() > 0) {
            throw new RuntimeException("orders.{$column} contains values outside DECIMAL(20,8)");
        }
        $default = $row['COLUMN_DEFAULT'];
        if ($default !== null && strtoupper((string) $default) !== 'NULL' && !is_numeric($default)) {
            throw new RuntimeException("Unsupported default for orders.{$column}");
        }
        $changes[$column] = $row;
    }
    $mode = (string)$conn->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $setMode = $conn->prepare('SET SESSION sql_mode=:mode');
    try {
        $setMode->execute(['mode' => $mode . ($mode === '' ? '' : ',') . 'STRICT_ALL_TABLES']);
    foreach ($changes as $column => $row) {
        $unsigned = stripos($row['COLUMN_TYPE'], 'unsigned') !== false ? ' UNSIGNED' : '';
        $nullable = $row['IS_NULLABLE'] === 'YES';
        $default = $row['COLUMN_DEFAULT'];
        $defaultSql = ($default === null || strtoupper((string) $default) === 'NULL')
            ? ($nullable ? ' DEFAULT NULL' : '') : ' DEFAULT ' . $default;
        $conn->exec("ALTER TABLE `orders` MODIFY `{$column}` DECIMAL(20,8){$unsigned} " . ($nullable ? 'NULL' : 'NOT NULL') . $defaultSql);
        echo "Converted orders.{$column} to DECIMAL(20,8)\n";
    }
    } finally {
        $setMode->execute(['mode' => $mode]);
    }
}
