<?php

/**
 * Shared currency conversion and exchange-rate helpers.
 *
 * currency.value is always "units of this currency for one unit of the
 * configured base currency". inverse_value is its reciprocal.
 */

function currencyNormaliseCode($code): string
{
    $code = strtoupper(trim((string) $code));
    return preg_match('/\A[A-Z]{3}\z/', $code) ? $code : '';
}

function currencyValidRate($rate): bool
{
    $rate = filter_var($rate, FILTER_VALIDATE_FLOAT);
    return $rate !== false && is_finite((float) $rate) && (float) $rate > 0;
}

function currencyInverse($rate): float
{
    return currencyValidRate($rate) ? 1.0 / (float) $rate : 0.0;
}

function currencyConvertAmount($amount, $fromRate, $toRate): float
{
    if (!is_numeric($amount) || !currencyValidRate($fromRate) || !currencyValidRate($toRate)) {
        throw new InvalidArgumentException('A numeric amount and positive currency rates are required.');
    }
    return ((float) $amount / (float) $fromRate) * (float) $toRate;
}

function currencyRateByCode($conn, string $code): ?float
{
    $code = currencyNormaliseCode($code);
    if ($code === '') return null;
    $stmt = $conn->prepare("SELECT value FROM currency WHERE name=:code AND nouse='2' AND value>0 LIMIT 1");
    $stmt->execute(['code' => $code]);
    $rate = $stmt->fetchColumn();
    return currencyValidRate($rate) ? (float) $rate : null;
}

function currencyConvertCodes($conn, $amount, string $fromCode, string $toCode): float
{
    $fromCode = currencyNormaliseCode($fromCode);
    $toCode = currencyNormaliseCode($toCode);
    if ($fromCode === '' || $toCode === '') throw new InvalidArgumentException('Invalid currency code.');
    if ($fromCode === $toCode) return (float) $amount;
    $fromRate = currencyRateByCode($conn, $fromCode);
    $toRate = currencyRateByCode($conn, $toCode);
    if ($fromRate === null || $toRate === null) throw new RuntimeException('Exchange rate is unavailable.');
    return currencyConvertAmount($amount, $fromRate, $toRate);
}

function currencyFormatExchangeRate($rate, int $precision = 8): string
{
    if (!currencyValidRate($rate)) {
        return 'N/A';
    }
    $precision = max(4, min(12, $precision));
    $formatted = rtrim(rtrim(number_format((float) $rate, $precision, '.', ''), '0'), '.');
    return strpos($formatted, '.') === false ? $formatted . '.0000' : $formatted;
}

