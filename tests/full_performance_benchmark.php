<?php
declare(strict_types=1);
$baseUrl = "http://127.0.0.1:8080";
$root = dirname(__DIR__);
$config = require $root . "/int/config.php";

try {
    $conn = new PDO(
        "mysql:host={$config["db"]["host"]};dbname={$config["db"]["name"]};charset=utf8mb4",
        $config["db"]["user"],
        $config["db"]["pass"],
    );
} catch (Exception $e) {
    die("DB: {$e->getMessage()}\n");
}

$testUser = "perf_" . bin2hex(random_bytes(4));
$conn
    ->prepare(
        "INSERT INTO clients SET first_name='Perf', last_name='T', username=:un, email=:em, password=:pw, balance=1000, register_date=NOW(), apikey=:ak, timezone='0'",
    )
    ->execute([
        "un" => $testUser,
        "em" => $testUser . "@t.local",
        "pw" => md5(sha1(md5("Pass123!"))),
        "ak" => bin2hex(random_bytes(16)),
    ]);
$userId = $conn->lastInsertId();
$conn
    ->prepare("UPDATE clients SET access=:acc WHERE client_id=:id")
    ->execute([
        "acc" => json_encode([
            "admin_access" => true,
            "users" => true,
            "orders" => true,
            "services" => true,
            "payments" => true,
            "tickets" => true,
            "subscriptions" => true,
            "dripfeed" => true,
            "reports" => true,
            "settings" => true,
        ]),
        "id" => $userId,
    ]);
echo "Created: {$testUser} (admin)\n";

function login(string $url, string $user, string $pass): string
{
    $ch = curl_init($url . "/auth/login");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    preg_match("/Set-Cookie:\s*([^=]+=[^;]+)/mi", $resp, $cm);
    preg_match('/name="csrf_token" value="([^"]+)"/', $resp, $tm);
    curl_close($ch);
    if (empty($tm[1])) {
        return "";
    }
    $ch = curl_init($url . "/auth/login");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            "username" => $user,
            "password" => $pass,
            "csrf_token" => $tm[1],
        ]),
        CURLOPT_COOKIE => $cm[1] ?? "",
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    preg_match("/^Set-Cookie:\s*([^=]+=[^;]+)/mi", $resp, $m);
    curl_close($ch);
    return $m[1] ?? "";
}

$session = login($baseUrl, $testUser, "Pass123!");

function bm(string $url, string $cookie = ""): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    if ($cookie) {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $start = microtime(true);
    $resp = curl_exec($ch);
    $t = (microtime(true) - $start) * 1000;
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $kb = round(strlen($resp) / 1024, 1);
    curl_close($ch);
    return ["ms" => round($t, 1), "kb" => $kb, "code" => $code];
}

echo "\n======================================================================\n";
echo "     ALL PAGES PERFORMANCE BENCHMARK (FRONTEND + BACKEND)             \n";
echo "======================================================================\n\n";

$results = [];

function test(
    string $group,
    array $pages,
    string $cookie,
    array &$results,
    string $base,
): void {
    echo "--- {$group} ---\n";
    foreach ($pages as $path => $label) {
        $r = bm($base . $path, $cookie);
        $results[] = [
            "label" => $label,
            "ms" => $r["ms"],
            "kb" => $r["kb"],
            "code" => $r["code"],
        ];
        $s =
            $r["code"] === 200
                ? "OK"
                : ($r["code"] === 302
                    ? "RD"
                    : (string) $r["code"]);
        $c = $r["ms"] < 1000 ? "🟢" : ($r["ms"] < 3000 ? "🟡" : "🔴");
        printf(
            "  %-30s %s %5d ms %7s KB [%s]\n",
            $label,
            $c,
            $r["ms"],
            $r["kb"],
            $s,
        );
    }
    echo "\n";
}

test(
    "PUBLIC PAGES",
    [
        "/" => "Home",
        "/auth/login" => "Login",
        "/auth/signup" => "Signup",
        "/auth/resetpassword" => "Reset Password",
        "/blog" => "Blog",
        "/terms" => "Terms",
    ],
    "",
    $results,
    $baseUrl,
);

test(
    "AUTHENTICATED FRONTEND",
    [
        "/" => "Dashboard",
        "/services" => "Services",
        "/neworder" => "New Order",
        "/orders" => "Orders",
        "/addfunds" => "Add Funds",
        "/account" => "Account",
        "/tickets" => "Tickets",
        "/affiliates" => "Affiliates",
        "/massorder" => "Mass Order",
        "/transferfunds" => "Transfers",
        "/subscriptions" => "Subscriptions",
        "/dripfeeds" => "Dripfeeds",
        "/refill" => "Refill",
        "/api" => "API Docs",
        "/funds-load-history" => "Funds History",
        "/kupon" => "Coupons",
        "/massorder_details" => "Mass Order Dtl",
        "/service" => "Service Dtl",
    ],
    $session,
    $results,
    $baseUrl,
);

