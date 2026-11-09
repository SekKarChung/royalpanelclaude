<?php
require __DIR__ . '/bootstrap.php';
$conn = backend_test_connection();
$languageArray = ['resetpassword.title'=>'Reset', 'error.account.password.length'=>'length', 'error.account.passwords.notmach'=>'mismatch', 'error.account.password.success'=>'success', 'error.account.password.fail'=>'failed'];
$settings = ['resetpass_page'=>2, 'resetpass_sms'=>1, 'resetpass_email'=>1];
$_SESSION = ['csrf_token'=>'synthetic-csrf'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['csrf_token'=>'synthetic-csrf','password'=>'New-fixture-password-1','confirm_password'=>'New-fixture-password-1'];
$user = false; $title = ''; $success = 0; $error = 0;
function route($index) { return $index === 1 ? getenv('SYNTHETIC_RESET_TOKEN') : null; }
function site_url($route = '') { return '/' . $route; }
function GetIP() { return '127.0.0.1'; }
require __DIR__ . '/../../core/module/client/resetpassword.php';
echo !empty($success) ? 'success' : 'failure';
