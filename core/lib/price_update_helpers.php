<?php
/**
 * Bulk price update rules for admin/update-prices.
 * Pure functions are kept free of DB access so they can be unit tested.
 */
require_once __DIR__ . '/admin_tools.php';

const PRICE_UPDATE_SCOPES = ['all', 'manual', 'api'];
const PRICE_UPDATE_METHODS = ['percent', 'fixed'];
const PRICE_UPDATE_MAX_PERCENT = 1000;
const PRICE_UPDATE_MAX_FIXED = 1000000;
const PRICE_SNAPSHOT_KEEP = 15;

/**
 * Validate the bulk update form.
 * Accepts the legacy fields (type=1|2|3, new_profit, route "decrease") as well as the new ones.
 *
 * @return array{0: array, 1: string[]} [params, errors]
 */
function price_update_parse(array $post, ?string $routeDirection = null): array
{
    $errors = [];

    $direction = $post['direction'] ?? ($routeDirection === 'decrease' ? 'decrease' : 'increase');
    $direction = $direction === 'decrease' ? 'decrease' : 'increase';

    $method = in_array($post['method'] ?? '', PRICE_UPDATE_METHODS, true) ? $post['method'] : 'percent';

    $scope = $post['scope'] ?? null;
    if (!in_array($scope, PRICE_UPDATE_SCOPES, true)) {
        $legacy = ['1' => 'all', '2' => 'manual', '3' => 'api'];
        $scope = $legacy[(string) ($post['type'] ?? '1')] ?? 'all';
    }

    $raw = $post['value'] ?? ($post['new_profit'] ?? '');
    $value = at_parse_decimal($raw);
    if ($value === null) {
        $errors[] = 'Enter a number for the change amount.';
        $value = 0.0;
    } elseif ($value <= 0) {
        $errors[] = 'The change amount must be greater than zero.';
    } elseif ($method === 'percent') {
        if ($direction === 'decrease' && $value >= 100) {
            $errors[] = 'A decrease must be less than 100% (100% would make services free).';
        } elseif ($value > PRICE_UPDATE_MAX_PERCENT) {
            $errors[] = 'Percentage must be ' . PRICE_UPDATE_MAX_PERCENT . '% or less.';
        }
    } elseif ($value > PRICE_UPDATE_MAX_FIXED) {
        $errors[] = 'Fixed amount is too large.';
    }

    $providerId = (int) ($post['provider_id'] ?? 0);
    if ($scope !== 'api') {
        $providerId = 0;
    }

    $categoryIds = [];
    foreach ((array) ($post['category_ids'] ?? []) as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $categoryIds[$id] = $id;
        }
    }

    return [[
        'direction' => $direction,
        'method' => $method,
        'value' => (float) $value,
        'scope' => $scope,
        'provider_id' => max(0, $providerId),
        'category_ids' => array_values($categoryIds),
        'include_custom' => !empty($post['include_custom']),
    ], $errors];
}

/** Apply the change to one price. Free (0) services stay free under percentage changes. */
function price_update_compute(float $price, array $params, int $precision = 4): float
{
    $precision = max(0, min(8, $precision));
    if ($params['method'] === 'percent' && $price <= 0) {
        return round(max(0.0, $price), $precision);
    }
    $delta = $params['method'] === 'percent' ? $price * $params['value'] / 100 : $params['value'];
    $new = $params['direction'] === 'decrease' ? $price - $delta : $price + $delta;
    $floor = $precision > 0 ? 1 / (10 ** $precision) : 1.0;
    return round(max($floor, $new), $precision);
}

/**
 * WHERE clause selecting the services in scope.
 *
 * @return array{0: string, 1: array}
 */
function price_update_where(array $params, string $alias = 's'): array
{
    $where = ['1=1'];
    $binds = [];
    if ($params['scope'] === 'manual') {
        $where[] = "{$alias}.service_api = 0";
    } elseif ($params['scope'] === 'api') {
        $where[] = "{$alias}.service_api <> 0";
        if ($params['provider_id'] > 0) {
            $where[] = "{$alias}.service_api = :provider_id";
            $binds['provider_id'] = $params['provider_id'];
        }
    }
    if ($params['category_ids']) {
        $names = [];
        foreach ($params['category_ids'] as $i => $id) {
            $names[] = ':cat' . $i;
            $binds['cat' . $i] = $id;
        }
        $where[] = "{$alias}.category_id IN (" . implode(',', $names) . ')';
    }
    return [implode(' AND ', $where), $binds];
}

