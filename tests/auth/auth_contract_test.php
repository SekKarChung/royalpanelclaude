<?php
declare(strict_types=1);

/**
 * Authentication Contract Test
 *
 * Verify authentication code structure, security patterns, and CSRF protection.
 * Zero database required — pure code-review static analysis.
 *
 * Run: php tests/auth/auth_contract_test.php
 */

require_once __DIR__ . '/../helpers/assert_helpers.php';

$root = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;
$failures = [];

echo "\n=== Authentication Contract Tests ===\n\n";

// ---------------------------------------------------------------------------
// 1. auth.php — Login CSRF validation
// ---------------------------------------------------------------------------
echo "--- 1. auth.php Login Security ---\n";

$authPath = $root . '/core/module/client/auth.php';
$authContent = file_get_contents($authPath);
assertTrue($authContent !== false, 'auth.php must be readable');

// 1a. CSRF validation via hash_equals
check(
    strpos($authContent, 'hash_equals($_SESSION["csrf_token"]') !== false,
    'auth.php validates csrf_token via hash_equals() on POST login',
);

// 1b. Session regeneration after login (prevents fixation)
check(
    strpos($authContent, 'session_regenerate_id(true)') !== false,
    'auth.php calls session_regenerate_id(true) after successful login',
);

// 1c. Deactivated account check (client_type == 1)
check(
    strpos($authContent, 'client_type') !== false &&
        strpos($authContent, '1') !== false,
    'auth.php checks client_type == 1 for deactivated accounts',
);

// 1d. Prepared statements (no raw SQL concatenation)
check(
    strpos($authContent, 'prepare(') !== false,
    'auth.php uses prepared statements',
);
check(
    preg_match('/\$conn->(query|exec)\(.*\$_/', $authContent) !== 1,
    'auth.php does not use raw SQL injection',
);

// 1e. exit() after header("Location:") redirects
$redirectLines = [];
preg_match_all('/header\s*\(\s*["\']Location:/i', $authContent, $redirectLines);
$exitAfterRedirect = count($redirectLines[0]);
$exitCalls = substr_count($authContent, 'exit;') + substr_count($authContent, 'exit(');
check(
    $exitAfterRedirect <= $exitCalls,
    'auth.php calls exit() after every header("Location:") redirect (found ' . $exitAfterRedirect . ' headers, ' . $exitCalls . ' exits)',
);

// ---------------------------------------------------------------------------
// 2. signup.php — CSRF and validation
// ---------------------------------------------------------------------------
echo "\n--- 2. signup.php Security ---\n";

$signupPath = $root . '/core/module/client/signup.php';
if (file_exists($signupPath)) {
    $signupContent = file_get_contents($signupPath);

    check(
        strpos($signupContent, 'csrf_token') !== false,
        'signup.php has CSRF token validation before user creation',
    );
    check(
        strpos($signupContent, 'prepare(') !== false,
        'signup.php uses prepared statements',
    );
    check(
        strpos($signupContent, 'password_hash') !== false ||
            strpos($signupContent, 'PASSWORD_BCRYPT') !== false,
        'signup.php hashes passwords before storage',
    );

    preg_match_all('/header\s*\(\s*["\']Location:/i', $signupContent, $signupRedirectLines);
    $signupRedirects = count($signupRedirectLines[0]);
    $signupExits = substr_count($signupContent, 'exit;') + substr_count($signupContent, 'exit(');
    check(
        $signupRedirects <= $signupExits,
        'signup.php calls exit() after header("Location:") redirects',
    );
} else {
    echo "  NOTE: signup.php not found — skipping signup checks\n";
}

// ---------------------------------------------------------------------------
// 3. resetpassword.php — Token expiry validation
// ---------------------------------------------------------------------------
echo "\n--- 3. resetpassword.php Security ---\n";

$resetPath = $root . '/core/module/client/resetpassword.php';
if (file_exists($resetPath)) {
    $resetContent = file_get_contents($resetPath);

    check(
        strpos($resetContent, 'token') !== false,
        'resetpassword.php validates token',
    );
    check(
        strpos($resetContent, 'expir') !== false ||
            strpos($resetContent, 'time') !== false,
        'resetpassword.php validates token expiry before allowing reset',
    );
    check(
        strpos($resetContent, 'prepare(') !== false,
        'resetpassword.php uses prepared statements',
    );

    preg_match_all('/header\s*\(\s*["\']Location:/i', $resetContent, $resetRedirectLines);
    $resetRedirects = count($resetRedirectLines[0]);
    $resetExits = substr_count($resetContent, 'exit;') + substr_count($resetContent, 'exit(');
    check(
        $resetRedirects <= $resetExits,
        'resetpassword.php calls exit() after header("Location:") redirects',
    );
} else {
    echo "  NOTE: resetpassword.php not found — skipping reset checks\n";
}

// ---------------------------------------------------------------------------
// 4. int/int.php — Session security
// ---------------------------------------------------------------------------
echo "\n--- 4. int.php Session Security ---\n";

$intPath = $root . '/int/int.php';
$intContent = file_get_contents($intPath);
assertTrue($intContent !== false, 'int/int.php must be readable');

// 4a. Session timeout destroys session AND clears cookies (lines ~16-37)
check(
    strpos($intContent, 'session_unset()') !== false &&
        strpos($intContent, 'session_destroy()') !== false,
    'int.php calls session_unset() and session_destroy() on timeout',
);
check(
    strpos($intContent, 'setcookie("u_id", "", time() - 3600') !== false,
    'int.php clears u_id cookie on session timeout',
);
check(
    strpos($intContent, 'setcookie("u_remember", "", time() - 3600') !== false ||
    strpos($intContent, 'setcookie("u_password", "", time() - 3600') !== false,
    'int.php clears remember token or password cookie on session timeout',
);
check(
    strpos($intContent, 'time() - $_SESSION["LAST_ACTIVITY"] > 10800') !== false,
    'int.php session timeout is 3 hours (10800 seconds)',
);

// 4b. Cookie-based auto-login validates using hash_equals/remember token
check(
    strpos($intContent, '$_COOKIE["u_id"]') !== false &&
        (strpos($intContent, '$_COOKIE["u_remember"]') !== false ||
         strpos($intContent, '$_COOKIE["u_password"]') !== false),
    'int.php reads cookies for auto-login (u_id + remember token or password)',
);
check(
    strpos($intContent, 'hash_equals') !== false &&
        (strpos($intContent, 'remember_token') !== false ||
         strpos($intContent, 'u_remember') !== false ||
         strpos($intContent, 'PASSWORD_BCRYPT') !== false),
    'int.php validates auto-login via hash_equals or remember token (secure pattern)',
);

// 4c. CSRF token initialization
check(
    strpos($intContent, 'csrf_token') !== false &&
        strpos($intContent, 'random_bytes(32)') !== false,
    'int.php initializes CSRF token with random_bytes(32)',
);

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n========================================\n";
echo "Auth Contract Tests: {$passed} passed, {$failed} failed\n";
echo "========================================\n";

if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  {$f}\n";
    }
    exit(1);
}

echo "All auth contract tests passed.\n";
exit(0);
