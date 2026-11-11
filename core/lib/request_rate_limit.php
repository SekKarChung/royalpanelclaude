<?php
/** Shared token budgets use database time, so application hosts share one clock. */
function royalpanelRateLimitConnection(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }
    // Reuse the database settings the application already resolved in
    // int/config.php (environment values in production, development
    // fallbacks in development). Reading getenv() directly broke every
    // request when DB_* variables were not exported to the process.
    $dbHost = $GLOBALS['db_host'] ?? getenv('DB_HOST');
    $dbName = $GLOBALS['db_name'] ?? getenv('DB_NAME');
    $dbUser = $GLOBALS['db_user'] ?? getenv('DB_USER');
    $dbPass = $GLOBALS['db_pass'] ?? getenv('DB_PASS');
    foreach (['host' => $dbHost, 'name' => $dbName, 'user' => $dbUser, 'pass' => $dbPass] as $field => $value) {
        if (!is_string($value) || ($value === '' && $field !== 'pass')) {
            throw new RuntimeException('Rate-limit database is not configured.');
        }
    }
    if (strpbrk($dbHost . $dbName, ";\r\n") !== false) {
        throw new RuntimeException('Invalid rate-limit database configuration.');
    }
    $connection = new PDO(
        'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4',
        $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET innodb_lock_wait_timeout=3',
        ]
    );
    return $connection;
}

function royalpanelDatabaseRateLimit(
    string $scope,
    string $identity,
    int $capacity,
    float $perSecond,
    ?PDO $connection = null
): bool {
    if ($capacity < 1 || !is_finite($perSecond) || $perSecond <= 0) {
        throw new InvalidArgumentException('Invalid rate budget.');
    }
    $connection ??= royalpanelRateLimitConnection();
    if ($connection->inTransaction()) {
        throw new RuntimeException('Rate limiter requires an independent transaction.');
    }
    $key = hash('sha256', $scope . "\0" . $identity);
    try {
        $connection->beginTransaction();
        // An upsert acquires an exclusive lock immediately. INSERT IGNORE followed
        // by FOR UPDATE can deadlock when concurrent requests first create a key.
        $create = $connection->prepare(
            'INSERT INTO request_buckets (bucket_key,tokens,updated_at,expires_at)
             VALUES (:key,:tokens,UNIX_TIMESTAMP(CURRENT_TIMESTAMP(6)),UNIX_TIMESTAMP()+86400)
             ON DUPLICATE KEY UPDATE bucket_key=VALUES(bucket_key)'
        );
        $create->execute(['key' => $key, 'tokens' => $capacity]);
        $find = $connection->prepare(
            'SELECT tokens,updated_at,UNIX_TIMESTAMP(CURRENT_TIMESTAMP(6)) AS now_at
             FROM request_buckets WHERE bucket_key=:key FOR UPDATE'
        );
        $find->execute(['key' => $key]);
        $row = $find->fetch(PDO::FETCH_ASSOC);
        $now = (float) $row['now_at'];
        $tokens = min($capacity, (float) $row['tokens'] + max(0, $now - (float) $row['updated_at']) * $perSecond);
        $allowed = $tokens >= 1;
        $update = $connection->prepare(
            'UPDATE request_buckets SET tokens=:tokens,updated_at=:now,expires_at=:expiry
             WHERE bucket_key=:key'
        );
        $update->execute([
            'tokens' => $allowed ? $tokens - 1 : $tokens,
            'now' => $now,
            'expiry' => $now + max(3600, ceil($capacity / $perSecond) * 2),
            'key' => $key,
        ]);
        $connection->commit();
        return $allowed;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw new RuntimeException('Rate limiting temporarily unavailable.', 0, $error);
    }
}
