<?php
$id = $_POST["id"];
$payment = $conn->prepare("SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_id=:id");
$payment->execute(["id" => $id]);
$payment = $payment->fetch(PDO::FETCH_ASSOC);
$methods = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' ");
$methods->execute();
$methods = $methods->fetchAll(PDO::FETCH_ASSOC);
$return = "<form class=\"form\" action=\"" . site_url("admin/payments/edit-online/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment method</label>\r\n              <select class=\"form-control\" name=\"method\">";
foreach ($methods as $method) {
    $return .= "<option value=\"" . $method["id"] . "\"";
    if ($payment["payment_method"] == $method["id"]) {
        $return .= "selected";
    }
    $return .= ">" . $method["method_name"] . "</option>";
}
$return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">NOTE</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"" . $payment["payment_note"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Arrange payment online (ID: " . $id . ") "]);

