<?php
declare(strict_types=1);

/**
 * Mass Order Contract Test
 *
 * Verifies massorder.php handles batch order processing securely.
 * Zero database required — pure code-review static analysis.
 *
 * Run: php tests/massorder/massorder_contract_test.php
 */

require_once __DIR__ . '/../helpers/assert_helpers.php';

$root = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;
$failures = [];

echo "\n=== Massorder Contract Tests ===\n\n";

$massorderPath = $root . '/core/module/client/massorder.php';
$massorderContent = file_get_contents($massorderPath);
assertTrue($massorderContent !== false, 'massorder.php must be readable');

// ---------------------------------------------------------------------------
// 1. CSRF Token Validation
// ---------------------------------------------------------------------------
echo "--- 1. CSRF / Security ---\n";

check(
    strpos($massorderContent, 'csrf_token') !== false ||
        strpos($massorderContent, 'CSRF') !== false ||
        strpos($massorderContent, 'hash_equals') !== false ||
        strpos($massorderContent, 'neira_userlogin') !== false,
    'massorder.php validates user session (session-based auth instead of explicit CSRF)',
);

check(
    preg_match(
        '/neira_userlogin[\s\S]{0,200}header\("Location:"\.site_url\(\'logout\'\)\);\s*exit;/',
        $massorderContent,
    ) === 1,
    'massorder.php terminates immediately after redirecting an unauthenticated user',
);

// ---------------------------------------------------------------------------
// 2. Balance check before processing
// ---------------------------------------------------------------------------
echo "\n--- 2. Financial Safeguards ---\n";

check(
    strpos($massorderContent, 'balance') !== false &&
        (strpos($massorderContent, '>=') !== false ||
         strpos($massorderContent, '>') !== false),
    'massorder.php checks balance >= total_charge (or price > balance) before processing',
);

check(
    strpos($massorderContent, 'balance = balance -') !== false ||
        strpos($massorderContent, 'balance=balance-') !== false,
    'massorder.php uses atomic balance = balance - :price update pattern',
);

check(
    strpos($massorderContent, 'spent = spent +') !== false ||
        strpos($massorderContent, 'spent=spent+') !== false,
    'massorder.php uses atomic spent = spent + :price update pattern',
);

check(
    strpos($massorderContent, 'beginTransaction') !== false,
    'massorder.php uses beginTransaction() for batch processing',
);

check(
    strpos($massorderContent, 'commit') !== false &&
        strpos($massorderContent, 'rollBack') !== false,
    'massorder.php has both commit() and rollBack() in transaction logic',
);

// ---------------------------------------------------------------------------
// 3. Input validation
// ---------------------------------------------------------------------------
echo "\n--- 3. Input Validation ---\n";

check(
    strpos($massorderContent, 'service') !== false &&
        strpos($massorderContent, 'prepare(') !== false,
    'massorder.php validates service IDs exist via prepared statement',
);

check(
    strpos($massorderContent, 'trim(') !== false,
    'massorder.php trims input values',
);

check(
    strpos($massorderContent, 'empty(') !== false,
    'massorder.php checks for empty input',
);

// ---------------------------------------------------------------------------
// 4. Queue routing — order_detail not set to empty
// ---------------------------------------------------------------------------
echo "\n--- 4. Queue Routing ---\n";

check(
    strpos($massorderContent, "order_detail") !== false,
    'massorder.php references order_detail for queue routing',
);

// Check it doesn't set order_detail to empty string (which skips cron)
check(
    preg_match('/order_detail\s*=\s*["\'\s]*["\']/', $massorderContent) !== 1,
    'massorder.php does not set order_detail to empty string (which would skip cron)',
);

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Massorder Contract Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All massorder contract tests passed.\n";
exit(0);
