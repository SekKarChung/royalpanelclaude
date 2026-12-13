<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/project_paths.php';
$appRoot = royalpanelApplicationRoot();
require_once $appRoot . '/core/module/admin/migrations/index_cleanup_helpers.php';
$required = [
    'request_buckets' => ['bucket_key', 'tokens', 'updated_at', 'expires_at'],
    'clients' => ['remember_token_hash', 'remember_token_expires', 'auth_version', 'referral', 'referral_code', 'apikey', 'balance', 'spent', 'debit_limit', 'balance_type', 'client_type', 'builder_role'],
    'reset_log' => ['created_at'],
    'verify_log' => ['created_at'],
    'payments' => ['payment_gateway_txn_id', 'payment_requested_amount', 'payment_fee_amount', 'payment_charged_amount', 'payment_gateway_amount', 'payment_currency', 'payment_gateway_currency', 'payment_exchange_rate', 'payment_bonus_amount', 'payment_gateway_object_id', 'payment_credit_base', 'payment_bonus_base', 'payment_base_currency', 'payment_expected_minor'],
    'orders' => ['order_request_key', 'order_url_norm', 'order_create', 'order_status', 'order_charge', 'order_profit', 'api_charge', 'api_currencycharge', 'dripfeed_totalcharges'],
    'services' => ['service_price'],
    'theme_builder_theme_settings' => ['brand_logo_draft', 'brand_favicon_draft'],
    'theme_builder_activity' => ['id', 'client_id', 'action', 'created_at'],
    'settings' => ['ser_sync_request', 'referral', 'ref_bonus', 'otp'],
    'import_jobs' => ['id', 'provider_id', 'admin_id', 'status', 'total_services', 'success_count', 'error_count', 'skipped_count', 'last_processed_index', 'error_summary', 'started_at', 'completed_at', 'created_at'],
    'backend_outbox' => ['event_key'],
    'referral_awards' => ['source_payment_id'],
    'schema_migrations' => ['migration_name'],
    'rate_limits' => ['ip_address', 'request_count', 'last_request'],
];
// Every table and column in the checked-in baseline is part of the release
// contract. Historical migrations cannot be blindly replayed: some mutate
// data or contact external services. Detect missing baseline structure instead.
$baseline = file_get_contents($appRoot . '/db/schema.sql');
if ($baseline === false || !preg_match_all('/^CREATE TABLE IF NOT EXISTS `([^`]+)`\s*\((.*?)^\) ENGINE=/ms', $baseline, $tables, PREG_SET_ORDER)) {
    fwrite(STDERR, "Unable to read the base schema contract\n");
    exit(2);
}
foreach ($tables as $table) {
    if (!preg_match_all('/^\s*`([^`]+)`\s+/m', $table[2], $columnNames) || !$columnNames[1]) {
        fwrite(STDERR, "Unable to read baseline columns for {$table[1]}\n");
        exit(2);
    }
    $required[$table[1]] = array_values(array_unique(array_merge($required[$table[1]] ?? [], $columnNames[1])));
}
foreach (['DB_HOST', 'DB_NAME', 'DB_USER'] as $field) {
    if (getenv($field) === false || getenv($field) === '') {
        fwrite(STDERR, "$field must be set\n");
        exit(2);
    }
}
$conn = new PDO(
    'mysql:host=' . getenv('DB_HOST') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
    (string) getenv('DB_USER'),
    (string) (getenv('DB_PASS') === false ? '' : getenv('DB_PASS')),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$problems = [];
require_once $appRoot . '/core/module/admin/migrations/20261109_auth_token_expiry_001.php';
if (!authExpiryReady($conn)) $problems[] = 'reset and verification logs require automatic creation timestamps';
require_once $appRoot . '/core/module/admin/migrations/20261121_wallet_credit_guard.php';
if (!walletGuardReady($conn)) $problems[] = 'clients wallet credit guard is missing or incompatible';
require_once $appRoot . '/core/module/admin/migrations/20261120_child_panel_claim.php';
if (!childPanelClaimReady($conn)) $problems[] = 'child_panels.panel_domain_claim must support a unique full-length hostname';
else {
    require_once $appRoot . '/core/lib/child_panel_claim_audit.php';
    $claimAudit = childPanelClaimAudit($conn);
    if (!childPanelClaimAuditClean($claimAudit)) {
        $sampleIds = implode(',', $claimAudit['sample_ids']);
        unset($claimAudit['sample_ids']);
        $problems[] = 'child-panel claim integrity requires review: ' . json_encode($claimAudit) . '; sample row IDs: ' . $sampleIds;
    }
}
$tableEngine = $conn->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:t AND TABLE_TYPE=\'BASE TABLE\'');
$columns = $conn->prepare('SELECT COLUMN_NAME, DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
$fixedMoney = ['clients' => ['balance', 'spent', 'debit_limit'], 'services' => ['service_price'], 'clients_price' => ['service_price'], 'orders' => ['order_charge', 'order_profit', 'api_charge', 'api_currencycharge', 'dripfeed_totalcharges']];
foreach ($required as $table => $names) {
    $tableEngine->execute(['t' => $table]);
    $engine = $tableEngine->fetchColumn();
    if ($engine === false || strcasecmp((string)$engine, 'InnoDB') !== 0) $problems[] = "$table must use InnoDB for transactional integrity";
    $columns->execute(['t' => $table]);
    $have = [];
    foreach ($columns->fetchAll() as $row) {
        $have[$row['COLUMN_NAME']] = $row;
    }
    if (!$have) {
        $problems[] = "missing table $table";
        continue;
    }
    foreach ($names as $name) {
        if (!isset($have[$name])) {
            $problems[] = "missing column $table.$name";
        }
    }
    foreach ($fixedMoney[$table] ?? [] as $name) {
        if (!isset($have[$name])) continue;
        $column = $have[$name];
        if (strtolower($column['DATA_TYPE']) !== 'decimal' || (int)$column['NUMERIC_PRECISION'] !== 20 || (int)$column['NUMERIC_SCALE'] !== 8) {
            $problems[] = "$table.$name must be DECIMAL(20,8)";
        }
    }
}
// Payment amounts use provider-facing precisions that differ from wallet precision.
$paymentDecimals = [
    'client_balance' => [15,2], 'payment_amount' => [15,2],
    'payment_requested_amount' => [15,2], 'payment_fee_amount' => [15,2],
    'payment_charged_amount' => [15,2], 'payment_bonus_amount' => [15,2],
    'payment_gateway_amount' => [18,4], 'payment_exchange_rate' => [18,8],
];
$columns->execute(['t' => 'payments']);
$paymentColumns = [];
foreach ($columns->fetchAll() as $row) $paymentColumns[$row['COLUMN_NAME']] = $row;
foreach ($paymentDecimals as $name => [$precision, $scale]) {
    $column = $paymentColumns[$name] ?? null;
    if ($column === null || strtolower($column['DATA_TYPE']) !== 'decimal' || (int)$column['NUMERIC_PRECISION'] !== $precision || (int)$column['NUMERIC_SCALE'] !== $scale) {
        $problems[] = "payments.$name must be DECIMAL($precision,$scale)";
    }
}
$indexes = [
    ['payments', 'uq_payment_gateway_object', 0, ['payment_method', 'payment_gateway_object_id']],
    ['payments', 'payment_gateway_txn_id', 0, ['payment_gateway_txn_id']],
    ['payments', 'payment_privatecode', 0, ['payment_privatecode']],
    ['backend_outbox', 'uq_outbox_event', 0, ['event_key']],
    ['orders', 'uq_orders_client_request_key', 0, ['client_id', 'order_request_key']],
    ['scheduled_orders', 'uq_scheduled_orders_client_request', 0, ['client_id', 'request_key']],
    ['clients_price', 'uq_clients_price_client_service', 0, ['client_id', 'service_id']],
    ['child_panels', 'uq_child_panels_domain_claim', 0, ['panel_domain_claim']],
    ['child_panels', 'uq_child_panels_client_request', 0, ['client_id', 'request_key']],
    ['clients', 'idx_clients_apikey', 1, ['apikey']],
];
foreach ($indexes as [$table, $index, $nonUnique, $expectedColumns]) {
    $prefixes = $index === 'idx_clients_apikey' ? [40] : [];
    if (!indexMatches($conn, $table, $index, $expectedColumns, $nonUnique === 0, $prefixes)) {
        $problems[] = "missing or incorrect index $table.$index";
    }
}
if ((int)$conn->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='scheduled_orders' AND ((COLUMN_NAME='client_id' AND IS_NULLABLE='NO') OR (COLUMN_NAME='request_key' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=64 AND IS_NULLABLE='NO') OR (COLUMN_NAME='expected_charge' AND DATA_TYPE='decimal' AND NUMERIC_PRECISION=18 AND NUMERIC_SCALE=8 AND IS_NULLABLE='NO'))")->fetchColumn() !== 3) $problems[] = 'scheduled_orders request key or expected charge has an incorrect definition';
if ((int)$conn->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('pending','processing','inprogress') AND TRIM(COALESCE(order_url,''))<>'' AND (order_url_norm IS NULL OR order_url_norm='')")->fetchColumn() > 0) $problems[] = 'active orders are missing normalized links; run tools/backfill_active_order_links.php --check';
if (!builderLayoutIndexesReady($conn)) $problems[] = 'builder draft, publication, or history unique indexes are missing or incompatible';
if (!paymentMethodVisibilityReady($conn) || !paymentMethodAuditReady($conn)) $problems[] = 'payment method visibility or audit schema is incompatible';
if (!gatewaySnapshotColumnsReady($conn)) $problems[] = 'payments gateway snapshot columns have incorrect definitions';
if (!orderCounterColumnsReady($conn)) $problems[] = 'orders counters must use BIGINT';
if (!orderRequestColumnsReady($conn)) $problems[] = 'orders request key columns have an incorrect definition';
if (!clientPriceKeyColumnsReady($conn)) $problems[] = 'clients_price key columns are missing or nullable';
if (!paymentStatusReady($conn)) $problems[] = 'payments.payment_status must support the expected expiry status';
if (!paymentBonusTypeReady($conn)) $problems[] = 'payments_bonus.bonus_type has an invalid definition or value';
require_once $appRoot . '/core/module/admin/migrations/20261206_orders_child_uniq_strict.php';
if (!ordersChildUniqReady($conn)) $problems[] = 'orders.idx_child_uniq is missing or fails under strict SQL mode; run migration 20261206_orders_child_uniq_strict.php';
if ($problems) {
    fwrite(STDERR, "SCHEMA CHECK FAILED:\n - " . implode("\n - ", $problems) . "\n");
    exit(1);
}
echo "Schema check passed\n";
