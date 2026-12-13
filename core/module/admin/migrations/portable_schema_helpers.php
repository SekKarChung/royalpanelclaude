<?php
/**
 * Idempotent column/index helpers for the historical migration scripts.
 *
 * MySQL 8 has no ALTER TABLE ... ADD COLUMN/INDEX IF NOT EXISTS (MariaDB
 * only), so existence is checked in information_schema for the current
 * database first. Works on MySQL 8 and MariaDB.
 */

if (!function_exists('migrationIdentifier')) {
    function migrationIdentifier(string $name): string
    {
        if (!preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $name)) {
            throw new InvalidArgumentException('Invalid schema identifier');
        }
        return '`' . $name . '`';
    }

    function migrationColumnExists(PDO $conn, string $table, string $column): bool
    {
        $q = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
        $q->execute([$table, $column]);
        return $q->fetchColumn() !== false;
    }

    function migrationIndexExists(PDO $conn, string $table, string $index): bool
    {
        $q = $conn->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1');
        $q->execute([$table, $index]);
        return $q->fetchColumn() !== false;
    }

    /** Adds the column unless it exists. Returns true when it was added. */
    function migrationAddColumn(PDO $conn, string $table, string $column, string $definition): bool
    {
        if (migrationColumnExists($conn, $table, $column)) {
            return false;
        }
        $conn->exec('ALTER TABLE ' . migrationIdentifier($table) . ' ADD COLUMN ' . migrationIdentifier($column) . ' ' . $definition);
        return true;
    }

    /**
     * Adds the index unless one with that name exists. $columns is the column
     * list without parentheses, e.g. "`client_id`, `post_url`(191)".
     * Returns true when it was added.
     */
    function migrationAddIndex(PDO $conn, string $table, string $index, string $columns, bool $unique = false): bool
    {
        if (migrationIndexExists($conn, $table, $index)) {
            return false;
        }
        $conn->exec('ALTER TABLE ' . migrationIdentifier($table) . ' ADD ' . ($unique ? 'UNIQUE ' : '') . 'INDEX ' . migrationIdentifier($index) . ' (' . $columns . ')');
        return true;
    }
}
