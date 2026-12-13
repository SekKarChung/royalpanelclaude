<?php
$root = dirname(__DIR__, 2);
$failed = 0;
function src(string $rel): string
{
    global $root;
    return (string) file_get_contents($root . '/' . $rel);
}
function check(string $label, bool $ok): void
{
    global $failed;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $label . "\n";
    if (!$ok) {
        $failed++;
    }
}

check('payment_flow awards referrals through referralAward', str_contains(src('core/lib/payment_flow.php'), 'referralAward(') && !str_contains(src('core/lib/payment_flow.php'), 'referralCommission'));
check('payment_flow selects clients.referral', str_contains(src('core/lib/payment_flow.php'), 'clients.referral'));
check('payment_flow stores the bonus amount', str_contains(src('core/lib/payment_flow.php'), 'payment_bonus_amount=:bonus_amount'));
check('controller has no absolute referral balance write', !str_contains(src('int/scriptFunc/controller.php'), 'balance = :balance'));
check('controller dropped crypt_chip', !str_contains(src('int/scriptFunc/controller.php'), 'crypt_chip'));
check('billplz callback settles server-side', str_contains(src('core/module/client/billplz.php'), 'paymentSettleBillplz(') && !str_contains(src('core/module/client/billplz.php'), 'reference_1'));
check('toyyib callback settles server-side', str_contains(src('core/module/client/toyyib.php'), 'paymentSettleToyyib(') && !str_contains(src('core/module/client/toyyib.php'), 'paymentFail'));
check('billplz initiator stores bill id', str_contains(src('core/module/client/payment_handlers/billplz.php'), 'payment_gateway_object_id'));
check('toyyib initiator stores bill code', str_contains(src('core/module/client/payment_handlers/toyyibpay.php'), 'payment_gateway_object_id'));
check('curlec callback uses bound, authenticated gateway verification', str_contains(src('core/module/client/curlec.php'), 'paymentSettleCurlec(') && str_contains(src('core/lib/payment_gateway_verify.php'), 'p.payment_method=45') && str_contains(src('core/lib/payment_gateway_verify.php'), 'hash_equals($expected, $signature)'));
check('senangpay scopes by method and Fiuu settlement is unavailable pending verification', str_contains(src('core/module/client/senangpay.php'), 'payment_method = 43') && str_contains(src('core/module/client/fiuu.php'), 'http_response_code(503)') && !str_contains(src('core/module/client/fiuu.php'), 'paymentComplete('));
check('expire cron reconciles first', str_contains(src('core/module/client/cron/expire_payments.php'), 'paymentReconcile('));
check('payment.php reduced to Stripe', substr_count(src('core/module/client/payment.php'), "\n") < 400);
check('stripe handles async success', str_contains(src('core/module/client/payment.php'), 'checkout.session.async_payment_succeeded'));
check('login account throttle includes IP', str_contains(src('core/module/client/auth.php'), "'|' . (string) GetIP()") && str_contains(src('core/module/admin/login.php'), "'|' . (string) GetIP()"));
check('global limiter exempts payment callbacks', str_contains(src('int/int.php'), '$rateLimitExempt'));
check('api retry window exists', str_contains(src('core/module/client/api.php'), '$existingAgeSeconds'));
check('transfer duplicate guard exists', str_contains(src('core/module/client/transferfunds.php'), 'Duplicate transfer.'));
check('cron has no hard-coded timezone', !str_contains(src('core/module/client/cron/config.php'), 'Kuala_Lumpur'));
// run_migration_cli.php loads its list from migration_registry.php.
check('money migration registered', array_key_exists('20261110_money_decimal_008.php', require dirname(__DIR__, 2) . '/core/module/admin/migrations/migration_registry.php'));

exit($failed === 0 ? 0 : 1);
