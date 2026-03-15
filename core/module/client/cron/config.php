<?php
// config.php located at /home/ckkstore/public_html/int/config.php

define('PATH', realpath('.'));
define('SUBFOLDER', false);
define('URL', 'https://ckkstore.com.my');
define('ADMIN_URL', 'admin'); // don't change if you don't know about that

ini_set('display_errors', 0);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kuala_Lumpur');

// Configuration array for the database
$config = [
  'db' => [
    'name'    =>  'ckkstore_royalpanel',
    'host'    =>  'localhost',
     'user'    =>  'ckkstore_royalpanel',
     'pass'    =>  'kckckfc0123',
     'charset' =>  'utf8mb4' 
 ],
      'cron_secret_key' => 'a7b3c8d9e2f1g4h5i6j7k8l9m0n1o2p3'
    ];

// Create the Data Source Name (DSN)
$dsn = "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset={$config['db']['charset']}";

// Establish a PDO connection
try {
    $conn = new PDO($dsn, $config['db']['user'], $config['db']['pass']);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage();
    exit();
}
