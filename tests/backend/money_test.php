<?php
/** core/lib/money.php and the order-charge helper. Offline. Run: php tests/backend/money_test.php */
declare(strict_types=1);
require_once __DIR__ . '/../../core/lib/neworder_page.php';

$failures = 0;
function same(string $expected, string $actual, string $label): void
{
    global $failures;
    $ok = $expected === $actual;
    echo ($ok ? 'PASS' : 'FAIL') . "  {$label}" . ($ok ? '' : "  (expected {$expected}, got {$actual})") . "\n";
    if (!$ok) $failures++;
}
function truthy(bool $ok, string $label): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . "  {$label}\n";
    if (!$ok) $failures++;
}

// Normalisation
same('0.00000000', moneyNormalize(null), 'null is zero');
same('0.00000000', moneyNormalize(''), 'empty string is zero');
same('12.50000000', moneyNormalize('12.5'), 'string kept exactly');
same('12345678901.12345678', moneyNormalize('12345678901.12345678'), 'large DECIMAL(20,8) value kept exactly (beyond float precision)');
same('0.10000000', moneyNormalize(0.1), 'float 0.1 becomes 0.10000000');
same('0.00001500', moneyNormalize('1.5E-5'), 'exponent string accepted');
same('3.00000000', moneyNormalize(3), 'int');
$threw = false;
try { moneyNormalize('12abc'); } catch (InvalidArgumentException $e) { $threw = true; }
truthy($threw, 'non-numeric string rejected');

// Rounding: half away from zero, at the end only
same('1.01', moneyRound('1.005', 2), '1.005 rounds up to 1.01 (float round() can give 1.00)');
same('-1.01', moneyRound('-1.005', 2), 'negative half rounds away from zero');
same('0.00000000', moneyRound('-0.000000001'), 'no negative zero');
same('2.00000000', moneyRound('1.999999995'), 'carry across the decimal point');

// Arithmetic
same('0.30000000', moneyAdd(0.1, 0.2), '0.1 + 0.2 is exactly 0.3');
same('99999999999.99999999', moneySub('100000000000.00000000', '0.00000001'), 'subtraction at full DECIMAL(20,8) precision');
same('0.33333333', moneyDiv('1', '3'), 'division rounds once');
same('0.66666667', moneyDiv('2', '3'), 'division rounds half up');
same('-5.00000000', moneySub('0', '5'), 'negative result');
same('5.00000000', moneyAbs('-5'), 'abs');
truthy(moneyCmp('0.1', 0.1) === 0 && moneyCmp('0.30000000', moneyAdd(0.1, 0.2)) === 0, 'compare float and string at money scale');
truthy(moneyIsZero('0.000000004') && !moneyIsZero('0.000000005'), 'zero test at 8 decimals');

// Discounts
same('87.50000000', moneyRound(moneyPercentOff('100', '12.5')), '12.5% off 100');
same('0.00000000', moneyRound(moneyPercentOff('100', 100)), '100% off is zero');

// Order charges: rate per 1000, rounded once
same('2.50000000', neworderCalculateCharge('2.5', 2, 250, 1), 'package 2 is a flat charge');
same('1.00000000', neworderCalculateCharge('2.5', 3, 400, 1), 'comment package uses comment count');
same('3.00000000', neworderCalculateCharge('2.5', 1, 400, 3), 'drip-feed multiplies by runs');
same('0.00000000', neworderCalculateCharge('2.5', 11, 0, 1), 'subscription parent is free at creation');
same('0.00003000', neworderCalculateCharge('0.01', 1, 3, 1), '0.01 per 1000 x 3');
same('123456.78900000', neworderCalculateCharge('123456.789', 1, 1000, 1), 'large rate exact');
same('0.00000001', neworderCalculateCharge('0.00000999', 1, 1, 1), 'tiny charge rounds half up to 1e-8');
same('0.00000000', neworderCalculateCharge('0.000004', 1, 1, 1), 'below half of 1e-8 rounds to zero');
same('10.70000000', moneyPerThousand('1.07', 10000), 'float would give 10.700000000000001');

// Client discounts keep an exact rate for charging
$discounts = neworderApplyClientDiscounts(null, '1.20000000', ['coustm_rate' => '10'], ['name' => 'Gold', 'discount_percent' => 5.0]);
same('1.0260000000000000', $discounts['rate_exact'], 'coustm 10% then level 5%: 1.2 x 0.9 x 0.95');
truthy(abs($discounts['rate'] - 1.026) < 1e-12, 'display rate is the same value as a float');
same('1.02600000', neworderCalculateCharge($discounts['rate_exact'], 1, 1000, 1), 'charge from exact discounted rate');

// Wallet checks
truthy(moneyWalletCanPay(['balance' => '10.00000000', 'balance_type' => 2], '10.00000000'), 'prepaid: exact balance can pay');
truthy(!moneyWalletCanPay(['balance' => '10.00000000', 'balance_type' => 2], '10.00000001'), 'prepaid: one unit more cannot');
truthy(moneyWalletCanPay(['balance' => '0.30000000', 'balance_type' => 2], moneyAdd(0.1, 0.2)), 'prepaid: 0.3 balance pays 0.1 + 0.2');
truthy(moneyWalletCanPay(['balance' => '5', 'balance_type' => 1, 'debit_limit' => '20'], '25'), 'credit: down to -debit_limit');
truthy(!moneyWalletCanPay(['balance' => '5', 'balance_type' => 1, 'debit_limit' => '20'], '25.00000001'), 'credit: not below -debit_limit');

echo $failures === 0 ? "All money checks passed.\n" : "{$failures} failure(s)\n";
exit($failures === 0 ? 0 : 1);
