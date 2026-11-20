<?php
require_once PATH . "/core/lib/tickets_page.php";

function royalpanel_process_ticket_uploads(array $files, int $clientId, $conn, &$error, &$errorText): array {
    $uploadedFiles = [];
    $uploadDir = PATH . '/uploads/tickets/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if (empty($files['tmp_name']) || !is_array($files['tmp_name'])) {
        return [];
    }

    $fileCount = count($files['tmp_name']);
    if ($fileCount > 6) {
        $error = 1;
        $errorText = "You can attach a maximum of 6 files.";
        return [];
    }

    // Enforce 20MB per-user quota
    $totalSizeStmt = $conn->prepare("
        SELECT ta.file_path FROM ticket_attachments ta
        INNER JOIN tickets t ON t.ticket_id = ta.ticket_id
        WHERE t.client_id = :id
    ");
    $totalSizeStmt->execute(['id' => $clientId]);
    $attachments = $totalSizeStmt->fetchAll(PDO::FETCH_ASSOC);
    $existingTotalSize = 0;
    foreach ($attachments as $att) {
        $fullPath = PATH . '/' . $att['file_path'];
        if (file_exists($fullPath)) {
            $existingTotalSize += filesize($fullPath);
        }
    }

    $newUploadsSize = 0;
    foreach ($files['size'] as $sz) {
        $newUploadsSize += (int)$sz;
    }

    if (($existingTotalSize + $newUploadsSize) > 20971520) { // 20MB
        $error = 1;
        $errorText = "Storage quota exceeded. Max 20MB allowed per user.";
        return [];
    }

    foreach ($files['tmp_name'] as $key => $tmpName) {
        if ($files['error'][$key] !== UPLOAD_ERR_OK) {
            continue;
        }

        $fileName = basename($files['name'][$key]);
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif'], true)) {
            $error = 1;
            $errorText = "Invalid file type. Only JPG, PNG, GIF allowed.";
            break;
        }

        if ($files['size'][$key] > 2097152) {
            $error = 1;
            $errorText = "File size exceeds 2MB limit.";
            break;
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $tmpName);
            finfo_close($finfo);
        } else {
            $mime = $files['type'][$key];
        }
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
            $error = 1;
            $errorText = "Invalid file type (MIME). Only JPG, PNG, GIF allowed.";
            break;
        }

        $imageInfo = @getimagesize($tmpName);
        if ($imageInfo === false) {
            $error = 1;
            $errorText = "Invalid image content.";
            break;
        }

        $content = file_get_contents($tmpName);
        if (
            strpos($content, '<?php') !== false ||
            strpos($content, '<? ') !== false ||
            strpos($content, '<?=') !== false ||
            strpos($content, '<script') !== false ||
            strpos($content, 'php_value') !== false ||
            strpos($content, 'AddType') !== false
        ) {
            $error = 1;
            $errorText = "File contains disallowed tags or content.";
            break;
        }

        $newFileName = bin2hex(random_bytes(16)) . '.' . $ext;
        $targetFile = $uploadDir . $newFileName;

        if (move_uploaded_file($tmpName, $targetFile)) {
            $uploadedFiles[] = [
                'path' => 'uploads/tickets/' . $newFileName,
                'name' => $fileName
            ];
        } else {
            $error = 1;
            $errorText = "File upload failed.";
            break;
        }
    }

    if ($error) {
        foreach ($uploadedFiles as $file) {
            @unlink(PATH . '/' . $file['path']);
        }
        return [];
    }

    return $uploadedFiles;
}

$title = (string) ($languageArray["tickets.title"] ?? "Tickets");

if (
    ($_SESSION["neira_userlogin"] ?? 0) !== 1 ||
    (int) ($settings["ticket_system"] ?? 1) !== 2 ||
    (int) ($user["client_type"] ?? 0) === 1
) {
    header("Location:" . site_url("logout"));
    exit();
}

if (
    (int) ($settings["sms_verify"] ?? 0) === 2 &&
    (int) ($user["sms_verify"] ?? 0) !== 2
) {
    header("Location:" . site_url("verify/sms"));
    exit();
}

if (
    (int) ($settings["mail_verify"] ?? 0) === 2 &&
    (int) ($user["mail_verify"] ?? 0) !== 2
) {
    header("Location:" . site_url("verify/mail"));
    exit();
}

