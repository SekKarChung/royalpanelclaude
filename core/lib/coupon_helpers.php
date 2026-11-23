<?php
/**
 * Coupon (kuponlar) rules shared by the admin page and the client redeem page.
 */
require_once __DIR__ . '/admin_tools.php';

const COUPON_CODE_PATTERN = '/\A[A-Za-z0-9][A-Za-z0-9_-]{2,63}\z/';
const COUPON_MAX_AMOUNT = 999999;
const COUPON_MAX_USES = 1000000;
const COUPON_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** Trim a typed/pasted code (spaces, NBSP, zero-width chars). */
function coupon_clean_code($code): string
{
    $code = preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', (string) $code);
    return $code === null ? '' : $code;
}

function coupon_generate_code(string $prefix = '', int $length = 8): string
{
    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) ?? '');
    $length = max(4, min(32, $length));
    $alphabet = COUPON_CODE_ALPHABET;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return substr(($prefix !== '' ? $prefix . '-' : '') . $out, 0, 64);
}

/** Which optional lifecycle columns exist (migration 20261204_coupon_lifecycle). */
function coupon_schema_features($conn): array
{
    static $cache = [];
    $key = spl_object_id($conn);
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $features = ['is_active' => false, 'expires_at' => false, 'created_at' => false, 'used_at' => false];
    try {
        foreach ($conn->query('SHOW COLUMNS FROM kuponlar')->fetchAll(PDO::FETCH_ASSOC) as $col) {
            $name = $col['Field'] ?? '';
            if (isset($features[$name])) {
                $features[$name] = true;
            }
        }
        foreach ($conn->query('SHOW COLUMNS FROM kupon_kullananlar')->fetchAll(PDO::FETCH_ASSOC) as $col) {
            if (($col['Field'] ?? '') === 'created_at') {
                $features['used_at'] = true;
            }
        }
    } catch (\Throwable $e) {
        error_log('coupon schema check: ' . $e->getMessage());
    }
    return $cache[$key] = $features;
}

/**
 * Validate the create/edit form.
 * $isEdit: the code is fixed after creation (redemptions are linked by code).
 *
 * @return array{0: array, 1: string[]}
 */
function coupon_collect_input(array $post, array $features, bool $isEdit = false, ?string $today = null): array
{
    $errors = [];
    $today = $today ?? date('Y-m-d');
    $data = [];

    if (!$isEdit) {
        $code = coupon_clean_code($post['kuponadi'] ?? ($post['code'] ?? ''));
        if ($code === '') {
            $errors[] = 'Enter a coupon code.';
        } elseif (!preg_match(COUPON_CODE_PATTERN, $code)) {
            $errors[] = 'Coupon codes are 3–64 characters: letters, numbers, dashes and underscores, starting with a letter or number.';
        }
        $data['kuponadi'] = $code;
    }

    $amount = at_parse_decimal($post['tutar'] ?? ($post['amount'] ?? ''));
    if ($amount === null) {
        $errors[] = 'Enter the amount added to the balance.';
        $amount = 0.0;
    } elseif ($amount <= 0 || $amount > COUPON_MAX_AMOUNT) {
        $errors[] = 'Amount must be between 0.01 and ' . number_format(COUPON_MAX_AMOUNT) . '.';
    }
    $data['tutar'] = round((float) $amount, 4);

    $usesRaw = trim((string) ($post['adet'] ?? ($post['uses'] ?? '')));
    $uses = filter_var($usesRaw, FILTER_VALIDATE_INT);
    $minUses = $isEdit ? 0 : 1;
    if ($usesRaw === '' || $uses === false || $uses < $minUses || $uses > COUPON_MAX_USES) {
        $errors[] = $isEdit
            ? 'Uses left must be a whole number, 0 or more.'
            : 'Number of uses must be a whole number, 1 or more.';
        $uses = $minUses;
    }
    $data['adet'] = (int) $uses;

    if ($features['expires_at'] ?? false) {
        $exp = trim((string) ($post['expires_at'] ?? ''));
        if ($exp === '') {
            $data['expires_at'] = null;
        } else {
            $d = DateTime::createFromFormat('!Y-m-d', $exp);
            if (!$d || $d->format('Y-m-d') !== $exp) {
                $errors[] = 'Expiry date is not valid.';
                $data['expires_at'] = null;
            } elseif (!$isEdit && $exp < $today) {
                $errors[] = 'Expiry date cannot be in the past.';
                $data['expires_at'] = null;
            } else {
                $data['expires_at'] = $exp . ' 23:59:59';
            }
        }
    }

    if ($features['is_active'] ?? false) {
        $data['is_active'] = !empty($post['is_active']) ? 1 : 0;
    }

    return [$data, $errors];
}

/** active | paused | expired | depleted */
function coupon_state(array $row, ?string $now = null): string
{
    $now = $now ?? date('Y-m-d H:i:s');
    if (array_key_exists('is_active', $row) && (string) $row['is_active'] === '0') {
        return 'paused';
    }
    if (!empty($row['expires_at']) && (string) $row['expires_at'] < $now) {
        return 'expired';
    }
    if ((int) ($row['adet'] ?? 0) <= 0) {
        return 'depleted';
    }
    return 'active';
}

/** Reason a client cannot redeem this coupon, or null when it is redeemable. */
function coupon_block_reason(array $row, ?string $now = null): ?string
{
    switch (coupon_state($row, $now)) {
        case 'paused':
            return 'This coupon is not active right now.';
        case 'expired':
            return 'This coupon has expired.';
        case 'depleted':
            return 'This coupon has been depleted.';
    }
    return null;
}
