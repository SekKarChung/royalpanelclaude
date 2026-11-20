<?php
/**
 * Answers the HTTPS proxy's "may I issue a certificate for this domain?"
 * question (Caddy on-demand TLS "ask" endpoint).
 * 200 = the domain is the main panel or an installed, non-canceled child
 * panel; 404 = unknown. Never expose this path publicly.
 */
declare(strict_types=1);
require_once __DIR__ . '/../core/lib/tenant.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
try {
    $domain = royalpanelTenantNormalizeHost((string) ($_GET['domain'] ?? ''));
    if ($domain === '') { http_response_code(404); exit("unknown\n"); }
    $allowed = array_map(static fn(string $h): string => royalpanelTenantNormalizeHost($h), explode(',', (string) getenv('ALLOWED_HOSTS')));
    if (in_array($domain, $allowed, true)) { exit("ok\n"); }
    $mainDb = ['host' => getenv('DB_HOST'), 'name' => getenv('DB_NAME'), 'user' => getenv('DB_USER'), 'pass' => getenv('DB_PASS')];
    foreach ($mainDb as $value) {
        if ($value === false) { http_response_code(503); exit("unavailable\n"); }
    }
    $conn = royalpanelTenantMainConnection($mainDb);
    $q = $conn->prepare("SELECT 1 FROM child_panels WHERE panel_domain_claim = :d AND panel_db_name IS NOT NULL AND panel_status <> 'canceled' LIMIT 1");
    foreach (royalpanelTenantHostCandidates($domain) as $candidate) {
        $q->execute(['d' => $candidate]);
        if ($q->fetchColumn()) { exit("ok\n"); }
    }
    http_response_code(404);
    exit("unknown\n");
} catch (Throwable $e) {
    http_response_code(503);
    exit("unavailable\n");
}
