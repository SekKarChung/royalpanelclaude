<?php
$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$columns = [
    "client_id" => "ID",
    "email" => "Email",
    "name" => "Full name",
    "username" => "Username",
    "telephone" => "Phone Number",
    "balance" => "Balance",
    "spent" => "Spending",
    "register_date" => "Date of registration",
    "login_date" => "Last login date",
];

$return = '<form class="form" action="' . $h(site_url("admin/clients/export")) . '" method="post">'
    . '<input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">'
    . '<div class="modal-body">'
    . '<div class="service-mode__block">'
    . '<div class="form-group">'
    . '<label>Account Status</label>'
    . '<select class="form-control" name="client_status">'
    . '<option value="all">All members</option>'
    . '<option value="0">Suspended</option>'
    . '<option value="1">Active</option>'
    . '</select>'
    . '</div>'
    . '</div>'
    . '<div class="service-mode__block">'
    . '<div class="form-group">'
    . '<label>Email Status</label>'
    . '<select class="form-control" name="email_status">'
    . '<option value="all">All members</option>'
    . '<option value="1">Unverified</option>'
    . '<option value="2">Verified</option>'
    . '</select>'
    . '</div>'
    . '</div>'
    . '<div class="service-mode__block">'
    . '<div class="form-group">'
    . '<label>Format</label>'
    . '<select class="form-control" name="format">'
    . '<option value="json">JSON</option>'
    . '<option value="csv">CSV</option>'
    . '</select>'
    . '</div>'
    . '</div>'
    . '<div class="service-mode__block">'
    . '<div class="form-group">'
    . '<label>Member information</label>'
    . '<div class="form-group">';

foreach ($columns as $key => $label) {
    $return .= '<label class="checkbox-inline">'
        . '<input type="checkbox" class="access" name="exportcolumn[' . $h($key) . ']" checked value="1"> ' . $h($label)
        . '</label>';
}

$return .= '</div>'
    . '</div>'
    . '</div>'
    . '</div>'
    . '<div class="modal-footer">'
    . '<button type="submit" class="btn btn-primary">Backup users</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>'
    . '</div>'
    . '</form>';

echo json_encode(["content" => $return, "title" => "Backup users"]);
