<?php
function migration_20261109_remember_tokens_002(PDO $conn): void
{
    $columns = [
        'remember_token_hash' => 'CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL',
        'remember_token_expires' => 'DATETIME NULL',
        'auth_version' => 'BIGINT UNSIGNED NOT NULL DEFAULT 1',
    ];
    $check = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'clients\' AND COLUMN_NAME=:name');
    foreach ($columns as $name => $definition) {
        $check->execute(['name' => $name]);
        if ($check->fetchColumn() === false) {
            $conn->exec("ALTER TABLE clients ADD COLUMN `{$name}` {$definition}");
        }
    }
}
