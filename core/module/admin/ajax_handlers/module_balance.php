<?php
if (!function_exists('sm_modal_log')) {
    function sm_modal_log($event, $payload = []){
        $file = __DIR__ . '/../../../error_log.txt';
        $line = date('Y-m-d H:i:s') . " [modules-modal] " . $event . ' ' . json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) . PHP_EOL;
        @file_put_contents($file, $line, FILE_APPEND);
    }
}
sm_modal_log('open_free_balance_modal', ['free_balance'=>isset($settings['free_balance'])?$settings['free_balance']:null]);
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/module_balance") . "\" method=\"post\" data-xhr=\"true\"><input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, "UTF-8") . "\">

        <div class=\"modal-body\">


     <div class=\"form-group\">
          <label class=\"control-label\">Free Balance</label>
          <select class=\"form-control\" name=\"free_balance\">
            <option value=\"2\" " . ((isset($settings['free_balance']) && $settings['free_balance'] == 2) ? 'selected' : '') . ">Active</option>
            <option value=\"1\" " . ((isset($settings['free_balance']) && $settings['free_balance'] == 1) ? 'selected' : '') . ">Passive</option>
          </select>
        </div>

     <div class=\"form-group\">
              <label class=\"control-label\">Gift Amount</label>
              <input type=\"number\" class=\"form-control\" name=\"free_amount\" value=\"" . (isset($settings['free_amount']) ? htmlspecialchars($settings['free_amount'], ENT_QUOTES, 'UTF-8') : '0') . "\" min=\"0\" step=\"0.01\" required>
            </div>

        </div>

          <div class=\"modal-footer\">
          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
          </div>
      </form>  ";
echo json_encode(["content" => $return, "title" => "Free Balance"]);