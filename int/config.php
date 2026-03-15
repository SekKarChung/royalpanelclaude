<?php



    define('PATH', realpath('.'));
    define('SUBFOLDER', false);
    // Build URL dynamically when running via web; fallback for CLI/dev
    if (isset($_SERVER['HTTP_HOST'])) {
        $isHttps = (
            (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        );
        $scheme = $isHttps ? 'https' : 'http';
        define('URL', $scheme . '://' . $_SERVER['HTTP_HOST']);
    } else {
        // Fallback for CLI
        define('URL', 'http://127.0.0.1:8080');
    }
    define('ADMIN_URL', 'admin');//dont change if dont know about that

  
    // Force disable all errors for production/clean output
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    
return [
  'db' => [
    'name'    =>  'chung_royalpanel',
    'host'    =>  'localhost',
    'user'    =>  'root',
    'pass'    =>  '',
    'charset' =>  'utf8mb4' 
  ],
  'cron_secret_key' => 'a7b3c8d9e2f1g4h5i6j7k8l9m0n1o2p3',
  'rapidapi_key' => '15b2408d91mshfda06d5e2556a7dp16c324jsn386c4a5a3ed3'  // <-- ADD THIS LINE
];
    