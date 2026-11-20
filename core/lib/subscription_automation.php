<?php
/**
 * Subscription automation control: settings, scraper sessions, failure
 * detection and alerting. Pure PHP (no database): state lives in one JSON file
 * under private/automation/ so the cron and the admin panel share it.
 */

if (!function_exists('sa_dir')) {

    function sa_dir(): string
    {
        $override = getenv('SA_STATE_DIR');
        $dir = ($override !== false && $override !== '') ? $override : dirname(__DIR__, 2) . '/private/automation';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $deny = $dir . '/.htaccess';
        if (is_dir($dir) && !is_file($deny)) {
            @file_put_contents($deny, "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    /** Platform key => [label, packages, whether a saved browser session helps]. */
    function sa_platforms(): array
    {
        return [
            'instagram' => ['label' => 'Instagram', 'packages' => [11, 12]],
            'threads'   => ['label' => 'Threads',   'packages' => [13]],
            'telegram'  => ['label' => 'Telegram',  'packages' => [14]],
            'youtube'   => ['label' => 'YouTube',   'packages' => [15, 16, 17]],
            'vk'        => ['label' => 'VK',        'packages' => [18]],
            'tiktok'    => ['label' => 'TikTok',    'packages' => [19]],
        ];
    }

    /** Platforms that can use a saved Playwright storage-state session. */
    function sa_session_platforms(): array
    {
        return ['instagram', 'tiktok', 'vk', 'threads', 'youtube'];
    }

    function sa_platform_for_package($package): string
    {
        foreach (sa_platforms() as $key => $def) {
            if (in_array((int) $package, $def['packages'], true)) {
                return $key;
            }
        }
        return '';
    }

    function sa_defaults(): array
    {
        return [
            'mode'                 => 'self_hosted',   // self_hosted | adspower
            'proxy'                => '',
            'alerts_enabled'       => true,
            'alert_email'          => '',               // empty = settings.admin_mail
            'failure_threshold'    => 3,                // consecutive platform failures
            'alert_cooldown_min'   => 60,
            'auto_pause_enabled'   => true,             // stop hammering a blocked platform
            'auto_pause_min'       => 30,
            'platforms_enabled'    => array_fill_keys(array_keys(sa_platforms()), true),
        ];
    }

    function sa_state_file(): string
    {
        return sa_dir() . '/state.json';
    }

    function sa_empty_state(): array
    {
        return ['config' => [], 'health' => [], 'subs' => [], 'alerts' => []];
    }

    function sa_read_state(): array
    {
        $raw = @file_get_contents(sa_state_file());
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return sa_empty_state();
        }
        return array_merge(sa_empty_state(), $data);
    }

    /** Read-modify-write under an exclusive lock; $fn receives and returns the state. */
    function sa_update_state(callable $fn): array
    {
        $lock = @fopen(sa_dir() . '/state.lock', 'c');
        if ($lock === false) {
            return sa_read_state();
        }
        flock($lock, LOCK_EX);
        try {
            $state = $fn(sa_read_state());
            $tmp = sa_state_file() . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false) {
                @rename($tmp, sa_state_file());
            }
            return $state;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    function sa_config(?array $state = null): array
    {
        $state = $state ?? sa_read_state();
        $cfg = array_replace(sa_defaults(), is_array($state['config']) ? $state['config'] : []);
        $cfg['platforms_enabled'] = array_replace(
            sa_defaults()['platforms_enabled'],
            is_array($cfg['platforms_enabled']) ? $cfg['platforms_enabled'] : []
        );
        return $cfg;
    }

    /** Validate and normalise submitted settings; returns [config, errors]. */
    function sa_sanitize_config(array $in): array
    {
        $errors = [];
        $cfg = sa_defaults();
        $cfg['mode'] = (($in['mode'] ?? '') === 'adspower') ? 'adspower' : 'self_hosted';

        $proxy = trim((string) ($in['proxy'] ?? ''));
        if ($proxy !== '' && !preg_match('~^(https?|socks5)://[^\s/]+(:\d{1,5})?$~i', $proxy)) {
            $errors[] = 'Proxy must look like http://user:pass@host:port or socks5://host:port.';
            $proxy = '';
        }
        $cfg['proxy'] = $proxy;

        $cfg['alerts_enabled'] = !empty($in['alerts_enabled']);
        $email = trim((string) ($in['alert_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Alert email address is not valid.';
            $email = '';
        }
        $cfg['alert_email'] = $email;
        $cfg['failure_threshold'] = max(1, min(50, (int) ($in['failure_threshold'] ?? 3)));
        $cfg['alert_cooldown_min'] = max(5, min(1440, (int) ($in['alert_cooldown_min'] ?? 60)));
        $cfg['auto_pause_enabled'] = !empty($in['auto_pause_enabled']);
        $cfg['auto_pause_min'] = max(5, min(720, (int) ($in['auto_pause_min'] ?? 30)));
        foreach (array_keys(sa_platforms()) as $key) {
            $cfg['platforms_enabled'][$key] = !empty($in['platform_' . $key]);
        }
        return [$cfg, $errors];
    }

    // ---- Sessions (Playwright storage-state files) -------------------------

    function sa_session_path(string $platform): string
    {
        return sa_dir() . '/session_' . preg_replace('/[^a-z]/', '', $platform) . '.json';
    }

    /** Describe a saved session without exposing cookie values. */
    function sa_session_info(string $platform): array
    {
        $path = sa_session_path($platform);
        // An explicit env path (e.g. from .env) counts when no uploaded file exists.
        $envPath = getenv('SCRAPER_' . strtoupper($platform) . '_STATE');
        $source = 'uploaded';
        if (!is_file($path) && $envPath !== false && $envPath !== '' && is_file($envPath)) {
            $path = $envPath;
            $source = 'env';
        }
        if (!is_file($path)) {
            return ['exists' => false];
        }
        $data = json_decode((string) @file_get_contents($path), true);
        $cookies = is_array($data['cookies'] ?? null) ? $data['cookies'] : [];
        $expiries = [];
        foreach ($cookies as $cookie) {
            if (isset($cookie['expires']) && $cookie['expires'] > 0) {
                $expiries[] = (int) $cookie['expires'];
            }
        }
        $earliest = $expiries ? min($expiries) : null;
        return [
            'exists'     => true,
            'source'     => $source,
            'saved_at'   => (int) filemtime($path),
            'cookies'    => count($cookies),
            'expires_at' => $earliest,
            'expired'    => $earliest !== null && $earliest < time(),
        ];
    }

    /** Validate an uploaded storage-state JSON and store it. Returns null or an error string. */
    function sa_store_session(string $platform, string $json): ?string
    {
        if (!in_array($platform, sa_session_platforms(), true)) {
            return 'Unknown platform.';
        }
        if (strlen($json) > 1024 * 1024) {
            return 'Session file is larger than 1 MB.';
        }
        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['cookies'] ?? null) || !$data['cookies']) {
            return 'This is not a Playwright session file (no cookies found).';
        }
        $path = sa_session_path($platform);
        $tmp = $path . '.tmp';
        if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_SLASHES)) === false) {
            return 'Could not write the session file.';
        }
        @chmod($tmp, 0600);
        return @rename($tmp, $path) ? null : 'Could not save the session file.';
    }

    function sa_delete_session(string $platform): void
    {
        if (in_array($platform, sa_session_platforms(), true)) {
            @unlink(sa_session_path($platform));
        }
    }

    /** Export admin choices as environment variables for the Python scrapers. */
    function sa_apply_env(?array $state = null): void
    {
        $cfg = sa_config($state);
        putenv('SCRAPER_MODE=' . ($cfg['mode'] === 'adspower' ? 'adspower' : 'self_hosted'));
        if ($cfg['proxy'] !== '') {
            putenv('SCRAPER_PROXY=' . $cfg['proxy']);
        }
        foreach (sa_session_platforms() as $platform) {
            $path = sa_session_path($platform);
            if (is_file($path)) {
                putenv('SCRAPER_' . strtoupper($platform) . '_STATE=' . $path);
            }
        }
        if ($cfg['mode'] === 'self_hosted') {
            putenv('SCRAPER_INSTAGRAM_MODE=self_hosted');
        } else {
            putenv('SCRAPER_INSTAGRAM_MODE=');
        }
    }

    // ---- Failure detection --------------------------------------------------

    /**
     * Turn a scraper error string into a category plus what the admin should do.
     * scope: "platform" = the whole platform is affected, "account" = one account.
     */
    function sa_classify_error(string $error): array
    {
        $e = strtolower($error);
        $rules = [
            ['captcha', 'platform', 'CAPTCHA', ['captcha', 'drag the slider', 'verify to continue'],
                'Sign in on a normal browser, solve the check, save a fresh session here and upload it.'],
            ['blocked', 'platform', 'Bot challenge', ['bot challenge', 'challenge', 'checkpoint', 'unusual traffic'],
                'The site flagged this IP. Add a proxy, wait for the block to clear, or upload a signed-in session.'],
            ['login_required', 'platform', 'Login required', ['requires login', 'log in', 'login_required', 'not logged'],
                'Upload a signed-in session for this platform.'],
            ['rate_limited', 'platform', 'Rate limited', ['429', 'rate limit', 'too many requests'],
                'Slow down: wait for the pause to end, or add a proxy.'],
            ['environment', 'platform', 'Scraper not installed', ['no module named', "executable doesn't exist", 'playwright', 'script_not_found', 'could not start'],
                'Install Playwright and Chromium for the Python set in SCRAPER_PYTHON, then rerun.'],
            ['adspower', 'platform', 'AdsPower unreachable', ['adspower'],
                'Start AdsPower, enable its Local API, or switch the mode to Self-hosted.'],
            ['not_found', 'account', 'Account not found', ['http 404', 'not found', 'invalid ', 'incorrect username', 'http 410'],
                'The username is wrong, private or deleted. Contact the client or cancel the order.'],
            ['timeout', 'platform', 'Timed out', ['timeout', 'timed out', 'no result', 'wall-clock'],
                'The site was slow. It retries automatically; if it repeats, reduce parallel load or add a proxy.'],
            ['no_posts', 'account', 'No posts found', ['no posts', 'no dated', 'no reel', 'no public post', 'no result'],
                'The account may be private or empty. Check it manually; it retries with a growing delay.'],
        ];
        foreach ($rules as [$cat, $scope, $label, $needles, $action]) {
            foreach ($needles as $needle) {
                if ($e !== '' && strpos($e, $needle) !== false) {
                    return ['category' => $cat, 'scope' => $scope, 'label' => $label, 'action' => $action];
                }
            }
        }
        return [
            'category' => 'unknown', 'scope' => 'platform', 'label' => 'Unknown failure',
            'action' => 'Open logs/debug_cron_local_subs.log and look for the error near this subscription.',
        ];
    }

    function sa_blank_health(): array
    {
        return [
            'last_success' => 0, 'last_failure' => 0, 'consecutive_failures' => 0,
            'last_error' => '', 'category' => '', 'paused_until' => 0, 'last_alert' => 0,
            'successes_24h' => [], 'failures_24h' => [],
        ];
    }

    function sa_platform_paused(string $platform): bool
    {
        if ($platform === '') {
            return false;
        }
        $state = sa_read_state();
        if (empty(sa_config($state)['platforms_enabled'][$platform])) {
            return true;
        }
        return (int) ($state['health'][$platform]['paused_until'] ?? 0) > time();
    }

    /**
     * Record one scrape outcome. $notify is called as $notify(string $subject, string $body)
     * when an alert should be sent; failures in it never break the cron.
     */
    function sa_record_result(string $platform, int $subId, bool $ok, string $error = '', ?callable $notify = null): void
    {
        if ($platform === '') {
            return;
        }
        $cls = $ok ? null : sa_classify_error($error);
        $pending = null;
        sa_update_state(function (array $state) use ($platform, $subId, $ok, $error, $cls, &$pending) {
            $now = time();
            $cfg = sa_config($state);
            $h = array_replace(sa_blank_health(), $state['health'][$platform] ?? []);
            $h['successes_24h'] = array_values(array_filter($h['successes_24h'], fn($t) => $t > $now - 86400));
            $h['failures_24h'] = array_values(array_filter($h['failures_24h'], fn($t) => $t > $now - 86400));

            if ($ok) {
                $h['last_success'] = $now;
                $h['consecutive_failures'] = 0;
                $h['paused_until'] = 0;
                $h['successes_24h'][] = $now;
                unset($state['subs'][(string) $subId]);
            } else {
                $s = $state['subs'][(string) $subId] ?? ['fails' => 0];
                $s = [
                    'platform' => $platform, 'fails' => (int) $s['fails'] + 1, 'last_at' => $now,
                    'category' => $cls['category'], 'label' => $cls['label'], 'error' => mb_substr($error, 0, 300),
                ];
                $state['subs'][(string) $subId] = $s;
                $h['last_failure'] = $now;
                $h['last_error'] = mb_substr($error, 0, 300);
                $h['category'] = $cls['category'];
                $h['failures_24h'][] = $now;
                if ($cls['scope'] === 'platform') {
                    $h['consecutive_failures']++;
                    $blocking = in_array($cls['category'], ['captcha', 'blocked', 'login_required', 'rate_limited'], true);
                    if ($cfg['auto_pause_enabled'] && $blocking && $h['consecutive_failures'] >= 2) {
                        $h['paused_until'] = $now + $cfg['auto_pause_min'] * 60;
                    }
                    if (
                        $cfg['alerts_enabled']
                        && $h['consecutive_failures'] >= $cfg['failure_threshold']
                        && $now - (int) $h['last_alert'] >= $cfg['alert_cooldown_min'] * 60
                    ) {
                        $h['last_alert'] = $now;
                        $label = sa_platforms()[$platform]['label'];
                        $alert = [
                            'at' => $now, 'platform' => $platform, 'category' => $cls['category'],
                            'message' => "{$label} scraping failed {$h['consecutive_failures']} times in a row: {$cls['label']}. {$cls['action']}",
                        ];
                        array_unshift($state['alerts'], $alert);
                        $state['alerts'] = array_slice($state['alerts'], 0, 50);
                        $pending = $alert;
                    }
                }
            }
            $state['health'][$platform] = $h;
            if (count($state['subs']) > 500) {
                uasort($state['subs'], fn($a, $b) => $b['last_at'] <=> $a['last_at']);
                $state['subs'] = array_slice($state['subs'], 0, 500, true);
            }
            return $state;
        });

        if ($pending !== null && $notify !== null) {
            try {
                $notify('[Subscription automation] ' . sa_platforms()[$platform]['label'] . ' needs attention', $pending['message']);
            } catch (Throwable $e) {
                // Alerting must never break the cron.
            }
        }
    }

    /** Overall status for the page: ok | warning | down. */
    function sa_platform_status(array $h, array $cfg, string $platform): string
    {
        if (empty($cfg['platforms_enabled'][$platform])) {
            return 'disabled';
        }
        if ((int) ($h['paused_until'] ?? 0) > time()) {
            return 'paused';
        }
        $fails = (int) ($h['consecutive_failures'] ?? 0);
        if ($fails >= $cfg['failure_threshold']) {
            return 'down';
        }
        return $fails > 0 ? 'warning' : 'ok';
    }

    // ---- Environment + test run ---------------------------------------------

    /** Load <project>/.env into the process environment without overriding real variables. */
    function sa_load_dotenv(): void
    {
        $file = dirname(__DIR__, 2) . '/.env';
        if (!is_readable($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $k) && getenv($k) === false) {
                putenv($k . '=' . trim($v, " \t\"'"));
            }
        }
    }

    function sa_python(): string
    {
        sa_load_dotenv();
        $configured = getenv('SCRAPER_PYTHON');
        if ($configured !== false && $configured !== '') {
            return $configured;
        }
        $local = getenv('LOCALAPPDATA');
        if (PHP_OS_FAMILY === 'Windows' && $local && is_file($local . '\Programs\Python\Python314\python.exe')) {
            return $local . '\Programs\Python\Python314\python.exe';
        }
        return 'python';
    }

    /**
     * Run one real scrape through the same batch script the cron uses.
     * Returns ['ok' => bool, 'posts' => int, 'error' => string, 'seconds' => float].
     */
    function sa_run_test(string $platform, string $username, int $timeout = 90): array
    {
        $buckets = ['instagram' => 'ig', 'threads' => 'threads', 'telegram' => 'telegram',
                    'youtube' => 'youtube', 'vk' => 'vk', 'tiktok' => 'tiktok'];
        if (!isset($buckets[$platform]) || !preg_match('/^@?[A-Za-z0-9._-]{1,100}$/', $username)) {
            return ['ok' => false, 'posts' => 0, 'error' => 'Enter a valid platform and plain username.', 'seconds' => 0.0];
        }
        sa_load_dotenv();
        sa_apply_env();
        $script = __DIR__ . '/_batch_scraper.py';
        $out = tempnam(sys_get_temp_dir(), 'sa_out_');
        $err = tempnam(sys_get_temp_dir(), 'sa_err_');
        $started = microtime(true);
        $proc = @proc_open([sa_python(), $script, $buckets[$platform]],
            [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes);
        if (!is_resource($proc)) {
            @unlink($out);
            @unlink($err);
            return ['ok' => false, 'posts' => 0, 'error' => 'Could not start Python (' . sa_python() . ')', 'seconds' => 0.0];
        }
        fwrite($pipes[0], json_encode([['sub_id' => 1, 'username' => ltrim($username, '@'), 'min_posts' => 3, 'feed_type' => 'posts']]));
        fclose($pipes[0]);
        while (microtime(true) - $started < $timeout) {
            if (!proc_get_status($proc)['running']) {
                break;
            }
            usleep(150000);
        }
        $timedOut = proc_get_status($proc)['running'];
        if ($timedOut) {
            proc_terminate($proc, 9);
        }
        proc_close($proc);
        $line = '';
        foreach ((array) @file($out, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
            $line = $l;
        }
        $stderr = trim((string) @file_get_contents($err));
        @unlink($out);
        @unlink($err);
        $decoded = json_decode($line, true);
        $result = is_array($decoded['result'] ?? null) ? $decoded['result'] : [];
        $posts = is_array($result['posts'] ?? null) ? count($result['posts']) : 0;
        $error = (string) ($result['error'] ?? '');
        if ($timedOut) {
            $error = 'Timed out after ' . $timeout . ' seconds';
        } elseif ($error === '' && $posts === 0) {
            $error = $stderr !== '' ? mb_substr($stderr, -300) : 'No output from the scraper';
        }
        return ['ok' => $posts > 0, 'posts' => $posts, 'error' => $error, 'seconds' => round(microtime(true) - $started, 1)];
    }
}
