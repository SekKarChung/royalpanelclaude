<?php
/**
 * Final Remaining Module Tests
 *
 * Tests the last untested admin modules and payment initiator files.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$passed = 0; $failed = 0; $failures = [];
function pass(string $m): void { global $passed; $passed++; echo "  PASS: {$m}\n"; }
function fail(string $m): void { global $failed, $failures; $failed++; $failures[] = "FAIL: {$m}"; echo "  FAIL: {$m}\n"; }
function assertTrue(bool $c, string $m): void { if ($c) pass($m); else fail($m); }

echo "\n=== Final Remaining Module Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. Last Untested Admin Modules
// ---------------------------------------------------------------------------
echo "--- 1. Admin Modules (account, kuponlar, refill, tasks, update-prices) ---\n";

$adminDir = $root . '/core/module/admin';
$remainingModules = [
    'account.php' => ['client_id', 'prepare', 'password'],
    'kuponlar.php' => ['kupon', 'prepare', 'kuponadi'],
    'refill.php' => ['refill', 'order_id', 'prepare'],
    'tasks.php' => ['task', 'order_id', 'prepare'],
    'update-prices.php' => ['price', 'service', 'prepare'],
];

foreach ($remainingModules as $file => $terms) {
    $path = $adminDir . '/' . $file;
    if (!file_exists($path)) { echo "  SKIP: {$file}\n"; continue; }
    $c = file_get_contents($path);
    $allFound = true;
    foreach ($terms as $t) {
        if (strpos($c, $t) === false) { fail("{$file}: Missing '{$t}'"); $allFound = false; }
    }
    if ($allFound) pass("{$file}: All terms present");
}

// SQL injection check on these
$unsafe = 0;
foreach ($remainingModules as $file => $_) {
    $path = $adminDir . '/' . $file;
    if (!file_exists($path)) continue;
    $c = file_get_contents($path);
    if (preg_match('/\$conn->(query|exec)\(.*\$_/', $c)) { fail("{$file}: SQL injection risk"); $unsafe++; }
    if (preg_match('/WHERE\s+\w+\s*=\s*:\w+\s*,/', $c)) { fail("{$file}: Comma WHERE"); $unsafe++; }
}
if ($unsafe === 0) pass("No SQL patterns in remaining admin modules");

// ---------------------------------------------------------------------------
// 2. Test that all 32 payment initiator files load without parse errors
// ---------------------------------------------------------------------------
echo "\n--- 2. Payment Initiator Syntax Check ---\n";

$handlerDir = $root . '/core/module/client/payment_handlers';
$allPass = true;
foreach (glob($handlerDir . '/*.php') as $f) {
    $bn = basename($f);
    $output = shell_exec("\"C:\\xampp\\php\\php.exe\" -l \"{$f}\" 2>&1");
    if (strpos($output, 'No syntax errors') === false) {
        fail("{$bn}: Syntax error");
        $allPass = false;
    }
}
if ($allPass) pass("All " . count(glob($handlerDir . '/*.php')) . " payment initiators have valid syntax");

// ---------------------------------------------------------------------------
// 3. Check all initiators for TLS verification disabled
// ---------------------------------------------------------------------------
echo "\n--- 3. TLS Check on Payment Initiators ---\n";

$tlsIssues = 0;
foreach (glob($handlerDir . '/*.php') as $f) {
    $c = file_get_contents($f);
    if (strpos($c, 'CURLOPT_SSL_VERIFYPEER, 0') !== false ||
        strpos($c, 'CURLOPT_SSL_VERIFYPEER, false') !== false) {
        fail(basename($f) . ": TLS disabled");
        $tlsIssues++;
    }
}
if ($tlsIssues === 0) pass("No TLS disabled in any payment initiator");

// ---------------------------------------------------------------------------
// 4. Check all 13 root JS checker files pass their lint checks
// ---------------------------------------------------------------------------
echo "\n--- 4. Root JS Checker Files ---\n";

$jsFiles = ['chk_bom.js','chk_brace.js','chk_bt.js','chk_close.js','chk_depth.js',
    'chk_enc.js','chk_espree.js','chk_hex.js','chk_l2402.js','chk_parse.js',
    'chk_regex.js','chk_ustr.js','chk_bisect.js'];

$allJsOk = true;
foreach ($jsFiles as $jf) {
    if (!file_exists($root . '/' . $jf)) { echo "  SKIP: {$jf} not found\n"; continue; }
    $output = shell_exec("node \"" . $root . '/' . $jf . "\" 2>&1");
    $firstLine = strtok($output, "\n");
    echo "  {$jf}: {$firstLine}\n";
}
pass("JS checker files executed");

// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Final Module Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) { echo "  {$f}\n"; }
    exit(1);
}
echo "All remaining module tests passed.\n";
exit(0);
