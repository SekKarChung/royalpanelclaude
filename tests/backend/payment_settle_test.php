<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../core/lib/payment_gateway_verify.php';

$db = backend_test_connection();
foreach (['referral_awards', 'client_report', 'payments_bonus', 'payments', 'payment_methods', 'clients'] as $t) {
    $db->exec("DROP TABLE IF EXISTS $t");
}
$db->exec('CREATE TABLE clients (client_id INT AUTO_INCREMENT PRIMARY KEY, balance DECIMAL(20,8) NOT NULL DEFAULT 0, referral VARCHAR(32) NULL, referral_code VARCHAR(32) NULL, client_type INT NOT NULL DEFAULT 2) ENGINE=InnoDB');
$db->exec('CREATE TABLE payment_methods (id INT PRIMARY KEY, method_name VARCHAR(64) NOT NULL, method_extras TEXT NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE payments (payment_id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, client_balance DECIMAL(20,8) NOT NULL DEFAULT 0,
  payment_gateway_txn_id VARCHAR(255) NULL, payment_amount DECIMAL(20,8) NOT NULL DEFAULT 0, payment_requested_amount DECIMAL(20,8) NULL,
  payment_fee_amount DECIMAL(20,8) NULL, payment_charged_amount DECIMAL(20,8) NULL, payment_gateway_amount DECIMAL(20,8) NULL,
  payment_currency CHAR(3) NULL, payment_gateway_currency CHAR(3) NULL, payment_exchange_rate DECIMAL(20,8) NULL,
  payment_bonus_amount DECIMAL(20,8) NOT NULL DEFAULT 0, payment_privatecode VARCHAR(64) NULL, payment_method INT NOT NULL,
  payment_status INT NOT NULL DEFAULT 1, payment_delivery INT NOT NULL DEFAULT 1, payment_note TEXT NULL, payment_mode VARCHAR(16) NULL,
  payment_create_date DATETIME NULL, payment_update_date DATETIME NULL, payment_ip VARCHAR(64) NULL, payment_extra VARCHAR(255) NULL,
  payment_bank INT NOT NULL DEFAULT 0, payment_gateway_object_id VARCHAR(255) NULL,
  UNIQUE KEY uq_obj (payment_method, payment_gateway_object_id), UNIQUE KEY payment_gateway_txn_id (payment_gateway_txn_id)) ENGINE=InnoDB');
$db->exec('CREATE TABLE payments_bonus (id INT AUTO_INCREMENT PRIMARY KEY, bonus_method INT NOT NULL, bonus_from DECIMAL(20,8) NOT NULL, bonus_amount DECIMAL(20,8) NOT NULL, bonus_type INT NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE client_report (id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, action VARCHAR(255) NOT NULL, report_ip VARCHAR(64) NOT NULL, report_date DATETIME NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE referral_awards (source_payment_id INT NOT NULL PRIMARY KEY, referrer_id INT NOT NULL, referred_id INT NOT NULL, amount DECIMAL(20,8) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');

$db->exec("INSERT INTO clients (client_id, balance, referral_code) VALUES (1, 0, 'REFCODE1')");
$db->exec("INSERT INTO clients (client_id, balance, referral) VALUES (2, 0, 'REFCODE1')");
$db->exec("INSERT INTO payment_methods VALUES (44, 'Billplz', '{\"api_key\":\"k\",\"collection_id\":\"c1\"}')");
$db->exec("INSERT INTO payment_methods VALUES (40, 'ToyyibPay', '{\"secret_key\":\"s\",\"sandbox_mode\":1}')");
$db->exec("CREATE TABLE IF NOT EXISTS currency (id INT PRIMARY KEY, name CHAR(3), value DECIMAL(20,8), nouse INT)");
$db->exec("REPLACE INTO currency VALUES (1,'MYR',1,2)");
$db->exec("CREATE TABLE IF NOT EXISTS settings (id INT PRIMARY KEY, site_currency INT)");
$db->exec("REPLACE INTO settings VALUES (1,1)");
require __DIR__ . '/../../core/module/admin/migrations/20261109_gateway_binding_003.php';
migration_20261109_gateway_binding_003($db);
$settings = ['currency'  => 'MYR', 'referral' => 2, 'ref_bonus' => 10];

