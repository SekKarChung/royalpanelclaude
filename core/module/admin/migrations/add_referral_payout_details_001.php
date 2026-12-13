<?php
require_once __DIR__ . '/portable_schema_helpers.php';
/**
 * Migration to add payment_details column to referral_payouts table,
 * and ref_min column to settings table.
 */
header('Content-Type: text/plain');

echo "Starting referral payouts columns migration...\n";

try {
    migrationAddColumn($conn, 'referral_payouts', 'payment_details', "TEXT DEFAULT NULL");
    echo "[OK] referral_payouts.payment_details added.\n";
} catch (Exception $e) {
    echo "[WARN] referral_payouts.payment_details: " . $e->getMessage() . "\n";
}

try {
    migrationAddColumn($conn, 'settings', 'ref_min', "DECIMAL(15,4) NOT NULL DEFAULT 10.0000");
    echo "[OK] settings.ref_min added.\n";
} catch (Exception $e) {
    echo "[WARN] settings.ref_min: " . $e->getMessage() . "\n";
}

echo "\n[MIGRATION COMPLETE]\n";
