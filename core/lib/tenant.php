<?php
declare(strict_types=1);
/**
 * Child-panel tenancy.
 *
 * Every child panel runs from this same codebase with its own database and
 * its own MySQL user. The main panel database holds the registry
 * (child_panels). A request is mapped to a child either by its Host header
 * (web) or by the ROYALPANEL_TENANT_ID environment variable (cron/CLI).
 */
require_once __DIR__ . '/child_panels_page.php';

/** Lower-case host without port or trailing dot; "" when not a plain hostname. */
function royalpanelTenantNormalizeHost(string $host): string
{
    $host = strtolower(trim($host));
    $host = preg_replace('/:\d{1,5}\z/', '', $host) ?? '';
    return childPanelsNormalizeDomain($host);
}

/** Hostnames that may address a child panel: the host itself and its bare form without "www.". */
function royalpanelTenantHostCandidates(string $host): array
{
    $normalized = royalpanelTenantNormalizeHost($host);
    if ($normalized === '') return [];
    $candidates = [$normalized];
    if (str_starts_with($normalized, 'www.') && childPanelsNormalizeDomain(substr($normalized, 4)) !== '') {
        $candidates[] = substr($normalized, 4);
    }
    return $candidates;
}

function royalpanelTenantIdentifierIsSafe(string $value, int $maxLength): bool
{
    return $value !== '' && strlen($value) <= $maxLength && preg_match('/\A[A-Za-z0-9_]+\z/', $value) === 1;
}

/** Database and MySQL account names derived from the main database name and the panel id. */
function royalpanelTenantDatabaseName(string $mainDbName, int $panelId): string
{
    $prefix = substr(preg_replace('/[^A-Za-z0-9_]/', '_', $mainDbName) ?? '', 0, 40);
    return $prefix . '_cp' . $panelId;
}

function royalpanelTenantDatabaseUser(int $panelId): string
{
    return 'rpcp_' . $panelId;
}

function royalpanelTenantMainConnection(array $mainDb): PDO
{
    if (strpbrk((string) $mainDb['host'] . (string) $mainDb['name'], ";\r\n") !== false) {
        throw new RuntimeException('Invalid database configuration.');
    }
    return new PDO(
        'mysql:host=' . $mainDb['host'] . ';dbname=' . $mainDb['name'] . ';charset=utf8mb4',
        (string) $mainDb['user'],
        (string) $mainDb['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5],
    );
}

/**
 * Find a provisioned child panel by hostname or by id.
 * Returns null when no provisioned panel matches. The returned row carries
 * the decrypted database password under "db_pass".
 */
function royalpanelTenantFind(array $mainDb, ?string $host, ?int $panelId): ?array
{
    $columns = 'id, client_id, panel_domain, panel_status, panel_db_name, panel_db_user, panel_db_pass, panel_expires_at';
    $conn = royalpanelTenantMainConnection($mainDb);
    $row = false;
    if ($panelId !== null) {
        $q = $conn->prepare("SELECT {$columns} FROM child_panels WHERE id = :id AND panel_db_name IS NOT NULL LIMIT 1");
        $q->execute(['id' => $panelId]);
        $row = $q->fetch();
    } elseif ($host !== null) {
        $q = $conn->prepare("SELECT {$columns} FROM child_panels WHERE panel_domain_claim = :domain AND panel_db_name IS NOT NULL LIMIT 1");
        foreach (royalpanelTenantHostCandidates($host) as $candidate) {
            $q->execute(['domain' => $candidate]);
            $row = $q->fetch();
            if ($row) break;
        }
    }
    if (!$row) return null;
    if (!royalpanelTenantIdentifierIsSafe((string) $row['panel_db_name'], 64) || !royalpanelTenantIdentifierIsSafe((string) $row['panel_db_user'], 32)) {
        throw new RuntimeException('Child panel database identifiers are invalid.');
    }
    $row['db_pass'] = childPanelsDecryptCredential((string) $row['panel_db_pass']);
    unset($row['panel_db_pass']);
    return $row;
}

/** Public base URL of the main panel, used by child panels to reach its API. */
function royalpanelTenantParentUrl(): string
{
    $configured = getenv('CHILD_PANEL_PARENT_URL');
    if (is_string($configured) && $configured !== '') {
        if (!preg_match('#\Ahttps?://[A-Za-z0-9.-]+(?::\d{1,5})?\z#', rtrim($configured, '/'))) {
            throw new RuntimeException('CHILD_PANEL_PARENT_URL must be an http(s) origin without a path.');
        }
        return rtrim($configured, '/');
    }
    $allowed = getenv('ALLOWED_HOSTS');
    $first = is_string($allowed) ? trim(explode(',', $allowed)[0]) : '';
    if ($first === '' || !preg_match('/\A[A-Za-z0-9.-]+(?::\d{1,5})?\z/', $first)) {
        throw new RuntimeException('Set CHILD_PANEL_PARENT_URL or ALLOWED_HOSTS so child panels can reach the main panel.');
    }
    return 'https://' . $first;
}

/** True when the current request or CLI process is serving a child panel. */
function royalpanelIsChildPanel(): bool
{
    return defined('ROYALPANEL_TENANT_ID');
}

/** Session/cache namespace of the panel being served. */
function royalpanelTenantKey(): string
{
    return defined('ROYALPANEL_TENANT_ID') ? 'child:' . ROYALPANEL_TENANT_ID : 'main';
}

/**
 * Bind a PHP session to one panel. A session created on one panel is wiped
 * when it is presented to another, so a child-panel admin session can never
 * be replayed against the main panel or a sibling child panel.
 * Returns true when the session had to be reset.
 */
function royalpanelTenantBindSession(array &$session, string $tenantKey): bool
{
    $current = $session['rp_tenant'] ?? null;
    if ($current === $tenantKey) return false;
    // Sessions that predate tenancy carry no marker and belong to the main panel.
    $reset = $current !== null || $tenantKey !== 'main';
    if ($reset) $session = [];
    $session['rp_tenant'] = $tenantKey;
    return $reset;
}
