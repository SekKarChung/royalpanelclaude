<?php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$required = [
    'clients' => ['remember_token_hash', 'remember_token_expires', 'auth_version', 'referral', 'referral_code', 'apikey', 'balance', 'spent', 'debit_limit', 'balance_type', 'client_type'],
    'reset_log' => ['created_at'],
    'verify_log' => ['created_at'],
    'payments' => ['payment_gateway_txn_id', 'payment_requested_amount', 'payment_fee_amount', 'payment_charged_amount', 'payment_gateway_amount', 'payment_currency', 'payment_gateway_currency', 'payment_exchange_rate', 'payment_bonus_amount', 'payment_gateway_object_id', 'payment_credit_base', 'payment_bonus_base', 'payment_base_currency', 'payment_expected_minor'],
    'orders' => ['order_request_key', 'order_url_norm', 'order_create', 'order_status', 'order_charge'],
    'settings' => ['ser_sync_request', 'referral', 'ref_bonus', 'otp'],
    'backend_outbox' => ['event_key'],
    'referral_awards' => ['source_payment_id'],
    'schema_migrations' => ['migration_name'],
    'rate_limits' => ['ip_address', 'request_count', 'last_request'],
];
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
$columns = $conn->prepare('SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
foreach ($required as $table => $names) {
    $columns->execute(['t' => $table]);
    $have = [];
    foreach ($columns->fetchAll() as $row) {
        $have[$row['COLUMN_NAME']] = strtolower((string) $row['DATA_TYPE']);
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
    if ($table === 'clients' && isset($have['balance']) && in_array($have['balance'], ['double', 'float'], true)) {
        $problems[] = 'clients.balance is still floating point (run 20261110_money_decimal_008)';
    }
}
$indexes = ['payments' => 'uq_payment_gateway_object', 'backend_outbox' => 'uq_outbox_event', 'clients' => 'idx_clients_apikey'];
$statement = $conn->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i');
foreach ($indexes as $table => $index) {
    $statement->execute(['t' => $table, 'i' => $index]);
    if (!(int) $statement->fetchColumn()) {
        $problems[] = "missing index $table.$index";
    }
}
if ($problems) {
    fwrite(STDERR, "SCHEMA CHECK FAILED:\n - " . implode("\n - ", $problems) . "\n");
    exit(1);
}
echo "Schema check passed\n";
