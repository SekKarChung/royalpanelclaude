<?php

function migration_20260713_currency_catalogue_001(PDO $conn): void
{
    require_once __DIR__ . '/../../../lib/currency.php';

    $columns = [];
    foreach ($conn->query('SHOW COLUMNS FROM currency')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $columns[$column['Field']] = true;
    }
    if (!isset($columns['display_name'])) {
        $conn->exec("ALTER TABLE currency ADD COLUMN display_name VARCHAR(255) NULL AFTER name");
    }
    if (!isset($columns['numeric_code'])) {
        $conn->exec("ALTER TABLE currency ADD COLUMN numeric_code VARCHAR(3) NULL AFTER display_name");
    }
    if (!isset($columns['rate_updated_at'])) {
        $conn->exec("ALTER TABLE currency ADD COLUMN rate_updated_at DATETIME NULL AFTER inverse_value");
    }

    $conn->exec("UPDATE currency SET name=UPPER(TRIM(name)), display_name=COALESCE(NULLIF(display_name,''),UPPER(TRIM(name)))");
    $duplicateCount = (int) $conn->query("SELECT COUNT(*) FROM (SELECT name FROM currency GROUP BY name HAVING COUNT(*) > 1) d")->fetchColumn();
    if ($duplicateCount > 0) {
        throw new RuntimeException('Duplicate currency codes must be resolved before applying the currency catalogue migration.');
    }
    $hasUniqueCode = false;
    foreach ($conn->query('SHOW INDEX FROM currency')->fetchAll(PDO::FETCH_ASSOC) as $index) {
        if ((int) $index['Non_unique'] === 0 && $index['Column_name'] === 'name') $hasUniqueCode = true;
    }
    if (!$hasUniqueCode) {
        $conn->exec('ALTER TABLE currency ADD UNIQUE KEY uq_currency_name (name)');
    }

    $baseId = (int) $conn->query('SELECT site_currency FROM settings WHERE id=1')->fetchColumn();
    if ($baseId <= 0) throw new RuntimeException('A valid site currency is required before importing currencies.');

    $started = false;
    if (!$conn->inTransaction()) {
        $conn->beginTransaction();
        $started = true;
    }
    try {
        currencyImportFloatratesCatalogue($conn, $baseId);
        if ($started) $conn->commit();
    } catch (Throwable $e) {
        if ($started && $conn->inTransaction()) $conn->rollBack();
        throw $e;
    }
}
