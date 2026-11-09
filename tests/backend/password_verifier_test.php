<?php
require __DIR__ . '/../../core/lib/passwords.php';
final class PasswordFakeStatement {
    public array $params = [];
    public function __construct(private PasswordFakeConnection $db) {}
    public function execute(array $params): bool { $this->db->updates[] = $params; return true; }
}
final class PasswordFakeConnection {
    public array $updates = [];
    public function prepare(string $sql): PasswordFakeStatement { return new PasswordFakeStatement($this); }
}
foreach ([md5('fixture-pass'), md5(sha1(md5('fixture-pass')))] as $legacy) {
    $db = new PasswordFakeConnection(); $row = ['password' => $legacy, 'client_id' => 1];
    if (royalpanel_verify_password($db, $row, 'wrong') || $db->updates) throw new RuntimeException('Wrong password upgraded');
    if (!royalpanel_verify_password($db, $row, 'fixture-pass') || count($db->updates) !== 1 || !password_verify('fixture-pass', $db->updates[0]['new'])) throw new RuntimeException('Legacy upgrade failed');
    if ($db->updates[0]['old'] !== $legacy) throw new RuntimeException('Missing compare-and-swap');
}
$db = new PasswordFakeConnection();
if (!royalpanel_verify_password($db, ['password' => password_hash('fixture-pass', PASSWORD_BCRYPT)], 'fixture-pass') || $db->updates) throw new RuntimeException('Modern verification failed');
echo "Password verifier checks passed\n";
