<?php include "header.php"; ?>
<?php
$assignmentModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 9 LIMIT 1");
$assignmentModuleQuery->execute();
$assignmentModule = $assignmentModuleQuery->fetch(PDO::FETCH_ASSOC);
$assignmentEnabled = ($assignmentModule && (int)$assignmentModule["status"] === 2);
?>
<link rel="stylesheet" href="/assets/css/admin/tickets.css">

<div class="container container-md">
    <div class="row">
        <div class="col-md-12">
            <ul class="nav nav-tabs">
                <a href="<?= htmlspecialchars(
                    site_url("admin/tickets"),
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>" class="details_backButton btn btn-link"><span>&lsaquo;</span> Back</a>
            </ul>

        </div>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="ticket-header__title border-radius-top">
                <div class="row">
                    <div class="col-md-12">
                        <div class="ticket-header-title">
                            <?php echo htmlspecialchars(
                                (string) $ticket["subject"],
                                ENT_QUOTES,
                                "UTF-8",
                            ); ?>
                            <span class="service-block__provider-value">
                                <?php if (
                                    (string) $ticket["support_new"] === "2"
                                ): ?>
                                    <i class="fa fa-eye-slash"></i> Not Seen Yet
                                <?php elseif (
                                    (string) $ticket["support_new"] === "1"
                                ): ?>
                                    <i class="fa fa-eye"></i> Seen
                                <?php endif; ?>
                            </span>
                            <?php if (
                                (string) $ticket["canmessage"] === "1"
                            ): ?>
                                <span class="badge"><i class="fa fa-lock"></i> Support request locked, User can't reply.</span>
                            <?php endif; ?>
                            <div class="ticket-header-id">ID: <?= htmlspecialchars(
                                (string) $ticket["ticket_id"],
                                ENT_QUOTES,
                                "UTF-8",
                            ) ?></div>
                        </div>
                        <div style="margin-top: 10px;">
                            <?php if ($assignmentEnabled): ?>
                            <form method="post" action="<?= htmlspecialchars(
                                site_url("admin/tickets/assign/" . (int)$ticket["ticket_id"]),
                                ENT_QUOTES,
                                "UTF-8",
                            ) ?>" class="form-inline" style="display: inline-block;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label for="assignee_id" style="margin-right: 5px; font-weight: normal; font-size: 13px; color: #555;">Assignee:</label>
                                    <select name="assignee_id" id="assignee_id" class="form-control input-sm" onchange="this.form.submit()" style="display: inline-block; width: auto; height: 30px; font-size: 13px; padding: 4px 10px;">
                                        <option value="">Unassigned</option>
                                        <?php foreach ($admins as $admin): ?>
                                            <option value="<?= (int)$admin["client_id"] ?>" <?= (int)$admin["client_id"] === (int)$ticket["assignee_id"] ? "selected" : "" ?>>
                                                <?= htmlspecialchars((string)$admin["username"], ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="ticket-header__textarea">
                        <div class="row">
                            <div class="col-md-12">
                                <?php if (
                                    (string) $ticket["status"] !== "closed"
                                ): ?>
                                <form action="<?php echo site_url(
                                    "admin/tickets/read/" .
                                        (int) $ticket["ticket_id"],
                                ); ?>" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                        $_SESSION["csrf_token"] ?? "",
                                        ENT_QUOTES,
                                        "UTF-8",
                                    ) ?>">
                                    <div class="col-md-12">
                                        <div class="ticket-message-submit">
                                            <textarea name="message" id="ticketMessage" cols="30" rows="5" class="form-control ticket-edit__textarea" placeholder="Type your response here..." required></textarea>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <button class="btn btn-primary" type="submit">Submit Answer</button>
                                        <div class="btn-group">
                                            <?php if (
                                                (string) $ticket["status"] !==
                                                "closed"
                                            ): ?>
                                                <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                                    site_url(
                                                        "admin/tickets/close/" .
                                                            (int) $ticket[
                                                                "ticket_id"
                                                            ],
                                                    ),
                                                    ENT_QUOTES,
                                                    "UTF-8",
                                                ) ?>" style="display:inline">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                                        $_SESSION[
                                                            "csrf_token"
                                                        ] ?? "",
                                                        ENT_QUOTES,
                                                        "UTF-8",
                                                    ) ?>">
                                                    <button type="submit" class="btn btn-default">Close Request</button>
                                                </form>
                                            <?php else: ?>
                                                <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                                    site_url(
                                                        "admin/tickets/reopen/" .
                                                            (int) $ticket[
                                                                "ticket_id"
                                                            ],
                                                    ),
                                                    ENT_QUOTES,
                                                    "UTF-8",
                                                ) ?>" style="display:inline">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                                        $_SESSION[
                                                            "csrf_token"
                                                        ] ?? "",
                                                        ENT_QUOTES,
                                                        "UTF-8",
                                                    ) ?>">
                                                    <button type="submit" class="btn btn-warning">Reopen Request</button>
                                                </form>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                <span class="caret"></span>
                                                <span class="sr-only">Toggle Dropdown</span>
                                            </button>
                                            <ul class="dropdown-menu">
                                                <?php if (
                                                    (string) $ticket[
                                                        "canmessage"
                                                    ] === "2"
                                                ): ?>
                                                    <li>
                                                        <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                                            site_url(
                                                                "admin/tickets/lock/" .
                                                                    (int) $ticket[
                                                                        "ticket_id"
                                                                    ],
                                                            ),
                                                            ENT_QUOTES,
                                                            "UTF-8",
                                                        ) ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                                                $_SESSION[
                                                                    "csrf_token"
                                                                ] ?? "",
                                                                ENT_QUOTES,
                                                                "UTF-8",
                                                            ) ?>">
                                                            <button type="submit" class="ticket-action-button">Lock And Close Request</button>
                                                        </form>
                                                    </li>
                                                <?php else: ?>
                                                    <li>
                                                        <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                                            site_url(
                                                                "admin/tickets/unlock/" .
                                                                    (int) $ticket[
                                                                        "ticket_id"
                                                                    ],
                                                            ),
                                                            ENT_QUOTES,
                                                            "UTF-8",
                                                        ) ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                                                $_SESSION[
                                                                    "csrf_token"
                                                                ] ?? "",
                                                                ENT_QUOTES,
                                                                "UTF-8",
                                                            ) ?>">
                                                            <button type="submit" class="ticket-action-button">Unlock Ticket</button>
                                                        </form>
                                                    </li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </div>
                                </form>
                                <?php endif; ?>
                                <div class="col-sm-6 ticket-header__unread">
                                    <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                        site_url(
                                            "admin/tickets/unread/" .
                                                (int) $ticket["ticket_id"],
                                        ),
                                        ENT_QUOTES,
                                        "UTF-8",
                                    ) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                            $_SESSION["csrf_token"] ?? "",
                                            ENT_QUOTES,
                                            "UTF-8",
                                        ) ?>">
                                        <button type="submit" class="btn btn-link ticket-btn__unread">Mark as Unread</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="ticket-body">
                        <div class="ticket-message__container">
                            <?php foreach ($ticketMessages as $message): ?>
                                <?php if (
                                    (string) $message["support"] === "2"
                                ): ?>
                                    <!-- Support Team Message -->
                                    <div class="ticket-message__block ticket-message__support">
                                        <div class="ticket-message">
                                            <div class="ticket-message__title">
                                                <div class="row">
                                                    <div class="col-sm-6">
                                                        <strong>
                                                            <?php
                                                            $teamName = isset(
                                                                $message[
                                                                    "support_team"
                                                                ],
                                                            )
                                                                ? htmlspecialchars(
                                                                    (string) $message[
                                                                        "support_team"
                                                                    ],
                                                                    ENT_QUOTES,
                                                                    "UTF-8",
                                                                )
                                                                : "Support Team";
                                                            echo $teamName;
                                                            ?>
                                                        </strong>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <div class="ticket-message__title-date">
                                                            <?= htmlspecialchars(
                                                                (string) $message[
                                                                    "time"
                                                                ],
                                                                ENT_QUOTES,
                                                                "UTF-8",
                                                            ) ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="ticket-message__text ticket-message__rich">
                                                <?= ticketsSanitizeSupportHtml((string) $message["message"]) ?>
                                                <?php if (!empty($message["attachments"])): ?>
                                                    <div class="message-attachments" style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap;">
                                                        <?php foreach ($message["attachments"] as $attachment): ?>
                                                            <div class="attachment-item" style="border: 1px solid #ccc; padding: 5px 10px; border-radius: 4px; background: #eee; display: inline-flex; align-items: center; gap: 5px;">
                                                                <i class="fa fa-file-image-o text-primary"></i>
                                                                <a href="<?= site_url("tickets/download/" . (int)$attachment["id"]) ?>" target="_blank" style="font-size: 0.9em; text-decoration: none; color: #333; font-weight: bold;"><?= htmlspecialchars($attachment["file_name"]) ?></a>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="ticket-actions" style="margin-top: 10px; padding-top: 10px; border-top: 1px solid #ddd;">
                                            <a href="#" data-toggle="modal" data-target="#modalDiv" data-action="edit_ticket" data-id="<?= htmlspecialchars(
                                                (string) $message["id"],
                                                ENT_QUOTES,
                                                "UTF-8",
                                            ) ?>">
                                                <i class="fa fa-edit"></i> Edit
                                            </a>
                                            &bull;
                                            <a href="#" data-delete-ticket-reply data-reply-id="<?= (int) $message[
                                                "id"
                                            ] ?>" data-toggle="modal" data-target="#confirmDeleteTicket">
                                                <i class="fa fa-trash"></i> Delete
                                            </a>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <!-- Client Message -->
                                    <div class="ticket-message__block ticket-message__client">
                                        <div class="ticket-message">
                                            <div class="ticket-message__title">
                                                <div class="row">
                                                    <div class="col-sm-6">
                                                        <strong><?= htmlspecialchars(
                                                            (string) ($message[
                                                                "username"
                                                            ] ?? $ticket["username"] ?? "Client"),
                                                            ENT_QUOTES,
                                                            "UTF-8",
                                                        ) ?></strong>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <div class="ticket-message__title-date">
                                                            <?= htmlspecialchars(
                                                                (string) $message[
                                                                    "time"
                                                                ],
                                                                ENT_QUOTES,
                                                                "UTF-8",
                                                            ) ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="ticket-message__text ticket-message__plain">
                                                <?= ticketsRenderClientMessage(
                                                    (string) $message["message"],
                                                ) ?>
                                                <?php if (!empty($message["attachments"])): ?>
                                                    <div class="message-attachments" style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap;">
                                                        <?php foreach ($message["attachments"] as $attachment): ?>
                                                            <div class="attachment-item" style="border: 1px solid #ccc; padding: 5px 10px; border-radius: 4px; background: #eee; display: inline-flex; align-items: center; gap: 5px;">
                                                                <i class="fa fa-file-image-o text-primary"></i>
                                                                <a href="<?= site_url("tickets/download/" . (int)$attachment["id"]) ?>" target="_blank" style="font-size: 0.9em; text-decoration: none; color: #333; font-weight: bold;"><?= htmlspecialchars($attachment["file_name"]) ?></a>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Improved Delete Confirmation Modal -->
