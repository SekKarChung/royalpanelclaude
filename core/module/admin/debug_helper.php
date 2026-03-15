<?php
function admin_debug($message) {
    $logFile = __DIR__ . '/../../../admin_debug.log';
    $timestamp = date('[Y-m-d H:i:s]');
    if (is_array($message) || is_object($message)) {
        $message = json_encode($message, JSON_PRETTY_PRINT);
    }
    file_put_contents($logFile, "$timestamp $message\n", FILE_APPEND);
}
?>
