<?php
// Static contract checks for the backend hardening plan. Run: php tests/backend/static_contract_test.php
$root = dirname(__DIR__, 2);
$failures = 0;

function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? "PASS" : "FAIL") . "  " . $label . "\n";
    if (!$ok) {
        $failures++;
    }
}

function src(string $rel): string
{
    global $root;
    return (string) file_get_contents($root . "/" . $rel);
}

check("payeer.php retired (410)", str_contains(src("core/module/client/payeer.php"), "http_response_code(410)"));
check("cbase.php retired (410)", str_contains(src("core/module/client/cbase.php"), "http_response_code(410)"));
check("payment_flow has paymentLockPending", str_contains(src("core/lib/payment_flow.php"), "function paymentLockPending"));
check(
    "payment.php contains only the reviewed Stripe handler",
    !str_contains(src("core/module/client/payment.php"), "each(")
        && !str_contains(src("core/module/client/payment.php"), "AABBCCDDEEFF")
        && substr_count(src("core/module/client/payment.php"), "paymentComplete(") === 1
        && substr_count(src("core/module/client/payment.php"), "\n") < 400
);
check(
    "payment.php has no absolute balance write",
    !str_contains(src("core/module/client/payment.php"), "balance=:balance WHERE client_id")
);
check("API key uses random_bytes", str_contains(src("int/scriptFunc/controller.php"), 'bin2hex(random_bytes(16))'));
check("no md5(rand()) in funds-load-history", !str_contains(src("core/module/client/funds-load-history.php"), "md5(rand("));
check("die() ternary is parenthesised", str_contains(src("int/int.php"), '(($debugConfig["display_errors"] ?? false)'));
check("api.php has status label helper", str_contains(src("core/module/client/api.php"), "function apiOrderStatusLabel"));
check("api_orders queue no longer filters order_error", !str_contains(src("core/module/client/cron/api_orders.php"), "orders.order_error = :error"));
check("api_orders has refund helper", str_contains(src("core/module/client/cron/api_orders.php"), "function apiOrdersFailAndRefund"));
check("site_orders re-checks status under lock", substr_count(src("core/module/client/cron/site_orders.php"), "FOR UPDATE") >= 2);
check("no SQL concat of \$statu", !str_contains(src("int/scriptFunc/controller.php"), "\" . \$statu . \""));
check("_test_reports.php removed", !file_exists($root . "/_test_reports.php"));

exit($failures === 0 ? 0 : 1);