<div class="modal modal-center fade" id="confirmDeleteTicket" tabindex="-1" role="dialog" aria-labelledby="confirmDeleteLabel" data-backdrop="static">
    <div class="modal-dialog modal-dialog-center" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="confirmDeleteLabel">Delete Ticket Reply</h4>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete this ticket reply? This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <form
                  method="post"
                  action="<?= htmlspecialchars(
                      site_url("admin/tickets/delete"),
                      ENT_QUOTES,
                      "UTF-8",
                  ) ?>"
                  id="deleteTicketReplyForm"
                >
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                      $_SESSION["csrf_token"] ?? "",
                      ENT_QUOTES,
                      "UTF-8",
                  ) ?>">
                  <input type="hidden" name="reply_id" id="deleteReplyId" value="">
                  <input type="hidden" name="ticket_id" value="<?= (int) $ticket[
                      "ticket_id"
                  ] ?>">
                  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                  <button type="submit" class="btn btn-danger">Delete Reply</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
$(document).on("click", "[data-delete-ticket-reply]", function () {
  $("#deleteReplyId").val(String($(this).data("reply-id") || ""));
});
// Safety: clear reply_id when modal is hidden (dismiss without confirming)
$("#confirmDeleteTicket").on("hidden.bs.modal", function () {
  $("#deleteReplyId").val("");
});

// Copy Order IDs to clipboard
$(document).on("click", ".ticket-copy-ids-btn", function () {
  var btn = $(this);
  var ids = btn.attr("data-copy-ids") || "";
  if (!ids) return;
  var done = function () {
    btn.find("span").text("Copied!");
    btn.find("i").removeClass("fa-copy").addClass("fa-check");
    setTimeout(function () {
      btn.find("span").text("Copy");
      btn.find("i").removeClass("fa-check").addClass("fa-copy");
    }, 2000);
  };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(ids).then(done).catch(function () {
      fallbackCopy(ids, done);
    });
  } else {
    fallbackCopy(ids, done);
  }
});
function fallbackCopy(text, cb) {
  var ta = document.createElement("textarea");
  ta.value = text;
  ta.style.cssText = "position:fixed;left:-9999px";
  document.body.appendChild(ta);
  ta.select();
  try { document.execCommand("copy"); if (cb) cb(); } catch (e) {}
  document.body.removeChild(ta);
}
</script>
<?php include "footer.php"; ?>
