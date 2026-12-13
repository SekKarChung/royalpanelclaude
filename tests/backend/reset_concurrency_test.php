<?php
require __DIR__ . '/bootstrap.php';
$db = backend_test_connection();
$db->exec('CREATE TABLE IF NOT EXISTS client_report (id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, action VARCHAR(255) NOT NULL, report_ip VARCHAR(64) NOT NULL, report_date DATETIME NOT NULL) ENGINE=InnoDB');
$token = 'synthetic-' . bin2hex(random_bytes(12));
$insert = $db->prepare('INSERT INTO clients (password,balance,auth_version,remember_token_hash,remember_token_expires) VALUES (:password,0,5,:hash,DATE_ADD(NOW(), INTERVAL 1 DAY))');
$insert->execute(['password'=>password_hash('Original-fixture-pass', PASSWORD_BCRYPT),'hash'=>str_repeat('a',64)]);
$id=(int)$db->lastInsertId();
$q=$db->prepare('INSERT INTO reset_log (client_id,token,type) VALUES (:id,:token,1)'); $q->execute(['id'=>$id,'token'=>$token]);
function submitResetRequests(string $token, int $count): array
{
    putenv('SYNTHETIC_RESET_TOKEN=' . $token);
    $processes = [];
    for ($i = 0; $i < $count; $i++) {
        $p = proc_open([PHP_BINARY, __DIR__ . '/reset_request_fixture.php'],
            [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
        if (!is_resource($p)) throw new RuntimeException('Cannot start reset worker');
        fclose($pipes[0]);
        $processes[] = [$p, $pipes];
    }
    $outcomes = [];
    foreach ($processes as [$p, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($p) !== 0) throw new RuntimeException('Reset worker failed: ' . $err);
        $outcomes[] = $out;
    }
    return $outcomes;
}

$expired = 'expired-' . bin2hex(random_bytes(12));
$db->prepare('INSERT INTO reset_log (client_id,token,type,created_at) VALUES (?,?,1,NOW() - INTERVAL 61 MINUTE)')
    ->execute([$id, $expired]);
if (submitResetRequests($expired, 1) !== ['failure'] ||
    (int)$db->query("SELECT auth_version FROM clients WHERE client_id=" . (int)$id)->fetchColumn() !== 5) {
    throw new RuntimeException('Expired reset request was not rejected cleanly');
}
$outcomes = submitResetRequests($token, 2);
if (count(array_filter($outcomes,fn($x)=>$x==='success')) !== 1) throw new RuntimeException('Expected exactly one successful reset');
$q=$db->prepare('SELECT password,auth_version,remember_token_hash,remember_token_expires FROM clients WHERE client_id=:id'); $q->execute(['id'=>$id]); $row=$q->fetch();
if ((int)$row['auth_version'] !== 6 || $row['remember_token_hash'] !== null || $row['remember_token_expires'] !== null || !password_verify('New-fixture-password-1',$row['password'])) throw new RuntimeException('Reset revocation failed');
$q=$db->prepare('SELECT COUNT(*) FROM client_report WHERE client_id=:id'); $q->execute(['id'=>$id]); if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Unexpected audit count');
echo "Expired reset rejected. Concurrent reset: one success; version and remember-token revocation verified\n";
