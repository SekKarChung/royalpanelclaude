<?php
declare(strict_types=1);
require __DIR__ . '/../../core/lib/debug.php';
$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rp_logger_' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create logger fixture');
$logDir = new ReflectionProperty(Logger::class, 'logDir');
$previous = $logDir->getValue();
try {
    $logDir->setValue(null, $dir);
    if (Logger::getLogCount('error') !== 0) throw new RuntimeException('Missing log count is incorrect');
    file_put_contents($dir . '/errors.log', "first\n\n0\n  \nlast\n");
    set_error_handler(static function (int $severity, string $message): void { throw new ErrorException($message, 0, $severity); });
    try {
        if (Logger::getLogCount('error') !== 3) throw new RuntimeException('Log count is incorrect');
    } finally { restore_error_handler(); }
    echo "Logger count checks passed\n";
} finally {
    $logDir->setValue(null, $previous);
    @unlink($dir . '/errors.log');
    @rmdir($dir);
}
