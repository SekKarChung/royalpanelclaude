<?php
/**
 * cron_lock.php - Reusable single-instance lock for cron jobs
 *
 * Include this file at the top of any cron script (after headers but before
 * the main logic) to prevent concurrent instances from overlapping.
 *
 * Usage:
 *   require_once __DIR__ . '/cron_lock.php';
 *   $cronLock = new CronLock(basename(__FILE__));
 *   if (!$cronLock->acquire()) {
 *       exit(); // Another instance is already running
 *   }
 *   // ... main logic ...
 *   // Lock auto-releases when $cronLock goes out of scope (script end)
 *
 * Stale lock takeover:
 *   flock is released by the OS when a process dies, so a dead holder's lock is
 *   simply re-acquired. A held lock is never removed or overridden.
 *
 * Lock file location: PROJECT_ROOT/.cron_locks/<script_name>.lock
 */

declare(strict_types=1);
require_once __DIR__ . '/../../../lib/cron_runtime.php';

class CronLock
{
    private static string $lockDir = '';

    private string $name;
    private string $lockFile;
    private $fp = null;

    public function __construct(string $scriptName)
    {
        if (self::$lockDir === '') {
            $root = defined('PROJECT_ROOT')
                ? PROJECT_ROOT
                : realpath(__DIR__ . '/../../../../');
            self::$lockDir = cronRuntimeDirectory($root) . '/.cron_locks';
            if (!is_dir(self::$lockDir)) {
                @mkdir(self::$lockDir, 0777, true);
            }
        }

        // Sanitize name: keep only alphanumeric, dash, underscore
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $scriptName);
        $this->name = $safe;
        $this->lockFile = self::$lockDir . '/' . $safe . '.lock';
    }

    /**
     * Try to acquire the exclusive lock.
     * Returns true if acquired, false if another instance holds it.
     * Takes over stale locks automatically.
     */
    public function acquire(): bool
    {
        if (is_resource($this->fp)) return true;
        $this->fp = @fopen($this->lockFile, 'c+');
        if (!$this->fp) return false;
        if (!@flock($this->fp, LOCK_EX | LOCK_NB)) {
            @fclose($this->fp);
            $this->fp = null;
            return false;
        }
        @ftruncate($this->fp, 0);
        @rewind($this->fp);
        @fwrite($this->fp, (string) getmypid());
        @fflush($this->fp);
        return true;
    }

    /**
     * Explicitly release the lock (optional; destructor handles it).
     */
    public function release(): void
    {
        if ($this->fp !== null) {
            @flock($this->fp, LOCK_UN);
            @fclose($this->fp);
            $this->fp = null;
        }
    }

    public function __destruct()
    {
        $this->release();
    }

}
