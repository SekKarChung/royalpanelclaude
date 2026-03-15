<?php
$id = $_POST["id"];
$user = $conn->prepare("SELECT * FROM clients WHERE client_id=:id ");
$user->execute(["id" => $id]);
$user = $user->fetch(PDO::FETCH_ASSOC);
$access = json_decode($user["access"], true);
$user2 = $conn->prepare("SELECT * FROM clients WHERE client_id=:id ");
$user2->execute(["id" => $_COOKIE["u_id"]]);
$user2 = $user2->fetch(PDO::FETCH_ASSOC);
$access2 = json_decode($user2["access"], true);
$return = "<form class=\"form\" action=\"" . site_url("admin/clients/edit/" . $user["username"]) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n";
if ($settings["name_secret"] == 2) {
    $return .= "<div class=\"form-group\">\r\n\r\n            <label class=\"form-group__service-name\">Name</label>\r\n\r\n            <input type=\"text\" class=\"form-control\" name=\"first_name\" value=\"" . $user["first_name"] . "\">\r\n\r\n          </div>\r\n       <div class=\"form-group\">\r\n\r\n            <label class=\"form-group__service-name\">Last name</label>\r\n\r\n            <input type=\"text\" class=\"form-control\" name=\"last_name\" value=\"" . $user["last_name"] . "\">\r\n\r\n          </div>";
}
$return .= " \r\n        \r\n\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label> E-mail</label>\r\n\r\n            <input type=\"text\" name=\"email\" value=\"" . $user["email"] . "\" class=\"form-control\">\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>Username</label>\r\n\r\n            <input type=\"text\" name=\"username\" class=\"form-control\"  value=\"" . $user["username"] . "\">\r\n\r\n          </div>\r\n\r\n";
if ($settings["skype_area"] == 2) {
    $return .= " \r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>Phone Number</label>\r\n\r\n            <input type=\"text\" name=\"telephone\" class=\"form-control\" value=\"" . $user["telephone"] . "\">\r\n\r\n          </div>";
}
$return .= " \r\n\r\n  <div class=\"form-group\">\r\n\r\n            <label>API Key</label>\r\n\r\n            <div class=\"input-group\">\r\n\r\n              <input type=\"text\" class=\"form-control\" value=\"" . $user["apikey"] . "\" id=\"api_key\" disabled>\r\n\r\n              <span class=\"input-group-btn\">\r\n\r\n               <a href=\"/admin/clients/change_apikey/" . $user["client_id"] . "\" class=\"btn btn-default\">\r\n\r\n                <span class=\"fa fa-random\" data-toggle=\"tooltip\" data-placement=\"bottom\" title=\"\" aria-hidden=\"true\" data-original-title=\"Generate API Key\"></span></a>\r\n\r\n              </span>\r\n\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n          <div class=\"service-mode__block\">\r\n\r\n            <div class=\"form-group\">\r\n\r\n            <label>Debt use</label>\r\n\r\n              <select class=\"form-control\" id=\"debit\" name=\"balance_type\">\r\n\r\n                    <option value=\"2\"";
if ($user["balance_type"] == 2) {
    $return .= "selected";
}
$return .= ">Closed</option>\r\n\r\n                    <option value=\"1\"";
if ($user["balance_type"] == 1) {
    $return .= "selected";
}
$return .= ">Open</option>\r\n\r\n                </select>\r\n\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"form-group\" id=\"debit_limit\">\r\n\r\n            <label>Max Debt Amount</label>\r\n\r\n            <input type=\"text\" name=\"debit_limit\" class=\"form-control\" value=\"" . $user["debit_limit"] . "\">\r\n\r\n          </div>";
if ($access2["admins"] == 1) {
    $return .= "\r\n\r\n          <div class=\"service-mode__block\">\r\n\r\n            <div class=\"form-group\">\r\n\r\n            <label>Authorized Account?</label>\r\n\r\n              <select class=\"form-control\" id=\"limit\" name=\"access[admin_access]\">\r\n\r\n                    <option value=\"0\"";
    if ($access["admin_access"] == 0) {
        $return .= "selected";
    }
    $return .= ">No</option>\r\n\r\n                    <option value=\"1\"";
    if ($access["admin_access"] == 1) {
        $return .= "selected";
    }
    $return .= ">Yes</option>\r\n\r\n                </select>\r\n\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"service-mode__block\">\r\n\r\n            <div class=\"form-group\" id=\"admin_limit\">\r\n\r\n            <label>Powers</label>\r\n\r\n              <div class=\"form-group \">\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[users]\"";
    if ($access["users"] == 1) {
        $return .= "checked";
    }
    $return .= " value=\"1\"> Users\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[orders]\"";
    if ($access["orders"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Orders\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[subscriptions]\"";
    if ($access["subscriptions"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Subscriptions\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[dripfeed]\"";
    if ($access["dripfeed"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Drip-feed\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                  <input type=\"checkbox\" class=\"access\" name=\"access[tasks]\"";
    if ($access["tasks"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Tasks\r\n\r\n                </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[services]\"";
    if ($access["services"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Services\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[payments]\"";
    if ($access["payments"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Payments\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[tickets]\"";
    if ($access["tickets"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Support Requests\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[reports]\"";
    if ($access["reports"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Statistics\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[general_settings]\"";
    if ($access["general_settings"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Settings\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[pages]\"";
    if ($access["pages"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Pages\r\n\r\n                  </label>   \r\n                  \r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[blog]\"";
    if ($access["blog"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Blog\r\n\r\n                  </label>   <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[seo]\"";
    if ($access["seo"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Seo Settings\r\n\r\n                  </label>\r\n                  \r\n                          <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[menu]\"";
    if ($access["menu"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Menu Settings\r\n\r\n                  </label>\r\n                  \r\n                     \r\n                  \r\n                          <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[subject]\"";
    if ($access["subject"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Subject Headings\r\n\r\n                  </label>\r\n                  \r\n        <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[child_panels]\"";
    if ($access["child_panels"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Child Panels\r\n\r\n                  </label>\r\n\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[payments_settings]\"";
    if ($access["payments_settings"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Payment Settings\r\n\r\n                  </label>   \r\n                  \r\n                     <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[bank_accounts]\"";
    if ($access["bank_accounts"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Bank Accounts\r\n\r\n                  </label>   \r\n                  \r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[payments_bonus]\"";
    if ($access["payments_bonus"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Payment Bonuses\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[alert_settings]\"";
    if ($access["alert_settings"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Notification Settings\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[providers]\"";
    if ($access["providers"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Providers\r\n\r\n                  </label>\r\n\r\n    <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[modules]\"";
    if ($access["modules"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Modules\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[themes]\"";
    if ($access["themes"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Theme Settings\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[language]\"";
    if ($access["language"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Language settings\r\n\r\n                  </label>\r\n\r\n             \r\n\r\n                         <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[logs]\"";
    if ($access["logs"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Loglar\r\n\r\n                  </label>\r\n                  \r\n                  \r\n                         <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[provider_logs]\"";
    if ($access["provider_logs"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Provider Logs\r\n\r\n                  </label>\r\n\r\n                         <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[guard_logs]\"";
    if ($access["guard_logs"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Protection Logs\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[admins]\"";
    if ($access["admins"] == 1) {
        $return .= "checked";
    }
    $return .= "  value=\"1\"> Yetki Settings\r\n\r\n                  </label>\r\n\r\n              </div>";
}
$return .= "</div>\r\n\r\n          </div>\r\n\r\n        </div>\r\n\r\n\r\n\r\n          <div class=\"modal-footer\">\r\n\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update</button>\r\n\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n\r\n          </div>\r\n\r\n          </form>\r\n\r\n          <script>\r\n\r\n            var type = \$(\"#debit\").val();\r\n\r\n            if( type == 2 ){\r\n\r\n              \$(\"#debit_limit\").hide();\r\n\r\n            } else{\r\n\r\n              \$(\"#debit_limit\").show();\r\n\r\n            }\r\n\r\n            \$(\"#debit\").change(function(){\r\n\r\n              var type = \$(this).val();\r\n\r\n                if( type == 2 ){\r\n\r\n                  \$(\"#debit_limit\").hide();\r\n\r\n                } else{\r\n\r\n                  \$(\"#debit_limit\").show();\r\n\r\n                }\r\n\r\n            });\r\n\r\n            var type = \$(\"#limit\").val();\r\n\r\n            if( type == 0 ){\r\n\r\n              \$(\"#admin_limit\").hide();\r\n\r\n            } else{\r\n\r\n              \$(\"#admin_limit\").show();\r\n\r\n            }\r\n\r\n            \$(\"#limit\").change(function(){\r\n\r\n              var type = \$(this).val();\r\n\r\n                if( type == 0 ){\r\n\r\n                  \$(\"#admin_limit\").hide();\r\n\r\n                } else{\r\n\r\n                  \$(\"#admin_limit\").show();\r\n\r\n                }\r\n\r\n            });\r\n\r\n          </script>\r\n\r\n          ";
echo json_encode(["content" => $return, "title" => "Edit user"]);