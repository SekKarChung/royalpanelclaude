<?php
/**
 * Centralized Logger & Debug System for RoyalPanel
 *
 * Provides structured, categorized logging, error/exception handling,
 * and diagnostic utilities across the entire application.
 *
 * Log files are stored in PROJECT_ROOT/logs/ with automatic rotation.
 *
 * Usage:
 *   Logger::info('Message', ['context' => 'data']);
 *   Logger::error('Something failed', ['exception' => $e]);
 *   Logger::query('SELECT ...', ['params' => [...], 'time' => 0.05]);
 */

// Prevent double-loading
if (class_exists('Logger', false)) {
    return;
}

if (!function_exists('array_is_list')) {
    /**
     * Polyfill for array_is_list (introduced in PHP 8.1)
     * Matches official PHP specification.
     */
    function array_is_list(array $array): bool
    {
        if (empty($array)) {
            return true;
        }
        $expectedKey = 0;
        foreach ($array as $key => $value) {
            if ($key !== $expectedKey) {
                return false;
            }
            $expectedKey++;
        }
        return true;
    }
}

define('LOGGER_LOADED', true);

class Logger
{
    // Log levels
    const DEBUG = 'DEBUG';
    const INFO  = 'INFO';
    const WARN  = 'WARN';
    const ERROR = 'ERROR';
    const FATAL = 'FATAL';

    // Category → file mapping
    const CATEGORIES = [
        'app'   => 'app.log',
        'error' => 'errors.log',
        'db'    => 'db.log',
        'api'   => 'api.log',
        'cron'  => 'cron.log',
        'ajax'  => 'ajax.log',
        'js'    => 'js_errors.log',
    ];

    private static $logDir = null;
    private static $requestId = null;
    private static $startTime = null;
    private static $config = null;

    // Level ordering for filtering
    private static $levelOrder = [
        'DEBUG' => 0,
        'INFO'  => 1,
        'WARN'  => 2,
        'ERROR' => 3,
        'FATAL' => 4,
    ];

