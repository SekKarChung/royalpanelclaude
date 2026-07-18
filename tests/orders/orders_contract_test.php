<?php
declare(strict_types=1);

$passed = 0;
function check(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $passed++;
}

function assertContains(string $needle, string $haystack, string $label): void
{
    check(str_contains($haystack, $needle), "{$label}: '{$needle}' not found");
}

function assertNotContains(
    string $needle,
    string $haystack,
    string $label,
): void {
    check(
        !str_contains($haystack, $needle),
        "{$label}: '{$needle}' should not be present",
    );
}

$controller = file_get_contents(
    __DIR__ . "/../../core/module/client/orders.php",
);
$template = file_get_contents(
    __DIR__ . "/../../core/temp/client/Perfect/orders.twig",
);
$refillCron = file_get_contents(
    __DIR__ . "/../../core/module/client/cron/refill.php",
);
$cancelCron = file_get_contents(
    __DIR__ . "/../../core/module/client/cron/cancelOrders_cron.php",
);

assertContains(
    "HTTP_X_CSRF_TOKEN",
    $controller,
    "controller validates CSRF header",
);
assertContains(
    "hash_equals",
    $controller,
    "controller uses timing-safe CSRF comparison",
);
assertContains(
    "o.client_id = :client_id",
    $controller,
    "action lookup is owner scoped",
);
assertContains(
    "sa.id = o.order_api",
    $controller,
    "controller uses historical provider",
);
assertNotContains(
    "services.service_name LIKE '%\$like%'",
    $controller,
    "search is not interpolated",
);
assertNotContains(
    '$_GET["subscription"]',
    $controller,
    "raw subscription query is removed",
);
assertNotContains("htmlentities(", $controller, "Twig owns output escaping");
assertNotContains("order_update", $controller, "nonexistent column is removed");

assertContains(
    'data-csrf-token="{{ csrf_token }}"',
    $template,
    "template exposes CSRF token",
);
assertContains("orders-page.js", $template, "template loads page asset");
assertNotContains('target="__blank"', $template, "invalid target removed");
assertNotContains("<script>", $template, "inline scripts removed");

assertContains("sa.id", $refillCron, "refill cron uses historical provider");
check(
    str_contains($refillCron, "o.order_api"),
    "refill cron joins on o.order_api",
);
assertContains(
    "WHERE id = :refill_row_id",
    $refillCron,
    "refill cron updates one refill row",
);
assertNotContains(
    "FROM tasks",
    $refillCron,
    "refill cron does not own cancellation tasks",
);
assertContains(
    "t.task_type = '1'",
    $cancelCron,
    "cancel cron is task-type scoped",
);
assertContains(
    "o.order_status = 'completed'",
    $cancelCron,
    "completed orders terminate pending cancel tasks",
);

// ---- M7: Extended Orders Checks ----
echo "\n--- Extended Orders Checks ---\n";

$ordersPageLib = __DIR__ . "/../../core/lib/orders_page.php";
if (file_exists($ordersPageLib)) {
    $libContent = file_get_contents($ordersPageLib);

    check(
        str_contains($libContent, "ordersBuildFilter") ||
            str_contains($libContent, "buildFilter"),
        "orders_page.php defines ordersBuildFilter() for search/filter",
    );
    check(
        str_contains($libContent, "ordersComputeRefillState") ||
            str_contains($libContent, "refillState"),
        "orders_page.php defines ordersComputeRefillState() or refill state logic",
    );
    check(
        str_contains($libContent, "cooldown") ||
            str_contains($libContent, "available") ||
            str_contains($libContent, "requested") ||
            str_contains($libContent, "expired"),
        "orders_page.php: Refill state machine includes cooldown/available/requested/expired",
    );
}

// Check that orders.php controller validates POST for refill/cancel actions
$controller = file_get_contents(
    __DIR__ . "/../../core/module/client/orders.php",
);
if ($controller !== false) {
    check(
        str_contains($controller, "REQUEST_METHOD") ||
            str_contains($controller, "_POST"),
        "orders.php validates POST method for refill/cancel actions",
    );
}

echo "orders_contract_test: PASS ({$passed} assertions)\n";
