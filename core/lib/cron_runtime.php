<?php
/** Resolve one shared, pre-provisioned directory for scheduler state and locks. */
function cronRuntimeDirectory(string $projectRoot): string
{
    $configured = getenv('CRON_RUNTIME_DIR');
    if ($configured === false) return $projectRoot;
    if ($configured === '' || !preg_match('~\A(?:/|[a-zA-Z]:[\\\\/]|\\\\\\\\)~', $configured)) {
        throw new RuntimeException('CRON_RUNTIME_DIR must be an existing absolute directory');
    }
    $resolved = realpath($configured);
    if ($resolved === false || !is_dir($resolved)) throw new RuntimeException('CRON_RUNTIME_DIR must be an existing absolute directory');
    return $resolved;
}
