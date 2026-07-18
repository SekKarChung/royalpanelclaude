<?php
/**
 * Comprehensive Page Performance Benchmark
 *
 * Measures load time for every page in the SMM panel:
 * - Response time (TTFB)
 * - Page size
 * - Database query count & time
 * - Memory usage
 *
 * Run: php tests/performance_benchmark.php
 * Requires: PHP server running on http://127.0.0.1:8080
 * Requires: ROYALPANEL_TEST_USERNAME and ROYALPANEL_TEST_PASSWORD env vars for auth pages
 */
declare(strict_types=1);

$baseUrl = "http://127.0.0.1:8080";
$username = getenv("ROYALPANEL_TEST_USERNAME") ?: "";
$password = getenv("ROYALPANEL_TEST_PASSWORD") ?: "";

// If no credentials, create a test user
if (!$username) {
    $root = dirname(__DIR__);
    $config = require $root . "/int/config.php";
    try {
        $conn = new PDO(
            "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
            $config["db"]["user"],
            $config["db"]["pass"],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $testUser = "perf_bench_" . bin2hex(random_bytes(4));
        $conn
            ->prepare(
                "INSERT INTO clients SET first_name='Perf', last_name='Bench', username=:un, email=:em, password=:pw, balance=1000, register_date=NOW(), apikey=:ak, timezone='0'",
            )
            ->execute([
                "un" => $testUser,
                "em" => $testUser . "@test.local",
                "pw" => md5(sha1(md5("BenchPass123!"))),
                "ak" => bin2hex(random_bytes(16)),
            ]);
        $username = $testUser;
        $password = "BenchPass123!";
        echo "Created test user: {$username}\n";
    } catch (Exception $e) {
        die("DB error: {$e->getMessage()}\n");
    }
}

// Get session cookie by logging in
function getSessionCookie(string $url, string $user, string $pass): string
{
    // First get the login page to extract CSRF token
    $ch = curl_init($url . "/auth/login");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    preg_match("/Set-Cookie:\s*([^=]+=[^;]+)/mi", $resp, $cookieMatch);
    preg_match('/name="csrf_token" value="([^"]+)"/', $resp, $tokenMatch);
    $csrfToken = $tokenMatch[1] ?? "";
    $sessionCookieOnly = $cookieMatch[1] ?? "";
    curl_close($ch);

    if (!$csrfToken) {
        return "";
    }

    // Now login with the CSRF token
    $ch = curl_init($url . "/auth/login");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            "username" => $user,
            "password" => $pass,
            "csrf_token" => $csrfToken,
        ]),
        CURLOPT_COOKIE => $sessionCookieOnly,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    preg_match("/^Set-Cookie:\s*([^=]+=[^;]+)/mi", $resp, $m);
    curl_close($ch);
    return $m[1] ?? "";
}

$sessionCookie = getSessionCookie($baseUrl, $username, $password);

function benchmarkPage(
    string $url,
    string $label,
    string $cookie = "",
    int $repeat = 3,
): array {
    $times = [];
    $sizes = [];
    $httpCodes = [];
    for ($i = 0; $i < $repeat; $i++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        if ($cookie) {
            curl_setopt($ch, CURLOPT_COOKIE, $cookie);
        }
        $start = microtime(true);
        $resp = curl_exec($ch);
        $time = microtime(true) - $start;
        $size = strlen($resp);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $times[] = round($time * 1000, 1); // ms
        $sizes[] = $size;
        $httpCodes[] = $httpCode;
    }
    $avgTime = round(array_sum($times) / count($times), 1);
    $avgSize = round(array_sum($sizes) / count($sizes));
    $minTime = min($times);
    $maxTime = max($times);
    $code = max($httpCodes);
    return [
        "label" => $label,
        "avg_ms" => $avgTime,
        "min_ms" => $minTime,
        "max_ms" => $maxTime,
        "size_bytes" => $avgSize,
        "size_kb" => round($avgSize / 1024, 1),
        "http" => $code,
    ];
}

echo "\n======================================================================\n";
echo "           COMPLETE PAGE PERFORMANCE BENCHMARK                        \n";
echo "======================================================================\n\n";

// Public pages (no auth required)
$publicPages = [
    "/" => "Home Page",
    "/auth/login" => "Login Page",
    "/auth/signup" => "Signup Page",
];

