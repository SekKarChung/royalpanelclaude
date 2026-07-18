<?php
declare(strict_types=1);

/**
 * RoyalPanel Shared Test Assertion Helpers
 *
 * Two patterns:
 *   Pattern A - "Soft-fail" with pass/fail counters and summary (for contract/audit tests)
 *   Pattern B - "Hard-fail" immediate exit (for unit tests)
 *
 * Usage:
 *   require_once __DIR__ . '/../helpers/assert_helpers.php';
 */

// ─── Pattern A: Soft-fail with summary ─────────────────────────────────────

/**
 * Initialize global counters for soft-fail pattern.
 * Call this at the top of any test file using the check()/summary() pattern.
 */
function initCounters(): void
{
    global $passed, $failed, $failures;
    $passed = 0;
    $failed = 0;
    $failures = [];
}

/**
 * Soft-fail assertion: increments $passed on success, $failed on failure.
 * Collects failure messages in $failures array for summary output.
 */
function check(bool $condition, string $message): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        echo "  PASS: {$message}\n";
    } else {
        $failed++;
        $failures[] = "FAIL: {$message}";
        echo "  FAIL: {$message}\n";
    }
}

/**
 * Print summary and exit with code 0 (all passed) or 1 (some failed).
 */
function summary(): void
{
    global $passed, $failed, $failures;
    echo "\n=== Results: {$passed} passed, {$failed} failed ===\n";
    if (!empty($failures)) {
        foreach ($failures as $f) {
            echo "  {$f}\n";
        }
        exit(1);
    }
    echo "All checks passed.\n";
    exit(0);
}

// ─── Pattern B: Hard-fail (immediate exit) ─────────────────────────────────

/**
 * Hard-fail assertion: exits immediately with error message on mismatch.
 */
function assertEqual(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(
            STDERR,
            "FAIL: {$message}\nExpected: " .
                var_export($expected, true) .
                "\nActual: " .
                var_export($actual, true) .
                "\n",
        );
        exit(1);
    }
}

/**
 * Hard-fail assertion for boolean conditions.
 */
function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}
