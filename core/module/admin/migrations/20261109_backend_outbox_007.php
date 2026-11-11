<?php
require_once __DIR__ . '/index_cleanup_helpers.php';
function migration_20261109_backend_outbox_007(PDO $conn): void
{
    $conn->exec("CREATE TABLE IF NOT EXISTS backend_outbox (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        event_key VARCHAR(191) NOT NULL, event_type VARCHAR(40) NOT NULL, payload LONGTEXT NOT NULL,
        status ENUM('pending','processing','done','failed') NOT NULL DEFAULT 'pending',
        attempts INT UNSIGNED NOT NULL DEFAULT 0, available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        locked_at DATETIME NULL, last_error VARCHAR(255) NULL,
        UNIQUE KEY uq_outbox_event(event_key), KEY idx_outbox_due(status,available_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->exec("CREATE TABLE IF NOT EXISTS referral_awards (
        source_payment_id INT NOT NULL PRIMARY KEY, referrer_id INT NOT NULL, referred_id INT NOT NULL,
        amount DECIMAL(20,8) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_referral_awards_referrer(referrer_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!indexDefinition($conn, 'backend_outbox', 'uq_outbox_event')) {
        $conn->exec('ALTER TABLE backend_outbox ADD UNIQUE KEY uq_outbox_event (event_key)');
    }
    if (!indexMatches($conn, 'backend_outbox', 'uq_outbox_event', ['event_key'], true)
        || !indexMatches($conn, 'referral_awards', 'PRIMARY', ['source_payment_id'], true)) {
        throw new RuntimeException('Outbox or referral index has an unexpected definition; inspect and repair it before retrying.');
    }
}
