<?php
if (!function_exists('sm_modal_log')) {
    function sm_modal_log($event, $payload = []){
        $file = __DIR__ . '/../../../error_log.txt';
        $line = date('Y-m-d H:i:s') . " [modules-modal] " . $event . ' ' . json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
        @file_put_contents($file, $line, FILE_APPEND);
    }
}
sm_modal_log('open_cache_modal', ['cache'=>isset($settings['cache'])?$settings['cache']:null]);
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/module_cache") . "\" method=\"post\" data-xhr=\"true\"><input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, "UTF-8") . "\">

        <div class=\"modal-body\">


     <div class=\"form-group\">
          <label class=\"control-label\">Cache Sistemi</label>
          <select class=\"form-control\" name=\"cache\">
            <option value=\"2\" ";
if ($settings["cache"] == 2) {
    $return .= "selected";
}
$return .= ">Active</option>
            <option value=\"1\" ";
if ($settings["cache"] == 1) {
    $return .= "selected";
}
$return .= ">Passive</option>
          </select>
        </div>

     <div class=\"form-group\">
              <label class=\"control-label\">Cache Time (Hours)</label>
              <input type=\"text\" class=\"form-control\" name=\"cache_time\" value=\"" . $settings["cache_time"] . "\">
            </div>

        </div>

          <div class=\"modal-footer\">
          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
          </div>
      </form>  ";
echo json_encode(["content" => $return, "title" => "Systems Cache"]);
