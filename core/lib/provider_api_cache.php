<?php

/**
 * Short-lived cache for expensive SMM provider catalogue/balance requests.
 * The cache key changes whenever the provider URL or API key changes.
 */
function providerApiCachedAction(
    $apiClient,
    array $provider,
    string $action,
    int $ttlSeconds = 180,
    bool $forceRefresh = false
) {
    if (!in_array($action, ['services', 'balance'], true)) {
        throw new InvalidArgumentException('Unsupported provider API cache action.');
    }
    if (empty($provider['id']) || empty($provider['api_url']) || !array_key_exists('api_key', $provider)) {
        throw new InvalidArgumentException('Incomplete provider configuration.');
    }

    $ttlSeconds = max(30, min(900, $ttlSeconds));
    $fingerprint = hash('sha256', implode('|', [
        (string) $provider['id'],
        (string) $provider['api_url'],
        (string) $provider['api_key'],
        $action,
    ]));
    $cacheDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'royalpanel_provider_cache';
    if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0700, true) && !is_dir($cacheDir)) {
        return providerApiDirectAction($apiClient, $provider, $action);
    }

    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . $fingerprint . '.json';
    $lockHandle = @fopen($cacheFile . '.lock', 'c+');
    if (!$lockHandle) {
        return providerApiDirectAction($apiClient, $provider, $action);
    }

    try {
        if (!flock($lockHandle, LOCK_EX)) {
            return providerApiDirectAction($apiClient, $provider, $action);
        }

        clearstatcache(true, $cacheFile);
        if (!$forceRefresh && is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) <= $ttlSeconds) {
            $cached = providerApiDecodeCacheFile($cacheFile);
            if (providerApiPayloadIsValid($cached, $action)) {
                return $cached;
            }
        }

        $stale = is_file($cacheFile) ? providerApiDecodeCacheFile($cacheFile) : null;
        $payload = providerApiDirectAction($apiClient, $provider, $action);
        if (!providerApiPayloadIsValid($payload, $action)) {
            // A recently expired catalogue is safer than failing an in-progress
            // wizard because of a temporary provider timeout.
            if (providerApiPayloadIsValid($stale, $action) &&
                (time() - (int) filemtime($cacheFile)) <= 3600) {
                return $stale;
            }
            return $payload;
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded)) {
            $tempFile = $cacheFile . '.' . bin2hex(random_bytes(6)) . '.tmp';
            if (@file_put_contents($tempFile, $encoded, LOCK_EX) !== false) {
                @rename($tempFile, $cacheFile);
            } else {
                @unlink($tempFile);
            }
        }
        return $payload;
    } finally {
        @flock($lockHandle, LOCK_UN);
        @fclose($lockHandle);
    }
}

function providerApiDirectAction($apiClient, array $provider, string $action)
{
    return $apiClient->action(
        ['key' => (string) $provider['api_key'], 'action' => $action],
        (string) $provider['api_url']
    );
}

function providerApiDecodeCacheFile(string $cacheFile)
{
    $json = @file_get_contents($cacheFile);
    if (!is_string($json) || $json === '') {
        return null;
    }
    return json_decode($json);
}

function providerApiPayloadIsValid($payload, string $action): bool
{
    if (is_object($payload) && isset($payload->error)) {
        return false;
    }
    if (is_array($payload) && isset($payload['error'])) {
        return false;
    }
    if ($action === 'services') {
        return is_array($payload) && count($payload) > 0;
    }
    return is_object($payload) || is_array($payload);
}

function providerServicesIndex($services): array
{
    if (is_object($services)) {
        $services = [$services];
    }
    if (!is_array($services)) {
        return [];
    }

    $indexed = [];
    foreach ($services as $service) {
        if (is_array($service)) {
            $service = (object) $service;
        }
        if (!is_object($service) || !isset($service->service)) {
            continue;
        }
        $id = trim((string) $service->service);
        if ($id !== '') {
            $indexed[$id] = $service;
        }
    }
    return $indexed;
}
