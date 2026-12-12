<?php
require __DIR__.'/bootstrap.php';
require __DIR__.'/../../core/lib/install.php';
$db=backend_test_connection();
$db->exec(file_get_contents(__DIR__.'/../../db/schema.sql'));
$runner=__DIR__.'/../../core/module/admin/migrations/run_migration_cli.php';
passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($runner).' --apply',$code);
if ($code) throw new RuntimeException('Fixture migrations failed');
require_once __DIR__.'/../../core/module/admin/migrations/20261117_import_jobs.php';
if (!importJobsReady($db)) throw new RuntimeException('Import job schema missing');
$db->exec("INSERT INTO import_jobs (provider_id, status) VALUES (1, 'running')");
migration_20261117_import_jobs($db);
if ((int)$db->query('SELECT COUNT(*) FROM import_jobs')->fetchColumn() !== 1) throw new RuntimeException('Import job migration changed existing data');
$db->exec('ALTER TABLE import_jobs DROP COLUMN last_processed_index');
if (importJobsReady($db)) throw new RuntimeException('Incomplete import job schema accepted');
try { migration_20261117_import_jobs($db); throw new LogicException('Incomplete table accepted'); } catch (RuntimeException $expected) {}
$db->exec('ALTER TABLE import_jobs ADD COLUMN last_processed_index INT NOT NULL DEFAULT 0');
if (!importJobsReady($db)) throw new RuntimeException('Restored import job schema rejected');

