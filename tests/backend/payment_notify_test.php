<?php
/** paymentNotifyAdmin(): the admin "new payment" alert. Run: php tests/backend/payment_notify_test.php */
declare(strict_types=1);
require_once __DIR__ . '/../../core/lib/payment_flow.php';

$sent = [];
$mailFails = false;
function SMSUser($tel, $text) { global $sent; $sent[] = "sms:$tel"; return true; }
function sendMail(array $arr): bool
{
    global $sent, $mailFails;
    if ($mailFails) throw new RuntimeException('SMTP down');
    $sent[] = 'mail:' . $arr['mail'];
    return true;
}

$failures = 0;
function expect(bool $ok, string $label): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . "  {$label}\n";
    if (!$ok) $failures++;
}

$base = ['admin_telephone' => '60123456789', 'admin_mail' => 'admin@example.invalid'];
$cases = [
    'alerts off sends nothing' => [['alert_newpayment' => 1, 'alert_type' => 3], []],
    'setting missing sends nothing' => [[], []],
    'type 1 sends SMS only' => [['alert_newpayment' => 2, 'alert_type' => 1], ['sms:60123456789']],
    'type 2 sends e-mail only' => [['alert_newpayment' => 2, 'alert_type' => 2], ['mail:admin@example.invalid']],
    'type 3 sends both' => [['alert_newpayment' => 2, 'alert_type' => 3], ['sms:60123456789', 'mail:admin@example.invalid']],
];
foreach ($cases as $label => [$settings, $expected]) {
    $sent = [];
    paymentNotifyAdmin($settings + $base, 10.5, 'MYR', 'Stripe');
    expect($sent === $expected, $label);
}

$sent = [];
paymentNotifyAdmin(['alert_newpayment' => 2, 'alert_type' => 3, 'admin_mail' => ''] + ['admin_telephone' => ''], 1, 'MYR', 'Stripe');
expect($sent === [], 'no recipient configured sends nothing');

$mailFails = true;
$sent = [];
$threw = false;
try {
    paymentNotifyAdmin(['alert_newpayment' => 2, 'alert_type' => 3] + $base, 1, 'MYR', 'Stripe');
} catch (Throwable $e) {
    $threw = true;
}
expect(!$threw && $sent === ['sms:60123456789'], 'a failing mailer never throws into the settled payment');

exit($failures === 0 ? 0 : 1);
