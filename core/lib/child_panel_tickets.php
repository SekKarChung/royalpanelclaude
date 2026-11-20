<?php
declare(strict_types=1);
/**
 * Order-ticket forwarding between a child panel and the main panel.
 *
 * Child side: an Order ticket (Refill / Refund / Speed Up) about orders that
 * were placed through the main panel is queued in ticket_forwards and sent to
 * the main panel's API. Customer replies are pushed up and support replies
 * are pulled back, so the child panel's staff never has to handle it.
 *
 * Main side: three API actions (ticket_add, ticket_status, ticket_reply),
 * available only to accounts that own an active child panel.
 */
require_once __DIR__ . '/tickets_page.php';

const CHILD_PANEL_TICKET_TYPES = [
    'refill' => 'Request Refill',
    'refund' => 'Request Refund (Partial or Cancellation)',
    'speedup' => 'Speed Up',
];
const CHILD_PANEL_TICKET_MAX_OPEN = 500;
const CHILD_PANEL_TICKET_MAX_ATTEMPTS = 10;

function childPanelTicketTypeForSubject(string $subject): ?string
{
    $type = array_search($subject, CHILD_PANEL_TICKET_TYPES, true);
    return $type === false ? null : (string) $type;
}

/** Whether an order in the given status may receive this request (same rule as the web form). */
function childPanelTicketOrderAllowed(string $type, string $orderStatus): bool
{
    $status = strtolower($orderStatus);
    return match ($type) {
        'refill' => in_array($status, ['completed', 'partial'], true),
        'refund' => !in_array($status, ['canceled', 'completed'], true),
        'speedup' => in_array($status, ['pending', 'inprogress', 'processing'], true),
        default => false,
    };
}

function childPanelTicketRefIsValid(string $ref): bool
{
    return preg_match('/\A[a-z0-9.-]{1,253}#[1-9][0-9]{0,9}\z/', $ref) === 1;
}

function childPanelTicketRefMarker(string $ref): string
{
    return '[Child panel ticket ' . $ref . ']';
}

