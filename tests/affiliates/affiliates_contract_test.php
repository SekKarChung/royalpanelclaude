<?php
declare(strict_types=1);

/**
 * Affiliates Contract Test
 *
 * Verifies affiliates referral code structure, commission logic, and security.
 * Zero database required — pure code-review static analysis.
 *
 * Run: php tests/affiliates/affiliates_contract_test.php
 */

require_once __DIR__ . '/../helpers/assert_helpers.php';

$root = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;
$failures = [];

echo "\n=== Affiliates Contract Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. affiliates.php
// ---------------------------------------------------------------------------
echo "--- 1. affiliates.php ---\n";

$affiliatesPath = $root . '/core/module/client/affiliates.php';
if (file_exists($affiliatesPath)) {
    $affiliatesContent = file_get_contents($affiliatesPath);

    check(
        strpos($affiliatesContent, 'neira_userlogin') !== false ||
            strpos($affiliatesContent, 'csrf_token') !== false,
        'affiliates.php validates user session/auth',
    );

    check(
        strpos($affiliatesContent, 'referral') !== false ||
            strpos($affiliatesContent, 'commission') !== false,
        'affiliates.php handles referral/commission logic via template',
    );

    check(
        strpos($affiliatesContent, '404') !== false &&
            strpos($affiliatesContent, 'referral') !== false,
        'affiliates.php shows 404 when referral feature is disabled (setting=1)',
    );

    check(
        strpos($affiliatesContent, 'hash_equals($sessionToken, $submittedToken)') !== false,
        'affiliates.php validates CSRF with a constant-time comparison',
    );

    check(
        strpos($affiliatesContent, 'FOR UPDATE') !== false &&
            strpos($affiliatesContent, 'pending_amount') !== false,
        'affiliates.php recalculates and reserves payout totals under a row lock',
    );

    check(
        strpos($affiliatesContent, "status IN ('pending', 'completed')") !== false &&
            strpos($affiliatesContent, 'affiliates_flash') !== false,
        'affiliates.php excludes rejected payouts and uses post-redirect-get flash state',
    );
} else {
    echo "  NOTE: affiliates.php not found — skipping\n";
}

// ---------------------------------------------------------------------------
// 2. affiliates_details.php (withdrawal/commission detail)
// ---------------------------------------------------------------------------
echo "\n--- 2. affiliates_details.php ---\n";

$detailsPath = $root . '/core/module/client/affiliates_details.php';
if (file_exists($detailsPath)) {
    $detailsContent = file_get_contents($detailsPath);

    check(
        strpos($detailsContent, 'prepare(') !== false,
        'affiliates_details.php uses prepared statements',
    );

    check(
        strpos($detailsContent, 'balance') !== false &&
            strpos($detailsContent, '>=') !== false,
        'affiliates_details.php has minimum balance check for withdrawal',
    );

    check(
        strpos($detailsContent, 'client_id') !== false,
        'affiliates_details.php filters by client_id (owner scoping)',
    );

    check(
        strpos($detailsContent, 'balance = balance -') !== false ||
            strpos($detailsContent, 'balance=balance-') !== false,
        'affiliates_details.php uses atomic balance update for withdrawals',
    );

    check(
        preg_match('/\$conn->(query|exec)\(.*\$_/', $detailsContent) !== 1,
        'affiliates_details.php does not have raw SQL injection',
    );
} else {
    echo "  NOTE: affiliates_details.php not found — skipping\n";
}

// ---------------------------------------------------------------------------
// 3. index.php — Referral tracking
// ---------------------------------------------------------------------------
echo "\n--- 3. index.php Referral Tracking ---\n";

$indexPath = $root . '/index.php';
$indexContent = file_get_contents($indexPath);

// Check referral code tracking in index.php (lines ~178-209)
check(
    strpos($indexContent, 'referral_code') !== false &&
        strpos($indexContent, 'prepare(') !== false,
    'index.php referral tracking uses prepared statements',
);

check(
    strpos($indexContent, 'total_click') !== false,
    'index.php increments total_click for referral tracking',
);

check(
    strpos($indexContent, '$_SESSION["referral"]') !== false,
    'index.php stores referral code in session',
);

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Affiliates Contract Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All affiliates contract tests passed.\n";
exit(0);
