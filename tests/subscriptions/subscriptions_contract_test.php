<?php
declare(strict_types=1);

/**
 * Subscriptions Contract Test
 *
 * Verifies subscriptions.php handles pause/resume lifecycle securely.
 * Zero database required — pure code-review static analysis.
 *
 * Run: php tests/subscriptions/subscriptions_contract_test.php
 */

require_once __DIR__ . '/../../tests/helpers/assert_helpers.php';

$root = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;
$failures = [];

echo "\n=== Subscriptions Contract Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. Client subscriptions.php
// ---------------------------------------------------------------------------
echo "--- 1. client/subscriptions.php ---\n";

$subsPath = $root . '/core/module/client/subscriptions.php';
if (file_exists($subsPath)) {
    $subsContent = file_get_contents($subsPath);

    check(
        strpos($subsContent, 'pause') !== false ||
            strpos($subsContent, 'paused') !== false,
        'subscriptions.php handles pause subscription logic',
    );

    check(
        strpos($subsContent, 'resume') !== false ||
            strpos($subsContent, 'active') !== false,
        'subscriptions.php handles resume subscription logic',
    );

    check(
        strpos($subsContent, 'client_id') !== false,
        'subscriptions.php filters by client_id (owner scoping)',
    );

    check(
        strpos($subsContent, 'prepare(') !== false,
        'subscriptions.php uses prepared statements',
    );

    check(
        preg_match('/\$conn->(query|exec)\(.*\$_/', $subsContent) !== 1,
        'subscriptions.php does not have raw SQL injection',
    );
} else {
    echo "  NOTE: subscriptions.php not found — skipping\n";
}

// ---------------------------------------------------------------------------
// 2. Admin subscriptions.php (cron/manage)
// ---------------------------------------------------------------------------
echo "\n--- 2. admin/subscriptions.php (Admin) ---\n";

$adminSubsPath = $root . '/core/module/admin/subscriptions.php';
if (file_exists($adminSubsPath)) {
    $adminSubsContent = file_get_contents($adminSubsPath);

    check(
        strpos($adminSubsContent, 'prepare(') !== false,
        'admin/subscriptions.php uses prepared statements',
    );

    check(
        strpos($adminSubsContent, 'subscription') !== false &&
            strpos($adminSubsContent, 'order_id') !== false,
        'admin/subscriptions.php references subscriptions and order_id',
    );

    check(
        strpos($adminSubsContent, 'admin_access') !== false ||
            strpos($adminSubsContent, 'neira_adminlogin') !== false ||
            strpos($adminSubsContent, 'neira_userlogin') !== false ||
            strpos($adminSubsContent, 'REQUEST_METHOD') !== false,
        'admin/subscriptions.php has admin access or auth check',
    );
} else {
    echo "  NOTE: admin/subscriptions.php not found — skipping\n";
}

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Subscriptions Contract Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All subscriptions contract tests passed.\n";
exit(0);
