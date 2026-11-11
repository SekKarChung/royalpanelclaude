<?php
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
require_once __DIR__.'/project_paths.php';
require royalpanelApplicationRoot().'/core/lib/install.php';
try {
    foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS','INSTALL_ADMIN_EMAIL','INSTALL_ADMIN_USERNAME','INSTALL_ADMIN_PASSWORD','INSTALL_CURRENCY'] as $field) if (getenv($field)===false) throw new RuntimeException("$field must be explicitly configured.");
    if (strpbrk(getenv('DB_HOST').getenv('DB_NAME'),";\r\n")!==false) throw new RuntimeException('Invalid database configuration.');
    $db=new PDO('mysql:host='.getenv('DB_HOST').';dbname='.getenv('DB_NAME').';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    installationBootstrap($db,getenv('INSTALL_ADMIN_EMAIL'),getenv('INSTALL_ADMIN_USERNAME'),getenv('INSTALL_ADMIN_PASSWORD'),getenv('INSTALL_CURRENCY'));
    echo "Installation complete. Configure mail and payment providers before opening registration.\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
