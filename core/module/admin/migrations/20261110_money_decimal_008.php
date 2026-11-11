<?php
/** Convert floating-point money columns to DECIMAL(20,8). Idempotent: skips columns that are already DECIMAL. */
function migration_20261110_money_decimal_008(PDO $conn): void
{
    $targets = [
        ['clients', 'balance'], ['clients', 'spent'], ['clients', 'debit_limit'],
        ['orders', 'order_charge'], ['orders', 'order_profit'],
        ['services', 'service_price'],
    ];
    $info = $conn->prepare(
        'SELECT DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    $changes = [];
    // Preflight every target before DDL, which commits independently in MySQL.
    foreach ($targets as [$table, $column]) {
        $info->execute(['t' => $table, 'c' => $column]);
        $row = $info->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException("Missing column {$table}.{$column}");
        if (!in_array(strtolower((string)$row['DATA_TYPE']), ['double', 'float'], true)) continue;
        if ($row['EXTRA'] !== '' || $row['COLUMN_COMMENT'] !== '') throw new RuntimeException("Unexpected definition for {$table}.{$column}");
        if ((int)$conn->query("SELECT COUNT(*) FROM `{$table}` WHERE ABS(`{$column}`) >= 1000000000000 OR ABS(ROUND(`{$column}`,8)) >= 1000000000000")->fetchColumn() > 0) {
            throw new RuntimeException("{$table}.{$column} contains values outside DECIMAL(20,8)");
        }
        $default = $row['COLUMN_DEFAULT'];
        if ($default !== null && strtoupper((string)$default) !== 'NULL' && !is_numeric($default)) throw new RuntimeException("Unsupported default for {$table}.{$column}");
        $changes[] = [$table, $column, $row];
    }
    $mode = (string)$conn->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $setMode = $conn->prepare('SET SESSION sql_mode=:mode');
    try {
        $setMode->execute(['mode' => $mode . ($mode === '' ? '' : ',') . 'STRICT_ALL_TABLES']);
        foreach ($changes as [$table, $column, $row]) {
            $nullable = $row['IS_NULLABLE'] === 'YES';
            $default = $row['COLUMN_DEFAULT'];
            $defaultSql = ($default === null || strtoupper((string)$default) === 'NULL')
                ? ($nullable ? ' DEFAULT NULL' : '') : ' DEFAULT ' . $default;
            $unsigned = stripos($row['COLUMN_TYPE'], 'unsigned') !== false ? ' UNSIGNED' : '';
            $conn->exec("ALTER TABLE `{$table}` MODIFY `{$column}` DECIMAL(20,8){$unsigned} " . ($nullable ? 'NULL' : 'NOT NULL') . $defaultSql);
            echo "Converted {$table}.{$column} to DECIMAL(20,8)\n";
        }
    } finally {
        $setMode->execute(['mode' => $mode]);
    }

    // Report (do not drop) CHECK constraints on clients: a balance >= 0 check blocks debit-limit accounts.
    $checks = $conn->query(
        "SELECT cc.CONSTRAINT_NAME, cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc
           JOIN information_schema.CHECK_CONSTRAINTS cc
             ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
          WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'clients' AND tc.CONSTRAINT_TYPE = 'CHECK'"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($checks as $check) {
        echo "NOTICE: clients CHECK {$check['CONSTRAINT_NAME']}: {$check['CHECK_CLAUSE']}\n";
    }
}
