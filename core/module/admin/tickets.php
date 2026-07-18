<?php

if (empty($user["access"]["tickets"]) || !$user["access"]["tickets"]):
    header("Location:" . site_url("admin"));
    exit();
endif;

require_once PATH . "/core/lib/tickets_page.php";

function adminTicketRequirePostAndCsrf(): void
{
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(405);
        header("Allow: POST");
        exit();
    }
    if (!ticketsCsrfIsValid($_POST, $_SESSION)) {
        http_response_code(403);
        $_SESSION["client"]["data"] = [
            "error" => 1,
            "errorText" =>
                "Your session expired. Refresh the page and try again.",
        ];
        header("Location:" . site_url("admin/tickets"));
        exit();
    }
}

function adminTicketFlash(bool $success, string $message): void
{
    $_SESSION["client"]["data"] = [
        $success ? "success" : "error" => 1,
        $success ? "successText" : "errorText" => $message,
    ];
}

// Initialize safe defaults to prevent undefined warnings
$success = 0;
$error = 0;
$successText = "";
$errorText = "";
$referrer = "";

if (
    isset($_SESSION["client"], $_SESSION["client"]["data"]) &&
    is_array($_SESSION["client"]["data"])
):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

if (!route(2)):
    $page = 1;
elseif (is_numeric(route(2))):
    $page = (int) route(2);
elseif (!is_numeric(route(2))):
    $action = route(2);
endif;

if (empty($action)):
    // ---- LIST VIEW ----
    $page = max(1, ticketsPositiveId(route(2)) ?: 1);
    $filter = ticketsBuildAdminQuery($_GET);
    $whereSql = $filter["where_sql"];
    $params = $filter["params"];

    $countStmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM tickets
         INNER JOIN clients ON clients.client_id = tickets.client_id" .
            $whereSql,
    );
    $countStmt->execute($params);
    $count = (int) $countStmt->fetchColumn();

    $perPage = 50;
    $pageCount = max(1, (int) ceil($count / $perPage));
    $page = min($page, $pageCount);
    $offset = ($page - 1) * $perPage;

    $ticketStmt = $conn->prepare(
        "SELECT tickets.ticket_id, tickets.client_id, tickets.subject,
                tickets.time, tickets.lastupdate_time, tickets.client_new,
                tickets.support_new, tickets.status, tickets.canmessage,
                clients.username, assignee_clients.username AS assignee_username
         FROM tickets
         INNER JOIN clients ON clients.client_id = tickets.client_id
         LEFT JOIN clients AS assignee_clients ON assignee_clients.client_id = tickets.assignee_id" .
            $whereSql .
            " ORDER BY " .
            $filter["order_by"] .
            " LIMIT :limit OFFSET :offset",
    );
    foreach ($params as $key => $value) {
        $ticketStmt->bindValue(":" . $key, $value, PDO::PARAM_STR);
    }
    $ticketStmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
    $ticketStmt->bindValue(":offset", $offset, PDO::PARAM_INT);
    $ticketStmt->execute();
    $tickets = $ticketStmt->fetchAll(PDO::FETCH_ASSOC);

    $paginationArr = [
        "count" => $pageCount,
        "current" => $page,
        "next" => min($pageCount, $page + 1),
        "previous" => max(1, $page - 1),
    ];
    $filterQuery = $filter["query"];
    $baseQueryString = $filter["query_string"];

    $countRows = $conn
        ->query(
            "SELECT
            COUNT(*) AS total,
            SUM(status = 'pending') AS pending_count,
            SUM(status = 'answered') AS answered_count,
            SUM(status = 'closed') AS closed_count,
            SUM(client_new = '1') AS read_count,
            SUM(client_new = '2') AS unread_count,
            SUM(assignee_id IS NULL) AS unassigned_count
         FROM tickets",
        )
        ->fetch(PDO::FETCH_ASSOC);

    function ticketsAdminUrl(array $replace = []): string
    {
        global $filterQuery;
        $query = array_merge($filterQuery, $replace);
        $query = array_filter($query, static fn($value) => $value !== "");
        return site_url("admin/tickets") .
            ($query
                ? "?" . http_build_query($query, "", "&", PHP_QUERY_RFC3986)
                : "");
    }

    $adminsStmt = $conn->query(
        "SELECT c.client_id, c.username, COUNT(t.ticket_id) AS ticket_count
         FROM clients c
         LEFT JOIN tickets t ON t.assignee_id = c.client_id
         WHERE JSON_UNQUOTE(JSON_EXTRACT(c.access, '$.admin_access')) = '1'
         GROUP BY c.client_id, c.username
         ORDER BY c.username ASC"
    );
    $admins = $adminsStmt->fetchAll(PDO::FETCH_ASSOC);

    require admin_view("tickets");
    // ---- DETAIL / REPLY ----
