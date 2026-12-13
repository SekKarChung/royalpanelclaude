<?php
require_once __DIR__ . '/portable_schema_helpers.php';
/**
 * Migration Runner for SMM Panel New Modules — Supplemental
 * Adds invoice_item_description, invoice_logo, and clients.company columns
 * that were added to the codebase after migration 001 was run
 */

echo "Starting supplemental migration...\n";

// 1. Add invoice_item_description to settings
try {
    migrationAddColumn($conn, 'settings', 'invoice_item_description', "VARCHAR(255) DEFAULT 'Deposit to account balance via {method_name}'");
    echo "[OK] invoice_item_description column.\n";
} catch (Exception $e) {
    echo "[WARN] invoice_item_description: " . $e->getMessage() . "\n";
}

// 2. Add invoice_logo to settings
try {
    migrationAddColumn($conn, 'settings', 'invoice_logo', "VARCHAR(255) DEFAULT NULL");
    echo "[OK] invoice_logo column.\n";
} catch (Exception $e) {
    echo "[WARN] invoice_logo: " . $e->getMessage() . "\n";
}

// 3. Add company column to clients
try {
    migrationAddColumn($conn, 'clients', 'company', "VARCHAR(255) DEFAULT NULL");
    echo "[OK] clients.company column.\n";
} catch (Exception $e) {
    echo "[WARN] clients.company: " . $e->getMessage() . "\n";
}

echo "\n[MIGRATION COMPLETE]\n";
