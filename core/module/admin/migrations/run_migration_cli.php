<?php
/** Explicit, isolated-process migration runner. No migration executes in --check. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$registry = [
    '20261109_auth_token_expiry_001.php' => ['mode' => 'function', 'columns' => ['reset_log.created_at', 'verify_log.created_at']],
    '20261109_remember_tokens_002.php' => ['mode' => 'function', 'columns' => ['clients.remember_token_hash', 'clients.remember_token_expires', 'clients.auth_version']],
    '20261109_cron_sync_request_001.php' => ['mode' => 'function', 'columns' => ['settings.ser_sync_request']],
    '20261109_gateway_binding_003.php' => ['mode' => 'function', 'columns' => ['payments.payment_gateway_object_id', 'payments.payment_credit_base', 'payments.payment_bonus_base', 'payments.payment_base_currency', 'payments.payment_expected_minor']],
    '20261109_backend_outbox_007.php' => ['mode' => 'function', 'columns' => ['backend_outbox.id', 'referral_awards.source_payment_id']],
    '20261109_disable_2checkout_004.php' => ['mode' => 'function', 'columns' => []],
    '20261110_money_decimal_008.php' => ['mode' => 'function', 'columns' => []],
    '20261110_clients_apikey_index_009.php' => ['mode' => 'function', 'columns' => []],
];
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
        require __DIR__ . '/' . $only;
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
            $postconditions = true;
            foreach ($spec['columns'] as $column) {
                [$table, $col] = explode('.', $column, 2);
                $q = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column');
                $q->execute(['table' => $table, 'column' => $col]);
                if (!$q->fetchColumn()) $postconditions = false;
            }
            if ($file === '20261109_disable_2checkout_004.php') {
                $q = $conn->query("SELECT COUNT(*) FROM payment_methods WHERE method_get='2checkout' AND (method_type<>1 OR COALESCE(method_visible,1)<>0)");
                $postconditions = (int) $q->fetchColumn() === 0;
            }
            if ($file === '20261109_gateway_binding_003.php' && $postconditions) {
                $q = $conn->query("SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND INDEX_NAME='uq_payment_gateway_object' AND NON_UNIQUE=0");
                $postconditions = (int) $q->fetchColumn() === 1;
            }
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
            if ($code !== 0) throw new RuntimeException("Migration child failed: {$file}");
            // Verify schema/data after the child exits before recording success.
            foreach ($spec['columns'] as $column) {
                [$table, $col] = explode('.', $column, 2);
                $q = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column');
                $q->execute(['table' => $table, 'column' => $col]);
                if (!$q->fetchColumn()) throw new RuntimeException("Migration postcondition failed: {$file}");
            }
            if ($file === '20261109_gateway_binding_003.php') {
                $q = $conn->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND INDEX_NAME='uq_payment_gateway_object' AND NON_UNIQUE=0");
                if ((int) $q->fetchColumn() !== 2) throw new RuntimeException('Gateway index postcondition failed.');
            }
            if ($file === '20261109_disable_2checkout_004.php' && (int) $conn->query("SELECT COUNT(*) FROM payment_methods WHERE method_get='2checkout' AND (method_type<>1 OR COALESCE(method_visible,1)<>0)")->fetchColumn() !== 0) throw new RuntimeException('2Checkout postcondition failed.');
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
