<?php

function migration_20260713_fix_currency_symbols_001(PDO $conn): void
{
    require_once __DIR__ . '/../../../lib/currency.php';

    $started = false;
    if (!$conn->inTransaction()) {
        $conn->beginTransaction();
        $started = true;
    }
    try {
        $stmt = $conn->query("SELECT id, name FROM currency");
        $currencies = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $update = $conn->prepare("UPDATE currency SET symbol = :symbol WHERE id = :id");
        foreach ($currencies as $c) {
            $symbol = currencySymbolForCode($c['name']);
            $update->execute(['symbol' => $symbol, 'id' => (int)$c['id']]);
        }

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
