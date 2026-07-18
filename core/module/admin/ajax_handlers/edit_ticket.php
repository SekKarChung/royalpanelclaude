<?php
$replyId = ticketsPositiveId($_POST["id"] ?? "");
$csrf = htmlspecialchars(
    (string) ($_SESSION["csrf_token"] ?? ""),
    ENT_QUOTES,
    "UTF-8",
);

$stmt = $conn->prepare(
    "SELECT id, ticket_id, message
     FROM ticket_reply
     WHERE id = :reply_id
       AND support = '2'",
);
$stmt->execute(["reply_id" => $replyId]);
$reply = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$reply) {
    http_response_code(404);
    echo json_encode([
        "content" => '<div class="alert alert-danger">Reply not found.</div>',
        "title" => "Edit support message",
    ]);
    exit();
}

$message = htmlspecialchars((string) $reply["message"], ENT_QUOTES, "UTF-8");
$ticketId = (int) $reply["ticket_id"];

$return =
    '<form class="form" action="' .
    site_url("admin/tickets/edit/" . $replyId) .
    '" method="post" data-xhr="true">' .
    '<input type="hidden" name="csrf_token" value="' .
    $csrf .
    '">' .
    '<input type="hidden" name="ticket_id" value="' .
    $ticketId .
    '">' .
    '<div class="modal-body">' .
    '<div class="form-group">' .
    '<label class="control-label" for="edit-ticket-message">Message Content</label>' .
    '<textarea class="form-control" id="edit-ticket-message" rows="8" ' .
    'name="description" required>' .
    $message .
    "</textarea>" .
    "</div></div>" .
    '<div class="modal-footer">' .
    '<button type="submit" class="btn btn-primary">Update</button>' .
    '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>' .
    "</div></form>";

echo json_encode([
    "content" => $return,
    "title" => "Edit support message",
]);
