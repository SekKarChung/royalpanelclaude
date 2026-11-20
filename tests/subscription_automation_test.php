<?php
/** Run: php tests/subscription_automation_test.php */
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/sa_test_' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
putenv('SA_STATE_DIR=' . $tmp);
require dirname(__DIR__) . '/core/lib/subscription_automation.php';

$pass = 0; $fail = 0;
function check(bool $c, string $m): void { global $pass, $fail; if ($c) { $pass++; echo "PASS  $m\n"; } else { $fail++; echo "FAIL  $m\n"; } }

// classification
check(sa_classify_error('TikTok CAPTCHA; save a signed-in session')['category'] === 'captcha', 'captcha detected');
check(sa_classify_error('vk bot challenge (/challenge.html)')['category'] === 'blocked', 'challenge detected');
check(sa_classify_error('HTTP 404 on https://www.instagram.com/x/')['scope'] === 'account', '404 is an account problem');
check(sa_classify_error("runner_exception: No module named 'playwright'")['category'] === 'environment', 'missing playwright detected');
check(sa_classify_error('weird')['category'] === 'unknown', 'unknown fallback');
check(sa_platform_for_package(12) === 'instagram' && sa_platform_for_package(19) === 'tiktok' && sa_platform_for_package(99) === '', 'package mapping');

// config validation
[$cfg, $err] = sa_sanitize_config(['mode' => 'adspower', 'proxy' => 'javascript:alert(1)', 'failure_threshold' => '999']);
check($err !== [] && $cfg['proxy'] === '', 'bad proxy rejected');
check($cfg['failure_threshold'] === 50 && $cfg['mode'] === 'adspower', 'threshold clamped');
[$cfg, $err] = sa_sanitize_config(['proxy' => 'http://u:p@10.0.0.1:8080', 'alert_email' => 'bad']);
check(count($err) === 1 && $cfg['proxy'] === 'http://u:p@10.0.0.1:8080', 'good proxy kept, bad email rejected');

// sessions
check(sa_store_session('tiktok', 'not json') !== null, 'garbage session rejected');
check(sa_store_session('tiktok', '{"cookies":[]}') !== null, 'empty cookie session rejected');
check(sa_store_session('nope', '{"cookies":[{"name":"a"}]}') !== null, 'unknown platform rejected');
check(sa_store_session('tiktok', json_encode(['cookies' => [['name' => 'a', 'value' => 'secret', 'expires' => time() + 86400]]])) === null, 'valid session stored');
$info = sa_session_info('tiktok');
check($info['exists'] && $info['cookies'] === 1 && !$info['expired'] && !isset($info['value']), 'session info hides values');
sa_delete_session('tiktok');
check(!sa_session_info('tiktok')['exists'], 'session deleted');

// failure tracking, alerts, auto-pause
$alerts = [];
$notify = function ($s, $b) use (&$alerts) { $alerts[] = $b; };
sa_record_result('tiktok', 1, false, 'TikTok CAPTCHA', $notify);
check(!sa_platform_paused('tiktok') && $alerts === [], 'one failure does not pause or alert');
sa_record_result('tiktok', 2, false, 'TikTok CAPTCHA', $notify);
check(sa_platform_paused('tiktok'), 'two blocking failures pause the platform');
sa_record_result('tiktok', 3, false, 'TikTok CAPTCHA', $notify);
check(count($alerts) === 1, 'alert sent at threshold');
sa_record_result('tiktok', 4, false, 'TikTok CAPTCHA', $notify);
check(count($alerts) === 1, 'cooldown suppresses repeat alert');
sa_record_result('tiktok', 5, true);
check(!sa_platform_paused('tiktok') && sa_read_state()['health']['tiktok']['consecutive_failures'] === 0, 'success clears pause and streak');
sa_record_result('instagram', 9, false, 'HTTP 404 on x');
check(sa_read_state()['health']['instagram']['consecutive_failures'] === 0, 'bad account does not count against the platform');
check(isset(sa_read_state()['subs']['9']), 'bad account tracked individually');
sa_record_result('instagram', 9, true);
check(!isset(sa_read_state()['subs']['9']), 'recovered account removed');
sa_update_state(function ($s) { $s['config'] = ['platforms_enabled' => ['vk' => false]]; return $s; });
check(sa_platform_paused('vk'), 'disabled platform is skipped');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