function currencySymbolForCode(string $code): string
{
    static $symbols = [
        'AED'=>'د.إ', 'AFN'=>'؋', 'ALL'=>'L', 'AMD'=>'֏', 'ANG'=>'ƒ', 'AOA'=>'Kz',
        'ARS'=>'AR$', 'AUD'=>'A$', 'AWG'=>'ƒ', 'AZN'=>'₼', 'BAM'=>'KM', 'BBD'=>'Bds$',
        'BDT'=>'৳', 'BGN'=>'лв', 'BHD'=>'د.ب', 'BIF'=>'FBu', 'BMD'=>'BD$', 'BND'=>'B$',
        'BOB'=>'Bs.', 'BRL'=>'R$', 'BSD'=>'B$', 'BTN'=>'Nu.', 'BWP'=>'P', 'BYN'=>'Br',
        'BZD'=>'BZ$', 'CAD'=>'C$', 'CDF'=>'FC', 'CHF'=>'CHF', 'CLP'=>'CLP$', 'CNY'=>'¥',
        'COP'=>'COL$', 'CRC'=>'₡', 'CUP'=>'₱', 'CVE'=>'Esc', 'CZK'=>'Kč', 'DJF'=>'Fdj',
        'DKK'=>'kr', 'DOP'=>'RD$', 'DZD'=>'دج', 'EGP'=>'E£', 'ERN'=>'Nfk', 'ETB'=>'Br',
        'EUR'=>'€', 'FJD'=>'FJ$', 'FKP'=>'£', 'GBP'=>'£', 'GEL'=>'₾', 'GHS'=>'₵',
        'GIP'=>'£', 'GMD'=>'D', 'GNF'=>'FG', 'GTQ'=>'Q', 'GYD'=>'G$', 'HKD'=>'HK$',
        'HNL'=>'L', 'HTG'=>'G', 'HUF'=>'Ft', 'IDR'=>'Rp', 'ILS'=>'₪', 'INR'=>'₹',
        'IQD'=>'ع.د', 'IRR'=>'﷼', 'ISK'=>'kr', 'JMD'=>'J$', 'JOD'=>'د.ا', 'JPY'=>'¥',
        'KES'=>'KSh', 'KGS'=>'с', 'KHR'=>'៛', 'KMF'=>'CF', 'KPW'=>'₩', 'KRW'=>'₩',
        'KWD'=>'د.ك', 'KYD'=>'CI$', 'KZT'=>'₸', 'LAK'=>'₭', 'LBP'=>'ل.ل', 'LKR'=>'Rs',
        'LRD'=>'L$', 'LSL'=>'L', 'LYD'=>'ل.د', 'MAD'=>'د.م.', 'MDL'=>'L', 'MGA'=>'Ar',
        'MKD'=>'ден', 'MMK'=>'K', 'MNT'=>'₮', 'MOP'=>'MOP$', 'MRU'=>'UM', 'MUR'=>'₨',
        'MVR'=>'Rf', 'MWK'=>'MK', 'MXN'=>'Mex$', 'MYR'=>'RM', 'MZN'=>'MT', 'NAD'=>'N$',
        'NGN'=>'₦', 'NIO'=>'C$', 'NOK'=>'kr', 'NPR'=>'₨', 'NZD'=>'NZ$', 'OMR'=>'ر.ع.',
        'PAB'=>'B/.', 'PEN'=>'S/', 'PGK'=>'K', 'PHP'=>'₱', 'PKR'=>'₨', 'PLN'=>'zł',
        'PYG'=>'₲', 'QAR'=>'ر.ق', 'RON'=>'lei', 'RSD'=>'дин', 'RUB'=>'₽', 'RWF'=>'FRw',
        'SAR'=>'ر.س', 'SBD'=>'SI$', 'SCR'=>'₨', 'SDG'=>'ج.س.', 'SEK'=>'kr', 'SGD'=>'S$',
        'SHP'=>'£', 'SLE'=>'Le', 'SOS'=>'Sh', 'SRD'=>'Sr$', 'SSP'=>'SS£', 'STN'=>'Db',
        'SVC'=>'₡', 'SYP'=>'£S', 'SZL'=>'L', 'THB'=>'฿', 'TJS'=>'ЅМ', 'TMT'=>'m',
        'TND'=>'د.ت', 'TOP'=>'T$', 'TRY'=>'₺', 'TTD'=>'TT$', 'TWD'=>'NT$', 'TZS'=>'TSh',
        'UAH'=>'₴', 'UGX'=>'USh', 'USD'=>'$', 'UYU'=>'$U', 'UZS'=>'soʻm', 'VES'=>'Bs.',
        'VND'=>'₫', 'VUV'=>'VT', 'WST'=>'WS$', 'XAF'=>'FCFA', 'XCD'=>'EC$', 'XCG'=>'Cg',
        'XOF'=>'CFA', 'XPF'=>'₣', 'YER'=>'﷼', 'ZAR'=>'R', 'ZMW'=>'ZK', 'ZWG'=>'ZiG',
    ];
    $code = currencyNormaliseCode($code);
    return $symbols[$code] ?? ($code === '' ? '' : $code . ' ');
}

