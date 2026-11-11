<?php
require __DIR__.'/bootstrap.php';
require __DIR__.'/../../core/lib/request_rate_limit.php';
require __DIR__.'/../../core/module/admin/migrations/20261109_shared_rate_limits_010.php';
$db=backend_test_connection();migration_20261109_shared_rate_limits_010($db);
$workers=[];
for($i=0;$i<20;$i++) {
    $proc=proc_open([PHP_BINARY,__DIR__.'/rate_limit_worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($proc)) throw new RuntimeException('Cannot start limiter worker');
    fclose($pipes[0]);$workers[]=[$proc,$pipes];
}
$accepted=0;
foreach($workers as [$proc,$pipes]) {
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($proc)!==0) throw new RuntimeException('Worker failed: '.$err);
    if($out==='allowed') $accepted++; elseif($out!=='denied') throw new RuntimeException('Invalid result');
}
if($accepted!==5) throw new RuntimeException('Concurrent budget violation: '.$accepted);
echo "PASS: shared limiter admits exactly five of twenty concurrent requests\n";
$db->exec('UPDATE request_buckets SET updated_at=updated_at-100000,expires_at=0');
if(!royalpanelDatabaseRateLimit('fixture','shared-host-budget',5,.0001,$db)) throw new RuntimeException('Budget did not refill');
echo "PASS: exhausted budget refills with database time\n";