function newPayment(PDO $db, int $method, string $extra, string $object): int
{
    $q = $db->prepare("INSERT INTO payments SET client_id=2, payment_amount=10, payment_requested_amount=10, payment_fee_amount=0,
        payment_charged_amount=10, payment_gateway_amount=10, payment_currency='MYR', payment_gateway_currency='MYR',
        payment_exchange_rate=1, payment_method=:m, payment_status=1, payment_delivery=1, payment_extra=:e, payment_gateway_object_id=:o");
    $q->execute(['m' => $method, 'e' => $extra, 'o' => $object]);
    return (int) $db->lastInsertId();
}
function balance(PDO $db, int $id): float
{
    $q = $db->prepare('SELECT balance FROM clients WHERE client_id=:id');
    $q->execute(['id' => $id]);
    return (float) $q->fetchColumn();
}
function expect($cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    echo "PASS: $label\n";
}

$paidBill = static fn($key, $id) => ['id' => 'bill1', 'collection_id' => 'c1', 'reference_1' => 'BP-abc', 'paid' => true, 'state' => 'paid', 'paid_amount' => 1000, 'paid_at' => 'now'];
$p1 = newPayment($db, 44, 'BP-abc', 'bill1');
expect(paymentSettleBillplz($db, 'bill1', $settings, $paidBill) === 'completed', 'billplz paid bill completes');
expect(abs(balance($db, 2) - 10.0) < 0.0001, 'payer credited 10.00');
expect(abs(balance($db, 1) - 1.0) < 0.0001, 'referrer credited 10 percent');
expect(paymentSettleBillplz($db, 'bill1', $settings, $paidBill) === 'duplicate', 'second settlement is a duplicate');
expect(abs(balance($db, 2) - 10.0) < 0.0001 && abs(balance($db, 1) - 1.0) < 0.0001, 'balances unchanged by duplicate');
expect((int) $db->query('SELECT COUNT(*) FROM referral_awards')->fetchColumn() === 1, 'one referral award row');

newPayment($db, 44, 'BP-def', 'bill2');
$wrongCollection = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'OTHER', 'reference_1' => 'BP-def', 'paid' => true, 'state' => 'paid', 'paid_amount' => 1000];
expect(paymentSettleBillplz($db, 'bill2', $settings, $wrongCollection) === 'error', 'wrong collection is rejected');
$unpaid = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'c1', 'reference_1' => 'BP-def', 'paid' => false, 'state' => 'due', 'paid_amount' => 0];
expect(paymentSettleBillplz($db, 'bill2', $settings, $unpaid) === 'unpaid', 'unpaid bill stays pending');
$wrongAmount = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'c1', 'reference_1' => 'BP-def', 'paid' => true, 'state' => 'paid', 'paid_amount' => 500];
expect(paymentSettleBillplz($db, 'bill2', $settings, $wrongAmount) === 'error', 'underpaid bill is rejected');
expect(abs(balance($db, 2) - 10.0) < 0.0001, 'payer balance unchanged after rejections');
expect(paymentSettleBillplz($db, 'nope1234', $settings, $paidBill) === 'unknown_bill', 'unknown bill id');

newPayment($db, 40, 'TYP-1', 'CODE1');
$toyyibPaid = static fn($s, $c, $sb) => [['billCode' => 'CODE1', 'billpaymentStatus' => '1', 'billExternalReferenceNo' => 'TYP-1', 'billpaymentAmount' => '10.00', 'billpaymentInvoiceNo' => 'INV1']];
expect(paymentSettleToyyib($db, 'TYP-1', 'CODE1', $settings, $toyyibPaid) === 'completed', 'toyyib paid bill completes');
expect(paymentSettleToyyib($db, 'TYP-1', 'CODE1', $settings, $toyyibPaid) === 'duplicate', 'toyyib second settlement is a duplicate');
newPayment($db, 40, 'TYP-2', 'CODE2');
expect(paymentSettleToyyib($db, 'TYP-2', 'CODE9', $settings, $toyyibPaid) === 'error', 'toyyib bill code bound to another bill is rejected');
$toyyibOther = static fn($s, $c, $sb) => [['billCode' => 'CODE2', 'billpaymentStatus' => '1', 'billExternalReferenceNo' => 'TYP-OTHER', 'billpaymentAmount' => '10.00', 'billpaymentInvoiceNo' => 'INV2']];
expect(paymentSettleToyyib($db, 'TYP-2', 'CODE2', $settings, $toyyibOther) === 'unpaid', 'toyyib row for a different order reference is ignored');
echo "payment_settle_test: all checks passed\n";

