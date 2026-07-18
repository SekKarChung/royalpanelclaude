<?php
declare(strict_types=1);

require_once __DIR__ . "/theme_builder_html_sanitizer.php";

const TICKET_STATUS_PENDING = "pending";
const TICKET_STATUS_ANSWERED = "answered";
const TICKET_STATUS_CLOSED = "closed";

const TICKET_FLAG_READ = "1";
const TICKET_FLAG_UNREAD = "2";
const TICKET_REPLY_LOCKED = "1";
const TICKET_REPLY_ALLOWED = "2";

const TICKET_ORDER_ACTIONS = [
    "Request Refill",
    "Request Refund (Partial or Cancellation)",
    "Speed Up",
];

function ticketsCsrfIsValid(array $post, array $session): bool
{
    $submitted = (string) ($post["csrf_token"] ?? "");
    $expected = (string) ($session["csrf_token"] ?? "");

    return $submitted !== "" &&
        $expected !== "" &&
        hash_equals($expected, $submitted);
}

function ticketsPositiveId(mixed $value): int
{
    $value = (string) $value;
    if ($value === "" || !ctype_digit($value)) {
        return 0;
    }

    $id = (int) $value;
    return $id > 0 ? $id : 0;
}

function ticketsNormalizeDate(?string $value): string
{
    $value = trim((string) $value);
    if ($value === "" || $value === "0000-00-00 00:00:00") {
        return "";
    }

    foreach (["Y-m-d H:i:s", "Y.m.d H:i:s"] as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        if ($date instanceof DateTimeImmutable) {
            return $date->format("Y-m-d H:i:s");
        }
    }

    try {
        return (new DateTimeImmutable($value))->format("Y-m-d H:i:s");
    } catch (Throwable) {
        return "";
    }
}

function ticketsCleanSubject(string $subject): string
{
    return trim(
        (string) preg_replace('/\s*\(ID:\s*[0-9,\s]*\)\s*$/i', "", $subject),
    );
}

function ticketsNormalizePlainMessage(string $message): string
{
    $message = str_replace(["\r\n", "\r"], "\n", $message);
    return trim($message);
}

function ticketsMessageLength(string $message): int
{
    $collapsed = preg_replace("/\s+/u", "", strip_tags($message));
    return mb_strlen((string) $collapsed, "UTF-8");
}

