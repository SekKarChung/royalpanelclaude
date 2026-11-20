<?php
/**
 * Subscriptions audit regression guards.
 * Run: php tests/subscriptions_audit_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function check(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "PASS  $msg\n"; } else { $failed++; echo "FAIL  $msg\n"; }
}
function src(string $rel): string
{
    global $root;
    return (string) file_get_contents($root . '/' . $rel);
}

require $root . '/core/lib/subscription_actions.php';

check(subs_can_transition('active', 'paused') === true, 'active -> paused allowed');
check(subs_can_transition('completed', 'active') === false, 'completed -> active blocked');
check(subs_can_transition('limit', 'canceled') === true, 'limit -> canceled allowed');
check(subs_can_transition('expired', 'paused') === false, 'expired -> paused blocked');
check(subs_status_label('limit') === 'Low Balance', 'limit label');

$helper = src('core/lib/subscription_actions.php');
check(str_contains($helper, "\$to === 'canceled' || \$to === 'paused'"), 'pause stops provider order');
check(str_contains($helper, 'api_orderid = 0'), 'resume detaches old provider order');
check(str_contains($helper, "'orders' => \$apiOrderId"), 'provider cancel uses orders param');

$client = src('core/module/client/subscriptions.php');
check(str_contains($client, 'subscriptions_parentid'), 'client list excludes child orders');
check(!str_contains($client, 'new SmmApi'), 'client controller no longer calls provider directly');

check(!str_contains(src('core/temp/client/Perfect/subscriptions.twig'), 'status_name =='), 'twig badges use raw status');

$tpl = src('core/temp/admin/subscriptions.php');
check(!str_contains($tpl, 'id="form-pause-'), 'admin template has no nested row forms');
check(!str_contains($tpl, 'confirmFormHidden'), 'admin template modal simplified');

$ctl = src('core/module/admin/subscriptions.php');
check(!str_contains($ctl, 'INNER JOIN clients'), 'admin list uses LEFT JOIN clients');
check(!str_contains($ctl, 'is_numeric(route(2))'), 'admin page param is ctype_digit');

$act = src('core/lib/admin_subscriptions_actions.php');
check(!str_contains($act, '"action" => "pause"'), 'admin never sends provider pause');
check(str_contains($act, "'cronpending' : ''"), 'force refetch never writes NULL order_detail');

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
