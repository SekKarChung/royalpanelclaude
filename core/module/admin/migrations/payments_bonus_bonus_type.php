<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
/**
 * Migration: Add bonus_type column to payments_bonus
 * Run via: php core/module/admin/migrations/run_migration_cli.php
 *
 * Column: bonus_type ENUM('1','2') NOT NULL DEFAULT '2'
 *   - 1 = Fixed amount bonus
 *   - 2 = Percentage bonus
 */

function migration_payments_bonus_bonus_type(PDO $conn): void
{
    if (paymentBonusTypeReady($conn)) return;
    $column = paymentBonusTypeDefinition($conn);
    if ($column === null) {
        $conn->exec("ALTER TABLE payments_bonus ADD COLUMN bonus_type ENUM('1','2') NOT NULL DEFAULT '2'");
    } else {
        if (strtolower($column['DATA_TYPE']) !== 'tinyint' || $column['IS_NULLABLE'] !== 'NO'
            || trim((string) $column['COLUMN_DEFAULT'], "'") !== '2' || $column['EXTRA'] !== '') {
            throw new RuntimeException('Bonus type column has an unexpected definition; inspect it before retrying.');
        }
        if ((int) $conn->query('SELECT COUNT(*) FROM payments_bonus WHERE bonus_type NOT IN (1,2) OR bonus_type IS NULL')->fetchColumn() !== 0) {
            throw new RuntimeException('Invalid bonus types require reconciliation before migration.');
        }
        // Strict conversion aborts instead of coercing a concurrent invalid value.
        $mode = (string) $conn->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $setMode = $conn->prepare('SET SESSION sql_mode=:mode');
        try {
            $setMode->execute(['mode' => $mode . ($mode === '' ? '' : ',') . 'STRICT_ALL_TABLES']);
            $comment = $conn->quote((string) $column['COLUMN_COMMENT']);
            $conn->exec("ALTER TABLE payments_bonus MODIFY bonus_type ENUM('1','2') NOT NULL DEFAULT '2' COMMENT {$comment}");
        } finally {
            $setMode->execute(['mode' => $mode]);
        }
    }
    if (!paymentBonusTypeReady($conn)) throw new RuntimeException('Bonus type postcondition failed.');
}

// Direct execution support (when included without the CLI runner)
if (PHP_SAPI === 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    $root = realpath(__DIR__ . '/../../../..');
    $config = require $root . '/int/config.php';
    $conn = new PDO(
        "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset=utf8mb4",
        $config['db']['user'],
        $config['db']['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    migration_payments_bonus_bonus_type($conn);
    echo "[DONE]\n";
}
