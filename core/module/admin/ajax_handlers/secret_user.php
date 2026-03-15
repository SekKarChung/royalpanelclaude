<?php
$id = $_POST["id"];
if (!is_numeric($id) || $id <= 0) {
    echo json_encode(["status" => "error", "error" => "Invalid ID provided"]);
    exit;
}
$services = $conn->prepare("SELECT * FROM services RIGHT JOIN categories ON categories.category_id=services.category_id WHERE services.service_secret='1' || categories.category_secret='1'  ");
$services->execute();
$services = $services->fetchAll(PDO::FETCH_ASSOC);
$grouped = array_group_by($services, "category_id");
$return = "<form class=\"form\" action=\"" . site_url("admin/clients/export") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n\r\n\r\n        <div class=\"majer\">\r\n\r\n               <div>\r\n\r\n                  <div class=\"services-import__list-wrap services-import__list-active\">\r\n\r\n                     <div class=\"services-import__scroll-wrap\">";
foreach ($grouped as $category) {
    if (empty($category)) continue; // Skip empty categories
    $row = ["table" => "clients_category", "where" => ["client_id" => $id, "category_id" => $category[0]["category_id"]]];
    $return .= "<span>\r\n\r\n                            <div class=\"services-import__category\">\r\n\r\n                               <div class=\"services-import__category-title\">\r\n\r\n                                 <label> ";
    if (isset($category[0]["category_secret"]) && $category[0]["category_secret"] == 1) {
        $return .= "<small><i class=\"fa fa-lock\"></i></small> <input type=\"checkbox\"";
        if (countRow($row)) {
            $return .= "checked";
        }
        $return .= " class=\"tiny-toggle\" data-tt-palette=\"blue\" data-url=\"" . site_url("admin/clients/secret_category/" . $id) . "\" data-id=\"" . $category[0]["category_id"] . "\"> ";
    }
    $return .= (isset($category[0]["category_name"]) ? $category[0]["category_name"] : "Unknown Category") . " </label>\r\n\r\n                               </div>\r\n\r\n                            </div>\r\n\r\n                             <div class=\"services-import__packages\">\r\n\r\n                                <ul>";
    for ($i = 0; $i < count($category); $i++) {
        if (!isset($category[$i])) continue; // Skip if array element doesn't exist
        $row = ["table" => "clients_service", "where" => ["client_id" => $id, "service_id" => $category[$i]["service_id"]]];
        $return .= "<li id=\"service-" . (isset($category[$i]["service_id"]) ? $category[$i]["service_id"] : "") . "\">\r\n\r\n                                     <label>";
        if (isset($category[$i]["service_secret"]) && $category[$i]["service_secret"] == 1) {
            $return .= "<small><i class=\"fa fa-lock\"></i></small> ";
        }
        $serviceId = isset($category[$i]["service_id"]) ? $category[$i]["service_id"] : "";
        $serviceName = isset($category[$i]["service_name"]) ? $category[$i]["service_name"] : "Unknown Service";
        $return .= $serviceId . " - " . $serviceName . "\r\n\r\n                                        <span class=\"services-import__packages-price-edit\" >";
        if (isset($category[$i]["service_secret"]) && $category[$i]["service_secret"] == 1) {
            $return .= "<input type=\"checkbox\"";
            if (countRow($row)) {
                $return .= "checked";
            }
            $return .= "  class=\"tiny-toggle\" data-tt-palette=\"blue\" data-url=\"" . site_url("admin/clients/secret_service/" . $id) . "\" data-id=\"" . $serviceId . "\">";
        }
        $return .= "</span>\r\n\r\n                                     </label>\r\n\r\n                                    </li>";
    }
    $return .= "</ul>\r\n\r\n                             </div>\r\n\r\n                          </span>";
}
$return .= "</div>\r\n\r\n                  </div>\r\n\r\n               </div>\r\n\r\n            </div>\r\n\r\n            <link rel=\"stylesheet\" type=\"text/css\" href=\"/css/admin/tinytoggle.min.css\">\r\n\r\n            <script>\r\n\r\n            // Load required scripts\r\n            function loadScriptsAndInit() {\r\n                if(typeof \$.fn.tinyToggle === 'undefined') {\r\n                    \$.getScript('/js/admin/jquery.tinytoggle.min.js', function() {\r\n                        \$.getScript('/js/admin/tinytoggle-fix.js', function() {\r\n                            window.initSecretToggle();\r\n                        });\r\n                    });\r\n                } else {\r\n                    if(typeof window.initSecretToggle === 'undefined') {\r\n                        \$.getScript('/js/admin/tinytoggle-fix.js', function() {\r\n                            window.initSecretToggle();\r\n                        });\r\n                    } else {\r\n                        window.initSecretToggle();\r\n                    }\r\n                }\r\n            }\r\n            \r\n            loadScriptsAndInit();\r\n            </script>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n\r\n          </div>\r\n\r\n          </form>";
echo json_encode(["content" => $return, "title" => "User specific services"]);