// Curlec: the signature, bound link, and provider's captured amount must agree.
$db->exec("INSERT INTO payment_methods VALUES (45, 'Curlec', '{\"api_key\":\"testkey\",\"secret\":\"testsecret\"}')");
$curlecId = newPayment($db, 45, 'CRLC-ONE', 'plink_ABC123');
$curlec = [
    'razorpay_payment_id'=>'pay_ABC123', 'razorpay_payment_link_reference_id'=>'CRLC-ONE',
    'razorpay_payment_link_id'=>'plink_ABC123', 'razorpay_payment_link_status'=>'paid',
];
$signCurlec = static function (array $fields): array {
    $fields['razorpay_signature'] = hash_hmac('sha256', $fields['razorpay_payment_link_id'].'|'.$fields['razorpay_payment_link_reference_id'].'|'.$fields['razorpay_payment_link_status'].'|'.$fields['razorpay_payment_id'], 'testsecret');
    return $fields;
};
$curlec = $signCurlec($curlec);
$fetchCaptured = static fn($key,$secret,$id) => ['id'=>$id, 'status'=>'captured', 'amount'=>1000, 'currency'=>'MYR'];
$badSig = $curlec; $badSig['razorpay_signature'] = str_repeat('0',64);
expect(paymentSettleCurlec($db, $badSig, $settings, $fetchCaptured) === 'invalid', 'Curlec rejects invalid signatures');
$wrongLink = $curlec; $wrongLink['razorpay_payment_link_id'] = 'plink_WRONG'; $wrongLink = $signCurlec($wrongLink);
expect(paymentSettleCurlec($db, $wrongLink, $settings, $fetchCaptured) === 'unbound', 'Curlec rejects a signed but unbound link');
expect(paymentSettleCurlec($db, $curlec, $settings, static fn() => ['id'=>'pay_OTHER','status'=>'captured','amount'=>1000,'currency'=>'MYR']) === 'unpaid', 'Curlec rejects a different provider payment');
expect(paymentSettleCurlec($db, $curlec, $settings, static fn($k,$s,$id) => ['id'=>$id,'status'=>'captured','amount'=>500,'currency'=>'MYR']) === 'error', 'Curlec rejects an underpayment');
expect(paymentSettleCurlec($db, $curlec, $settings, static fn() => null) === 'error', 'Curlec does not settle on provider failure');
$beforeCurlec = balance($db, 2);
expect(paymentSettleCurlec($db, $curlec, $settings, $fetchCaptured) === 'completed', 'Curlec settles a verified captured payment');
expect(abs(balance($db, 2) - $beforeCurlec - 10) < 0.0001, 'Curlec credits the verified amount once');
expect(paymentSettleCurlec($db, $curlec, $settings, $fetchCaptured) === 'duplicate', 'Curlec retry does not credit twice');

