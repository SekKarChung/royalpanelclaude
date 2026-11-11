<?php
declare(strict_types=1);
if (getenv('RP_SENANGPAY_FIXTURE') === '1') {
    $events=[];
    register_shutdown_function(static function () use (&$events): void { echo json_encode($events); });
    class SenangpayFixtureStatement {
        public function execute(array $values): void {}
        public function fetch(int $mode): array { return ['payment_id'=>1,'payment_status'=>1,'payment_gateway_amount'=>'10.00','method_extras'=>json_encode(['secret_key'=>'fixture-secret','merchant_id'=>'fixture'])]; }
    }
    class SenangpayFixtureConnection { public function prepare(string $sql): SenangpayFixtureStatement { return new SenangpayFixtureStatement(); } }
    class Logger { public static function warn(...$args): void {} public static function error(...$args): void {} }
    function site_url(string $path): string { return '/' . $path; }
    function paymentFail($conn, int $id, string $reason, array $data): void { global $events; $events[]=['failed',$reason,$data]; }
    function paymentComplete(...$args): array { global $events; $events[]=['completed']; return []; }
    $status=(string)getenv('RP_SENANGPAY_STATUS'); $message='fixture'; $transaction='txn123'; $order='SP-test';
    $_GET=['status_id'=>$status,'order_id'=>$order,'transaction_id'=>$transaction,'msg'=>$message,'hash'=>md5('fixture-secret'.$status.$order.$transaction.$message)];
    if (getenv('RP_SENANGPAY_INVALID') === '1') $_GET['hash']=str_repeat('0',32);
    $conn=new SenangpayFixtureConnection(); $languageArray=['addfunds.title'=>'']; $settings=[];
    $root=dirname(__DIR__,2); $app=is_file($root.'/RoyalPanel_1462026/core/module/client/senangpay.php') ? $root.'/RoyalPanel_1462026' : $root;
    require $app.'/core/module/client/senangpay.php';
    exit;
}
$cases=[
    ['2','0',[]], ['9','0',[]],
    ['0','0', [['failed','gateway_failed',['gateway'=>'senangpay','status_id'=>'0']]]],
    ['1','0', [['completed']]], ['0','1',[]],
];
foreach ($cases as [$status,$invalid,$expected]) {
    putenv('RP_SENANGPAY_FIXTURE=1'); putenv('RP_SENANGPAY_STATUS='.$status); putenv('RP_SENANGPAY_INVALID='.$invalid);
    $proc=proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($proc)) throw new RuntimeException('Could not start callback fixture');
    fclose($pipes[0]); $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($proc)!==0 || json_decode($output,true)!==$expected) throw new RuntimeException('Unexpected callback outcome for status '.$status.': '.$error);
}
echo "PASS: SenangPay pending, failed, successful, unknown and invalid-signature returns\n";
