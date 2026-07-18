<?php
$csrfToken = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
$return = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/google") . "\" method=\"post\" data-xhr=\"true\">\n"
."<input type=\"hidden\" name=\"csrf_token\" value=\"". $csrfToken ."\">\n"
."
                    <div class=\"modal-body\">\r\n\r\n
                 <div class=\"form-group\">\r\n                          <label class=\"control-label\">Site Key</label>
                          <input type=\"text\" class=\"form-control\" name=\"key\" value=\"" . htmlspecialchars($settings["recaptcha_key"] ?? "", ENT_QUOTES, 'UTF-8') . "\">\r\n                        </div>

                        <div class=\"form-group\">\r\n                        <label class=\"control-label\">Secret Key</label>
                        <input type=\"password\" class=\"form-control\" name=\"gsecret\" value=\"" . htmlspecialchars($settings["recaptcha_secret"] ?? "", ENT_QUOTES, 'UTF-8') . "\" autocomplete=\"off\">\r\n                      </div>
                    </div>

                      <div class=\"modal-footer\">
                      <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>
                        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
                        <button type=\"button\" class=\"btn btn-link pull-right deactivate-integration-btn\" data-deactivate-url=\"" . site_url("admin/settings/integrations/disabled/13") . "\" data-csrf=\"" . $csrfToken . "\">deactivate</button>
                      </div>
                  </form>
        <script>
        document.querySelector('.deactivate-integration-btn').addEventListener('click', function() {
            var url = this.getAttribute('data-deactivate-url');
            var csrf = this.getAttribute('data-csrf');
            var f = document.createElement('form');
            f.method = 'POST';
            f.action = url;
            var i = document.createElement('input');
            i.type = 'hidden';
            i.name = 'csrf_token';
            i.value = csrf;
            f.appendChild(i);
            document.body.appendChild(f);
            f.submit();
        });
        </script>";
echo json_encode(["content" => $return, "title" => "Google reCAPTCHA v2"]);

?>