// Fiuu notification contract based on the provider SDK; route remains disabled.
expect(fiuuRequestVcode('10.00', 'merchant123', 'FIUU-ONE', 'verify789') === 'e567db9f0b0673d9a70213162ef451c5', 'Fiuu request signature matches the provider field order');
$customer = ['name'=>'Test User','email'=>'payer@example.invalid','phone'=>'0123456789'];
$request = fiuuHostedPaymentRequest('merchant123','verify789','FIUU-ONE','10.00',$customer,true);
expect($request['url'] === 'https://sandbox-payment.fiuu.com/RMS/pay/merchant123' && $request['fields']['vcode'] === 'e567db9f0b0673d9a70213162ef451c5', 'Fiuu hosted request uses the sandbox endpoint and signed amount');
$request = fiuuHostedPaymentRequest('merchant123','verify789','FIUU-ONE','10.00',$customer,false);
expect($request['url'] === 'https://pay.fiuu.com/RMS/pay/merchant123' && $request['fields']['currency'] === 'MYR', 'Fiuu hosted request uses the production endpoint and currency');
try { fiuuHostedPaymentRequest('../attacker','verify789','FIUU-ONE','10.00',$customer,false); throw new LogicException('Invalid merchant accepted'); }
catch (InvalidArgumentException $expected) { expect(true, 'Fiuu rejects merchant IDs that could alter the endpoint'); }
$db->exec("INSERT INTO payment_methods VALUES (46, 'Fiuu', '{\"merchant_id\":\"merchant123\",\"secret_key\":\"secret456\"}')");
newPayment($db, 46, 'FIUU-ONE', 'fiuu-object');
$fiuu = ['tranID'=>'TXN123','orderid'=>'FIUU-ONE','status'=>'00','domain'=>'merchant123','amount'=>'10.00','currency'=>'MYR','paydate'=>'2026-11-10 12:00:00','appcode'=>'OK'];
$key = md5($fiuu['tranID'].$fiuu['orderid'].$fiuu['status'].$fiuu['domain'].$fiuu['amount'].$fiuu['currency']);
$fiuu['skey'] = md5($fiuu['paydate'].$fiuu['domain'].$key.$fiuu['appcode'].'secret456');
$signFiuu = static function (array $fields): array {
    $key = md5($fields['tranID'].$fields['orderid'].$fields['status'].$fields['domain'].$fields['amount'].$fields['currency']);
    $fields['skey'] = md5($fields['paydate'].$fields['domain'].$key.$fields['appcode'].'secret456');
    return $fields;
};
$tampered = $fiuu; $tampered['amount'] = '1.00';
expect(paymentSettleFiuu($db,$tampered,$settings) === 'invalid', 'Fiuu rejects amount tampering');
$tampered = $fiuu; $tampered['tranID'] = 'OTHER';
expect(paymentSettleFiuu($db,$tampered,$settings) === 'invalid', 'Fiuu rejects transaction tampering');
$wrongMerchant = $fiuu; $wrongMerchant['domain'] = 'othermerchant';
expect(paymentSettleFiuu($db,$signFiuu($wrongMerchant),$settings) === 'invalid', 'Fiuu rejects a signed notification for a different merchant');
$underpaid = $fiuu; $underpaid['amount'] = '1.00';
expect(paymentSettleFiuu($db,$signFiuu($underpaid),$settings) === 'error', 'Fiuu rejects a validly signed underpayment');
$failed = $fiuu; $failed['status'] = '11';
expect(paymentSettleFiuu($db,$signFiuu($failed),$settings) === 'unpaid', 'Fiuu does not settle an unsuccessful notification');
expect(paymentSettleFiuu($db,$fiuu,$settings,true) === 'invalid', 'Fiuu sandbox notifications cannot settle a production-configured merchant');
$beforeFiuu = balance($db, 2);
expect(paymentSettleFiuu($db,$fiuu,$settings) === 'completed', 'Fiuu signed notification settles in isolated fixture');
expect(abs(balance($db, 2) - $beforeFiuu - 10) < 0.0001, 'Fiuu credits expected amount once');
expect(paymentSettleFiuu($db,$fiuu,$settings) === 'duplicate', 'Fiuu notification retry is idempotent');
$callback = $fiuu; $callback['nbcb'] = '1';
expect(fiuuNotificationResponse('completed',$callback) === ['status'=>200,'body'=>'CBTOKEN:MPSTATOK'], 'Fiuu callback returns the required plain token');
expect(fiuuNotificationResponse('invalid',$callback)['status'] === 403, 'Fiuu never acknowledges an invalid signature');
$notification = $fiuu; $notification['nbcb'] = '2'; $notification['treq'] = 'attacker'; $sent = null;
$response = fiuuNotificationResponse('duplicate', $notification, static function ($payload) use (&$sent) { $sent=$payload; return true; });
expect($response['status'] === 200 && $sent['treq'] === '1' && $sent['skey'] === $fiuu['skey'], 'Fiuu IPN sends authenticated fields with the required acknowledgement flag');
expect(fiuuNotificationResponse('completed',$notification,static fn()=>false)['status'] === 503, 'Fiuu requests a retry when provider acknowledgement fails');

// Exercise the actual gated callback route in a separate process without network I/O.
$db->exec("UPDATE payment_methods SET method_extras='{\"merchant_id\":\"merchant123\",\"secret_key\":\"secret456\",\"sandbox_mode\":1}' WHERE id=46");
newPayment($db, 46, 'FIUU-ROUTE', 'fiuu-route-object');
$routeInput=$fiuu; $routeInput['orderid']='FIUU-ROUTE'; $routeInput['tranID']='TXNROUTE'; $routeInput['nbcb']='1'; $routeInput=$signFiuu($routeInput);
putenv('FIUU_NOTIFICATION_MODE=sandbox'); putenv('FIUU_TEST_NOTIFICATION='.json_encode($routeInput));
$proc=proc_open([PHP_BINARY,__DIR__.'/fiuu_notification_worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
fclose($pipes[0]); $body=stream_get_contents($pipes[1]); $statusText=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($proc);
expect($code===0 && $body==='CBTOKEN:MPSTATOK' && $statusText==='status=200', 'Fiuu sandbox callback route verifies, credits, and returns callback acknowledgement');
$db->exec("UPDATE payment_methods SET method_extras='{\"merchant_id\":\"merchant123\",\"secret_key\":\"secret456\"}' WHERE id=46");
putenv('FIUU_NOTIFICATION_MODE'); putenv('FIUU_TEST_NOTIFICATION');
