<?php
/**
 * Migration: Add bonus_type column to payments_bonus
 * Run via: php core/module/admin/migrations/run_migration_cli.php
 *
 * Column: bonus_type TINYINT(1) NOT NULL DEFAULT 2
 *   - 1 = Fixed amount bonus
 *   - 2 = Percentage bonus
 */

function migration_payments_bonus_bonus_type(PDO $conn): void
{
    $col = $conn->query("SHOW COLUMNS FROM payments_bonus LIKE 'bonus_type'");
    if ($col->rowCount() === 0) {
        $conn->exec("ALTER TABLE payments_bonus ADD COLUMN bonus_type TINYINT(1) NOT NULL DEFAULT 2 COMMENT '1=Fixed,2=Percentage'");
        echo "[OK] Added bonus_type column to payments_bonus\n";
    } else {
        echo "[SKIP] bonus_type column already exists\n";
    }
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
