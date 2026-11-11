<?php
/** Preserve custom price values while converting legacy floating-point storage. */
function migration_20261114_client_price_decimal(PDO $conn): void
{
    $q = $conn->query("SELECT DATA_TYPE, COLUMN_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients_price' AND COLUMN_NAME='service_price'");
    $column = $q->fetch(PDO::FETCH_ASSOC);
    if (!$column || !in_array(strtolower($column['DATA_TYPE']), ['float', 'double', 'decimal'], true)) throw new RuntimeException('Unsupported or missing client price column');
    if (strtolower($column['DATA_TYPE']) === 'decimal' && (int)$column['NUMERIC_PRECISION'] === 20 && (int)$column['NUMERIC_SCALE'] === 8) return;
    if ($column['EXTRA'] !== '' || $column['COLUMN_COMMENT'] !== '') throw new RuntimeException('Client price column has unexpected metadata; inspect it before retrying.');
    if ((int)$conn->query('SELECT COUNT(*) FROM clients_price WHERE ABS(service_price) >= 1000000000000 OR ABS(ROUND(service_price, 8)) >= 1000000000000')->fetchColumn() > 0) throw new RuntimeException('Client prices exceed DECIMAL(20,8); reconcile before migration');
    $default = $column['COLUMN_DEFAULT'];
    if ($default !== null && strtoupper((string)$default) !== 'NULL' && !is_numeric($default)) throw new RuntimeException('Unsupported client price default');
    $nullable = $column['IS_NULLABLE'] === 'YES';
    $defaultSql = ($default === null || strtoupper((string)$default) === 'NULL') ? ($nullable ? ' DEFAULT NULL' : '') : ' DEFAULT ' . $default;
    $unsigned = stripos($column['COLUMN_TYPE'], 'unsigned') !== false ? ' UNSIGNED' : '';
    $mode = (string)$conn->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $setMode = $conn->prepare('SET SESSION sql_mode=:mode');
    try {
        $setMode->execute(['mode' => $mode . ($mode === '' ? '' : ',') . 'STRICT_ALL_TABLES']);
        $conn->exec('ALTER TABLE clients_price MODIFY service_price DECIMAL(20,8)' . $unsigned . ($nullable ? ' NULL' : ' NOT NULL') . $defaultSql);
    } finally {
        $setMode->execute(['mode' => $mode]);
    }
}
