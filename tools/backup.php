<?php
if(PHP_SAPI!=='cli') {http_response_code(403);exit;}
require_once __DIR__.'/project_paths.php';
require royalpanelApplicationRoot().'/core/lib/database_backup.php';
try {
    if($argc!==2||getenv('DB_NAME')===false)throw new RuntimeException('Usage: php tools/backup.php <new-private-output-file> with explicit DB environment.');
    databaseBackup(getenv('DB_NAME'),$argv[1]);echo "Database backup created. Verify restoration before relying on it.\n";
}catch(Throwable $error){fwrite(STDERR,$error->getMessage()."\n");exit(1);}
