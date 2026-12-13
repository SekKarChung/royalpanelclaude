<?php
/**
 * One redemption per client per coupon, enforced by the database.
 *
 * kupon.php already locks the coupon row before its "already used" check;
 * this unique key makes the rule hold for every writer. It replaces the
 * non-unique idx_kupon_user_code lookup key (same columns), in one ALTER.
 *
 * Existing duplicate redemptions are never deleted automatically: each one
 * credited a balance. If any exist the migration stops and changes nothing,
 * so an admin can review them first.
 *
 * Runner: core/module/admin/migrations/run_migration_cli.php
 */
require_once __DIR__ . '/index_cleanup_helpers.php';

function couponRedemptionUniqueReady(PDO $conn): bool
{
    return indexMatches($conn, 'kupon_kullananlar', 'uq_kupon_user_code', ['uye_id', 'kuponadi'], true);
}

/** [client_id, coupon, redemptions] for every client that redeemed a coupon more than once. */
function couponRedemptionDuplicates(PDO $conn, int $limit = 20): array
{
    $q = $conn->query('SELECT uye_id, kuponadi, COUNT(*) AS n FROM kupon_kullananlar GROUP BY uye_id, kuponadi HAVING COUNT(*) > 1 ORDER BY n DESC LIMIT ' . max(1, $limit));
    return $q->fetchAll(PDO::FETCH_NUM);
}

function migration_20261205_coupon_redemption_unique(PDO $conn): void
{
    if (couponRedemptionUniqueReady($conn)) {
        echo "[OK] coupon redemptions already unique per client\n";
        return;
    }
    if (indexDefinition($conn, 'kupon_kullananlar', 'uq_kupon_user_code')) {
        throw new RuntimeException('kupon_kullananlar.uq_kupon_user_code has an unexpected definition; inspect it before retrying.');
    }
    $duplicates = couponRedemptionDuplicates($conn);
    if ($duplicates) {
        $sample = implode(', ', array_map(static fn(array $d): string => "client {$d[0]} x{$d[2]}", array_slice($duplicates, 0, 5)));
        throw new RuntimeException(
            'Some clients redeemed the same coupon more than once (' . $sample . '). Nothing was changed. '
            . 'Review them with: SELECT uye_id, kuponadi, COUNT(*) FROM kupon_kullananlar GROUP BY uye_id, kuponadi HAVING COUNT(*) > 1; '
            . 'then remove the extra rows (and correct balances if needed) before retrying.'
        );
    }
    $sql = 'ALTER TABLE `kupon_kullananlar` ADD UNIQUE KEY `uq_kupon_user_code` (`uye_id`, `kuponadi`)';
    if (indexDefinition($conn, 'kupon_kullananlar', 'idx_kupon_user_code')) {
        $sql .= ', DROP KEY `idx_kupon_user_code`';
    }
    $conn->exec($sql);
    if (!couponRedemptionUniqueReady($conn)) {
        throw new RuntimeException('Coupon redemption unique key was not created as expected.');
    }
    echo "[OK] coupon redemptions unique per client\n";
}