    /**
     * Initialize the logger. Called once from int/int.php.
     */
    public static function init(array $config = []): void
    {
        self::$config = $config;
        self::$logDir = realpath(__DIR__ . '/../../logs');
        if (!self::$logDir) {
            self::$logDir = __DIR__ . '/../../logs';
            @mkdir(self::$logDir, 0777, true);
        }

        // Generate unique request ID for tracing
        if (self::$requestId === null) {
            self::$requestId = uniqid('req_', true);
        }

        if (self::$startTime === null) {
            self::$startTime = microtime(true);
        }

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * Get a config value with default fallback.
     */
    private static function config(string $key, $default = null)
    {
        if (self::$config === null) {
            return $default;
        }
        return array_key_exists($key, self::$config)
            ? self::$config[$key]
            : $default;
    }

    /**
     * Check if logging is globally enabled.
     */
    private static function isEnabled(): bool
    {
        return self::config('enabled', true);
    }

    /**
     * Check if the given level should be logged (respects log_level config).
     */
    private static function shouldLog(string $level): bool
    {
        if (in_array($level, [self::ERROR, self::FATAL], true)) return true;
        if (!self::isEnabled()) return false;
        $configLevel = strtoupper(self::config('log_level', 'DEBUG'));
        $configOrder = self::$levelOrder[$configLevel] ?? 0;
        $levelOrder  = self::$levelOrder[$level] ?? 0;
        return $levelOrder >= $configOrder;
    }

    // -----------------------------------------------------------------------
    //  Public API
    // -----------------------------------------------------------------------

    public static function debug(string $message, array $context = [], string $category = 'app'): void
    {
        self::log(self::DEBUG, $message, $context, $category);
    }

    public static function info(string $message, array $context = [], string $category = 'app'): void
    {
        self::log(self::INFO, $message, $context, $category);
    }

    public static function warn(string $message, array $context = [], string $category = 'app'): void
    {
        self::log(self::WARN, $message, $context, $category);
    }

    public static function error(string $message, array $context = [], string $category = 'error'): void
    {
        self::log(self::ERROR, $message, $context, $category);
    }

    /**
     * Log a database query.
     */
    public static function query(string $sql, array $context = []): void
    {
        $time = $context['time'] ?? 0;
        $level = ($time > 0.5) ? self::WARN : self::DEBUG;
        $context['slow'] = ($time > 0.5);
        self::log($level, $sql, $context, 'db');
    }

    /**
     * Log an API call.
     */
    public static function api(string $endpoint, array $context = []): void
    {
        self::log(self::INFO, $endpoint, $context, 'api');
    }

    /**
     * Log a cron job event.
     */
    public static function cron(string $message, array $context = []): void
    {
        self::log(self::INFO, $message, $context, 'cron');
    }

    /**
     * Log an AJAX request.
     */
    public static function ajax(string $action, array $context = []): void
    {
        self::log(self::INFO, $action, $context, 'ajax');
    }

    /**
     * Log a JavaScript client-side error.
     */
    public static function jsError(string $message, array $context = []): void
    {
        self::log(self::ERROR, $message, $context, 'js');
    }

    /**
     * Get the elapsed time since initialization in seconds.
     */
    public static function elapsed(): float
    {
        return microtime(true) - (self::$startTime ?? microtime(true));
    }

    /**
     * Get the current request ID.
     */
    public static function getRequestId(): string
    {
        return self::$requestId ?? 'unknown';
    }

    // -----------------------------------------------------------------------
    //  Core Logging
    // -----------------------------------------------------------------------

    private static function log(string $level, string $message, array $context, string $category): void
    {
        if (!self::shouldLog($level)) {
            return;
        }

        // Resolve caller info (file + line)
        $caller = self::getCaller();

        // Build the log entry
        $entry = [
            'timestamp'  => date('Y-m-d H:i:s.v'),
            'level'      => $level,
            'message'    => in_array($level, [self::ERROR, self::FATAL], true) ? 'Operational error' : $message,
            'category'   => $category,
            'request_id' => self::$requestId,
            'elapsed_ms' => round(self::elapsed() * 1000, 2),
            'caller'     => $caller,
            'context'    => self::maskSensitive($context),
        ];

        // Add session/user context if available
        if (isset($_SESSION)) {
            $entry['session_user'] = $_SESSION['neira_userid'] ?? null;
            $entry['session_login'] = $_SESSION['neira_userlogin'] ?? false;
        }

        // Add IP if available
        if (function_exists('GetIP')) {
            $entry['ip'] = GetIP();
        } elseif (isset($_SERVER['REMOTE_ADDR'])) {
            $entry['ip'] = $_SERVER['REMOTE_ADDR'];
        }

        // Add request URI
        if (isset($_SERVER['REQUEST_URI'])) {
            $entry['uri'] = '/[redacted]';
        }
        if (isset($_SERVER['REQUEST_METHOD'])) {
            $entry['method'] = $_SERVER['REQUEST_METHOD'];
        }

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;

        // Write to file
        self::writeLog($category, $line);

        // Also write errors to the master error log
        if (in_array($level, [self::ERROR, self::FATAL], true) && $category !== 'error') {
            self::writeLog('error', $line);
        }
    }

    // -----------------------------------------------------------------------
    //  Error / Exception Handlers
    // -----------------------------------------------------------------------

    /**
     * Custom PHP error handler - converts errors to ErrorException.
     */
    public static function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if (!(error_reporting() & $severity)) {
            // Error level not included in error_reporting
            return false;
        }

        $level = self::severityToLevel($severity);
        self::log($level, $message, [
            'file' => $file,
            'line' => $line,
            'type' => self::errorTypeName($severity),
        ], 'error');

        // For fatal-level errors, let the shutdown handler deal with it
        if (in_array($severity, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            return false;
        }

        return true; // Prevent PHP internal handler
    }

    /**
     * Uncaught exception handler.
     */
    public static function handleException(\Throwable $e): void
    {
        self::log(self::FATAL, 'Uncaught exception', [
            'exception_class' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine(),
        ], 'error');
        $message = 'An internal error occurred. Reference: ' . self::getRequestId();
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $message . PHP_EOL);
            exit(1);
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Cache-Control: no-store');
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $message;

    }

