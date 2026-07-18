<?php
declare(strict_types=1);

/**
 * Timeout Boundary Test
 *
 * Verifies all cron job files have proper timeout boundaries and runtime limits.
 * Zero database required — pure code-review static analysis.
 *
 * Run: php tests/cron/timeout_boundary_test.php
 */

require_once __DIR__ . '/../helpers/assert_helpers.php';

$root = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;
$failures = [];

echo "\n=== Timeout Boundary Tests ===\n\n";

$cronDir = $root . '/core/module/client/cron';
$intClassesDir = $root . '/int/classes';

// ---------------------------------------------------------------------------
// 1. api_orders.php — HARD_RUNTIME
// ---------------------------------------------------------------------------
echo "--- 1. Cron Runtime Deadlines ---\n";

$apiOrdersPath = $cronDir . '/api_orders.php';
if (file_exists($apiOrdersPath)) {
    $content = file_get_contents($apiOrdersPath);

    check(
        strpos($content, 'HARD_RUNTIME') !== false,
        'api_orders.php: Has HARD_RUNTIME constant defined',
    );

    check(
        strpos($content, '$deadline') !== false &&
            strpos($content, 'microtime(true)') !== false,
        'api_orders.php: Uses deadline check with microtime(true)',
    );

    check(
        strpos($content, 'break') !== false &&
            preg_match('/microtime\(true\)\s*>\s*\$deadline/', $content) === 1,
        'api_orders.php: Breaks processing loop when deadline exceeded',
    );

    // Check curl timeout settings
    check(
        strpos($content, 'CURLOPT_TIMEOUT') !== false ||
            strpos($content, 'CURLOPT_CONNECTTIMEOUT') !== false,
        'api_orders.php: Sets curl timeout options',
    );
} else {
    echo "  NOTE: api_orders.php not found\n";
}

// ---------------------------------------------------------------------------
// 2. local_auto_orders.php — Runtime limit
// ---------------------------------------------------------------------------
$localAutoPath = $cronDir . '/local_auto_orders.php';
if (file_exists($localAutoPath)) {
    $content = file_get_contents($localAutoPath);

    check(
        strpos($content, 'HARD_RUNTIME') !== false ||
            strpos($content, 'timeout') !== false ||
            strpos($content, '$deadline') !== false,
        'local_auto_orders.php: Has runtime deadline or timeout (should be ~90s or similar)',
    );

    check(
        strpos($content, 'CURLOPT_TIMEOUT') !== false ||
            strpos($content, 'CURLOPT_CONNECTTIMEOUT') !== false,
        'local_auto_orders.php: Sets curl timeout options for provider calls',
    );
} else {
    echo "  NOTE: local_auto_orders.php not found\n";
}

// ---------------------------------------------------------------------------
// 3. SMMApi classes — CURLOPT_TIMEOUT
// ---------------------------------------------------------------------------
echo "\n--- 2. SMMApi Timeout Settings ---\n";

$smmApiPaths = [
    $intClassesDir . '/smmapi.php',
    $cronDir . '/smmapi.php',
];

foreach ($smmApiPaths as $path) {
    if (file_exists($path)) {
        $content = file_get_contents($path);
        $basename = basename($path);
        $dir = basename(dirname($path));

        check(
            strpos($content, 'CURLOPT_TIMEOUT') !== false,
            "{$dir}/{$basename}: Sets CURLOPT_TIMEOUT",
        );

        check(
            strpos($content, 'CURLOPT_CONNECTTIMEOUT') !== false,
            "{$dir}/{$basename}: Sets CURLOPT_CONNECTTIMEOUT",
        );

        // Extract timeout values
        preg_match(
            '/CURLOPT_TIMEOUT\s*,\s*(\d+)/',
            $content,
            $timeoutMatch,
        );
        preg_match(
            '/CURLOPT_CONNECTTIMEOUT\s*,\s*(\d+)/',
            $content,
            $connectMatch,
        );

        if (!empty($timeoutMatch[1])) {
            $timeout = (int) $timeoutMatch[1];
            check(
                $timeout <= 30 && $timeout > 0,
                "{$dir}/{$basename}: CURLOPT_TIMEOUT={$timeout} (should be ≤30)",
            );
        }
        if (!empty($connectMatch[1])) {
            $connectTimeout = (int) $connectMatch[1];
            check(
                $connectTimeout <= 15 && $connectTimeout > 0,
                "{$dir}/{$basename}: CURLOPT_CONNECTTIMEOUT={$connectTimeout} (should be ≤15)",
            );
        }
    }
}

// ---------------------------------------------------------------------------
// 4. CronLock — STALE_SECONDS / stale takeover
// ---------------------------------------------------------------------------
echo "\n--- 3. CronLock Stale Takeover ---\n";

$cronLockPath = $cronDir . '/cron_lock.php';
if (file_exists($cronLockPath)) {
    $content = file_get_contents($cronLockPath);

    check(
        strpos($content, 'STALE_SECONDS') !== false,
        'cron_lock.php: Defines STALE_SECONDS for stale takeover',
    );

    check(
        strpos($content, 'stale') !== false ||
            strpos($content, 'STALE') !== false,
        'cron_lock.php: Has stale lock detection and takeover logic',
    );
} else {
    echo "  NOTE: cron_lock.php not found\n";
}

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Timeout Boundary Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All timeout boundary tests passed.\n";
exit(0);
