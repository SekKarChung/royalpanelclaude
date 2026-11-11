<?php
declare(strict_types=1);
foreach (['DB_HOST','DB_USER','DB_PASS'] as $field) if (getenv($field)===false) throw new RuntimeException('Explicit test database environment required');
$host=getenv('DB_HOST'); if (strpbrk($host, ";\r\n")!==false) throw new RuntimeException('Invalid test host');
$root=dirname(__DIR__,2); $app=is_file($root.'/RoyalPanel_1462026/db/schema.sql') ? $root.'/RoyalPanel_1462026' : $root;
$server=new PDO('mysql:host='.$host.';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='royalpanel_backend_test_layout_'.bin2hex(random_bytes(6));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4");
$previous=getenv('DB_NAME'); putenv('DB_NAME='.$name);
try {
    $db=new PDO('mysql:host='.$host.';dbname='.$name.';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec(file_get_contents($app.'/db/schema.sql'));
    foreach ([[$app.'/core/module/admin/migrations/run_migration_cli.php','--apply'],[$app.'/core/module/admin/migrations/run_migration_cli.php','--check'],[$root.'/tools/schema_check.php']] as $args) {
        $proc=proc_open(array_merge([PHP_BINARY],$args),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$app);
        if (!is_resource($proc)) throw new RuntimeException('Could not start layout check');
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($proc)!==0) throw new RuntimeException('Layout check failed: '.$out.$err);
    }
    $db->exec('ALTER TABLE subscription_logs ADD INDEX idx_sublog_subscription_id (subscription_id), ADD INDEX idx_subscription_id (subscription_id), ADD INDEX idx_subscription_post (subscription_id,post_url(191))');
    require_once $app . '/core/module/admin/migrations/index_cleanup_helpers.php';
    require_once $app . '/core/module/admin/migrations/20261112_remove_duplicate_indexes.php';
    if (!redundantIndexesPresent($db)) throw new RuntimeException('Subscription duplicate indexes were not detected');
    $runIndexMigration = static function (string $mode) use ($app): int {
        $process = proc_open([PHP_BINARY,$app.'/core/module/admin/migrations/run_migration_cli.php',$mode,'--only=20261112_remove_duplicate_indexes.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['redirect',1]], $pipes, $app);
        if (!is_resource($process)) throw new RuntimeException('Unable to run duplicate index migration');
        fclose($pipes[0]); stream_get_contents($pipes[1]); fclose($pipes[1]); return proc_close($process);
    };
    if ($runIndexMigration('--check') === 0 || $runIndexMigration('--apply') !== 0 || $runIndexMigration('--check') !== 0) throw new RuntimeException('Migration runner did not recover duplicate subscription indexes');
    if (redundantIndexesPresent($db) || !indexMatches($db, 'subscription_logs', 'subscription_id', ['subscription_id'], false) || !indexMatches($db, 'subscription_logs', 'idx_sub_id_url', ['subscription_id','post_url'], false, [null,191])) throw new RuntimeException('Subscription index cleanup was incomplete');
    $db->exec('ALTER TABLE subscription_logs ADD INDEX idx_subscription_post (post_type)');
    migration_20261112_remove_duplicate_indexes($db);
    if (!indexMatches($db, 'subscription_logs', 'idx_subscription_post', ['post_type'], false)) throw new RuntimeException('Different index definition was removed');
    echo "PASS: duplicate subscription indexes removed; different definitions retained\n";
    $db->exec('ALTER TABLE child_panels MODIFY panel_domain_claim VARCHAR(191) NULL DEFAULT NULL');
    $runClaimMigration = static function (string $mode) use ($app): int {
        $process = proc_open([PHP_BINARY,$app.'/core/module/admin/migrations/run_migration_cli.php',$mode,'--only=20261120_child_panel_claim.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['redirect',1]], $pipes, $app);
        if (!is_resource($process)) throw new RuntimeException('Unable to run claim migration');
        fclose($pipes[0]); stream_get_contents($pipes[1]); fclose($pipes[1]); return proc_close($process);
    };
    if ($runClaimMigration('--check') === 0 || $runClaimMigration('--apply') !== 0 || $runClaimMigration('--check') !== 0) throw new RuntimeException('Child-panel claim upgrade failed');
    require_once $app . '/core/lib/install.php';
    $db->exec("INSERT INTO modules (id,name,description,ajax_name,status,mod_sec) VALUES (1,'Existing module','keep','',2,1)");
    try {
        installationBootstrap($db, 'fixture@example.invalid', 'fixtureadmin', 'fixture-password-1234', 'USD');
        throw new LogicException('Installer overwrote an existing core module');
    } catch (PDOException $expected) {}
    if ((int)$db->query('SELECT COUNT(*) FROM settings')->fetchColumn() !== 0 || $db->query('SELECT name FROM modules WHERE id=1')->fetchColumn() !== 'Existing module') throw new RuntimeException('Installer failed to roll back a module conflict');
    $db->exec('DELETE FROM modules WHERE id=1');
    installationBootstrap($db, 'fixture@example.invalid', 'fixtureadmin', 'fixture-password-1234', 'USD');
    $modules = $db->query('SELECT id,status FROM modules WHERE id BETWEEN 1 AND 6 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $settings = $db->query('SELECT referral,panel_selling,free_balance,ticket_system,guard_system_status,cache FROM settings WHERE id=1')->fetch(PDO::FETCH_NUM);
    if (count($modules) !== 6 || array_map('intval', array_values($modules)) !== array_map('intval', $settings)) throw new RuntimeException('Initial module controls do not match panel settings');
    require_once $app . '/core/module/admin/migrations/20261119_core_modules.php';
    $db->exec("UPDATE modules SET name='Existing customized name',status=2 WHERE id=1");
    $db->exec('UPDATE settings SET panel_selling=2,free_balance=0 WHERE id=1');
    $db->exec('DELETE FROM modules WHERE id IN (2,3)');
    if (coreModulesReady($db)) throw new RuntimeException('Missing core modules were not detected');
    try { migration_20261119_core_modules($db); throw new LogicException('Invalid setting accepted'); } catch (RuntimeException $expected) {}
    if ((int)$db->query('SELECT COUNT(*) FROM modules WHERE id IN (2,3)')->fetchColumn() !== 0) throw new RuntimeException('Failed module recovery did not roll back');
    $db->exec('UPDATE settings SET free_balance=1 WHERE id=1');
    $runner = $app . '/core/module/admin/migrations/run_migration_cli.php';
    $runCoreMigration = static function (string $mode) use ($runner, $app): int {
        $process = proc_open([PHP_BINARY,$runner,$mode,'--only=20261119_core_modules.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['redirect',1]], $pipes, $app);
        if (!is_resource($process)) throw new RuntimeException('Unable to run core module migration');
        fclose($pipes[0]); stream_get_contents($pipes[1]); fclose($pipes[1]); return proc_close($process);
    };
    if ($runCoreMigration('--check') === 0 || $runCoreMigration('--apply') !== 0 || $runCoreMigration('--check') !== 0) throw new RuntimeException('Migration runner did not detect and recover missing core modules');
    $rows=$db->query('SELECT id,status FROM modules WHERE id IN (2,3) ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    if ((int)$rows[2] !== 2 || (int)$rows[3] !== 1) throw new RuntimeException('Recovered controls do not preserve feature settings');
    if ($db->query('SELECT name FROM modules WHERE id=1')->fetchColumn() !== 'Existing customized name' || (int)$db->query('SELECT status FROM modules WHERE id=1')->fetchColumn() !== 2) throw new RuntimeException('Existing core module was changed');
    if (!coreModulesReady($db)) throw new RuntimeException('Recovered core modules were not recognized');
    echo "PASS: core module recovery preserves settings and existing records\n";
    require_once $app . '/core/lib/child_panels_page.php';
    $domain = str_repeat('a',63).'.'.str_repeat('b',63).'.'.str_repeat('c',63).'.example.com';
    if (strlen($domain) <= 191 || childPanelsNormalizeDomain($domain) !== $domain) throw new RuntimeException('Long hostname fixture is invalid');
    $adminId=(int)$db->query('SELECT client_id FROM clients LIMIT 1')->fetchColumn();
    $panelInsert=$db->prepare("INSERT INTO child_panels (client_id,panel_domain,panel_domain_claim,panel_currency,panel_created,panel_admin_username,panel_admin_password) VALUES (:client,:domain,:claim,'USD',NOW(),'fixture','fixture')");
    $panelInsert->execute(['client'=>$adminId,'domain'=>$domain,'claim'=>$domain]);
    try { $panelInsert->execute(['client'=>$adminId,'domain'=>$domain,'claim'=>$domain]); throw new LogicException('Duplicate long domain accepted'); }
    catch (PDOException $expected) { if (($expected->errorInfo[0] ?? '') !== '23000') throw $expected; }
    echo "PASS: long child-panel domains retain full uniqueness\n";
    require_once $app . '/core/lib/child_panel_claim_audit.php';
    if (!childPanelClaimAuditClean(childPanelClaimAudit($db))) throw new RuntimeException('Valid child-panel claim rejected');
    $panelInsert->execute(['client'=>$adminId,'domain'=>$domain,'claim'=>null]);
    $audit=childPanelClaimAudit($db);
    if ($audit['active_claim_mismatch'] !== 1 || $audit['duplicate_active_domains'] !== 1 || childPanelClaimAuditClean($audit)) throw new RuntimeException('Invalid legacy claims were not detected');
    if ((int)$db->query('SELECT COUNT(*) FROM child_panels WHERE panel_domain_claim IS NULL')->fetchColumn() !== 1) throw new RuntimeException('Claim audit modified customer data');
    $proc=proc_open([PHP_BINARY,$root.'/tools/schema_check.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['redirect',1]],$pipes,$app);
    if (!is_resource($proc)) throw new RuntimeException('Unable to run schema check');
    fclose($pipes[0]); $auditOutput=stream_get_contents($pipes[1]); fclose($pipes[1]);
    if (proc_close($proc) === 0 || !str_contains($auditOutput, 'child-panel claim integrity requires review')) throw new RuntimeException('Schema check did not reject invalid claims');
    echo "PASS: child-panel claim audit detects duplicates and missing claims without changes\n";
    require_once $app . '/core/lib/child_panel_cancellation.php';
    $db->exec("UPDATE clients SET balance=10,spent=10 WHERE client_id=".$adminId);
    $panelInsert->execute(['client'=>$adminId,'domain'=>'zero.example.com','claim'=>'zero.example.com']);
    $zeroId=(int)$db->lastInsertId();
    if (cancelChildPanel($db,$zeroId,'127.0.0.1') !== '0.0000') throw new RuntimeException('Zero price cancellation failed');
    $panelInsert->execute(['client'=>$adminId,'domain'=>'paid.example.com','claim'=>'paid.example.com']);
    $paidId=(int)$db->lastInsertId(); $db->exec("UPDATE child_panels SET panel_price=0.1234 WHERE id=".$paidId);
    cancelChildPanel($db,$paidId,'127.0.0.1');
    $amounts=$db->query('SELECT balance,spent FROM clients WHERE client_id='.$adminId)->fetch(PDO::FETCH_ASSOC);
    if ($amounts['balance'] !== '10.12340000' || $amounts['spent'] !== '9.87660000') throw new RuntimeException('Child-panel refund lost decimal precision');
    try { cancelChildPanel($db,$paidId,'127.0.0.1'); throw new LogicException('Canceled panel refunded twice'); } catch (DomainException $expected) {}
    $panelInsert->execute(['client'=>$adminId,'domain'=>'rollback.example.com','claim'=>'rollback.example.com']);
    $rollbackId=(int)$db->lastInsertId(); $db->exec('UPDATE child_panels SET panel_price=1 WHERE id='.$rollbackId);
    $db->exec('RENAME TABLE client_report TO client_report_fixture_hidden');
    try { try { cancelChildPanel($db,$rollbackId,'127.0.0.1'); throw new LogicException('Missing audit accepted'); } catch (PDOException $expected) {} }
    finally { $db->exec('RENAME TABLE client_report_fixture_hidden TO client_report'); }
    $rolled=$db->query('SELECT panel_status,panel_domain_claim FROM child_panels WHERE id='.$rollbackId)->fetch(PDO::FETCH_ASSOC);
    if ($rolled['panel_status'] !== 'pending' || $rolled['panel_domain_claim'] !== 'rollback.example.com' || $db->query('SELECT balance FROM clients WHERE client_id='.$adminId)->fetchColumn() !== '10.12340000') throw new RuntimeException('Failed refund did not roll back');
    $db->exec("UPDATE clients SET balance=999999999999.99999999 WHERE client_id=".$adminId);
    try { cancelChildPanel($db,$rollbackId,'127.0.0.1'); throw new LogicException('Overflow refund accepted'); } catch (RuntimeException $expected) {}
    if ($db->query('SELECT panel_status FROM child_panels WHERE id='.$rollbackId)->fetchColumn() !== 'pending' || $db->query('SELECT balance FROM clients WHERE client_id='.$adminId)->fetchColumn() !== '999999999999.99999999') throw new RuntimeException('Overflow refund changed records');
    echo "PASS: child-panel cancellations preserve exact amounts and roll back on audit failure\n";
    require_once $app . '/core/lib/child_panel_purchase.php';
    $db->exec('UPDATE clients SET balance=0.99999999,spent=0,balance_type=2,debit_limit=0 WHERE client_id='.$adminId);
    $db->beginTransaction(); $wallet=childPanelPurchaseWallet($db,$adminId,'1');
    if ($wallet['affordable']) throw new RuntimeException('Sub-unit balance incorrectly passed affordability');
    $db->rollBack();
    $db->beginTransaction(); $wallet=childPanelPurchaseWallet($db,$adminId,'0');
    if (!$wallet['affordable'] || !$wallet['within_limits']) throw new RuntimeException('Zero-price purchase rejected');
    childPanelDebitPurchase($db,$adminId,'0'); $db->commit();
    $db->exec('UPDATE clients SET balance=0.99999999,spent=0,balance_type=1,debit_limit=0.00000001 WHERE client_id='.$adminId);
    $db->beginTransaction(); $wallet=childPanelPurchaseWallet($db,$adminId,'1');
    if (!$wallet['affordable'] || !$wallet['within_limits']) throw new RuntimeException('Exact debit-limit evaluation rejected');
    $db->rollBack();
    $db->exec('UPDATE clients SET balance=1,spent=0,balance_type=2 WHERE client_id='.$adminId);
    $db->beginTransaction(); $wallet=childPanelPurchaseWallet($db,$adminId,'1');
    if (!$wallet['affordable'] || !$wallet['within_limits']) throw new RuntimeException('Funded purchase rejected');
    childPanelDebitPurchase($db,$adminId,'1'); $db->commit();
    $walletValues=$db->query('SELECT balance,spent FROM clients WHERE client_id='.$adminId)->fetch(PDO::FETCH_ASSOC);
    if ($walletValues['balance'] !== '0.00000000' || $walletValues['spent'] !== '1.00000000') throw new RuntimeException('Exact purchase debit was incorrect');
    $db->exec('UPDATE clients SET balance=5,spent=999999999999.99999999,balance_type=2 WHERE client_id='.$adminId);
    $db->beginTransaction(); $wallet=childPanelPurchaseWallet($db,$adminId,'1');
    if (!$wallet['affordable'] || $wallet['within_limits']) throw new RuntimeException('Purchase spent overflow was not detected');
    $db->rollBack();
    echo "PASS: child-panel purchase uses exact affordability, debit limits, and zero-price handling\n";
    echo "PASS: fresh installation initializes core module controls\n";
    echo "PASS: organized checkout imports, migrates and validates a disposable database\n";
} finally {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    $db = null;
    $server->exec("DROP DATABASE `{$name}`");
    putenv($previous===false ? 'DB_NAME' : 'DB_NAME='.$previous);
}
