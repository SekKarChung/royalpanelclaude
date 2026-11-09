<?php
if (!function_exists('sm_modal_log')) {
    function sm_modal_log($event, $payload = []){
        $file = __DIR__ . '/../../../error_log.txt';
        $line = date('Y-m-d H:i:s') . " [modules-modal] " . $event . ' ' . json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
        @file_put_contents($file, $line, FILE_APPEND);
    }
}
sm_modal_log('open_ref_modal', ['referral'=>isset($settings['referral'])?$settings['referral']:null]);
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/ref") . "\" method=\"post\" data-xhr=\"true\"><input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, "UTF-8") . "\">    \r\n        <div class=\"modal-body\">\r\n        <div class=\"form-group\">\r\n              <label class=\"control-label\">Reference System</label>\r\n              <select class=\"form-control\" name=\"referral\">\r\n                <option value=\"2\" ";
if ($settings["referral"] == 2) {
    $return .= "selected";
}
$return .= ">Active</option>\r\n                <option value=\"1\" ";
if ($settings["referral"] == 1) {
    $return .= "selected";
}
$return .= ">Passive</option>\r\n              </select>\r\n            </div>\r\n              <hr />\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Referral Bonus %</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_bonus\" value=\"" . $settings["ref_bonus"] . "\">\r\n            </div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Max Loading Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_max\" value=\"" . $settings["ref_max"] . "\">\r\n\t\t\t  <p class=\"help-block\">\r\n                <small>You can get a reference bonus for loading up to a maximum of Amount.</small>\r\n\t\t\t  </p>\r\n\t\t\t</div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Minimum Payout Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_min\" value=\"" . $settings["ref_min"] . "\">\r\n\t\t\t</div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Reference Type</label>\r\n              <select class=\"form-control\" name=\"ref_type\">\r\n                <option value=\"1\" ";
if ($settings["ref_type"] == 1) {
    $return .= "selected";
}
$return .= ">On First</option>\r\n                <option value=\"0\" ";
if ($settings["ref_type"] == 0) {
    $return .= "selected";
}
$return .= ">On Every Upload</option>\r\n              </select>\r\n            </div>\r\n   \r\n        </div>\r\n\r\n          <div class=\"modal-footer\">            \r\n          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Reference System"]);
