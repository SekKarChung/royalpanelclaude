<?php
/**
 * POST /api/v2 action=add must place orders under MySQL 8 strict mode
 * (STRICT_TRANS_TABLES), and reject a malformed expiry instead of crashing.
 * Uses its own disposable royalpanel_backend_test_* database.
 * Run: DB_HOST=... DB_USER=... DB_PASS=... php tests/backend/api_order_strict_test.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2);
foreach (['DB_HOST', 'DB_USER', 'DB_PASS'] as $field) {
    if (getenv($field) === false) throw new RuntimeException($field . ' must be explicitly configured');
}
$host = (string) getenv('DB_HOST');
if (strpbrk($host, ";\r\n") !== false) throw new RuntimeException('Invalid database host');
$server = new PDO('mysql:host=' . $host . ';charset=utf8mb4', (string) getenv('DB_USER'), (string) getenv('DB_PASS'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$name = 'royalpanel_backend_test_apistrict_' . bin2hex(random_bytes(6));
$previousName = getenv('DB_NAME');
$failures = 0;

function expect(bool $ok, string $label): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . "  {$label}\n";
    if (!$ok) $failures++;
}

/** Insert a row, filling every other required column with a neutral value. */
function seedRow(PDO $db, string $table, array $values): int
{
    foreach ($db->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $field = $column['Field']; $type = $column['Type'];
        if (array_key_exists($field, $values) || str_contains($column['Extra'], 'auto_increment')
            || str_contains($column['Extra'], 'GENERATED') || $column['Null'] === 'YES' || $column['Default'] !== null) continue;
        if (str_starts_with($type, 'enum(')) { preg_match("/enum\\('([^']*)'/", $type, $m); $values[$field] = $m[1]; }
        elseif (preg_match('/date|time/', $type)) $values[$field] = date('Y-m-d H:i:s');
        elseif (preg_match('/int|double|float|decimal/', $type)) $values[$field] = 0;
        else $values[$field] = '';
    }
    $keys = array_keys($values);
    $stmt = $db->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $keys) . '`) VALUES ('
        . implode(',', array_fill(0, count($keys), '?')) . ')');
    $stmt->execute(array_values($values));
    return (int) $db->lastInsertId();
}

/** POST one request through api.php in a separate process; returns the decoded JSON reply. */
function apiPost(array $post): array
{
    $process = proc_open([PHP_BINARY, __DIR__ . '/api_order_worker.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start the API worker');
    fwrite($pipes[0], json_encode($post)); fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]); $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    proc_close($process);
    $GLOBALS['apiLastStderr'] = $err;
    $json = json_decode(trim($out), true);
    if (!is_array($json)) throw new RuntimeException("API worker returned no JSON.\nstdout: {$out}\nstderr: {$err}");
    return $json;
}