/** @return array{success:bool,rates:array<string,array<string,mixed>>,error:string} */
function currencyFetchFloatrates(string $baseCode, int $timeout = 20): array
{
    $baseCode = currencyNormaliseCode($baseCode);
    if ($baseCode === '') {
        return ['success' => false, 'rates' => [], 'error' => 'Invalid base currency code.'];
    }

    $url = 'https://www.floatrates.com/daily/' . strtolower($baseCode) . '.json';
    $body = false;
    $error = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'RoyalPanel-Currency/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string) curl_error($ch);
        curl_close($ch);
        if ($status !== 200) {
            $body = false;
            $error = 'Exchange-rate provider returned HTTP ' . $status . '.';
        }
    } elseif (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
        $context = stream_context_create(['http' => [
            'timeout' => $timeout,
            'follow_location' => 0,
            'header' => "Accept: application/json\r\nUser-Agent: RoyalPanel-Currency/1.0\r\n",
        ]]);
        $body = @file_get_contents($url, false, $context, 0, 5 * 1024 * 1024);
    }

    if (!is_string($body) || $body === '') {
        return ['success' => false, 'rates' => [], 'error' => $error !== '' ? $error : 'Could not fetch exchange rates.'];
    }
    if (strlen($body) > 5 * 1024 * 1024) {
        return ['success' => false, 'rates' => [], 'error' => 'Exchange-rate response was unexpectedly large.'];
    }
    try {
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        return ['success' => false, 'rates' => [], 'error' => 'Exchange-rate provider returned invalid JSON.'];
    }
    if (!is_array($decoded) || $decoded === []) {
        return ['success' => false, 'rates' => [], 'error' => 'Exchange-rate provider returned no rates.'];
    }

    $rates = [];
    foreach ($decoded as $item) {
        if (!is_array($item)) continue;
        $code = currencyNormaliseCode($item['alphaCode'] ?? $item['code'] ?? '');
        $rate = $item['rate'] ?? null;
        if ($code === '' || !currencyValidRate($rate)) continue;
        $rates[$code] = [
            'code' => $code,
            'name' => trim((string) ($item['name'] ?? $code)),
            'numeric_code' => preg_replace('/\D/', '', (string) ($item['numericCode'] ?? '')),
            'rate' => (float) $rate,
            'inverse_rate' => currencyInverse($rate),
            'date' => trim((string) ($item['date'] ?? '')),
        ];
    }
    return $rates === []
        ? ['success' => false, 'rates' => [], 'error' => 'Exchange-rate provider contained no usable rates.']
        : ['success' => true, 'rates' => $rates, 'error' => ''];
}

/**
 * Scale every value whose unit is the panel base currency. Provider balances,
 * provider charges, gateway amounts and quantities deliberately stay in their
 * original units.
 *
 * @return array<string,int> affected rows keyed by table name
 */
