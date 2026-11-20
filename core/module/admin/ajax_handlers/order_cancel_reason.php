<?php
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["content" => "Invalid order ID", "title" => "Error"]);
    exit;
}
$row = $conn->prepare("SELECT order_id, order_extras FROM orders WHERE order_id=:id");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    echo json_encode(["content" => "Order not found", "title" => "Error"]);
    exit;
}
$extras = json_decode((string) $row["order_extras"], true);
$reason = is_array($extras) ? (string) ($extras["cancel_reason"] ?? "") : "";
$return = '<form class="form" action="' . site_url("admin/orders/set_cancel_reason/" . $id) . '" method="post" data-xhr="true">'
    . '<div class="modal-body"><div class="service-mode__block"><div class="form-group">'
    . '<label>Cancel reason</label>'
    . '<textarea class="form-control" name="cancel_reason" rows="3" maxlength="255">' . htmlspecialchars($reason, ENT_QUOTES, "UTF-8") . '</textarea>'
    . '<p class="help-block">Shown to the client on their Orders page. Leave empty to show nothing.</p>'
    . '</div></div></div>'
    . '<div class="modal-footer"><button type="submit" class="btn btn-primary">Update Settings</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></form>';
echo json_encode(["content" => $return, "title" => "Cancel reason (ID: " . (int) $row["order_id"] . ") "]);
