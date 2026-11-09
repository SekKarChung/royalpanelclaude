<?php
require __DIR__ . '/bootstrap.php';
$conn = backend_test_connection();
define('PATH', realpath(__DIR__ . '/../..'));
$user = ['access'=>['payments'=>getenv('RECEIPT_ROLE') === 'yes']];
$settings = ['otp'=>2];
$_SESSION = ['neira_adminlogin'=>1,'otp_verified'=>getenv('RECEIPT_OTP') === 'yes'];
function route($index) { return $index === 2 ? 'receipt' : ($index === 3 ? getenv('RECEIPT_ID') : ''); }
function site_url($path = '') { return '/' . $path; }
register_shutdown_function(static function () { fwrite(STDERR, 'HTTP=' . (http_response_code() ?: 200)); });
require __DIR__ . '/../../core/module/admin/payments.php';
