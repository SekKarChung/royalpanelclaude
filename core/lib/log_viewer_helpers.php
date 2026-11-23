<?php
/**
 * Filters and query building for admin/logs (client activity + admin audit trail).
 */
require_once __DIR__ . '/admin_tools.php';

const LOG_PER_PAGE_OPTIONS = [25, 50, 100, 200];
const LOG_PURGE_DAYS = [30, 90, 180, 365];
const LOG_EXPORT_LIMIT = 50000;

/** Quick event categories for client activity, matched with LIKE on the action text. */
function log_categories(): array
{
    return [
        'login' => ['Sign-ins', 'fa-right-to-bracket', ['%logged in%', '%login%']],
        'orders' => ['Orders', 'fa-cart-shopping', ['%order%']],
        'payments' => ['Balance & payments', 'fa-wallet', ['%payment%', '%balance%', '%deposit%', '%fund%', '%coupon%']],
        'account' => ['Account changes', 'fa-user-gear', ['%password%', '%api key%', '%registration%', '%email%', '%2fa%', '%otp%']],
    ];
}

function log_valid_date($value): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value ? $value : null;
}

/**
 * Normalise the query string. Accepts the legacy ?search=&search_type=username|action.
 */
function log_filters_from_get(array $get, $routePage = null): array
{
    $view = ($get['view'] ?? '') === 'admin' ? 'admin' : 'client';
    $q = trim((string) ($get['q'] ?? ($get['search'] ?? '')));
    $field = (string) ($get['field'] ?? ($get['search_type'] ?? 'all'));
    if (!in_array($field, ['all', 'username', 'action', 'ip'], true)) {
        $field = 'all';
    }
    $cat = (string) ($get['cat'] ?? '');
    if (!isset(log_categories()[$cat])) {
        $cat = '';
    }
    $per = (int) ($get['per'] ?? 50);
    if (!in_array($per, LOG_PER_PAGE_OPTIONS, true)) {
        $per = 50;
    }
    $page = (int) ($get['page'] ?? (is_numeric($routePage) ? $routePage : 1));
    $from = log_valid_date($get['from'] ?? '');
    $to = log_valid_date($get['to'] ?? '');
    if ($from && $to && $from > $to) {
        [$from, $to] = [$to, $from];
    }
    $action = trim((string) ($get['action'] ?? ''));

    return [
        'view' => $view,
        'q' => mb_substr($q, 0, 100),
        'field' => $field,
        'cat' => $view === 'client' ? $cat : '',
        'client' => max(0, (int) ($get['client'] ?? 0)),
        'action' => $view === 'admin' ? mb_substr($action, 0, 100) : '',
        'from' => $from,
        'to' => $to,
        'per' => $per,
        'page' => max(1, $page),
    ];
}

function log_like(string $value): string
{
    return '%' . addcslashes($value, '%_\\') . '%';
}

/** WHERE for client_report joined with clients. @return array{0:string,1:array} */
function log_client_where(array $f): array
{
    $where = [];
    $b = [];
    if ($f['q'] !== '') {
        $like = log_like($f['q']);
        switch ($f['field']) {
            case 'username':
                $where[] = 'clients.username LIKE :q_user';
                $b['q_user'] = $like;
                break;
            case 'action':
                $where[] = 'client_report.action LIKE :q_action';
                $b['q_action'] = $like;
                break;
            case 'ip':
                $where[] = 'client_report.report_ip LIKE :q_ip';
                $b['q_ip'] = $like;
                break;
            default:
                $where[] = '(clients.username LIKE :q_user OR clients.email LIKE :q_email OR client_report.action LIKE :q_action OR client_report.report_ip LIKE :q_ip)';
                $b += ['q_user' => $like, 'q_email' => $like, 'q_action' => $like, 'q_ip' => $like];
        }
    }
    if ($f['client'] > 0) {
        $where[] = 'client_report.client_id = :client_id';
        $b['client_id'] = $f['client'];
    }
    if ($f['cat'] !== '') {
        $or = [];
        foreach (log_categories()[$f['cat']][2] as $i => $pattern) {
            $or[] = "client_report.action LIKE :cat{$i}";
            $b['cat' . $i] = $pattern;
        }
        $where[] = '(' . implode(' OR ', $or) . ')';
    }
    if ($f['from']) {
        $where[] = 'client_report.report_date >= :from';
        $b['from'] = $f['from'] . ' 00:00:00';
    }
    if ($f['to']) {
        $where[] = 'client_report.report_date <= :to';
        $b['to'] = $f['to'] . ' 23:59:59';
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $b];
}

/** WHERE for admin_logs joined with clients (the acting admin). */
function log_admin_where(array $f): array
{
    $where = [];
    $b = [];
    if ($f['q'] !== '') {
        $like = log_like($f['q']);
        $where[] = '(admin_logs.action LIKE :q_action OR admin_logs.detail LIKE :q_detail OR admin_logs.ip_address LIKE :q_ip OR clients.username LIKE :q_user)';
        $b += ['q_action' => $like, 'q_detail' => $like, 'q_ip' => $like, 'q_user' => $like];
    }
    if ($f['action'] !== '') {
        $where[] = 'admin_logs.action = :action';
        $b['action'] = $f['action'];
    }
    if ($f['from']) {
        $where[] = 'admin_logs.created_at >= :from';
        $b['from'] = $f['from'] . ' 00:00:00';
    }
    if ($f['to']) {
        $where[] = 'admin_logs.created_at <= :to';
        $b['to'] = $f['to'] . ' 23:59:59';
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $b];
}

/** Query string for links that keep the current filters. */
function log_query(array $f, array $over = []): string
{
    $q = [
        'view' => $f['view'] === 'admin' ? 'admin' : null,
        'q' => $f['q'],
        'field' => $f['field'] !== 'all' ? $f['field'] : null,
        'cat' => $f['cat'],
        'client' => $f['client'] ?: null,
        'action' => $f['action'],
        'from' => $f['from'],
        'to' => $f['to'],
        'per' => $f['per'] !== 50 ? $f['per'] : null,
        'page' => $f['page'] > 1 ? $f['page'] : null,
    ];
    $q = array_merge($q, $over);
    $q = array_filter($q, function ($v) {
        return $v !== null && $v !== '' && $v !== 0;
    });
    return $q ? '?' . http_build_query($q) : '';
}

/** "bulk_price_update" -> "Bulk price update" */
function log_humanize_action(string $action): string
{
    $action = trim(str_replace(['_', '-'], ' ', $action));
    return $action === '' ? 'Action' : ucfirst(strtolower($action));
}

/** Badge tone for a client action text. */
function log_action_tone(string $action): string
{
    $a = strtolower($action);
    foreach (['login' => 'tone-blue', 'orders' => 'tone-violet', 'payments' => 'tone-green', 'account' => 'tone-amber'] as $cat => $tone) {
        foreach (log_categories()[$cat][2] as $pattern) {
            if (strpos($a, trim($pattern, '%')) !== false) {
                return $tone;
            }
        }
    }
    return 'tone-slate';
}
