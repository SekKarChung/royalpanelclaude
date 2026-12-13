<?php
require_once __DIR__ . '/portable_schema_helpers.php';
/**
 * Dynamic Schema Cleanup Migration
 * Pre-creates columns for blogs, files, and decoration settings once.
 */

try {
    migrationAddColumn($conn, 'blogs', 'faqs', "LONGTEXT DEFAULT NULL");
    echo "[OK] Added faqs column to blogs table.\n";
} catch (Exception $e) {
    echo "[WARN] blogs faqs: " . $e->getMessage() . "\n";
}

try {
    migrationAddColumn($conn, 'files', 'name', "varchar(255) DEFAULT NULL");
    echo "[OK] Added name column to files table.\n";
} catch (Exception $e) {
    echo "[WARN] files name: " . $e->getMessage() . "\n";
}

try {
    migrationAddColumn($conn, 'decoration', 'confetti', "varchar(10) DEFAULT 'false'");
    migrationAddColumn($conn, 'decoration', 'music_file', "varchar(255) DEFAULT NULL");
    migrationAddColumn($conn, 'decoration', 'music_volume', "int(11) DEFAULT 50");
    migrationAddColumn($conn, 'decoration', 'balloons', "varchar(10) DEFAULT 'false'");
    migrationAddColumn($conn, 'decoration', 'cursor_trail', "varchar(10) DEFAULT 'false'");
    echo "[OK] Added columns to decoration table.\n";
} catch (Exception $e) {
    echo "[WARN] decoration columns: " . $e->getMessage() . "\n";
}
