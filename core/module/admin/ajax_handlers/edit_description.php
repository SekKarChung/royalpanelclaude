<?php
$id = $_POST["id"];
$smmapi = new SMMApi();
$serviceInfo = $conn->prepare("SELECT * FROM services WHERE service_id=:id ");
$serviceInfo->execute(["id" => $id]);
$serviceInfo = $serviceInfo->fetch(PDO::FETCH_ASSOC);

// Normalize descriptions: prefer JSON `description_lang` but
// fall back to single `service_description` when needed.
$multiDesc = [];
$singleDesc = isset($serviceInfo["service_description"]) ? $serviceInfo["service_description"] : "";
if (!empty($serviceInfo["description_lang"])) {
    $decoded = json_decode($serviceInfo["description_lang"], true);
    if (is_array($decoded)) {
        $multiDesc = $decoded;
    }
}
// Ensure every language code has at least the single description
if (!empty($languages) && is_array($languages)) {
foreach ($languages as $language) {
        $code = $language["language_code"];
        if (!isset($multiDesc[$code])) {
            $multiDesc[$code] = $singleDesc;
        }
    }
}

$return = "<form class=\"form\" action=\"" . site_url("admin/services/edit-description/" . $serviceInfo["service_id"]) . "\" method=\"post\" data-xhr=\"true\"><input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, 'UTF-8') . "\">\r\n            <div class=\"modal-body\">";
// Only show the default language textarea (translations disabled)
$defaultLangCode = null;
$defaultLangName = "Default";
if (!empty($languages) && is_array($languages)) {
    foreach ($languages as $language) {
        if (!empty($language["default_language"])) {
            $defaultLangCode = $language["language_code"];
            $defaultLangName = $language["language_name"];
            break;
        }
    }
}
if ($defaultLangCode === null) {
    // Fallback to first language or 'en'
    $defaultLangCode = !empty($languages[0]["language_code"]) ? $languages[0]["language_code"] : "en";
}

$descValue = isset($multiDesc[$defaultLangCode]) ? $multiDesc[$defaultLangCode] : $singleDesc;
$return .= "<div class=\"form-group\">\r\n                    <label class=\"form-group__service-name\">Explanation <span class=\"badge\">" . $defaultLangName . "</span> </label>\r\n                    <textarea class=\"form-control\" rows=\"5\" name=\"description[" . $defaultLangCode . "]\">" . $descValue . "</textarea>\r\n                  </div>";
$return .= "\r\n\r\n            </div>\r\n\r\n              <div class=\"modal-footer\">\r\n                <button type=\"submit\" class=\"btn btn-primary\">Update description</button>\r\n                <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n              </div>\r\n              </form>\r\n              <script type=\"text/javascript\">\r\n\r\n              \$(\".other_services\").click(function(){\r\n                var control = \$(\"#translationsList\");\r\n                if( control.attr(\"class\") == \"hidden\" ){\r\n                  control.removeClass(\"hidden\");\r\n                } else{\r\n                  control.addClass(\"hidden\");\r\n                }\r\n              });\r\n\r\n              </script>\r\n              ";
echo json_encode(["content" => $return, "title" => "Edit description (ID:" . $serviceInfo["service_id"] . ")"]);

