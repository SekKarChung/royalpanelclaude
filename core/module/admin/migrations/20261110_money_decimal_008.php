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
        'SELECT DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    foreach ($targets as [$table, $column]) {
        $info->execute(['t' => $table, 'c' => $column]);
        $row = $info->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException("Missing column {$table}.{$column}");
        }
        if (!in_array(strtolower((string) $row['DATA_TYPE']), ['double', 'float'], true)) {
            continue;
        }
        $max = $conn->query("SELECT MAX(ABS(`{$column}`)) FROM `{$table}`")->fetchColumn();
        if ($max !== null && (float) $max >= 1.0e11) {
            throw new RuntimeException("{$table}.{$column} holds a value too large for DECIMAL(20,8)");
        }
        $nullable = $row['IS_NULLABLE'] === 'YES';
        $default = $row['COLUMN_DEFAULT'];
        if ($default === null || strtoupper((string) $default) === 'NULL') {
            $defaultSql = $nullable ? ' DEFAULT NULL' : '';
        } else {
            $defaultSql = ' DEFAULT ' . (is_numeric($default) ? $default : '0');
        }
        $conn->exec("ALTER TABLE `{$table}` MODIFY `{$column}` DECIMAL(20,8) " . ($nullable ? 'NULL' : 'NOT NULL') . $defaultSql);
        echo "Converted {$table}.{$column} to DECIMAL(20,8)\n";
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