elseif (route(2) == "read"):
    $ticketId = ticketsPositiveId(route(3));
    if ($ticketId === 0):
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    $ticketStmt = $conn->prepare(
        "SELECT tickets.*, clients.username, assignee_clients.username AS assignee_username
         FROM tickets
         INNER JOIN clients ON clients.client_id = tickets.client_id
         LEFT JOIN clients AS assignee_clients ON assignee_clients.client_id = tickets.assignee_id
         WHERE tickets.ticket_id = :ticket_id",
    );
    $ticketStmt->execute(["ticket_id" => $ticketId]);
    $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket):
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    if ($_SERVER["REQUEST_METHOD"] === "POST"):
        adminTicketRequirePostAndCsrf();
        $message = ticketsSanitizeSupportHtml(
            (string) ($_POST["message"] ?? ""),
        );
        if (ticketsSupportMessageIsEmpty($message)):
            $error = 1;
            $errorText = "Your message must contain visible text.";
        elseif ((string) $ticket["status"] === "closed"):
            $error = 1;
            $errorText = "Reopen the ticket before replying.";
        else:
            $now = date("Y-m-d H:i:s");
            $conn->beginTransaction();
            try {
                $updateStmt = $conn->prepare(
                    "UPDATE tickets
                     SET status = 'answered',
                         lastupdate_time = :time,
                         client_new = '1',
                         support_new = '2'
                     WHERE ticket_id = :ticket_id
                       AND status <> 'closed'",
                );
                $updateStmt->execute([
                    "time" => $now,
                    "ticket_id" => $ticketId,
                ]);

                $insertStmt = $conn->prepare(
                    "INSERT INTO ticket_reply
                        (ticket_id, client_id, support_team, time, support, message)
                     VALUES
                        (:ticket_id, :client_id, :support_team, :time, '2', :message)",
                );
                $insertStmt->execute([
                    "ticket_id" => $ticketId,
                    "client_id" => (int) $ticket["client_id"],
                    "support_team" => (string) $user["username"],
                    "time" => $now,
                    "message" => $message,
                ]);

                $conn->commit();
                $_SESSION["client"]["data"]["success"] = 1;
                $_SESSION["client"]["data"]["successText"] = "Reply sent.";
                header(
                    "Location:" . site_url("admin/tickets/read/" . $ticketId),
                );
                exit();
            } catch (Throwable $exception) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                Logger::error(
                    "Admin ticket reply failed",
                    [
                        "ticket_id" => $ticketId,
                        "error" => $exception->getMessage(),
                    ],
                    "tickets",
                );
                $error = 1;
                $errorText = "The reply could not be sent.";
            }
        endif;
    endif;

    $readStmt = $conn->prepare(
        "UPDATE tickets SET client_new = '1' WHERE ticket_id = :ticket_id",
    );
    $readStmt->execute(["ticket_id" => $ticketId]);

    $replyStmt = $conn->prepare(
        "SELECT ticket_reply.*, clients.username
         FROM ticket_reply
         LEFT JOIN clients ON clients.client_id = ticket_reply.client_id
         WHERE ticket_reply.ticket_id = :ticket_id
         ORDER BY ticket_reply.id ASC",
    );
    $replyStmt->execute(["ticket_id" => $ticketId]);
    $ticketMessages = $replyStmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch attachments for this ticket
    $attachStmt = $conn->prepare("SELECT id, reply_id, file_path, file_name FROM ticket_attachments WHERE ticket_id = :ticket_id");
    $attachStmt->execute(["ticket_id" => $ticketId]);
    $attachments = $attachStmt->fetchAll(PDO::FETCH_ASSOC);

    $attachmentsByReply = [];
    foreach ($attachments as $attachment) {
        $attachmentsByReply[$attachment['reply_id']][] = $attachment;
    }

    foreach ($ticketMessages as &$message) {
        $message["attachments"] = $attachmentsByReply[$message["id"]] ?? [];
    }
    unset($message);

    $adminsStmt = $conn->query(
        "SELECT client_id, username FROM clients
         WHERE JSON_UNQUOTE(JSON_EXTRACT(access, '$.admin_access')) = '1'
         ORDER BY username ASC"
    );
    $admins = $adminsStmt->fetchAll(PDO::FETCH_ASSOC);

    require admin_view("tickets_read");
