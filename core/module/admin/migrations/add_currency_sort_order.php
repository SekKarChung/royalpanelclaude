<?php
// Migration: Add sort_order column to currency table if not exists
try {
    $result = $conn->query("SHOW COLUMNS FROM currency LIKE 'sort_order'");
    if ($result->rowCount() == 0) {
        $conn->exec("ALTER TABLE currency ADD COLUMN sort_order INT DEFAULT 0 AFTER rate");
        // Set initial sort order based on existing data
        $conn->exec("SET @row = 0");
        $conn->exec("UPDATE currency SET sort_order = @row := @row + 1 ORDER BY `default` DESC, id ASC");
    }
} catch (Exception $e) {
    error_log("Migration failed: " . $e->getMessage());
}
