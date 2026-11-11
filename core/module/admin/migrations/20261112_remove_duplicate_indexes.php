<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
function migration_20261112_remove_duplicate_indexes(PDO $conn): void
{
    foreach (redundantIndexPairs() as [$table, $keep, $candidate]) {
        $left = indexDefinition($conn, $table, $keep);
        $right = indexDefinition($conn, $table, $candidate);
        if ($left && $right && $left === $right && !in_array(null, array_column($left, 'COLUMN_NAME'), true)) {
            $conn->exec("ALTER TABLE `{$table}` DROP INDEX `{$candidate}`");
            echo "Removed duplicate {$table}.{$candidate}; retained {$keep}\n";
        }
    }
}
