<?php
/** Adds the Scheduled Orders module and its durable queue. */

$conn->exec("CREATE TABLE IF NOT EXISTS scheduled_orders (
    schedule_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT NOT NULL,
    service_id INT NOT NULL,
    order_url_norm VARCHAR(2048) NOT NULL DEFAULT '',
    scheduled_for DATETIME NOT NULL,
    expected_charge DECIMAL(18,8) NOT NULL DEFAULT 0,
    request_key CHAR(64) NOT NULL,
    payload LONGTEXT NOT NULL,
    status ENUM('scheduled','processing','submitted','canceled','failed') NOT NULL DEFAULT 'scheduled',
    submitted_order_id INT NULL,
    processing_started_at DATETIME NULL,
    canceled_at DATETIME NULL,
    refunded_at DATETIME NULL,
    failure_reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    PRIMARY KEY (schedule_id),
    UNIQUE KEY uq_scheduled_orders_client_request (client_id, request_key),
    KEY idx_scheduled_orders_due (status, scheduled_for),
    KEY idx_scheduled_orders_client (client_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$module = $conn->prepare(
    "INSERT IGNORE INTO modules (id, name, description, ajax_name, status, mod_sec)
     VALUES (13, :name, :description, '', 1, 1)",
);
$module->execute([
    'name' => 'Scheduled Orders',
    'description' => 'Lets customers schedule an order for a future date and time, view its details, and cancel it before submission.',
]);

echo "[OK] Scheduled Orders module and queue are available.\n";
