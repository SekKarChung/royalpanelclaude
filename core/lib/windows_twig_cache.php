<?php
declare(strict_types=1);

/** Avoid replacing an identical compiled template while Windows has it open. */
final class WindowsTwigCache extends \Twig\Cache\FilesystemCache
{
    public function write(string $key, string $content): void
    {
        // Twig stores compiled templates one directory below the cache root.
        // Lock only during cold writes. Cache hits never need the lock.
        $lock = fopen(dirname($key, 2) . '/.compile.lock', 'c');
        if (!$lock) throw new RuntimeException('Cannot open the template cache lock');
        try {
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock the template cache');
            clearstatcache(true, $key);
            if (is_file($key) && file_get_contents($key) === $content) {
                touch($key);
                return;
            }
            parent::write($key, $content);
        } finally {
            fclose($lock);
        }
    }
}
