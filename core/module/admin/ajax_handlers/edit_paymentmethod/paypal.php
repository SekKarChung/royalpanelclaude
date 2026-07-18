<?php
// Validate input
$id = isset($_POST["id"]) ? trim($_POST["id"]) : '';
if (empty($id)) {
    echo json_encode(["status" => "error", "error" => "Payment method ID is required"]);
    exit;
}

// Fetch payment method
$method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get = :id ");
$method->execute(["id" => $id]);
$method = $method->fetch(PDO::FETCH_ASSOC);

if (!$method) {
    echo json_encode(["status" => "error", "error" => "Payment method not found"]);
    exit;
}

$extra = json_decode($method["method_extras"], true);
if (!is_array($extra)) {
    $extra = [];
}

// Set defaults for required fields
$extra = array_merge([
    'name' => '',
    'min' => '0.00',
    'max' => '0.00',
    'clientId' => '',
    'clientSecret' => '',
    'currency' => 'USD',
    'fee' => '0',
    'mode' => 'live'
], $extra);

// Sanitize all variables for HTML output
$method_name = htmlspecialchars($method["method_name"], ENT_QUOTES, 'UTF-8');
$id_val = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
$extra_name = htmlspecialchars($extra["name"], ENT_QUOTES, 'UTF-8');
$extra_min = htmlspecialchars($extra["min"], ENT_QUOTES, 'UTF-8');
$extra_max = htmlspecialchars($extra["max"], ENT_QUOTES, 'UTF-8');
$extra_clientId = htmlspecialchars($extra["clientId"], ENT_QUOTES, 'UTF-8');
$extra_clientSecret = htmlspecialchars($extra["clientSecret"], ENT_QUOTES, 'UTF-8');
$extra_currency = htmlspecialchars($extra["currency"], ENT_QUOTES, 'UTF-8');
$extra_fee = htmlspecialchars($extra["fee"], ENT_QUOTES, 'UTF-8');
$extra_mode = htmlspecialchars($extra["mode"], ENT_QUOTES, 'UTF-8');

$return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id_val) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n <input type=\"hidden\" name=\"csrf_token\" value=\"" . $_SESSION["csrf_token"] . "\">\r\n <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method_name . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
if ($method["method_type"] == 2) {
    $return .= "selected";
}
$return .= ">Active</option>\r\n                    <option value=\"1\"";
if ($method["method_type"] == 1) {
    $return .= "selected";
}
$return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n     <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Mode</label>\r\n              <select class=\"form-control\" name=\"mode\">\r\n                    <option value=\"live\"";
if ($extra["mode"] == "live") {
    $return .= "selected";
}
$return .= ">Live</option>\r\n                    <option value=\"test\"";
if ($extra["mode"] == "test") {
    $return .= "selected";
}
$return .= ">Test</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra_name . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra_min . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra_max . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
$return .= site_url("payment/" . htmlspecialchars($method["method_get"]));
$return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Client Id</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"clientId\" value=\"" . $extra_clientId . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Client Secret</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"clientSecret\" value=\"" . $extra_clientSecret . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"" . $extra_currency . "\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra_fee . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method_name . ")"]);