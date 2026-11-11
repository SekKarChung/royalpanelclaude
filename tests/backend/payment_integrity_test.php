<?php
require __DIR__.'/payment_settle_test.php';
require_once __DIR__.'/../../core/lib/payment_reconcile.php';
$db->exec("INSERT INTO currency VALUES (2,'USD',0.2,2)");
$db->exec("INSERT INTO payments_bonus (bonus_method,bonus_from,bonus_amount,bonus_type) VALUES (44,0,10,2)");
$pending=paymentCreatePending($db,['client_id'=>2,'balance'=>20],['id'=>44],paymentCalculateAmounts('2',0),'USD','MYR',5,'snapshot-test');
$db->exec("UPDATE currency SET value=0.1, nouse=1 WHERE name='USD'");
$db->exec('UPDATE payments_bonus SET bonus_amount=30');
$before=balance($db,2);
$result=paymentComplete($db,$pending['payment_id'],'snapshot-txn',10,'MYR',[],['site_currency'=>1,'referral'=>1]);
expect(abs(balance($db,2)-$before-11)<0.000001,'immutable snapshot settles even when original currency is disabled');
$db->exec("UPDATE currency SET nouse=2 WHERE name='USD'");
expect(paymentBaseCurrency($db)==='MYR','standalone currency resolves from settings.site_currency');
$proc = proc_open([PHP_BINARY, __DIR__.'/fiuu_initiator_worker.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
fclose($pipes[0]); $html=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
if (proc_close($proc)!==0) throw new RuntimeException('Fiuu initiator fixture failed: '.$err);
expect(str_contains($html,'https://sandbox-payment.fiuu.com/RMS/pay/merchant123') && str_contains($html,'name="vcode"') && !str_contains($html,'ipay88'), 'Fiuu initiator renders the provider sandbox form');
$pendingFiuu = $db->query("SELECT payment_extra, payment_gateway_amount, payment_expected_minor FROM payments WHERE payment_method=46 AND payment_extra LIKE 'FIUU-%' ORDER BY payment_id DESC LIMIT 1")->fetch();
expect($pendingFiuu && (int)$pendingFiuu['payment_expected_minor']===1000 && (float)$pendingFiuu['payment_gateway_amount']===10.0, 'Fiuu initiator snapshots the submitted amount');

$db->exec("INSERT INTO payment_methods VALUES (26, 'Stripe', '{}')");
$stripeUgx = paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>26],paymentCalculateAmounts('1',0),'MYR','UGX',120,'stripe-ugx');
$q=$db->prepare('SELECT payment_expected_minor FROM payments WHERE payment_id=?'); $q->execute([$stripeUgx['payment_id']]);
expect((int)$q->fetchColumn() === 12000, 'Stripe UGX stores hundred-based provider units');
$result=paymentComplete($db,$stripeUgx['payment_id'],'stripe-ugx-txn',paymentStripeVerifiedAmount('UGX',12000),'UGX',[],$settings);
expect($result['completed'], 'Stripe UGX verified amount settles with the same unit contract');
$binding = paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('1',0),'MYR','MYR',1,'binding-test');
paymentBindGatewayObject($db, $binding['payment_id'], 'plink_test123');
$q=$db->prepare('SELECT payment_gateway_object_id FROM payments WHERE payment_id=?'); $q->execute([$binding['payment_id']]);
expect($q->fetchColumn()==='plink_test123', 'gateway object is bound to its pending payment');
try { paymentBindGatewayObject($db, $binding['payment_id'], 'plink_other'); throw new LogicException('Binding overwrite was accepted'); }
catch (RuntimeException $expected) { expect(true, 'gateway object binding cannot be overwritten'); }
try { paymentComplete($db, $binding['payment_id'], '', 1, 'MYR', [], $settings); throw new LogicException('Empty transaction was accepted'); }
catch (InvalidArgumentException $expected) { expect(true, 'empty gateway transaction ID rejected'); }
$expired = paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('3',0),'MYR','MYR',1,'expired-late-success');
$q=$db->prepare('UPDATE payments SET payment_status=4, payment_delivery=2 WHERE payment_id=?'); $q->execute([$expired['payment_id']]);
$beforeLate = balance($db, 2);
$late = paymentComplete($db,$expired['payment_id'],'late-txn',3,'MYR',[],$settings);
expect($late['completed'] && balance($db,2)>$beforeLate, 'verified success credits an expired but uncredited payment');
$afterLate = balance($db, 2);
$repeat = paymentComplete($db,$expired['payment_id'],'late-txn',3,'MYR',[],$settings);
expect($repeat['duplicate'] && balance($db,2)===$afterLate, 'late payment retry never credits twice');
$beforeExpiry = paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('2',0),'MYR','MYR',1,'success-before-expiry');
paymentComplete($db,$beforeExpiry['payment_id'],'before-expiry-txn',2,'MYR',[],$settings);
$expiry = $db->prepare('UPDATE payments SET payment_status=4,payment_delivery=2 WHERE payment_id=? AND payment_status=1 AND payment_delivery=1');
$expiry->execute([$beforeExpiry['payment_id']]);
expect($expiry->rowCount()===0, 'expiry cannot overwrite an already settled payment');
$reconcileId = newPayment($db,45,'CRLC-RECON','plink_RECON123');
$candidate = ['payment_id'=>$reconcileId, 'payment_method'=>45, 'payment_extra'=>'CRLC-RECON', 'payment_gateway_object_id'=>'plink_RECON123'];
$providerLink = ['id'=>'plink_RECON123', 'reference_id'=>'CRLC-RECON', 'status'=>'paid', 'currency'=>'MYR', 'amount_paid'=>1000,
    'payments'=>[['payment_id'=>'pay_RECON123', 'status'=>'captured', 'amount'=>1000]]];