function currencyScaleBaseMonetaryValues($conn, float $factor): array
{
    if (!$conn->inTransaction()) {
        throw new LogicException('Base-currency values must be scaled inside a transaction.');
    }
    if (!is_finite($factor) || $factor <= 0) {
        throw new InvalidArgumentException('The base-currency conversion factor is invalid.');
    }
    if (abs($factor - 1.0) < 1e-15) {
        return [];
    }

    // The factor is calculated from a validated database exchange rate. Using
    // a numeric literal lets one atomic UPDATE reuse it for several columns.
    $f = rtrim(rtrim(sprintf('%.15F', $factor), '0'), '.');
    $updates = [
        ['clients', ['balance', 'debit_limit', 'spent'], "UPDATE `clients` SET `balance`=`balance`*{$f}, `debit_limit`=`debit_limit`*{$f}, `spent`=`spent`*{$f}"],
        ['clients_price', ['service_price'], "UPDATE `clients_price` SET `service_price`=`service_price`*{$f}"],
        ['services', ['service_price'], "UPDATE `services` SET `service_price`=`service_price`*{$f}"],
        ['orders', ['api_currencycharge', 'order_profit', 'order_charge', 'dripfeed_totalcharges'], "UPDATE `orders` SET `api_currencycharge`=`api_currencycharge`*{$f}, `order_profit`=`order_profit`*{$f}, `order_charge`=`order_charge`*{$f}, `dripfeed_totalcharges`=`dripfeed_totalcharges`*{$f}"],
        ['payments', ['client_balance', 'payment_amount', 'payment_requested_amount', 'payment_fee_amount', 'payment_charged_amount', 'payment_bonus_amount', 'payment_currency'], "UPDATE `payments` SET `client_balance`=`client_balance`*{$f}, `payment_bonus_amount`=`payment_bonus_amount`*{$f}, `payment_amount`=CASE WHEN COALESCE(TRIM(`payment_currency`),'')='' THEN `payment_amount`*{$f} ELSE `payment_amount` END, `payment_requested_amount`=CASE WHEN COALESCE(TRIM(`payment_currency`),'')='' THEN `payment_requested_amount`*{$f} ELSE `payment_requested_amount` END, `payment_fee_amount`=CASE WHEN COALESCE(TRIM(`payment_currency`),'')='' THEN `payment_fee_amount`*{$f} ELSE `payment_fee_amount` END, `payment_charged_amount`=CASE WHEN COALESCE(TRIM(`payment_currency`),'')='' THEN `payment_charged_amount`*{$f} ELSE `payment_charged_amount` END"],
        ['payments_bonus', ['bonus_from', 'bonus_amount', 'bonus_type'], "UPDATE `payments_bonus` SET `bonus_from`=`bonus_from`*{$f}, `bonus_amount`=CASE WHEN `bonus_type`='1' THEN `bonus_amount`*{$f} ELSE `bonus_amount` END"],
        ['payment_methods', ['method_min', 'method_max'], "UPDATE `payment_methods` SET `method_min`=`method_min`*{$f}, `method_max`=`method_max`*{$f}"],
        ['child_panels', ['panel_price', 'panel_refund_amount'], "UPDATE `child_panels` SET `panel_price`=`panel_price`*{$f}, `panel_refund_amount`=`panel_refund_amount`*{$f}"],
        ['referral_payouts', ['amount'], "UPDATE `referral_payouts` SET `amount`=`amount`*{$f}"],
        ['user_levels', ['min_spent'], "UPDATE `user_levels` SET `min_spent`=`min_spent`*{$f}"],
        ['kuponlar', ['tutar'], "UPDATE `kuponlar` SET `tutar`=`tutar`*{$f}"],
        ['kupon_kullananlar', ['tutar'], "UPDATE `kupon_kullananlar` SET `tutar`=`tutar`*{$f}"],
        ['pricing_rules', ['fixed_markup'], "UPDATE `pricing_rules` SET `fixed_markup`=`fixed_markup`*{$f}"],
        ['settings', ['panel_price', 'free_amount', 'ref_max', 'ref_min'], "UPDATE `settings` SET `panel_price`=ROUND(`panel_price`*{$f}), `free_amount`=ROUND(`free_amount`*{$f}), `ref_max`=ROUND(`ref_max`*{$f}), `ref_min`=`ref_min`*{$f} WHERE `id`=1"],
    ];

    $affected = [];
    $columnQuery = $conn->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table'
    );
    foreach ($updates as [$table, $requiredColumns, $sql]) {
        $columnQuery->execute(['table' => $table]);
        $available = array_flip($columnQuery->fetchAll(PDO::FETCH_COLUMN));
        $missing = array_filter($requiredColumns, static fn(string $column): bool => !isset($available[$column]));
        if ($missing !== []) {
            continue; // Keep older installations compatible until their schema migrations run.
        }
        $affected[$table] = (int) $conn->exec($sql);
    }
    return $affected;
}

/**
 * Change the site base currency without changing the real monetary value of
 * balances, prices, orders, reports or any stored exchange rate. The caller
 * must already be inside a database transaction.
 */
