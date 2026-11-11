<?php
/** Inventory/copy referenced legacy receipts; source files are never removed. */
if (PHP_SAPI !== 'cli') exit(1);
$mode = $argv[1] ?? '';
if (count($argv) !== 2 || !in_array($mode, ['--check', '--apply'], true)) { fwrite(STDERR, "Usage: php tools/migrate_bank_receipts.php --check|--apply\n"); exit(2); }
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $key) {
    if (getenv($key) === false || ($key !== 'DB_PASS' && getenv($key) === '')) { fwrite(STDERR, "Explicit database settings required.\n"); exit(2); }
}
try {
    $host = getenv('DB_HOST'); $name = getenv('DB_NAME');
    if (strpbrk($host . $name, ";\r\n") !== false) throw new RuntimeException('Invalid configuration');
    $conn = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", getenv('DB_USER'), getenv('DB_PASS'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    require_once __DIR__ . '/project_paths.php';
    $project = royalpanelApplicationRoot(); $legacy = realpath($project . '/assets/images/bank_payments');
    $rows = $conn->query('SELECT payment_id, payment_note, payment_extra FROM payments ORDER BY payment_id')->fetchAll();
    foreach ($rows as $row) foreach (['payment_note', 'payment_extra'] as $column) {
        $meta = json_decode((string) $row[$column], true);
        $image = is_array($meta) ? ($meta['image'] ?? null) : null;
        if (!is_string($image) || !preg_match('~\Aassets/images/bank_payments/([a-zA-Z0-9._-]+)\z~', $image, $match)) continue;
        $id = (int) $row['payment_id']; $hash = hash('sha256', $image);
        $source = $legacy ? realpath($legacy . DIRECTORY_SEPARATOR . $match[1]) : false;
        if (!$source || !is_file($source) || strncmp($source, $legacy . DIRECTORY_SEPARATOR, strlen($legacy . DIRECTORY_SEPARATOR)) !== 0) { echo "MISSING payment={$id} path_hash={$hash}\n"; continue; }
        echo ($mode === '--check' ? 'CHECK' : 'COPY') . " payment={$id} path_hash={$hash}\n";
        if ($mode === '--check') continue;
        $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'][(new finfo(FILEINFO_MIME_TYPE))->file($source)] ?? null;
        if ($ext === null) throw new RuntimeException('Invalid receipt MIME for payment ' . $id);
        $dir = $project . '/private/bank_receipts';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create receipt directory');
        $newName = bin2hex(random_bytes(16)) . '.' . $ext; $dest = $dir . '/' . $newName;
        if (!copy($source, $dest)) throw new RuntimeException('Receipt copy failed');
        chmod($dest, 0600);
        if (filesize($source) !== filesize($dest) || !hash_equals(hash_file('sha256', $source), hash_file('sha256', $dest))) { unlink($dest); throw new RuntimeException('Receipt verification failed'); }
        try {
            $conn->beginTransaction();
            $lock = $conn->prepare("SELECT `{$column}` FROM payments WHERE payment_id=:id FOR UPDATE");
            $lock->execute(['id'=>$id]);
            if ($lock->fetchColumn() !== $row[$column]) throw new RuntimeException('Receipt metadata changed concurrently');
            $meta['image'] = $newName;
            $update = $conn->prepare("UPDATE payments SET `{$column}`=:data WHERE payment_id=:id");
            $update->execute(['data'=>json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'id'=>$id]);
            $conn->commit();
        } catch (Throwable $e) { if ($conn->inTransaction()) $conn->rollBack(); unlink($dest); throw $e; }
    }
} catch (Throwable $e) { fwrite(STDERR, 'Receipt migration failed: ' . $e->getMessage() . "\n"); exit(1); }
