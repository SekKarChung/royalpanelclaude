<?php
declare(strict_types=1);
/**
 * Automatic child-panel installation and monthly billing.
 *
 * Runs only from the main panel's scheduler. Creating databases and MySQL
 * accounts needs a privileged account (CHILD_PANEL_DB_ADMIN_USER/PASS) that
 * the web application never receives.
 */
require_once __DIR__ . '/tenant.php';
require_once __DIR__ . '/install.php';
require_once __DIR__ . '/child_panel_purchase.php';

const CHILD_PANEL_MAX_PROVISION_ATTEMPTS = 5;
/** Tables copied from the main panel so a new child panel is usable at once. */
const CHILD_PANEL_SEED_TABLES = ['ticket_subjects', 'pages', 'menu', 'menus', 'payment_methods'];
/** Payment-method settings that are not credentials and may be copied. */
const CHILD_PANEL_PAYMENT_PUBLIC_KEYS = ['name', 'min', 'max', 'fee', 'currency'];

function childPanelProvisionConfigured(): bool
{
    $user = getenv('CHILD_PANEL_DB_ADMIN_USER');
    return is_string($user) && $user !== '' && getenv('CHILD_PANEL_DB_ADMIN_PASS') !== false;
}

function childPanelProvisionAdminConnection(array $mainDb, ?string $database = null): PDO
{
    if (!childPanelProvisionConfigured()) {
        throw new RuntimeException('CHILD_PANEL_DB_ADMIN_USER and CHILD_PANEL_DB_ADMIN_PASS are not configured.');
    }
    if (strpbrk((string) $mainDb['host'], ";\r\n") !== false) throw new RuntimeException('Invalid database host.');
    $dsn = 'mysql:host=' . $mainDb['host'] . ';charset=utf8mb4';
    if ($database !== null) {
        if (!royalpanelTenantIdentifierIsSafe($database, 64)) throw new RuntimeException('Invalid database name.');
        $dsn .= ';dbname=' . $database;
    }
    return new PDO($dsn, (string) getenv('CHILD_PANEL_DB_ADMIN_USER'), (string) getenv('CHILD_PANEL_DB_ADMIN_PASS'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/** Split the checked-in schema dump into single statements. */
function childPanelProvisionSplitSql(string $sql): array
{
    $statements = [];
    $buffer = '';
    foreach (preg_split('/\r\n|\n|\r/', $sql) as $line) {
        if ($buffer === '' && (trim($line) === '' || str_starts_with(ltrim($line), '--'))) continue;
        $buffer .= $line . "\n";
        if (str_ends_with(rtrim($line), ';')) {
            $statements[] = rtrim(rtrim($buffer), ';');
            $buffer = '';
        }
    }
    if (trim($buffer) !== '') $statements[] = trim($buffer);
    return $statements;
}

/** Admin login accepted by the installer; the order form historically allowed dots. */
function childPanelProvisionAdminUsername(string $username): string
{
    return str_replace('.', '_', $username);
}

/** Remove credentials from a copied payment-method settings blob. */
function childPanelProvisionSanitizePaymentExtras(string $extras): string
{
    $decoded = json_decode($extras, true);
    if (!is_array($decoded)) return '';
    $clean = static function (array $node) use (&$clean): array {
        foreach ($node as $key => $value) {
            if (is_array($value)) $node[$key] = $clean($value);
            elseif (!in_array((string) $key, CHILD_PANEL_PAYMENT_PUBLIC_KEYS, true)) $node[$key] = '';
        }
        return $node;
    };
    return (string) json_encode($clean($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Copy one table using only the columns both databases have, in a fixed order. */
function childPanelProvisionCopyTable(PDO $admin, string $mainDbName, string $childDbName, string $table): int
{
    $q = $admin->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :s AND TABLE_NAME = :t ORDER BY ORDINAL_POSITION');
    $q->execute(['s' => $mainDbName, 't' => $table]);
    $mainColumns = $q->fetchAll(PDO::FETCH_COLUMN);
    $q->execute(['s' => $childDbName, 't' => $table]);
    $common = array_values(array_intersect($q->fetchAll(PDO::FETCH_COLUMN), $mainColumns));
    if (!$common) return 0;
    foreach ($common as $column) {
        if (!royalpanelTenantIdentifierIsSafe((string) $column, 64)) throw new RuntimeException("Unsafe column name in {$table}.");
    }
    $list = '`' . implode('`,`', $common) . '`';
    return (int) $admin->exec("INSERT INTO `{$childDbName}`.`{$table}` ({$list}) SELECT {$list} FROM `{$mainDbName}`.`{$table}`");
}

/**
 * Apply every registered migration to a freshly loaded child database with the
 * same CLI runner an operator uses (schema.sql alone is not the current schema),
 * then confirm each one is recorded. Throws if any migration fails.
 */
function childPanelProvisionRunMigrations(array $mainDb, string $dbName, array $migrationNames, int $timeout = 900): void
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('Child panels can only be installed from the CLI scheduler.');
    $runner = dirname(__DIR__) . '/module/admin/migrations/run_migration_cli.php';
    if (!is_file($runner)) throw new RuntimeException('Migration runner is missing.');

    $env = getenv();
    $env['DB_HOST'] = (string) $mainDb['host'];
    $env['DB_NAME'] = $dbName;
    $env['DB_USER'] = (string) getenv('CHILD_PANEL_DB_ADMIN_USER');
    $env['DB_PASS'] = (string) getenv('CHILD_PANEL_DB_ADMIN_PASS');

    // Files, not pipes: Windows ignores non-blocking pipes and a full pipe would hang.
    $outFile = tempnam(sys_get_temp_dir(), 'cpmig_out_');
    $errFile = tempnam(sys_get_temp_dir(), 'cpmig_err_');
    $proc = proc_open([PHP_BINARY, $runner, '--apply'], [0 => ['pipe', 'r'], 1 => ['file', $outFile, 'w'], 2 => ['file', $errFile, 'w']], $pipes, dirname(__DIR__, 2), $env);
    if (!is_resource($proc)) throw new RuntimeException('Could not start the migration runner.');
    fclose($pipes[0]);
    $deadline = microtime(true) + $timeout;
    $code = null;
    while (true) {
        $status = proc_get_status($proc);
        if (!$status['running']) { $code = (int) $status['exitcode']; break; }
        if (microtime(true) > $deadline) { proc_terminate($proc); $code = -1; break; }
        usleep(100000);
    }
    proc_close($proc);
    $errors = trim((string) @file_get_contents($errFile));
    @unlink($outFile);
    @unlink($errFile);
    if ($code !== 0) {
        throw new RuntimeException('Migrations failed on the new panel: ' . ($code === -1 ? 'timed out' : substr($errors, -200)));
    }

    $child = childPanelProvisionAdminConnection($mainDb, $dbName);
    $recorded = $child->query('SELECT migration_name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff($migrationNames, $recorded);
    if ($missing) throw new RuntimeException('Migrations not recorded on the new panel: ' . implode(', ', array_slice($missing, 0, 5)));
}

/**
 * Install one paid, pending child panel. Throws on failure; the caller
 * records the error and retries on a later run.
 */
function childPanelProvisionInstall(PDO $main, array $mainDb, array $panel, string $schemaSql, array $migrationNames): void
{
    $panelId = (int) $panel['id'];
    $dbName = royalpanelTenantDatabaseName((string) $mainDb['name'], $panelId);
    $dbUser = royalpanelTenantDatabaseUser($panelId);
    if (!royalpanelTenantIdentifierIsSafe($dbName, 64) || !royalpanelTenantIdentifierIsSafe($dbUser, 32)) {
        throw new RuntimeException('Could not derive safe database identifiers.');
    }
    $dbPass = bin2hex(random_bytes(24));

    $ownerQuery = $main->prepare('SELECT client_id, email, apikey FROM clients WHERE client_id = :id');
    $ownerQuery->execute(['id' => (int) $panel['client_id']]);
    $owner = $ownerQuery->fetch();
    if (!$owner) throw new RuntimeException('Panel owner account not found.');
    if (!filter_var((string) $owner['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Panel owner has no valid email address.');
    $apiKey = (string) $owner['apikey'];
    if ($apiKey === '') {
        $apiKey = bin2hex(random_bytes(32));
        $main->prepare('UPDATE clients SET apikey = :k WHERE client_id = :id')->execute(['k' => $apiKey, 'id' => (int) $owner['client_id']]);
    }
    $adminPassword = childPanelsDecryptCredential((string) $panel['panel_admin_password']);
    $adminUsername = childPanelProvisionAdminUsername((string) $panel['panel_admin_username']);
    $currency = strtoupper(trim((string) $panel['panel_currency']));
    $parentUrl = royalpanelTenantParentUrl();
    $siteName = $main->query('SELECT site_name FROM settings WHERE id = 1')->fetchColumn();

    $admin = childPanelProvisionAdminConnection($mainDb);
    // The names derive from this panel's id and the panel has never been
    // active, so anything left here is debris from an earlier failed attempt.
    $admin->exec("DROP DATABASE IF EXISTS `{$dbName}`");
    $admin->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $admin->exec("DROP USER IF EXISTS '{$dbUser}'@'%'");
    $admin->exec("CREATE USER '{$dbUser}'@'%' IDENTIFIED BY " . $admin->quote($dbPass));
    $admin->exec("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'%'");

    $child = childPanelProvisionAdminConnection($mainDb, $dbName);
    foreach (childPanelProvisionSplitSql($schemaSql) as $statement) {
        $child->exec($statement);
    }
    $child->exec('SET FOREIGN_KEY_CHECKS=1');
    // Bring the base schema up to date before any data goes in, exactly as a
    // fresh install does (schema.sql, then run_migration_cli.php --apply).
    childPanelProvisionRunMigrations($mainDb, $dbName, $migrationNames);
    $child->exec("SET time_zone = '" . date('P') . "'");

    installationBootstrap($child, (string) $owner['email'], $adminUsername, $adminPassword, $currency);

    $child->prepare("UPDATE settings SET site_name = :n, site_title = :t, panel_selling = 1, ticket_system = '2' WHERE id = 1")
        ->execute(['n' => (string) $panel['panel_domain'], 't' => (string) $panel['panel_domain']]);
    $child->exec('UPDATE modules SET status = 1 WHERE ajax_name = \'module_child\'');

    // The owner administers their own panel but cannot resell child panels.
    $accessRow = $child->query('SELECT client_id, access FROM clients ORDER BY client_id ASC LIMIT 1')->fetch();
    $access = json_decode((string) ($accessRow['access'] ?? '[]'), true);
    if (is_array($access)) {
        unset($access['child_panels']);
        $child->prepare('UPDATE clients SET access = :a WHERE client_id = :id')->execute(['a' => json_encode($access), 'id' => (int) $accessRow['client_id']]);
    }

    foreach (CHILD_PANEL_SEED_TABLES as $table) {
        if ((int) $child->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() === 0) {
            childPanelProvisionCopyTable($admin, (string) $mainDb['name'], $dbName, $table);
        }
    }
    $methods = $child->query('SELECT id, method_extras FROM payment_methods')->fetchAll();
    $methodUpdate = $child->prepare("UPDATE payment_methods SET method_extras = :e, method_type = '1' WHERE id = :id");
    foreach ($methods as $method) {
        $methodUpdate->execute(['e' => childPanelProvisionSanitizePaymentExtras((string) $method['method_extras']), 'id' => (int) $method['id']]);
    }

    $child->prepare("INSERT INTO service_api SET api_name = :name, api_key = :key, api_url = :url, api_limit = '0', min_balance = '0', api_type = '1', api_alert = '2'")
        ->execute(['name' => is_string($siteName) && $siteName !== '' ? $siteName : 'Main panel', 'key' => $apiKey, 'url' => $parentUrl . '/api/v2']);

    $activate = $main->prepare(
        "UPDATE child_panels
            SET panel_db_name = :db, panel_db_user = :user, panel_db_pass = :pass,
                panel_status = 'active', panel_provisioned_at = NOW(),
                panel_expires_at = DATE_ADD(NOW(), INTERVAL 1 MONTH),
                panel_provision_error = NULL
          WHERE id = :id AND panel_status = 'pending' AND panel_db_name IS NULL",
    );
    $activate->execute(['db' => $dbName, 'user' => $dbUser, 'pass' => childPanelsEncryptCredential($dbPass), 'id' => $panelId]);
    if ($activate->rowCount() !== 1) {
        throw new RuntimeException('Panel was changed while it was being installed.');
    }
}

/** Install every paid, pending panel. Returns [installed ids, failed id => message]. */
function childPanelProvisionPending(PDO $main, array $mainDb, string $schemaSql, array $migrationNames, int $limit = 5): array
{
    $pending = $main->prepare(
        "SELECT id, client_id, panel_domain, panel_currency, panel_admin_username, panel_admin_password
           FROM child_panels
          WHERE panel_status = 'pending' AND panel_db_name IS NULL AND panel_provision_attempts < :max
          ORDER BY id ASC LIMIT {$limit}",
    );
    $pending->execute(['max' => CHILD_PANEL_MAX_PROVISION_ATTEMPTS]);
    $installed = [];
    $failed = [];
    foreach ($pending->fetchAll() as $panel) {
        $main->prepare('UPDATE child_panels SET panel_provision_attempts = panel_provision_attempts + 1 WHERE id = :id')->execute(['id' => (int) $panel['id']]);
        try {
            childPanelProvisionInstall($main, $mainDb, $panel, $schemaSql, $migrationNames);
            $installed[] = (int) $panel['id'];
        } catch (Throwable $e) {
            $message = substr($e->getMessage(), 0, 250);
            $main->prepare('UPDATE child_panels SET panel_provision_error = :e WHERE id = :id')->execute(['e' => $message, 'id' => (int) $panel['id']]);
            $failed[(int) $panel['id']] = $message;
        }
    }
    return [$installed, $failed];
}

/**
 * Keep each child panel's provider row pointed at the owner's current API key,
 * so regenerating the key on the main panel does not break the child panel.
 */
function childPanelProvisionSyncApiKeys(PDO $main, array $mainDb): int
{
    $rows = $main->query(
        "SELECT cp.id, cp.panel_db_name, c.apikey
           FROM child_panels cp INNER JOIN clients c ON c.client_id = cp.client_id
          WHERE cp.panel_status = 'active' AND cp.panel_db_name IS NOT NULL AND c.apikey <> ''",
    )->fetchAll();
    $changed = 0;
    $prefix = royalpanelTenantParentUrl() . '/api/v2';
    foreach ($rows as $row) {
        try {
            $child = childPanelProvisionAdminConnection($mainDb, (string) $row['panel_db_name']);
            $update = $child->prepare('UPDATE service_api SET api_key = :k WHERE api_url = :u AND api_key <> :k2');
            $update->execute(['k' => (string) $row['apikey'], 'u' => $prefix, 'k2' => (string) $row['apikey']]);
            $changed += $update->rowCount();
        } catch (Throwable $e) {
            error_log('[child-panel] api key sync failed for panel ' . (int) $row['id'] . ': ' . $e->getMessage());
        }
    }
    return $changed;
}

/**
 * Monthly billing. Charges the owner's wallet when a panel's paid period
 * ends; an unpaid panel becomes "expired" (suspended) and is charged and
 * reactivated automatically once the wallet can cover the fee.
 * Returns ['renewed' => ids, 'suspended' => ids].
 */
function childPanelBillingRun(PDO $main, int $limit = 50): array
{
    $price = (string) (int) $main->query('SELECT panel_price FROM settings WHERE id = 1')->fetchColumn();
    $due = $main->prepare(
        "SELECT id, client_id, panel_status FROM child_panels
          WHERE panel_db_name IS NOT NULL AND panel_expires_at IS NOT NULL AND panel_expires_at <= NOW()
            AND panel_status IN ('active','expired')
          ORDER BY panel_expires_at ASC LIMIT {$limit}",
    );
    $due->execute();
    $result = ['renewed' => [], 'suspended' => []];
    foreach ($due->fetchAll() as $panel) {
        $panelId = (int) $panel['id'];
        $main->beginTransaction();
        try {
            // Same lock order as cancellation (panel row, then wallet) to avoid deadlocks.
            $lock = $main->prepare("SELECT panel_status, panel_expires_at <= NOW() AS due FROM child_panels WHERE id = :id FOR UPDATE");
            $lock->execute(['id' => $panelId]);
            $current = $lock->fetch();
            if (!$current || !in_array((string) $current['panel_status'], ['active', 'expired'], true) || (int) $current['due'] !== 1) {
                $main->rollBack();
                continue;
            }
            $wallet = childPanelPurchaseWallet($main, (int) $panel['client_id'], $price);
            if ($wallet['affordable'] && $wallet['within_limits']) {
                childPanelDebitPurchase($main, (int) $panel['client_id'], $price);
                $main->prepare("UPDATE child_panels SET panel_status = 'active', panel_expires_at = DATE_ADD(NOW(), INTERVAL 1 MONTH) WHERE id = :id")->execute(['id' => $panelId]);
                $main->prepare('INSERT INTO client_report SET client_id = :c, action = :a, report_ip = :ip, report_date = NOW()')
                    ->execute(['c' => (int) $panel['client_id'], 'a' => "{$price} balance charged for child panel #{$panelId} renewal.", 'ip' => 'system']);
                $result['renewed'][] = $panelId;
            } elseif ((string) $current['panel_status'] === 'active') {
                $main->prepare("UPDATE child_panels SET panel_status = 'expired' WHERE id = :id")->execute(['id' => $panelId]);
                $main->prepare('INSERT INTO client_report SET client_id = :c, action = :a, report_ip = :ip, report_date = NOW()')
                    ->execute(['c' => (int) $panel['client_id'], 'a' => "Child panel #{$panelId} suspended: balance too low for renewal.", 'ip' => 'system']);
                $result['suspended'][] = $panelId;
            }
            $main->commit();
        } catch (Throwable $e) {
            if ($main->inTransaction()) $main->rollBack();
            error_log('[child-panel] billing failed for panel ' . $panelId . ': ' . $e->getMessage());
        }
    }
    return $result;
}
