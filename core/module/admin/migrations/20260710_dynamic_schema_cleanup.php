<?php
/**
 * Dynamic Schema Cleanup Migration
 * Pre-creates columns for blogs, files, and decoration settings once.
 */

try {
    $conn->exec("ALTER TABLE blogs ADD COLUMN IF NOT EXISTS faqs LONGTEXT DEFAULT NULL");
    echo "[OK] Added faqs column to blogs table.\n";
} catch (Exception $e) {
    echo "[WARN] blogs faqs: " . $e->getMessage() . "\n";
}

try {
    $conn->exec("ALTER TABLE files ADD COLUMN IF NOT EXISTS name varchar(255) DEFAULT NULL");
    echo "[OK] Added name column to files table.\n";
} catch (Exception $e) {
    echo "[WARN] files name: " . $e->getMessage() . "\n";
}

try {
    $conn->exec("ALTER TABLE decoration ADD COLUMN IF NOT EXISTS confetti varchar(10) DEFAULT 'false'");
    $conn->exec("ALTER TABLE decoration ADD COLUMN IF NOT EXISTS music_file varchar(255) DEFAULT NULL");
    $conn->exec("ALTER TABLE decoration ADD COLUMN IF NOT EXISTS music_volume int(11) DEFAULT 50");
    $conn->exec("ALTER TABLE decoration ADD COLUMN IF NOT EXISTS balloons varchar(10) DEFAULT 'false'");
    $conn->exec("ALTER TABLE decoration ADD COLUMN IF NOT EXISTS cursor_trail varchar(10) DEFAULT 'false'");
    echo "[OK] Added columns to decoration table.\n";
} catch (Exception $e) {
    echo "[WARN] decoration columns: " . $e->getMessage() . "\n";
}
