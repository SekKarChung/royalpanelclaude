<?php
require __DIR__ . '/bootstrap.php';
$db = backend_test_connection();
if ((int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn() !== 0) {
    throw new RuntimeException('Fixture database must be empty.');
}
$fixture = file_get_contents(__DIR__ . '/migration_fixture.sql');
foreach (explode(';', $fixture) as $statement) if (trim($statement) !== '') $db->exec($statement);
$runner = realpath(__DIR__ . '/../../core/module/admin/migrations/run_migration_cli.php');
function runMigration(array $arguments): int {
    global $runner;
    $proc = proc_open(array_merge([PHP_BINARY, $runner], $arguments), [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start runner');
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($proc); echo $out, $err; return $code;
}
if (runMigration(['--check']) !== 1) throw new RuntimeException('Check should report missing schema');
if ((int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'")->fetchColumn() !== 0) throw new RuntimeException('Check mutated schema');
if (runMigration(['--apply']) !== 0 || runMigration(['--apply']) !== 0 || runMigration(['--check']) !== 0) throw new RuntimeException('Migration runner failed');
// Simulate an interrupted migration on an already recorded release.
$db->exec('ALTER TABLE verify_log MODIFY COLUMN created_at DATETIME NULL DEFAULT NULL');
$expiry = '--only=20261109_auth_token_expiry_001.php';
if (runMigration(['--check', $expiry]) !== 1 || runMigration(['--apply', $expiry]) !== 0 ||
    runMigration(['--check', $expiry]) !== 0) throw new RuntimeException('Missing token defaults were not repaired');
if ($db->query("SELECT created_at FROM verify_log WHERE token='synthetic-verification'")->fetchColumn() !== null) {
    throw new RuntimeException('Historical verification token was renewed');
}
$db->exec("INSERT INTO verify_log (client_id,token,type) VALUES (1,'new-verification',1)");
if (!$db->query("SELECT created_at FROM verify_log WHERE token='new-verification'")->fetchColumn()) {
    throw new RuntimeException('New verification token was not timestamped');
}
require_once __DIR__ . '/../../core/module/admin/migrations/20261121_wallet_credit_guard.php';
if (!walletGuardReady($db) ||
    walletGuardMatches("debit_limit >= 0 AND balance_type = '2' AND balance >= 0 OR balance_type = '1' AND balance >= -debit_limit") ||
    walletGuardMatches("debit_limit >= 0 AND ((balance_type = '2' AND balance >= 0) OR (balance_type = '1' AND balance >= -debit_limit-1))")) {
    throw new RuntimeException('Wallet guard equivalence failed');
}
$db->exec('ALTER TABLE theme_layouts DROP INDEX idx_theme_page_status, ADD INDEX idx_theme_page_status (theme_name,page_slug,status)');
if (runMigration(['--check', '--only=20261109_builder_version_011.php']) !== 1 || runMigration(['--apply', '--only=20261109_builder_version_011.php']) !== 1) throw new RuntimeException('Builder migration accepted a non-unique layout index');
$db->exec('ALTER TABLE theme_layouts DROP INDEX idx_theme_page_status, ADD UNIQUE INDEX idx_theme_page_status (theme_name,page_slug,status)');
if (runMigration(['--check', '--only=20261109_builder_version_011.php']) !== 0) throw new RuntimeException('Restored builder index rejected');
if ((int)$db->query("SELECT COUNT(*) FROM settings WHERE user_balance_precision=2 AND rate_rounding_precision=4 AND minimum_dripfeed_interval=1")->fetchColumn() !== 1) throw new RuntimeException('Settings defaults missing');
$db->exec('ALTER TABLE settings MODIFY rate_rounding_precision VARCHAR(10) NOT NULL DEFAULT \'4\'');
$db->exec('ALTER TABLE settings DROP COLUMN minimum_dripfeed_interval');
if (runMigration(['--apply', '--only=20260713_rounding_and_dripfeed_settings_001.php']) !== 1 || (int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings' AND COLUMN_NAME='minimum_dripfeed_interval'")->fetchColumn() !== 0) throw new RuntimeException('Incompatible settings did not fail before mutation');
$db->exec('ALTER TABLE settings MODIFY rate_rounding_precision TINYINT UNSIGNED NOT NULL DEFAULT 4');
if (runMigration(['--apply', '--only=20260713_rounding_and_dripfeed_settings_001.php']) !== 0 || runMigration(['--check', '--only=20260713_rounding_and_dripfeed_settings_001.php']) !== 0) throw new RuntimeException('Settings migration did not repair missing column');
$db->exec('ALTER TABLE payments MODIFY payment_credit_base DOUBLE NULL');
if (runMigration(['--check', '--only=20261109_gateway_binding_003.php']) !== 1 || runMigration(['--apply', '--only=20261109_gateway_binding_003.php']) !== 1) throw new RuntimeException('Gateway snapshot drift was accepted');
$db->exec('ALTER TABLE payments MODIFY payment_credit_base DECIMAL(20,8) NULL');
if (runMigration(['--check', '--only=20261109_gateway_binding_003.php']) !== 0) throw new RuntimeException('Restored gateway snapshot was rejected');
$counters=$db->query('SELECT order_quantity,order_start,order_remains FROM orders')->fetch(PDO::FETCH_ASSOC);
if ((int)$counters['order_quantity']!==123 || (int)$counters['order_start']!==7 || (int)$counters['order_remains']!==116) throw new RuntimeException('Order counter conversion changed values');
$db->exec('ALTER TABLE orders MODIFY order_quantity DOUBLE NULL, MODIFY order_start DOUBLE NULL');
$db->exec('UPDATE orders SET order_start=7.5');
if (runMigration(['--check', '--only=20261116_order_counter_integers.php']) !== 1 || runMigration(['--apply', '--only=20261116_order_counter_integers.php']) !== 1) throw new RuntimeException('Fractional order counter was accepted');
if ($db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='order_quantity'")->fetchColumn()!=='double' || (float)$db->query('SELECT order_start FROM orders')->fetchColumn()!==7.5) throw new RuntimeException('Counter preflight changed data or partially applied');
$db->exec('UPDATE orders SET order_start=7');
if (runMigration(['--apply', '--only=20261116_order_counter_integers.php']) !== 0 || runMigration(['--check', '--only=20261116_order_counter_integers.php']) !== 0) throw new RuntimeException('Order counters did not migrate after reconciliation');
$db->exec('ALTER TABLE orders MODIFY order_quantity DOUBLE NULL');
$db->exec('UPDATE orders SET order_quantity=9007199254740992');
if (runMigration(['--apply', '--only=20261116_order_counter_integers.php']) !== 1 || (float)$db->query('SELECT order_quantity FROM orders')->fetchColumn()!==9007199254740992.0) throw new RuntimeException('Unsafe order counter was not preserved for review');
$db->exec('UPDATE orders SET order_quantity=123');
if (runMigration(['--apply', '--only=20261116_order_counter_integers.php']) !== 0) throw new RuntimeException('Order counter migration did not recover from an unsafe value');

if ($db->query('SELECT service_price FROM clients_price WHERE client_id=9')->fetchColumn() !== '0.12345678') throw new RuntimeException('Client price conversion changed fixture value');
$db->exec('ALTER TABLE clients_price MODIFY service_price DOUBLE NOT NULL');
if (runMigration(['--check', '--only=20261114_client_price_decimal.php']) !== 1 || runMigration(['--apply', '--only=20261114_client_price_decimal.php']) !== 0 || $db->query('SELECT service_price FROM clients_price WHERE client_id=9')->fetchColumn() !== '0.12345678') throw new RuntimeException('Client price drift was not repaired');
$db->exec('ALTER TABLE clients_price MODIFY service_price DOUBLE NOT NULL');
$db->exec('UPDATE clients_price SET service_price=1000000000000 WHERE client_id=9');
if (runMigration(['--apply', '--only=20261114_client_price_decimal.php']) !== 1 || (float)$db->query('SELECT service_price FROM clients_price WHERE client_id=9')->fetchColumn() !== 1000000000000.0) throw new RuntimeException('Out-of-range client price was not preserved');
$db->exec('UPDATE clients_price SET service_price=0.12345678 WHERE client_id=9');
if (runMigration(['--apply', '--only=20261114_client_price_decimal.php']) !== 0) throw new RuntimeException('Client price migration did not recover after reconciliation');
$db->exec('ALTER TABLE clients_price MODIFY service_price DECIMAL(24,10) NOT NULL');
$db->exec('UPDATE clients_price SET service_price=999999999999.9999999999 WHERE client_id=9');
$previousMode = $db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
$db->exec("SET SESSION sql_mode=''");
require_once __DIR__ . '/../../core/module/admin/migrations/20261114_client_price_decimal.php';
try {
    try { migration_20261114_client_price_decimal($db); throw new RuntimeException('Rounding overflow was accepted'); }
    catch (RuntimeException $e) { if (!str_contains($e->getMessage(), 'exceed DECIMAL')) throw $e; }
    if ($db->query('SELECT service_price FROM clients_price WHERE client_id=9')->fetchColumn() !== '999999999999.9999999999') throw new RuntimeException('Rounding overflow value changed');
    $db->exec('UPDATE clients_price SET service_price=0.12345678 WHERE client_id=9');
    migration_20261114_client_price_decimal($db);
    if ($db->query('SELECT @@SESSION.sql_mode')->fetchColumn() !== '' || $db->query('SELECT service_price FROM clients_price WHERE client_id=9')->fetchColumn() !== '0.12345678') throw new RuntimeException('Conversion did not restore SQL mode or preserve the price');
} finally {
    $setMode = $db->prepare('SET SESSION sql_mode=:mode'); $setMode->execute(['mode' => $previousMode]);
}
if (runMigration(['--apply', '--only=20261114_client_price_decimal.php']) !== 0) throw new RuntimeException('Client price migration failed after rounding reconciliation');
require_once __DIR__ . '/../../core/module/admin/migrations/20261110_money_decimal_008.php';
$db->exec('ALTER TABLE clients MODIFY spent DOUBLE NOT NULL DEFAULT 0');
$db->exec('ALTER TABLE orders MODIFY order_charge DOUBLE NULL');
$db->exec('UPDATE orders SET order_charge=1000000000000');
try { migration_20261110_money_decimal_008($db); throw new LogicException('Legacy money migration accepted an out-of-range amount'); }
catch (RuntimeException $e) { if (!str_contains($e->getMessage(), 'outside DECIMAL')) throw $e; }
if ($db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients' AND COLUMN_NAME='spent'")->fetchColumn()!=='double') throw new RuntimeException('Legacy money migration partially altered earlier targets');
$db->exec('UPDATE orders SET order_charge=200000000000');
migration_20261110_money_decimal_008($db);
if ($db->query('SELECT order_charge FROM orders')->fetchColumn()!=='200000000000.00000000') throw new RuntimeException('Legacy money migration rejected or altered a valid value');
$db->exec('UPDATE orders SET order_charge=12.34567891');
require_once __DIR__ . '/../../core/module/admin/migrations/20261112_order_money_decimal.php';
require_once __DIR__ . '/../../core/module/admin/migrations/20261112_wallet_money_decimal.php';
$db->exec("ALTER TABLE orders MODIFY api_charge DOUBLE NULL, MODIFY order_charge DOUBLE NULL COMMENT 'fixture note'");
try { migration_20261112_order_money_decimal($db); throw new LogicException('Order monetary metadata was discarded'); }
catch (RuntimeException $e) { if (!str_contains($e->getMessage(),'unexpected metadata')) throw $e; }
if ($db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='api_charge'")->fetchColumn()!=='double') throw new RuntimeException('Order money migration changed columns before metadata review');
$db->exec('ALTER TABLE orders MODIFY order_charge DOUBLE NULL'); migration_20261112_order_money_decimal($db);
$db->exec("ALTER TABLE clients MODIFY balance DOUBLE NOT NULL DEFAULT 0, MODIFY spent DOUBLE NOT NULL DEFAULT 0 COMMENT 'fixture note'");
try { migration_20261112_wallet_money_decimal($db); throw new LogicException('Wallet monetary metadata was discarded'); }
catch (RuntimeException $e) { if (!str_contains($e->getMessage(),'unexpected metadata')) throw $e; }
if ($db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients' AND COLUMN_NAME='balance'")->fetchColumn()!=='double') throw new RuntimeException('Wallet migration changed columns before metadata review');
$db->exec('ALTER TABLE clients MODIFY spent DOUBLE NOT NULL DEFAULT 0'); migration_20261112_wallet_money_decimal($db);
$db->exec("ALTER TABLE clients_price MODIFY service_price DOUBLE NOT NULL COMMENT 'fixture note'");
try { migration_20261114_client_price_decimal($db); throw new LogicException('Client price metadata was discarded'); }
catch (RuntimeException $e) { if (!str_contains($e->getMessage(),'unexpected metadata')) throw $e; }
if ($db->query("SELECT COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients_price' AND COLUMN_NAME='service_price'")->fetchColumn()!=='fixture note') throw new RuntimeException('Client price metadata changed');
$db->exec('ALTER TABLE clients_price MODIFY service_price DOUBLE NOT NULL'); migration_20261114_client_price_decimal($db);
foreach ([['orders', 'order_charge', 'migration_20261112_order_money_decimal'], ['clients', 'spent', 'migration_20261112_wallet_money_decimal']] as [$table, $column, $migration]) {
    $db->exec("ALTER TABLE `{$table}` MODIFY `{$column}` DECIMAL(24,10) NULL");
    $db->exec("UPDATE `{$table}` SET `{$column}`=999999999999.9999999999");
    $previousMode = $db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $db->exec("SET SESSION sql_mode=''");
    try {
        try { $migration($db); throw new RuntimeException('Money rounding overflow was accepted'); }
        catch (RuntimeException $e) { if (!str_contains($e->getMessage(), 'outside DECIMAL')) throw $e; }
        if ($db->query("SELECT `{$column}` FROM `{$table}` LIMIT 1")->fetchColumn() !== '999999999999.9999999999') throw new RuntimeException('Out-of-range money changed');
        $db->exec("UPDATE `{$table}` SET `{$column}`=1.12345678");
        $migration($db);
        if ($db->query('SELECT @@SESSION.sql_mode')->fetchColumn() !== '' || $db->query("SELECT `{$column}` FROM `{$table}` LIMIT 1")->fetchColumn() !== '1.12345678') throw new RuntimeException('Money conversion or SQL mode restoration failed');
    } finally {
        $setMode = $db->prepare('SET SESSION sql_mode=:mode'); $setMode->execute(['mode' => $previousMode]);
    }
}
$db->exec('UPDATE orders SET order_charge=12.34567891');
$db->exec('UPDATE clients SET spent=0');
$db->exec('ALTER TABLE clients MODIFY spent DECIMAL(20,8) NOT NULL DEFAULT 0');
$row = $db->query('SELECT password, balance, remember_token_hash, remember_token_expires, auth_version FROM clients')->fetch();
if ($row['password'] !== 'synthetic-hash' || $row['balance'] !== '123.45678901' || $row['remember_token_hash'] !== null || $row['remember_token_expires'] !== null || (int) $row['auth_version'] !== 1) throw new RuntimeException('Client data changed unexpectedly');
if ($db->query("SELECT created_at FROM reset_log WHERE token='synthetic-historical'")->fetchColumn() !== null) throw new RuntimeException('Historical reset token was timestamped');
$db->exec("INSERT INTO reset_log (client_id, token, type) VALUES (1, 'synthetic-new', 1)");
if (!$db->query("SELECT created_at FROM reset_log WHERE token='synthetic-new'")->fetchColumn()) throw new RuntimeException('New reset token missing timestamp');
$db->exec('ALTER TABLE payment_method_audit MODIFY method_id INT NOT NULL');
if (runMigration(['--check', '--only=20261115_payment_method_audit.php']) !== 1 || runMigration(['--apply', '--only=20261115_payment_method_audit.php']) !== 1) throw new RuntimeException('Incompatible payment audit was accepted');
$db->exec('ALTER TABLE payment_method_audit MODIFY method_id VARCHAR(50) NOT NULL');
if (runMigration(['--check', '--only=20261115_payment_method_audit.php']) !== 0) throw new RuntimeException('Restored payment audit schema rejected');
$db->exec('ALTER TABLE payment_method_audit MODIFY action VARCHAR(10) NOT NULL');
if (runMigration(['--check', '--only=20261115_payment_method_audit.php']) !== 1 || runMigration(['--apply', '--only=20261115_payment_method_audit.php']) !== 1) throw new RuntimeException('Truncating audit action column accepted');
$db->exec('ALTER TABLE payment_method_audit MODIFY action VARCHAR(50) NOT NULL');

if ((int)$db->query("SELECT method_visible FROM payment_methods WHERE method_get='2checkout'")->fetchColumn() !== 0) throw new RuntimeException('2Checkout remains visible');
if ((int)$db->query("SELECT COUNT(*) FROM payment_methods WHERE id=10 AND method_type=1 AND method_visible=0")->fetchColumn() !== 1 || (int)$db->query("SELECT COUNT(*) FROM payment_methods WHERE id=11 AND method_type=2 AND method_visible=1")->fetchColumn() !== 1) throw new RuntimeException('Perfect Money retirement changed unexpected methods');
$db->exec('UPDATE payment_methods SET method_visible=1 WHERE id=10');
if (runMigration(['--check', '--only=20260713_retire_perfectmoney_001.php']) !== 1 || runMigration(['--apply', '--only=20260713_retire_perfectmoney_001.php']) !== 0 || runMigration(['--check', '--only=20260713_retire_perfectmoney_001.php']) !== 0) throw new RuntimeException('Perfect Money retirement drift was not repaired');
$money = $db->query("SELECT order_charge, order_profit, api_charge, api_currencycharge, dripfeed_totalcharges FROM orders")->fetch();
if ($money['order_charge'] !== '12.34567891' || $money['order_profit'] !== '2.12500000' || $money['api_charge'] !== '10.50000000' || $money['api_currencycharge'] !== '1.00000000' || $money['dripfeed_totalcharges'] !== null) throw new RuntimeException('Order money conversion changed fixture values');
$types = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME IN ('api_charge','api_currencycharge','order_charge','order_profit','dripfeed_totalcharges') AND DATA_TYPE='decimal' AND NUMERIC_PRECISION=20 AND NUMERIC_SCALE=8")->fetchColumn();
if ((int)$types !== 5) throw new RuntimeException('Order monetary types were not migrated');
$db->exec('ALTER TABLE orders MODIFY api_charge DOUBLE NULL');
if (runMigration(['--check']) !== 1) throw new RuntimeException('Check failed to detect monetary type drift');
if (runMigration(['--apply', '--only=20261112_order_money_decimal.php']) !== 0 || runMigration(['--check']) !== 0) throw new RuntimeException('Money migration did not repair drift');
$removed = $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME IN ('idx_orders_client','idx_orders_api_orderid','idx_orders_create','idx_orders_dripfeed_substype','idx_orders_status_create','idx_subscriptions_parentid','idx_payments_client')")->fetchColumn();
if ((int)$removed !== 0) throw new RuntimeException('Duplicate indexes remain');
$db->exec('ALTER TABLE orders ADD KEY idx_orders_client (client_id)');
if (runMigration(['--check', '--only=20261112_remove_duplicate_indexes.php']) !== 1) throw new RuntimeException('Duplicate index drift was missed');
if (runMigration(['--apply', '--only=20261112_remove_duplicate_indexes.php']) !== 0) throw new RuntimeException('Duplicate index drift was not repaired');
$db->exec('ALTER TABLE orders ADD KEY idx_orders_client (order_status)');
if (runMigration(['--apply', '--only=20261112_remove_duplicate_indexes.php']) !== 0 || (int)$db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND INDEX_NAME='idx_orders_client'")->fetchColumn() !== 1) throw new RuntimeException('Nonduplicate index was removed');
$walletTypes = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='clients' AND COLUMN_NAME IN ('balance','spent','debit_limit')) OR (TABLE_NAME='services' AND COLUMN_NAME='service_price')) AND DATA_TYPE='decimal' AND NUMERIC_PRECISION=20 AND NUMERIC_SCALE=8")->fetchColumn();
if ((int)$walletTypes !== 4) throw new RuntimeException('Wallet monetary types were not migrated');
$db->exec('ALTER TABLE clients MODIFY spent DOUBLE NOT NULL DEFAULT 0');
if (runMigration(['--check', '--only=20261112_wallet_money_decimal.php']) !== 1) throw new RuntimeException('Wallet money type drift was missed');
if (runMigration(['--apply', '--only=20261112_wallet_money_decimal.php']) !== 0 || runMigration(['--check', '--only=20261112_wallet_money_decimal.php']) !== 0) throw new RuntimeException('Wallet money type drift was not repaired');
$db->exec('ALTER TABLE payments DROP INDEX uq_payment_gateway_object, ADD UNIQUE KEY uq_payment_gateway_object (payment_gateway_object_id, payment_method)');
if (runMigration(['--check', '--only=20261109_gateway_binding_003.php']) !== 1 || runMigration(['--apply', '--only=20261109_gateway_binding_003.php']) !== 1) throw new RuntimeException('Incorrect gateway index was accepted');
$db->exec('ALTER TABLE payments DROP INDEX uq_payment_gateway_object');
if (runMigration(['--apply', '--only=20261109_gateway_binding_003.php']) !== 0 || runMigration(['--check', '--only=20261109_gateway_binding_003.php']) !== 0) throw new RuntimeException('Missing gateway index was not repaired');
$db->exec('ALTER TABLE clients DROP INDEX idx_clients_apikey, ADD KEY idx_clients_apikey (apikey(10))');
if (runMigration(['--check', '--only=20261110_clients_apikey_index_009.php']) !== 1 || runMigration(['--apply', '--only=20261110_clients_apikey_index_009.php']) !== 1) throw new RuntimeException('Incorrect API key index was accepted');
$db->exec('ALTER TABLE clients DROP INDEX idx_clients_apikey');
if (runMigration(['--apply', '--only=20261110_clients_apikey_index_009.php']) !== 0) throw new RuntimeException('Missing API key index was not repaired');
$db->exec('ALTER TABLE backend_outbox DROP INDEX uq_outbox_event');
if (runMigration(['--check', '--only=20261109_backend_outbox_007.php']) !== 1 || runMigration(['--apply', '--only=20261109_backend_outbox_007.php']) !== 0) throw new RuntimeException('Missing outbox uniqueness was not repaired');
$db->exec('ALTER TABLE backend_outbox DROP INDEX uq_outbox_event, ADD UNIQUE KEY uq_outbox_event (event_type)');
if (runMigration(['--check', '--only=20261109_backend_outbox_007.php']) !== 1 || runMigration(['--apply', '--only=20261109_backend_outbox_007.php']) !== 1) throw new RuntimeException('Incorrect outbox index was accepted');
$db->exec('ALTER TABLE backend_outbox DROP INDEX uq_outbox_event');
if (runMigration(['--apply', '--only=20261109_backend_outbox_007.php']) !== 0 || runMigration(['--check']) !== 0) throw new RuntimeException('Outbox index was not restored');
$db->exec('ALTER TABLE orders DROP INDEX uq_orders_client_request_key');
$db->exec("INSERT INTO orders (client_id,order_request_key) VALUES (1,'duplicate'),(1,'duplicate')");
if (runMigration(['--check', '--only=20261113_order_request_integrity.php']) !== 1 || runMigration(['--apply', '--only=20261113_order_request_integrity.php']) !== 1 || (int)$db->query("SELECT COUNT(*) FROM orders WHERE order_request_key='duplicate'")->fetchColumn() !== 2) throw new RuntimeException('Duplicate order keys were not preserved for reconciliation');
$db->exec("DELETE FROM orders WHERE order_request_key='duplicate'");
if (runMigration(['--apply', '--only=20261113_order_request_integrity.php']) !== 0) throw new RuntimeException('Missing order request index was not repaired');
$db->exec('ALTER TABLE orders DROP INDEX uq_orders_client_request_key, ADD UNIQUE KEY uq_orders_client_request_key (order_request_key,client_id)');
if (runMigration(['--check', '--only=20261113_order_request_integrity.php']) !== 1 || runMigration(['--apply', '--only=20261113_order_request_integrity.php']) !== 1) throw new RuntimeException('Incorrect order request index was accepted');
$db->exec('ALTER TABLE orders DROP INDEX uq_orders_client_request_key');
if (runMigration(['--apply', '--only=20261113_order_request_integrity.php']) !== 0) throw new RuntimeException('Order request index was not restored');
$db->exec("INSERT INTO orders (client_id,order_request_key) VALUES (1,'unique-check'),(2,'unique-check')");
try { $db->exec("INSERT INTO orders (client_id,order_request_key) VALUES (1,'unique-check')"); throw new RuntimeException('Duplicate order request was accepted'); } catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; }
$db->exec("DELETE FROM orders WHERE order_request_key='unique-check'");
$db->exec('ALTER TABLE clients_price DROP INDEX uq_clients_price_client_service');
$db->exec('INSERT INTO clients_price (client_id,service_id,service_price) VALUES (1,2,3),(1,2,4)');
if (runMigration(['--check', '--only=20261113_client_price_integrity.php']) !== 1 || runMigration(['--apply', '--only=20261113_client_price_integrity.php']) !== 1 || (int)$db->query('SELECT COUNT(*) FROM clients_price WHERE client_id=1')->fetchColumn() !== 2) throw new RuntimeException('Duplicate client prices were not preserved for reconciliation');
$db->exec('DELETE FROM clients_price WHERE service_price=4');
if (runMigration(['--apply', '--only=20261113_client_price_integrity.php']) !== 0 || runMigration(['--check', '--only=20261113_client_price_integrity.php']) !== 0) throw new RuntimeException('Client price unique index was not restored');
try { $db->exec('INSERT INTO clients_price (client_id,service_id,service_price) VALUES (1,2,9)'); throw new RuntimeException('Duplicate client price was accepted'); } catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; }
$db->exec('ALTER TABLE clients_price MODIFY service_id INT NULL');
if (runMigration(['--check', '--only=20261113_client_price_integrity.php']) !== 1 || runMigration(['--apply', '--only=20261113_client_price_integrity.php']) !== 1) throw new RuntimeException('Nullable client price key was accepted');
$db->exec('ALTER TABLE clients_price MODIFY service_id INT NOT NULL');
if ($db->query('SELECT payment_status FROM payments LIMIT 1')->fetchColumn() !== '1') throw new RuntimeException('Payment status changed during upgrade');
$db->exec("UPDATE payments SET payment_status='3'");
$db->exec("ALTER TABLE payments MODIFY payment_status ENUM('1','2','3') NOT NULL DEFAULT '1'");
if (runMigration(['--check', '--only=20261113_payment_expiry_status.php']) !== 1 || runMigration(['--apply', '--only=20261113_payment_expiry_status.php']) !== 0 || $db->query('SELECT payment_status FROM payments LIMIT 1')->fetchColumn() !== '3') throw new RuntimeException('Payment status upgrade did not preserve settled payments');
$db->exec("ALTER TABLE payments MODIFY payment_status ENUM('1','2','3','4','9') NOT NULL DEFAULT '1'");
if (runMigration(['--check', '--only=20261113_payment_expiry_status.php']) !== 1 || runMigration(['--apply', '--only=20261113_payment_expiry_status.php']) !== 1 || $db->query('SELECT payment_status FROM payments LIMIT 1')->fetchColumn() !== '3') throw new RuntimeException('Unexpected payment status definition was accepted');
$db->exec("ALTER TABLE payments MODIFY payment_status ENUM('1','2','3','4') NOT NULL DEFAULT '1'");
$db->exec("ALTER TABLE payments MODIFY payment_status ENUM('1','2','3') NOT NULL DEFAULT '1'");
$sqlMode = $db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
$db->exec("SET SESSION sql_mode=''");
$db->exec("INSERT INTO payments (payment_method,payment_amount,payment_status) VALUES (99,1,'invalid')");
$restoreMode = $db->prepare('SET SESSION sql_mode=:mode'); $restoreMode->execute(['mode' => $sqlMode]);
if (runMigration(['--apply', '--only=20261113_payment_expiry_status.php']) !== 1 || (int)$db->query("SELECT COUNT(*) FROM payments WHERE payment_method=99 AND payment_status=''")->fetchColumn() !== 1) throw new RuntimeException('Invalid legacy payment status was not preserved for reconciliation');
$db->exec('DELETE FROM payments WHERE payment_method=99');
if (runMigration(['--apply', '--only=20261113_payment_expiry_status.php']) !== 0) throw new RuntimeException('Payment status upgrade failed after reconciliation');
if ($db->query('SELECT bonus_type FROM payments_bonus LIMIT 1')->fetchColumn() !== '2') throw new RuntimeException('Existing bonus did not retain percentage semantics');
$db->exec("ALTER TABLE payments_bonus MODIFY bonus_type TINYINT(1) NOT NULL DEFAULT 2 COMMENT 'legacy bonus type'");
$db->exec('INSERT INTO payments_bonus (bonus_method,bonus_from,bonus_amount,bonus_type) VALUES (44,0,5,1)');
if (runMigration(['--check', '--only=payments_bonus_bonus_type.php']) !== 1 || runMigration(['--apply', '--only=payments_bonus_bonus_type.php']) !== 0) throw new RuntimeException('Legacy bonus type did not upgrade');
$bonusTypes = $db->query('SELECT bonus_type FROM payments_bonus ORDER BY bonus_id')->fetchAll(PDO::FETCH_COLUMN);
if ($bonusTypes !== ['2','1']) throw new RuntimeException('Bonus types changed during upgrade');
$db->exec('ALTER TABLE payments_bonus MODIFY bonus_type TINYINT(1) NOT NULL DEFAULT 2');
$db->exec('UPDATE payments_bonus SET bonus_type=3 WHERE bonus_method=44');
if (runMigration(['--apply', '--only=payments_bonus_bonus_type.php']) !== 1 || (int)$db->query('SELECT bonus_type FROM payments_bonus WHERE bonus_method=44')->fetchColumn() !== 3) throw new RuntimeException('Invalid bonus type was not preserved for reconciliation');
$db->exec('UPDATE payments_bonus SET bonus_type=1 WHERE bonus_method=44');
if (runMigration(['--apply', '--only=payments_bonus_bonus_type.php']) !== 0) throw new RuntimeException('Bonus type upgrade failed after reconciliation');
if (runMigration(['--check']) !== 0) throw new RuntimeException('Final migration check failed');
echo "Migration integration checks passed\n";
