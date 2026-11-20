<?php
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["content" => "Invalid order ID", "title" => "Error"]);
    exit;
}
$row = $conn->prepare("SELECT order_id, order_start FROM orders WHERE order_id=:id");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    echo json_encode(["content" => "Order not found", "title" => "Error"]);
    exit;
}
$return = '<form class="form" action="' . site_url("admin/orders/set_start_count/" . $id) . '" method="post" data-xhr="true">'
    . '<div class="modal-body"><div class="service-mode__block"><div class="form-group">'
    . '<label>Start count</label>'
    . '<input class="form-control" type="number" min="0" step="1" name="start_count" value="' . (int) $row["order_start"] . '">'
    . '<p class="help-block">Only updates the start count shown in the panel; the provider is not contacted.</p>'
    . '</div></div></div>'
    . '<div class="modal-footer"><button type="submit" class="btn btn-primary">Update Settings</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></form>';
echo json_encode(["content" => $return, "title" => "Set start count (ID: " . (int) $row["order_id"] . ") "]);
