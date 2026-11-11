<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
/** Convert whole-valued order counters without rounding or truncating historical data. */
function migration_20261116_order_counter_integers(PDO $conn): void
{
    $query=$conn->prepare("SELECT DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME=:name");
    $changes=[];
    foreach (orderCounterColumns() as $name) {
        $query->execute(['name'=>$name]); $row=$query->fetch(PDO::FETCH_ASSOC);
        if (!$row || !in_array(strtolower($row['DATA_TYPE']), ['bigint','int','mediumint','smallint','tinyint','float','double','decimal'], true)) throw new RuntimeException("Unsupported or missing order counter {$name}");
        if (strtolower($row['DATA_TYPE']) === 'bigint') continue;
        if ($row['EXTRA'] !== '' || $row['COLUMN_COMMENT'] !== '') throw new RuntimeException("Order counter {$name} has an unexpected definition");
        $bad=(int)$conn->query("SELECT COUNT(*) FROM orders WHERE `{$name}` IS NOT NULL AND (`{$name}` <> TRUNCATE(`{$name}`,0) OR ABS(`{$name}`) >= 9007199254740992)")->fetchColumn();
        if ($bad>0) throw new RuntimeException("Order counter {$name} contains fractional or unsafe values; reconcile before migration.");
        $default=$row['COLUMN_DEFAULT'];
        if ($default !== null && strtoupper((string)$default) !== 'NULL' && (!is_numeric($default) || floor((float)$default)!=(float)$default || abs((float)$default)>=9007199254740992)) throw new RuntimeException("Order counter {$name} has an unsupported default.");
        $changes[$name]=$row;
    }
    $mode=(string)$conn->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $setMode=$conn->prepare('SET SESSION sql_mode=:mode');
    try {
        $setMode->execute(['mode'=>$mode . ($mode === '' ? '' : ',') . 'STRICT_ALL_TABLES']);
        foreach ($changes as $name=>$row) {
            $unsigned=stripos($row['COLUMN_TYPE'],'unsigned')!==false ? ' UNSIGNED' : '';
            $nullable=$row['IS_NULLABLE']==='YES'; $default=$row['COLUMN_DEFAULT'];
            $defaultSql=($default===null || strtoupper((string)$default)==='NULL') ? ($nullable ? ' DEFAULT NULL' : '') : ' DEFAULT '.(string)(int)$default;
            $conn->exec("ALTER TABLE orders MODIFY `{$name}` BIGINT{$unsigned} ".($nullable ? 'NULL' : 'NOT NULL').$defaultSql);
        }
    } finally { $setMode->execute(['mode'=>$mode]); }
    if (!orderCounterColumnsReady($conn)) throw new RuntimeException('Order counter migration postcondition failed.');
}
