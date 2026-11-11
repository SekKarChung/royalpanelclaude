<?php
/** Acquire the existing lock file without ever acting on a recorded process ID. */
function acquireLocalOrdersLock(string $path)
{
    $handle = @fopen($path, 'c+');
    if ($handle === false) return false;
    if (!@flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        return false;
    }
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) getmypid());
    fflush($handle);
    return $handle;
}
