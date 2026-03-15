<?php
$id = $_POST["id"];
$method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
$method->execute(["id" => $id]);
$method = $method->fetch(PDO::FETCH_ASSOC);
$extra = json_decode($method["method_extras"], true);

$method_name_sanitized = htmlspecialchars($method['method_name']);

$return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">

 <input type=\"hidden\" name=\"csrf_token\" value=\"" . $_SESSION["csrf_token"] . "\">

        <div class=\"modal-body\">

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Method name</label>
            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method_name_sanitized . "\">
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
            <label class=\"form-group__service-name\">visible name</label>
            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . htmlspecialchars($extra["name"]) . "\">
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Minimum Payment</label>
            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . htmlspecialchars($extra["min"]) . "\">
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Maximum Payout</label>
            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . htmlspecialchars($extra["max"]) . "\">
          </div>

          <hr>
            <p class=\"card-description\">
              <ul>
                <li>
                  API Return Address: <code>";
$return .= site_url("payment/" . $method["method_get"]);
$return .= "</code>
                </li>
              </ul>
            </p>
          <hr>


 <div class=\"form-group\">
  <label class=\"form-group__service-name\">Seller ID</label>
  <input type=\"text\" class=\"form-control\" name=\"seller_id\" value=\"" . htmlspecialchars($extra["seller_id"]) . "\">
 </div>
 
 <div class=\"form-group\">
  <label class=\"form-group__service-name\">Private Key</label>
  <input type=\"text\" class=\"form-control\" name=\"private_key\" value=\"" . htmlspecialchars($extra["private_key"]) . "\">
 </div>
 
 <div class=\"form-group\">
  <label class=\"form-group__service-name\">Currency</label>
  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"" . htmlspecialchars($extra["currency"]) . "\">
 </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Commission, %</label>
            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . htmlspecialchars($extra["fee"]) . "\">
          </div>

        </div>

          <div class=\"modal-footer\">
            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
          </div>
          </form>";
echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method_name_sanitized . ")"]);

