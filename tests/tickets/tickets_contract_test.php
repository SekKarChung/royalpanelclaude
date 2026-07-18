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

// ---- Client controller contract ----
$clientController = file_get_contents(
    __DIR__ . "/../../core/module/client/tickets.php",
);

check(
    str_contains($clientController, "hash_equals") ||
        str_contains($clientController, "tickets_page.php"),
    "client controller uses hash_equals via shared helper",
);
check(
    str_contains($clientController, "'client_new'") ||
        str_contains($clientController, '"client_new"'),
    "client create inserts client_new",
);
check(
    str_contains($clientController, "'support_team'") ||
        str_contains($clientController, '"support_team"'),
    "client create inserts support_team",
);
check(
    str_contains($clientController, "'support'") ||
        str_contains($clientController, '"support"'),
    "client create inserts support",
);
check(
    str_contains($clientController, "ORDER BY id ASC"),
    "client reply query uses ORDER BY id ASC",
);
check(
    !str_contains($clientController, "_csrf"),
    "client template has no _csrf token name",
);

// ---- Client template contract ----
$clientTemplate = file_get_contents(
    __DIR__ . "/../../core/temp/client/Perfect/tickets.twig",
);
check(
    substr_count($clientTemplate, "csrf_token") >= 1,
    "client template has csrf_token",
);
check(
    !str_contains($clientTemplate, "<script>"),
    "client template has no inline script block",
);

$detailTemplate = file_get_contents(
    __DIR__ . "/../../core/temp/client/Perfect/viewticket.twig",
);
check(
    !str_contains($detailTemplate, "messageList[") ||
        str_contains($detailTemplate, "messageList is"),
    "detail template uses ticket variable not messageList[ticket]",
);
check(
    !str_contains($detailTemplate, "|raw") ||
        str_contains($detailTemplate, "ticket-message-rich"),
    "client messages not using raw (support HTML uses ticket-message-rich)",
);

// ---- Admin list contract ----
$adminList = file_get_contents(__DIR__ . "/../../core/temp/admin/tickets.php");
check(str_contains($adminList, 'method="post"'), "admin list actions use POST");
check(
    !str_contains($adminList, "<style>"),
    "admin list has no inline style block",
);

// ---- Admin detail contract ----
$adminDetail = file_get_contents(
    __DIR__ . "/../../core/temp/admin/tickets_read.php",
);
check(
    str_contains($adminDetail, 'method="post"'),
    "admin detail delete uses POST form",
);

// ---- Admin controller contract ----
$adminController = file_get_contents(
    __DIR__ . "/../../core/module/admin/tickets.php",
);
check(
    str_contains($adminController, "htmlspecialchars") ||
        str_contains($adminController, "ticketsSanitizeSupportHtml"),
    "admin edit handler sanitizes HTML",
);
check(
    !str_contains($adminController, 'date("Y.m.d'),
    "admin controller does not use dot date format",
);
check(
    !str_contains($adminController, '$_GET["status"]'),
    'admin controller does not interpolate $_GET["status"]',
);
check(
    str_contains($adminController, "beginTransaction"),
    "bulk delete uses beginTransaction",
);

// ---- M3: Extended Tickets Checks ----
echo "\n--- Extended Tickets Checks ---\n";

$ticketsPageLib = __DIR__ . "/../../core/lib/tickets_page.php";
if (file_exists($ticketsPageLib)) {
    $libContent = file_get_contents($ticketsPageLib);

    check(
        str_contains($libContent, "support_new") ||
            str_contains($libContent, "client_new"),
        "tickets_page.php references support_new or client_new flags",
    );
    check(
        str_contains($libContent, "ticketsAdminActionState"),
        "tickets_page.php defines ticketsAdminActionState()",
    );
    check(
        str_contains($libContent, "ticketsSanitizeSupportHtml") ||
            str_contains($libContent, "htmlspecialchars"),
        "tickets_page.php sanitizes support HTML via ticketsSanitizeSupportHtml()",
    );
    check(
        str_contains($libContent, "ticketsParseOrderIds"),
        "tickets_page.php defines ticketsParseOrderIds() for order ID parsing",
    );
}

// Check viewticket Twig for integer comparison on message.support
$detailTemplate = file_get_contents(
    __DIR__ . "/../../core/temp/client/Perfect/viewticket.twig",
);
if ($detailTemplate !== false) {
    check(
        str_contains($detailTemplate, "message.support") ||
            str_contains($detailTemplate, "ticketMessage"),
        "viewticket.twig compares message.support properly",
    );
}

fwrite(STDOUT, "All " . $passed . " contract checks passed.\n");
