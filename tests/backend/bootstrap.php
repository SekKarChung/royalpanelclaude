<?php
/** Connect only to an explicitly configured, isolated backend test database. */
function backend_test_connection(): PDO
{
    $name = (string) getenv('DB_NAME');
    if (!preg_match('/\Aroyalpanel_backend_test_[a-z0-9_]+\z/', $name)) {
        throw new RuntimeException('An isolated backend test database is required.');
    }
    foreach (['DB_HOST', 'DB_USER', 'DB_PASS'] as $field) {
        if (getenv($field) === false) {
            throw new RuntimeException($field . ' must be explicitly configured.');
        }
    }
    $host = (string) getenv('DB_HOST');
    if (strpbrk($host, ";\r\n") !== false) {
        throw new RuntimeException('Invalid database host.');
    }
    $conn = new PDO('mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4',
        (string) getenv('DB_USER'), (string) getenv('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    $conn->exec("SET time_zone = '+08:00'");
    if ($conn->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected backend test database.');
    }
    return $conn;
}
