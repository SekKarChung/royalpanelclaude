<?php
// Get active payment methods
$methodList = $conn->prepare("SELECT * FROM payment_methods WHERE method_type = '2' AND id != '7'");
$methodList->execute([]);
$methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);

// Get default currency
$currency = $conn->prepare("SELECT * FROM currency WHERE `default`=:default");
$currency->execute(array("default" => 1));
$currency = $currency->fetch(PDO::FETCH_ASSOC);

$return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-bonuses/new") . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n          <label>Method</label>\r\n            <select class=\"form-control\" name=\"method_type\">";
foreach ($methodList as $method) {
    $return .= "<option value=\"" . $method["id"] . "\">" . $method["method_name"] . "</option>";
}
$return .= "</select>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Bonus amount (%)</label>\r\n            <input type=\"text\" name=\"amount\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">From (" . $currency["symbol"] . ")</label>\r\n            <input type=\"text\" name=\"from\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add new bonus</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "New payout bonus"]);