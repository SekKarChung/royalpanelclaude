<?php
$id = (int)$_POST["id"];
if ($id <= 0) {
    echo json_encode(["content" => "Invalid order ID", "title" => "Error"]);
    exit;
}
$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    echo json_encode(["content" => "Order not found", "title" => "Error"]);
    exit;
}
$detail = json_decode($row["order_detail"]);
// BUG 26 FIX: Validate JSON decode
if (json_last_error() !== JSON_ERROR_NONE) {
    $detail = null;
}
$return = "<form class=\"form\" action=\"" . site_url("admin/orders/set_partial/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Amount not gone</label>\r\n              <input class=\"form-control\" name=\"remains\">\r\n            </div>\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);