elseif ($action == "assign"):
    adminTicketRequirePostAndCsrf();

    // Gating check for Assignment module (id 9)
    $assignmentModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 9 LIMIT 1");
    $assignmentModuleQuery->execute();
    $assignmentModule = $assignmentModuleQuery->fetch(PDO::FETCH_ASSOC);
    if (!$assignmentModule || (int)$assignmentModule["status"] !== 2) {
        adminTicketFlash(false, "Assignment module is currently disabled.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    }

    $ticketId = ticketsPositiveId(route(3));
    if ($ticketId === 0):
        adminTicketFlash(false, "Invalid ticket ID.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    $checkTicket = $conn->prepare("SELECT COUNT(*) FROM tickets WHERE ticket_id = :ticket_id");
    $checkTicket->execute(["ticket_id" => $ticketId]);
    if ((int)$checkTicket->fetchColumn() === 0):
        adminTicketFlash(false, "Ticket not found.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    $assigneeId = isset($_POST["assignee_id"]) && $_POST["assignee_id"] !== "" ? (int) $_POST["assignee_id"] : 0;
    if ($assigneeId > 0) {
        $checkAdmin = $conn->prepare("SELECT COUNT(*) FROM clients WHERE client_id = :client_id AND JSON_UNQUOTE(JSON_EXTRACT(access, '$.admin_access')) = '1'");
        $checkAdmin->execute(["client_id" => $assigneeId]);
        if ((int)$checkAdmin->fetchColumn() === 0) {
            adminTicketFlash(false, "Invalid assignee selected.");
            header("Location:" . site_url("admin/tickets/read/" . $ticketId));
            exit();
        }
    }

    $updateStmt = $conn->prepare("UPDATE tickets SET assignee_id = :assignee_id WHERE ticket_id = :ticket_id");
    $updateStmt->execute([
        "assignee_id" => $assigneeId > 0 ? $assigneeId : null,
        "ticket_id" => $ticketId
    ]);

    adminTicketFlash(true, "Assignee updated.");
    header("Location:" . site_url("admin/tickets/read/" . $ticketId));
    exit();
elseif (
    in_array(
        $action,
        ["unread", "read", "lock", "unlock", "close", "reopen"],
        true,
    )
):
    adminTicketRequirePostAndCsrf();
    $ticketId = ticketsPositiveId(route(3));
    $state = ticketsAdminActionState($action);
    if ($ticketId === 0 || $state === null):
        adminTicketFlash(false, "Invalid ticket action.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    $assignments = [];
    $params = ["ticket_id" => $ticketId];
    foreach ($state as $column => $value) {
        $assignments[] = $column . " = :" . $column;
        $params[$column] = $value;
    }
    $assignments[] = "lastupdate_time = :lastupdate_time";
    $params["lastupdate_time"] = date("Y-m-d H:i:s");

    $stmt = $conn->prepare(
        "UPDATE tickets SET " .
            implode(", ", $assignments) .
            " WHERE ticket_id = :ticket_id",
    );
    $stmt->execute($params);
    adminTicketFlash(
        $stmt->rowCount() === 1,
        $stmt->rowCount() === 1
            ? "Ticket updated."
            : "Ticket was not found or did not change.",
    );
    header("Location:" . site_url("admin/tickets"));
    exit();
elseif ($action == "multi-action"):
    adminTicketRequirePostAndCsrf();
    $bulkAction = (string) ($_POST["bulkStatus"] ?? "");
    $rawTickets = $_POST["ticket"] ?? [];
    $ids = [];
    if (is_array($rawTickets)):
        foreach (array_keys($rawTickets) as $rawId):
            $id = ticketsPositiveId($rawId);
            if ($id > 0):
                $ids[$id] = $id;
            endif;
        endforeach;
    endif;
    $ids = array_values($ids);

    if (!$ids):
        adminTicketFlash(false, "Select at least one ticket.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    if (
        $bulkAction !== "delete" &&
        ticketsAdminActionState($bulkAction) === null
    ):
        adminTicketFlash(false, "Invalid bulk action.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    if ($bulkAction === "delete"):
        $conn->beginTransaction();
        try {
            $placeholders = implode(",", array_fill(0, count($ids), "?"));

            // Clean up attachments before deleting replies and tickets
            $attachSelect = $conn->prepare(
                "SELECT file_path FROM ticket_attachments WHERE ticket_id IN (" .
                    $placeholders .
                    ")",
            );
            $attachSelect->execute($ids);
            $attachmentFiles = $attachSelect->fetchAll(PDO::FETCH_COLUMN);

            $attachDelete = $conn->prepare(
                "DELETE FROM ticket_attachments WHERE ticket_id IN (" .
                    $placeholders .
                    ")",
            );
            $attachDelete->execute($ids);

            $replyDelete = $conn->prepare(
                "DELETE FROM ticket_reply WHERE ticket_id IN (" .
                    $placeholders .
                    ")",
            );
            $replyDelete->execute($ids);
            $ticketDelete = $conn->prepare(
                "DELETE FROM tickets WHERE ticket_id IN (" .
                    $placeholders .
                    ")",
            );
            $ticketDelete->execute($ids);
            $conn->commit();
            // Delete attachment files from filesystem
            foreach ($attachmentFiles as $filePath) {
                if (is_string($filePath) && $filePath !== "") {
                    @unlink(PATH . $filePath);
                }
            }
            adminTicketFlash(true, "Selected tickets deleted.");
        } catch (Throwable $exception) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            adminTicketFlash(false, "Selected tickets could not be deleted.");
        }
    else:
        $state = ticketsAdminActionState($bulkAction);
        $setClauses = [];
        $params = [];
        foreach ($state as $column => $value) {
            $setClauses[] = $column . " = ?";
            $params[] = $value;
        }
        $placeholders = implode(",", array_fill(0, count($ids), "?"));
        $stmt = $conn->prepare(
            "UPDATE tickets SET " .
                implode(", ", $setClauses) .
                " WHERE ticket_id IN (" .
                $placeholders .
                ")",
        );
        $stmt->execute(array_merge($params, $ids));
        adminTicketFlash(true, "Bulk action applied.");
    endif;
    header("Location:" . site_url("admin/tickets"));
    exit();
elseif ($action == "new"):
    adminTicketRequirePostAndCsrf();
    $username = trim((string) ($_POST["username"] ?? ""));
    $subject = trim((string) ($_POST["subject"] ?? ""));
    $message = ticketsSanitizeSupportHtml((string) ($_POST["message"] ?? ""));

    if ($username === ""):
        adminTicketFlash(false, "Username is required.");
        echo json_encode([
            "t" => "error",
            "m" => "Username is required.",
            "s" => "error",
        ]);
        exit();
    elseif ($subject === "" || mb_strlen($subject) > 225):
        adminTicketFlash(false, "Subject is required (max 225 characters).");
        echo json_encode([
            "t" => "error",
            "m" => "Subject is required.",
            "s" => "error",
        ]);
        exit();
    elseif (ticketsSupportMessageIsEmpty($message)):
        adminTicketFlash(false, "Message must contain visible text.");
        echo json_encode([
            "t" => "error",
            "m" => "Message must contain visible text.",
            "s" => "error",
        ]);
        exit();
    endif;

    $userStmt = $conn->prepare(
        "SELECT client_id, username FROM clients WHERE username = :username",
    );
    $userStmt->execute(["username" => $username]);
    $userDetail = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$userDetail):
        adminTicketFlash(false, "User not found.");
        echo json_encode([
            "t" => "error",
            "m" => "User not found.",
            "s" => "error",
        ]);
        exit();
    endif;

    $now = date("Y-m-d H:i:s");
    $conn->beginTransaction();
    try {
        $ticketInsert = $conn->prepare(
            "INSERT INTO tickets
                (client_id, subject, support_new, client_new, status, canmessage, time, lastupdate_time)
             VALUES
                (:client_id, :subject, '2', '1', 'answered', '2', :time, :lastupdate_time)",
        );
        $ticketInsert->execute([
            "client_id" => (int) $userDetail["client_id"],
            "subject" => $subject,
            "time" => $now,
            "lastupdate_time" => $now,
        ]);
        $ticketId = (int) $conn->lastInsertId();

        $replyInsert = $conn->prepare(
            "INSERT INTO ticket_reply
                (ticket_id, client_id, support_team, support, message, time)
             VALUES
                (:ticket_id, :client_id, :support_team, '2', :message, :time)",
        );
        $replyInsert->execute([
            "ticket_id" => $ticketId,
            "client_id" => (int) $userDetail["client_id"],
            "support_team" => (string) $user["username"],
            "message" => $message,
            "time" => $now,
        ]);

        $conn->commit();
        $referrer = site_url("admin/tickets");
        echo json_encode([
            "t" => "success",
            "m" => "Ticket created.",
            "s" => "success",
            "r" => $referrer,
        ]);
        exit();
    } catch (Throwable $exception) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        Logger::error(
            "Admin ticket creation failed",
            [
                "target_user" => $username,
                "error" => $exception->getMessage(),
            ],
            "tickets",
        );
        adminTicketFlash(false, "The ticket could not be created.");
        echo json_encode([
            "t" => "error",
            "m" => "Operation failed.",
            "s" => "error",
        ]);
        exit();
    }
elseif ($action == "edit"):
    adminTicketRequirePostAndCsrf();
    $replyId = ticketsPositiveId(route(3));
    $ticketId = ticketsPositiveId($_POST["ticket_id"] ?? "");
    $description = ticketsSanitizeSupportHtml(
        (string) ($_POST["description"] ?? ""),
    );

    if ($replyId === 0 || $ticketId === 0):
        echo json_encode([
            "t" => "error",
            "m" => "Invalid IDs.",
            "s" => "error",
        ]);
        exit();
    endif;

    $replyStmt = $conn->prepare(
        "SELECT id, ticket_id, support
         FROM ticket_reply
         WHERE id = :reply_id
           AND ticket_id = :ticket_id
           AND support = '2'",
    );
    $replyStmt->execute(["reply_id" => $replyId, "ticket_id" => $ticketId]);
    $reply = $replyStmt->fetch(PDO::FETCH_ASSOC);

    if (!$reply):
        echo json_encode([
            "t" => "error",
            "m" => "Reply not found or not editable.",
            "s" => "error",
        ]);
        exit();
    endif;

    if (ticketsSupportMessageIsEmpty($description)):
        echo json_encode([
            "t" => "error",
            "m" => "Message must contain visible text.",
            "s" => "error",
        ]);
        exit();
    endif;

    $updateStmt = $conn->prepare(
        "UPDATE ticket_reply
         SET message = :message
         WHERE id = :reply_id
           AND ticket_id = :ticket_id
           AND support = '2'",
    );
    $updateStmt->execute([
        "message" => $description,
        "reply_id" => $replyId,
        "ticket_id" => $ticketId,
    ]);

    // Update ticket timestamps and flags to reflect the edit
    $ticketUpdate = $conn->prepare(
        "UPDATE tickets
         SET lastupdate_time = :now,
             status = 'answered',
             support_new = '2',
             client_new = '1'
         WHERE ticket_id = :ticket_id",
    );
    $ticketUpdate->execute([
        "now" => date("Y-m-d H:i:s"),
        "ticket_id" => $ticketId,
    ]);

    echo json_encode([
        "t" => "success",
        "m" => "Reply updated.",
        "s" => "success",
        "r" => site_url("admin/tickets/read/" . $ticketId),
    ]);
    exit();
elseif ($action == "delete"):
    adminTicketRequirePostAndCsrf();
    $replyId = ticketsPositiveId($_POST["reply_id"] ?? "");
    $ticketId = ticketsPositiveId($_POST["ticket_id"] ?? "");

    if ($replyId === 0 || $ticketId === 0):
        adminTicketFlash(false, "Invalid IDs.");
        header("Location:" . site_url("admin/tickets"));
        exit();
    endif;

    $conn->beginTransaction();
    try {
        // Clean up attachments for this reply before deleting the reply
        $attachStmt = $conn->prepare(
            "SELECT file_path FROM ticket_attachments WHERE reply_id = :reply_id",
        );
        $attachStmt->execute(["reply_id" => $replyId]);
        $attachmentFiles = $attachStmt->fetchAll(PDO::FETCH_COLUMN);

        $deleteAttach = $conn->prepare(
            "DELETE FROM ticket_attachments WHERE reply_id = :reply_id",
        );
        $deleteAttach->execute(["reply_id" => $replyId]);

        $deleteStmt = $conn->prepare(
            "DELETE FROM ticket_reply
             WHERE id = :reply_id
               AND ticket_id = :ticket_id
               AND support = '2'",
        );
        $deleteStmt->execute([
            "reply_id" => $replyId,
            "ticket_id" => $ticketId,
        ]);

        if ($deleteStmt->rowCount() === 0):
            throw new RuntimeException("Reply not found or not deletable.");
        endif;

        $remainingStmt = $conn->prepare(
            "SELECT id, support, time
             FROM ticket_reply
             WHERE ticket_id = :ticket_id
             ORDER BY id DESC
             LIMIT 1",
        );
        $remainingStmt->execute(["ticket_id" => $ticketId]);
        $latest = $remainingStmt->fetch(PDO::FETCH_ASSOC);

        if (!$latest):
            // Clean up ticket-level attachments before deleting the ticket
            $ticketAttachStmt = $conn->prepare(
                "SELECT file_path FROM ticket_attachments WHERE ticket_id = :ticket_id",
            );
            $ticketAttachStmt->execute(["ticket_id" => $ticketId]);
            $ticketAttachmentFiles = $ticketAttachStmt->fetchAll(PDO::FETCH_COLUMN);

            $deleteTicketAttach = $conn->prepare(
                "DELETE FROM ticket_attachments WHERE ticket_id = :ticket_id",
            );
            $deleteTicketAttach->execute(["ticket_id" => $ticketId]);

            $conn
                ->prepare("DELETE FROM tickets WHERE ticket_id = :ticket_id")
                ->execute(["ticket_id" => $ticketId]);

            // Merge attachment files to delete
            $attachmentFiles = array_merge($attachmentFiles, $ticketAttachmentFiles);
        else:
            $updateData = [
                "lastupdate_time" => $latest["time"],
                "ticket_id" => $ticketId,
            ];
            if ($latest["support"] === "2"):
                $updateData["status"] = "answered";
                $updateData["support_new"] = "2";
                $updateData["client_new"] = "1";
            else:
                $updateData["status"] = "pending";
                $updateData["support_new"] = "1";
                $updateData["client_new"] = "2";
            endif;

            $setClauses = [];
            foreach ($updateData as $col => $val) {
                if ($col === "ticket_id") {
                    continue;
                }
                $setClauses[] = $col . " = :" . $col;
            }

            $conn
                ->prepare(
                    "UPDATE tickets SET " .
                        implode(", ", $setClauses) .
                        " WHERE ticket_id = :ticket_id",
                )
                ->execute($updateData);
        endif;

        $conn->commit();
        // Delete attachment files from filesystem after successful DB commit
        foreach ($attachmentFiles as $filePath) {
            if (is_string($filePath) && $filePath !== "") {
                @unlink(PATH . $filePath);
            }
        }
        adminTicketFlash(true, "Reply deleted.");
        header("Location:" . site_url("admin/tickets/read/" . $ticketId));
        exit();
    } catch (Throwable $exception) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        adminTicketFlash(false, "The reply could not be deleted.");
        header("Location:" . site_url("admin/tickets/read/" . $ticketId));
        exit();
    }
endif;
