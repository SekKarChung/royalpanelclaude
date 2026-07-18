<?php
$csrf = htmlspecialchars(
    (string) ($_SESSION["csrf_token"] ?? ""),
    ENT_QUOTES,
    "UTF-8",
);

$return =
    '<form class="form" action="' .
    site_url("admin/tickets/new") .
    '" method="post" data-xhr="true">' .
    '<input type="hidden" name="csrf_token" value="' .
    $csrf .
    '">' .
    '<div class="modal-body">' .
    '<div class="form-group">' .
    '<label class="form-group__service-name">Username</label>' .
    '<input type="text" class="form-control" name="username" required>' .
    "</div>" .
    '<div class="form-group">' .
    '<label class="form-group__service-name">Subject</label>' .
    '<input type="text" class="form-control" name="subject" maxlength="225" required>' .
    "</div>" .
    '<div class="form-group">' .
    '<label class="form-group__service-name">Message</label>' .
    '<textarea class="form-control" id="new-ticket-message" name="message" rows="4" required></textarea>' .
    "</div>" .
    "</div>" .
    '<div class="modal-footer">' .
    '<button type="submit" class="btn btn-primary">Create new request</button>' .
    '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>' .
    "</div>" .
    "</form>" .
    "<script>" .
    '$(function () {' .
    '  $("#new-ticket-message").summernote({' .
    "    height: 200," .
    "    tooltip: false," .
    "    toolbar: [" .
    '      ["style", ["style"]],' .
    '      ["font", ["bold", "italic", "underline", "strikethrough", "clear"]],' .
    '      ["para", ["ul", "ol", "paragraph", "blockquote"]],' .
    '      ["insert", ["hr", "link"]],' .
    '      ["view", ["fullscreen"]],' .
    "    ]," .
    "  });" .
    "});" .
    "</script>";

echo json_encode(["content" => $return, "title" => "New support request"]);