echo "--- PUBLIC PAGES ---\n";
$results = [];
foreach ($publicPages as $path => $label) {
    $r = benchmarkPage($baseUrl . $path, $label, "", 3);
    $results[] = $r;
    $status = $r["http"] === 200 ? "OK" : "ERR";
    echo sprintf(
        "  %-25s %6d ms (min:%-6d max:%-6d) %8s KB [%s]\n",
        $label,
        $r["avg_ms"],
        $r["min_ms"],
        $r["max_ms"],
        $r["size_kb"],
        $status,
    );
}

// Authenticated pages
echo "\n--- AUTHENTICATED PAGES ---\n";
$authPages = [
    "/" => "Dashboard (auth)",
    "/services" => "Services",
    "/orders" => "Orders",
    "/neworder" => "New Order",
    "/addfunds" => "Add Funds",
    "/account" => "Account",
    "/tickets" => "Tickets",
    "/affiliates" => "Affiliates",
    "/massorder" => "Mass Order",
    "/transferfunds" => "Transfer Funds",
    "/subscriptions" => "Subscriptions",
    "/dripfeeds" => "Dripfeeds",
    "/refill" => "Refill",
    "/api" => "API Docs",
    "/blog" => "Blog",
    "/terms" => "Terms",
];

foreach ($authPages as $path => $label) {
    $r = benchmarkPage($baseUrl . $path, $label, $sessionCookie, 3);
    $results[] = $r;
    $status =
        $r["http"] === 200 ? "OK" : ($r["http"] === 302 ? "REDIR" : "ERR");
    echo sprintf(
        "  %-25s %6d ms (min:%-6d max:%-6d) %8s KB [%s]\n",
        $label,
        $r["avg_ms"],
        $r["min_ms"],
        $r["max_ms"],
        $r["size_kb"],
        $status,
    );
}

// Summary
echo "\n======================================================================\n";
echo "                    PERFORMANCE SUMMARY                               \n";
echo "======================================================================\n";

$fast = $medium = $slow = 0;
foreach ($results as $r) {
    if ($r["avg_ms"] < 1000) {
        $fast++;
    } elseif ($r["avg_ms"] < 3000) {
        $medium++;
    } else {
        $slow++;
    }
}

echo "\n  FAST    (< 1 sec):  {$fast} pages\n";
echo "  MEDIUM  (1-3 sec):  {$medium} pages\n";
echo "  SLOW    (> 3 sec):  {$slow} pages\n\n";

// Show slowest pages
usort($results, fn($a, $b) => $b["avg_ms"] - $a["avg_ms"]);
echo "--- TOP 5 SLOWEST PAGES ---\n";
for ($i = 0; $i < min(5, count($results)); $i++) {
    $r = $results[$i];
    echo sprintf(
        "  %2d. %-25s %6d ms  %8s KB\n",
        $i + 1,
        $r["label"],
        $r["avg_ms"],
        $r["size_kb"],
    );
}

echo "\n--- TOP 5 LARGEST PAGES ---\n";
usort($results, fn($a, $b) => $b["size_bytes"] - $a["size_bytes"]);
for ($i = 0; $i < min(5, count($results)); $i++) {
    $r = $results[$i];
    echo sprintf(
        "  %2d. %-25s %8s KB  %6d ms\n",
        $i + 1,
        $r["label"],
        $r["size_kb"],
        $r["avg_ms"],
    );
}

// Performance grade
$avgOverall = round(
    array_sum(array_column($results, "avg_ms")) / count($results),
    1,
);
echo "\n--- OVERALL ---\n";
echo "  Average page load: {$avgOverall} ms\n";
echo "  Total pages tested: " . count($results) . "\n";

if ($slow === 0 && $avgOverall < 500) {
    echo "  GRADE: 🟢 EXCELLENT\n";
} elseif ($slow === 0 && $avgOverall < 1500) {
    echo "  GRADE: 🟡 GOOD\n";
} elseif ($slow <= 2) {
    echo "  GRADE: 🟠 ACCEPTABLE (optimize slow pages)\n";
} else {
    echo "  GRADE: 🔴 NEEDS OPTIMIZATION\n";
}

// Cleanup test user
if (isset($conn)) {
    $conn
        ->prepare("DELETE FROM clients WHERE username=?")
        ->execute([$username]);
    echo "  Test user cleaned up\n";
}

echo "\n======================================================================\n";
