<?php
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/google") . "\" method=\"post\" data-xhr=\"true\">\n"
."<input type=\"hidden\" name=\"csrf_token\" value=\"". $_SESSION["csrf_token"] ."\">\n"
."            
                    <div class=\"modal-body\">\r\n\r\n                 
                 <div class=\"form-group\">\r\n                          <label class=\"control-label\">Site Key</label>
                          <input type=\"text\" class=\"form-control\" name=\"key\" value=\"" . htmlspecialchars($settings["recaptcha_key"] ?? "", ENT_QUOTES, 'UTF-8') . "\">\r\n                        </div>
            
                        <div class=\"form-group\">\r\n                        <label class=\"control-label\">Secret Key</label>
                        <input type=\"text\" class=\"form-control\" name=\"gsecret\" value=\"" . htmlspecialchars($settings["recaptcha_secret"] ?? "", ENT_QUOTES, 'UTF-8') . "\">\r\n                      </div>
                    </div>
            
                      <div class=\"modal-footer\">            
                      <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>
                        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
                        <a href=\"/admin/settings/integrations/disabled/13\" class=\"btn btn-link pull-right deactivate-integration-btn\">deactivate</a>
                      </div>
                  </form>  ";
echo json_encode(["content" => $return, "title" => "Google reCAPTCHA v2"]);

?>