function currencyRebase($conn, int $newBaseId): void
{
    if (!$conn->inTransaction()) {
        throw new LogicException('Currency rebasing must run inside a transaction.');
    }
    $oldBaseId = (int) $conn->query('SELECT site_currency FROM settings WHERE id=1 FOR UPDATE')->fetchColumn();
    $stmt = $conn->prepare("SELECT id, value, nouse FROM currency WHERE id=:id FOR UPDATE");
    $stmt->execute(['id' => $newBaseId]);
    $newBase = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$newBase || (string) $newBase['nouse'] !== '2' || !currencyValidRate($newBase['value'])) {
        throw new InvalidArgumentException('Select an available currency with a valid exchange rate.');
    }
    if ($oldBaseId === $newBaseId) {
        $conn->exec("UPDATE currency SET `default`='2'");
        $conn->prepare("UPDATE currency SET `default`='1', status='1', nouse='2', rate=1, value=1, inverse_value=1 WHERE id=:id")
            ->execute(['id' => $newBaseId]);
        return;
    }

    $oldBaseStmt = $conn->prepare('SELECT value FROM currency WHERE id=:id FOR UPDATE');
    $oldBaseStmt->execute(['id' => $oldBaseId]);
    $oldBaseValue = $oldBaseStmt->fetchColumn();
    if ($oldBaseValue === false || !currencyValidRate($oldBaseValue) || abs((float) $oldBaseValue - 1.0) > 1e-8) {
        throw new RuntimeException('The current base-currency rate is inconsistent. Repair it before changing currency.');
    }
    $pivot = (float) $newBase['value'];
    currencyScaleBaseMonetaryValues($conn, $pivot);
    $rows = $conn->query('SELECT id, value FROM currency FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    $update = $conn->prepare('UPDATE currency SET value=:value, inverse_value=:inverse WHERE id=:id');
    foreach ($rows as $row) {
        if (!currencyValidRate($row['value'])) {
            throw new RuntimeException('Currency #' . (int) $row['id'] . ' has an invalid exchange rate.');
        }
        $value = (int) $row['id'] === $newBaseId ? 1.0 : (float) $row['value'] / $pivot;
        $update->execute(['value' => $value, 'inverse' => currencyInverse($value), 'id' => (int) $row['id']]);
    }
    $conn->exec("UPDATE currency SET `default`='2'");
    $set = $conn->prepare("UPDATE currency SET `default`='1', status='1', nouse='2', rate=1, value=1, inverse_value=1 WHERE id=:id");
    $set->execute(['id' => $newBaseId]);
    if ($oldBaseId > 0 && $oldBaseId !== $newBaseId) {
        $conn->prepare("UPDATE currency SET rate=2 WHERE id=:id AND nouse='2'")->execute(['id' => $oldBaseId]);
    }
    $conn->prepare('UPDATE settings SET site_currency=:id WHERE id=1')->execute(['id' => $newBaseId]);
}

/** @return array{updated:int,missing:array<int,string>,date:string} */
function currencyApplyFloatrates($conn, int $baseCurrencyId, bool $autoOnly = true): array
{
    $stmt = $conn->prepare("SELECT id, name FROM currency WHERE id=:id AND nouse='2' LIMIT 1");
    $stmt->execute(['id' => $baseCurrencyId]);
    $base = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$base) throw new InvalidArgumentException('Base currency is unavailable.');
    $baseCode = currencyNormaliseCode($base['name']);
    $feed = currencyFetchFloatrates($baseCode);
    if (!$feed['success']) throw new RuntimeException($feed['error']);

    $sql = "SELECT id, name FROM currency WHERE nouse='2' AND status='1'" . ($autoOnly ? ' AND rate=2' : '');
    $rows = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $update = $conn->prepare('UPDATE currency SET value=:value, inverse_value=:inverse, rate_updated_at=NOW() WHERE id=:id');
    $updated = 0;
    $missing = [];
    $date = '';
    foreach ($rows as $row) {
        $code = currencyNormaliseCode($row['name']);
        if ($code === $baseCode) continue;
        if (!isset($feed['rates'][$code])) {
            $missing[] = $code;
            continue;
        }
        $item = $feed['rates'][$code];
        $update->execute(['value' => $item['rate'], 'inverse' => $item['inverse_rate'], 'id' => (int) $row['id']]);
        $updated++;
        if ($date === '' && $item['date'] !== '') $date = $item['date'];
    }
    $conn->prepare('UPDATE currency SET value=1, inverse_value=1, rate=1, rate_updated_at=NOW() WHERE id=:id')
        ->execute(['id' => $baseCurrencyId]);
    return ['updated' => $updated, 'missing' => $missing, 'date' => $date];
}