function ticketsParseOrderIds(string $raw): array
{
    $normalized = preg_replace("/\s+/u", "", $raw);
    if (
        $normalized === "" ||
        !preg_match('/^[0-9]+(?:,[0-9]+)*$/', $normalized)
    ) {
        return [];
    }

    $ids = [];
    foreach (explode(",", $normalized) as $value) {
        $id = ticketsPositiveId($value);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

function ticketsSanitizeSupportHtml(string $html): string
{
    $html = trim($html);
    if ($html === "") {
        return "";
    }

    $allowed =
        "<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><code><pre>";
    $html = strip_tags($html, $allowed);
    return trim(themeBuilderSanitizeCustomHtmlFragment($html));
}

function ticketsSupportMessageIsEmpty(string $html): bool
{
    $text = html_entity_decode(
        strip_tags(str_replace(["<br>", "<br/>", "<br />"], "\n", $html)),
        ENT_QUOTES | ENT_HTML5,
        "UTF-8",
    );
    return ticketsMessageLength($text) === 0;
}

function ticketsBuildOrderSummary(
    array $acceptedIds,
    string $plainMessage,
): string {
    $idsList = implode(", ", array_map("strval", $acceptedIds));

    return "Order ID(s): " . $idsList . "\n\n" . $plainMessage;
}

/**
 * Render a client-authored plain-text message as safe HTML.
 * Detects "Order ID(s): ..." lines and wraps them in a styled box with a
 * one-click copy button.  All other text is escaped and preserved with <br>.
 */
function ticketsRenderClientMessage(string $raw): string
{
    $lines = explode("\n", $raw);
    $idsLine = "";
    $bodyLines = [];
    $foundIds = false;

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (!$foundIds && stripos($trimmed, "Order ID(s):") === 0) {
            $idsLine = trim(substr($trimmed, strlen("Order ID(s):")));
            $foundIds = true;
            continue;
        }
        $bodyLines[] = $line;
    }

    $html = "";

    if ($foundIds && $idsLine !== "") {
        $safeIds = htmlspecialchars($idsLine, ENT_QUOTES, "UTF-8");
        $html .=
            '<div class="ticket-order-ids-box">' .
            '<div class="ticket-order-ids-header">' .
            '<span class="ticket-order-ids-label">' .
            '<i class="fa fa-list-ol"></i> Order ID(s)</span>' .
            '<button type="button" class="ticket-copy-ids-btn" ' .
            'data-copy-ids="' .
            $safeIds .
            '" ' .
            'title="Copy all Order IDs">' .
            '<i class="fa fa-copy"></i> <span>Copy</span>' .
            "</button>" .
            "</div>" .
            '<div class="ticket-order-ids-list">' .
            $safeIds .
            "</div>" .
            "</div>";
    }

    $body = trim(implode("\n", $bodyLines));
    if ($body !== "") {
        $html .=
            '<div class="ticket-message-body">' .
            nl2br(htmlspecialchars($body, ENT_QUOTES, "UTF-8"), false) .
            "</div>";
    }

    return $html;
}

function ticketsAdminActionState(string $action): ?array
{
    return match ($action) {
        "unread" => ["client_new" => TICKET_FLAG_UNREAD],
        "read" => ["client_new" => TICKET_FLAG_READ],
        "lock" => ["canmessage" => TICKET_REPLY_LOCKED],
        "unlock" => ["canmessage" => TICKET_REPLY_ALLOWED],
        "close" => [
            "status" => TICKET_STATUS_CLOSED,
            "canmessage" => TICKET_REPLY_LOCKED,
            "client_new" => TICKET_FLAG_READ,
            "support_new" => TICKET_FLAG_UNREAD,
        ],
        "reopen" => [
            "status" => TICKET_STATUS_PENDING,
            "canmessage" => TICKET_REPLY_ALLOWED,
            "client_new" => TICKET_FLAG_READ,
            "support_new" => TICKET_FLAG_UNREAD,
        ],
        "pending" => [
            "status" => TICKET_STATUS_PENDING,
            "canmessage" => TICKET_REPLY_ALLOWED,
        ],
        "answered" => [
            "status" => TICKET_STATUS_ANSWERED,
            "client_new" => TICKET_FLAG_READ,
            "support_new" => TICKET_FLAG_UNREAD,
        ],
        default => null,
    };
}

function ticketsBuildAdminQuery(array $query): array
{
    $clauses = [];
    $params = [];
    $normalized = [
        "search" => trim((string) ($query["search"] ?? "")),
        "search_type" => (string) ($query["search_type"] ?? "ticket_id"),
        "status" => (string) ($query["status"] ?? ""),
        "read_status" => (string) ($query["read_status"] ?? ""),
        "assignee_id" => (string) ($query["assignee_id"] ?? ""),
        "sort_by" => (string) ($query["sort_by"] ?? ""),
        "sort_dir" => strtolower((string) ($query["sort_dir"] ?? "desc")),
    ];

    $allowedSearch = ["ticket_id", "subject", "message", "client"];
    if (!in_array($normalized["search_type"], $allowedSearch, true)) {
        $normalized["search_type"] = "ticket_id";
    }

    if ($normalized["search"] === "unread" && empty($query["search_type"])) {
        $normalized["search"] = "";
        $normalized["read_status"] = "unread";
    }

    if ($normalized["search"] !== "") {
        $params["search_like"] = "%" . $normalized["search"] . "%";
        $clauses[] = match ($normalized["search_type"]) {
            "ticket_id" => "CAST(tickets.ticket_id AS CHAR) LIKE :search_like",
            "subject" => "tickets.subject LIKE :search_like",
            "client" => "clients.username LIKE :search_like",
            "message" => "EXISTS (
                SELECT 1
                FROM ticket_reply searched_reply
                WHERE searched_reply.ticket_id = tickets.ticket_id
                  AND searched_reply.message LIKE :search_like
            )",
        };
    }

    if (
        in_array($normalized["status"], ["pending", "answered", "closed"], true)
    ) {
        $clauses[] = "tickets.status = :status";
        $params["status"] = $normalized["status"];
    } else {
        $normalized["status"] = "";
    }

    if (in_array($normalized["read_status"], ["read", "unread"], true)) {
        $clauses[] = "tickets.client_new = :client_new";
        $params["client_new"] =
            $normalized["read_status"] === "read" ? "1" : "2";
    } else {
        $normalized["read_status"] = "";
    }

    if ($normalized["assignee_id"] !== "") {
        if ($normalized["assignee_id"] === "unassigned") {
            $clauses[] = "tickets.assignee_id IS NULL";
        } else {
            $clauses[] = "tickets.assignee_id = :assignee_id";
            $params["assignee_id"] = (int) $normalized["assignee_id"];
        }
    }

    $allowedSort = ["time", "lastupdate_time"];
    if (
        in_array($normalized["sort_by"], $allowedSort, true) &&
        in_array($normalized["sort_dir"], ["asc", "desc"], true)
    ) {
        $orderBy =
            "tickets." .
            $normalized["sort_by"] .
            " " .
            strtoupper($normalized["sort_dir"]) .
            ", tickets.ticket_id DESC";
    } else {
        $normalized["sort_by"] = "";
        $normalized["sort_dir"] = "desc";
        $orderBy =
            "FIELD(tickets.status, 'pending', 'answered', 'closed'), " .
            "tickets.lastupdate_time DESC, tickets.ticket_id DESC";
    }

    $queryString = http_build_query(
        array_filter(
            $normalized,
            static fn(string $value): bool => $value !== "",
        ),
        "",
        "&",
        PHP_QUERY_RFC3986,
    );

    return [
        "where_sql" => $clauses ? " WHERE " . implode(" AND ", $clauses) : "",
        "params" => $params,
        "order_by" => $orderBy,
        "query" => $normalized,
        "query_string" => $queryString,
    ];
}
