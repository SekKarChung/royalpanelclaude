<?php

function migrationColumnExists($conn, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute(['table' => $table, 'column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function migrationIndexExists($conn, string $table, string $index): bool
{
    $stmt = $conn->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index'
    );
    $stmt->execute(['table' => $table, 'index' => $index]);
    return (int) $stmt->fetchColumn() > 0;
}

// Change payment_privatecode from DOUBLE to VARCHAR(64) NULL
$conn->exec(
    "ALTER TABLE payments
     MODIFY payment_privatecode VARCHAR(64) NULL,
     MODIFY payment_amount DECIMAL(15,2) NOT NULL,
     MODIFY client_balance DECIMAL(15,2) NOT NULL DEFAULT 0"
);

// Add new amount/currency columns if missing
$columns = [
    'payment_requested_amount' => "DECIMAL(15,2) NULL AFTER payment_amount",
    'payment_fee_amount' => "DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER payment_requested_amount",
    'payment_charged_amount' => "DECIMAL(15,2) NULL AFTER payment_fee_amount",
    'payment_gateway_amount' => "DECIMAL(18,4) NULL AFTER payment_charged_amount",
    'payment_currency' => "VARCHAR(10) NULL AFTER payment_gateway_amount",
    'payment_gateway_currency' => "VARCHAR(10) NULL AFTER payment_currency",
    'payment_exchange_rate' => "DECIMAL(18,8) NOT NULL DEFAULT 1 AFTER payment_gateway_currency",
    'payment_bonus_amount' => "DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER payment_exchange_rate",
];

foreach ($columns as $name => $definition) {
    if (!migrationColumnExists($conn, 'payments', $name)) {
        $conn->exec("ALTER TABLE payments ADD COLUMN {$name} {$definition}");
    }
}

// Add composite index for pending payment lookups
if (!migrationIndexExists($conn, 'payments', 'idx_payment_pending_lookup')) {
    $conn->exec(
        'ALTER TABLE payments
         ADD INDEX idx_payment_pending_lookup
         (payment_method, payment_status, payment_delivery, payment_extra(64))'
    );
}

// Backfill existing data
$conn->exec(
    "UPDATE payments
     SET payment_requested_amount = payment_amount
     WHERE payment_requested_amount IS NULL"
);

$conn->exec(
    "UPDATE payments
     SET payment_charged_amount = payment_amount
     WHERE payment_charged_amount IS NULL"
);
