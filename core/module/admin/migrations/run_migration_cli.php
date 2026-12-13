<?php
/** Explicit, isolated-process migration runner. No migration executes in --check. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/index_cleanup_helpers.php';
require_once __DIR__ . '/20260713_rounding_and_dripfeed_settings_001.php';
function orderMoneyColumnsReady(PDO $conn): bool
{
    $query = $conn->query("SELECT COLUMN_NAME, DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME IN ('api_charge','api_currencycharge','order_charge','order_profit','dripfeed_totalcharges')");
    $columns = $query->fetchAll(PDO::FETCH_ASSOC);
    if (count($columns) !== 5) return false;
    foreach ($columns as $column) {
        if (strtolower($column['DATA_TYPE']) !== 'decimal' || (int) $column['NUMERIC_PRECISION'] !== 20 || (int) $column['NUMERIC_SCALE'] !== 8) return false;
    }
    return true;
}
function walletMoneyColumnsReady(PDO $conn): bool
{
    $q = $conn->query("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='clients' AND COLUMN_NAME IN ('balance','spent','debit_limit')) OR (TABLE_NAME='services' AND COLUMN_NAME='service_price'))");
    $columns = $q->fetchAll(PDO::FETCH_ASSOC);
    if (count($columns) !== 4) return false;
    foreach ($columns as $column) {
        if (strtolower($column['DATA_TYPE']) !== 'decimal' || (int)$column['NUMERIC_PRECISION'] !== 20 || (int)$column['NUMERIC_SCALE'] !== 8) return false;
    }
    return true;
}
function migrationPostconditions(PDO $conn, string $file, array $spec): bool
{
    foreach ($spec['columns'] as $column) {
        [$table, $col] = explode('.', $column, 2);
        $q = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column');
        $q->execute(['table' => $table, 'column' => $col]);
        if (!$q->fetchColumn()) return false;
    }
    if ($file === '20261109_auth_token_expiry_001.php') {
        require_once __DIR__ . '/20261109_auth_token_expiry_001.php';
        return authExpiryReady($conn);
    }
    if ($file === '20260713_rounding_and_dripfeed_settings_001.php') return roundingSettingsReady($conn);
    if ($file === '20261115_payment_method_audit.php') return paymentMethodVisibilityReady($conn) && paymentMethodAuditReady($conn);
    // These two postconditions read method_visible, which a later migration may
    // not have added yet: report "missing" instead of aborting --check.
    if (in_array($file, ['20260713_retire_perfectmoney_001.php', '20261109_disable_2checkout_004.php'], true)) {
        $q = $conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_methods' AND COLUMN_NAME='method_visible'");
        if ((int) $q->fetchColumn() === 0) return false;
    }
    if ($file === '20260713_retire_perfectmoney_001.php') {
        return (int) $conn->query("SELECT COUNT(*) FROM payment_methods WHERE LOWER(method_get)='perfectmoney' AND (COALESCE(method_type,0)<>1 OR COALESCE(method_visible,1)<>0)")->fetchColumn() === 0;
    }
    if ($file === '20261109_disable_2checkout_004.php') {
        return (int) $conn->query("SELECT COUNT(*) FROM payment_methods WHERE method_get='2checkout' AND (method_type<>1 OR COALESCE(method_visible,1)<>0)")->fetchColumn() === 0;
    }
    if ($file === '20261109_gateway_binding_003.php') {
        return gatewaySnapshotColumnsReady($conn) && indexMatches($conn, 'payments', 'uq_payment_gateway_object', ['payment_method', 'payment_gateway_object_id'], true);
    }
    if ($file === '20261109_backend_outbox_007.php') {
        return indexMatches($conn, 'backend_outbox', 'uq_outbox_event', ['event_key'], true)
            && indexMatches($conn, 'referral_awards', 'PRIMARY', ['source_payment_id'], true);
    }
    if ($file === '20261110_clients_apikey_index_009.php') {
        return indexMatches($conn, 'clients', 'idx_clients_apikey', ['apikey'], false, [40]);
    }
    if ($file === '20261113_order_request_integrity.php') {
        return orderRequestColumnsReady($conn) && indexMatches($conn, 'orders', 'uq_orders_client_request_key', ['client_id', 'order_request_key'], true);
    }
    if ($file === '20261113_client_price_integrity.php') {
        return clientPriceKeyColumnsReady($conn) && indexMatches($conn, 'clients_price', 'uq_clients_price_client_service', ['client_id', 'service_id'], true);
    }
    if ($file === '20261113_payment_expiry_status.php') return paymentStatusReady($conn);
    if ($file === '20261121_wallet_credit_guard.php') {
        require_once __DIR__ . '/20261121_wallet_credit_guard.php';
        return walletGuardReady($conn);
    }
    if ($file === '20261120_child_panel_claim.php') {
        require_once __DIR__ . '/20261120_child_panel_claim.php';
        return childPanelClaimReady($conn);
    }
    if ($file === '20261201_child_panel_tenancy.php') {
        require_once __DIR__ . '/20261201_child_panel_tenancy.php';
        return childPanelTenancyReady($conn);
    }
    if ($file === '20261204_coupon_lifecycle.php') {
        require_once __DIR__ . '/20261204_coupon_lifecycle.php';
        return couponLifecycleReady($conn);
    }
    if ($file === '20261205_coupon_redemption_unique.php') {
        require_once __DIR__ . '/20261205_coupon_redemption_unique.php';
        return couponRedemptionUniqueReady($conn);
    }
    if ($file === '20261206_orders_child_uniq_strict.php') {
        require_once __DIR__ . '/20261206_orders_child_uniq_strict.php';
        return ordersChildUniqReady($conn);
    }
    if ($file === '20261203_blog_urls.php') return indexMatches($conn, 'blogs', 'uq_blogs_url', ['url'], true);
    if ($file === '20261202_ai_blog.php') {
        require_once __DIR__ . '/20261202_ai_blog.php';
        return aiBlogTablesReady($conn);
    }
    if ($file === '20261119_core_modules.php') {
        require_once __DIR__ . '/20261119_core_modules.php';
        return coreModulesReady($conn);
    }
    if ($file === '20261118_optional_modules.php') {
        require_once __DIR__ . '/20261118_optional_modules.php';
        return optionalModulesReady($conn);
    }
    if ($file === '20261117_import_jobs.php') {
        require_once __DIR__ . '/20261117_import_jobs.php';
        return importJobsReady($conn);
    }
    if ($file === 'payments_bonus_bonus_type.php') return paymentBonusTypeReady($conn);
    if ($file === '20261114_client_price_decimal.php') {
        return (int)$conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clients_price' AND COLUMN_NAME='service_price' AND DATA_TYPE='decimal' AND NUMERIC_PRECISION=20 AND NUMERIC_SCALE=8")->fetchColumn() === 1;
    }
    if ($file === '20261109_builder_version_011.php') {
        require_once __DIR__ . '/../../../lib/theme_builder_validator.php';
        require_once __DIR__ . '/../../../lib/theme_builder_schema.php';
        return builderLayoutIndexesReady($conn) && themeBuilderSchemaStatus($conn)['ready'];
    }
    if ($file === '20261112_order_money_decimal.php') return orderMoneyColumnsReady($conn);
    if ($file === '20261116_order_counter_integers.php') return orderCounterColumnsReady($conn);
    if ($file === '20261112_wallet_money_decimal.php') return walletMoneyColumnsReady($conn);
    if ($file === '20261112_remove_duplicate_indexes.php') return !redundantIndexesPresent($conn);
    return true;
}
$registry = require __DIR__ . '/migration_registry.php';
$args = array_slice($argv, 1);
$mode = array_shift($args);
$child = $mode === '--internal-child';
if (!in_array($mode, ['--check', '--apply', '--internal-child'], true)) {
    fwrite(STDERR, "Usage: php run_migration_cli.php --check|--apply [--only=registered-basename]\n"); exit(2);
}
$only = null;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--only=') && $only === null) $only = substr($arg, 7);
    else { fwrite(STDERR, "Invalid argument.\n"); exit(2); }
}
if (($child && $only === null) || ($only !== null && !isset($registry[$only]))) {
    fwrite(STDERR, "Unknown migration.\n"); exit(2);
}
if (!$child) {
    $appRoot = dirname(__DIR__, 4);
    $inventoryLibrary = $appRoot . '/tools/migration_inventory_lib.php';
    if (!is_file($inventoryLibrary)) $inventoryLibrary = dirname($appRoot) . '/tools/migration_inventory_lib.php';
    require_once $inventoryLibrary;
    $inventory = require __DIR__ . '/migration_inventory.php';
    $inventoryProblems = migrationInventoryProblems(__DIR__, $registry, $inventory);
    if ($inventoryProblems) {
        fwrite(STDERR, "Migration inventory failed:\n - " . implode("\n - ", $inventoryProblems) . "\n");
        exit(2);
    }
}
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $field) {
    if (getenv($field) === false || ($field !== 'DB_PASS' && getenv($field) === '')) {
        fwrite(STDERR, "Explicit database environment is required.\n"); exit(2);
    }
}
try {
    $host = getenv('DB_HOST'); $name = getenv('DB_NAME');
    if (strpbrk($host . $name, ";\r\n") !== false) throw new RuntimeException('Invalid database configuration.');
    $conn = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", getenv('DB_USER'), getenv('DB_PASS'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($child) {
        require_once __DIR__ . '/' . $only;
        $function = 'migration_' . pathinfo($only, PATHINFO_FILENAME);
        if (!function_exists($function)) throw new RuntimeException('Registered migration function missing.');
        $function($conn); exit(0);
    }
    $lock = $conn->prepare('SELECT GET_LOCK(:name, 10)');
    $lockName = 'rp_migrate_' . substr(hash('sha256', $name), 0, 40);
    $lock->execute(['name' => $lockName]);
    if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Migration lock unavailable.');
    try {
        $tableExists = (bool) $conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'")->fetchColumn();
        if ($mode === '--apply' && !$tableExists) {
            $conn->exec('CREATE TABLE schema_migrations (id INT AUTO_INCREMENT PRIMARY KEY, migration_name VARCHAR(255) NOT NULL UNIQUE, executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $tableExists = true;
        }
        $selected = $only === null ? $registry : [$only => $registry[$only]];
        $missing = false;
        foreach ($selected as $file => $spec) {
            $recorded = false;
            if ($tableExists) {
                $q = $conn->prepare('SELECT 1 FROM schema_migrations WHERE migration_name=:name');
                $q->execute(['name' => $file]); $recorded = (bool) $q->fetchColumn();
            }
            $postconditions = migrationPostconditions($conn, $file, $spec);
            if ($mode === '--check') {
                printf("%s: %s, schema %s\n", $file, $recorded ? 'recorded' : 'unrecorded', $postconditions ? 'satisfied' : 'missing');
                if (!$recorded || !$postconditions) $missing = true;
                continue;
            }
            if ($recorded && $postconditions) { echo "Already applied: {$file}\n"; continue; }
            $pipes = [];
            $proc = proc_open([PHP_BINARY, __FILE__, '--internal-child', '--only=' . $file], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 4));
            if (!is_resource($proc)) throw new RuntimeException('Could not start migration child.');
            fclose($pipes[0]); stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
            $output = ''; $errors = ''; $start = microtime(true); $code = null;
            do {
                $output .= stream_get_contents($pipes[1]); $errors .= stream_get_contents($pipes[2]);
                if (strlen($output) + strlen($errors) > 1048576 || microtime(true) - $start > 120) {
                    proc_terminate($proc); $status = proc_get_status($proc); $code = 1; break;
                }
                $status = proc_get_status($proc);
                if (!$status['running']) { $code = $status['exitcode']; break; }
                usleep(50000);
            } while (true);
            $output .= stream_get_contents($pipes[1]); $errors .= stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
            if ($code !== 0) throw new RuntimeException("Migration child failed: {$file}. " . trim($errors));
            // Apply and check use exactly the same complete postconditions.
            if (!migrationPostconditions($conn, $file, $spec)) {
                throw new RuntimeException("Migration postcondition failed: {$file}");
            }
            if (!$recorded) {
                $q = $conn->prepare('INSERT INTO schema_migrations (migration_name) VALUES (:name)');
                $q->execute(['name' => $file]);
            }
            echo "Applied: {$file}\n";
        }
        if ($missing) exit(1);
    } finally {
        $q = $conn->prepare('SELECT RELEASE_LOCK(:name)'); $q->execute(['name' => $lockName]);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n"); exit(1);
}