function orderRow(PDO $db, array $reply): ?array
{
    $id = (int) ($reply['order'] ?? 0);
    if ($id <= 0) return null;
    $stmt = $db->prepare('SELECT * FROM orders WHERE order_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

try {
    $server->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4');
    putenv('DB_NAME=' . $name);
    $db = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4', (string) getenv('DB_USER'),
        (string) getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec((string) file_get_contents($root . '/db/schema.sql'));

    // The fixture is only meaningful if strict mode really rejects a missing column here.
    $strict = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4', (string) getenv('DB_USER'),
        (string) getenv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $strict->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
    try {
        $strict->exec("INSERT INTO orders SET client_id=1, service_id=1, order_error='-', order_profit=0, order_quantity=1,
            order_extras='', order_url='', order_create=NOW(), last_check=NOW()");
        expect(false, 'strict mode rejects an order insert without order_detail');
    } catch (PDOException $e) {
        expect(str_contains($e->getMessage(), '1364'), 'strict mode rejects an order insert without order_detail');
    }

    $apiKey = 'strict-mode-api-key';
    $clientId = seedRow($db, 'clients', ['apikey' => $apiKey, 'balance' => 1000, 'balance_type' => 2, 'client_type' => 2,
        'debit_limit' => 0, 'spent' => 0, 'coustm_rate' => 0]);
    $categoryId = seedRow($db, 'categories', ['category_name' => 'Fixture', 'category_type' => '2', 'category_secret' => '2']);
    $providerId = seedRow($db, 'service_api', ['api_name' => 'Fixture provider', 'api_url' => 'https://provider.invalid/api/v2']);
    $service = static function (array $values) use ($db, $categoryId): int {
        return seedRow($db, 'services', $values + ['category_id' => $categoryId, 'service_name' => 'Fixture',
            'service_type' => '2', 'service_secret' => '2', 'service_price' => 2, 'service_min' => 10,
            'service_max' => 10000, 'service_api' => 0, 'api_service' => 0, 'service_dripfeed' => '1']);
    };
    $local = $service(['service_package' => '1']);
    $provider = $service(['service_package' => '1', 'service_api' => $providerId, 'api_service' => 501]);
    $comments = $service(['service_package' => '3', 'service_api' => $providerId, 'api_service' => 502, 'service_min' => 1]);
    $drip = $service(['service_package' => '1', 'service_api' => $providerId, 'api_service' => 503, 'service_dripfeed' => '2']);
    $subscription = $service(['service_package' => '11', 'service_api' => $providerId, 'api_service' => 504]);
    $localSubscription = $service(['service_package' => '11']);

    $add = static fn(array $fields): array => apiPost(['key' => $apiKey, 'action' => 'add'] + $fields);

    $reply = $add(['service' => $local, 'link' => 'https://example.invalid/a', 'quantity' => '100']);
    $row = orderRow($db, $reply);
    expect($row !== null && $row['order_detail'] === '' && (int) $row['order_quantity'] === 100
        && (float) $row['order_profit'] === 0.2, 'local order is stored (' . json_encode($reply) . ')');

    $reply = $add(['service' => $provider, 'link' => 'https://example.invalid/b', 'quantity' => '100']);
    $row = orderRow($db, $reply);
    expect($row !== null && $row['order_detail'] === 'cronpending' && (float) $row['order_profit'] === 0.0
        && (int) $row['order_quantity'] === 100 && (int) $row['subscriptions_delay'] === 0,
        'provider order is stored and queued (' . json_encode($reply) . ')');

    $reply = $add(['service' => $comments, 'link' => 'https://example.invalid/c', 'comments' => "first\nsecond"]);
    $row = orderRow($db, $reply);
    expect($row !== null && (int) $row['order_quantity'] === 2, 'custom-comments order is stored (' . json_encode($reply) . ')');

    $reply = $add(['service' => $drip, 'link' => 'https://example.invalid/d', 'quantity' => '100', 'runs' => '2', 'interval' => '5']);
    $row = orderRow($db, $reply);
    expect($row !== null && $row['dripfeed'] === '2' && (int) $row['dripfeed_totalquantity'] === 200,
        'drip-feed order is stored (' . json_encode($reply) . ')');

    $subscriptionFields = ['link' => 'https://example.invalid/e', 'username' => 'fixture_user', 'min' => '10',
        'max' => '20', 'posts' => '5', 'expiry' => '2031-01-31'];
    $reply = $add(['service' => $subscription] + $subscriptionFields);
    $row = orderRow($db, $reply);
    expect($row !== null && $row['subscriptions_type'] === '2' && (int) $row['order_quantity'] === 0
        && (int) $row['subscriptions_min'] === 10 && (int) $row['subscriptions_max'] === 20
        && (int) $row['subscriptions_posts'] === 5 && (int) $row['subscriptions_delay'] === 0
        && $row['subscriptions_expiry'] === '2031-01-31',
        'subscription order with no delay is stored (' . json_encode($reply) . ')');

    $reply = $add(['service' => $localSubscription, 'link' => 'https://example.invalid/f'] + $subscriptionFields);
    $row = orderRow($db, $reply);
    expect($row !== null && (int) $row['order_quantity'] === 0 && $row['subscriptions_type'] === '2'
        && $row['subscriptions_username'] === 'fixture_user' && (int) $row['subscriptions_min'] === 10
        && (int) $row['subscriptions_max'] === 20 && (int) $row['subscriptions_posts'] === 5
        && $row['subscriptions_expiry'] === '2031-01-31',
        'local subscription order is stored with its subscription fields (' . json_encode($reply) . ')');

    $reply = $add(['service' => $subscription, 'delay' => 'soon'] + $subscriptionFields);
    expect(($reply['status'] ?? null) === 107 && ($reply['error'] ?? '') === 'Invalid value for field: delay',
        'non-numeric delay is rejected (' . json_encode($reply) . ')');

    $before = (int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $reply = $add(['service' => $provider, 'link' => 'https://example.invalid/g', 'quantity' => '100', 'expiry' => ['1']]);
    expect(($reply['status'] ?? null) === 107 && ($reply['error'] ?? '') === 'Invalid value for field: expiry'
        && (int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $before,
        'expiry[] is rejected without a crash (' . json_encode($reply) . ')');

    foreach (['quantity' => ['100'], 'min' => ['10']] as $field => $value) {
        $reply = $add(['service' => $provider, 'link' => 'https://example.invalid/h', 'quantity' => '100', $field => $value]);
        expect(($reply['status'] ?? null) === 107 && ($reply['error'] ?? '') === 'Invalid value for field: ' . $field
            && !str_contains((string) ($GLOBALS['apiLastStderr'] ?? ''), 'Array to string')
            && (int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $before,
            $field . '[] is rejected without a PHP warning (' . json_encode($reply) . ')');
    }

    $balance = (float) $db->query('SELECT balance FROM clients WHERE client_id = ' . $clientId)->fetchColumn();
    // 0.2 local + 0.2 provider + 0.004 comments + 0.4 drip-feed; subscriptions are charged per delivery.
    expect(abs($balance - (1000 - 0.804)) < 0.000001, 'client is charged exactly once per placed order');

    // Rates keep all 8 stored decimals, as on the new-order page (client_price() rounded to 4).
    $precise = $service(['service_package' => '1', 'service_price' => '2.12345678']);
    $reply = $add(['service' => $precise, 'link' => 'https://example.invalid/i', 'quantity' => '1000']);
    $row = orderRow($db, $reply);
    expect($row !== null && (string) $row['order_charge'] === '2.12345678',
        'API charge uses the exact 8-decimal rate (' . json_encode($row['order_charge'] ?? $reply) . ')');
} finally {
    $server->exec('DROP DATABASE IF EXISTS `' . $name . '`');
    putenv($previousName === false ? 'DB_NAME' : 'DB_NAME=' . $previousName);
}

echo $failures === 0 ? "\nAll API strict-mode order checks passed\n" : "\n{$failures} API strict-mode order check(s) failed\n";
exit($failures === 0 ? 0 : 1);
