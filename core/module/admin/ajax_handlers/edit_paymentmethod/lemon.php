<?php
$id = $_POST["id"];
$method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
$method->execute(["id" => $id]);
$method = $method->fetch(PDO::FETCH_ASSOC);
$extra = json_decode($method["method_extras"], true);

// Sanitize variables for HTML output
$method_name = htmlspecialchars($method["method_name"]);
$id_val = htmlspecialchars($id);
$extra_name = isset($extra["name"]) ? htmlspecialchars($extra["name"]) : '';
$extra_min = isset($extra["min"]) ? htmlspecialchars($extra["min"]) : '';
$extra_max = isset($extra["max"]) ? htmlspecialchars($extra["max"]) : '';
$extra_merchant_id = isset($extra["merchant_id"]) ? htmlspecialchars($extra["merchant_id"]) : '';
$extra_merchant_key = isset($extra["merchant_key"]) ? htmlspecialchars($extra["merchant_key"]) : '';
$extra_merchant_salt = isset($extra["merchant_salt"]) ? htmlspecialchars($extra["merchant_salt"]) : '';
$extra_fee = isset($extra["fee"]) ? htmlspecialchars($extra["fee"]) : '';

$return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id_val) . "\" method=\"post\" data-xhr=\"true\">

 <input type=\"hidden\" name=\"csrf_token\" value=\"" . $_SESSION["csrf_token"] . "\">
 <div class=\"modal-body\">

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Method name</label>
            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method_name . "\">
          </div>

          <div class=\"service-mode__block\">
            <div class=\"form-group\">
            <label>Visibility</label>
              <select class=\"form-control\" name=\"method_type\">
                    <option value=\"2\"";
if ($method["method_type"] == 2) {
    $return .= "selected";
}
$return .= ">Active</option>
                    <option value=\"1\"";
if ($method["method_type"] == 1) {
    $return .= "selected";
}
$return .= ">Passive</option>
                </select>
            </div>
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Visible name</label>
            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra_name . "\">
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Minimum Payment</label>
            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra_min . "\">
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Maximum Payout</label>
            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra_max . "\">
          </div>
          
          <hr>
            <p class=\"card-description\">
              <ul>
                <li>
                  API Return Address: <code>";
$return .= site_url("payment/" . htmlspecialchars($method["method_get"]));
$return .= "</code>
                </li>
              </ul>
            </p>
          <hr>

 <div class=\"form-group\">
  <label class=\"form-group__service-name\">Merchant ID</label>
  <input type=\"text\" class=\"form-control\" name=\"merchant_id\" value=\"" . $extra_merchant_id . "\">
 </div>
 
 <div class=\"form-group\">
  <label class=\"form-group__service-name\">Merchant Key</label>
  <input type=\"text\" class=\"form-control\" name=\"merchant_key\" value=\"" . $extra_merchant_key . "\">
 </div>
 
  <div class=\"form-group\">
  <label class=\"form-group__service-name\">Merchant Salt</label>
  <input type=\"text\" class=\"form-control\" name=\"merchant_salt\" value=\"" . $extra_merchant_salt . "\">
 </div>
 
          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Commission, %</label>
            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra_fee . "\">
          </div>

        </div>

          <div class=\"modal-footer\">
            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
          </div>
          </form>";
echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method_name . ")"]);
