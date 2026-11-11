<?php
/** MySQL client operations use an ephemeral private option file, never password arguments. */
function databaseClientBinary(string $kind): string
{
    $override=getenv($kind==='dump'?'MYSQL_DUMP_BINARY':'MYSQL_CLIENT_BINARY');
    if ($override) return $override;
    $name=$kind==='dump'?'mysqldump':'mysql';
    if (PHP_OS_FAMILY==='Windows' && is_file('C:/xampp/mysql/bin/'.$name.'.exe')) return 'C:/xampp/mysql/bin/'.$name.'.exe';
    return $name;
}
function databaseClientRun(string $database, string $file, bool $dump): void
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/',$database)) throw new InvalidArgumentException('Invalid database name.');
    foreach(['DB_HOST','DB_USER','DB_PASS'] as $key) if(getenv($key)===false) throw new RuntimeException('Explicit database environment required.');
    $option=tempnam(sys_get_temp_dir(),'rp_db_options_');$errors=tempnam(sys_get_temp_dir(),'rp_db_error_');
    chmod($option,0600);chmod($errors,0600);
    $quote=static fn(string $value):string=>'"'.addcslashes($value,"\\\"\n\r\t").'"';
    file_put_contents($option,"[client]\nhost=".$quote(getenv('DB_HOST'))."\nuser=".$quote(getenv('DB_USER'))."\npassword=".$quote(getenv('DB_PASS'))."\n");
    try {
        $command=[databaseClientBinary($dump?'dump':'mysql'),'--defaults-extra-file='.$option];
        if($dump) $command=array_merge($command,['--single-transaction','--skip-lock-tables','--no-tablespaces','--hex-blob','--skip-comments','--routines','--events']);
        $command[]=$database;
        $proc=proc_open($command,[0=>$dump?['pipe','r']:['file',$file,'r'],1=>$dump?['file',$file,'w']:['pipe','w'],2=>['file',$errors,'w']],$pipes);
        if(!is_resource($proc)) throw new RuntimeException('Cannot start database client.');
        $stream=$dump?0:1;
        if(!$dump) stream_set_blocking($pipes[$stream],false);else fclose($pipes[$stream]);
        $start=microtime(true);$code=-1;
        do {
            if(!$dump)stream_get_contents($pipes[$stream]);
            $status=proc_get_status($proc);
            if(!$status['running']){$code=$status['exitcode'];break;}
            if(microtime(true)-$start>120){proc_terminate($proc);break;}
            usleep(20000);
        }while(true);
        if(!$dump)fclose($pipes[$stream]);proc_close($proc);
        if($code!==0)throw new RuntimeException('Database '.($dump?'backup':'restore').' client failed.');
    } finally { @unlink($option);@unlink($errors); }
}
function databaseBackup(string $database,string $destination): void
{
    $parent=realpath(dirname($destination));
    if($parent===false)throw new RuntimeException('Backup directory must already exist.');
    $public=realpath(dirname(__DIR__,2).'/public');
    $normalized=str_replace('\\','/',$parent);$public=str_replace('\\','/',(string)$public);
    if(PHP_OS_FAMILY==='Windows'){$normalized=strtolower($normalized);$public=strtolower($public);}
    if($normalized===$public||str_starts_with($normalized.'/',rtrim($public,'/').'/'))throw new RuntimeException('Backups must be outside the web root.');
    $handle=@fopen($destination,'x');if(!$handle)throw new RuntimeException('Backup target must be a new file.');fclose($handle);chmod($destination,0600);
    try { databaseClientRun($database,$destination,true);if(filesize($destination)===0)throw new RuntimeException('Empty database backup.'); }
    catch(Throwable $error){@unlink($destination);throw $error;}
}
