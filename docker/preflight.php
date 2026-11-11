<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../core/lib/child_panels_page.php';
try {
    childPanelsCredentialKey();
    $host = getenv('DB_HOST'); $name = getenv('DB_NAME'); $user = getenv('DB_USER'); $pass = getenv('DB_PASS');
    if ($host === false || $host === '' || $name === false || $name === '' || $user === false || $user === '' || $pass === false || strpbrk($host . $name, ";\r\n") !== false) throw new RuntimeException('Invalid database configuration');
    $db = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    // Bound memory and verify every credential; do not log the plaintext or ciphertext.
    $query = $db->prepare('SELECT id, panel_admin_password FROM child_panels WHERE id > :after_id ORDER BY id LIMIT 500');
    $after = 0;
    do {
        $query->execute(['after_id' => $after]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            childPanelsDecryptCredential((string)$row['panel_admin_password']);
            $after = (int)$row['id'];
        }
    } while (count($rows) === 500);
} catch (Throwable $e) {
    fwrite(STDERR, "Child-panel credential preflight failed. Verify the database, sodium extension, encryption key, and legacy credentials; consult the deployment guide.\n");
    exit(1);
}
echo "Container credential preflight passed\n";