test(
    "ADMIN BACKEND",
    [
        "/admin" => "Dashboard",
        "/admin/clients" => "Clients",
        "/admin/orders" => "Orders",
        "/admin/services" => "Services",
        "/admin/payments" => "Payments",
        "/admin/settings" => "Settings",
        "/admin/tickets" => "Tickets",
        "/admin/subscriptions" => "Subscriptions",
        "/admin/dripfeeds" => "Dripfeeds",
        "/admin/reports" => "Reports",
        "/admin/appearance" => "Appearance",
        "/admin/broadcasts" => "Broadcasts",
        "/admin/child-panels" => "Child Panels",
        "/admin/manager" => "Manager",
        "/admin/account" => "Account",
        "/admin/logs" => "Logs",
        "/admin/kuponlar" => "Coupons",
        "/admin/refill" => "Refill",
        "/admin/tasks" => "Tasks",
        "/admin/update-prices" => "Update Prices",
        "/admin/cron-sync" => "Cron Sync",
        "/admin/provider_logs" => "Provider Logs",
        "/admin/guard_logs" => "Guard Logs",
        "/admin/smmpanel_code" => "SMM Code",
    ],
    $session,
    $results,
    $baseUrl,
);

test(
    "CRON ENDPOINTS",
    [
        "/core/module/client/cron/api_orders.php?key={$config["cron_secret_key"]}" => "API Orders",
        "/core/module/client/cron/dripfeed.php?key={$config["cron_secret_key"]}" => "Dripfeed",
        "/core/module/client/cron/refill.php?key={$config["cron_secret_key"]}" => "Refill",
        "/core/module/client/cron/providers.php?key={$config["cron_secret_key"]}" => "Providers",
        "/core/module/client/cron/sync.php?key={$config["cron_secret_key"]}" => "Sync",
        "/core/module/client/cron/expire_payments.php?key={$config["cron_secret_key"]}" => "Expire Payments",
        "/core/module/client/cron/balance_alert.php?key={$config["cron_secret_key"]}" => "Balance Alert",
    ],
    "",
    $results,
    $baseUrl,
);

echo "======================================================================\n";
echo "                      PERFORMANCE SUMMARY                             \n";
echo "======================================================================\n\n";

$fast = count(array_filter($results, fn($r) => $r["ms"] < 1000));
$med = count(
    array_filter($results, fn($r) => $r["ms"] >= 1000 && $r["ms"] < 3000),
);
$slow = count(array_filter($results, fn($r) => $r["ms"] >= 3000));
$total = count($results);
$avgAll = round(array_sum(array_column($results, "ms")) / $total, 1);

echo "  Total pages tested: {$total}\n";
echo "  Fast    (< 1 sec):  {$fast}\n";
echo "  Medium  (1-3 sec):  {$med}\n";
echo "  Slow    (> 3 sec):  {$slow}\n";
echo "  Average load time:  {$avgAll} ms\n\n";

usort($results, fn($a, $b) => $b["ms"] - $a["ms"]);
echo "--- TOP 10 SLOWEST ---\n";
foreach (array_slice($results, 0, 10) as $i => $r) {
    $icon = $r["ms"] < 1000 ? "🟢" : ($r["ms"] < 3000 ? "🟡" : "🔴");
    printf(
        "  %2d. {$icon} %-30s %5d ms  %s KB\n",
        $i + 1,
        $r["label"],
        $r["ms"],
        $r["kb"],
    );
}

usort($results, fn($a, $b) => $b["kb"] - $a["kb"]);
echo "\n--- TOP 5 LARGEST ---\n";
foreach (array_slice($results, 0, 5) as $i => $r) {
    printf(
        "  %2d. %-30s %s KB  (%d ms)\n",
        $i + 1,
        $r["label"],
        $r["kb"],
        $r["ms"],
    );
}

echo "\n--- GRADE ---\n";
if ($slow === 0 && $avgAll < 500) {
    echo "  🟢 EXCELLENT — Every page under 1 second\n";
} elseif ($slow === 0) {
    echo "  🟡 GOOD — Average under 1 second\n";
} elseif ($slow <= 3) {
    echo "  🟠 ACCEPTABLE — {$slow} slow pages\n";
} else {
    echo "  🔴 NEEDS OPTIMIZATION — {$slow} slow pages\n";
}

$conn->prepare("DELETE FROM clients WHERE username=?")->execute([$testUser]);
echo "\n  Test user cleaned up\n======================================================================\n";
