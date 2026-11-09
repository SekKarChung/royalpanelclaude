<?php
$id = (int) ($_POST["id"] ?? 0);
$stmt = $conn->prepare("SELECT client_id, username, coustm_rate FROM clients WHERE client_id=:id LIMIT 1");
$stmt->execute(["id" => $id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo json_encode([
        "content" => '<div class="alert alert-danger">User not found.</div>',
        "title" => "Set Discount",
    ]);
    exit;
}

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};
$rate = (float)$row["coustm_rate"];

$return = '<form class="form" action="' . $h(site_url("admin/clients/set_discount/" . (int)$row["client_id"])) . '" method="post" data-xhr="true">'
    . '<input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">'
    . '<div class="modal-body">'
    . '<div class="service-mode__block">'
    . '<div class="form-group">'
    . '<label>Discount Percentage (%)</label>'
    . '<input type="number" class="form-control" name="coustm_rate" min="0" max="100" step="0.01" value="' . $h(number_format($rate, 2, ".", "")) . '">'
    . '<small class="help-block">Applies to every new order this user places. Use 0 to remove the discount.</small>'
    . '</div>'
    . '</div>'
    . '</div>'
    . '<div class="modal-footer">'
    . '<button type="submit" class="btn btn-primary">Save</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>'
    . '</div>'
    . '</form>';

echo json_encode(["content" => $return, "title" => "Set Discount (For: " . $h($row["username"]) . ")"]);
