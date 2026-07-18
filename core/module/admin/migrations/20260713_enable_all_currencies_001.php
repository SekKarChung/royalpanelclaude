<?php

function migration_20260713_enable_all_currencies_001(PDO $conn): void
{
    require_once __DIR__ . '/../../../lib/currency.php';

    $baseId = (int) $conn->query('SELECT site_currency FROM settings WHERE id=1')->fetchColumn();
    if ($baseId <= 0) {
        throw new RuntimeException('A valid site currency is required before running the enable_all_currencies migration.');
    }

    $started = false;
    if (!$conn->inTransaction()) {
        $conn->beginTransaction();
        $started = true;
    }
    try {
        // First import/sync catalogue
        currencyImportFloatratesCatalogue($conn, $baseId);

        // Update all currencies to be active (status='1') and available (nouse='2')
        $conn->exec("UPDATE currency SET nouse='2', status='1'");

        // Ensure default currency values are set correctly
        $conn->prepare("UPDATE currency SET value=1, inverse_value=1, rate=1, `default`='1' WHERE id=:id")
            ->execute(['id' => $baseId]);
        $conn->prepare("UPDATE currency SET `default`='2' WHERE id<>:id")
            ->execute(['id' => $baseId]);

        if ($started) {
            $conn->commit();
        }
    } catch (Throwable $e) {
        if ($started && $conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}
