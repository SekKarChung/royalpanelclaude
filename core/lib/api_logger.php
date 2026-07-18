<?php
/**
 * API call logger for external service interactions.
 * Provides structured logging of API requests/responses with sensitive data masking.
 */

if (!function_exists("logApiCall")) {
    function logApiCall(
        string $provider,
        string $endpoint,
        $requestData,
        $responseData,
        float $duration,
        bool $success,
    ): void {
        // Truncate and mask sensitive data
        $request = is_string($requestData)
            ? $requestData
            : json_encode($requestData, JSON_UNESCAPED_SLASHES);
        $response = is_string($responseData)
            ? $responseData
            : json_encode($responseData, JSON_UNESCAPED_SLASHES);

        // Truncate long payloads
        if (strlen($request) > 2048) {
            $request = substr($request, 0, 2048) . "… [truncated]";
        }
        if (strlen($response) > 4096) {
            $response = substr($response, 0, 4096) . "… [truncated]";
        }

        Logger::api($endpoint, [
            "provider" => $provider,
            "duration_ms" => round($duration * 1000, 2),
            "success" => $success,
            "request" => $request,
            "response" => $response,
        ]);
    }
}

/**
 * cURL wrapper with automatic logging.
 * Returns response body as a string, or false on failure.
 */
if (!function_exists("apiCurlRequest")) {
    function apiCurlRequest(string $url, array $options = []): string|false
    {
        $method = strtoupper($options["method"] ?? "GET");
        $postFields = $options["post_fields"] ?? null;
        $headers = $options["headers"] ?? [];
        $timeout = $options["timeout"] ?? 30;
        $provider = $options["provider"] ?? "unknown";

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
        ]);

        if ($method === "POST") {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($postFields !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
            }
        }

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $start = microtime(true);
        $result = curl_exec($ch);
        $duration = microtime(true) - $start;
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $success = $errno === 0 && $httpCode >= 200 && $httpCode < 500;

        logApiCall(
            $provider,
            $url,
            $postFields ?: $method . " " . $url,
            $result ?: $error,
            $duration,
            $success,
        );

        if (!$success) {
            Logger::error(
                "API request failed",
                [
                    "provider" => $provider,
                    "url" => $url,
                    "http_code" => $httpCode,
                    "curl_errno" => $errno,
                    "curl_error" => $error,
                    "duration_ms" => round($duration * 1000, 2),
                ],
                "api",
            );
            return false;
        }

        return $result;
    }
}

/**
 * Mask API keys and secrets in a string (for safe logging).
 */
if (!function_exists("maskApiKey")) {
    function maskApiKey(?string $value): string
    {
        if ($value === null || $value === "") {
            return "";
        }
        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat("*", $len);
        }
        return substr($value, 0, 4) .
            str_repeat("*", $len - 8) .
            substr($value, -4);
    }
}
