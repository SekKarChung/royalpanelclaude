<?php
require __DIR__.'/bootstrap.php';
$conn = backend_test_connection();
$settings = ['currency'=>'MYR', 'referral'=>1, 'ref_bonus'=>0];
$_SERVER['REQUEST_METHOD']='POST';
$_POST = json_decode((string)getenv('FIUU_TEST_NOTIFICATION'), true, 512, JSON_THROW_ON_ERROR);
register_shutdown_function(static function () { fwrite(STDERR, 'status=' . http_response_code()); });
require __DIR__.'/../../core/module/client/fiuu.php';
