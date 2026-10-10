<?php
if (!defined("PATH")) {
    define("PATH", realpath(__DIR__ . "/.."));
}
if (!defined("SUBFOLDER")) {
    define("SUBFOLDER", false);
}

// Determine if running in development mode (default: production-safe)
$isDev = (getenv("APP_ENV") === "development") || (getenv("APP_DEBUG") === "true");
$isCli = PHP_SAPI === 'cli';

// Helper: exit with appropriate status for CLI vs web
$configFail = function(string $msg) use ($isCli): void {
    if ($isCli) {
        fwrite(STDERR, "FATAL: {$msg}\n");
        exit(1);
    }
    if (!headers_sent()) {
        header("HTTP/1.1 500 Internal Server Error");
    }
    exit("Server misconfiguration: {$msg}");
};

// Host header validation to prevent Host Header Injection
if (isset($_SERVER["HTTP_HOST"])) {
    $allowedHostsEnv = getenv("ALLOWED_HOSTS");
    if ($allowedHostsEnv === false || $allowedHostsEnv === "") {
        if ($isDev) {
            $allowedHosts = ["localhost", "127.0.0.1", "127.0.0.1:8080", "127.0.0.1:8000", "127.0.0.1:8005"];
        } else {
            $configFail("ALLOWED_HOSTS environment variable is required in production.");
        }
    } else {
        $allowedHosts = explode(",", $allowedHostsEnv);
    }
    $requestedHost = $_SERVER["HTTP_HOST"];
    if (!in_array($requestedHost, $allowedHosts, true)) {
        header("HTTP/1.1 400 Bad Request");
        exit("Invalid Host header");
    }
}

if (!defined("URL")) {
    if (isset($_SERVER["HTTP_HOST"])) {
        // Only trust X-Forwarded-Proto from trusted reverse proxies
        $trustProxy = false;
        if (function_exists("royalpanel_is_trusted_proxy")) {
            $trustProxy = royalpanel_is_trusted_proxy();
        } else {
            // Fallback: trust if on localhost
            $remoteAddr = $_SERVER["REMOTE_ADDR"] ?? "";
            $trustProxy = ($remoteAddr === "127.0.0.1" || $remoteAddr === "::1");
        }
        $isHttps =
            (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] === "on") ||
            ($trustProxy && isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) &&
                $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
        define(
            "URL",
            ($isHttps ? "https" : "http") . "://" . $_SERVER["HTTP_HOST"],
        );
    } else {
        define("URL", "http://127.0.0.1:8005");
    }
}
if (!defined("ADMIN_URL")) {
    define("ADMIN_URL", "admin");
}

// --- Production credential validation ---
$db_host = getenv("DB_HOST");
$db_name = getenv("DB_NAME");
$db_user = getenv("DB_USER");
$db_pass = getenv("DB_PASS");
$cronSecretKey = getenv("CRON_SECRET_KEY");
$appTimezone = getenv("APP_TIMEZONE");

if (!$isDev) {
    $missingVars = [];
    if (version_compare(PHP_VERSION, "8.2.0", "<")) {
        $missingVars[] = "PHP 8.2 or newer";
    }
    if ($db_host === false || $db_host === "") $missingVars[] = "DB_HOST";
    if ($db_name === false || $db_name === "") $missingVars[] = "DB_NAME";
    if ($db_user === false || $db_user === "") $missingVars[] = "DB_USER";
    if ($db_pass === false)              $missingVars[] = "DB_PASS";
    if ($cronSecretKey === false || $cronSecretKey === "") $missingVars[] = "CRON_SECRET_KEY";
    if ($appTimezone === false || $appTimezone === "") $missingVars[] = "APP_TIMEZONE";
    if (!empty($missingVars)) {
        $configFail("Missing required environment variables: " . implode(", ", $missingVars));
    }
}

// Development fallbacks (never used in production)
if ($isDev) {
    $db_host = $db_host ?: "localhost";
    $db_name = $db_name ?: "chung_royalpanel";
    $db_user = $db_user ?: "root";
    $db_pass = $db_pass !== false ? $db_pass : "";
    // Random dev-only placeholder — rotate in production via CRON_SECRET_KEY env var
    $cronSecretKey = $cronSecretKey ?: bin2hex(random_bytes(16));
    $appTimezone = $appTimezone ?: date_default_timezone_get();
}

if (!in_array($appTimezone, timezone_identifiers_list(), true)) {
    $configFail("APP_TIMEZONE must be a valid IANA timezone identifier.");
}
date_default_timezone_set($appTimezone);

// Cron security check
if (PHP_SAPI === 'cli') {
    $_GET['key'] = $cronSecretKey;
} elseif (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/cron/') !== false) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $token = '';
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = trim($matches[1]);
    }
    if ($token === '' || !hash_equals($cronSecretKey, $token)) {
        header('HTTP/1.1 401 Unauthorized');
        exit("Unauthorized access to cron.");
    }
    $_GET['key'] = $token;
}

return [
    "db" => [
        "name" => $db_name,
        "host" => $db_host,
        "user" => $db_user,
        "pass" => $db_pass,
        "charset" => "utf8mb4",
    ],
    "cron_secret_key" => $cronSecretKey,
    "rapidapi_key" => getenv("RAPIDAPI_KEY") ?: "",
    "debug" => [
        "enabled" => getenv("APP_DEBUG") === "true",
        "log_level" => getenv("APP_LOG_LEVEL") ?: "ERROR",
        "display_errors" => false,
        "log_queries" => getenv("APP_DEBUG") === "true",
        "log_api_calls" => getenv("APP_DEBUG") === "true",
        "log_ajax_payload" => getenv("APP_DEBUG") === "true",
    ],
];
