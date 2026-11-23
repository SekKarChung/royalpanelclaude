<?php
/**
 * Unit checks for the admin tools helpers:
 * update-prices (price_update_helpers), coupons (coupon_helpers), logs (log_viewer_helpers).
 */
require __DIR__ . '/../../core/lib/price_update_helpers.php';
require __DIR__ . '/../../core/lib/coupon_helpers.php';
require __DIR__ . '/../../core/lib/log_viewer_helpers.php';

$failures = 0;
function check(bool $ok, string $label): void
{
    global $failures;
    if (!$ok) {
        $failures++;
        echo "FAIL: {$label}\n";
    }
}

/* ----------------------------------------------------------- shared helpers */
check(at_parse_decimal('12,5') === 12.5, 'comma decimal');
check(at_parse_decimal(' 1,200.50 ') === 1200.5, 'thousands separator');
check(at_parse_decimal('abc') === null, 'non-numeric rejected');
check(at_parse_decimal('') === null, 'empty rejected');
check(at_csv_cell('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")", 'csv formula neutralised');
check(at_csv_cell('-5') === '-5', 'negative number kept');
check(at_csv_cell('hello') === 'hello', 'plain csv value kept');
check(at_pagination_window(1, 1) === [], 'single page has no pager');
check(at_pagination_window(5, 10) === [1, null, 3, 4, 5, 6, 7, null, 10], 'pager window with gaps');
check(at_pagination_window(1, 3) === [1, 2, 3], 'small pager');
$now = strtotime('2026-11-22 12:00:00');
check(at_relative_time('2026-11-22 11:59:30', $now) === 'just now', 'relative: just now');
check(at_relative_time('2026-11-22 11:00:00', $now) === '1 h ago', 'relative: hours');
check(at_relative_time('2026-11-20 12:00:00', $now) === '2 d ago', 'relative: days');

/* ------------------------------------------------------------- price update */
[$p, $err] = price_update_parse(['direction' => 'increase', 'method' => 'percent', 'value' => '10', 'scope' => 'all']);
check(!$err && $p['value'] === 10.0 && $p['scope'] === 'all', 'valid increase parses');
check(price_update_compute(2.0, $p, 4) === 2.2, '10% increase');

[$p, $err] = price_update_parse(['new_profit' => '20', 'type' => '3'], 'decrease');
check(!$err && $p['direction'] === 'decrease' && $p['scope'] === 'api', 'legacy fields + decrease route');
check(price_update_compute(10.0, $p, 4) === 8.0, '20% decrease');

[, $err] = price_update_parse(['direction' => 'decrease', 'value' => '100']);
check((bool) $err, '100% decrease rejected (would make services free)');
[, $err] = price_update_parse(['value' => '0']);
check((bool) $err, 'zero rejected');
[, $err] = price_update_parse(['value' => 'abc']);
check((bool) $err, 'text rejected');
[, $err] = price_update_parse(['value' => '1001']);
check((bool) $err, 'over 1000% rejected');

[$p] = price_update_parse(['direction' => 'decrease', 'method' => 'fixed', 'value' => '5']);
check(price_update_compute(3.0, $p, 4) === 0.0001, 'fixed decrease floors at minimum price, never 0');
[$p] = price_update_parse(['direction' => 'increase', 'method' => 'percent', 'value' => '50']);
check(price_update_compute(0.0, $p, 4) === 0.0, 'free service stays free under % increase');
check(price_update_compute(1.23456, $p, 2) === 1.85, 'rounding follows precision');

[$p] = price_update_parse(['value' => '5', 'scope' => 'manual', 'provider_id' => '9', 'category_ids' => ['3', '3', 'x', '7']]);
check($p['provider_id'] === 0, 'provider ignored outside API scope');
check($p['category_ids'] === [3, 7], 'categories cleaned and de-duplicated');
[$where, $binds] = price_update_where($p);
check(strpos($where, 's.service_api = 0') !== false && strpos($where, 'IN (:cat0,:cat1)') !== false && $binds === ['cat0' => 3, 'cat1' => 7], 'where clause for manual + categories');
[$p] = price_update_parse(['value' => '5', 'scope' => 'api', 'provider_id' => '4']);
[$where, $binds] = price_update_where($p);
check(strpos($where, 's.service_api = :provider_id') !== false && $binds['provider_id'] === 4, 'where clause for provider');
check(price_update_describe($p, [4 => 'BestSMM']) === '+5% on API services (BestSMM)', 'describe change');

$dir = sys_get_temp_dir() . '/rp_price_snap_' . bin2hex(random_bytes(4));
$id = price_snapshot_save(['summary' => 'test'], [5 => [1.0, 1.1]], [], $dir);
check($id !== null && price_snapshot_valid_id($id), 'snapshot saved');
$snap = price_snapshot_load((string) $id, $dir);
check($snap && $snap['services'][5] === [1, 1.1] && $snap['undone_at'] === null, 'snapshot loads');
check(price_snapshot_load('../../etc/passwd', $dir) === null, 'snapshot id traversal rejected');
$list = price_snapshot_list(5, $dir);
check(count($list) === 1 && $list[0]['service_count'] === 1 && !isset($list[0]['services']), 'snapshot list summarised');
array_map('unlink', glob($dir . '/*.json') ?: []);
@rmdir($dir);
check(price_same(1.1, 1.10000000001) && !price_same(1.1, 1.1001), 'price comparison');

/* ----------------------------------------------------------------- coupons */
$all = ['is_active' => true, 'expires_at' => true, 'created_at' => true, 'used_at' => true];
$none = ['is_active' => false, 'expires_at' => false, 'created_at' => false, 'used_at' => false];

check(coupon_clean_code("  WELCOME\u{00A0}10 ") === 'WELCOME10', 'code whitespace stripped');
check((bool) preg_match(COUPON_CODE_PATTERN, coupon_generate_code('vip')), 'generated code is valid');
check(strpos(coupon_generate_code('vip'), 'VIP-') === 0, 'generated code keeps prefix');

[$d, $err] = coupon_collect_input(['kuponadi' => 'SPRING-25', 'tutar' => '2,5', 'adet' => '10', 'expires_at' => '2026-12-31', 'is_active' => '1'], $all, false, '2026-11-22');
check(!$err && $d === ['kuponadi' => 'SPRING-25', 'tutar' => 2.5, 'adet' => 10, 'expires_at' => '2026-12-31 23:59:59', 'is_active' => 1], 'valid coupon');
[$d, $err] = coupon_collect_input(['kuponadi' => 'A&B<script>', 'tutar' => '1', 'adet' => '1'], $none);
check((bool) $err, 'unsafe code rejected (no longer stored HTML-escaped)');
[, $err] = coupon_collect_input(['kuponadi' => 'OK123', 'tutar' => '-1', 'adet' => '1'], $none);
check((bool) $err, 'negative amount rejected');
[, $err] = coupon_collect_input(['kuponadi' => 'OK123', 'tutar' => '1', 'adet' => '0'], $none);
check((bool) $err, 'zero uses rejected on create');
[$d, $err] = coupon_collect_input(['tutar' => '1', 'adet' => '0'], $none, true);
check(!$err && $d['adet'] === 0 && !isset($d['kuponadi']), 'zero uses allowed on edit; code not editable');
[, $err] = coupon_collect_input(['kuponadi' => 'OK123', 'tutar' => '1', 'adet' => '1.5'], $none);
check((bool) $err, 'fractional uses rejected');
[, $err] = coupon_collect_input(['kuponadi' => 'OK123', 'tutar' => '1', 'adet' => '1', 'expires_at' => '2026-01-01'], $all, false, '2026-11-22');
check((bool) $err, 'past expiry rejected on create');
[$d] = coupon_collect_input(['kuponadi' => 'OK123', 'tutar' => '1', 'adet' => '1'], $all, false, '2026-11-22');
check($d['expires_at'] === null && $d['is_active'] === 0, 'unchecked active = paused, empty expiry = never');

$now = '2026-11-22 12:00:00';
check(coupon_state(['adet' => 5], $now) === 'active', 'legacy row active');
check(coupon_state(['adet' => 0], $now) === 'depleted', 'depleted');
check(coupon_state(['adet' => 5, 'is_active' => '0'], $now) === 'paused', 'paused');
check(coupon_state(['adet' => 5, 'is_active' => '1', 'expires_at' => '2026-11-21 23:59:59'], $now) === 'expired', 'expired');
check(coupon_block_reason(['adet' => 5, 'is_active' => '1', 'expires_at' => null], $now) === null, 'redeemable');
check(coupon_block_reason(['adet' => 0], $now) === 'This coupon has been depleted.', 'depleted reason');

/* -------------------------------------------------------------------- logs */
$f = log_filters_from_get(['search' => 'bob', 'search_type' => 'username'], '3');
check($f['q'] === 'bob' && $f['field'] === 'username' && $f['page'] === 3 && $f['view'] === 'client', 'legacy log search + route page');
$f = log_filters_from_get(['per' => '999', 'field' => 'evil', 'from' => '2026-02-30', 'cat' => 'nope', 'page' => '-4']);
check($f['per'] === 50 && $f['field'] === 'all' && $f['from'] === null && $f['cat'] === '' && $f['page'] === 1, 'bad filters normalised');
$f = log_filters_from_get(['from' => '2026-11-20', 'to' => '2026-11-01']);
check($f['from'] === '2026-11-01' && $f['to'] === '2026-11-20', 'swapped date range fixed');

$f = log_filters_from_get(['q' => '50%_off', 'cat' => 'login', 'client' => '7', 'from' => '2026-11-01']);
[$where, $binds] = log_client_where($f);
check(strpos($where, 'client_report.client_id = :client_id') !== false && $binds['client_id'] === 7, 'client filter');
check($binds['q_action'] === '%50\%\_off%', 'LIKE wildcards escaped');
check(strpos($where, 'client_report.action LIKE :cat0') !== false, 'category filter');
check($binds['from'] === '2026-11-01 00:00:00', 'from date bound');
[$where, $binds] = log_client_where(log_filters_from_get([]));
check($where === '' && $binds === [], 'no filters → no WHERE');

$f = log_filters_from_get(['view' => 'admin', 'action' => 'bulk_price_update', 'cat' => 'login']);
[$where, $binds] = log_admin_where($f);
check($f['cat'] === '' && $binds === ['action' => 'bulk_price_update'], 'admin view filters');
check(log_query(log_filters_from_get(['q' => 'x', 'page' => '2']), ['page' => null]) === '?q=x', 'query builder drops defaults');
check(log_humanize_action('bulk_price_update') === 'Bulk price update', 'humanize action');
check(log_action_tone('Member logged in.') === 'tone-blue', 'login tone');
check(log_action_tone('5.00 New Order #12.') === 'tone-violet', 'order tone');

if ($failures) {
    echo "{$failures} admin tools helper check(s) failed\n";
    exit(1);
}
echo "Admin tools helper checks passed\n";
