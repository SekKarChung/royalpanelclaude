<?php
declare(strict_types=1);
if (!extension_loaded('sodium')) throw new RuntimeException('Sodium is required for this test');
foreach (['DB_HOST','DB_USER','DB_PASS'] as $field) if (getenv($field) === false) throw new RuntimeException('Explicit test DB environment required');
$host=getenv('DB_HOST'); if (strpbrk($host, ";\r\n") !== false) throw new RuntimeException('Invalid test host');
$server=new PDO('mysql:host='.$host.';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='royalpanel_backend_test_preflight_'.bin2hex(random_bytes(6));
$server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4");
putenv('DB_NAME='.$name); putenv('CHILD_PANEL_CREDENTIAL_KEY='.base64_encode(str_repeat('a',32)));
require_once __DIR__.'/../../core/lib/child_panels_page.php';
try {
    $db=new PDO('mysql:host='.$host.';dbname='.$name.';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE child_panels (id INT PRIMARY KEY, panel_admin_password TEXT NOT NULL) ENGINE=InnoDB');
    $q=$db->prepare('INSERT INTO child_panels VALUES (?,?)');
    $q->execute([1,childPanelsEncryptCredential('fixture-password')]);
    $script=realpath(__DIR__.'/../../docker/preflight.php');
    $run=static function() use ($script): int {
        $args=[PHP_BINARY]; $ext=getenv('TEST_SODIUM_EXTENSION'); if ($ext !== false && $ext !== '') { $args[]='-d'; $args[]='extension='.$ext; } $args[]=$script;
        $p=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes); if (!is_resource($p)) throw new RuntimeException('Cannot run preflight');
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        if (str_contains($out.$err,'fixture-password')) throw new RuntimeException('Preflight exposed credential');
        return proc_close($p);
    };
    if ($run()!==0) throw new RuntimeException('Valid encrypted credential rejected');
    putenv('CHILD_PANEL_CREDENTIAL_KEY='.base64_encode(str_repeat('b',32)));
    if ($run()===0) throw new RuntimeException('Wrong key accepted');
    putenv('CHILD_PANEL_CREDENTIAL_KEY='.base64_encode(str_repeat('a',32)));
    $q->execute([2,'fixture-password']);
    if ($run()===0) throw new RuntimeException('Plaintext credential accepted');
    echo "PASS: child-panel preflight rejects wrong keys and plaintext without exposing credentials\n";
} finally { $server->exec("DROP DATABASE `{$name}`"); }
