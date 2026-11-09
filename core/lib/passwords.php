<?php
/** Verify modern and supported legacy hashes; upgrade legacy hashes with a CAS. */
function royalpanel_verify_password($conn, array $row, string $password): bool
{
    $stored = (string) ($row['password'] ?? '');
    $info = password_get_info($stored);
    if (($info['algoName'] ?? 'unknown') !== 'unknown') return password_verify($password, $stored);
    if (!preg_match('/\A[0-9a-fA-F]{32}\z/', $stored)) return false;
    $ok = hash_equals(strtolower($stored), md5($password))
        || hash_equals(strtolower($stored), md5(sha1(md5($password))));
    // Bcrypt truncates long inputs; never silently upgrade such a password.
    if ($ok && strlen($password) <= 72 && strpos($password, "\0") === false) {
        $new = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare('UPDATE clients SET password=:new WHERE client_id=:id AND password=:old');
        $stmt->execute(['new' => $new, 'id' => $row['client_id'], 'old' => $stored]);
    }
    return $ok;
}
