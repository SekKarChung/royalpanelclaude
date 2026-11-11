<?php
require __DIR__.'/bootstrap.php';require __DIR__.'/../../core/lib/payment_flow.php';
$db=backend_test_connection();
$result=paymentComplete($db,(int)getenv('PAYMENT_CONCURRENCY_ID'),'concurrent-fixture-txn',10,'MYR',[],['site_currency'=>1,'referral'=>2,'ref_bonus'=>10]);
echo $result['completed']?'completed':'duplicate';