    /**
     * Shutdown handler for fatal errors.
     */
    public static function handleShutdown(): void
    {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            self::log(self::FATAL, 'Fatal error', [
                'file' => $error['file'],
                'line' => $error['line'],
                'type' => self::errorTypeName($error['type']),
            ], 'error');
        }
    }

    // -----------------------------------------------------------------------
    //  Internal Helpers
    // -----------------------------------------------------------------------

    /**
     * Write a log line to the appropriate file, with rotation.
     */
    private static function writeLog(string $category, string $line): void
    {
        $filename = self::CATEGORIES[$category] ?? 'app.log';
        $filepath = self::$logDir . '/' . $filename;

        // Rotate if needed (max 10MB)
        if (is_file($filepath) && filesize($filepath) > 10 * 1024 * 1024) {
            self::rotateFile($filepath);
        }

        @file_put_contents($filepath, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Rotate a log file, keeping up to 5 rotated copies.
     */
    private static function rotateFile(string $filepath): void
    {
        for ($i = 4; $i >= 1; $i--) {
            $old = $filepath . '.' . $i . '.log';
            $new = $filepath . '.' . ($i + 1) . '.log';
            if (is_file($old)) {
                @rename($old, $new);
            }
        }
        if (is_file($filepath)) {
            @rename($filepath, $filepath . '.1.log');
        }
    }

    /**
     * Resolve caller file and line from the backtrace.
     */
    private static function getCaller(): array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        // Skip Logger::log and Logger::{info,warn,error,...}
        $skipClasses = ['Logger', 'LoggedPDO'];
        foreach ($trace as $frame) {
            $class = $frame['class'] ?? '';
            // Skip Logger internal methods and LoggedPDO
            if (in_array($class, $skipClasses, true)) {
                continue;
            }
            // Also skip the error handler frames
            if (in_array($frame['function'] ?? '', ['handleError', 'handleException', 'handleShutdown'], true)) {
                continue;
            }
            return [
                'file' => $frame['file'] ?? 'unknown',
                'line' => $frame['line'] ?? 0,
                'function' => $frame['function'] ?? 'unknown',
            ];
        }
        return ['file' => 'unknown', 'line' => 0, 'function' => 'unknown'];
    }

    /**
     * Mask sensitive data in context arrays (passwords, tokens, keys, secrets).
     */
    private static function maskSensitive(array $data): array
    {
        $sensitiveKeys = ['password', 'pass', 'secret', 'token', 'api_key', 'apikey', 'key', 'credit_card', 'cvv'];
        $result = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string) $k);
            if (preg_match('/pass|secret|token|api.?key|authorization|cookie|credential|private.?key|cvv|card.?number|request.?body/i', $lk) || in_array($lk, ['error', 'exception', 'trace', 'sql', 'query', 'dsn', 'uri', 'url', 'body'], true) || in_array($lk, $sensitiveKeys, true)) {
                $result[$k] = '***redacted***';
            } elseif (is_array($v)) {
                $result[$k] = self::maskSensitive($v);
            } elseif (is_string($v) && strlen($v) > 512) {
                $result[$k] = substr($v, 0, 512) . '… [truncated]';
            } else {
                $result[$k] = $v;
            }
        }
        return $result;
    }

    /**
     * Convert PHP error severity to a Logger level.
     */
    private static function severityToLevel(int $severity): string
    {
        switch ($severity) {
            case E_WARNING:
            case E_USER_WARNING:
            case E_CORE_WARNING:
            case E_COMPILE_WARNING:
            case E_STRICT:
            case E_DEPRECATED:
            case E_USER_DEPRECATED:
                return self::WARN;
            case E_NOTICE:
            case E_USER_NOTICE:
                return self::INFO;
            default:
                return self::ERROR;
        }
    }

    /**
     * Get human-readable name for PHP error constant.
     */
    private static function errorTypeName(int $type): string
    {
        $names = [
            E_ERROR             => 'E_ERROR',
            E_WARNING           => 'E_WARNING',
            E_PARSE             => 'E_PARSE',
            E_NOTICE            => 'E_NOTICE',
            E_CORE_ERROR        => 'E_CORE_ERROR',
            E_CORE_WARNING      => 'E_CORE_WARNING',
            E_COMPILE_ERROR     => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING   => 'E_COMPILE_WARNING',
            E_USER_ERROR        => 'E_USER_ERROR',
            E_USER_WARNING      => 'E_USER_WARNING',
            E_USER_NOTICE       => 'E_USER_NOTICE',
            E_STRICT            => 'E_STRICT',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED        => 'E_DEPRECATED',
            E_USER_DEPRECATED   => 'E_USER_DEPRECATED',
        ];
        return $names[$type] ?? 'E_UNKNOWN';
    }

    // -----------------------------------------------------------------------
    //  Utility
    // -----------------------------------------------------------------------

    /**
     * Get recent log entries for a category (for the debug dashboard).
     */
    public static function getRecentLogs(string $category = 'error', int $lines = 100): array
    {
        $filename = self::CATEGORIES[$category] ?? 'app.log';
        $filepath = (self::$logDir ?? __DIR__ . '/../../logs') . '/' . $filename;

        if (!is_file($filepath)) {
            return [];
        }

        $entries = [];
        $handle = @fopen($filepath, 'r');
        if ($handle) {
            // Read file from end, collecting last N lines
            $position = filesize($filepath);
            $readLines = 0;
            $buffer = '';

            while ($position > 0 && $readLines < $lines) {
                $chunkSize = min(4096, $position);
                $position -= $chunkSize;
                fseek($handle, $position);
                $chunk = fread($handle, $chunkSize);
                $buffer = $chunk . $buffer;

                $newlinePos = strrpos($buffer, "\n");
                while ($newlinePos !== false && $readLines < $lines) {
                    $line = substr($buffer, $newlinePos + 1);
                    $buffer = substr($buffer, 0, $newlinePos);
                    if (trim($line)) {
                        $decoded = json_decode($line, true);
                        $entries[] = $decoded ?: ['raw' => $line];
                        $readLines++;
                    }
                    $newlinePos = strrpos($buffer, "\n");
                }
            }
            fclose($handle);
        }

        return array_reverse($entries);
    }

    /**
     * Get total count of log entries (for stats).
     */
    public static function getLogCount(string $category = 'error'): int
    {
        $filename = self::CATEGORIES[$category] ?? 'app.log';
        $filepath = (self::$logDir ?? __DIR__ . '/../../logs') . '/' . $filename;
        if (!is_file($filepath)) {
            return 0;
        }
        $count = 0;
        $handle = @fopen($filepath, 'r');
        if ($handle) {
            while (!feof($handle)) {
                $line = fgets($handle);
                if (trim($line ?? '')) {
                    $count++;
                }
            }
            fclose($handle);
        }
        return $count;
    }

    /**
     * Get log file sizes.
     */
    public static function getLogFileSizes(): array
    {
        $sizes = [];
        $dir = self::$logDir ?? __DIR__ . '/../../logs';
        foreach (self::CATEGORIES as $cat => $filename) {
            $path = $dir . '/' . $filename;
            $sizes[$cat] = is_file($path) ? filesize($path) : 0;
        }
        return $sizes;
    }
}
