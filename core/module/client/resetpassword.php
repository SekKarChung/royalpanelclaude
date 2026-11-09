<?php
$title .= $languageArray['resetpassword.title'];
if (!empty($_SESSION['neira_userlogin']) || (int) ($user['client_type'] ?? 0) === 1 || (int) $settings['resetpass_page'] === 1) {
    header('Location:' . site_url()); exit;
}
$resetType = [];
if ((int) $settings['resetpass_sms'] === 2) $resetType[] = ['type' => 'sms', 'name' => $languageArray['resetpassword.type.sms']];
if ((int) $settings['resetpass_email'] === 2) $resetType[] = ['type' => 'email', 'name' => $languageArray['resetpassword.type.email']];
$resetToken = (string) (route(1) ?: '');
$resetStep = $resetToken === '' ? 1 : 2;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedCsrf) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $submittedCsrf)) {
        $error = 1; $errorText = 'Invalid security token. Please refresh the page.';
    } elseif ($resetToken === '') {
        $captchaValid = true;
        if ((int) ($settings['recaptcha'] ?? 1) === 2 && !empty($settings['recaptcha_key'])) {
            $url = 'https://www.google.com/recaptcha/api/siteverify?' . http_build_query([
                'secret' => $settings['recaptcha_secret'], 'response' => $_POST['g-recaptcha-response'] ?? '', 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? ''
            ]);
            $response = json_decode((string) robot($url));
            $captchaValid = !empty($response->success);
        }
        if (!$captchaValid) {
            $error = 1; $errorText = $languageArray['error.resetpassword.recaptcha'];
        } else {
            $identifier = trim((string) ($_POST['user'] ?? ''));
            $channel = (string) ($_POST['type'] ?? '');
            $enabled = ($channel === 'sms' && (int) $settings['resetpass_sms'] === 2)
                || ($channel === 'email' && (int) $settings['resetpass_email'] === 2);
            require_once PATH . '/core/lib/auth_rate_limit.php';
            try {
                $allowed = auth_rate_limit('reset:ip', (string) GetIP(), 5, 600)
                    && auth_rate_limit('reset:account', strtolower($identifier), 1, 600);
                if ($enabled && $identifier !== '' && $allowed) {
                    $stmt = $conn->prepare('SELECT * FROM clients WHERE username=:username OR telephone=:telephone LIMIT 1');
                    $stmt->execute(['username' => $identifier, 'telephone' => $identifier]);
                    $account = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($account && (int) $account['client_type'] !== 1) {
                        $token = bin2hex(random_bytes(32));
                        $insert = $conn->prepare('INSERT INTO reset_log SET client_id=:id, token=:token, type=1');
                        $insert->execute(['id' => $account['client_id'], 'token' => $token]);
                        $link = site_url('resetpassword/' . $token);
                        $sent = $channel === 'sms' ? SMSUser($account['telephone'], 'To change your password: ' . $link)
                            : sendMail(['subject' => 'Password reset', 'body' => 'To change your password: ' . $link, 'mail' => $account['email']]);
                        if (!$sent) {
                            $invalidate = $conn->prepare('UPDATE reset_log SET type=2 WHERE token=:token');
                            $invalidate->execute(['token' => $token]);
                            Logger::error('Password reset delivery failed', [], 'error');
                        }
                    }
                }
            } catch (Throwable $e) {
                Logger::error('Password reset request failed', ['exception_class' => get_class($e)], 'error');
            }
            // Do not disclose whether an account or delivery channel exists.
            $success = 1; $successText = $languageArray['error.resetpassword.success'];
        }
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (strlen($password) < 8 || strlen($password) > 72 || strpos($password, "\0") !== false) {
            $error = 1; $errorText = $languageArray['error.account.password.length'];
        } elseif (!hash_equals($password, $confirm)) {
            $error = 1; $errorText = $languageArray['error.account.passwords.notmach'];
        } else {
            try {
                $conn->beginTransaction();
                $q = $conn->prepare('SELECT id, client_id FROM reset_log WHERE token=:token AND type=1 AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE) FOR UPDATE');
                $q->execute(['token' => $resetToken]); $entry = $q->fetch(PDO::FETCH_ASSOC);
                if (!$entry) throw new RuntimeException('Reset token unavailable');
                $consume = $conn->prepare('UPDATE reset_log SET type=2 WHERE id=:id AND type=1');
                $consume->execute(['id' => $entry['id']]);
                if ($consume->rowCount() !== 1) throw new RuntimeException('Reset token already consumed');
                $update = $conn->prepare('UPDATE clients SET password=:password, auth_version=auth_version+1, remember_token_hash=NULL, remember_token_expires=NULL WHERE client_id=:id');
                $update->execute(['password' => password_hash($password, PASSWORD_BCRYPT), 'id' => $entry['client_id']]);
                if ($update->rowCount() !== 1) throw new RuntimeException('Account unavailable');
                $invalidate = $conn->prepare('UPDATE reset_log SET type=2 WHERE client_id=:id AND type=1');
                $invalidate->execute(['id' => $entry['client_id']]);
                $audit = $conn->prepare('INSERT INTO client_report SET client_id=:id, action=:action, report_ip=:ip, report_date=:date');
                $audit->execute(['id' => $entry['client_id'], 'action' => 'Password reset has been done.', 'ip' => GetIP(), 'date' => date('Y-m-d H:i:s')]);
                $conn->commit();
                $success = 1; $successText = $languageArray['error.account.password.success'];
            } catch (Throwable $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                $error = 1; $errorText = $languageArray['error.account.password.fail'];
            }
        }
    }
} elseif ($resetToken !== '') {
    $q = $conn->prepare('SELECT 1 FROM reset_log WHERE token=:token AND type=1 AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE)');
    $q->execute(['token' => $resetToken]);
    if (!$q->fetchColumn()) { header('Location:' . site_url('resetpassword')); exit; }
}
