<?php
declare(strict_types=1);

// Regression checks for core/lib/broadcast_helpers.php (validation, sanitising, state).
require __DIR__ . '/../../core/lib/broadcast_helpers.php';

$ok = true;
$t = function (bool $cond, string $msg) use (&$ok): void {
    if (!$cond) {
        $ok = false;
        echo "FAIL: $msg\n";
    }
};

// Sanitiser: strips scripts, handlers, unsafe links and embeds; keeps formatting.
$s = broadcast_sanitize_html('<p onclick="x()">Hi <b>there</b><script>alert(1)</script><img src=x onerror=1><a href="javascript:alert(1)">bad</a> <a href="https://x.com">ok</a><iframe src=y></iframe><font color=red>keep</font></p>');
$t(strpos($s, 'script') === false && strpos($s, 'onerror') === false && strpos($s, 'onclick') === false, 'sanitize strips scripts and handlers: ' . $s);
$t(strpos($s, 'javascript') === false && strpos($s, 'iframe') === false && strpos($s, '<img') === false, 'sanitize strips unsafe links and embeds: ' . $s);
$t(strpos($s, '<b>there</b>') !== false && strpos($s, 'href="https://x.com"') !== false && strpos($s, 'keep') !== false, 'sanitize keeps formatting: ' . $s);
$t(broadcast_sanitize_html('<p><br></p>') === '', 'empty editor value becomes empty string');
$t(broadcast_sanitize_html('Ünïcödé <b>ok</b>') === 'Ünïcödé <b>ok</b>', 'UTF-8 is preserved');

// Input validation.
$pages = ['home', 'services'];
$today = '2026-11-22';
$base = ['title' => 'T', 'description' => '<p>x</p>', 'expiry_date' => '2026-12-01', 'isAllPage' => '1', 'icon' => 'info', 'priority' => 'urgent', 'status' => '1', 'isAllUser' => '1', 'display_duration' => '10'];

[$d, $e] = broadcast_collect_input($base, $pages, $today);
$t($e === [], 'valid input has no errors: ' . implode(',', $e));
$t($d['priority'] === 'urgent' && $d['isAllUser'] === '1' && $d['display_duration'] === 10 && $d['allPages'] === '[]', 'valid input is normalised');

[$d, $e] = broadcast_collect_input(['priority' => 'evil', 'position' => 'x', 'expiry_date' => '2020-01-01', 'isAllUser' => '7', 'action_link' => 'javascript:alert(1)', 'start_date' => 'garbage'], $pages, $today);
$t(count($e) >= 5, 'invalid input reports errors: ' . implode(' | ', $e));
$t($d['priority'] === 'normal' && $d['position'] === 'center' && $d['isAllUser'] === '0' && $d['action_link'] === '', 'invalid enum values fall back to defaults');

[$d] = broadcast_collect_input($base + ['save_mode' => 'draft'], $pages, $today);
$t($d['status'] === '0', 'save as draft forces status 0');

[$d, $e] = broadcast_collect_input(array_merge($base, ['isAllPage' => '0', 'allPages' => ['services', 'evil', 'services']]), $pages, $today);
$t($e === [] && $d['allPages'] === '["services"]', 'unknown and duplicate pages are dropped: ' . $d['allPages']);

[, $e] = broadcast_collect_input(array_merge($base, ['isAllPage' => '0']), $pages, $today);
$t(count($e) === 1, 'specific-pages mode requires at least one page');

[, $e] = broadcast_collect_input(array_merge($base, ['start_date' => '2026-12-05T10:00']), $pages, $today);
$t(count($e) === 1, 'start after expiry is rejected');

[$d, $e] = broadcast_collect_input(array_merge($base, ['start_date' => '2026-11-25T10:00']), $pages, $today);
$t($e === [] && $d['start_date'] === '2026-11-25 10:00:00', 'datetime-local start is accepted');

// Effective state.
$now = strtotime('2026-11-22 12:00');
$t(broadcast_state(['status' => '1', 'expiry_date' => '2026-11-22'], $now) === 'live', 'live through the expiry day');
$t(broadcast_state(['status' => '1', 'expiry_date' => '2026-11-21'], $now) === 'expired', 'expired after the expiry day');
$t(broadcast_state(['status' => '1', 'expiry_date' => '2026-12-01', 'start_date' => '2026-11-23 00:00:00'], $now) === 'scheduled', 'future start is scheduled');
$t(broadcast_state(['status' => '2', 'expiry_date' => '2026-12-01'], $now) === 'draft', 'non-active status is a draft');

echo $ok ? "Broadcast helper checks passed\n" : "Broadcast helper checks FAILED\n";
exit($ok ? 0 : 1);
