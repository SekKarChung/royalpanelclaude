<?php
/**
 * Coupon lifecycle: pause/resume, expiry dates and timestamps.
 *
 * kuponlar:          is_active, expires_at, created_at
 * kupon_kullananlar: created_at (+ lookup index used by the redeem check)
 *
 * The admin and client coupon code detect these columns, so the pages keep
 * working (without the new options) until this migration is run.
 *
 * Runner: core/module/admin/migrations/run_migration_cli.php
 */
require_once __DIR__ . '/index_cleanup_helpers.php';

function couponLifecycleColumnExists(PDO $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:t AND COLUMN_NAME=:c');
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (bool) $stmt->fetchColumn();
}

function couponLifecycleReady(PDO $conn): bool
{
    foreach ([['kuponlar', 'is_active'], ['kuponlar', 'expires_at'], ['kuponlar', 'created_at'], ['kupon_kullananlar', 'created_at']] as [$t, $c]) {
        if (!couponLifecycleColumnExists($conn, $t, $c)) {
            return false;
        }
    }
    return couponLifecycleLookupKeyReady($conn);
}

/** The redeem-check lookup key: the original index, or 20261205's unique key that replaces it. */
function couponLifecycleLookupKeyReady(PDO $conn): bool
{
    return indexMatches($conn, 'kupon_kullananlar', 'idx_kupon_user_code', ['uye_id', 'kuponadi'], false)
        || indexMatches($conn, 'kupon_kullananlar', 'uq_kupon_user_code', ['uye_id', 'kuponadi'], true);
}

function migration_20261204_coupon_lifecycle(PDO $conn): void
{
    if (!couponLifecycleColumnExists($conn, 'kuponlar', 'is_active')) {
        $conn->exec("ALTER TABLE `kuponlar` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1");
    }
    if (!couponLifecycleColumnExists($conn, 'kuponlar', 'expires_at')) {
        $conn->exec("ALTER TABLE `kuponlar` ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL");
    }
    if (!couponLifecycleColumnExists($conn, 'kuponlar', 'created_at')) {
        $conn->exec("ALTER TABLE `kuponlar` ADD COLUMN `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP");
    }
    if (!couponLifecycleColumnExists($conn, 'kupon_kullananlar', 'created_at')) {
        $conn->exec("ALTER TABLE `kupon_kullananlar` ADD COLUMN `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP");
    }
    if (!couponLifecycleLookupKeyReady($conn)) {
        $conn->exec("ALTER TABLE `kupon_kullananlar` ADD KEY `idx_kupon_user_code` (`uye_id`, `kuponadi`)");
    }
    echo "[OK] coupon lifecycle columns available\n";
}