if (!route(1)) {
    // ---- LIST PAGE ----

    $subjectRows = $conn->prepare(
        "SELECT * FROM ticket_subjects WHERE is_active=1 ORDER BY sort_order ASC, subject_id ASC",
    );
    $subjectRows->execute();
    $subjectRows = $subjectRows->fetchAll(PDO::FETCH_ASSOC);

    $subjectList = [];
    $orderSubjectId = 0;
    $paymentSubjectId = 0;
    $otherSubjectId = 0;

    foreach ($subjectRows as $row) {
        $subjectId = (int) $row["subject_id"];
        $subjectName = trim((string) $row["subject"]);
        $subjectList[] = [
            "id" => $subjectId,
            "subject" => $subjectName,
        ];

        $normalized = strtolower($subjectName);
        if (in_array($normalized, ["order", "orders"], true)) {
            $orderSubjectId = $subjectId;
        } elseif (in_array($normalized, ["payment", "payments"], true)) {
            $paymentSubjectId = $subjectId;
        } elseif (in_array($normalized, ["other", "others"], true)) {
            $otherSubjectId = $subjectId;
        }
    }

    // Move "Other" / "Others" to the bottom of the list, and remove "Refill"
    $otherItem = null;
    $filteredList = [];
    foreach ($subjectList as $item) {
        $normalized = strtolower($item["subject"]);
        if (in_array($normalized, ["refill", "refills"], true)) {
            continue; // Exclude Refill option
        }
        if (in_array($normalized, ["other", "others"], true)) {
            $otherItem = $item;
        } else {
            $filteredList[] = $item;
        }
    }
    if ($otherItem !== null) {
        $filteredList[] = $otherItem;
    }
    $subjectList = $filteredList;


    $ticketStmt = $conn->prepare(
        "SELECT ticket_id, subject, time, lastupdate_time, client_new,
                support_new, status, canmessage
         FROM tickets
         WHERE client_id = :client_id
         ORDER BY lastupdate_time DESC, ticket_id DESC",
    );
    $ticketStmt->execute(["client_id" => (int) $user["client_id"]]);

    $ticketList = [];
    foreach ($ticketStmt->fetchAll(PDO::FETCH_ASSOC) as $ticket) {
        $status = (string) $ticket["status"];
        $ticket["status_key"] = $status;
        $ticket["status_label"] =
            $languageArray["tickets.status." . $status] ?? ucfirst($status);
        $ticket["subject"] = ticketsCleanSubject((string) $ticket["subject"]);
        $ticket["time"] = ticketsNormalizeDate((string) $ticket["time"]);
        $ticket["lastupdate_time"] = ticketsNormalizeDate(
            (string) $ticket["lastupdate_time"],
        );
        $ticketList[] = $ticket;
    }

    $unreadReplies = countRow([
        "table" => "tickets",
        "where" => [
            "client_id" => $user["client_id"] ?? 0,
            "support_new" => 2,
        ],
    ]);
    $ticketsUnreadCount = $unreadReplies;

    $GLOBALS["controllerData"] = ($GLOBALS["controllerData"] ?? []) + [
        "subjectList" => $subjectList,
        "orderSubjectId" => $orderSubjectId,
        "paymentSubjectId" => $paymentSubjectId,
        "otherSubjectId" => $otherSubjectId,
        "ticketList" => $ticketList,
        "ticketsUnreadCount" => $ticketsUnreadCount,
        "data" => $_SESSION["data"] ?? [],
    ];

    $templateDir = "tickets";

    // ---- CREATE TICKET POST ----
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (!ticketsCsrfIsValid($_POST, $_SESSION)) {
            http_response_code(403);
            $error = 1;
            $errorText =
                "Your session expired. Refresh the page and try again.";
        } else {
            $subjectId = ticketsPositiveId($_POST["subject"] ?? "");
            $plainMessage = ticketsNormalizePlainMessage(
                (string) ($_POST["message"] ?? ""),
            );
            $subcategory = trim((string) ($_POST["subcategory"] ?? ""));
            $rawOrderIds = trim((string) ($_POST["order_ids"] ?? ""));

            $_SESSION["data"] = [
                "subject" => (string) $subjectId,
                "message" => $plainMessage,
                "subcategory" => $subcategory,
                "order_ids" => $rawOrderIds,
            ];

            $subjectStmt = $conn->prepare(
                "SELECT subject, content, auto_reply
                 FROM ticket_subjects
                 WHERE subject_id = :subject_id
                   AND is_active = 1",
            );
            $subjectStmt->execute(["subject_id" => $subjectId]);
            $subjectRow = $subjectStmt->fetch(PDO::FETCH_ASSOC);

            $error = 0;
            $errorText = "";

            @file_put_contents(PATH . "/logs/upload_debug.log", date('[Y-m-d H:i:s]') . " TICKET-UPLOAD: new ticket upload started, client=" . ((int)($user["client_id"] ?? 0)) . " files=" . count($_FILES['attachments']['name'] ?? []) . "\n", FILE_APPEND);

            // Defer upload processing until after all validation passes
            $uploadedFiles = [];

            if (!$subjectRow) {
                $error = 1;
                $errorText =
                    $languageArray["error.tickets.new.subject"] ??
                    "Please select a subject.";
            } elseif (ticketsMessageLength($plainMessage) < 10) {
                $error = 1;
                $errorText = str_replace(
                    "{length}",
                    "10",
                    $languageArray["error.tickets.new.message.length"] ??
                        "Your message must be at least {length} characters.",
                );
            } elseif (
                open_ticket((int) $user["client_id"]) >=
                (int) ($settings["max_ticket"] ?? 5)
            ) {
                $error = 1;
                $errorText = str_replace(
                    "{limit}",
                    (string) ($settings["max_ticket"] ?? 5),
                    $languageArray["error.tickets.new.limit"] ??
                        "You have reached the maximum of {limit} open tickets.",
                );
            }

            $orderIds = [];
            $acceptedIds = [];
            $rejectedIds = [];
            $ticketSubject = "";
            $storedClientMessage = "";
            $clientMessageFormat = "plain";
            $hasOrderIdsError = false;

            if (!$error && $subjectId === $orderSubjectId) {
                if (!in_array($subcategory, TICKET_ORDER_ACTIONS, true)) {
                    $error = 1;
                    $errorText = "Invalid order request type.";
                    $hasOrderIdsError = true;
                }

                $orderIds = ticketsParseOrderIds($rawOrderIds);
                if (!$error && !$orderIds) {
                    $error = 1;
                    $errorText =
                        "Enter one or more numeric Order IDs separated by commas.";
                    $hasOrderIdsError = true;
                }

                $ordersById = [];
                if (!$error) {
                    $placeholders = [];
                    $params = ["client_id" => (int) $user["client_id"]];
                    foreach ($orderIds as $index => $orderId) {
                        $key = "order_id_" . $index;
                        $placeholders[] = ":" . $key;
                        $params[$key] = $orderId;
                    }

                    $orderStmt = $conn->prepare(
                        "SELECT order_id, order_status
                         FROM orders
                         WHERE client_id = :client_id
                           AND order_id IN (" .
                            implode(", ", $placeholders) .
                            ")",
                    );
                    $orderStmt->execute($params);
                    foreach (
                        $orderStmt->fetchAll(PDO::FETCH_ASSOC)
                        as $orderRow
                    ) {
                        $ordersById[(int) $orderRow["order_id"]] = $orderRow;
                    }

                    foreach ($orderIds as $orderId) {
                        $orderRow = $ordersById[$orderId] ?? null;
                        if (!$orderRow) {
                            $rejectedIds[$orderId] =
                                "Order not found or does not belong to your account.";
                            continue;
                        }

                        $status = strtolower(
                            (string) $orderRow["order_status"],
                        );
                        $allowed = match ($subcategory) {
                            "Request Refill" => in_array(
                                $status,
                                ["completed", "partial"],
                                true,
                            ),
                            "Request Refund (Partial or Cancellation)"
                                => !in_array(
                                $status,
                                ["canceled", "completed"],
                                true,
                            ),
                            "Speed Up" => in_array(
                                $status,
                                ["pending", "inprogress", "processing"],
                                true,
                            ),
                            default => false,
                        };

                        if ($allowed) {
                            $acceptedIds[] = $orderId;
                        } else {
                            $rejectedIds[$orderId] =
                                "The current order status does not allow this request.";
                        }
                    }

                    if (!$acceptedIds) {
                        $error = 1;
                        $rejectionList = [];
                        foreach ($rejectedIds as $rid => $reason) {
                            $rejectionList[] = "ID " . $rid . ": " . $reason;
                        }
                        $errorText =
                            "All submitted Order IDs were rejected: " .
                            implode(" | ", $rejectionList);
                        $hasOrderIdsError = true;
                    }
                }

                if (!$error) {
                    $ticketSubject = $subcategory;
                    $storedClientMessage = ticketsBuildOrderSummary(
                        $acceptedIds,
                        $plainMessage,
                    );
                    $clientMessageFormat = "plain";
                }
            } elseif (!$error) {
                $ticketSubject = trim((string) $subjectRow["subject"]);
                $storedClientMessage = $plainMessage;
                $clientMessageFormat = "plain";
            }

            // Process uploads only after all validation passes
            if (!$error && !empty($_FILES['attachments']['name'][0])) {
                $uploadedFiles = royalpanel_process_ticket_uploads(
                    $_FILES['attachments'],
                    (int)$user['client_id'],
                    $conn,
                    $error,
                    $errorText,
                );
            }

            if (!$error) {
                $now = date("Y-m-d H:i:s");
                $rawAutoReply = trim((string) ($subjectRow["content"] ?? ""));
                $decodedAutoReply = json_decode($rawAutoReply, true);
                $hasAutoReply =
                    (string) ($subjectRow["auto_reply"] ?? "0") === "1" &&
                    $rawAutoReply !== "" &&
                    $rawAutoReply !== "[]" &&
                    $rawAutoReply !== '[""]' &&
                    (!is_array($decodedAutoReply) || count($decodedAutoReply) > 0);

                $conn->beginTransaction();
                try {
                    $ticketStmt = $conn->prepare(
                        "INSERT INTO tickets
                            (client_id, subject, time, lastupdate_time, support_new,
                             client_new, status, canmessage)
                         VALUES
                            (:client_id, :subject, :time, :lastupdate_time, :support_new,
                             :client_new, :status, :canmessage)",
                    );
                    $ticketStmt->execute([
                        "client_id" => (int) $user["client_id"],
                        "subject" => $ticketSubject,
                        "time" => $now,
                        "lastupdate_time" => $now,
                        "support_new" => $hasAutoReply ? "2" : "1",
                        "client_new" => "2",
                        "status" => $hasAutoReply ? "answered" : "pending",
                        "canmessage" => "2",
                    ]);
                    $ticketId = (int) $conn->lastInsertId();

                    $replyStmt = $conn->prepare(
                        "INSERT INTO ticket_reply
                            (ticket_id, client_id, support_team, time, support, message)
                         VALUES
                            (:ticket_id, :client_id, :support_team, :time, :support, :message)",
                    );
                    $replyStmt->execute([
                        "ticket_id" => $ticketId,
                        "client_id" => (int) $user["client_id"],
                        "support_team" => "",
                        "time" => $now,
                        "support" => "1",
                        "message" => $storedClientMessage,
                    ]);
                    $initialReplyId = (int)$conn->lastInsertId();

                    // Handle attachments for new ticket
                    if (!empty($uploadedFiles)) {
                        $attachStmt = $conn->prepare("
                            INSERT INTO ticket_attachments (ticket_id, reply_id, file_path, file_name)
                            VALUES (:tid, :rid, :path, :name)
                        ");
                        foreach ($uploadedFiles as $file) {
                            $attachStmt->execute([
                                "tid" => $ticketId,
                                "rid" => $initialReplyId,
                                "path" => $file['path'],
                                "name" => $file['name']
                            ]);
                        }
                    }

                    // Child panels: Order tickets about orders placed through the
                    // main panel are handled by the main panel's support.
                    if (
                        royalpanelIsChildPanel() &&
                        $subjectId === $orderSubjectId &&
                        $acceptedIds
                    ) {
                        require_once PATH . "/core/lib/child_panel_tickets.php";
                        $parentProvider = null;
                        try {
                            $parentProvider = childPanelTicketParentProvider(
                                $conn,
                                royalpanelTenantParentUrl(),
                            );
                        } catch (RuntimeException $parentError) {
                            Logger::error(
                                "Ticket forwarding is not configured",
                                ["error" => $parentError->getMessage()],
                                "tickets",
                            );
                        }
                        if ($parentProvider !== null) {
                            childPanelTicketQueue(
                                $conn,
                                $ticketId,
                                $initialReplyId,
                                $ticketSubject,
                                $acceptedIds,
                                (int) $parentProvider["id"],
                            );
                        }
                    }

                    if ($hasAutoReply) {
                        $rawAutoReply = (string) $subjectRow["content"];
                        $decoded = json_decode($rawAutoReply, true);
                        $autoReply =
                            is_array($decoded) && $decoded
                                ? (string) $decoded[array_rand($decoded)]
                                : $rawAutoReply;
                        $autoReply = strtr($autoReply, [
                            "{username}" => (string) $user["username"],
                            "{ticket_id}" => (string) $ticketId,
                            "{subject}" => $ticketSubject,
                            "{date}" => date("Y-m-d H:i"),
                        ]);
                        $autoReply = ticketsSanitizeSupportHtml($autoReply);
                        if (ticketsSupportMessageIsEmpty($autoReply)) {
                            throw new RuntimeException(
                                "Auto-reply content is empty.",
                            );
                        }

                        $replyStmt->execute([
                            "ticket_id" => $ticketId,
                            "client_id" => (int) $user["client_id"],
                            "support_team" => "Automatic Support",
                            "time" => $now,
                            "support" => "2",
                            "message" => $autoReply,
                        ]);
                    }

                    $reportStmt = $conn->prepare(
                        "INSERT INTO client_report
                            (client_id, action, report_ip, report_date)
                         VALUES
                            (:client_id, :action, :ip, :report_date)",
                    );
                    $reportStmt->execute([
                        "client_id" => (int) $user["client_id"],
                        "action" => "New support request created #" . $ticketId,
                        "ip" => GetIP(),
                        "report_date" => $now,
                    ]);

                    $conn->commit();
                } catch (Throwable $exception) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    if (!empty($uploadedFiles)) {
                        foreach ($uploadedFiles as $f) {
                            @unlink(PATH . '/' . $f['path']);
                        }
                        $uploadedFiles = [];
                    }
                    Logger::error(
                        "Ticket creation failed",
                        [
                            "client_id" => (int) $user["client_id"],
                            "error" => $exception->getMessage(),
                        ],
                        "tickets",
                    );
                    $error = 1;
                    $errorText =
                        $languageArray["error.tickets.new.fail"] ??
                        "The ticket could not be created.";
                }

                if ($error === 1 && !empty($uploadedFiles)) {
                    foreach ($uploadedFiles as $f) {
                        @unlink(PATH . '/' . $f['path']);
                    }
                    $uploadedFiles = [];
                }

                if (!$error) {
                    unset($_SESSION["data"]);
                    $_SESSION["success"] = 1;
                    $_SESSION["successText"] = "Ticket created successfully.";
                    header("Location:" . site_url("tickets"));
                    exit();
                }
            }
        }
    }

    // Pass error/success data to template
    if (!empty($_SESSION["data"])) {
        $GLOBALS["controllerData"]["data"] = $_SESSION["data"];
    }
    if (isset($error)) {
        $GLOBALS["controllerData"]["error"] = $error;
        if (isset($errorText)) {
            $GLOBALS["controllerData"]["errorText"] = $errorText;
        }
    }
    if (isset($_SESSION["success"])) {
        $GLOBALS["controllerData"]["success"] = $_SESSION["success"];
        $GLOBALS["controllerData"]["successText"] =
            $_SESSION["successText"] ?? "";
        unset($_SESSION["success"]);
        unset($_SESSION["successText"]);
    }
} elseif (ticketsPositiveId(route(1)) > 0) {
    // ---- DETAIL PAGE ----
    $templateDir = "viewticket";
    $ticketId = ticketsPositiveId(route(1));

    $ticketStmt = $conn->prepare(
        "SELECT ticket_id, client_id, subject, time, lastupdate_time,
                client_new, support_new, status, canmessage
         FROM tickets
         WHERE ticket_id = :ticket_id
           AND client_id = :client_id",
    );
    $ticketStmt->execute([
        "ticket_id" => $ticketId,
        "client_id" => (int) $user["client_id"],
    ]);
    $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        http_response_code(404);
        $templateDir = "404";
        return;
    }

    if ((string) $ticket["support_new"] === "2") {
        $readStmt = $conn->prepare(
            "UPDATE tickets
             SET support_new = '1'
             WHERE ticket_id = :ticket_id
               AND client_id = :client_id",
        );
        $readStmt->execute([
            "ticket_id" => $ticketId,
            "client_id" => (int) $user["client_id"],
        ]);
        $ticket["support_new"] = "1";
    }

    $replyStmt = $conn->prepare(
        "SELECT id, ticket_id, client_id, support_team, time, support, message
         FROM ticket_reply
         WHERE ticket_id = :ticket_id
         ORDER BY id ASC",
    );
    $replyStmt->execute(["ticket_id" => $ticketId]);
    $messageList = $replyStmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch attachments for this ticket
    $attachStmt = $conn->prepare("SELECT id, reply_id, file_path, file_name FROM ticket_attachments WHERE ticket_id = :ticket_id");
    $attachStmt->execute(["ticket_id" => $ticketId]);
    $attachments = $attachStmt->fetchAll(PDO::FETCH_ASSOC);

    $attachmentsByReply = [];
    foreach ($attachments as $attachment) {
        $attachmentsByReply[$attachment['reply_id']][] = $attachment;
    }

    $ticket["subject"] = ticketsCleanSubject((string) $ticket["subject"]);
    $ticket["time"] = ticketsNormalizeDate((string) $ticket["time"]);
    $ticket["lastupdate_time"] = ticketsNormalizeDate(
        (string) $ticket["lastupdate_time"],
    );
    foreach ($messageList as &$reply) {
        $reply["time"] = ticketsNormalizeDate((string) $reply["time"]);
        if ((string) ($reply["support"] ?? "") === "1") {
            $reply["rendered_message"] = ticketsRenderClientMessage(
                (string) $reply["message"],
            );
        }
        $reply["attachments"] = $attachmentsByReply[$reply["id"]] ?? [];
    }
    unset($reply);

    $GLOBALS["controllerData"] = array_merge($GLOBALS["controllerData"] ?? [], [
        "ticket" => $ticket,
        "messageList" => $messageList,
    ]);

    // ---- CLIENT REPLY POST ----
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $plainMessage = ticketsNormalizePlainMessage(
            (string) ($_POST["message"] ?? ""),
        );
        $_SESSION["data"]["message"] = $plainMessage;

        $error = 0;
        $errorText = "";

        // Defer upload processing until after all state validation passes
        $uploadedFiles = [];

        if (!ticketsCsrfIsValid($_POST, $_SESSION)) {
            http_response_code(403);
            $error = 1;
            $errorText =
                "Your session expired. Refresh the page and try again.";
        } elseif (ticketsMessageLength($plainMessage) < 5) {
            $error = 1;
            $errorText = str_replace(
                "{length}",
                "5",
                $languageArray["error.tickets.read.message.length"] ??
                    "Your message must be at least {length} characters.",
            );
        } elseif ((string) $ticket["status"] === "closed") {
            $error = 1;
            $errorText = "This ticket is closed. Reopen it through support.";
        } elseif ((string) $ticket["canmessage"] !== "2") {
            $error = 1;
            $errorText =
                $languageArray["error.tickets.read.message.cant"] ??
                "Replies are disabled for this ticket.";
        }

        // Process uploads only after all state validation passes
        if (!$error && !empty($_FILES['attachments']['name'][0])) {
            $uploadedFiles = royalpanel_process_ticket_uploads(
                $_FILES['attachments'],
                (int)$user['client_id'],
                $conn,
                $error,
                $errorText,
            );
        }

        if ($error) {
            // Validation or upload failed, skip further processing
        } else {
            $now = date("Y-m-d H:i:s");
            $conn->beginTransaction();
            try {
                $updateStmt = $conn->prepare(
                    "UPDATE tickets
                     SET lastupdate_time = :time,
                         status = 'pending',
                         client_new = '2',
                         support_new = '1'
                     WHERE ticket_id = :ticket_id
                       AND client_id = :client_id
                       AND status <> 'closed'
                       AND canmessage = '2'",
                );
                $updateStmt->execute([
                    "time" => $now,
                    "ticket_id" => $ticketId,
                    "client_id" => (int) $user["client_id"],
                ]);
                if ($updateStmt->rowCount() !== 1) {
                    throw new RuntimeException("Ticket state changed.");
                }

                $insertStmt = $conn->prepare(
                    "INSERT INTO ticket_reply
                        (ticket_id, client_id, support_team, time, support, message)
                     VALUES
                        (:ticket_id, :client_id, '', :time, '1', :message)",
                );
                $insertStmt->execute([
                    "ticket_id" => $ticketId,
                    "client_id" => (int) $user["client_id"],
                    "time" => $now,
                    "message" => $plainMessage,
                ]);
                $replyId = (int)$conn->lastInsertId();

                // Handle attachments for ticket reply
                if (!empty($uploadedFiles)) {
                    $attachStmt = $conn->prepare("
                        INSERT INTO ticket_attachments (ticket_id, reply_id, file_path, file_name)
                        VALUES (:tid, :rid, :path, :name)
                    ");
                    foreach ($uploadedFiles as $file) {
                        $attachStmt->execute([
                            "tid" => $ticketId,
                            "rid" => $replyId,
                            "path" => $file['path'],
                            "name" => $file['name']
                        ]);
                    }
                }

                $conn->commit();
                unset($_SESSION["data"]);
                $_SESSION["success"] = 1;
                $_SESSION["successText"] = "Reply sent.";
                header("Location:" . site_url("tickets/" . $ticketId));
                exit();
            } catch (Throwable $exception) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                if (!empty($uploadedFiles)) {
                    foreach ($uploadedFiles as $f) {
                        @unlink(PATH . '/' . $f['path']);
                    }
                    $uploadedFiles = [];
                }
                Logger::error(
                    "Ticket reply failed",
                    [
                        "ticket_id" => $ticketId,
                        "client_id" => (int) $user["client_id"],
                        "error" => $exception->getMessage(),
                    ],
                    "tickets",
                );
                $error = 1;
                $errorText =
                    $languageArray["error.tickets.read.fail"] ??
                    "The reply could not be sent.";
            }
            if ($error === 1 && !empty($uploadedFiles)) {
                foreach ($uploadedFiles as $f) {
                    @unlink(PATH . '/' . $f['path']);
                }
                $uploadedFiles = [];
            }
        }
    }

    if (!empty($_SESSION["data"])) {
        $GLOBALS["controllerData"]["data"] = $_SESSION["data"];
    }
    if (isset($error)) {
        $GLOBALS["controllerData"]["error"] = $error;
        if (isset($errorText)) {
            $GLOBALS["controllerData"]["errorText"] = $errorText;
        }
    }
} elseif (route(1) === 'download') {
    // ---- DOWNLOAD ATTACHMENT ----
    $attachmentId = (int) route(2);

    $attachStmt = $conn->prepare("
        SELECT file_path, file_name, ticket_id
        FROM ticket_attachments
        WHERE id = :id
    ");
    $attachStmt->execute(['id' => $attachmentId]);
    $attachment = $attachStmt->fetch(PDO::FETCH_ASSOC);

    if (!$attachment) {
        http_response_code(404);
        exit("Attachment not found.");
    }

    $ticketStmt = $conn->prepare("
        SELECT client_id
        FROM tickets
        WHERE ticket_id = :id
    ");
    $ticketStmt->execute(['id' => $attachment['ticket_id']]);
    $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        http_response_code(404);
        exit("Associated ticket not found.");
    }

    $isOwner = ((int)$ticket['client_id'] === (int)$user['client_id']);
    $isAdmin = (isset($_SESSION['neira_adminlogin']) && (int)$_SESSION['neira_adminlogin'] === 1);

    if (!$isOwner && !$isAdmin) {
        http_response_code(403);
        exit("Access denied.");
    }

    $filePath = PATH . '/' . $attachment['file_path'];
    if (!file_exists($filePath)) {
        http_response_code(404);
        exit("File does not exist on server.");
    }

    $mime = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $filePath);
        finfo_close($finfo);
    }

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . addcslashes(basename($attachment['file_name']), '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode(basename($attachment['file_name'])) . '\'');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($filePath));

    if (ob_get_length()) {
        ob_end_clean();
    }

    readfile($filePath);
    exit();
} else {
    http_response_code(404);
    $templateDir = "404";
    return;
}
