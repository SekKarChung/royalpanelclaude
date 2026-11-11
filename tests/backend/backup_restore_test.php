<?php
require __DIR__.'/bootstrap.php';require __DIR__.'/../../core/lib/database_backup.php';
$db=backend_test_connection();
$db->exec('CREATE TABLE accounting_fixture (id INT PRIMARY KEY,balance DECIMAL(20,8),note TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$db->exec("INSERT INTO accounting_fixture VALUES (1,123.45678901,'Unicode receipt 😀'),(2,-0.12345678,'refund')");
$db->exec('CREATE PROCEDURE backup_probe() SELECT COUNT(*) AS total FROM accounting_fixture');
$db->exec('CREATE VIEW backup_balance_view AS SELECT SUM(balance) AS total FROM accounting_fixture');
$expected=$db->query('SELECT * FROM accounting_fixture ORDER BY id')->fetchAll();
$file=tempnam(sys_get_temp_dir(),'rp_restore_');unlink($file);$target='royalpanel_backend_test_restore_'.bin2hex(random_bytes(6));
$server=new PDO('mysql:host='.getenv('DB_HOST').';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$created=false;
try{
 databaseBackup(getenv('DB_NAME'),$file);$server->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4");$created=true;
 databaseClientRun($target,$file,false);
 $restored=$server->query("SELECT * FROM `$target`.accounting_fixture ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
 if($expected!==$restored)throw new RuntimeException('Restored money or Unicode data differs');
 $probe=$server->query("CALL `$target`.backup_probe()");if((int)$probe->fetchColumn()!==2)throw new RuntimeException('Stored routine was not restored');$probe->closeCursor();
 if((string)$server->query("SELECT total FROM `$target`.backup_balance_view")->fetchColumn()!=='123.33333223')throw new RuntimeException('Restored view differs');
 echo "PASS: backup restored into a separate database with exact DECIMAL and Unicode data\n";
}finally{if($created)$server->exec("DROP DATABASE `$target`");@unlink($file);}
