<?php
/** File-backed, single-host atomic attempt budget. All hosts must share an atomic store. */
function auth_rate_limit(string $scope, string $identity, int $maximum = 5, int $window = 60): bool
{
    if ($maximum < 1 || $window < 1) throw new InvalidArgumentException('Invalid rate limit.');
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
