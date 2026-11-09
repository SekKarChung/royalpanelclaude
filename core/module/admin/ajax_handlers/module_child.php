<?php
// Ensure $settings is available (should be passed from ajax_data.php context)
// If not, fetch it explicitly
if (!isset($settings) && isset($conn)) {
    $settingsQuery = $conn->prepare("SELECT * FROM settings WHERE id = 1");
    $settingsQuery->execute();
    $settings = $settingsQuery->fetch(PDO::FETCH_ASSOC);
}

if (!function_exists('sm_modal_log')) {
    function sm_modal_log($event, $payload = []){
        $file = __DIR__ . '/../../../error_log.txt';
        $line = date('Y-m-d H:i:s') . " [modules-modal] " . $event . ' ' . json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
        @file_put_contents($file, $line, FILE_APPEND);
    }
}
sm_modal_log('open_child_panel_modal', ['panel_selling'=>isset($settings['panel_selling'])?$settings['panel_selling']:null]);
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/module_child") . "\" method=\"post\" data-xhr=\"true\"><input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, "UTF-8") . "\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n     \r\n     <div class=\"form-group\">\r\n          <label class=\"control-label\">Child panel Sales</label>\r\n          <select class=\"form-control\" name=\"panel_selling\">\r\n            <option value=\"2\" ";
if ($settings["panel_selling"] == 2) {
    $return .= "selected";
}
$return .= ">Active</option>\r\n            <option value=\"1\" ";
if ($settings["panel_selling"] == 1) {
    $return .= "selected";
}
$return .= ">Passive</option>\r\n          </select>\r\n        </div>\r\n     \r\n     <div class=\"form-group\">\r\n              <label class=\"control-label\">Monthly Fee</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"panel_price\" value=\"" . $settings["panel_price"] . "\">\r\n            </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">            \r\n          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n      </form>  ";
echo json_encode(["content" => $return, "title" => "Child Panel"]);