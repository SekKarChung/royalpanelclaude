<?php
/** Each destructive fixture receives its own disposable database; never an application DB. */
if (PHP_SAPI!=='cli') exit(1);
foreach (['DB_HOST','DB_USER','DB_PASS'] as $key) if (getenv($key)===false) throw new RuntimeException("$key required");
$host=getenv('DB_HOST'); if (strpbrk($host,";\r\n")!==false) exit(1);
$server=new PDO('mysql:host='.$host.';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$original=getenv('DB_NAME'); $failed=false;
foreach (['migrations_integration_test.php','orphan_refund_test.php','payment_integrity_test.php','provider_submission_test.php','shared_rate_limit_test.php','backup_restore_test.php'] as $test) {
    $name='royalpanel_backend_test_release_'.bin2hex(random_bytes(6));
    $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4"); putenv('DB_NAME='.$name);
    try {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/'.$test),$code);
        if ($code!==0) $failed=true;
        if ($test==='migrations_integration_test.php' && $code===0) {
            foreach (['reset_concurrency_test.php','receipt_access_test.php','migration_failure_test.php'] as $extra) {
                passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/'.$extra),$code); if ($code!==0) $failed=true;
            }
        }
    } finally { $server->exec("DROP DATABASE `$name`"); }
}
putenv($original===false?'DB_NAME':'DB_NAME='.$original);
exit($failed?1:0);
