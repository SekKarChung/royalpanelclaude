<?php
/**
 * Admin debug helper - uses centralized Logger.
 * Replaced the original bare file_put_contents-based helper.
 */
function admin_debug($message) {
    Logger::info($message, [
        'caller' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? 'unknown',
    ], 'app');
}
