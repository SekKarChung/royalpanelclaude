<?php
$id = isset($_POST["id"]) ? (int)$_POST["id"] : 0;
if ($id <= 0) {
    echo json_encode(['content' => '<div class="alert alert-danger">Invalid provider ID</div>', 'title' => 'Error']);
    exit();
}
$provider = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
$provider->execute(["id" => $id]);
$provider = $provider->fetch(PDO::FETCH_ASSOC);
$services = $conn->prepare("SELECT * FROM services WHERE service_api=:api");
$services->execute(["api" => $id]);
// Always mask API key for display, show last 4 chars only
$fullKey = $provider["api_key"];
$keyLength = strlen($fullKey);
if ($keyLength > 8) {
    $key = str_repeat('*', $keyLength - 4) . substr($fullKey, -4);
} else {
    $key = str_repeat('*', $keyLength);
}

// Add hidden field with real key for form submission
$hiddenKeyField = '<input type="hidden" name="actual_apikey" value="' . htmlspecialchars($fullKey) . '">';

$minBalance = (float)($provider["min_balance"] ?? 0);
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/providers/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION['csrf_token']) . "\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Provider Name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . htmlspecialchars($provider["api_name"], ENT_QUOTES, 'UTF-8') . "\">\r\n          </div>\r\n<hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">API URL</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"url\" value=\"" . htmlspecialchars($provider["api_url"], ENT_QUOTES, 'UTF-8') . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">API Key</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apikey\" value=\"" . $key . "\">\r\n            <input type=\"hidden\" name=\"actual_apikey\" value=\"" . htmlspecialchars($provider['api_key']) . "\">\r\n            <small class=\"text-muted\">Leave blank to keep current API key</small>\r\n          </div>\r\n<hr>\r\n          <input type=\"hidden\" name=\"limit\" value=\"0\">\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Min Balance Alert <small>(Send alert when balance drops below this amount)</small></label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min_balance\" value=\"" . htmlspecialchars((string)$minBalance, ENT_QUOTES, 'UTF-8') . "\">\r\n          </div>\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n         <button type=\"submit\" class=\"btn btn-primary\">Update</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Edit provider(" . $provider["api_name"] . ") "]);