function childPanelTicketLikeEscape(string $value): string
{
    return strtr($value, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
}

// ---------------------------------------------------------------------------
// Main panel: API actions
// ---------------------------------------------------------------------------

function childPanelTicketApiOwnsPanel(PDO|LoggedPDO $conn, int $clientId): bool
{
    $q = $conn->prepare("SELECT 1 FROM child_panels WHERE client_id = :c AND panel_status = 'active' AND panel_db_name IS NOT NULL LIMIT 1");
    $q->execute(['c' => $clientId]);
    return (bool) $q->fetchColumn();
}

/** action=ticket_add: type, orders (comma-separated main-panel order ids), message, ref. */
function childPanelTicketApiAdd(PDO|LoggedPDO $conn, array $client, array $post): array
{
    $clientId = (int) $client['client_id'];
    if (!childPanelTicketApiOwnsPanel($conn, $clientId)) return ['error' => 'Ticket API is available to child panels only.', 'status' => '108'];
    $type = strtolower(trim((string) ($post['type'] ?? '')));
    if (!isset(CHILD_PANEL_TICKET_TYPES[$type])) return ['error' => 'Invalid ticket type.', 'status' => '107'];
    $ref = strtolower(trim((string) ($post['ref'] ?? '')));
    if (!childPanelTicketRefIsValid($ref)) return ['error' => 'Invalid ticket reference.', 'status' => '107'];
    $orderIds = ticketsParseOrderIds((string) ($post['orders'] ?? ''));
    if (!$orderIds || count($orderIds) > 100) return ['error' => 'Provide 1 to 100 order IDs.', 'status' => '107'];
    $message = ticketsNormalizePlainMessage((string) ($post['message'] ?? ''));
    if (mb_strlen($message, 'UTF-8') > 5000) $message = mb_substr($message, 0, 5000, 'UTF-8');

    $marker = childPanelTicketRefMarker($ref);
    $existing = $conn->prepare(
        "SELECT t.ticket_id FROM tickets t INNER JOIN ticket_reply r ON r.ticket_id = t.ticket_id
          WHERE t.client_id = :c AND r.support = '1' AND r.message LIKE :m ESCAPE '\\\\'
          ORDER BY t.ticket_id ASC LIMIT 1",
    );
    $existing->execute(['c' => $clientId, 'm' => '%' . childPanelTicketLikeEscape($marker) . '%']);
    $existingId = $existing->fetchColumn();
    if ($existingId !== false) return ['ticket' => (int) $existingId, 'duplicate' => true];

    $open = $conn->prepare("SELECT COUNT(*) FROM tickets WHERE client_id = :c AND status <> 'closed'");
    $open->execute(['c' => $clientId]);
    if ((int) $open->fetchColumn() >= CHILD_PANEL_TICKET_MAX_OPEN) return ['error' => 'Too many open tickets.', 'status' => '109'];

    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $orders = $conn->prepare("SELECT order_id, order_status FROM orders WHERE client_id = ? AND order_id IN ({$placeholders})");
    $orders->execute(array_merge([$clientId], $orderIds));
    $found = [];
    foreach ($orders->fetchAll(PDO::FETCH_ASSOC) as $row) $found[(int) $row['order_id']] = (string) $row['order_status'];
    $accepted = [];
    $rejected = [];
    foreach ($orderIds as $orderId) {
        if (!isset($found[$orderId])) $rejected[$orderId] = 'Order not found.';
        elseif (!childPanelTicketOrderAllowed($type, $found[$orderId])) $rejected[$orderId] = 'Order status does not allow this request.';
        else $accepted[] = $orderId;
    }
    if (!$accepted) return ['error' => 'No order can receive this request.', 'status' => '110', 'rejected' => $rejected];

    $now = date('Y-m-d H:i:s');
    $body = ticketsBuildOrderSummary($accepted, $marker . ($message !== '' ? "\n" . $message : ''));
    $conn->beginTransaction();
    try {
        $conn->prepare(
            "INSERT INTO tickets (client_id, subject, time, lastupdate_time, support_new, client_new, status, canmessage)
             VALUES (:c, :s, :t, :u, '1', '2', 'pending', '2')",
        )->execute(['c' => $clientId, 's' => CHILD_PANEL_TICKET_TYPES[$type], 't' => $now, 'u' => $now]);
        $ticketId = (int) $conn->lastInsertId();
        $conn->prepare(
            "INSERT INTO ticket_reply (ticket_id, client_id, support_team, time, support, message)
             VALUES (:tid, :c, '', :t, '1', :m)",
        )->execute(['tid' => $ticketId, 'c' => $clientId, 't' => $now, 'm' => $body]);
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $e;
    }
    return ['ticket' => $ticketId, 'accepted' => $accepted, 'rejected' => $rejected];
}

function childPanelTicketApiLoad(PDO|LoggedPDO $conn, int $clientId, mixed $ticketId): ?array
{
    $id = ticketsPositiveId($ticketId);
    if ($id < 1) return null;
    $q = $conn->prepare('SELECT ticket_id, status, canmessage FROM tickets WHERE ticket_id = :t AND client_id = :c');
    $q->execute(['t' => $id, 'c' => $clientId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** action=ticket_status: ticket, after (last support reply id already received). */
function childPanelTicketApiStatus(PDO|LoggedPDO $conn, array $client, array $post): array
{
    $clientId = (int) $client['client_id'];
    if (!childPanelTicketApiOwnsPanel($conn, $clientId)) return ['error' => 'Ticket API is available to child panels only.', 'status' => '108'];
    $ticket = childPanelTicketApiLoad($conn, $clientId, $post['ticket'] ?? '');
    if ($ticket === null) return ['error' => 'Ticket not found.', 'status' => '104'];
    $after = max(0, (int) ($post['after'] ?? 0));
    $q = $conn->prepare("SELECT id, time, message FROM ticket_reply WHERE ticket_id = :t AND support = '2' AND id > :a ORDER BY id ASC LIMIT 50");
    $q->execute(['t' => (int) $ticket['ticket_id'], 'a' => $after]);
    $replies = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $replies[] = ['id' => (int) $row['id'], 'time' => (string) $row['time'], 'message' => (string) $row['message']];
    }
    return ['ticket' => (int) $ticket['ticket_id'], 'state' => (string) $ticket['status'], 'replies' => $replies];
}

/** action=ticket_reply: ticket, message. */
function childPanelTicketApiReply(PDO|LoggedPDO $conn, array $client, array $post): array
{
    $clientId = (int) $client['client_id'];
    if (!childPanelTicketApiOwnsPanel($conn, $clientId)) return ['error' => 'Ticket API is available to child panels only.', 'status' => '108'];
    $ticket = childPanelTicketApiLoad($conn, $clientId, $post['ticket'] ?? '');
    if ($ticket === null) return ['error' => 'Ticket not found.', 'status' => '104'];
    $message = ticketsNormalizePlainMessage((string) ($post['message'] ?? ''));
    if (ticketsMessageLength($message) < 1) return ['error' => 'Message is empty.', 'status' => '107'];
    if (mb_strlen($message, 'UTF-8') > 5000) $message = mb_substr($message, 0, 5000, 'UTF-8');
    if ((string) $ticket['status'] === 'closed' || (string) $ticket['canmessage'] !== '2') {
        return ['error' => 'Ticket is closed.', 'status' => '111', 'state' => 'closed'];
    }
    $now = date('Y-m-d H:i:s');
    $conn->beginTransaction();
    try {
        $update = $conn->prepare(
            "UPDATE tickets SET lastupdate_time = :t, status = 'pending', client_new = '2', support_new = '1'
              WHERE ticket_id = :id AND client_id = :c AND status <> 'closed' AND canmessage = '2'",
        );
        $update->execute(['t' => $now, 'id' => (int) $ticket['ticket_id'], 'c' => $clientId]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Ticket state changed.');
        $conn->prepare(
            "INSERT INTO ticket_reply (ticket_id, client_id, support_team, time, support, message)
             VALUES (:tid, :c, '', :t, '1', :m)",
        )->execute(['tid' => (int) $ticket['ticket_id'], 'c' => $clientId, 't' => $now, 'm' => $message]);
        $replyId = (int) $conn->lastInsertId();
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        return ['error' => 'Reply could not be saved.', 'status' => '112'];
    }
    return ['ticket' => (int) $ticket['ticket_id'], 'reply' => $replyId];
}

// ---------------------------------------------------------------------------
// Child panel: queue and sync
// ---------------------------------------------------------------------------

/** The child panel's provider row that points at the main panel, or null. */
function childPanelTicketParentProvider(PDO|LoggedPDO $conn, string $parentUrl): ?array
{
    $q = $conn->prepare('SELECT id, api_url, api_key FROM service_api WHERE api_url = :u ORDER BY id ASC LIMIT 1');
    $q->execute(['u' => rtrim($parentUrl, '/') . '/api/v2']);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Queue a just-created Order ticket for the main panel. Call inside the
 * ticket-creation transaction. Returns false when none of the orders went
 * through the main panel, in which case the ticket stays with the child panel.
 */
function childPanelTicketQueue(PDO|LoggedPDO $conn, int $ticketId, int $initialReplyId, string $subject, array $orderIds, int $parentProviderId): bool
{
    $type = childPanelTicketTypeForSubject($subject);
    if ($type === null || !$orderIds || $parentProviderId < 1) return false;
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $q = $conn->prepare("SELECT api_orderid FROM orders WHERE order_api = ? AND api_orderid > 0 AND order_id IN ({$placeholders})");
    $q->execute(array_merge([$parentProviderId], array_map('intval', $orderIds)));
    $parentIds = array_values(array_unique(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN))));
    if (!$parentIds) return false;
    $now = date('Y-m-d H:i:s');
    $conn->prepare(
        "INSERT INTO ticket_forwards (ticket_id, state, request_type, parent_order_ids, last_local_reply_id, created_at, updated_at)
         VALUES (:t, 'queued', :type, :ids, :reply, :c, :u)",
    )->execute(['t' => $ticketId, 'type' => $type, 'ids' => implode(',', $parentIds), 'reply' => $initialReplyId, 'c' => $now, 'u' => $now]);
    return true;
}

function childPanelTicketForwardFail(PDO|LoggedPDO $conn, int $forwardId, string $error): void
{
    $conn->prepare(
        "UPDATE ticket_forwards
            SET attempts = attempts + 1, last_error = :e, updated_at = :u,
                state = CASE WHEN attempts + 1 >= :max THEN 'failed' ELSE state END
          WHERE id = :id",
    )->execute(['e' => substr($error, 0, 250), 'u' => date('Y-m-d H:i:s'), 'max' => CHILD_PANEL_TICKET_MAX_ATTEMPTS, 'id' => $forwardId]);
}

/**
 * One sync pass. $call(array $fields): array performs a main-panel API call
 * and returns the decoded response. Returns counters for the cron report.
 */
function childPanelTicketSync(PDO|LoggedPDO $conn, callable $call, string $domain, int $limit = 40): array
{
    $stats = ['sent' => 0, 'replies_up' => 0, 'replies_down' => 0, 'closed' => 0, 'errors' => 0];
    $rows = $conn->query(
        "SELECT f.*, t.status AS ticket_status, t.client_id AS ticket_client
           FROM ticket_forwards f INNER JOIN tickets t ON t.ticket_id = f.ticket_id
          WHERE f.state IN ('queued','open')
          ORDER BY f.updated_at ASC LIMIT {$limit}",
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $forwardId = (int) $row['id'];
        $ticketId = (int) $row['ticket_id'];
        $now = date('Y-m-d H:i:s');
        try {
            if ((string) $row['state'] === 'queued') {
                $first = $conn->prepare("SELECT message FROM ticket_reply WHERE ticket_id = :t AND support = '1' ORDER BY id ASC LIMIT 1");
                $first->execute(['t' => $ticketId]);
                $message = (string) $first->fetchColumn();
                // Drop the child panel's own "Order ID(s): ..." header; the main panel adds its own.
                $message = trim((string) preg_replace('/\AOrder ID\(s\):[^\n]*\n*/', '', $message));
                $response = $call([
                    'action' => 'ticket_add',
                    'type' => (string) $row['request_type'],
                    'orders' => (string) $row['parent_order_ids'],
                    'message' => $message,
                    'ref' => $domain . '#' . $ticketId,
                ]);
                if (empty($response['ticket'])) {
                    throw new RuntimeException((string) ($response['error'] ?? 'Main panel did not accept the ticket.'));
                }
                $conn->prepare("UPDATE ticket_forwards SET state = 'open', parent_ticket_id = :p, attempts = 0, last_error = NULL, updated_at = :u WHERE id = :id")
                    ->execute(['p' => (int) $response['ticket'], 'u' => $now, 'id' => $forwardId]);
                $stats['sent']++;
                continue;
            }

            $parentTicketId = (int) $row['parent_ticket_id'];

            // Customer replies go up, one at a time, in order.
            $up = $conn->prepare("SELECT id, message FROM ticket_reply WHERE ticket_id = :t AND support = '1' AND id > :a ORDER BY id ASC LIMIT 10");
            $up->execute(['t' => $ticketId, 'a' => (int) $row['last_local_reply_id']]);
            foreach ($up->fetchAll(PDO::FETCH_ASSOC) as $reply) {
                $response = $call(['action' => 'ticket_reply', 'ticket' => $parentTicketId, 'message' => (string) $reply['message']]);
                if (empty($response['reply']) && (string) ($response['state'] ?? '') !== 'closed') {
                    throw new RuntimeException((string) ($response['error'] ?? 'Main panel did not accept the reply.'));
                }
                $conn->prepare('UPDATE ticket_forwards SET last_local_reply_id = :r, updated_at = :u WHERE id = :id')
                    ->execute(['r' => (int) $reply['id'], 'u' => $now, 'id' => $forwardId]);
                $stats['replies_up']++;
            }

            // Support replies come down.
            $response = $call(['action' => 'ticket_status', 'ticket' => $parentTicketId, 'after' => (int) $row['last_parent_reply_id']]);
            if (!isset($response['state'])) {
                throw new RuntimeException((string) ($response['error'] ?? 'Main panel did not return the ticket.'));
            }
            $lastParentReply = (int) $row['last_parent_reply_id'];
            $incoming = is_array($response['replies'] ?? null) ? $response['replies'] : [];
            $conn->beginTransaction();
            try {
                foreach ($incoming as $reply) {
                    $replyId = (int) ($reply['id'] ?? 0);
                    $html = ticketsSanitizeSupportHtml((string) ($reply['message'] ?? ''));
                    if ($replyId <= $lastParentReply) continue;
                    if (!ticketsSupportMessageIsEmpty($html)) {
                        $conn->prepare(
                            "INSERT INTO ticket_reply (ticket_id, client_id, support_team, time, support, message)
                             VALUES (:t, :c, 'Support', :time, '2', :m)",
                        )->execute(['t' => $ticketId, 'c' => (int) $row['ticket_client'], 'time' => $now, 'm' => $html]);
                        $stats['replies_down']++;
                    }
                    $lastParentReply = $replyId;
                }
                $parentClosed = (string) $response['state'] === 'closed';
                $localClosed = (string) $row['ticket_status'] === 'closed';
                if ($lastParentReply > (int) $row['last_parent_reply_id'] && !$localClosed) {
                    $conn->prepare("UPDATE tickets SET status = :s, support_new = '2', client_new = '1', lastupdate_time = :u WHERE ticket_id = :t")
                        ->execute(['s' => $parentClosed ? 'closed' : 'answered', 'u' => $now, 't' => $ticketId]);
                } elseif ($parentClosed && !$localClosed) {
                    $conn->prepare("UPDATE tickets SET status = 'closed', lastupdate_time = :u WHERE ticket_id = :t")->execute(['u' => $now, 't' => $ticketId]);
                }
                $newState = ($parentClosed || $localClosed) ? 'closed' : 'open';
                if ($newState === 'closed') $stats['closed']++;
                $conn->prepare('UPDATE ticket_forwards SET state = :s, last_parent_reply_id = :r, attempts = 0, last_error = NULL, updated_at = :u WHERE id = :id')
                    ->execute(['s' => $newState, 'r' => $lastParentReply, 'u' => $now, 'id' => $forwardId]);
                $conn->commit();
            } catch (Throwable $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                throw $e;
            }
        } catch (Throwable $e) {
            $stats['errors']++;
            childPanelTicketForwardFail($conn, $forwardId, $e->getMessage());
        }
    }
    return $stats;
}