/**
 * Import every currency returned by the configured provider and make it
 * available to users. Existing manual symbols and sort order are preserved.
 *
 * @return array{imported:int,updated:int,total:int,date:string}
 */
function currencyImportFloatratesCatalogue($conn, int $baseCurrencyId): array
{
    $baseStmt = $conn->prepare("SELECT id, name FROM currency WHERE id=:id LIMIT 1");
    $baseStmt->execute(['id' => $baseCurrencyId]);
    $base = $baseStmt->fetch(PDO::FETCH_ASSOC);
    if (!$base) throw new InvalidArgumentException('Base currency is unavailable.');
    $baseCode = currencyNormaliseCode($base['name']);
    $feed = currencyFetchFloatrates($baseCode);
    if (!$feed['success']) throw new RuntimeException($feed['error']);

    $existingRows = $conn->query('SELECT id, name, symbol, sort_order, rate FROM currency')->fetchAll(PDO::FETCH_ASSOC);
    $existing = [];
    $maxOrder = 0;
    foreach ($existingRows as $row) {
        $existing[currencyNormaliseCode($row['name'])] = $row;
        $maxOrder = max($maxOrder, (int) $row['sort_order']);
    }
    $update = $conn->prepare("UPDATE currency SET display_name=:display_name, numeric_code=:numeric_code, value=:value,
        inverse_value=:inverse, symbol=:symbol, rate=2, rate_updated_at=NOW() WHERE id=:id");
    $updateMetadata = $conn->prepare("UPDATE currency SET display_name=:display_name, numeric_code=:numeric_code,
        symbol=:symbol WHERE id=:id");
    $insert = $conn->prepare("INSERT INTO currency
        (sort_order, symbol, value, name, display_name, numeric_code, status, `default`, nouse, rate, inverse_value, rate_updated_at)
        VALUES (:sort_order, :symbol, :value, :name, :display_name, :numeric_code, '1', '2', '2', 2, :inverse, NOW())");
    $imported = 0;
    $updated = 0;
    $date = '';
    foreach ($feed['rates'] as $code => $item) {
        if ($date === '' && $item['date'] !== '') $date = $item['date'];
        if (isset($existing[$code])) {
            $row = $existing[$code];
            $dbSymbol = trim((string) $row['symbol']);
            $symbol = ($dbSymbol !== '' && $dbSymbol !== '?') ? $dbSymbol : currencySymbolForCode($code);
            $params = ['display_name'=>$item['name'], 'numeric_code'=>$item['numeric_code'], 'symbol'=>$symbol, 'id'=>(int)$row['id']];
            if ((int) $row['rate'] === 1 || (int) $row['id'] === $baseCurrencyId) {
                $updateMetadata->execute($params);
            } else {
                $update->execute($params + ['value'=>$item['rate'], 'inverse'=>$item['inverse_rate']]);
            }
            $updated++;
        } else {
            $maxOrder++;
            $insert->execute([
                'sort_order' => $maxOrder, 'symbol' => currencySymbolForCode($code),
                'value' => $item['rate'], 'name' => $code, 'display_name' => $item['name'],
                'numeric_code' => $item['numeric_code'], 'inverse' => $item['inverse_rate'],
            ]);
            $imported++;
        }
    }
    $conn->prepare("UPDATE currency SET display_name=COALESCE(NULLIF(display_name,''),name), value=1,
        inverse_value=1, status='1', nouse='2', rate=1, `default`='1', rate_updated_at=NOW() WHERE id=:id")
        ->execute(['id' => $baseCurrencyId]);
    $conn->prepare("UPDATE currency SET `default`='2' WHERE id<>:id")->execute(['id' => $baseCurrencyId]);
    return ['imported' => $imported, 'updated' => $updated, 'total' => count($feed['rates']) + 1, 'date' => $date];
}
