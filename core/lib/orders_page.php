<?php
declare(strict_types=1);

const ORDERS_PER_PAGE = 25;
const ORDERS_REFILL_COOLDOWN_SECONDS = 86400;
const ORDERS_STATUSES = ['all', 'pending', 'inprogress', 'completed', 'partial', 'processing', 'canceled'];
const ORDERS_SEARCH_FILTERS = ['all', 'id', 'service_id', 'service_name', 'link'];
const ORDERS_ACTIVE_REFILL_STATUSES = ['pending', 'refilling', 'inprogress'];

function ordersPositivePage(mixed $value): int
{
    if (!is_scalar($value) || !preg_match('/^[1-9]\d*$/', (string) $value)) {
        return 1;
    }
    return max(1, (int) $value);
}

function ordersNormalizeStatus(mixed $value): string
{
    $status = is_string($value) ? strtolower(trim($value)) : 'all';
    return in_array($status, ORDERS_STATUSES, true) ? $status : 'all';
}

function ordersNormalizeFilter(mixed $value): string
{
    $filter = is_string($value) ? strtolower(trim($value)) : 'all';
    return in_array($filter, ORDERS_SEARCH_FILTERS, true) ? $filter : 'all';
}

function ordersExtractPositiveIds(string $value): array
{
    if (!preg_match('/^[\d\s,]+$/', $value)) {
        return [];
    }
    preg_match_all('/\d+/', $value, $matches);
    return array_values(array_unique(array_filter(
        array_map('intval', $matches[0] ?? []),
        static fn (int $id): bool => $id > 0
    )));
}

function ordersEscapeLike(string $value): string
{
    return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
}

function ordersNamedIn(string $prefix, array $values, array &$params): string
{
    $placeholders = [];
    foreach (array_values($values) as $index => $value) {
        $name = "{$prefix}_{$index}";
        $placeholders[] = ':' . $name;
        $params[$name] = (int) $value;
    }
    return implode(', ', $placeholders);
}

function ordersBuildFilter(string $status, array $query): array
{
    $status = ordersNormalizeStatus($status);
    $filter = ordersNormalizeFilter($query['filter'] ?? 'all');
    $search = trim((string) ($query['search'] ?? ''));
    $clauses = [];
    $params = [];

    if ($status !== 'all') {
        $clauses[] = 'orders.order_status = :order_status';
        $params['order_status'] = $status;
    }

    if ($search !== '') {
        $ids = ordersExtractPositiveIds($search);

        if ($filter === 'id' || ($filter === 'all' && $ids !== [])) {
            if ($ids === []) {
                $clauses[] = '1 = 0';
            } else {
                $clauses[] = 'orders.order_id IN (' . ordersNamedIn('order_id', $ids, $params) . ')';
            }
        } elseif ($filter === 'service_id') {
            if ($ids === []) {
                $clauses[] = '1 = 0';
            } else {
                $clauses[] = 'orders.service_id IN (' . ordersNamedIn('service_id', $ids, $params) . ')';
            }
        } elseif ($filter === 'service_name') {
            $clauses[] = "services.service_name LIKE :search_like ESCAPE '\\\\'";
            $params['search_like'] = '%' . ordersEscapeLike($search) . '%';
        } elseif ($filter === 'link') {
            $clauses[] = "orders.order_url LIKE :search_like ESCAPE '\\\\'";
            $params['search_like'] = '%' . ordersEscapeLike($search) . '%';
        } elseif (mb_strlen($search) < 3) {
            $clauses[] = '1 = 0';
        } else {
            $clauses[] = "(orders.order_url LIKE :search_like ESCAPE '\\\\'
                OR CAST(orders.order_id AS CHAR) LIKE :search_id_like ESCAPE '\\\\'
                OR services.service_name LIKE :search_service_like ESCAPE '\\\\')";
            $escaped = '%' . ordersEscapeLike($search) . '%';
            $params['search_like'] = $escaped;
            $params['search_id_like'] = $escaped;
            $params['search_service_like'] = $escaped;
        }
    }

    foreach (['subscription' => 'orders.subscriptions_id', 'dripfeed' => 'orders.dripfeed_id'] as $key => $column) {
        if (isset($query[$key]) && preg_match('/^[1-9]\d*$/', (string) $query[$key])) {
            $clauses[] = "{$column} = :{$key}";
            $params[$key] = (int) $query[$key];
        }
    }

    return [
        'sql' => $clauses === [] ? '' : ' AND ' . implode(' AND ', $clauses),
        'params' => $params,
        'filter' => $filter,
        'search' => $search,
    ];
}

function ordersBuildPaginationQuery(array $query): string
{
    $allowed = ['filter', 'search', 'subscription', 'dripfeed', 'subscription_posts', 'type'];
    $kept = [];
    foreach ($allowed as $key) {
        if (isset($query[$key]) && (string) $query[$key] !== '') {
            $kept[$key] = (string) $query[$key];
        }
    }
    return http_build_query($kept, '', '&', PHP_QUERY_RFC3986);
}

function ordersSafeExternalUrl(mixed $value): string
{
    if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
        return '';
    }
    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $value : '';
}

function ordersComputeRefillState(
    array $order,
    ?array $lastRefill,
    ?DateTimeImmutable $now = null
): array {
    $none = ['state' => 'none', 'available_at' => null, 'message_key' => null];
    if (
        ($order['order_status'] ?? '') !== 'completed'
        || (int) ($order['refill_type'] ?? 1) !== 2
        || (int) ($order['api_orderid'] ?? 0) <= 0
        || (int) ($order['order_api'] ?? 0) <= 0
        || empty($order['order_completed_at'])
    ) {
        return $none;
    }

    $extras = json_decode((string) ($order['order_extras'] ?? ''), true);
    if (is_array($extras) && !empty($extras['refill_disabled'])) {
        return $none; // an admin disabled refill for this order
    }

    $now ??= new DateTimeImmutable('now');
    $completedAt = new DateTimeImmutable((string) $order['order_completed_at']);
    $periodDays = max(0, (int) ($order['refill_period'] ?? 0));
    if ($periodDays > 0 && $now > $completedAt->modify("+{$periodDays} days")) {
        return ['state' => 'expired', 'available_at' => null, 'message_key' => 'orders.refill.expired'];
    }

    if ($lastRefill !== null) {
        $lastStatus = strtolower(trim((string) ($lastRefill['refill_status'] ?? '')));
        if (in_array($lastStatus, ORDERS_ACTIVE_REFILL_STATUSES, true)) {
            return ['state' => 'requested', 'available_at' => null, 'message_key' => 'orders.refill.requested'];
        }
        $anchorValue = $lastRefill['status_updated'] ?: ($lastRefill['creation_date'] ?? null);
        $anchor = $anchorValue ? new DateTimeImmutable((string) $anchorValue) : $completedAt;
    } else {
        $anchor = $completedAt;
    }

    $availableAt = $anchor->modify('+' . ORDERS_REFILL_COOLDOWN_SECONDS . ' seconds');
    if ($now < $availableAt) {
        return [
            'state' => 'cooldown',
            'available_at' => $availableAt->format('Y-m-d H:i:s'),
            'message_key' => 'orders.refill.cooldown',
        ];
    }

    return ['state' => 'available', 'available_at' => null, 'message_key' => null];
}

function ordersJsonResponse(int $httpStatus, string $status, string $title, string $message): never
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($httpStatus);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(compact('status', 'title', 'message'), JSON_UNESCAPED_UNICODE);
    exit;
}
