<?php
declare(strict_types=1);
// This file is outside the public root and is exposed only to the web container's loopback probe.
try {
    $host = getenv('DB_HOST'); $name = getenv('DB_NAME'); $user = getenv('DB_USER'); $pass = getenv('DB_PASS');
    if ($host === false || $host === '' || $name === false || $name === '' || $user === false || $user === '' || $pass === false || strpbrk($host . $name, ";\r\n") !== false) throw new RuntimeException('Invalid configuration');
    $db = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]);
    if ((int)$db->query('SELECT 1')->fetchColumn() !== 1) throw new RuntimeException('Database unavailable');
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo "ok\n";
} catch (Throwable $e) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "unavailable\n";
    exit(1);
}
