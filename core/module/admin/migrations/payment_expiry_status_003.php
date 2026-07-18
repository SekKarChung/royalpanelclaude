<?php
/**
 * Allow the expired status used by expire_payments.php and the admin UI.
 *
 * Existing status values are preserved. This migration deliberately does not
 * expire or otherwise update any payment rows.
 */

$stmt = $conn->prepare(
    "SELECT COLUMN_TYPE
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'payments'
        AND COLUMN_NAME = 'payment_status'"
);
$stmt->execute();
$columnType = (string) $stmt->fetchColumn();

if ($columnType === '') {
    throw new RuntimeException('payments.payment_status does not exist');
}

if (strpos($columnType, "'4'") === false) {
    $conn->exec(
        "ALTER TABLE payments
         MODIFY payment_status ENUM('1','2','3','4') NOT NULL DEFAULT '1'"
    );
    echo "[OK] payment_status now supports expired status 4\n";
} else {
    echo "[INFO] payment_status already supports expired status 4\n";
}
