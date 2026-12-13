<?php
/**
 * Exact decimal money arithmetic (bcmath).
 *
 * Money columns are DECIMAL(20,8) and PDO returns them as exact strings.
 * These helpers keep charges, balance checks and credits in decimal strings
 * instead of binary floats, rounding half away from zero only at the end.
 * Display code may keep using floats.
 */

const MONEY_SCALE = 8;
/** Extra digits kept during multiplication/division before the final rounding. */
const MONEY_WORK_SCALE = 16;

/**
 * Converts a number or numeric string to a plain decimal string at $scale.
 * Floats are read at 12 decimals (beyond their reliable digits for money),
 * then rounded; strings are taken exactly. null and "" are zero.
 */
function moneyNormalize(int|float|string|null $value, int $scale = MONEY_SCALE): string
{
    if ($value === null || $value === '') {
        return moneyRound('0', $scale);
    }
    if (is_int($value)) {
        return moneyRound((string) $value, $scale);
    }
    if (is_float($value)) {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('Money value must be finite.');
        }
        return moneyRound(number_format($value, 12, '.', ''), $scale);
    }
    $value = trim($value);
    if (preg_match('/\A[+-]?(?:\d+(?:\.\d*)?|\.\d+)\z/', $value) === 1) {
        return moneyRound($value, $scale);
    }
    if (is_numeric($value)) {
        // Exponent form such as "1.5E-5": never produced by DECIMAL columns.
        return moneyNormalize((float) $value, $scale);
    }
    throw new InvalidArgumentException('Money value must be numeric.');
}

/** Rounds a decimal string half away from zero. */
function moneyRound(string $value, int $scale = MONEY_SCALE): string
{
    if (!preg_match('/\A[+-]?(?:\d+(?:\.\d*)?|\.\d+)\z/', $value)) {
        throw new InvalidArgumentException('Money value must be a decimal string.');
    }
    $half = '0.' . str_repeat('0', $scale) . '5';
    $rounded = bccomp($value, '0', $scale + 1) < 0 ? bcsub($value, $half, $scale) : bcadd($value, $half, $scale);
    // bcmath can return "-0.00"; money has no negative zero.
    return bccomp($rounded, '0', $scale) === 0 ? bcadd('0', '0', $scale) : $rounded;
}

function moneyAdd(int|float|string|null $a, int|float|string|null $b): string
{
    return moneyRound(bcadd(moneyNormalize($a, MONEY_WORK_SCALE), moneyNormalize($b, MONEY_WORK_SCALE), MONEY_WORK_SCALE));
}

function moneySub(int|float|string|null $a, int|float|string|null $b): string
{
    return moneyRound(bcsub(moneyNormalize($a, MONEY_WORK_SCALE), moneyNormalize($b, MONEY_WORK_SCALE), MONEY_WORK_SCALE));
}

function moneyMul(int|float|string|null $a, int|float|string|null $b, int $scale = MONEY_SCALE): string
{
    return moneyRound(bcmul(moneyNormalize($a, MONEY_WORK_SCALE), moneyNormalize($b, MONEY_WORK_SCALE), MONEY_WORK_SCALE + 2), $scale);
}

function moneyDiv(int|float|string|null $a, int|float|string|null $b, int $scale = MONEY_SCALE): string
{
    $divisor = moneyNormalize($b, MONEY_WORK_SCALE);
    if (bccomp($divisor, '0', MONEY_WORK_SCALE) === 0) {
        throw new DivisionByZeroError('Money division by zero.');
    }
    return moneyRound(bcdiv(moneyNormalize($a, MONEY_WORK_SCALE), $divisor, MONEY_WORK_SCALE + 2), $scale);
}

/** -1, 0 or 1, compared at money scale. */
function moneyCmp(int|float|string|null $a, int|float|string|null $b): int
{
    return bccomp(moneyNormalize($a), moneyNormalize($b), MONEY_SCALE);
}

function moneyIsZero(int|float|string|null $value): bool
{
    return moneyCmp($value, '0') === 0;
}

function moneyAbs(int|float|string|null $value): string
{
    $value = moneyNormalize($value);
    return str_starts_with($value, '-') ? substr($value, 1) : $value;
}

/** $amount reduced by $percent percent (e.g. 12.5 → 87.5% of the amount), at $scale. */
function moneyPercentOff(int|float|string|null $amount, int|float|string|null $percent, int $scale = MONEY_WORK_SCALE): string
{
    $factor = bcsub('1', bcdiv(moneyNormalize($percent, MONEY_WORK_SCALE), '100', MONEY_WORK_SCALE + 2), MONEY_WORK_SCALE + 2);
    return moneyRound(bcmul(moneyNormalize($amount, MONEY_WORK_SCALE), $factor, MONEY_WORK_SCALE + 4), $scale);
}

/** Order charge for a per-1000 rate: rate / 1000 * quantity * runs, rounded once. */
function moneyPerThousand(int|float|string|null $rate, int $quantity, int $runs = 1): string
{
    $units = bcmul((string) $quantity, (string) max(1, $runs), 0);
    return moneyRound(bcdiv(bcmul(moneyNormalize($rate, MONEY_WORK_SCALE), $units, MONEY_WORK_SCALE), '1000', MONEY_WORK_SCALE));
}

/**
 * Whether a wallet can pay $charge: prepaid (balance_type 2) needs
 * balance >= charge; credit (balance_type 1) may go down to -debit_limit.
 * The clients_balance_credit_guard CHECK constraint enforces the same rule.
 */
function moneyWalletCanPay(array $client, int|float|string|null $charge): bool
{
    $after = moneySub($client['balance'] ?? '0', $charge);
    if ((int) ($client['balance_type'] ?? 2) === 1) {
        return moneyCmp($after, bcmul('-1', moneyNormalize($client['debit_limit'] ?? '0'), MONEY_SCALE)) >= 0;
    }
    return moneyCmp($after, '0') >= 0;
}