$wrongReference=$providerLink; $wrongReference['reference_id']='OTHER';
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$wrongReference)==='error', 'Curlec reconciliation rejects a different reference');
$ambiguous=$providerLink; $ambiguous['payments'][]=$ambiguous['payments'][0];
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$ambiguous)==='review', 'Curlec reconciliation flags ambiguous captured payments for review');
$notPaid=$providerLink; $notPaid['status']='created';
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$notPaid)==='unpaid', 'Curlec reconciliation leaves an unpaid link uncredited');
$partial=$providerLink; $partial['status']='partially_paid';
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$partial)==='review', 'Curlec reconciliation flags partially paid links for review');
$shortPaid=$providerLink; $shortPaid['amount_paid']=500; $shortPaid['payments'][0]['amount']=500;
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$shortPaid)==='error', 'Curlec reconciliation rejects an underpayment');
$beforeRecon=balance($db,2);
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$providerLink)==='completed', 'Curlec reconciles a captured payment without browser return');
expect(abs(balance($db,2)-$beforeRecon-10)<0.0001, 'Curlec reconciliation credits exactly once');
expect(paymentReconcileCurlec($db,$candidate,$settings,static fn()=>$providerLink)==='completed' && abs(balance($db,2)-$beforeRecon-10)<0.0001, 'Curlec reconciliation retry is idempotent');
$pending=paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('10',0),'MYR','MYR',1,'atomic-referral');
$before=balance($db,2);
$db->exec('RENAME TABLE referral_awards TO synthetic_referral_hidden');
try {
    try { paymentComplete($db,$pending['payment_id'],'atomic-txn',10,'MYR',[],$settings); throw new LogicException('Expected failure'); }
    catch (PDOException $expected) { expect(abs(balance($db,2)-$before)<0.000001,'referral failure rolls back deposit'); }
} finally { $db->exec('RENAME TABLE synthetic_referral_hidden TO referral_awards'); }
$result=paymentComplete($db,$pending['payment_id'],'atomic-txn',10,'MYR',[],$settings);
expect($result['completed'],'retry after referral recovery completes');
$q=$db->prepare('SELECT COUNT(*) FROM referral_awards WHERE source_payment_id=?');$q->execute([$pending['payment_id']]);
expect((int)$q->fetchColumn()===1,'recovered settlement awards referral exactly once');

$pending=paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('10',0),'MYR','MYR',1,'concurrent-callbacks');
$q=$db->prepare('SELECT payment_credit_base+payment_bonus_base FROM payments WHERE payment_id=?');$q->execute([$pending['payment_id']]);$expectedCredit=(float)$q->fetchColumn();
$before=balance($db,2);putenv('PAYMENT_CONCURRENCY_ID='.$pending['payment_id']);$workers=[];
for($i=0;$i<20;$i++){
    $proc=proc_open([PHP_BINARY,__DIR__.'/payment_concurrency_worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($proc))throw new RuntimeException('Cannot start settlement worker');fclose($pipes[0]);$workers[]=[$proc,$pipes];
}
$completed=0;
foreach($workers as [$proc,$pipes]){
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($proc)!==0)throw new RuntimeException('Settlement worker failed: '.$err);
    if($out==='completed')$completed++;elseif($out!=='duplicate')throw new RuntimeException('Invalid settlement result');
}
expect($completed===1,'twenty concurrent callbacks settle exactly once');
expect(abs(balance($db,2)-$before-$expectedCredit)<0.000001,'concurrent callbacks credit the wallet exactly once');
$q=$db->prepare('SELECT COUNT(*) FROM referral_awards WHERE source_payment_id=?');$q->execute([$pending['payment_id']]);
expect((int)$q->fetchColumn()===1,'concurrent callbacks award referral exactly once');

// Two distinct pending rows must never credit the same provider transaction twice.
$firstReplay=paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('10',0),'MYR','MYR',1,'replay-first');
$secondReplay=paymentCreatePending($db,['client_id'=>2,'balance'=>balance($db,2)],['id'=>44],paymentCalculateAmounts('10',0),'MYR','MYR',1,'replay-second');
$result=paymentComplete($db,$firstReplay['payment_id'],'shared-replay-fixture',10,'MYR',[],$settings);
expect($result['completed'],'first payment with a transaction ID settles');
$balanceBeforeReplay=balance($db,2);
$reportsBefore=(int)$db->query('SELECT COUNT(*) FROM client_report')->fetchColumn();
try {
    paymentComplete($db,$secondReplay['payment_id'],'shared-replay-fixture',10,'MYR',[],$settings);
    throw new LogicException('Transaction replay settled a different payment');
} catch (PDOException $expected) {
    if ((string)$expected->getCode() !== '23000') throw $expected;
}
$q=$db->prepare('SELECT payment_status, payment_delivery, payment_gateway_txn_id FROM payments WHERE payment_id=?');
$q->execute([$secondReplay['payment_id']]); $replayed=$q->fetch(PDO::FETCH_ASSOC);
expect(abs(balance($db,2)-$balanceBeforeReplay)<0.000001 && (int)$replayed['payment_status']===1 && (int)$replayed['payment_delivery']===1 && $replayed['payment_gateway_txn_id']===null && (int)$db->query('SELECT COUNT(*) FROM client_report')->fetchColumn()===$reportsBefore,'replayed transaction rolls back wallet, payment and audit changes');
