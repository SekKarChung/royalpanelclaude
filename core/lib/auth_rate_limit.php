<?php
require_once __DIR__ . '/request_rate_limit.php';
/** Production uses shared database budgets; file budgets are development-only. */
function auth_rate_limit(string $scope, string $identity, int $maximum = 5, int $window = 60): bool
{
    if ($maximum < 1 || $window < 1) throw new InvalidArgumentException('Invalid rate limit.');
    $driver = getenv('AUTH_RATE_LIMIT_DRIVER') ?: (getenv('APP_ENV') === 'development' ? 'file' : 'database');
    if ($driver === 'database') return royalpanelDatabaseRateLimit('auth:'.$scope,$identity,$maximum,$maximum/$window);
    if ($driver !== 'file' || getenv('APP_ENV') !== 'development') throw new RuntimeException('Unsupported authentication rate-limit driver.');
    // Remove stale bucket files (about 1 in 200 calls). Buckets older than one hour can no longer matter.
    if (random_int(1, 200) === 1) {
        foreach (glob(sys_get_temp_dir() . '/royalpanel_auth_*.json') ?: [] as $stale) {
            if (@filemtime($stale) < time() - 3600) {
                @unlink($stale);
            }
        }
    }
    $path = sys_get_temp_dir() . '/royalpanel_auth_' . hash('sha256', $scope . "\0" . $identity) . '.json';
    $handle = @fopen($path, 'c+');
    if ($handle === false) throw new RuntimeException('Authentication temporarily unavailable.');
    $locked = false;
    try {
        if (!flock($handle, LOCK_EX)) throw new RuntimeException('Authentication temporarily unavailable.');
        $locked = true;
        $raw = stream_get_contents($handle);
        if ($raw === false) throw new RuntimeException('Authentication temporarily unavailable.');
        $attempts = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($attempts)) throw new RuntimeException('Authentication temporarily unavailable.');
        $now = time();
        $attempts = array_values(array_filter($attempts, static function ($t) use ($now, $window) {
            return is_int($t) && $t > $now - $window;
        }));
        if (count($attempts) >= $maximum) return false;
        $attempts[] = $now;
        $encoded = json_encode($attempts);
        if (!rewind($handle) || !ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
            throw new RuntimeException('Authentication temporarily unavailable.');
        }
        return true;
    } finally {
        if ($locked) flock($handle, LOCK_UN);
        fclose($handle);
    }
}
