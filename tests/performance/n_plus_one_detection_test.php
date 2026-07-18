<?php
declare(strict_types=1);

/**
 * N+1 Query Detection Test
 *
 * Scans critical paths for N+1 query patterns and excessive database queries.
 * Zero database required — pure code-review static analysis.
 *
 * Run: php tests/performance/n_plus_one_detection_test.php
 */

require_once __DIR__ . '/../helpers/assert_helpers.php';

$root = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;
$failures = [];

echo "\n=== N+1 Query Detection Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. api.php — action=services loop
// ---------------------------------------------------------------------------
echo "--- 1. API Endpoint - action=services ---\n";

$apiPath = $root . '/core/module/client/api.php';
if (file_exists($apiPath)) {
    $apiContent = file_get_contents($apiPath);

    // Check if a foreach loop contains prepare() calls (N+1 pattern)
    $lines = explode("\n", $apiContent);
    $foundNplus1 = false;
    $inLoop = 0;

    foreach ($lines as $line) {
        if (preg_match('/\bforeach\s*\(/', $line)) {
            $inLoop++;
        } elseif ($inLoop > 0 && strpos($line, 'prepare(') !== false) {
            $foundNplus1 = true;
            // Report which loop and which prepare
            check(
                false,
                "api.php: Possible N+1 — prepare() inside foreach loop near: " .
                    trim($line),
            );
            break;
        }
        // Track loop end
        if ($inLoop > 0 && trim($line) === '}') {
            $inLoop--;
        }
    }

    if (!$foundNplus1) {
        check(true, "api.php: No prepare() inside foreach loops detected");
    }

    // Count total query operations
    $prepareCount = substr_count($apiContent, 'prepare(');
    $queryCount = substr_count($apiContent, '->query(');
    echo "  Total prepare() calls: {$prepareCount}\n";
    echo "  Total ->query() calls: {$queryCount}\n";
} else {
    echo "  NOTE: api.php not found\n";
}

// ---------------------------------------------------------------------------
// 2. cron/api_orders.php — per-order client query
// ---------------------------------------------------------------------------
echo "\n--- 2. Cron Order Processing - Per-Order Queries ---\n";

$cronDir = $root . '/core/module/client/cron';
$apiOrdersPath = $cronDir . '/api_orders.php';
if (file_exists($apiOrdersPath)) {
    $content = file_get_contents($apiOrdersPath);
    $lines = explode("\n", $content);
    $inLoop = 0;
    $loopPrepares = 0;

    foreach ($lines as $line) {
        if (preg_match('/\bforeach\s*\(/', $line)) {
            $inLoop++;
        } elseif ($inLoop > 0 && strpos($line, 'prepare(') !== false) {
            $loopPrepares++;
        }
        if ($inLoop > 0 && trim($line) === '}') {
            $inLoop--;
        }
    }

    check(
        $loopPrepares <= 3,
        "api_orders.php: Only {$loopPrepares} prepare() calls inside foreach loop (acceptable)",
    );

    // Specific: SELECT * FROM clients inside loop is an N+1
    $clientInLoop = substr_count($content, 'SELECT * FROM clients');
    check(
        $clientInLoop <= 1,
        "api_orders.php: SELECT * FROM clients appears {$clientInLoop} times (should be at most 1)",
    );
} else {
    echo "  NOTE: api_orders.php not found\n";
}

// ---------------------------------------------------------------------------
// 3. index.php — sequential queries per page load
// ---------------------------------------------------------------------------
echo "\n--- 3. Frontend Index.php - Sequential Queries ---\n";

$indexPath = $root . '/index.php';
if (file_exists($indexPath)) {
    $indexContent = file_get_contents($indexPath);
    $prepareCount = substr_count($indexContent, '->prepare(');
    $queryCount = substr_count($indexContent, '->query(');

    echo "  Sequential prepare() calls per page load: {$prepareCount}\n";
    echo "  Sequential ->query() calls per page load: {$queryCount}\n";

    check(
        $prepareCount + $queryCount < 30,
        "index.php: Total DB queries per page load = " .
            ($prepareCount + $queryCount) .
            " (should be < 30)",
    );
} else {
    echo "  NOTE: index.php not found\n";
}

// ---------------------------------------------------------------------------
// 4. Admin orders.php — pagination queries
// ---------------------------------------------------------------------------
echo "\n--- 4. Admin Orders - Pagination ---\n";

$adminOrdersPath = $root . '/core/module/admin/orders.php';
if (file_exists($adminOrdersPath)) {
    $content = file_get_contents($adminOrdersPath);
    // Count only the order-list rendering path.  The controller also contains
    // independent POST actions, each with its own prepared statements; adding
    // those branches together does not represent queries made by one request.
    $renderPath = strstr($content, '// Handle POST requests', true);
    $prepareCount = substr_count($renderPath === false ? $content : $renderPath, 'prepare(');

    check(
        $prepareCount < 25,
        "admin/orders.php: {$prepareCount} order-list prepare() calls (should be < 25)",
    );

    // Check for pagination pattern
    check(
        strpos($content, 'LIMIT') !== false ||
            strpos($content, 'limit') !== false,
        'admin/orders.php: Uses LIMIT for paginated results',
    );
} else {
    echo "  NOTE: admin/orders.php not found\n";
}

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "N+1 Query Detection Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All N+1 query detection tests passed.\n";
exit(0);
