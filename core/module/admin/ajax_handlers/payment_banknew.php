<?php
$bank = $conn->prepare("SELECT * FROM bank_accounts ");
$bank->execute();
$bank = $bank->fetchAll(PDO::FETCH_ASSOC);
$return = "<form class=\"form\" action=\"" . site_url("admin/payments/new-bank/") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Username</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"username\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Tutar</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"amount\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment bank</label>\r\n              <select class=\"form-control\" name=\"bank\">";
foreach ($bank as $banka) {
    $return .= "<option value=\"" . $banka["id"] . "\">" . $banka["bank_name"] . "</option>";
}
$return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">NOTE</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add payment</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Add bank payment"]);