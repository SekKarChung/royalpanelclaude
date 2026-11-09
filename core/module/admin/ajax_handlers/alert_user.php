<?php
$emailCount = (int)$conn->query(
    "SELECT COUNT(DISTINCT email) FROM clients WHERE email IS NOT NULL AND email <> ''"
)->fetchColumn();
$smsCount = (int)$conn->query(
    "SELECT COUNT(DISTINCT telephone) FROM clients WHERE telephone IS NOT NULL AND telephone <> ''"
)->fetchColumn();

$broadcastWait = max(0, 60 - (time() - (int)($_SESSION["client_broadcast"]["at"] ?? 0)));

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$return = '<form class="form" action="' . site_url("admin/clients/alert") . '" method="post" data-xhr="true">'
    . '<input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">'
    . '<div class="modal-body">'
    . '<div class="service-mode__block"><div class="form-group">'
    . '<label>Member to Notify</label>'
    . '<select class="form-control" id="user_type" name="user_type">'
    . '<option value="all">Every member (bulk)</option>'
    . '<option value="secret">One member only</option>'
    . '</select>'
    . '</div></div>'
    . '<div class="form-group" id="usernameRow" style="display:none">'
    . '<label>Username</label>'
    . '<input type="text" name="username" class="form-control" value="" autocomplete="off">'
    . '</div>'
    . '<div class="service-mode__block"><div class="form-group">'
    . '<label>Notification Type</label>'
    . '<select class="form-control" id="alert_type" name="alert_type">'
    . '<option value="email">E-mail</option>'
    . '<option value="sms">SMS</option>'
    . '</select>'
    . '</div></div>'
    . '<div id="emailSection">'
    . '<div class="form-group">'
    . '<label>Email Header</label>'
    . '<input type="text" name="subject" class="form-control" value="" autocomplete="off">'
    . '</div>'
    . '</div>'
    . '<div class="form-group" id="message_block">'
    . '<label>Notification Message</label>'
    . '<textarea name="message" class="form-control" rows="5"></textarea>'
    . '</div>'
    . '<div class="form-group" id="bulkGuard">'
    . '<div class="alert alert-warning" style="margin:0">'
    . '<div>Reachable right now: <strong>' . $emailCount . '</strong> e-mail address(es), <strong>' . $smsCount . '</strong> phone number(s).</div>'
    . '<label style="display:block;margin-top:10px;font-weight:600">'
    . '<input type="checkbox" name="confirm_broadcast" value="1" class="bulk-confirm"> '
    . 'I understand this sends to every member at once and cannot be recalled.'
    . '</label>'
    . ($broadcastWait > 0
        ? '<div style="margin-top:8px">Another bulk send just went out; the next one unlocks in ' . $broadcastWait . 's.</div>'
        : '')
    . '</div>'
    . '</div>'
    . '</div>'
    . '<script type="text/javascript">'
    . 'function syncUsernameRow(){'
    . "  var bulk = $('#user_type').val() === 'all';"
    . "  $('#usernameRow').toggle(!bulk);"
    . "  $('#bulkGuard').toggle(bulk);"
    . '}'
    . 'function syncEmailSection(){'
    . "  var t = $('#alert_type').val();"
    . "  $('#emailSection').toggle(t === 'email');"
    . '}'
    . "$(document).on('change', '#user_type', syncUsernameRow);"
    . "$(document).on('change', '#alert_type', syncEmailSection);"
    . '$(function(){ syncUsernameRow(); syncEmailSection(); });'
    . '</script>'
    . '<div class="modal-footer">'
    . '<button type="submit" class="btn btn-primary" id="notifySubmit">Notify users</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>'
    . '</div>'
    . '</form>';

echo json_encode(["content" => $return, "title" => "Notification to users"]);
