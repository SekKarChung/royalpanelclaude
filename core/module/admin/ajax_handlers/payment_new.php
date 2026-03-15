<?php
$methods = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' AND method_type='2' ");
$methods->execute();
$methods = $methods->fetchAll(PDO::FETCH_ASSOC);
$return = "<form class=\"form\" action=\"" . site_url("admin/payments/new-online") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Username</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"username\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Amount</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"amount\" value=\"\">\r\n            <small class=\"form-text text-muted\">Enter a positive value to add balance, or a negative value to deduct.</small>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment method</label>\r\n              <select class=\"form-control\" name=\"method\">
              <option value=\"0\">Bonus</option>
              <option value=\"-1\">Free</option>";
foreach ($methods as $method) {
    $return .= "<option value=\"" . $method["id"] . "\">" . $method["method_name"] . "</option>";
}
$return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Memo</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add payment</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Add payment"]);