$schemaCheck = realpath(__DIR__ . '/../../tools/schema_check.php');
function schemaCheckStatus(string $script, bool $expectedFailure = false): int {
    $proc = proc_open([PHP_BINARY, $script], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($proc);
    if ($code !== 0 && !$expectedFailure) echo $out, $err;
    return $code;
}
if (schemaCheckStatus($schemaCheck) !== 0) throw new RuntimeException('Fresh schema check failed');
$health = realpath(__DIR__ . '/../../docker/health.php');
if (schemaCheckStatus($health) !== 0) throw new RuntimeException('Container health rejected a working database');
$healthDbName = getenv('DB_NAME'); putenv('DB_NAME=royalpanel_missing_health_fixture');
try { if (schemaCheckStatus($health, true) === 0) throw new RuntimeException('Container health accepted an unavailable database'); }
finally { putenv('DB_NAME='.$healthDbName); }

$db->exec('ALTER TABLE theme_layout_versions DROP INDEX idx_theme_page_version, ADD INDEX idx_theme_page_version (theme_name,page_slug,version)');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted non-unique builder history');
$db->exec('ALTER TABLE theme_layout_versions DROP INDEX idx_theme_page_version, ADD UNIQUE INDEX idx_theme_page_version (theme_name,page_slug,version)');
$db->exec('ALTER TABLE client_report ENGINE=MyISAM');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted non-transactional audit table');
$db->exec('ALTER TABLE client_report ENGINE=InnoDB');
$db->exec('ALTER TABLE payments DROP INDEX payment_gateway_txn_id, ADD INDEX payment_gateway_txn_id (payment_gateway_txn_id)');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted non-unique gateway transaction ID');
$db->exec('ALTER TABLE payments DROP INDEX payment_gateway_txn_id, ADD UNIQUE INDEX payment_gateway_txn_id (payment_gateway_txn_id)');
$db->exec('ALTER TABLE child_panels DROP INDEX uq_child_panels_domain_claim, ADD INDEX uq_child_panels_domain_claim (panel_domain_claim)');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted non-unique child-panel domain claim');
$db->exec('ALTER TABLE child_panels DROP INDEX uq_child_panels_domain_claim, ADD UNIQUE INDEX uq_child_panels_domain_claim (panel_domain_claim)');
$db->exec('ALTER TABLE payments MODIFY payment_amount DOUBLE NOT NULL');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted floating-point payment amount');
$db->exec('ALTER TABLE payments MODIFY payment_amount DECIMAL(15,2) NOT NULL');
$db->exec('ALTER TABLE payments MODIFY payment_expected_minor BIGINT NULL');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted signed expected minor amount');
$db->exec('ALTER TABLE payments MODIFY payment_expected_minor BIGINT UNSIGNED NULL');
$db->exec('ALTER TABLE blogs DROP COLUMN faqs');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check missed a baseline column');
$db->exec('ALTER TABLE blogs ADD COLUMN faqs LONGTEXT NULL');
$db->exec('ALTER TABLE orders DROP INDEX uq_orders_client_request_key, ADD INDEX uq_orders_client_request_key (client_id, order_request_key)');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted non-unique idempotency index');
$db->exec('ALTER TABLE orders DROP INDEX uq_orders_client_request_key, ADD UNIQUE INDEX uq_orders_client_request_key (client_id, order_request_key)');
if (schemaCheckStatus($schemaCheck) !== 0) throw new RuntimeException('Restored schema check failed');
$db->exec('ALTER TABLE scheduled_orders DROP INDEX uq_scheduled_orders_client_request, ADD INDEX uq_scheduled_orders_client_request (client_id, request_key)');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted non-unique scheduled request key');
$db->exec('ALTER TABLE scheduled_orders DROP INDEX uq_scheduled_orders_client_request, ADD UNIQUE INDEX uq_scheduled_orders_client_request (client_id, request_key)');
$db->exec('ALTER TABLE scheduled_orders MODIFY expected_charge DOUBLE NOT NULL DEFAULT 0');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted floating-point scheduled charge');
$db->exec('ALTER TABLE scheduled_orders MODIFY expected_charge DECIMAL(18,8) NOT NULL DEFAULT 0');
$db->exec('ALTER TABLE scheduled_orders MODIFY request_key CHAR(64) NULL');
if (schemaCheckStatus($schemaCheck, true) === 0) throw new RuntimeException('Schema check accepted nullable scheduled request key');
$db->exec('ALTER TABLE scheduled_orders MODIFY request_key CHAR(64) NOT NULL');
if (schemaCheckStatus($schemaCheck) !== 0) throw new RuntimeException('Restored scheduled order schema check failed');
$historyAudit=realpath(__DIR__.'/../../tools/builder_history_audit.php');
$runHistoryAudit=static function() use ($historyAudit): int {
    $proc=proc_open([PHP_BINARY,$historyAudit,'--check'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start history audit'); fclose($pipes[0]);
    stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); return proc_close($proc);
};
if ($runHistoryAudit()!==0) throw new RuntimeException('Empty builder history failed audit');
$db->exec("INSERT INTO theme_layouts (theme_name,page_slug,schema_version,layout_mode,layout_json,layout_css,checksum,status,version) VALUES ('fixture','dashboard',7,'mode','{}','',REPEAT('a',64),'published',1)");
if ($runHistoryAudit()!==1) throw new RuntimeException('Missing builder history was not detected');
$db->exec("INSERT INTO theme_layout_versions (theme_name,page_slug,version,schema_version,layout_mode,layout_json,layout_css,checksum,published_at) VALUES ('fixture','dashboard',1,7,'mode','{}','',REPEAT('a',64),NOW())");
if ($runHistoryAudit()!==0) throw new RuntimeException('Matching builder history rejected');
$db->exec("UPDATE theme_layout_versions SET layout_json='{\"changed\":true}' WHERE theme_name='fixture'");
if ($runHistoryAudit()!==1) throw new RuntimeException('Builder history content mismatch was not detected');
if ($db->query("SELECT layout_json FROM theme_layout_versions WHERE theme_name='fixture'")->fetchColumn()!==json_encode(['changed'=>true])) throw new RuntimeException('History audit modified data');
$db->exec("UPDATE theme_layout_versions SET layout_json='{}' WHERE theme_name='fixture'");
$db->exec("INSERT INTO theme_layout_versions (theme_name,page_slug,version,schema_version,layout_mode,layout_json,layout_css,checksum,published_at) VALUES ('fixture','dashboard',2,7,'mode','{}','',REPEAT('a',64),NOW())");
if ($runHistoryAudit()!==1) throw new RuntimeException('Later builder history was not detected');
$db->exec("DELETE FROM theme_layout_versions WHERE theme_name='fixture' AND version=2");
$db->exec("INSERT INTO theme_builder_theme_settings (theme_name,status,version,color_vars_json,checksum,updated_at) VALUES ('fixture','published',1,'{}',REPEAT('b',64),NOW())");
if ($runHistoryAudit()!==1) throw new RuntimeException('Missing settings history was not detected');
$db->exec("INSERT INTO theme_builder_theme_setting_versions (theme_name,version,color_vars_json,checksum,published_at) VALUES ('fixture',1,'{}',REPEAT('b',64),NOW())");
if ($runHistoryAudit()!==0) throw new RuntimeException('Matching settings history rejected');
$db->exec("UPDATE theme_builder_theme_setting_versions SET checksum=REPEAT('c',64) WHERE theme_name='fixture'");
if ($runHistoryAudit()!==1) throw new RuntimeException('Settings history mismatch was not detected');
$db->exec("DELETE FROM theme_builder_theme_setting_versions WHERE theme_name='fixture'");
$db->exec("DELETE FROM theme_builder_theme_settings WHERE theme_name='fixture'");
$db->exec("DELETE FROM theme_layout_versions WHERE theme_name='fixture'");
$db->exec("DELETE FROM theme_layouts WHERE theme_name='fixture'");
installationBootstrap($db,'admin@example.invalid','fixture-admin','Synthetic-password-2026','MYR');
try { installationBootstrap($db,'admin@example.invalid','fixture-admin','Synthetic-password-2026','MYR'); throw new LogicException('Installer must refuse existing data'); } catch (RuntimeException $expected) {}
function fixtureRow(PDO $db,string $table,array $values): int {
    foreach ($db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $field=$c['Field']; $type=$c['Type'];
        if (array_key_exists($field,$values)||str_contains($c['Extra'],'auto_increment')||$c['Null']==='YES'||$c['Default']!==null) continue;
        if (str_starts_with($type,'enum(')) { preg_match("/enum\('([^']*)'/",$type,$m);$values[$field]=$m[1]; }
        elseif(preg_match('/date|time/',$type)) $values[$field]=date('Y-m-d H:i:s');
        elseif(preg_match('/int|double|float|decimal/',$type)) $values[$field]=0;
        else $values[$field]='';
    }
    $keys=array_keys($values);$q=$db->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$keys).'`) VALUES ('.implode(',',array_fill(0,count($keys),'?')).')');$q->execute(array_values($values));return (int)$db->lastInsertId();
}
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error); if (!$socket) throw new RuntimeException($error);
$address=stream_socket_get_name($socket,false);fclose($socket);
$counter=tempnam(sys_get_temp_dir(),'rp_mock_');putenv('PROVIDER_TEST_COUNTER='.$counter);
putenv('APP_ENV=production');
putenv('APP_TIMEZONE=UTC');
putenv('CRON_SECRET_KEY=synthetic-cron-test-secret');
$log=tempnam(sys_get_temp_dir(),'rp_mock_log_');
$server=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/provider_response_fixture.php'],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes);
if (!is_resource($server)) throw new RuntimeException('Cannot start provider fixture');fclose($pipes[0]);
try {
    $ready=false;
    for($i=0;$i<100;$i++) { $s=@stream_socket_client('tcp://'.$address,$errno,$error,.1); if($s){fclose($s);$ready=true;break;} usleep(20000); }
    if(!$ready) throw new RuntimeException('Provider fixture did not start');
    $category=fixtureRow($db,'categories',['category_name'=>'Fixture']);
    $provider=fixtureRow($db,'service_api',['api_name'=>'Fixture','api_type'=>1,'api_key'=>'synthetic','api_url'=>'http://'.$address]);
    $service=fixtureRow($db,'services',['category_id'=>$category,'service_api'=>$provider,'api_service'=>100,'api_detail'=>'{"currency":"MYR"}','service_package'=>'1','service_name'=>'Fixture']);
    $order=fixtureRow($db,'orders',['client_id'=>1,'service_id'=>$service,'order_quantity'=>100,'order_charge'=>1,'order_url'=>'https://example.invalid/fixture','order_detail'=>'cronpending','order_error'=>'-','order_extras'=>'{}']);
    for($i=0;$i<3;$i++) {
        $job=realpath(__DIR__.'/provider_cron_manager_worker.php');
        $proc=proc_open([PHP_BINARY,$job],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
        fclose($pipes[0]);if(proc_close($proc)!==0) throw new RuntimeException('Provider cron failed: '.file_get_contents($log));
    }
    $calls=file($counter,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
    if(count($calls)!==1 || $db->query('SELECT order_detail FROM orders LIMIT 1')->fetchColumn()!=='submission_uncertain') throw new RuntimeException('Unknown provider response was resubmitted');
    echo "PASS: fresh installation and unknown provider outcome (one submission across three cron runs)\n";
    $backfill=realpath(__DIR__.'/../../tools/backfill_active_order_links.php');
    $runBackfill=static function(string $mode) use ($backfill,$log): int {
        $proc=proc_open([PHP_BINARY,$backfill,$mode],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
        if (!is_resource($proc)) throw new RuntimeException('Cannot start order link backfill'); fclose($pipes[0]); return proc_close($proc);
    };
    $legacy=fixtureRow($db,'orders',['client_id'=>1,'service_id'=>$service,'order_url'=>'https://www.Example.invalid/Path/?query=one','order_url_norm'=>null,'order_status'=>'pending','order_error'=>'-','order_extras'=>'{}']);
    $invalidLink=fixtureRow($db,'orders',['client_id'=>1,'service_id'=>$service,'order_url'=>'http://','order_url_norm'=>null,'order_status'=>'pending','order_error'=>'-','order_extras'=>'{}']);
    if (schemaCheckStatus($schemaCheck,true)===0 || $runBackfill('--check')!==1) throw new RuntimeException('Missing active normalized links were not detected');
    if ($runBackfill('--apply')!==1) throw new RuntimeException('Invalid normalized link was accepted');
    $row=$db->query('SELECT order_url_norm FROM orders WHERE order_id='.(int)$legacy)->fetchColumn();
    // Owner decision (NEWORDER_AUDIT N-02): duplicate keys are the exact link, minus spaces and trailing slashes.
    if ($row!=='https://www.Example.invalid/Path/?query=one') throw new RuntimeException('Legacy order link did not use the exact-link normalizer');
    if ($db->query('SELECT order_url_norm FROM orders WHERE order_id='.(int)$invalidLink)->fetchColumn()!==null) throw new RuntimeException('Invalid order link was changed');
    $db->exec('UPDATE orders SET order_status=\'canceled\' WHERE order_id='.(int)$invalidLink);
    if ($runBackfill('--check')!==0 || schemaCheckStatus($schemaCheck)!==0) throw new RuntimeException('Order link backfill did not clear schema gate');
    echo "PASS: active order link backfill preserves invalid rows and uses canonical normalization\n";
    $db->exec("INSERT INTO modules (id,name,description,ajax_name,status,mod_sec) VALUES (13,'Scheduled Orders','fixture','',2,1) ON DUPLICATE KEY UPDATE status=2");
    $db->exec('UPDATE clients SET balance=10, spent=2 WHERE client_id=1');
    $scheduledPayload=json_encode(['deny_duplicates'=>true,'is_subscription'=>false,'quantity'=>100,'price'=>1,'link'=>'https://example.invalid/scheduled','order_extras'=>'{}']);
    $good=fixtureRow($db,'scheduled_orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>'https://example.invalid/scheduled','scheduled_for'=>'2000-01-01 00:00:00','expected_charge'=>1,'request_key'=>str_repeat('a',64),'payload'=>$scheduledPayload,'status'=>'scheduled','created_at'=>'2000-01-01 00:00:00']);
    $duplicateUrl='https://example.invalid/already-active';
    fixtureRow($db,'orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>$duplicateUrl,'order_url'=>$duplicateUrl,'order_status'=>'pending','order_charge'=>1,'order_error'=>'-','order_extras'=>'{}']);
    $bad=fixtureRow($db,'scheduled_orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>$duplicateUrl,'scheduled_for'=>'2000-01-01 00:00:00','expected_charge'=>1,'request_key'=>str_repeat('b',64),'payload'=>$scheduledPayload,'status'=>'scheduled','created_at'=>'2000-01-01 00:00:00']);
    $invalid=fixtureRow($db,'scheduled_orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>'https://example.invalid/corrupt','scheduled_for'=>'2000-01-01 00:00:00','expected_charge'=>5,'request_key'=>str_repeat('c',64),'payload'=>'{}','status'=>'scheduled','created_at'=>'2000-01-01 00:00:00']);
    $cron=realpath(__DIR__.'/../../core/module/client/cron/scheduled_orders.php');
    $proc=proc_open([PHP_BINARY,$cron],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
    fclose($pipes[0]); if(proc_close($proc)!==1) throw new RuntimeException('Scheduled order cron did not report unresolved refund: '.file_get_contents($log));
    if (str_contains(file_get_contents($log), 'https://example.invalid/scheduled') || str_contains(file_get_contents($log), 'https://example.invalid/already-active')) throw new RuntimeException('Scheduled cron logged a customer link');
    $rows=$db->query("SELECT schedule_id,status,submitted_order_id FROM scheduled_orders ORDER BY schedule_id")->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
    if ($rows[$good]['status']!=='submitted' || (int)$rows[$good]['submitted_order_id']<=0 || $rows[$bad]['status']!=='failed' || $rows[$invalid]['status']!=='processing') throw new RuntimeException('Scheduled duplicate handling failed: '.file_get_contents($log));
    $proc=proc_open([PHP_BINARY,$cron],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
    fclose($pipes[0]); if(proc_close($proc)!==1) throw new RuntimeException('Scheduled order retry did not report unresolved refund');
    $balance=$db->query('SELECT balance,spent FROM clients WHERE client_id=1')->fetch(PDO::FETCH_ASSOC);
    if ($balance['balance']!=='11.00000000' || $balance['spent']!=='1.00000000') throw new RuntimeException('Scheduled duplicate refund was incorrect');
    $db->exec('DELETE FROM scheduled_orders WHERE schedule_id='.(int)$invalid);
    $proc=proc_open([PHP_BINARY,$cron],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
    fclose($pipes[0]); if(proc_close($proc)!==0) throw new RuntimeException('Scheduled order cron remained unhealthy after resolution');
    echo "PASS: scheduled orders report unresolved refunds until resolved, and refund a real duplicate exactly once\n";
    $cancel=fixtureRow($db,'scheduled_orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>'https://example.invalid/cancel','scheduled_for'=>'2099-01-01 00:00:00','expected_charge'=>1,'request_key'=>str_repeat('d',64),'payload'=>$scheduledPayload,'status'=>'scheduled','created_at'=>'2000-01-01 00:00:00']);
    putenv('FIXTURE_SCHEDULE_ID='.$cancel);
    $cancelWorker=realpath(__DIR__.'/scheduled_cancel_worker.php');
    foreach (['missing','valid','valid'] as $csrf) {
        putenv('FIXTURE_CSRF='.$csrf);
        $proc=proc_open([PHP_BINARY,$cancelWorker],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
        fclose($pipes[0]); if(proc_close($proc)!==0) throw new RuntimeException('Scheduled cancellation fixture failed: '.file_get_contents($log));
        $status=$db->query('SELECT status FROM scheduled_orders WHERE schedule_id='.(int)$cancel)->fetchColumn();
        if ($status!==($csrf==='missing'?'scheduled':'canceled')) throw new RuntimeException('Scheduled cancellation CSRF behavior failed');
    }
    $balance=$db->query('SELECT balance,spent FROM clients WHERE client_id=1')->fetch(PDO::FETCH_ASSOC);
    if ($balance['balance']!=='12.00000000' || $balance['spent']!=='0.00000000') throw new RuntimeException('Scheduled cancellation refund was incorrect');
    echo "PASS: scheduled cancellation requires CSRF and refunds once\n";
    require_once __DIR__.'/../../core/lib/scheduled_orders.php';
    $db->exec('UPDATE clients SET balance=10,spent=0,balance_type=2 WHERE client_id=1');
    $payload=['normalized_link'=>'https://example.invalid/retry','is_subscription'=>false,'quantity'=>100,'price'=>1];
    $serviceInfo=['service_id'=>$service,'deny_duplicates'=>1]; $customer=['client_id'=>1]; $key=str_repeat('e',64);
    $first=scheduledOrdersCreate($db,$customer,$serviceInfo,$payload,1.0,'2099-01-01 00:00:00',$key);
    $retry=scheduledOrdersCreate($db,$customer,$serviceInfo,$payload,1.0,'2099-01-01 00:00:00',$key);
    if ($retry!==$first) throw new RuntimeException('Scheduled retry returned a different order');
    try { $changed=$payload; $changed['quantity']=200; scheduledOrdersCreate($db,$customer,$serviceInfo,$changed,1.0,'2099-01-01 00:00:00',$key); throw new LogicException('Scheduled key reuse accepted different order'); }
    catch (DomainException $e) { if ($e->getMessage()!=='request_key_conflict') throw $e; }
    $balance=$db->query('SELECT balance,spent FROM clients WHERE client_id=1')->fetch(PDO::FETCH_ASSOC);
    if ($balance['balance']!=='9.00000000' || $balance['spent']!=='1.00000000') throw new RuntimeException('Scheduled retry reserved balance more than once');
    echo "PASS: scheduled creation retries return the original order and reserve balance once\n";
    // Suppress wallet mutations to exercise rollback after the order INSERT and cancellation UPDATE.
    $db->exec('CREATE TRIGGER fixture_block_wallet BEFORE UPDATE ON clients FOR EACH ROW SET NEW.balance=OLD.balance, NEW.spent=OLD.spent');
    try {
        $newPayload=$payload; $newPayload['normalized_link']='https://example.invalid/blocked';
        try { scheduledOrdersCreate($db,$customer,$serviceInfo,$newPayload,1.0,'2099-01-01 00:00:00',str_repeat('f',64)); throw new LogicException('Blocked reservation was accepted'); }
        catch (RuntimeException $e) { if ($e->getMessage()!=='Scheduled order balance reservation failed.') throw $e; }
        if ((int)$db->query("SELECT COUNT(*) FROM scheduled_orders WHERE request_key='".str_repeat('f',64)."'")->fetchColumn()!==0) throw new RuntimeException('Failed wallet reservation left an order');
        putenv('FIXTURE_SCHEDULE_ID='.$first); putenv('FIXTURE_CSRF=valid');
        $proc=proc_open([PHP_BINARY,$cancelWorker],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
        fclose($pipes[0]); if(proc_close($proc)!==0) throw new RuntimeException('Cancellation rollback fixture failed');
        if ($db->query('SELECT status FROM scheduled_orders WHERE schedule_id='.(int)$first)->fetchColumn()!=='scheduled') throw new RuntimeException('Failed wallet refund left order canceled');
        $balance=$db->query('SELECT balance,spent FROM clients WHERE client_id=1')->fetch(PDO::FETCH_ASSOC);
        if ($balance['balance']!=='9.00000000' || $balance['spent']!=='1.00000000') throw new RuntimeException('Failed wallet operation changed balance');
    } finally { $db->exec('DROP TRIGGER fixture_block_wallet'); }
    $corrupt=fixtureRow($db,'scheduled_orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>'https://example.invalid/corrupt-cancel','scheduled_for'=>'2099-01-01 00:00:00','expected_charge'=>5,'request_key'=>str_repeat('1',64),'payload'=>'{invalid','status'=>'scheduled','created_at'=>'2000-01-01 00:00:00']);
    putenv('FIXTURE_SCHEDULE_ID='.$corrupt);
    $proc=proc_open([PHP_BINARY,$cancelWorker],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
    fclose($pipes[0]); if(proc_close($proc)!==0 || $db->query('SELECT status FROM scheduled_orders WHERE schedule_id='.(int)$corrupt)->fetchColumn()!=='scheduled') throw new RuntimeException('Corrupt payload cancellation was accepted');
    $balance=$db->query('SELECT balance,spent FROM clients WHERE client_id=1')->fetch(PDO::FETCH_ASSOC);
    if ($balance['balance']!=='9.00000000' || $balance['spent']!=='1.00000000') throw new RuntimeException('Corrupt payload cancellation changed balance');
    echo "PASS: failed wallet updates roll back scheduled creation and cancellation; corrupt cancellation stays pending\n";
    $missingFlag=fixtureRow($db,'scheduled_orders',['client_id'=>1,'service_id'=>$service,'order_url_norm'=>'https://example.invalid/unknown-type','scheduled_for'=>'2099-01-01 00:00:00','expected_charge'=>5,'request_key'=>str_repeat('2',64),'payload'=>'{}','status'=>'scheduled','created_at'=>'2000-01-01 00:00:00']);
    putenv('FIXTURE_SCHEDULE_ID='.$missingFlag);
    $proc=proc_open([PHP_BINARY,$cancelWorker],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,dirname(__DIR__,2));
    fclose($pipes[0]); if(proc_close($proc)!==0 || $db->query('SELECT status FROM scheduled_orders WHERE schedule_id='.(int)$missingFlag)->fetchColumn()!=='scheduled') throw new RuntimeException('Cancellation accepted unknown reservation type');
    $balance=$db->query('SELECT balance,spent FROM clients WHERE client_id=1')->fetch(PDO::FETCH_ASSOC);
    if ($balance['balance']!=='9.00000000' || $balance['spent']!=='1.00000000') throw new RuntimeException('Unknown reservation type changed balance');
    echo "PASS: missing reservation type is held for review without refund\n";

} finally { proc_terminate($server);proc_close($server);@unlink($counter);@unlink($log); }
