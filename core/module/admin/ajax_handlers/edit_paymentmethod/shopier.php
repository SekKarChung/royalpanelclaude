<?php
$id = $_POST["id"];
$method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
$method->execute(["id" => $id]);
$method = $method->fetch(PDO::FETCH_ASSOC);
$extra = json_decode($method["method_extras"], true);
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
if ($method["method_type"] == 2) {
    $return .= "selected";
}
$return .= ">Active</option>\r\n                    <option value=\"1\"";
if ($method["method_type"] == 1) {
    $return .= "selected";
}
$return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
$return .= site_url("payment/" . $method["method_get"]);
$return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiKey</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiKey\" value=\"" . $extra["apiKey"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiSecret</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiSecret\" value=\"" . $extra["apiSecret"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n          <label>Return</label>\r\n            <select class=\"form-control\" name=\"website_index\">\r\n                  <option value=\"1\"";
if ($extra["website_index"] == 1) {
    $return .= "selected";
}
$return .= ">Return URL (1)</option>\r\n                  <option value=\"2\"";
if ($extra["website_index"] == 2) {
    $return .= "selected";
}
$return .= ">Return URL (2)</option>\r\n                  <option value=\"3\"";
if ($extra["website_index"] == 3) {
    $return .= "selected";
}
$return .= ">Return URL (3)</option>\r\n                  <option value=\"4\"";
if ($extra["website_index"] == 4) {
    $return .= "selected";
}
$return .= ">Return URL (4)</option>\r\n                  <option value=\"5\"";
if ($extra["website_index"] == 5) {
    $return .= "selected";
}
$return .= ">Return URL (5)</option>\r\n              </select>\r\n          </div>\r\n          <div class=\"form-group\">\r\n          <label>Transaction fee (0.49)</label>\r\n            <select class=\"form-control\" name=\"processing_fee\">\r\n                  <option value=\"1\"";
if ($extra["processing_fee"] == 1) {
    $return .= "selected";
}
$return .= ">reflect</option>\r\n                  <option value=\"0\"";
if ($extra["processing_fee"] == 0) {
    $return .= "selected";
}
$return .= ">Projection</option>\r\n              </select>\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);

