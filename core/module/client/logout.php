<?php
$revocationFailed = false;
try {
    if (!empty($_SESSION['neira_userid'])) {
        $conn->prepare('UPDATE clients SET remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:id')
            ->execute(['id' => $_SESSION['neira_userid']]);
    }
} catch (Throwable $e) {
    $revocationFailed = true;
    Logger::error('Remember-token revocation failed during logout', ['exception_class' => get_class($e)], 'error');
} finally {
    $_SESSION = [];
    foreach (['u_remember', 'u_id', 'u_password', 'u_login', 'a_login'] as $cookie) {
        royalpanel_setcookie($cookie, '', time() - 604800);
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}
if ($revocationFailed) {
    http_response_code(503);
    header('Cache-Control: no-store');
    exit('Local logout completed, but server-side token revocation failed. Please contact support.');
}
header('Location:' . site_url(''));
exit();
