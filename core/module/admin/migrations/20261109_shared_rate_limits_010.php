<?php
function migration_20261109_shared_rate_limits_010(PDO $conn): void
{
    $conn->exec('CREATE TABLE IF NOT EXISTS request_buckets (
        bucket_key CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
        tokens DECIMAL(20,8) NOT NULL,
        updated_at DECIMAL(20,6) NOT NULL,
        expires_at DECIMAL(20,6) NOT NULL,
        INDEX idx_request_buckets_expiry(expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
