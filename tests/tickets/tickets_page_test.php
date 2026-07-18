<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/lib/tickets_page.php';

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

// ticketsPositiveId
check(ticketsPositiveId("") === 0, 'empty string rejected');
check(ticketsPositiveId("0") === 0, 'zero rejected');
check(ticketsPositiveId("-4") === 0, 'negative rejected');
check(ticketsPositiveId("12-3") === 0, 'punctuated ticket ID rejected');
check(ticketsPositiveId("abc") === 0, 'nonnumeric rejected');
check(ticketsPositiveId("42") === 42, 'positive integer preserved');

// ticketsNormalizeDate
check(ticketsNormalizeDate("") === "", 'empty date returns empty');
check(ticketsNormalizeDate("0000-00-00 00:00:00") === "", 'zero date returns empty');
check(ticketsNormalizeDate("2024-01-15 10:30:00") === "2024-01-15 10:30:00", 'dash format preserved');
$dotDate = ticketsNormalizeDate("2024.01.15 10:30:00");
check($dotDate === "2024-01-15 10:30:00", 'dot format normalized');
check(ticketsNormalizeDate("not-a-date") === "", 'invalid date rejected');

// ticketsCleanSubject
check(ticketsCleanSubject("Hello (ID: 10,20)") === "Hello", 'trailing ID suffix removed');
check(ticketsCleanSubject("Refill Request") === "Refill Request", 'no suffix preserved');

// ticketsParseOrderIds
check(ticketsParseOrderIds("") === [], 'empty string returns empty array');
check(ticketsParseOrderIds("abc") === [], 'nonnumeric returns empty array');
check(ticketsParseOrderIds("10, 10,20") === [10, 20], 'order IDs deduplicated');
check(ticketsParseOrderIds("1,2,3") === [1, 2, 3], 'multiple IDs parsed');

// ticketsSanitizeSupportHtml
$safe = ticketsSanitizeSupportHtml('<p onclick="x()">Hello<script>alert(1)</script></p>');
check(!str_contains($safe, "onclick"), 'event attribute removed');
check(!str_contains($safe, "script"), 'script tag removed');
check(str_contains($safe, "Hello"), 'visible text preserved');
$allowed = ticketsSanitizeSupportHtml('<strong>Bold</strong><a href="https://example.com">Link</a>');
check(str_contains($allowed, "Bold"), 'allowed tag preserved');

// ticketsAdminActionState
check(ticketsAdminActionState("unread") === ["client_new" => "2"], 'unread state matches');
check(ticketsAdminActionState("read") === ["client_new" => "1"], 'read state matches');
check(ticketsAdminActionState("invalid") === null, 'invalid action returns null');
$closeState = ticketsAdminActionState("close");
check($closeState["status"] === "closed", 'close sets status');
check($closeState["canmessage"] === "1", 'close locks replies');
$reopenState = ticketsAdminActionState("reopen");
check($reopenState["status"] === "pending", 'reopen sets pending');

// ticketsCsrfIsValid
check(ticketsCsrfIsValid([], []) === false, 'missing tokens rejected');
check(ticketsCsrfIsValid(["csrf_token" => "abc"], ["csrf_token" => "abc"]) === true, 'matching tokens accepted');
check(ticketsCsrfIsValid(["csrf_token" => "abc"], ["csrf_token" => "xyz"]) === false, 'mismatched tokens rejected');

// ticketsBuildAdminQuery
$emptyQuery = ticketsBuildAdminQuery([]);
check($emptyQuery["where_sql"] === "", 'empty filter has no WHERE');
check($emptyQuery["params"] === [], 'empty filter has no params');
$searchQuery = ticketsBuildAdminQuery(["search" => "test", "search_type" => "subject"]);
check(str_contains($searchQuery["where_sql"], ":search_like"), 'search uses parameterized LIKE');
check(str_contains($searchQuery["where_sql"], "subject"), 'subject search clause');
$searchQuery2 = ticketsBuildAdminQuery(["search" => "unread"]);
check($searchQuery2["query"]["read_status"] === "unread", 'search=unread maps to read_status');

fwrite(STDOUT, "All " . $passed . " tests passed.\n");
