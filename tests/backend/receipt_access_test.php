<?php
require __DIR__ . '/bootstrap.php';
$db=backend_test_connection();
foreach (['payment_note','payment_extra'] as $col) {
    $q=$db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME=:name"); $q->execute(['name'=>$col]);
    if (!(int)$q->fetchColumn()) $db->exec("ALTER TABLE payments ADD COLUMN `{$col}` TEXT NULL");
}
$root=realpath(__DIR__.'/../..'); $dir=$root.'/private/bank_receipts';
if (!is_dir($dir)) mkdir($dir,0700,true);
$name='test_'.bin2hex(random_bytes(12)).'.png'; $path=$dir.'/'.$name;
file_put_contents($path,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
$q=$db->prepare('INSERT INTO payments (payment_method,payment_amount,payment_note) VALUES (7,1,:note)'); $q->execute(['note'=>json_encode(['image'=>$name])]);
$id=$db->lastInsertId(); putenv('RECEIPT_ID='.$id);
try {
    foreach ([['yes','yes',200],['yes','no',403],['no','yes',302]] as [$role,$otp,$expected]) {
        putenv('RECEIPT_ROLE='.$role); putenv('RECEIPT_OTP='.$otp);
        $p=proc_open([PHP_BINARY,__DIR__.'/receipt_request_fixture.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p);
        if ($code !== 0 || !str_contains($err,'HTTP='.$expected)) throw new RuntimeException('Unexpected receipt response: '.$err);
        if ($expected === 200 && $out !== file_get_contents($path)) throw new RuntimeException('Receipt content mismatch');
        if ($expected !== 200 && str_contains($out,"\x89PNG")) throw new RuntimeException('Unauthorized receipt disclosure');
    }
    echo "Receipt authorization and private streaming checks passed\n";
} finally { unlink($path); }
