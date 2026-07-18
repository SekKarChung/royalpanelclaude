<?php
declare(strict_types=1);

/**
 * Migration: tickets_integrity_001
 *
 * - Fixes historical reply owner mismatches.
 * - Adds performance indexes.
 *
 * This migration is idempotent; running it multiple times is safe.
 */

function migration_tickets_integrity_001(PDO $conn): void
{
    // Fix reply owner mismatches
    $fixStmt = $conn->prepare(
        "UPDATE ticket_reply AS reply
         INNER JOIN tickets AS ticket ON ticket.ticket_id = reply.ticket_id
         SET reply.client_id = ticket.client_id
         WHERE reply.client_id <> ticket.client_id",
    );
    $fixStmt->execute();

    // Add indexes if they don't exist
    $indexes = [
        "tickets" => [
            "idx_tickets_client_lastupdate" => "(client_id, lastupdate_time, ticket_id)",
            "idx_tickets_client_support_new" => "(client_id, support_new, ticket_id)",
            "idx_tickets_admin_unread" => "(client_new, lastupdate_time, ticket_id)",
            "idx_tickets_status_lastupdate" => "(status, lastupdate_time, ticket_id)",
        ],
        "ticket_reply" => [
            "idx_ticket_reply_ticket_id_id" => "(ticket_id, id)",
        ],
    ];

    foreach ($indexes as $table => $tableIndexes) {
        foreach ($tableIndexes as $indexName => $columns) {
            $check = $conn->prepare(
                "SHOW INDEX FROM {$table} WHERE Key_name = :key_name",
            );
            $check->execute(["key_name" => $indexName]);
            if (!$check->fetch()) {
                $conn->exec(
                    "ALTER TABLE {$table} ADD INDEX {$indexName} {$columns}",
                );
            }
        }
    }
}