/** Human summary, e.g. "+10% on API services (provider #3, 2 categories)". */
function price_update_describe(array $params, array $providerNames = [], ?string $currency = null): string
{
    $sign = $params['direction'] === 'decrease' ? '−' : '+';
    $amount = $params['method'] === 'percent'
        ? rtrim(rtrim(number_format($params['value'], 4, '.', ''), '0'), '.') . '%'
        : rtrim(rtrim(number_format($params['value'], 4, '.', ''), '0'), '.') . ($currency ? ' ' . $currency : '');
    $scope = ['all' => 'all services', 'manual' => 'manual services', 'api' => 'API services'][$params['scope']];
    $extra = [];
    if ($params['provider_id'] > 0) {
        $extra[] = $providerNames[$params['provider_id']] ?? ('provider #' . $params['provider_id']);
    }
    if ($params['category_ids']) {
        $n = count($params['category_ids']);
        $extra[] = $n . ' ' . ($n === 1 ? 'category' : 'categories');
    }
    if ($params['include_custom']) {
        $extra[] = 'incl. custom client prices';
    }
    return $sign . $amount . ' on ' . $scope . ($extra ? ' (' . implode(', ', $extra) . ')' : '');
}

/* --------------------------------------------------------------------------
   Snapshots (undo support). Stored as JSON under private/, which is not web
   reachable (.htaccess + dev router deny it).
   -------------------------------------------------------------------------- */

function price_snapshot_dir(): string
{
    $base = defined('PATH') ? PATH : dirname(__DIR__, 2);
    return rtrim($base, '/\\') . '/private/price_snapshots';
}

function price_snapshot_save(array $meta, array $services, array $custom, ?string $dir = null): ?string
{
    $dir = $dir ?? price_snapshot_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return null;
    }
    $id = date('Ymd_His') . '_' . bin2hex(random_bytes(3));
    $payload = $meta + ['id' => $id, 'created_at' => date('Y-m-d H:i:s'), 'undone_at' => null];
    $payload['services'] = $services;
    $payload['custom'] = $custom;
    $ok = @file_put_contents($dir . '/' . $id . '.json', json_encode($payload), LOCK_EX);
    if ($ok === false) {
        return null;
    }
    price_snapshot_prune($dir);
    return $id;
}

function price_snapshot_prune(string $dir, int $keep = PRICE_SNAPSHOT_KEEP): void
{
    $files = glob($dir . '/*.json') ?: [];
    rsort($files);
    foreach (array_slice($files, $keep) as $old) {
        @unlink($old);
    }
}

function price_snapshot_valid_id(string $id): bool
{
    return (bool) preg_match('/\A\d{8}_\d{6}_[a-f0-9]{6}\z/', $id);
}

function price_snapshot_load(string $id, ?string $dir = null): ?array
{
    if (!price_snapshot_valid_id($id)) {
        return null;
    }
    $file = ($dir ?? price_snapshot_dir()) . '/' . $id . '.json';
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

function price_snapshot_write(array $snapshot, ?string $dir = null): bool
{
    if (!price_snapshot_valid_id((string) ($snapshot['id'] ?? ''))) {
        return false;
    }
    return @file_put_contents(($dir ?? price_snapshot_dir()) . '/' . $snapshot['id'] . '.json', json_encode($snapshot), LOCK_EX) !== false;
}

/** Newest first, without the (possibly large) per-service rows. */
function price_snapshot_list(int $limit = 10, ?string $dir = null): array
{
    $files = glob(($dir ?? price_snapshot_dir()) . '/*.json') ?: [];
    rsort($files);
    $out = [];
    foreach (array_slice($files, 0, $limit) as $file) {
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            continue;
        }
        $data['service_count'] = count($data['services'] ?? []);
        $data['custom_count'] = count($data['custom'] ?? []);
        unset($data['services'], $data['custom']);
        $out[] = $data;
    }
    return $out;
}

/** Prices compare equal when they match to 8 decimals (the column scale). */
function price_same(float $a, float $b): bool
{
    return abs($a - $b) < 0.000000005;
}
