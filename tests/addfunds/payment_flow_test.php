<?php

/**
 * Payment Flow Service – Unit Tests
 *
 * Run: php tests/addfunds/payment_flow_test.php
 * Exits 0 only when every assertion passes.
 */

declare(strict_types=1);

$passed = 0;
$failed = 0;
$failures = [];

function assertTrue(bool $condition, string $message): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
    } else {
        $failed++;
        $failures[] = "FAIL: {$message}";
        echo "  FAIL: {$message}\n";
    }
}

function assertFalse(bool $condition, string $message): void
{
    assertTrue(!$condition, $message);
}

// ---------------------------------------------------------------------------
// Load the shared service (without full framework bootstrap)
// ---------------------------------------------------------------------------
require_once __DIR__ . '/../../core/lib/payment_flow.php';

echo "=== paymentNormalizeAmount ===\n";

$validCases = [
    '1'       => '1.00',
    '1.2'     => '1.20',
    '1.20'    => '1.20',
    '10'      => '10.00',
    '10.5'    => '10.50',
    '10.50'   => '10.50',
    '9999999999999.99' => '9999999999999.99',
    '0.01'    => '0.01',
];

foreach ($validCases as $input => $expected) {
    $result = paymentNormalizeAmount($input);
    assertTrue(
        $result === $expected,
        "paymentNormalizeAmount('{$input}') expected '{$expected}', got " . var_export($result, true)
    );
}

$invalidCases = ['0', '0.00', '-1', '-0.01', '1e3', 'abc', '', ' ', '1,5', '1.234'];
foreach ($invalidCases as $input) {
    $result = paymentNormalizeAmount($input);
    assertTrue(
        $result === null,
        "paymentNormalizeAmount('{$input}') expected null, got " . var_export($result, true)
    );
}

// Non-scalar inputs
assertTrue(paymentNormalizeAmount([]) === null, 'paymentNormalizeAmount(array) should return null');
assertTrue(paymentNormalizeAmount(null) === null, 'paymentNormalizeAmount(null) should return null');

echo "\n=== paymentCalculateAmounts ===\n";

$amounts = paymentCalculateAmounts('100.00', 2.5);
assertTrue($amounts['requested'] === '100.00', "requested should be 100.00, got {$amounts['requested']}");
assertTrue($amounts['fee'] === '2.50', "fee should be 2.50, got {$amounts['fee']}");
assertTrue($amounts['charged'] === '102.50', "charged should be 102.50, got {$amounts['charged']}");

$amounts = paymentCalculateAmounts('50.00', 0.0);
assertTrue($amounts['fee'] === '0.00', "zero fee should be 0.00");
assertTrue($amounts['charged'] === '50.00', "zero fee: charged should equal requested");

$amounts = paymentCalculateAmounts('10.99', 10.0);
assertTrue($amounts['fee'] === '1.10', "10% fee on 10.99 should be 1.10, got {$amounts['fee']}");
assertTrue($amounts['charged'] === '12.09', "charged should be 12.09, got {$amounts['charged']}");

echo "\n=== paymentGenerateCode ===\n";

$code1 = paymentGenerateCode();
$code2 = paymentGenerateCode();
assertTrue(strlen($code1) === 32, 'Generated code should be 32 hex chars');
assertTrue($code1 !== $code2, 'Two generated codes should be different');
assertTrue((bool) preg_match('/^[0-9a-f]{32}$/', $code1), 'Code should be hex');

echo "\n=== paymentResolveBonus ===\n";

// Bonus tests require a database connection.
// In CI environments without a database, skip these gracefully.
$conn = null;
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbName = getenv('DB_NAME') ?: '';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: '';

if ($dbName !== '') {
    try {
        $conn = new PDO(
            "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
            $dbUser,
            $dbPass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        // paymentComplete tests would go here with a dedicated test database
        $bonus = paymentResolveBonus($conn, 999999, 100.00);
        assertTrue(is_array($bonus), 'paymentResolveBonus should return array');
        assertTrue(isset($bonus['amount']), 'bonus result should have amount key');
    } catch (Throwable $e) {
        echo "  (skipped DB tests: {$e->getMessage()})\n";
    }
} else {
    echo "  (skipped DB tests: no DB_NAME environment variable)\n";
}

echo "\n========================================\n";
echo "Results: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    echo "\nFAILURES:\n";
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All tests passed.\n";
exit(0);
