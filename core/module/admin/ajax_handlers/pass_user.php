<?php
$id = (int) ($_POST["id"] ?? 0);
$stmt = $conn->prepare("SELECT client_id, username FROM clients WHERE client_id=:id LIMIT 1");
$stmt->execute(["id" => $id]);
$target = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$target) {
    echo json_encode([
        "content" => '<div class="alert alert-danger">User not found.</div>',
        "title" => "Edit Password",
    ]);
    exit;
}

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$return = '<form class="form" action="' . $h(site_url("admin/clients/pass/" . $target["username"])) . '" method="post" data-xhr="true">'
    . '<input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">'
    . '<div class="modal-body">'
    . '<div class="form-group">'
    . '<label>New password</label>'
    . '<div class="input-group">'
    . '<input type="text" class="form-control" name="password" value="" id="user_password" autocomplete="new-password">'
    . '<span class="input-group-btn">'
    . '<button class="btn btn-default" onclick="UserPassword()" type="button">'
    . '<span class="fa fa-random" data-toggle="tooltip" data-placement="bottom" title="Create Password" aria-hidden="true"></span>'
    . '</button>'
    . '</span>'
    . '</div>'
    . '<small class="help-block">Minimum 8 characters.</small>'
    . '</div>'
    . '</div>'
    . '<div class="modal-footer">'
    . '<button type="submit" class="btn btn-primary">Update Password</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>'
    . '</div>'
    . '</form>';

echo json_encode(["content" => $return, "title" => "Edit Password: " . $h($target["username"])]);
