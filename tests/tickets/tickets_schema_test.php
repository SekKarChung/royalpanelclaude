<?php
declare(strict_types=1);

$passed = 0;
function check(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $passed++;
}

// Skip if no database config
if (!isset($conn) && !file_exists(__DIR__ . '/../../int/config.php')) {
    fwrite(STDOUT, "SKIP: No database configuration available.\n");
    exit(0);
}

// This test requires a database connection. If running standalone, try to load config.
if (!isset($conn)) {
    try {
        $config = require __DIR__ . '/../../int/config.php';
        $db = $config['db'];
        $conn = new PDO(
            "mysql:host={$db['host']};dbname={$db['name']};charset=" .
                ($db['charset'] ?? 'utf8mb4'),
            $db['user'],
            $db['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
    } catch (Throwable $e) {
        fwrite(STDERR, "FAIL: Could not establish a database connection.\n");
        exit(1);
    }
}

if (!$conn || !($conn instanceof PDO)) {
    fwrite(STDERR, "FAIL: No PDO connection.\n");
    exit(1);
}

// Check columns exist
$ticketCols = $conn->query("DESCRIBE tickets")->fetchAll(PDO::FETCH_COLUMN);
check(in_array('ticket_id', $ticketCols), 'tickets has ticket_id');
check(in_array('client_id', $ticketCols), 'tickets has client_id');
check(in_array('status', $ticketCols), 'tickets has status');
check(in_array('canmessage', $ticketCols), 'tickets has canmessage');
check(in_array('client_new', $ticketCols), 'tickets has client_new');
check(in_array('support_new', $ticketCols), 'tickets has support_new');

$replyCols = $conn->query("DESCRIBE ticket_reply")->fetchAll(PDO::FETCH_COLUMN);
check(in_array('id', $replyCols), 'ticket_reply has id');
check(in_array('ticket_id', $replyCols), 'ticket_reply has ticket_id');
check(in_array('client_id', $replyCols), 'ticket_reply has client_id');
check(in_array('support', $replyCols), 'ticket_reply has support');
check(in_array('message', $replyCols), 'ticket_reply has message');

// Check indexes
$ticketIndexes = $conn->query("SHOW INDEX FROM tickets")->fetchAll(PDO::FETCH_ASSOC);
$indexNames = array_column($ticketIndexes, 'Key_name');
check(in_array('idx_tickets_client_lastupdate', $indexNames), 'tickets has idx_tickets_client_lastupdate');
check(in_array('idx_tickets_client_support_new', $indexNames), 'tickets has idx_tickets_client_support_new');
check(in_array('idx_tickets_admin_unread', $indexNames), 'tickets has idx_tickets_admin_unread');
check(in_array('idx_tickets_status_lastupdate', $indexNames), 'tickets has idx_tickets_status_lastupdate');

$replyIndexes = $conn->query("SHOW INDEX FROM ticket_reply")->fetchAll(PDO::FETCH_ASSOC);
$replyIndexNames = array_column($replyIndexes, 'Key_name');
check(in_array('idx_ticket_reply_ticket_id_id', $replyIndexNames), 'ticket_reply has idx_ticket_reply_ticket_id_id');

// Check reply owner mismatches
$mismatchStmt = $conn->query(
    "SELECT COUNT(*)
     FROM ticket_reply AS reply
     INNER JOIN tickets AS ticket ON ticket.ticket_id = reply.ticket_id
     WHERE reply.client_id <> ticket.client_id"
);
$mismatchCount = (int) $mismatchStmt->fetchColumn();
check($mismatchCount === 0, 'no reply owner mismatches found');

fwrite(STDOUT, "All " . $passed . " schema checks passed.\n");
