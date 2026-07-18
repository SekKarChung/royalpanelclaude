<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/lib/orders_page.php';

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

check(ordersPositivePage(null) === 1, 'missing page becomes 1');
check(ordersPositivePage('0') === 1, 'zero page becomes 1');
check(ordersPositivePage('-4') === 1, 'negative page becomes 1');
check(ordersPositivePage('abc') === 1, 'nonnumeric page becomes 1');
check(ordersPositivePage('3') === 3, 'positive integer page is preserved');

$idFilter = ordersBuildFilter('completed', ['filter' => 'id', 'search' => '12, 34']);
check(str_contains($idFilter['sql'], 'orders.order_status = :order_status'), 'status is parameterized');
check(str_contains($idFilter['sql'], 'orders.order_id IN (:order_id_0, :order_id_1)'), 'ID list uses placeholders');
check($idFilter['params']['order_id_0'] === 12, 'first ID is integer');
check($idFilter['params']['order_id_1'] === 34, 'second ID is integer');

$nameFilter = ordersBuildFilter('all', ['filter' => 'service_name', 'search' => "x%' OR 1=1 --"]);
check(!str_contains($nameFilter['sql'], "OR 1=1"), 'search text is absent from SQL');
check($nameFilter['params']['search_like'] === "%x\\%' OR 1=1 --%", 'LIKE metacharacters are escaped in bound value');

$shortFilter = ordersBuildFilter('all', ['filter' => 'all', 'search' => 'ab']);
check(str_contains($shortFilter['sql'], '1 = 0'), 'two-character broad search returns no rows');

$query = ordersBuildPaginationQuery([
    'filter' => 'service_name',
    'search' => 'likes & views',
    'subscription_posts' => '55',
    'type' => 'new',
]);
check($query === 'filter=service_name&search=likes%20%26%20views&subscription_posts=55&type=new', 'pagination query is stable and encoded');

check(ordersSafeExternalUrl('https://example.com/a') === 'https://example.com/a', 'HTTPS link accepted');
check(ordersSafeExternalUrl('http://example.com') === 'http://example.com', 'HTTP link accepted');
check(ordersSafeExternalUrl('javascript:alert(1)') === '', 'javascript link rejected');
check(ordersSafeExternalUrl('data:text/html,x') === '', 'data link rejected');

$now = new DateTimeImmutable('2026-06-10 12:00:00');
$baseOrder = [
    'order_status' => 'completed',
    'refill_type' => 2,
    'refill_period' => 30,
    'order_completed_at' => '2026-06-08 12:00:00',
    'api_orderid' => 9001,
    'order_api' => 1,
];

$cooldown = ordersComputeRefillState($baseOrder, null, $now);
check($cooldown['state'] === 'available', 'first refill is available 48 hours after completion');

$recent = $baseOrder;
$recent['order_completed_at'] = '2026-06-10 00:30:00';
$recentState = ordersComputeRefillState($recent, null, $now);
check($recentState['state'] === 'cooldown', 'first refill waits 24 hours from completion');
check($recentState['available_at'] === '2026-06-11 00:30:00', 'cooldown exposes deterministic available time');

$activeState = ordersComputeRefillState($baseOrder, [
    'refill_status' => 'Pending',
    'status_updated' => '2026-06-10 10:00:00',
    'creation_date' => '2026-06-10 10:00:00',
], $now);
check($activeState['state'] === 'requested', 'active refill hides refill action');

$finalCooldown = ordersComputeRefillState($baseOrder, [
    'refill_status' => 'Rejected',
    'status_updated' => '2026-06-10 10:00:00',
    'creation_date' => '2026-06-09 10:00:00',
], $now);
check($finalCooldown['state'] === 'cooldown', 'final refill starts a new 24-hour cooldown');

$expired = $baseOrder;
$expired['refill_period'] = 1;
$expiredState = ordersComputeRefillState($expired, null, $now);
check($expiredState['state'] === 'expired', 'refill period is measured from completion');

$wrongStatus = $baseOrder;
$wrongStatus['order_status'] = 'inprogress';
check(ordersComputeRefillState($wrongStatus, null, $now)['state'] === 'none', 'non-completed order cannot refill');

echo "orders_page_test: PASS ({$passed} assertions)\n";
