<?php
require __DIR__ . '/bootstrap.php';
$conn = backend_test_connection();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['neira_userlogin' => 1];
$_POST = [];
if (getenv('FIXTURE_CSRF') === 'valid') { $_SESSION['csrf_token'] = 'fixture-token'; $_POST['csrf_token'] = 'fixture-token'; }
$user = ['client_id' => 1, 'client_type' => 2];
$settings = []; $currency = ['value' => 1];
function route($part) { return $part === 1 ? 'cancel' : ($part === 2 ? getenv('FIXTURE_SCHEDULE_ID') : ''); }
function rateFormat($value) { return (string)$value; }
require __DIR__ . '/../../core/module/client/scheduled-orders.php';
