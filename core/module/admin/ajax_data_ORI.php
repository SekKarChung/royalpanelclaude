

<?php
// admin/ajax_data.php

// Initialize the application context
if (!defined('PATH')) {
    define('PATH', realpath(dirname(__FILE__) . '/../../..'));
}

// Load required files and autoloaders
require_once PATH . '/core/lib/autoload.php';
require_once PATH . '/int/int.php';
require_once PATH . '/core/google/vendor/autoload.php';

// Define KEY constant if not already defined (license check bypass)
if (!defined('KEY')) {
    define('KEY', true);
}

// Start session if not already started
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Check if action is provided
if (!isset($_POST["action"])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "error" => "No action specified"]);
    exit();
    }

    $action = trim($_POST["action"]);
    if (empty($action)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "error" => "Invalid action specified"]);
        exit();
    }

// Check if database connection exists
if (!isset($conn) || !$conn) {
    http_response_code(500);
    echo json_encode(["status" => "error", "error" => "Database connection not available"]);
    exit();
}

// Check if KEY is defined
if (!defined('KEY') || !KEY) {
    $return = "<div class=\"modal-body\"><center><h1>VOID PHP VERSION</h1></center></div>";
    echo json_encode(["content" => $return, "title" => "Error"]);
    exit();
}

// Get languages
$languages = $conn->prepare("SELECT * FROM languages WHERE language_type=:type");
$languages->execute(["type" => 2]);
$languages = $languages->fetchAll(PDO::FETCH_ASSOC);
if ($action == "providers_list") {
    $smmapi = new SMMApi();
    $provider = $_POST["provider"];
    $api = $conn->prepare("SELECT * FROM service_api WHERE id=:id");
    $api->execute(["id" => $provider]);
    $api = $api->fetch(PDO::FETCH_ASSOC);
    if ($api["api_type"] == 3) {
    echo "<div class=\"service-mode__block\">\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>Service</label>\r\n\r\n            <input class=\"form-control\" name=\"service\" placeholder=\"Enter Service ID\">\r\n\r\n          </div>\r\n\r\n        </div>";
    } else {
        if ($api["api_type"] == 1) {
            // call provider API and defensively handle errors or empty responses
            $providerServices = null;
            $providerError = '';
            try {
                $providerServices = $smmapi->action(['key' => $api["api_key"], 'action' => 'services'], $api["api_url"]);
            } catch (Exception $e) {
                $providerError = $e->getMessage();
            }

            // If API returned an error message as string/array/object, try to extract it
            if (!$providerError) {
                if (is_string($providerServices) && trim($providerServices) !== '') {
                    $providerError = $providerServices;
                } elseif (is_array($providerServices) && isset($providerServices['error'])) {
                    $providerError = $providerServices['error'];
                } elseif (is_object($providerServices) && (isset($providerServices->error) || isset($providerServices->message))) {
                    $providerError = isset($providerServices->error) ? $providerServices->error : $providerServices->message;
                }
            }

            // Categorize error types for better user messaging
            $errorType = '';
            if ($providerError) {
                $errorLower = strtolower($providerError);
                if (strpos($errorLower, 'invalid') !== false || strpos($errorLower, 'unauthorized') !== false ||
                    strpos($errorLower, 'key') !== false || strpos($errorLower, 'auth') !== false) {
                    $errorType = 'invalid_key';
                } elseif (strpos($errorLower, 'timeout') !== false || strpos($errorLower, 'connection') !== false ||
                         strpos($errorLower, 'network') !== false) {
                    $errorType = 'network';
                } else {
                    $errorType = 'api_error';
                }
            }

            // Build HTML: if services is iterable and non-empty, render select, otherwise show friendly alert
            if (!$providerError && !empty($providerServices) && (is_array($providerServices) || is_object($providerServices))) {
                echo "<div class=\"service-mode__block\">\r\n\r\n          <div class=\"form-group\">\r\n\r\n          <label>Service</label>\r\n\r\n            <select class=\"form-control\" name=\"service\">";
                foreach ($providerServices as $service) {
                    $selected = ($serviceInfo['api_service'] == $service->service) ? "selected" : "";
                    $name = isset($service->name) ? $service->name : '';
                    $rate = isset($service->rate) ? $service->rate : '';
                    echo "<option value=\"" . htmlspecialchars($service->service) . "\" {$selected}>" . htmlspecialchars($service->service) . " - " . htmlspecialchars($name) . " - " . htmlspecialchars($rate) . "</option>";
                }
                echo "</select>\r\n\r\n          </div>\r\n\r\n        </div>";
            } else {
                // Provide a disabled select to preserve UI shape and an inline error message
                $friendlyMessage = 'Unable to load services from provider. ';

                if ($errorType === 'invalid_key') {
                    $friendlyMessage .= 'The API key appears to be invalid or expired. Please check your provider API key settings.';
                } elseif ($errorType === 'network') {
                    $friendlyMessage .= 'Network connection issue. Please try again or check your internet connection.';
                } elseif ($errorType === 'api_error' && $providerError) {
                    $friendlyMessage .= 'Provider returned an error: ' . htmlspecialchars($providerError);
                } else {
                    $friendlyMessage .= 'No services available. Please verify the provider API key and settings.';
                }

                echo "<div class=\"service-mode__block\">\r\n  <div class=\"form-group\">\r\n    <label>Services</label>\r\n    <select class=\"form-control\" disabled name=\"service\">\r\n      <option value=\"\">No services available</option>\r\n    </select>\r\n    <div class=\"alert alert-danger mt-2\">" . $friendlyMessage . "</div>\r\n  </div>\r\n</div>";
            }
        }
    }
    unset($_SESSION["data"]);
} else {
    if ($action == "paymentmethod-sortable") {
        $list = $_POST["methods"];
        foreach ($list as $method) {
            $update = $conn->prepare("UPDATE payment_methods SET method_line=:line WHERE id=:id ");
            $update->execute(["id" => $method["id"], "line" => $method["line"]]);
        }
    } else {
        if ($action == "service-sortable") {
            $list = $_POST["services"];
            foreach ($list as $service) {
                $id = explode("-", $service["id"]);
                if (count($id) >= 2) {
                    $update = $conn->prepare("UPDATE services SET service_line=:line WHERE service_id=:id ");
                    $update->execute(["id" => $id[1], "line" => $service["line"]]);
                }
            }
        } else {
            if ($action == "category-sortable") {
                $list = $_POST["categories"];
                foreach ($list as $category) {
                    $update = $conn->prepare("UPDATE categories SET category_line=:line WHERE category_id=:id ");
                    $update->execute(["id" => $category["id"], "line" => $category["line"]]);
                }
            } else {
                if ($action == "secret_user") {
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
                } else {
                    if ($action == "new_user") {
                        $return = "<form class=\"form\" action=\"" . site_url("admin/clients/new") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n";
                        if ($settings["name_secret"] == 1) {
                            $return .= "<div style=\"display: none;\">";
                        }
                        $return .= " \r\n          <div class=\"form-group\">\r\n\r\n            <label class=\"form-group__service-name\"> Name</label>\r\n\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"\">\r\n\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label class=\"form-group__service-name\"> Last name</label>\r\n\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"\">\r\n\r\n          </div>";
                        if ($settings["name_secret"] == 1) {
                            $return .= "</div>";
                        }
                        $return .= "  \r\n\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>Username</label>\r\n\r\n            <input type=\"text\" name=\"username\" class=\"form-control\" value=\"\">\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label> E-mail</label>\r\n\r\n            <input type=\"text\" name=\"email\" value=\"\" class=\"form-control\">\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>Password</label>\r\n\r\n            <div class=\"input-group\">\r\n\r\n              <input type=\"text\" class=\"form-control\" name=\"password\" value=\"\" id=\"user_password\">\r\n\r\n              <span class=\"input-group-btn\">\r\n\r\n                <button class=\"btn btn-default\" onclick=\"UserPassword()\" type=\"button\">\r\n\r\n                <span class=\"fa fa-random\" data-toggle=\"tooltip\" data-placement=\"bottom\" title=\"\" aria-hidden=\"true\" data-original-title=\"Create Password\"></span></button>\r\n\r\n              </span>\r\n\r\n            </div>\r\n\r\n          </div>";
                        if ($settings["skype_area"] == 1) {
                            $return .= "<div style=\"display: none;\">";
                        }
                        $return .= " \r\n          <div class=\"form-group\">\r\n\r\n            <label>Phone Number</label>\r\n\r\n            <input type=\"text\" name=\"telephone\" class=\"form-control\" value=\"\">\r\n\r\n          </div>";
                        if ($settings["skype_area"] == 1) {
                            $return .= "</div>";
                        }
                        $return .= " \r\n\r\n          <div class=\"service-mode__block\">\r\n\r\n            <div class=\"form-group\">\r\n\r\n            <label>Debt use</label>\r\n\r\n              <select class=\"form-control\" id=\"debit\" name=\"balance_type\">\r\n\r\n                    <option value=\"2\">Closed</option>\r\n\r\n                    <option value=\"1\">Active</option>\r\n\r\n                </select>\r\n\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"form-group\" id=\"debit_limit\">\r\n\r\n            <label>Max Debt Amount</label>\r\n\r\n            <input type=\"text\" name=\"debit_limit\" class=\"form-control\" value=\"\">\r\n\r\n          </div>";
                        if ($user["access"]["admins"] == 0) {
                            $return .= "<div style=\"display: none;\">";
                        }
                        $return .= "       <div class=\"service-mode__block\">\r\n\r\n            <div class=\"form-group\">\r\n\r\n            <label>Is he authorized?</label>\r\n\r\n              <select class=\"form-control\" id=\"limit\" name=\"access[admin_access]\">\r\n\r\n                    <option value=\"0\" selected>No</option>\r\n\r\n                    <option value=\"1\">Yes</option>\r\n\r\n                </select>\r\n\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n\r\n          <div class=\"service-mode__block\">\r\n\r\n            <div class=\"form-group\" id=\"admin_limit\">\r\n\r\n            <label>powers</label>\r\n\r\n              <div class=\"form-group\">\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[users]\"  value=\"0\"> Users\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[orders]\"  value=\"0\"> Orders\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[subscriptions]\"  value=\"0\"> Subscriptions\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[dripfeed]\"  value=\"0\"> Drip-feed\r\n\r\n                  </label>\r\n\r\n                     \r\n                  <label class=\"checkbox-inline\">\r\n\r\n                  <input type=\"checkbox\" class=\"access\" name=\"access[tasks]\"  value=\"0\"> Tasks\r\n\r\n                </label>\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[services]\"  value=\"0\"> Services\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[payments]\"  value=\"0\"> Payments\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[tickets]\"  value=\"0\"> Destek\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[reports]\"  value=\"0\"> Statistics\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[general_settings]\"  value=\"0\"> Settings\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[pages]\"  value=\"0\"> Pages\r\n\r\n                  </label>\r\n                  \r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[child_panels]\"  value=\"0\"> Child Panels\r\n\r\n                  </label>\r\n                  \r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[blog]\"  value=\"0\"> Blog\r\n\r\n                  </label>     <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[seo]\"  value=\"0\"> Seo Settings\r\n\r\n                  </label>\r\n                  \r\n                               <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[menu]\"  value=\"0\"> Menu Settings\r\n\r\n                  </label>\r\n                  \r\n                               <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[license]\"  value=\"0\"> License Information\r\n\r\n                  </label>\r\n                            \r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[subject]\"  value=\"0\"> Subject Headings\r\n\r\n                  </label>\r\n     \r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[payments_settings]\"  value=\"0\"> Payment methods\r\n\r\n                    </label>  \r\n  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[bank_accounts]\"  value=\"0\"> Bank Accounts\r\n\r\n                    </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[payments_bonus]\"  value=\"0\"> Payment Bonuses\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[alert_settings]\"  value=\"0\"> Notification Settings\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[providers]\"  value=\"0\"> Providers\r\n\r\n                  </label>\r\n                  \r\n                          <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[modules]\"  value=\"0\"> Modules\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[themes]\"  value=\"0\"> Theme Settings\r\n\r\n                  </label>\r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[language]\"  value=\"0\"> Language settings\r\n\r\n                  </label>\r\n\r\n             \r\n\r\n\r\n\r\n                        <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[logs]\"  value=\"0\"> Loglar</label>\r\n\r\n                    \r\n\r\n                  <label class=\"checkbox-inline\">\r\n\r\n                    <input type=\"checkbox\" class=\"access\" name=\"access[admins]\"  value=\"0\"> Authorization Editing\r\n\r\n                  </label>\r\n\r\n              </div>";
                        if ($user["access"]["admins"] == 0) {
                            $return .= "</div>";
                        }
                        $return .= "\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n\r\n\r\n\r\n        </div>\r\n\r\n\r\n\r\n          <div class=\"modal-footer\">\r\n\r\n            <button type=\"submit\" class=\"btn btn-primary\">Approve</button>\r\n\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n\r\n          </div>\r\n\r\n          </form>\r\n\r\n          <script>\r\n\r\n            var type = \$(\"#debit\").val();\r\n\r\n            if( type == 2 ){\r\n\r\n              \$(\"#debit_limit\").hide();\r\n\r\n            } else{\r\n\r\n              \$(\"#debit_limit\").show();\r\n\r\n            }\r\n\r\n            \$(\"#debit\").change(function(){\r\n\r\n              var type = \$(this).val();\r\n\r\n                if( type == 2 ){\r\n\r\n                  \$(\"#debit_limit\").hide();\r\n\r\n                } else{\r\n\r\n                  \$(\"#debit_limit\").show();\r\n\r\n                }\r\n\r\n            });\r\n\r\n            var type = \$(\"#limit\").val();\r\n\r\n            if( type == 0 ){\r\n\r\n              \$(\"#admin_limit\").hide();\r\n\r\n            } else{\r\n\r\n              \$(\"#admin_limit\").show();\r\n\r\n            }\r\n\r\n            \$(\"#limit\").change(function(){\r\n\r\n              var type = \$(this).val();\r\n\r\n                if( type == 0 ){\r\n\r\n                  \$(\"#admin_limit\").hide();\r\n\r\n                } else{\r\n\r\n                  \$(\"#admin_limit\").show();\r\n\r\n                }\r\n\r\n            });\r\n\r\n          </script>";
                        echo json_encode(["content" => $return, "title" => "create new user"]);
                    } else {
                        if ($action == "edit_user") {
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
                        } else {
                            if ($action == "pass_user") {
                                $id = $_POST["id"];
                                $user = $conn->prepare("SELECT * FROM clients WHERE client_id=:id ");
                                $user->execute(["id" => $id]);
                                $user = $user->fetch(PDO::FETCH_ASSOC);
                                $return = "<form class=\"form\" action=\"" . site_url("admin/clients/pass/" . $user["username"]) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n\r\n\r\n          <div class=\"form-group\">\r\n\r\n            <label>new password</label>\r\n\r\n            <div class=\"input-group\">\r\n\r\n              <input type=\"text\" class=\"form-control\" name=\"password\" value=\"\" id=\"user_password\">\r\n\r\n              <span class=\"input-group-btn\">\r\n\r\n                <button class=\"btn btn-default\" onclick=\"UserPassword()\" type=\"button\">\r\n\r\n                <span class=\"fa fa-random\" data-toggle=\"tooltip\" data-placement=\"bottom\" title=\"\" aria-hidden=\"true\" data-original-title=\"Create Password\"></span></button>\r\n\r\n              </span>\r\n\r\n            </div>\r\n\r\n          </div>\r\n\r\n\r\n\r\n        </div>\r\n\r\n\r\n\r\n          <div class=\"modal-footer\">\r\n\r\n            <button type=\"submit\" class=\"btn btn-primary\">Approve</button>\r\n\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n\r\n          </div>\r\n\r\n          </form>";
                                echo json_encode(["content" => $return, "title" => "Edit Password"]);
                            } else {
                                if ($action == "alert_user") {
                                    $return = "<form class=\"form\" action=\"" . site_url("admin/clients/alert") . "\" method=\"post\" data-xhr=\"true\">

        <div class=\"modal-body\">

          <div class=\"service-mode__block\">

            <div class=\"form-group\">

            <label>Member to Notify</label>

              <select class=\"form-control\" id=\"user_type\" name=\"user_type\">

                    <option value=\"all\">All members</option>

                    <option value=\"secret\">Exclusive</option>

                </select>

            </div>

          </div>

          <div class=\"form-group\" id=\"usernameRow\" style=\"display:none\">

            <label>Username</label>

            <input type=\"text\" name=\"username\" class=\"form-control\" value=\"\">

          </div>

          <div class=\"service-mode__block\">

            <div class=\"form-group\">

            <label>Notification Type</label>

              <select class=\"form-control\" id=\"alert_type\" name=\"alert_type\">

                    <option value=\"email\">E-mail</option>

                    <option value=\"sms\">SMS</option>

                </select>

            </div>

          </div>



          <div id=\"emailSection\">

            <div class=\"form-group\">

              <label>Email Header</label>

              <input type=\"text\" name=\"subject\" class=\"form-control\" value=\"\">

            </div>

          </div>



          <div class=\"form-group\" id=\"message_block\">

            <label>Notification Message</label>

            <textarea name=\"message\" class=\"form-control\" rows=\"5\"></textarea>

          </div>

        </div>

        <script type=\"text/javascript\">
          function syncUsernameRow(){
            var type = $('#user_type').val();
            if (type === 'secret') { $('#usernameRow').show(); } else { $('#usernameRow').hide(); }
          }
          function syncEmailSection(){
            var t = $('#alert_type').val();
            if (t === 'email') { $('#emailSection').show(); } else { $('#emailSection').hide(); }
          }
          $(document).on('change', '#user_type', syncUsernameRow);
          $(document).on('change', '#alert_type', syncEmailSection);
          $(function(){ syncUsernameRow(); syncEmailSection(); });
        </script>
          <div class=\"modal-footer\">
            <button type=\"submit\" class=\"btn btn-primary\">Notify users</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
          </div>
          </form>";
                                    echo json_encode(["content" => $return, "title" => "Notification to users"]);
}elseif ($action == "new_service") {

ini_set('display_errors', 0);
error_reporting(0);
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

// Fetch categories & providers
$stmt = $conn->prepare("SELECT * FROM categories ORDER BY category_line");
$stmt->execute();
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->prepare("SELECT * FROM service_api");
$stmt->execute();
$providers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Default currency (symbol used in UI)
$currencyRow = $conn->prepare("SELECT * FROM currency WHERE `default` = '1'");
$currencyRow->execute();
$defaultCurrency = $currencyRow->fetch(PDO::FETCH_ASSOC);
if (!$defaultCurrency && isset($settings['site_currency'])) {
    $defaultCurrency = [
    'name'   => abcus('id', $settings['site_currency'], 'name'),
    'symbol' => abcus('id', $settings['site_currency'], 'symbol'),
];
}
$siteSymbol = $defaultCurrency['symbol'] ?? ($defaultCurrency['name'] ?? '');

// Default language code for name[lang]
$defaultLangCode = null;
if (!empty($languages)) {
    foreach ($languages as $lg) {
        if (!empty($lg['default_language'])) { $defaultLangCode = $lg['language_code']; break; }
    }
    if ($defaultLangCode === null) { $defaultLangCode = $languages[0]['language_code']; }
} else {
    $defaultLangCode = 'en';
}

$title     = "Add new service";
$actionUrl = site_url("admin/services/new-service");

// Price card defaults (manual visible, auto hidden)
$manualDisplay = '';
$autoDisplay   = 'display:none';

$return  = "<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" data-xhr=\"true\" id=\"newServiceForm\" novalidate>
    <div class=\"modal-body\">

        <div id=\"clientError\" class=\"alert alert-danger\" role=\"alert\" style=\"display:none;\"></div>

    <div class=\"form-group\">
            <label for=\"svcName\">Service Name</label>
            <input type=\"text\" class=\"form-control\" id=\"svcName\" name=\"_svcNameShim\" value=\"\" required>
    </div>

<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Service Category</label>
                <select class=\"form-control\" id=\"category\" name=\"category\" required data-placeholder=\"Choose a category\">
                    <option value=\"\"></option>
                    <option value=\"0\">Please select category..</option>";
    foreach ($categories as $category) {
    $return .= "<option value=\"{$category['category_id']}\">{$category['category_name']}</option>";
    }
$return .= "      </select>
            </div>
        </div>

        <div class=\"service-mode__wrapper\">

            <div class=\"service-mode__block\">
                <div class=\"form-group\">
                    <label>Service Type</label>
                    <select class=\"form-control\" id=\"package\" name=\"package\" required>
                        <option value=\"1\" selected>Services</option>
                        <option value=\"2\">Package</option>
                        <option value=\"3\">Special Comment</option>
                        <option value=\"4\">Package Comment</option>
                    </select>
                </div>
            </div>

            <div class=\"service-mode__block\">
                <div class=\"form-group\">
                    <label>Mode</label>
                    <select class=\"form-control\" id=\"serviceMode\" name=\"mode\" required>
                        <option value=\"1\" selected>Manuel</option>
                        <option value=\"2\">Automatic (API)</option>
                    </select>
                </div>
            </div>

            <!-- Automatic mode area -->
            <div id=\"autoMode\" style=\"display:none;\">
                <div class=\"service-mode__block\">
                    <div class=\"form-group\">
                        <label>Service Provider</label>
                        <select class=\"form-control\" name=\"provider\" id=\"provider\" data-placeholder=\"Choose a provider\">
                            <option value=\"\"></option>
                            <option value=\"0\">Select service provider...</option>";
    foreach ($providers as $provider) {
    $return .= "<option value=\"{$provider['id']}\">{$provider['api_name']}</option>";
    }
$return .= "              </select>
                    </div>
                </div>

                <!-- Provider Services placeholder (spinner select while loading) -->
                <div id=\"provider_service\" style=\"display:none;\"></div>

                <!-- Dripfeed + Refill/Cancel (capability-locked) -->
                <div class=\"service-mode__block\">
                    <div class=\"form-group\">
                        <label>Dripfeed</label>
                        <select class=\"form-control\" id=\"dripfeed\" name=\"dripfeed\">
                            <option value=\"1\">Passive</option>
                            <option value=\"2\">Active</option>
                        </select>
                    </div>
                </div>

                <div class=\"row\">
                    <div class=\"col-sm-6\">
                        <div class=\"form-group\">
                            <label>Refill</label>
                            <select class=\"form-control\" id=\"refillSelect\" name=\"refill_type\">
                                <option value=\"1\" selected>Disabled</option>
                                <option value=\"2\">Enabled</option>
                            </select>
                            <p class=\"help-block\" id=\"refillHint\"></p>
                        </div>
                    </div>
                    <div class=\"col-sm-6\">
                        <div class=\"form-group\">
                            <label>Cancel</label>
                            <select class=\"form-control\" id=\"cancelSelect\" name=\"cancel_type\">
                                <option value=\"1\" selected>Disabled</option>
                                <option value=\"2\">Enabled</option>
                            </select>
                            <p class=\"help-block\" id=\"cancelHint\"></p>
                        </div>
                    </div>
                </div>
            </div><!-- /#autoMode -->

        </div><!-- /.service-mode__wrapper -->

        <!-- ===== PRICE CARD ===== -->
        <div class=\"form-group price-card\">
                <label class=\"form-group__service-name\">Rate per 1000</label>

                <div class=\"d-flex flex-nowrap align-items-end gap-3 price-row\">

                <!-- Manual input (visible when Auto Price is OFF, and in Manual mode) -->
                    <div class=\"flex-fill price-column\" id=\"priceManualWrap\" style=\"{$manualDisplay}\">
                        <label class=\"price-label\">Rate per 1000</label>
                        <div class=\"input-wrapper\">
                            <span class=\"input-icon\"><i class=\"fa fa-dollar-sign\"></i></span>
                        <input type=\"text\" class=\"form-control price-input\" id=\"priceInput\" name=\"price\" value=\"\" placeholder=\"0.0000\">
                        </div>
                    <!-- Provider converted rate (only shown in API mode) -->
                    <div class=\"converted-price\" id=\"providerConvertedManual\" style=\"display:none;\">&nbsp;</div>
                    </div>

                <!-- Auto pricing trio (only in API mode and when Auto Price is ON) -->
                    <div id=\"priceAutoWrap\" class=\"d-flex gap-3\" style=\"flex: 3; {$autoDisplay}\">
                        <div class=\"flex-fill price-column\">
                            <label class=\"price-label\">Fixed, 1.00</label>
                            <div class=\"input-wrapper\">
                                <span class=\"input-icon\"><i class=\"fa fa-plus\"></i></span>
                            <input type=\"text\" class=\"form-control price-input\" id=\"fixedAmountInput\" name=\"fix_amount_increment\" value=\"\" placeholder=\"0.0000\">
                            </div>
                            <small class=\"text-muted hint-text\">Amount to add per 1000 units</small>
                        </div>

                        <div class=\"flex-fill price-column\">
                            <label class=\"price-label\">Percent, %</label>
                            <div class=\"input-wrapper\">
                                <span class=\"input-icon\"><i class=\"fa fa-percent\"></i></span>
                            <input type=\"number\" class=\"form-control price-input\" id=\"percentInput\" name=\"percentage_increment\" value=\"\" placeholder=\"0\" min=\"0\" step=\"1\">
                            </div>
                            <small class=\"text-muted hint-text\">Percentage markup</small>
                        </div>

                        <div class=\"flex-fill price-column\">
                        <label class=\"price-label\">Calculated Price</label>
                            <div class=\"calculated-price-display\">
                                <div class=\"price-value\">
                                    <span class=\"currency-symbol\">{$siteSymbol}</span>
                                <strong id=\"calculatedPriceDisplay\">0.00</strong>
                            </div>
                            <div class=\"converted-price\" id=\"providerConvertedAuto\" style=\"display:none;\">&nbsp;</div>
                            <input type=\"hidden\" id=\"calculatedPrice\" name=\"calculated_price\" value=\"\">
                            </div>

                        <input type=\"hidden\" id=\"priceApiInput\" name=\"price_api\" value=\"\">
                        </div>
                    </div>

                <!-- Auto Price toggle (API mode + service selected only) -->
                <div class=\"toggle-column auto-only\" id=\"autoPriceToggleWrap\" style=\"display:none;\">
                        <label class=\"toggle-label\">Auto Price</label>
                        <label class=\"modern-switch\">
                        <input id=\"priceCheckbox\" type=\"checkbox\" name=\"auto_price\">
                            <span class=\"switch-slider\"></span>
                        </label>
                    </div>

                </div>
        </div>

        <!-- Min/Max block -->
            <div class=\"row\">
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Minimum order</label>
                <div id=\"minText\" class=\"form-group__provider-value auto-provider\" style=\"padding:11px;margin-left:4px; display:none;\">-</div>
                    <div class=\"form-group\">
                    <div class=\"input-group\" id=\"minGroup\">
                        <input type=\"number\" id=\"minPriceInput\" class=\"form-control\" name=\"min\" value=\"\">
                        <div class=\"input-group-addon auto-switch\" style=\"display:none;\">
                            <label class=\"switch\">
                                <input id=\"minPriceCheckbox\" type=\"checkbox\" name=\"auto_min\">
                                <span class=\"slider round\"></span>
                            </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Maximum order</label>
                <div id=\"maxText\" class=\"form-group__provider-value auto-provider\" style=\"padding:11px;margin-left:4px; display:none;\">-</div>
                    <div class=\"form-group\">
                    <div class=\"input-group\" id=\"maxGroup\">
                        <input type=\"number\" id=\"maxPriceInput\" class=\"form-control\" name=\"max\" value=\"\">
                        <div class=\"input-group-addon auto-switch\" style=\"display:none;\">
                            <label class=\"switch\">
                                <input id=\"maxPriceCheckbox\" type=\"checkbox\" name=\"auto_max\">
                                <span class=\"slider round\"></span>
                            </label>
                            </div>
                        </div>
                    </div>
                </div>
        </div>

        <hr>

        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Order Link <small>(Shown on the new order page)</small></label>
                <select class=\"form-control\" id=\"want_username\" name=\"want_username\">
                    <option value=\"1\" selected>Link</option>
                    <option value=\"2\">Username</option>
                </select>
            </div>
        </div>

        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Personal Service <small>(Only the people you choose can see it)</small></label>
                <select class=\"form-control\" id=\"secret\" name=\"secret\">
                    <option value=\"2\" selected>No</option>
                    <option value=\"1\">Yes</option>
                </select>
            </div>
        </div>

        <div class=\"form-group\">
            <label>Deny link duplicates</label>
            <select class=\"form-control\" id=\"deny_duplicates\" name=\"deny_duplicates\">
                <option value=\"0\" selected>No</option>
                <option value=\"1\">Yes</option>
            </select>
        </div>

        <div class=\"row\">
            <div class=\"col-md-6 form-group\">
                <label>Increment</label>
                <input type=\"number\" class=\"form-control\" id=\"qty_increment\" name=\"qty_increment\" min=\"1\" step=\"1\">
            </div>
            <div class=\"col-md-6 form-group\">
                <label>Overflow, %</label>
                <input type=\"number\" class=\"form-control\" id=\"overflow_pct\" name=\"overflow_pct\" min=\"0\" step=\"0.01\" placeholder=\"0.00\">
            </div>
        </div>

        <!-- Hidden defaults to satisfy server validation -->
        <input type=\"hidden\" name=\"speed\" value=\"3\">
        <input type=\"hidden\" name=\"start_count\" value=\"none\">
        <input type=\"hidden\" name=\"instagram_private\" value=\"2\">

        <div id=\"refill_day\" class=\"form-group\">
          <label>Refill Maximum Day/Hour <small>(minimum 1)</small></label>
          <input type=\"number\" class=\"form-control\" id=\"refill_time\" name=\"refill_time\" value=\"1\" min=\"1\" step=\"1\" required>
        </div>

    </div><!-- /.modal-body -->

        <div class=\"modal-footer\">
        <button type=\"submit\" class=\"btn btn-primary\">Add new service</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
        </div>
        </form>";

/* ===== CSS ===== */
    $return .= <<<CSS
        <style>
/* Select2 styles */
.select2-container {
  box-sizing: border-box;
  display: inline-block;
  margin: 0;
  position: relative;
  vertical-align: middle;
  width: 100% !important;
}
.select2-container .select2-selection--single {
  height: 60px;
  background:#fff; 
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
  padding: .5rem 1.25rem;
  font-size: 1.3rem;
}
span.select2-selection {
  height: 45px !important;
}
.select2-container--default .select2-selection--single .select2-selection__rendered {
  line-height: 48px;
}
.select2-container--default .select2-selection--single .select2-selection__arrow {
  height: 58px;
  right: 10px;
}
.select2-dropdown {
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
  min-height: 100px;
}
.select2-search--dropdown .select2-search__field {
  padding: 8px 12px;
  border: 1px solid var(--border);
                border-radius: 6px;
}
.select2-container--default .select2-results__option--highlighted[aria-selected] {
  background-color: var(--primary);
}
.select2-results__options {
  max-height: 300px !important;
  overflow-y: auto;
}
.select2-results__option {
  padding: 8px 12px;
  font-size: 14px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
:root {
    --primary: hsl(245 59% 55%);
    --primary-hover: hsl(245 59% 45%);
    --background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    --border: hsl(214 32% 91%);
    --text-primary: hsl(222 47% 11%);
    --radius-md: 0.75rem;
}
input#minPriceInput,input#maxPriceInput{min-width:580px;}
.modal-body { background: var(--background); padding: 2rem !important; }
.form-control { background:#fff; border: 2px solid var(--border); border-radius: var(--radius-md); padding: .875rem 1.25rem; font-size: 1.3rem; height:50px; }
.form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 4px hsl(245 59% 55% / 0.15); }
.form-group label { font-weight: 600; color: var(--text-primary); margin-bottom: .75rem; display:flex; align-items:center; gap:.5rem; }

/* price-card */
.price-card{ background:linear-gradient(145deg,#fff,#f5f8ff); border-radius:12px; padding:20px; border:1px solid rgba(230,236,245,.8); margin-bottom:25px; position:relative; overflow:hidden; }
.price-card::before{ content:''; position:absolute; top:0; left:0; width:100%; height:4px; background:linear-gradient(90deg,#4776E6,#8E54E9); }
.form-group__service-name{ font-weight:700; margin-bottom:1.25rem; display:block; color:#2d3748; position:relative; padding-left:12px; }
.form-group__service-name::before{ content:''; position:absolute; left:0; top:50%; transform:translateY(-50%); width:4px; height:18px; background:linear-gradient(180deg,#4776E6,#8E54E9); border-radius:2px; }
.price-row{ display:flex; flex-wrap:nowrap; align-items:flex-end; gap:16px; margin-top:.5rem; }
.price-column{ flex:1; min-width:0; position:relative; }
.price-label{ font-weight:600; margin-bottom:8px; display:block; font-size:1.3rem; color:#4a5568; }
.input-wrapper{ position:relative; display:flex; align-items:center; }
.input-icon{ position:absolute; left:12px; color:#718096; z-index:2; }
.price-input{ border-radius:8px; padding:10px 10px 10px 35px; height:45px; border:1px solid #e2e8f0; background:#fff; width:100%; }
.price-input:focus{ border-color:#4776E6; box-shadow:0 0 0 3px rgba(71,118,230,.15); outline:none; }
.calculated-price-display{ background:linear-gradient(145deg,#f8fafc,#fff); border:1px solid #e2e8f0; border-radius:8px; padding:10px 15px; height:45px; display:flex; flex-direction:column; justify-content:center; align-items:center; box-sizing:border-box; }
.price-value{ display:flex; align-items:baseline; justify-content:center; line-height:1; }
.converted-price{ font-size:1rem; color:#718096; margin-top:6px; text-align:center; }

/* modern switch + knob */
.modern-switch{ position:relative; display:inline-block; width:42px; height:24px; }
.modern-switch input{ position:absolute; opacity:0; width:0; height:0; }
.switch-slider{ position:absolute; inset:0; cursor:pointer; background:#cbd5e0; border-radius:9999px; transition:.25s; box-shadow:inset 0 0 5px rgba(0,0,0,.1); }
.switch-slider:before{ content:''; position:absolute; width:18px; height:18px; left:3px; top:3px; background:#fff; border-radius:9999px; box-shadow:0 2px 5px rgba(0,0,0,.2); transition:.25s; display:block; }
.modern-switch input:checked + .switch-slider{ background:linear-gradient(90deg,#4776E6,#8E54E9); }
.modern-switch input:checked + .switch-slider:before{ transform:translateX(18px); }

/* Services spinner look */
.service-select.is-loading{
  background-image:
    radial-gradient(circle at center, rgba(0,0,0,.25) 15%, rgba(0,0,0,0) 16%),
    radial-gradient(circle at center, rgba(0,0,0,.25) 15%, rgba(0,0,0,0) 16%);
  background-size:8px 8px, 8px 8px;
  background-position:calc(100% - 1.25rem) 50%, calc(100% - 1.75rem) 50%;
  background-repeat:no-repeat; padding-right:2.5rem;
}

/* Better inputs when no slider is visible */
#minGroup.no-switch .form-control,
#maxGroup.no-switch .form-control{ border-top-right-radius: var(--radius-md) !important; border-bottom-right-radius: var(--radius-md) !important; }
#minGroup .auto-switch[style*=\"display:none\"], #maxGroup .auto-switch[style*=\"display:none\"]{ display:none !important; }

.alert{ border:1px solid #f5c2c7; background:#f8d7da; color:#842029; padding:10px 12px; border-radius:8px; }

@media (max-width: 768px){
  .price-row{ flex-wrap:wrap; }
  .price-column, .toggle-column{ flex:0 0 100%; margin-bottom:15px; }
}
</style>
CSS;

$capsUrl = site_url("admin/services/provider-capabilities");
$baseUrl = rtrim(site_url(), '/').'/';

/* ===== JS ===== */
$return .= "<!-- Include Select2 from CDN -->
<link href=\"https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css\" rel=\"stylesheet\" />
<script src=\"https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js\"></script>
<script type=\"text/javascript\">
(function(){

  function isAutoMode(){ return $('#serviceMode').val() === '2'; }
  function hasValidSelection(){
    return isAutoMode() && $('#provider').val() && $('#provider').val() !== '0' && $('[name=\"service\"]').length && $('[name=\"service\"]').val();
  }

  // Remember user's manual toggle choices (so we don't force them back on)
  var userToggle = { price: null, min: null, max: null };

  // Build name[...] like edit_service: inject hidden multi-lang field on submit
  var form = document.getElementById('newServiceForm');
  if (form) {
    form.addEventListener('submit', function(e){
      var svcName = document.getElementById('svcName').value.trim();
      var hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = " . json_encode('name['.$defaultLangCode.']') . ";
      hidden.value = svcName;
      form.appendChild(hidden);

      // If Auto Price is ON, copy calculated price into regular price field before submit
      if ($('#priceCheckbox').is(':checked')) {
        var calc = $('#calculatedPrice').val();
        if (calc && !isNaN(parseFloat(calc))) {
          $('#priceInput').val(parseFloat(calc).toFixed(2));
        }
      }

      // Client-side validations
      var err = [];
      var category = parseInt($('#category').val() || '0', 10);
      var pkg = ($('#package').val() || '').toString();
      var mode = ($('#serviceMode').val() || '').toString();

      var minVal = $('#minPriceInput').val();
      var maxVal = $('#maxPriceInput').val();
      var priceVal = $('#priceInput').val();
      var provider = $('#provider').val();
      var service  = $('[name=\"service\"]').val();
      var refill   = $('#refill_time').val();

      if (!svcName) err.push('Service name is required.');
      if (!category) err.push('Category is required.');
      if (!pkg) err.push('Service type is required.');

      if (mode !== '1' && (!provider || provider === '0')) err.push('Service provider is required in API mode.');
      if (mode !== '1' && (!service || service === '')) err.push('Service (from provider) is required in API mode.');

      // Price positive
      var p = parseFloat(priceVal);
      if (isNaN(p) || p <= 0) {
        var calcNow = parseFloat($('#calculatedPrice').val());
        if (!isNaN(calcNow) && calcNow > 0) {
          $('#priceInput').val(calcNow.toFixed(2));
          p = calcNow;
        }
      }
      if (isNaN(p) || p <= 0) err.push('Price must be a positive number.');

      // Min / Max
      var minNum = parseFloat(minVal);
      var maxNum = parseFloat(maxVal);
      if (isNaN(minNum)) err.push('Minimum order must be numeric.');
      if (pkg !== '2' && isNaN(maxNum)) err.push('Maximum order must be numeric.');
      if (pkg !== '2' && !isNaN(minNum) && !isNaN(maxNum) && (minNum > maxNum)) err.push('Minimum cannot exceed maximum.');

      // Refill >= 1
      var r = parseInt(refill || '0', 10);
      if (isNaN(r) || r < 1) err.push('Refill maximum must be at least 1.');

      if (err.length) {
        e.preventDefault();
        $('#clientError').html(err.join('<br>')).show();
        return false;
      } else {
        $('#clientError').hide().empty();
      }
    });
  }

  // -------- Price calculator ----------
  function calculatePrice() {
    if($('#priceCheckbox').is(':checked')) {
      var basePrice    = parseFloat($('#priceApiInput').val()) || 0;
      var fixedAmount  = parseFloat($('#fixedAmountInput').val()) || 0;
      var percentValue = parseInt($('#percentInput').val()) || 0;
      var percentAmount = basePrice * (percentValue / 100);
      var totalPrice    = basePrice + fixedAmount + percentAmount;
      $('#calculatedPrice').val(totalPrice.toFixed(2));
      $('#calculatedPriceDisplay').text(totalPrice.toFixed(2));
    }
  }

  function setProviderConvertedLine(rate, currency){
    if (!isAutoMode() || !hasValidSelection()) {
      $('#providerConvertedManual, #providerConvertedAuto').hide().text('');
      return;
    }
    var text = '';
    if (rate || rate === 0) {
      text = 'Provider rate: ' + (currency ? (currency + ' ') : '') + rate;
      $('#providerConvertedManual').text(text).show();
      $('#providerConvertedAuto').text(text).show();
    } else {
      $('#providerConvertedManual, #providerConvertedAuto').hide().text('');
    }
  }

  // Sanitize & recalc
  $('#fixedAmountInput').on('change', function() {
    let v = parseFloat($(this).val());
    if (isNaN(v)) { $(this).val(''); } else { $(this).val(parseFloat(v.toFixed(4)).toString()); }
    calculatePrice();
  });
  $('#percentInput').on('keypress', function(e) { if (e.key === '.') { e.preventDefault(); return false; } });
  $('#percentInput').on('input', function() {
    this.value = this.value.replace(/[^0-9]/g, '');
    calculatePrice();
  });
  $(document).on('input', '#fixedAmountInput, #percentInput', calculatePrice);

  // Toggle Auto Price
  $('#priceCheckbox').on('change', function(){
    userToggle.price = this.checked ? 'on' : 'off';
    var manual = $('#priceManualWrap');
    var auto   = $('#priceAutoWrap');
    if (this.checked) {
      manual.hide();
      auto.show().css('display','flex');
      calculatePrice();
    } else {
      // Copy current calculated or provider base into manual input
      var calc = parseFloat($('#calculatedPrice').val());
      if (!isNaN(calc) && calc > 0) {
        $('#priceInput').val(calc.toFixed(2));
      } else {
        var base = parseFloat($('#priceApiInput').val());
        if (!isNaN(base) && base > 0) $('#priceInput').val(base.toFixed(2));
      }
      auto.hide();
      manual.show();
    }
  });

  // Min/Max checkboxes
  $('#minPriceCheckbox').on('change', function(){
    userToggle.min = this.checked ? 'on' : 'off';
    var minPriceInput = $('#minPriceInput');
    var minText = $('#minText');
    if (!this.checked) {
      minPriceInput.removeAttr('readonly');
    } else {
      minPriceInput.attr('readonly','readonly').val(minText.text());
    }
  });
  $('#maxPriceCheckbox').on('change', function(){
    userToggle.max = this.checked ? 'on' : 'off';
    var maxPriceInput = $('#maxPriceInput');
    var maxText = $('#maxText');
    if (!this.checked) {
      maxPriceInput.removeAttr('readonly');
    } else {
      maxPriceInput.attr('readonly','readonly').val(maxText.text());
    }
  });

  // Helpers to show/hide auto bits for min/max with tidy inputs
  function setMinMaxSwitchVisibility(show){
    $('.auto-provider').toggle(show);
    $('.auto-switch').toggle(show);
    $('#minGroup').toggleClass('no-switch', !show);
    $('#maxGroup').toggleClass('no-switch', !show);
  }

  function clearAutoStateCompletely(){
    // Reset remembered toggles for a new selection
    userToggle = { price: null, min: null, max: null };

    // price
    $('#autoPriceToggleWrap').hide();
    $('#priceCheckbox').prop('checked', false);
    $('#priceAutoWrap').hide();
    $('#priceManualWrap').show();
    $('#priceApiInput').val('');
    $('#calculatedPrice').val('');
    $('#calculatedPriceDisplay').text('0.00');
    $('#fixedAmountInput, #percentInput').val('');
    $('#providerConvertedManual, #providerConvertedAuto').hide().text('');

    // provider/services
    $('#provider_service').empty().hide();

    // min/max + provider values
    $('#minText, #maxText').text('-').hide();
    $('#minPriceCheckbox, #maxPriceCheckbox').prop('checked', false);
    $('#minPriceInput, #maxPriceInput').prop('readonly', false).val('');
    setMinMaxSwitchVisibility(false);
  }

  function applyModeVisibility(){
    var isAuto = isAutoMode();
    $('#autoMode').toggle(isAuto);

    if (!isAuto) {
      clearAutoStateCompletely();
      return;
    }

    // API mode: only show auto controls after provider+service chosen
    if (hasValidSelection()) {
      // Auto Price toggle shown now; default ON if user hasn't decided yet
      $('#autoPriceToggleWrap').show();
      if (userToggle.price === null) {
        $('#priceCheckbox').prop('checked', true).trigger('change');
      } else {
        $('#priceCheckbox').prop('checked', userToggle.price === 'on').trigger('change');
      }

      // Min/Max switches appear ON by default (unless user turned them off)
      setMinMaxSwitchVisibility(true);

      if (userToggle.min === null) { $('#minPriceCheckbox').prop('checked', true).trigger('change'); }
      else { $('#minPriceCheckbox').prop('checked', userToggle.min === 'on').trigger('change'); }

      if (userToggle.max === null) { $('#maxPriceCheckbox').prop('checked', true).trigger('change'); }
      else { $('#maxPriceCheckbox').prop('checked', userToggle.max === 'on').trigger('change'); }
    } else {
      $('#autoPriceToggleWrap').hide();
      $('#priceCheckbox').prop('checked', false).trigger('change');
      setMinMaxSwitchVisibility(false);
      $('#minText, #maxText').hide().text('-');
    }
  }

  $(document).on('change', '#serviceMode', applyModeVisibility);
  $(document).ready(applyModeVisibility);

  // ---------- Provider → Load services (with spinner select inside) ----------
  function showServiceSpinner() {
    var spinnerHTML = ''
      + '<div class=\"service-mode__block\">'
      + '  <div class=\"form-group\">'
      + '    <label>Services</label>'
      + '    <select class=\"form-control service-select is-loading\" disabled>'
      + '      <option>Loading services…</option>'
      + '    </select>'
      + '  </div>'
      + '</div>';
    $('#provider_service').html(spinnerHTML).show();
  }

  function fetchProviderServices(providerId){
    showServiceSpinner();
    $.ajax({
      url: " . json_encode($baseUrl) . " + 'admin/ajax_data',
      type: 'POST',
      data: { action: 'providers_list', provider: providerId },
      dataType: 'html',
      timeout: 20000
    })
    .done(function(html){
      html = (html || '').toString();
      $('#provider_service').html(html).show();
      bindServiceChange();
      updateFromSelectedService();
      initSelect2OnService();
      checkCaps();
    })
    .fail(function(xhr, status){
      var msg = (status === 'timeout') ? 'Request timed out.' : ('HTTP ' + xhr.status + ' ' + (xhr.statusText || 'error'));
      var errHTML = '<div class=\"alert alert-danger\" role=\"alert\"><strong>Could not load services from the provider.</strong><br>' + msg + '</div>';
      $('#provider_service').html(errHTML).show();
    });
  }

  $(document).on('change', '#provider', function(){
    if (!isAutoMode()) return;
    // changing provider resets remembered user choices for the new selection
    userToggle = { price: null, min: null, max: null };

    var provider = $(this).val();
    $('#minText, #maxText').text('-').hide();
    setProviderConvertedLine(null, null);
    $('#priceApiInput').val('');
    $('#calculatedPrice').val('');
    $('#calculatedPriceDisplay').text('0.00');

    if (!provider || provider === '0') { 
      $('#provider_service').empty().hide(); 
      applyModeVisibility(); 
      return; 
    }
    // Destroy any existing select2 before fetching new services
    var serviceSelect = $('[name=\"service\"]');
    if (serviceSelect.length && $.fn.select2) {
      serviceSelect.select2('destroy');
    }
    fetchProviderServices(provider);
  });

  // ---------- Capability lockouts ----------
        function lockoutReset() {
          $('#refillSelect, #cancelSelect').prop('disabled', false).removeAttr('data-locked');
          $('#refillHint, #cancelHint').text('');
        }
  function isFalseyBool(v){ return v === false || v === 0 || v === '0' || v === 'false'; }

        function applyCaps(res) {
          if (!res || !res.success) return;

          if (isFalseyBool(res.refill)) {
            $('#refillSelect').val('1').prop('disabled', true).attr('data-locked','1');
            $('#refillHint').text('Provider does not support refill; forced to Disabled.');
          } else {
            $('#refillSelect').prop('disabled', false).removeAttr('data-locked');
            $('#refillHint').text('');
          }

          if (isFalseyBool(res.cancel)) {
            $('#cancelSelect').val('1').prop('disabled', true).attr('data-locked','1');
            $('#cancelHint').text('Provider does not support cancel; forced to Disabled.');
          } else {
            $('#cancelSelect').prop('disabled', false).removeAttr('data-locked');
            $('#cancelHint').text('');
          }

    if (typeof res.min !== 'undefined' && res.min !== null) {
      $('#minText').text(res.min).show();
      if ($('#minPriceCheckbox').is(':checked')) { $('#minPriceInput').val(res.min).attr('readonly','readonly'); }
    }
    if (typeof res.max !== 'undefined' && res.max !== null) {
      $('#maxText').text(res.max).show();
      if ($('#maxPriceCheckbox').is(':checked')) { $('#maxPriceInput').val(res.max).attr('readonly','readonly'); }
    }
    if (typeof res.rate !== 'undefined' && res.rate !== null) {
      $('#priceApiInput').val(res.rate);
      setProviderConvertedLine(res.rate, res.currency || '');
      calculatePrice();
    }

    // After capabilities fetched, ensure visibility rules are applied
    applyModeVisibility();
  }

  function checkCaps() {
    if (!isAutoMode()) { lockoutReset(); return; }
          const provider    = $('#provider').val();
          const api_service = $('[name=\"service\"]').val();

    if (!provider || !api_service || provider === '0') { lockoutReset(); return; }

          $.ajax({
      url: " . json_encode($capsUrl) . ",
            type: 'POST',
            dataType: 'json',
            data: { provider: provider, api_service: api_service },
            success: function(res){ applyCaps(res); },
            error: function(){ lockoutReset(); }
          });
        }

  // ---------- Service selection → sync rate/min/max + calc + provider line ----------
  function parseRateFromText(txt){
    if (!txt) return null;
    var parts = txt.split('-');
    if (parts.length < 2) return null;
    var cand = parts[parts.length - 1].trim();
    cand = cand.replace(/[^0-9.]/g,'');
    var f = parseFloat(cand);
    return isNaN(f) ? null : f;
  }

  function updateFromSelectedService(){
    var sel = $('[name=\"service\"]');
    if (!sel.length) { setProviderConvertedLine(null); applyModeVisibility(); return; }

    var opt = sel.find('option:selected');
    if (!opt.length) { setProviderConvertedLine(null); applyModeVisibility(); return; }

    var rate = opt.data('rate');
    var currency = opt.data('currency');
    var pmin = opt.data('min');
    var pmax = opt.data('max');

    if ((rate === undefined || rate === null || rate === '') && opt.text()) {
      var parsed = parseRateFromText(opt.text());
      if (parsed !== null) rate = parsed;
    }

    if (typeof pmin !== 'undefined' && pmin !== null && pmin !== '') { $('#minText').text(pmin).show(); }
    if (typeof pmax !== 'undefined' && pmax !== null && pmax !== '') { $('#maxText').text(pmax).show(); }

    if (typeof rate !== 'undefined' && rate !== null && rate !== '' && !isNaN(rate)) {
      $('#priceApiInput').val(rate);
      setProviderConvertedLine(rate, currency || '');
      if ($('#priceCheckbox').is(':checked')) { calculatePrice(); }
          } else {
      setProviderConvertedLine(null);
    }

    applyModeVisibility(); // this will surface the auto toggles (default ON) now that a service is chosen
  }

  // Initialize select2 on service select
  function initSelect2OnService() {
    var serviceSelect = $('[name=\"service\"]');
    if (serviceSelect.length) {
      // Destroy first if already initialized
      if ($.fn.select2) {
        try { serviceSelect.select2('destroy'); } catch(e) {}
      }
      
      // Initialize with timeout to ensure DOM is ready
             setTimeout(function() {
         serviceSelect.select2({
           placeholder: \"Choose a service\",
           allowClear: false,
           width: '100%',
           dropdownParent: $('#newServiceForm')
         });
       }, 100);
    }
  }
  
  function bindServiceChange(){
    $(document).off('change.new_service_service').on('change.new_service_service', '[name=\"service\"]', function(){
      // new service => reset manual toggle prefs for this selection
      userToggle = { price: null, min: null, max: null };
      updateFromSelectedService();
      checkCaps();
    });
    updateFromSelectedService();
  }

  $(document).on('DOMNodeInserted', '#provider_service', function(e){
    if ($(e.target).find('[name=\"service\"]').length) {
      bindServiceChange();
      initSelect2OnService();
    }
  });

  // Refill visibility
  function syncRefillVisibility(){
    var mode = $('#serviceMode').val();
    var rt = $('#refillSelect').val();
    if (mode === '2') { $('#refill_day').hide(); }
    else { if (rt === '2') $('#refill_day').show(); else $('#refill_day').hide(); }
  }
  $('#refillSelect').on('change', syncRefillVisibility);
  $('#serviceMode').on('change', syncRefillVisibility);
  $(document).ready(syncRefillVisibility);

  // Initialize all Select2 dropdowns
  function initAllSelect2Dropdowns() {
    // Category select - with timeout to ensure proper rendering
         setTimeout(function() {
       $('#category').select2({
         placeholder: \"Choose a category\",
         allowClear: false,
         width: '100%',
         dropdownParent: $('#newServiceForm')
       });
     }, 100);
    
    // Provider select - with timeout to ensure proper rendering
    setTimeout(function() {
      $('#provider').select2({
        placeholder: \"Choose a provider\",
        allowClear: false,
        width: '100%',
        dropdownParent: $('#newServiceForm')
      });
    }, 200);
    
    // Service select is handled by initSelect2OnService()
  }

  // Initial UI
  $(document).ready(function(){
    applyModeVisibility();
    initAllSelect2Dropdowns();
  });

})();
        </script>";

    echo json_encode(['content' => $return, 'title' => $title]);
}


   
elseif ($action == "edit_service") {

    // Input validation
$id = $_POST['id'] ?? null;
if (!is_numeric($id) || $id <= 0) {
    $return = ['error' => 'Invalid service ID'];
    echo json_encode(['content' => $return, 'title' => 'Error']);
    exit;
}

ini_set('display_errors', 0);
error_reporting(0);
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

// Service ID is already validated above
if (!isset($smmapi)) {
    $smmapi = new SMMApi();
}

// Define default currency safely
if (!isset($defaultCurrency)) {
    $defaultCurrency = [
        'name'   => abcus('id', $settings['site_currency'], 'name'),
        'symbol' => abcus('id', $settings['site_currency'], 'symbol'),
    ];
}

// Get the list of categories
$stmt = $conn->prepare("SELECT * FROM categories ORDER BY category_line");
if ($stmt->execute()) {
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $categories = [];
}

// Get the service info joined with its API details
$stmt = $conn->prepare("SELECT * FROM services LEFT JOIN service_api ON service_api.id = services.service_api WHERE services.service_id = :id");
if ($stmt->execute(['id' => $id])) {
    $serviceInfo = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    $serviceInfo = null;
}

if (!$serviceInfo) {
    $return = ['error' => 'Service not found or database error occurred'];
    echo json_encode(['content' => $return, 'title' => 'Error']);
    exit;
}

// Get the list of all API providers
$stmt = $conn->prepare("SELECT * FROM service_api");
$stmt->execute();
$providers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get default currency information
$currencyQuery = $conn->prepare("SELECT * FROM currency WHERE `default` = '1'");
$currencyQuery->execute();
$defaultCurrency = $currencyQuery->fetch(PDO::FETCH_ASSOC);

// Guard $defaultCurrency - ensure it has required fields
$defaultCurrency = $defaultCurrency ?? [
        'name'   => abcus('id', $settings['site_currency'], 'name'),
        'symbol' => abcus('id', $settings['site_currency'], 'symbol'),
    ];

// Decode the multi-language name
$multiName = json_decode($serviceInfo['name_lang'], true);

// Initialize the HTML output variable
$return = "";

// Check if this is a subscription service (service_package among 11,12,13,14,15)
if (in_array($serviceInfo['service_package'], ['11', '12', '13', '14', '15'])) {
    // Set the form action URL and title for subscriptions
    $actionUrl = site_url("admin/services/edit-subscription/" . $serviceInfo['service_id']);
    $title     = "Abonelik düzenle (ID: " . $serviceInfo['service_id'] . ")";
    $return   .= "<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" data-xhr=\"true\">
    <div class=\"modal-body\">
    ";

    // Show a translation toggle if more than one language is available
    $translationList = (count($languages) > 1) ? "<a class=\"other_services\"> Translations (" . (count($languages) - 1) . ") </a>" : "";
    foreach ($languages as $language) {
        $langCode = $language['language_code'];
        $langName = $language['language_name'];
        $value    = isset($multiName[$langCode]) ? htmlspecialchars($multiName[$langCode]) : "";
        // Get the default language value for the single name field
        $defaultLang = $language['default_language'] ? $langCode : null;
        if ($language['default_language']) {
            $singleNameValue = $value;
            break;
        }
    }

    $return .= "<div class=\"form-group\">
    <label for=\"svcName\">Service Name</label>
    <input type=\"text\" class=\"form-control\" id=\"svcName\" name=\"name\" value=\"{$singleNameValue}\" required>
</div>";

    // Service Category selection
    $return .= "<div class=\"service-mode__block\">
    <div class=\"form-group\">
        <label>Service Category</label>
        <select class=\"form-control\" name=\"category\" data-placeholder=\"Choose a category\">
            <option value=\"\"></option>";
    foreach ($categories as $category) {
        $selected = ($serviceInfo['category_id'] == $category['category_id']) ? "selected" : "";
        $return  .= "<option value=\"{$category['category_id']}\" {$selected}>{$category['category_name']}</option>";
    }
    $return .= "
        </select>
    </div>
</div>";

    // Subscription type (disabled)
    $return .= "<div class=\"service-mode__block\">
    <div class=\"form-group\">
        <label>Subscription Type</label>
        <select class=\"form-control\" disabled id=\"subscription_package\">";
    $subTypes = [
        '11' => 'Instagram Auto Likes - Unlimited',
        '12' => 'Instagram Auto Views - Unlimited',
        '14' => 'Instagram Auto Like - Timed',
        '15' => 'Instagram Auto Watch - Timed',
    ];
    foreach ($subTypes as $key => $label) {
        $selected = ($serviceInfo['service_package'] == $key) ? "selected" : "";
        $return  .= "<option value=\"{$key}\" {$selected}>{$label}</option>";
    }
    $return .= "
        </select>
    </div>
</div>";

    // Mode selection and API provider details (only automatic mode for subscription)
    $autoSelected = ($serviceInfo['service_api'] != 0) ? "selected" : "";
    $return .= "<div class=\"service-mode__wrapper\">
    <div class=\"service-mode__block\">
        <div class=\"form-group\">
            <label>Mode</label>
            <select class=\"form-control\" name=\"mode\" id=\"serviceMode\">
                <option value=\"2\" {$autoSelected}>Automatic (API)</option>
            </select>
        </div>
    </div>
    <div id=\"autoMode\" style=\"display: none;\">
        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Service Provider</label>
                <select class=\"form-control\" name=\"provider\" id=\"provider\" data-placeholder=\"Choose a provider\">
                    <option value=\"\"></option>";
    foreach ($providers as $provider) {
        $selected = ($serviceInfo['service_api'] == $provider['id']) ? "selected" : "";
        $return  .= "<option value=\"{$provider['id']}\" {$selected}>{$provider['api_name']}</option>";
    }
    $return .= "
                </select>
            </div>
        </div>
        <div id=\"provider_service\">";
    // Get service list from API
    $providerServices = $smmapi->action(['key' => $serviceInfo['api_key'], 'action' => 'services'], $serviceInfo['api_url']);
    if ($serviceInfo['api_type'] == 1) {
        $return .= "<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Services</label>
                <select class=\"form-control\" name=\"service\">";
        foreach ($providerServices as $service) {
            $selected = ($serviceInfo['api_service'] == $service->service) ? "selected" : "";
            $return  .= "<option value=\"{$service->service}\" {$selected}>{$service->service} - {$service->name} - {$service->rate}</option>";
        }
        $return .= "
                </select>
            </div>
        </div>";
    } else if ($serviceInfo['api_type'] == 3) {
        $return .= "<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Services</label>
                <input class=\"form-control\" value=\"{$serviceInfo['api_service']}\" name=\"service\">
            </div>
        </div>";
    }
    $return .= "</div>
    </div>
</div>";

    // Pricing section for unlimited (subscription)
    $return .= "<div id=\"unlimited\">
        <div class=\"form-group\">
        <label class=\"form-group__service-name\">Service price (1000 units)</label>
        <input type=\"text\" class=\"form-control\" name=\"price\" value=\"{$serviceInfo['service_price']}\">
        </div>
    <div class=\"row\">
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Minimum order</label>
            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"{$serviceInfo['service_min']}\">
        </div>
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Maximum order</label>
            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"{$serviceInfo['service_max']}\">
        </div>
    </div>
</div>";

    // Pricing section for limited (if applicable)
    $return .= "<div id=\"limited\">
    <div class=\"form-group\">
        <label class=\"form-group__service-name\">Service price</label>
        <input type=\"text\" class=\"form-control\" name=\"limited_price\" value=\"{$serviceInfo['service_price']}\">
    </div>
    <div class=\"row\">
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Shipment amount</label>
            <input type=\"text\" class=\"form-control\" name=\"autopost\" value=\"{$serviceInfo['service_autopost']}\">
        </div>
        <div class=\"col-md-6 form-group\">
            <label class=\"form-group__service-name\">Order amount</label>
            <input type=\"text\" class=\"form-control\" name=\"limited_min\" value=\"{$serviceInfo['service_min']}\">
        </div>
    </div>
    <div class=\"form-group\">
        <label class=\"form-group__service-name\">Package Time <small>(day)</small></label>
        <input type=\"text\" class=\"form-control\" name=\"autotime\" value=\"{$serviceInfo['service_autotime']}\">
    </div>
</div>";

    // Additional options (personal service only)
    $selectedSecretNo  = ($serviceInfo['service_secret'] == 2) ? "selected" : "";
    $selectedSecretYes = ($serviceInfo['service_secret'] == 1) ? "selected" : "";
    $return .= "<hr>
        <div class=\"service-mode__block\">
    <div class=\"form-group\">
        <label>Personal Service (Only the people you choose can see it.)</label>
        <select class=\"form-control\" name=\"secret\">
            <option value=\"2\" {$selectedSecretNo}>No</option>
            <option value=\"1\" {$selectedSecretYes}>Yes</option>
        </select>
    </div>
</div>
</div>"; // End modal-body

    // Footer buttons and closing the form
    $return .= "<div class=\"modal-footer\">
    <button type=\"submit\" class=\"btn btn-primary\">Update subscription information</button>
    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
</div>
</form>";

    // Append JavaScript code
    $return .= "<script type=\"text/javascript\">
    $(\".other_services\").click(function(){
        $(\"#translationsList\").toggleClass(\"hidden\");
    });
    var site_url = $(\"head base\").attr(\"href\");
    $(\"#provider\").change(function(){
        var provider = $(this).val();
        getProviderServices(provider, site_url);
    });
    getProvider();
    $(\"#serviceMode\").change(function(){
        getProvider();
    });
    getSalePrice();
    $(\"#saleprice_cal\").change(function(){
        getSalePrice();
    });
    getSubscription();
    $(\"#subscription_package\").change(function(){
        getSubscription();
    });
    function getProviderServices(provider, site_url){
        if (provider == 0) {
            $(\"#provider_service\").hide();
        } else {
            $.post(site_url + \"admin/ajax_data\", {action: \"providers_list\", provider: provider})
            .done(function(data) {
                $(\"#provider_service\").show().html(data);
                checkCaps(); // Check capabilities after provider services load
            })
            .fail(function(){
                alert(\"An error occurred!\");
            });
        }
    }
    function getProvider(){
        var mode = $(\"#serviceMode\").val();
        if (mode == 1) {
            $(\"#autoMode\").hide();
        } else {
            $(\"#autoMode\").show();
        }
    }
    function getSalePrice(){
        var type = $(\"#saleprice_cal\").val();
        if (type == \"normal\") {
            $(\"#saleprice\").hide();
            $(\"#servicePrice\").show();
        } else {
            $(\"#saleprice\").show();
            $(\"#servicePrice\").hide();
        }
    }
    function getSubscription(){
        var type = $(\"#subscription_package\").val();
        if (type == \"11\" || type == \"12\") {
            $(\"#unlimited\").show();
            $(\"#limited\").hide();
        } else {
            $(\"#unlimited\").hide();
            $(\"#limited\").show();
        }
    }
</script>";
    echo json_encode(['content' => $return, 'title' => $title]);
} else {
    // --- Regular service edit branch ---
    $actionUrl = site_url("admin/services/edit-service/" . $serviceInfo['service_id']);
    $title     = "Edit Service (ID: " . $serviceInfo['service_id'] . ")";
    $return   .= "<form class=\"form\" action=\"{$actionUrl}\" method=\"post\" data-xhr=\"true\">
            <div class=\"modal-body\">
            ";
    // Get the default language value for the single name field
    $singleNameValue = "";
    foreach ($languages as $language) {
        $langCode = $language['language_code'];
        $value    = isset($multiName[$langCode]) ? htmlspecialchars($multiName[$langCode]) : "";
        if ($language['default_language']) {
            $singleNameValue = $value;
            break;
        }
    }

    $return .= "<div class=\"form-group\">
            <label for=\"svcName\">Service Name</label>
            <input type=\"text\" class=\"form-control\" id=\"svcName\" name=\"name\" value=\"{$singleNameValue}\" required>
        </div>";

    // Category dropdown
    $return .= "<div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Service Category</label>
                <select class=\"form-control\" name=\"category\" data-placeholder=\"Choose a category\">
                    <option value=\"\"></option>";
foreach ($categories as $category) {
        $selected = ($serviceInfo['category_id'] == $category['category_id']) ? "selected" : "";
        $return  .= "<option value=\"{$category['category_id']}\" {$selected}>{$category['category_name']}</option>";
}
    $return .= "
                </select>
            </div>
        </div>";

    // Service Type dropdown
    $return .= "<div class=\"service-mode__wrapper\">
            <div class=\"service-mode__block\">
                <div class=\"form-group\">
                    <label>Service Type</label>
                    <select class=\"form-control\" name=\"package\">";
    $packageOptions = [
        '1' => 'Services',
        '2' => 'Package',
        '3' => 'Special Comment',
        '4' => 'Package Comment',
    ];
    foreach ($packageOptions as $value => $label) {
        $selected = ($serviceInfo['service_package'] == $value) ? "selected" : "";
        $return  .= "<option value=\"{$value}\" {$selected}>{$label}</option>";
    }
    $return .= "
                    </select>
                </div>
            </div>";

    // Mode selection for regular service
    $manualSelected = ($serviceInfo['service_api'] == 0) ? "selected" : "";
    $autoSelected   = ($serviceInfo['service_api'] != 0) ? "selected" : "";
    $return .= "<div class=\"service-mode__block\">
                <div class=\"form-group\">
                    <label>Mode</label>
                    <select class=\"form-control\" name=\"mode\" id=\"serviceMode\">
                        <option value=\"1\" {$manualSelected}>Manuel</option>
                        <option value=\"2\" {$autoSelected}>Automatic (API)</option>
                    </select>
                </div>
            </div>";

    // If API mode is active, show provider and services
    $return .= "<div id=\"autoMode\" style=\"display: none;\">
                <div class=\"service-mode__block\">
                    <div class=\"form-group\">
                        <label>Service Provider</label>
                        <select class=\"form-control\" name=\"provider\" id=\"provider\" data-placeholder=\"Choose a provider\">
                            <option value=\"\"></option>";
foreach ($providers as $provider) {
        $selected = ($serviceInfo['service_api'] == $provider['id']) ? "selected" : "";
        $return  .= "<option value=\"{$provider['id']}\" {$selected}>{$provider['api_name']}</option>";
}
    $return .= "
                        </select>
                    </div>
                </div>
                <div id=\"provider_service\">";
    $services = $smmapi->action(['key' => $serviceInfo['api_key'], 'action' => 'services'], $serviceInfo['api_url']);
    if ($serviceInfo['api_type'] == 1) {
        $return .= "<div class=\"service-mode__block\">
                            <div class=\"form-group\">
                                <label>Services</label>
                                <select class=\"form-control\" name=\"service\">";
        foreach ($services as $service) {
            $selected = ($serviceInfo['api_service'] == $service->service) ? "selected" : "";
            $return  .= "<option value=\"{$service->service}\" {$selected}>{$service->service} - {$service->name} - {$service->rate}</option>";
        }
        $return .= "
                                </select>
                            </div>
                        </div>";
    } else if ($serviceInfo['api_type'] == 3) {
        $return .= "<div class=\"service-mode__block\">
                            <div class=\"form-group\">
                                <label>Services</label>
                                <input class=\"form-control\" value=\"{$serviceInfo['api_service']}\" name=\"service\">
                            </div>
                        </div>";
    }
    $return .= "</div>
                <div class=\"service-mode__block\">
                    <div class=\"form-group\">
                        <label>Dripfeed</label>
                        <select class=\"form-control\" name=\"dripfeed\">";
    $dripfeedPassive = ($serviceInfo['service_dripfeed'] == 1) ? "selected" : "";
    $dripfeedActive  = ($serviceInfo['service_dripfeed'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$dripfeedPassive}>Passive</option>
                            <option value=\"2\" {$dripfeedActive}>Active</option>
                        </select>
                    </div>
                </div>

                <!-- Refill/Cancel capability selects with provider lockout -->
                <div class=\"row\">
                    <div class=\"col-sm-6\">
                        <div class=\"form-group\">
                            <label>Refill</label>
                            <select class=\"form-control\" id=\"refillSelect\" name=\"refill_type\">";
    $refillDisabled = ($serviceInfo['refill_type'] == 1) ? "selected" : "";
    $refillEnabled  = ($serviceInfo['refill_type'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$refillDisabled}>Disabled</option>
                            <option value=\"2\" {$refillEnabled}>Enabled</option>
                            </select>
                            <p class=\"help-block\" id=\"refillHint\"></p>
                        </div>
                    </div>
                    <div class=\"col-sm-6\">
                        <div class=\"form-group\">
                            <label>Cancel</label>
                            <select class=\"form-control\" id=\"cancelSelect\" name=\"cancel_type\">";
    $cancelDisabled = ($serviceInfo['cancel_type'] == 1) ? "selected" : "";
    $cancelEnabled  = ($serviceInfo['cancel_type'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$cancelDisabled}>Disabled</option>
                            <option value=\"2\" {$cancelEnabled}>Enabled</option>
                            </select>
                            <p class=\"help-block\" id=\"cancelHint\"></p>
                        </div>
                    </div>
                </div>
            </div>";

    // For API-based services, handle auto pricing controls with Fixed Amount and Percent fields
    if ($serviceInfo['service_api'] == 0) {
        $return .= "<div class=\"form-group\">
                <label class=\"form-group__service-name\">Service price (1000 units)</label>
                <input type=\"text\" class=\"form-control\" name=\"price\" value=\"{$serviceInfo['service_price']}\">
            </div>
            <div class=\"row\">
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Minimum order</label>
                    <input type=\"text\" class=\"form-control\" name=\"min\" value=\"{$serviceInfo['service_min']}\">
                </div>
                <div class=\"col-md-6 form-group\">
                    <label class=\"form-group__service-name\">Maximum order</label>
                    <input type=\"text\" class=\"form-control\" name=\"max\" value=\"{$serviceInfo['service_max']}\">
                </div>
            </div>";
    } else {
        // Extract provider rate and currency from api_detail
        $providerRate = '';
        $providerCurrency = '';
        $convertedRate = '';
        if (!empty($serviceInfo['api_detail'])) {
            $apiDetail = json_decode($serviceInfo['api_detail'], true);
            if (isset($apiDetail['rate']) && isset($apiDetail['currency'])) {
                $providerRate = $apiDetail['rate'];
                $providerCurrency = $apiDetail['currency'];

                // Check if we need currency conversion
                if ($providerCurrency != $defaultCurrency['name']) {
                    // Get the provider currency information
                    $providerCurrencyQuery = $conn->prepare("SELECT * FROM currency WHERE name = :name");
                    $providerCurrencyQuery->execute(['name' => $providerCurrency]);
                    $providerCurrencyInfo = $providerCurrencyQuery->fetch(PDO::FETCH_ASSOC);

                    // If provider currency exists in our database
                    if ($providerCurrencyInfo) {
                        // Convert using inverse_value
                        $convertedRate = $providerRate * $providerCurrencyInfo['inverse_value'];
                        $convertedRate = number_format($convertedRate, 4, '.', '');
                    }
                } else {
                    // Same currency, no conversion needed
                    $convertedRate = $providerRate;
                }
            }
        }

        // ----- decide default state for Auto Price switch based on increments -----
        $fixInc   = isset($serviceInfo['fix_amount_increment']) ? (float)$serviceInfo['fix_amount_increment'] : 0.0;
        $percInc  = isset($serviceInfo['percentage_increment']) ? (int)$serviceInfo['percentage_increment'] : 0;
        $autoOn   = ($fixInc > 1) || ($percInc > 1);             // <-- rule for auto ON

        // control initial visibility + checkbox attribute
        $manualDisplay = $autoOn ? 'display:none'  : '';
        $autoDisplay   = $autoOn ? 'display:flex'  : 'display:none';
        $autoChecked   = $autoOn ? 'checked'       : '';
        
        // Auto/Manual Pricing UI
        $return .= "<div class=\"form-group price-card\">
            <label class=\"form-group__service-name\">Rate per 1000</label>

                <!-- 4-column horizontal flex container -->
            <div class=\"d-flex flex-nowrap align-items-end gap-3 price-row\">

                    <!-- ===== Fixed Amount (1st column) ===== -->
                <div class=\"flex-fill price-column\" id=\"priceManualWrap\" style=\"{$manualDisplay}\">
                    <label class=\"price-label\">Rate per 1000</label>
                    <div class=\"input-wrapper\">
                        <span class=\"input-icon\"><i class=\"fa fa-dollar-sign\"></i></span>
                            <input type=\"text\" class=\"form-control price-input\" id=\"priceInput\" name=\"price\" value=\"{$serviceInfo['service_price']}\" placeholder=\"0.0000\">
                    </div>
                </div>

                    <!-- ===== Auto pricing section (columns 1-3 when ON) ===== -->
                <div id=\"priceAutoWrap\" class=\"d-flex gap-3\" style=\"flex: 3; {$autoDisplay}\">
                        <!-- Fixed Amount -->
                    <div class=\"flex-fill price-column\">
                        <label class=\"price-label\">Fixed, 1.00</label>
                        <div class=\"input-wrapper\">
                            <span class=\"input-icon\"><i class=\"fa fa-plus\"></i></span>
                                <input type=\"text\" class=\"form-control price-input\" id=\"fixedAmountInput\" name=\"fix_amount_increment\" value=\"{$serviceInfo['fix_amount_increment']}\" placeholder=\"0.0000\">
                        </div>
                        <small class=\"text-muted hint-text\">Amount to add per 1000 units</small>
                    </div>

                        <!-- Percent -->
                    <div class=\"flex-fill price-column\">
                        <label class=\"price-label\">Percent, %</label>
                        <div class=\"input-wrapper\">
                            <span class=\"input-icon\"><i class=\"fa fa-percent\"></i></span>
                                <input type=\"number\" class=\"form-control price-input\" id=\"percentInput\" name=\"percentage_increment\" value=\"{$serviceInfo['percentage_increment']}\" placeholder=\"0\" min=\"0\" step=\"1\">
                        </div>
                        <small class=\"text-muted hint-text\">Percentage markup</small>
                    </div>

                        <!-- Calculated Price Display -->
                    <div class=\"flex-fill price-column\">
                            <label class=\"price-label\">Calculated Price</label>";

        // fetch site currency symbol
        $currencySymbolQuery = $conn->prepare("SELECT symbol FROM currency WHERE id = :currency_id");
        $currencySymbolQuery->execute(['currency_id' => $settings['site_currency']]);
        $currencySymbol = $currencySymbolQuery->fetch(PDO::FETCH_ASSOC);
        $siteSymbol = $currencySymbol['symbol'] ?? $settings['site_currency'];

        // main displayed price (fallback to service_price)
        $mainPrice = $serviceInfo['service_price'];

        // provider/converted price snippets
        $providerLine = "";
        if (!empty($providerRate)) {
            $providerLine .= "≈ {$providerCurrency} {$providerRate}";
        }
        $convertedLine = "";
        if (!empty($convertedRate) && isset($defaultCurrency['name']) && isset($defaultCurrency['symbol']) && $providerCurrency != $defaultCurrency['name']) {
            $convertedLine = "{$defaultCurrency['symbol']} {$convertedRate}";
        }

        $return .= "
                        <div class=\"calculated-price-display\">
                            <div class=\"price-value\">
                                <span class=\"currency-symbol\">{$siteSymbol}</span>
                                    <strong id=\"calculatedPriceDisplay\">{$mainPrice}</strong>
                                </div>";

        // show smaller converted price below
        if ($convertedLine !== "") {
            $return .= "<div class=\"converted-price\">{$convertedLine}</div>";
        } elseif ($providerLine !== "") {
            $return .= "<div class=\"converted-price\">{$providerLine}</div>";
        }

        $return .= "
                                <!-- Hidden form value for calculated price to submit -->
                                <input type=\"hidden\" id=\"calculatedPrice\" name=\"calculated_price\" value=\"{$mainPrice}\">
                        </div>

                            <!-- Keep price_api as hidden (provider/converted) -->
                            <input type=\"hidden\" id=\"priceApiInput\" name=\"price_api\" value=\"";
        if (!empty($convertedRate)) {
            $return .= $convertedRate;
        } else {
            foreach ($services as $service) {
                if ($serviceInfo['api_service'] == $service->service) {
                    $return .= $service->rate;
                }
            }
        }
        $return .= "\">
                    </div>
                </div>

                    <!-- ===== Toggle Switch (4th column - far right) ===== -->
                    <div class=\"toggle-column\">
                    <label class=\"toggle-label\">Auto Price</label>
                    <label class=\"modern-switch\">
                            <input id=\"priceCheckbox\" type=\"checkbox\" name=\"auto_price\" {$autoChecked}>
                        <span class=\"switch-slider\"></span>
                    </label>
                </div>

            </div>
            </div>";

        // Min/Max section (always shown below)
        $return .= "
        <div class=\"row\">
            <div class=\"col-md-6 form-group\">
                <label class=\"form-group__service-name\">Minimum order</label>
                    <div id=\"minText\" style=\"padding: 11px;margin-left: 4px;\" class=\"form-group__provider-value\">";
        foreach ($services as $service) {
            if ($serviceInfo['api_service'] == $service->service) {
                $return .= $service->min;
            }
        }
        $return .= "</div>
                <div class=\"form-group\">
                        <div class=\"input-group\">
                            <input type=\"number\" id=\"minPriceInput\" style=\"height:43px;\" class=\"form-control\" name=\"min\" value=\"{$serviceInfo['service_min']}\" " . (($serviceInfo['sync_min'] == 1) ? "readonly" : "") . ">
                            <div class=\"input-group-addon\">
                                <label class=\"switch\"><input id=\"minPriceCheckbox\" type=\"checkbox\" name=\"auto_min\" " . (($serviceInfo['sync_min'] == 1) ? "checked" : "") . "><span class=\"slider round\"></span></label>
                        </div>
                    </div>
                </div>
            </div>
            <div class=\"col-md-6 form-group\">
                <label class=\"form-group__service-name\">Maximum order</label>
                    <div id=\"maxText\" style=\"padding: 11px;margin-left: 4px;\" class=\"form-group__provider-value\">";
        foreach ($services as $service) {
            if ($serviceInfo['api_service'] == $service->service) {
                $return .= $service->max;
            }
        }
        $return .= "</div>
                <div class=\"form-group\">
                        <div class=\"input-group\">
                            <input type=\"number\" id=\"maxPriceInput\" style=\"height:43px;\" class=\"form-control\" name=\"max\" value=\"{$serviceInfo['service_max']}\" " . (($serviceInfo['sync_max'] == 1) ? "readonly" : "") . ">
                            <div class=\"input-group-addon\">
                                <label class=\"switch\"><input id=\"maxPriceCheckbox\" type=\"checkbox\" name=\"auto_max\" " . (($serviceInfo['sync_max'] == 1) ? "checked" : "") . "><span class=\"slider round\"></span></label>
                        </div>
                    </div>
                </div>
            </div>
            </div>";
    }

    // Order Link and Personal Service options
    $return .= "<hr>
        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Order Link <small>(Shown on the new order page)</small></label>
                <select class=\"form-control\" name=\"want_username\">";
    $selectedLink     = ($serviceInfo['want_username'] == 1) ? "selected" : "";
    $selectedUsername = ($serviceInfo['want_username'] == 2) ? "selected" : "";
    $return .= "<option value=\"1\" {$selectedLink}>Link</option>
                    <option value=\"2\" {$selectedUsername}>Username</option>
                </select>
            </div>
        </div>
        <div class=\"service-mode__block\">
            <div class=\"form-group\">
                <label>Personal Service <small>(Only the people you choose can see it)</small></label>
                <select class=\"form-control\" name=\"secret\">";
    $selectedSecretNo  = ($serviceInfo['service_secret'] == 2) ? "selected" : "";
    $selectedSecretYes = ($serviceInfo['service_secret'] == 1) ? "selected" : "";
    $return .= "<option value=\"2\" {$selectedSecretNo}>No</option>
                    <option value=\"1\" {$selectedSecretYes}>Yes</option>
                </select>
            </div>
        </div>
        </div>
    <div class=\"modal-footer\">
            <button type=\"submit\" class=\"btn btn-primary\">Update service information</button>
        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
    </div>
</form>";

    // CSS (includes 4-column row styling + switch)
$return .= <<<CSS
<style>
/* Select2 Enhanced Styles */
.select2-container {
  box-sizing: border-box;
  display: inline-block;
  margin: 0;
  position: relative;
  vertical-align: middle;
  width: 100% !important;
}

.select2-container .select2-selection--single {
  height: 50px;
  background: #fff; 
  border: 2px solid var(--border); 
  border-radius: var(--radius-md);
  padding: .5rem 1.25rem;
  font-size: 1.3rem;
  display: flex;
  align-items: center;
}

.select2-container--default .select2-selection--single .select2-selection__rendered {
  line-height: normal;
}

.select2-container--default .select2-selection--single .select2-selection__arrow {
  height: 48px;
  right: 10px;
}

.select2-dropdown {
  border: 2px solid var(--border);
  border-radius: var(--radius-md);
  box-shadow: 0 4px 10px rgba(0,0,0,0.1);
  min-height: 100px;
  z-index: 99999;
}

.select2-search--dropdown {
  position: relative;
  z-index: 10001;
  padding: 8px;
}

.select2-search--dropdown .select2-search__field {
  padding: 8px 12px;
  border: 2px solid var(--border);
  border-radius: var(--radius-md);
  width: 100% !important;
  box-sizing: border-box;
}

.select2-container--default .select2-results__option--highlighted[aria-selected] {
  background-color: var(--primary);
}

.select2-results__options {
  max-height: 250px !important;
  overflow-y: auto;
}

.select2-results__option {
  padding: 8px 12px;
  font-size: 14px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
/* 2024 Modern Design System */
:root {
    --primary: hsl(245 59% 55%);
    --primary-hover: hsl(245 59% 45%);
                --surface: hsl(0 0% 100% / 0.8);
    --background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    --border: hsl(214 32% 91%);
    --text-primary: hsl(222 47% 11%);
                --text-secondary: hsl(215 16% 47%);
                --shadow-xs: 0 1px 2px hsl(0 0% 0% / 0.05);
                --shadow-sm: 0 1px 3px hsl(0 0% 0% / 0.1), 0 1px 2px -1px hsl(0 0% 0% / 0.1);
                --shadow-md: 0 4px 6px -1px hsl(0 0% 0% / 0.1), 0 2px 4px -2px hsl(0 0% 0% / 0.1);
                --radius-lg: 1.5rem;
    --radius-md: 0.75rem;
                --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            }

            .modal-body {
                background: var(--background);
                backdrop-filter: blur(16px);
                padding: 2rem !important;
            }

            .card {
                background: var(--surface);
                border: 1px solid hsl(0 0% 100% / 0.5);
                border-radius: var(--radius-lg);
                box-shadow: var(--shadow-sm);
                backdrop-filter: blur(12px);
                transition: var(--transition);
                margin-bottom: 1.5rem;
            }

            .card:hover {
                box-shadow: var(--shadow-md);
                transform: translateY(-2px);
            }

            .card-header {
                background: linear-gradient(135deg, var(--primary) 0%, hsl(245 59% 45%) 100%);
                border-radius: var(--radius-md) var(--radius-md) 0 0 !important;
                padding: 1.25rem 1.5rem;
                border-bottom: 3px solid hsl(245 59% 65% / 0.2);
            }

            .card-header h5 {
                font-weight: 700;
                letter-spacing: -0.025em;
                font-size: 1.4rem;
                color: white;
                display: flex;
                align-items: center;
                gap: 0.75rem;
            }

            .card-header h5:before {
                content: '';
                width: 6px;
                height: 24px;
                background: hsl(0 0% 100% / 0.4);
                border-radius: 4px;
            }

            .form-control {
                background: hsl(0 0% 100% / 0.9);
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
                padding: 0.875rem 1.25rem;
                font-size: 1.4rem;
                transition: var(--transition);
                box-shadow: var(--shadow-xs);
                height:50px;
            }

            .form-control:focus {
                background: white;
                border-color: var(--primary);
                box-shadow: 0 0 0 4px hsl(245 59% 55% / 0.15);
            }

            .input-group-text {
                background: hsl(220 14% 96%);
                border: 2px solid var(--border);
                color: var(--text-secondary);
                font-weight: 600;
            }

            .form-group label {
                font-weight: 600;
                color: var(--text-primary);
                margin-bottom: 0.75rem;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                font-size: 1.2rem;
            }

            .translations-container {
                background: hsl(0 0% 100% / 0.6);
                border: 2px dashed var(--border);
                backdrop-filter: blur(8px);
                gap: 1rem;
            }

            .translation-toggle {
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
                padding: 0.375rem 1rem;
                font-size: 0.875rem;
                font-weight: 500;
                transition: var(--transition);
                display: inline-flex;
                align-items: center;
                gap: 0.5rem;
            }

            .translation-toggle:hover {
                background: var(--primary);
                color: white;
                border-color: var(--primary);
            }

            .badge {
                font-weight: 600;
                padding: 0.375rem 0.75rem;
                border-radius: 6px;
                background: hsl(220 14% 96%);
                color: var(--text-secondary);
            }

            .custom-switch {
                padding-left: 3rem;
            }

            .dropdown-menu {
                border:1px solid black;
            }

            .custom-switch .custom-control-label::before {
                background: hsl(220 14% 90%);
                border: 2px solid var(--border);
                border-radius: 14px;
                height: 28px;
                width: 48px;
            }

            .custom-switch .custom-control-label::after {
                background: white;
                border-radius: 10px;
                width: 20px;
                height: 20px;
                box-shadow: var(--shadow-xs);
                left: -42px;
                top: 2px;
            }

            .custom-switch .custom-control-input:checked ~ .custom-control-label::before {
                background: var(--primary);
                border-color: var(--primary);
            }

            .price-calculator {
                background: hsl(0 0% 100% / 0.8);
                border: 2px solid var(--border);
                border-radius: var(--radius-md);
                backdrop-filter: blur(8px);
            }

            .nav-tabs {
                border-bottom: 2px solid var(--border);
                gap: 0.5rem;
            }

            .nav-tabs .nav-link {
                border-radius: var(--radius-md);
                padding: 0.75rem 1.25rem;
                border: 2px solid transparent;
                font-weight: 600;
                color: var(--text-secondary);
            }

            .nav-tabs .nav-link.active {
                background: var(--primary);
                color: white !important;
                border-color: var(--primary);
                box-shadow: var(--shadow-xs);
            }

            .alert {
                border-radius: var(--radius-md);
                border: 2px solid;
                background: hsl(0 0% 100% / 0.9);
            }

            .alert-info {
                border-color: hsl(208 77% 85%);
                color: hsl(211 81% 35%);
            }

            .form-section {
                padding: 1.5rem;
                border-radius: var(--radius-md);
                background: hsl(0 0% 100% / 0.6);
                border: 2px solid var(--border);
                margin-bottom: 1.5rem;
            }

            @media (max-width: 768px) {
                .modal-body {
                    padding: 1rem !important;
                }
                .card-header h5 {
                    font-size: 1rem;
                }
                .btn {
                    width: 100%;
                    justify-content: center;
                }
            }

            /* Dynamic Interactions */
            [data-trigger=\"hover-scale\"] {
                transition: var(--transition);
            }
            [data-trigger=\"hover-scale\"]:hover {
                transform: scale(1.02);
            }

            .form-control[readonly] {
                background: hsl(220 14% 96% / 0.8);
                border-color: var(--border);
            }

            .highlight-focus:focus-within {
                transform: translateY(-2px);
                box-shadow: var(--shadow-md);
            }

            .dropdown-menu {
                border:1px solid black;
            }

            /* ===== ENHANCED PRICE CARD STYLING ===== */
            .price-card {
              background: linear-gradient(145deg, #ffffff, #f5f8ff);
              border-radius: 12px;
              padding: 20px;
              box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
              margin-bottom: 25px;
              border: 1px solid rgba(230, 236, 245, 0.8);
              position: relative;
              overflow: hidden;
            }
            
            .price-card::before {
              content: '';
              position: absolute;
              top: 0;
              left: 0;
              width: 100%;
              height: 4px;
              background: linear-gradient(90deg, #4776E6, #8E54E9);
            }
            
            .form-group__service-name {
              font-weight: 700;
              margin-bottom: 1.25rem;
              display: block;
              color: #2d3748;
              font-size: 1.1rem;
              position: relative;
              padding-left: 12px;
            }
            
            .form-group__service-name::before {
              content: '';
              position: absolute;
              left: 0;
              top: 50%;
              transform: translateY(-50%);
              width: 4px;
              height: 18px;
              background: linear-gradient(180deg, #4776E6, #8E54E9);
              border-radius: 2px;
            }
            
            /* Price row layout */
            .price-row {
              display: flex;
              flex-wrap: nowrap;
              align-items: flex-end;
              gap: 16px;
              margin-top: 0.5rem;
            }
            
            /* Price columns */
            .price-column {
              flex: 1;
              min-width: 0;
              position: relative;
              transition: all 0.3s ease;
            }
            
            .price-column:hover {
              transform: translateY(-2px);
            }
            
            /* Label styling */
            .price-label {
              font-weight: 600;
              margin-bottom: 8px;
              display: block;
              font-size: 0.9rem;
              color: #4a5568;
            }
            
            /* Input wrapper with icon */
            .input-wrapper {
              position: relative;
              display: flex;
              align-items: center;
            }
            
            .input-icon {
              position: absolute;
              left: 12px;
              color: #718096;
              z-index: 2;
            }
            
            /* Input styling */
            .price-input {
              border-radius: 8px;
              padding: 10px 10px 10px 35px;
              font-size: 0.95rem;
              height: 45px;
              border: 1px solid #e2e8f0;
              background-color: #fff;
              transition: all 0.3s ease;
              box-shadow: 0 1px 3px rgba(0,0,0,0.05);
              width: 100%;
            }
            
            .price-input:focus {
              border-color: #4776E6;
              box-shadow: 0 0 0 3px rgba(71, 118, 230, 0.15);
              outline: none;
            }
            
            /* Hint text */
            .hint-text {
              font-size: 0.75rem;
              color: #718096;
              margin-top: 6px;
              display: block;
            }
            
            /* Calculated price display */
            .calculated-price-display {
              background: linear-gradient(145deg, #f8fafc, #ffffff);
              border: 1px solid #e2e8f0;
              border-radius: 8px;
              padding: 10px 15px;
              height: 45px;
              display: flex;
              flex-direction: column;
              justify-content: center;
              align-items: center;
              box-shadow: 0 1px 3px rgba(0,0,0,0.05);
              transition: all 0.3s ease;
              box-sizing: border-box;
            }
            
            .calculated-price-display:hover {
              box-shadow: 0 4px 6px rgba(0,0,0,0.07);
            }
            
            .price-value {
              display: flex;
              align-items: baseline;
              justify-content: center;
              line-height: 1;
            }
            
            .currency-symbol {
              font-size: 0.9rem;
              color: #718096;
              margin-right: 2px;
            }
            
            #calculatedPriceDisplay {
              font-size: 1.2rem;
              color: #2d3748;
              font-weight: 700;
              line-height: 1;
            }
            
            .converted-price {
              font-size: 0.7rem;
              color: #718096;
              margin-top: 2px;
              text-align: center;
              line-height: 1;
            }
            
            /* Toggle column */
            .toggle-column {
              display: flex;
              flex-direction: column;
              align-items: center;
              justify-content: center;
              min-width: 100px;
              flex-shrink: 0;
              height: 45px;
              margin-bottom: 0;
              position: relative;
            }
            
            .toggle-label {
              font-size: 0.85rem;
              font-weight: 600;
              color: #4a5568;
              margin-bottom: 4px;
              text-align: center;
            }
            
            /* Modern switch styling */
            .modern-switch {
              position: relative;
              display: inline-block;
              width: 30px;   /* narrower track */
              height: 20px;  /* shorter track */
            }

            .modern-switch input {
              opacity: 0;
              width: 0;
              height: 0;
            }

            .switch-slider {
              position: absolute;
              cursor: pointer;
              top: 0;
              left: 0;
              right: 0;
              bottom: 0;
              background-color: #cbd5e0;
              transition: 0.4s;
              border-radius: 20px;
              box-shadow: inset 0 0 5px rgba(0,0,0,0.1);
              width: 35px;   /* narrower track */
              height: 20px;  /* shorter track */
            }

            .switch-slider:before {
              position: absolute;
              content: "";
              width: 14px;   /* smaller knob */
              height: 14px;
              left: 3px;
              bottom: 3px;
              background-color: white;
              transition: 0.4s;
              border-radius: 50%;
              box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            }

                          input:checked + .switch-slider {
                background: linear-gradient(90deg, #4776E6, #8E54E9);
              }

              input:checked + .switch-slider:before {
                transform: translateX(10px); /* distance knob moves */
              }
            
            /* Refill/Cancel hint text styling */
            #refillHint, #cancelHint {
              color: #718096;
              font-size: 0.85rem;
              margin-top: 6px;
            }

            span.select2-selection {
                height: 45px !important;
            } 
            .select2-container--default .select2-selection--single .select2-selection__rendered {
                line-height: 45px !important;
            }
            .select2-container--default .select2-selection--single .select2-selection__arrow {
                height: 45px !important;
            }

            /* Responsive adjustments */
            @media (max-width: 768px) {
              .price-row {
                flex-wrap: wrap;
              }

              .price-column, .toggle-column {
                flex: 0 0 100%;
                margin-bottom: 15px;
              }

              .toggle-column {
                flex-direction: row;
                justify-content: space-between;
                align-items: center;
                padding-bottom: 0;
              }



            }





        </style>
CSS;

    // Build provider capabilities URL for JavaScript
    $capsUrl = site_url("admin/services/provider-capabilities");

    // Append JavaScript for regular service form
    $return .= "<!-- Include Select2 from CDN -->
<link href=\"https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css\" rel=\"stylesheet\" />
<script src=\"https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js\"></script>
<script type=\"text/javascript\">

        // Format fixed amount input to have max 4 decimal places and remove trailing zeros
        $(\"#fixedAmountInput\").on(\"change\", function() {
          let value = parseFloat($(this).val()) || 0;
          let formatted = parseFloat(value.toFixed(4)).toString();
          $(this).val(formatted);
          calculatePrice();
        });

        // Prevent decimal input in percent field
        $(\"#percentInput\").on(\"keypress\", function(e) {
          if (e.key === '.') {
            e.preventDefault();
            return false;
          }
        });

        // Ensure percent input only accepts integers
        $(\"#percentInput\").on(\"input\", function() {
          this.value = this.value.replace(/[^0-9]/g, '');
          calculatePrice();
        });

        // Price calculator
        function calculatePrice() {
          if($(\"#priceCheckbox\").is(\":checked\")) {
            var basePrice    = parseFloat($(\"#priceApiInput\").val()) || 0;
            var fixedAmount  = parseFloat($(\"#fixedAmountInput\").val()) || 0;
            var percentValue = parseInt($(\"#percentInput\").val()) || 0;

            var percentAmount = basePrice * (percentValue / 100);
            var totalPrice    = basePrice + fixedAmount + percentAmount;

            $(\"#calculatedPrice\").val(totalPrice.toFixed(2));
            $(\"#calculatedPriceDisplay\").text(totalPrice.toFixed(2));
          }
        }

        // Initial calc
        calculatePrice();

        // Min/Max sync toggles
        $(\"#minPriceCheckbox\").on(\"click\", function(){
          var minPriceInput = $(\"#minPriceInput\");
          var minText = $(\"#minText\");
          if (!this.checked) {
            minPriceInput.removeAttr(\"readonly\");
          } else {
            minPriceInput.attr(\"readonly\", \"readonly\").val(minText.text());
          }
        });
        $(\"#maxPriceCheckbox\").on(\"click\", function(){
          var maxPriceInput = $(\"#maxPriceInput\");
          var maxText = $(\"#maxText\");
          if (!this.checked) {
            maxPriceInput.removeAttr(\"readonly\");
          } else {
            maxPriceInput.attr(\"readonly\", \"readonly\").val(maxText.text());
          }
        });

        // Toggle manual vs auto trio (updated to use #priceAutoWrap)
        $(\"#priceCheckbox\").on(\"click\", function(){
          var priceInput  = $(\"#priceInput\");
          var priceAuto   = $(\"#priceAutoWrap\");
          if (this.checked) {
            priceInput.hide();
            priceAuto.show().css('display','flex');
            calculatePrice();
          } else {
            priceAuto.hide();
            priceInput.show();
          }
        });

        // Provider capability checking for Refill/Cancel lockout
  function lockoutReset() {
    $('#refillSelect, #cancelSelect').prop('disabled', false).removeAttr('data-locked');
    $('#refillHint, #cancelHint').text('');
  }

        // treat false, 0, \"0\", \"false\" as false
        function isFalseyBool(v){ return v === false || v === 0 || v === \"0\" || v === \"false\"; }

  function applyCaps(res) {
    if (!res || !res.success) return;

    if (isFalseyBool(res.refill)) {
      $('#refillSelect').val('1').prop('disabled', true).attr('data-locked','1');
      $('#refillHint').text('Provider does not support refill; forced to Disabled.');
    } else {
      $('#refillSelect').prop('disabled', false).removeAttr('data-locked');
      $('#refillHint').text('');
    }

    if (isFalseyBool(res.cancel)) {
      $('#cancelSelect').val('1').prop('disabled', true).attr('data-locked','1');
      $('#cancelHint').text('Provider does not support cancel; forced to Disabled.');
    } else {
      $('#cancelSelect').prop('disabled', false).removeAttr('data-locked');
      $('#cancelHint').text('');
    }
  }

  function checkCaps() {
          const mode = $('#serviceMode').val();  // 1=Manual, 2=Automatic
          if (mode !== '2') {
            lockoutReset();
            return;
          }
    const provider    = $('#provider').val();
    const api_service = $('[name=\"service\"]').val();

          if (!provider || !api_service || provider === '0') {
            lockoutReset();
            return;
          }

    $.ajax({
            url: '{$capsUrl}',
      type: 'POST',
      dataType: 'json',
      data: { provider: provider, api_service: api_service },
      success: function(res){ applyCaps(res); },
      error: function(){ lockoutReset(); }
    });
  }

        function toggleAutoUI() {
          const isAuto = $('#serviceMode').val() === '2';
          $('#autoMode').toggle(isAuto);
          checkCaps();
        }

        // Wire up listeners
        $(document).on('change', '#serviceMode', toggleAutoUI);
        $(document).on('change', '#provider', checkCaps);
        $(document).on('change', '[name=\"service\"]', checkCaps);

        // Initial state when modal opens
        toggleAutoUI();

        $(\".other_services\").on('click', function(){
          $(\"#translationsList\").toggleClass(\"hidden\");
        });

        var site_url = $(\"head base\").attr(\"href\");
        $(\"#provider\").on('change', function(){
          var provider = $(this).val();
          getProviderServices(provider, site_url);
        });

        getProvider();
        $(\"#serviceMode\").on('change', function(){ getProvider(); });

        getSalePrice();
        $(\"#saleprice_cal\").on('change', function(){ getSalePrice(); });

        getSubscription();
        $(\"#subscription_package\").on('change', function(){ getSubscription(); });

        function getProviderServices(provider, site_url){
          if (provider == 0) {
            $(\"#provider_service\").hide();
    } else {
            $.post(site_url + \"admin/ajax_data\", {action: \"providers_list\", provider: provider})
              .done(function(data) {
                $(\"#provider_service\").show().html(data);
                checkCaps(); // after list loads
              })
              .fail(function(){ alert(\"An error occurred!\"); });
          }
        }
        function getProvider(){
          var mode = $(\"#serviceMode\").val();
          if (mode == 1) { $(\"#autoMode\").hide(); } else { $(\"#autoMode\").show(); }
        }
        function getSalePrice(){
          var type = $(\"#saleprice_cal\").val();
          if (type == \"normal\") {
            $(\"#saleprice\").hide();
            $(\"#servicePrice\").show();
          } else {
            $(\"#saleprice\").show();
            $(\"#servicePrice\").hide();
          }
        }
        function getSubscription(){
          var type = $(\"#subscription_package\").val();
          if (type == \"11\" || type == \"12\") {
            $(\"#unlimited\").show();
            $(\"#limited\").hide();
          } else {
            $(\"#unlimited\").hide();
            $(\"#limited\").show();
          }
        }

        // Simple UI toggle init: keep consistent if checkbox preset is ON
        (function(){
          var chk = document.getElementById('priceCheckbox');
          var manual = document.getElementById('priceManualWrap');
          var autoWrap = document.getElementById('priceAutoWrap');

          function syncVisibility(){
            if (!chk) return;
            if (chk.checked) {
              if (manual) manual.style.display = 'none';
              if (autoWrap) { autoWrap.style.display = 'flex'; }
            } else {
              if (manual) manual.style.display = '';
              if (autoWrap) { autoWrap.style.display = 'none'; }
            }
          }

          if (chk) {
            chk.addEventListener('change', syncVisibility);
            // initialize on load
            syncVisibility();
          }
        })();

        // Recalculate on value changes
        $(document).on('input', '#fixedAmountInput, #percentInput', calculatePrice);
        
        // --- Select2 Initialization ---
        function initSelect2() {
            function init(selector, placeholder) {
                var el = $(selector);
                if (el.length && !el.hasClass('select2-hidden-accessible')) {
                    el.select2({
                        placeholder: placeholder,
                        allowClear: false,
                        width: '100%',
                        dropdownParent: el.closest('.modal-body')
                    });
                }
            }

            init('select[name=\"category\"]', 'Choose a category');
            init('select[name=\"provider\"]', 'Choose a provider');
            init('#provider_service select[name=\"service\"]', 'Choose a service');
        }

        // Re-initialize when services are loaded via AJAX
        $(document).ajaxComplete(function() {
            initSelect2();
        });
        
        // Initial load
        initSelect2();

</script>";

echo json_encode(['content' => $return, 'title' => $title]);
    }

} elseif ($action == "edit_description") {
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

                                                $return = "<form class=\"form\" action=\"" . site_url("admin/services/edit-description/" . $serviceInfo["service_id"]) . "\" method=\"post\" data-xhr=\"true\">\r\n            <div class=\"modal-body\">";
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
                                            } else {
                                                if ($action == "new_subscriptions") {
                                                    $categories = $conn->prepare("SELECT * FROM categories ORDER BY category_line ");
                                                    $categories->execute([]);
                                                    $categories = $categories->fetchAll(PDO::FETCH_ASSOC);
                                                    $providers = $conn->prepare("SELECT * FROM service_api");
                                                    $providers->execute([]);
                                                    $providers = $providers->fetchAll(PDO::FETCH_ASSOC);
                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/services/new-subscription") . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">";
                                                    if (1 < count($languages)) {
                                                        $translationList = "<a class=\"other_services\"> Translations (" . (count($languages) - 1) . ") </a>";
                                                    } else {
                                                        $translationList = "";
                                                    }
                                                    // Get the default language value for the single name field
                                                    $singleNameValue = "";
                                                    foreach ($languages as $language) {
                                                        if ($language["default_language"]) {
                                                            $singleNameValue = $multiName[$language["language_code"]];
                                                            break;
                                                        }
                                                    }

                                                    $return .= "<div class=\"form-group\">\r\n    <label for=\"svcName\">Service Name</label>\r\n    <input type=\"text\" class=\"form-control\" id=\"svcName\" name=\"name\" value=\"" . $singleNameValue . "\" required>\r\n</div>";
                                                    $return .= "<div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Service Category</label>\r\n              <select class=\"form-control\" name=\"category\">\r\n                    <option value=\"0\">Please select category..</option>";
                                                    foreach ($categories as $category) {
                                                        $return .= "<option value=\"" . $category["category_id"] . "\">" . $category["category_name"] . "</option>";
                                                    }
                                                    $return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Subscription Type</label>\r\n              <select class=\"form-control\" name=\"package\" id=\"subscription_package\">\r\n                    <option value=\"11\">Instagram Auto Likes - Unlimited</option>\r\n                    <option value=\"12\">Instagram Auto Views - Unlimited</option>\r\n                    <option value=\"11\">Instagram AutoSave - Unlimited</option>\r\n                    <option value=\"11\">Instagram Auto Interaction - Unlimited</option>\r\n                    <option value=\"14\">Instagram Auto Like - Timed</option>\r\n                    <option value=\"15\">Instagram Auto Watch - Timed</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__wrapper\">\r\n\r\n            <div class=\"service-mode__block\">\r\n              <div class=\"form-group\">\r\n              <label>Mode</label>\r\n                <select class=\"form-control\" name=\"mode\" id=\"serviceMode\">\r\n                      <option value=\"2\">Automatic (API)</option>\r\n                  </select>\r\n              </div>\r\n            </div>\r\n\r\n            <div id=\"autoMode\" style=\"display: none\">\r\n              <div class=\"service-mode__block\">\r\n                <div class=\"form-group\">\r\n                <label>Service Provider</label>\r\n                  <select class=\"form-control\" name=\"provider\" id=\"provider\">\r\n                        <option value=\"0\">Select service provider...</option>";
                                                    foreach ($providers as $provider) {
                                                        $return .= "<option value=\"" . $provider["id"] . "\">" . $provider["api_name"] . "</option>";
                                                    }
                                                    $return .= "</select>\r\n                </div>\r\n              </div>\r\n              <div id=\"provider_service\">\r\n              </div>\r\n            </div>\r\n          </div>\r\n\r\n          <div id=\"unlimited\">\r\n            <div class=\"form-group\">\r\n              <label class=\"form-group__service-name\">Service price (1000 units)</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"price\" value=\"\">\r\n            </div>\r\n\r\n            <div class=\"row\">\r\n              <div class=\"col-md-6 form-group\">\r\n                <label class=\"form-group__service-name\">Minimum order</label>\r\n                <input type=\"text\" class=\"form-control\" name=\"min\" value=\"\">\r\n              </div>\r\n\r\n              <div class=\"col-md-6 form-group\">\r\n                <label class=\"form-group__service-name\">Maximum order</label>\r\n                <input type=\"text\" class=\"form-control\" name=\"max\" value=\"\">\r\n              </div>\r\n            </div>\r\n          </div>\r\n\r\n          <div id=\"limited\">\r\n            <div class=\"form-group\">\r\n              <label class=\"form-group__service-name\">service price</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"limited_price\" value=\"\">\r\n            </div>\r\n\r\n\r\n\r\n            <div class=\"row\">\r\n              <div class=\"col-md-6 form-group\">\r\n                <label class=\"form-group__service-name\">Shipment amount</label>\r\n                <input type=\"text\" class=\"form-control\" name=\"autopost\" value=\"\">\r\n              </div>\r\n\r\n              <div class=\"col-md-6 form-group\">\r\n                <label class=\"form-group__service-name\">Order amount</label>\r\n                <input type=\"text\" class=\"form-control\" name=\"limited_min\" value=\"\">\r\n              </div>\r\n            </div>\r\n            <div class=\"form-group\">\r\n              <label class=\"form-group__service-name\">Package Time <small>(day)</small></label>\r\n              <input type=\"text\" class=\"form-control\" name=\"autotime\" value=\"\">\r\n            </div>\r\n          </div>\r\n\r\n          <hr>\r\n\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Personalized Service (Only the people you choose can see it.)</label>\r\n              <select class=\"form-control\" name=\"secret\">\r\n                  <option value=\"2\">No</option>\r\n                  <option value=\"1\">Yes</option>\r\n              </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Service Speed</label>\r\n              <select class=\"form-control\" name=\"speed\">\r\n                  <option value=\"1\">Slow</option>\r\n                  <option value=\"2\">Sometimes Slow</option>\r\n                  <option value=\"3\">Normal</option>\r\n                  <option value=\"4\">Fast</option>\r\n              </select>\r\n            </div>\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add new subscription</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>\r\n          <script type=\"text/javascript\">\r\n\r\n          \$(\".other_services\").click(function(){\r\n            var control = \$(\"#translationsList\");\r\n            if( control.attr(\"class\") == \"hidden\" ){\r\n              control.removeClass(\"hidden\");\r\n            } else{\r\n              control.addClass(\"hidden\");\r\n            }\r\n          });\r\n\r\n          var site_url  = \$(\"head base\").attr(\"href\");\r\n            \$(\"#provider\").change(function(){\r\n              var provider = \$(this).val();\r\n              getProviderServices(provider,site_url);\r\n            });\r\n\r\n            getProvider();\r\n            \$(\"#serviceMode\").change(function(){\r\n              getProvider();\r\n            });\r\n\r\n            getSalePrice();\r\n            \$(\"#saleprice_cal\").change(function(){\r\n              getSalePrice();\r\n            });\r\n\r\n            getSubscription();\r\n            \$(\"#subscription_package\").change(function(){\r\n              getSubscription();\r\n            });\r\n            function getProviderServices(provider,site_url){\r\n              if( provider == 0 ){\r\n                \$(\"#provider_service\").hide();\r\n              }else{\r\n                \$.post(site_url+\"admin/ajax_data\",{action:\"providers_list\",provider:provider}).done(function( data ) {\r\n                  \$(\"#provider_service\").show();\r\n                  \$(\"#provider_service\").html(data);\r\n                }).fail(function(){\r\n                  alert(\"An error occurred!\");\r\n                });\r\n              }\r\n            }\r\n\r\n            function getProvider(){\r\n              var mode = \$(\"#serviceMode\").val();\r\n                if( mode == 1 ){\r\n                  \$(\"#autoMode\").hide();\r\n                }else{\r\n                  \$(\"#autoMode\").show();\r\n                }\r\n            }\r\n\r\n            function getSalePrice(){\r\n              var type = \$(\"#saleprice_cal\").val();\r\n                if( type == \"normal\" ){\r\n                  \$(\"#saleprice\").hide();\r\n                  \$(\"#servicePrice\").show();\r\n                }else{\r\n                  \$(\"#saleprice\").show();\r\n                  \$(\"#servicePrice\").hide();\r\n                }\r\n            }\r\n\r\n            function getSubscription(){\r\n              var type = \$(\"#subscription_package\").val();\r\n                if( type == \"11\" || type == \"12\" ){\r\n                  \$(\"#unlimited\").show();\r\n                  \$(\"#limited\").hide();\r\n                }else{\r\n                  \$(\"#unlimited\").hide();\r\n                  \$(\"#limited\").show();\r\n                }\r\n            }\r\n          </script>\r\n          ";
                                                    echo json_encode(["content" => $return, "title" => "Add new subscription"]);
                                                } else {
                                                    if ($action == "new_category") {
                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/services/new-category") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Category name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Personal Category (Only the people you choose can see it.)</label>\r\n              <select class=\"form-control\" name=\"secret\">\r\n                    <option value=\"2\">No</option>\r\n                    <option value=\"1\">Yes</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Create category</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                        echo json_encode(["content" => $return, "title" => "Create new category"]);
                                                    } else {
                                                        if ($action == "edit_category") {
                                                            $id = $_POST["id"];
                                                            $category = $conn->prepare("SELECT * FROM categories WHERE category_id=:id ");
                                                            $category->execute(["id" => $id]);
                                                            $category = $category->fetch(PDO::FETCH_ASSOC);
                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/services/edit-category/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Category name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $category["category_name"] . "\">\r\n          </div>\r\n \r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Personal Category (Only the people you choose can see it.)</label>\r\n              <select class=\"form-control\" name=\"secret\">\r\n                    <option value=\"2\"";
                                                            if ($category["category_secret"] == 2) {
                                                                $return .= "selected";
                                                            }
                                                            $return .= ">No</option>\r\n                    <option value=\"1\"";
                                                            if ($category["category_secret"] == 1) {
                                                                $return .= "selected";
                                                            }
                                                            $return .= ">Yes</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update category</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                            echo json_encode(["content" => $return, "title" => "Edit category (ID: " . $id . ")"]);
                                                        } else {
                                                            if ($action == "import_services") {
                                                                $providers = $conn->prepare("SELECT * FROM service_api");
                                                                $providers->execute([]);
                                                                $providers = $providers->fetchAll(PDO::FETCH_ASSOC);
                                                                $category = $conn->prepare("SELECT * FROM categories");
                                                                $category->execute([]);
                                                                $category = $category->fetchAll(PDO::FETCH_ASSOC);
                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/services/get_services_add/") . "\" method=\"post\" data-xhr=\"true\">\r\n    \r\n        <div class=\"modal-body\">\r\n\r\n          <div id=\"firstStep\">\r\n            <div class=\"service-mode__block\">\r\n              <div class=\"form-group\">\r\n              <label>Service Provider</label>\r\n                <select class=\"form-control\" name=\"provider\" id=\"provider\">\r\n                      <option value=\"0\">Select service provider...</option>";
                                                                foreach ($providers as $provider) {
                                                                    $return .= "<option value=\"" . $provider["id"] . "\">" . $provider["api_name"] . "</option>";
                                                                }
                                                                $return .= "</select>\r\n              </div>\r\n            </div>\r\n            <div class=\"service-mode__block\">\r\n              <div class=\"form-group\">\r\n              <label>Select the Category to Add the Services</label>\r\n                <select class=\"form-control\" name=\"selector\" id=\"selector\">\r\n                      <option value=\"0\">Choose category...</option>";
                                                                foreach ($category as $cat) {
                                                                    $return .= "<option value=\"" . $cat["category_id"] . "\">" . $cat["category_name"] . "</option>";
                                                                }
                                                                $return .= "</select>\r\n              </div>\r\n            </div>\r\n          </div>\r\n\r\n          \r\n          <div id=\"secondStep\">\r\n          </div>\r\n\r\n          <div id=\"thirdStep\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n            <button type=\"button\" class=\"btn btn-primary\" id=\"nextStep\" data-step=\"first\">Next step</button>\r\n            <button type=\"submit\" class=\"btn btn-primary\" id=\"submitStep\">Add services</button>\r\n          </div>\r\n\r\n        </form>\r\n           <script>\r\n            \$(\"#submitStep\").hide();\r\n            \$(\"#nextStep\").click(function(){\r\n              var now_step = \$(this).attr(\"data-step\");\r\n              var provider = \$(\"#provider\").val();\r\n              var category = \$(\"#selector\").val();\r\n              \$(\"#secondStep\").hide();\r\n                if( now_step == \"first\" ){\r\n                \r\n                  if( provider == 0 || category == 0  ){\r\n                    \$.toast({\r\n                        heading: \"Unsuccessful\",\r\n                        text: \"Lütfen boş alan bırakmayınız\",\r\n                        icon: \"error\",\r\n                        loader: true,\r\n                        loaderBg: \"#9EC600\"\r\n                    });\r\n                  }\r\n                  \r\n                  else{\r\n                    \$(\"#firstStep\").hide();\r\n                    \$(\"#secondStep\").show();\r\n                    \$.post(\"admin/ajax_data\", {provider:provider,category:category,action:\"import_services_list\" }, function(data){\r\n                      \$(\"#secondStep\").html(data);\r\n                    });\r\n                    \$(\"#nextStep\").attr(\"data-step\",\"second\");\r\n                  }\r\n                }else if( now_step == \"second\" ){\r\n                    var array     = [];\r\n                       \$('[class^=\"selectServices-\"]').each(function () {\r\n                            var id    = \$(this).val();\r\n                            var check = \$(this).prop(\"checked\");\r\n                            var provider  =  \$(this).attr(\"data-provider\");\r\n                              if( check == true ){\r\n                                var params = {};\r\n                                params[\"id\"]            = id;\r\n                                params[\"category\"]      = \$(this).attr(\"data-category\");\r\n                                array.push(params);\r\n                              }\r\n                       });\r\n                       var count = array.length;\r\n                     if( count ){\r\n                       \$.post(\"admin/ajax_data\", {provider:provider,action:\"import_services_last\",services:array }, function(data){\r\n                         \$(\"#thirdStep\").html(data);\r\n                       });\r\n                       \$(\"#nextStep\").hide();\r\n                       \$(\"#submitStep\").show();\r\n                     }else{\r\n                       \$(\"#nextStep\").attr(\"data-step\",\"second\");\r\n                       \$(\"#firstStep\").hide();\r\n                       \$(\"#secondStep\").show();\r\n                       \$(\"#nextStep\").show();\r\n                       \$(\"#submitStep\").hide();\r\n                       \$.toast({\r\n                           heading: \"Unsuccessful\",\r\n                           text: \"Lütfen eklemek istediğiniz en az 1 servisi seçin\",\r\n                           icon: \"error\",\r\n                           loader: true,\r\n                           loaderBg: \"#9EC600\"\r\n                       });\r\n                     }\r\n\r\n                }\r\n            });\r\n          </script>\r\n          ";
                                                                echo json_encode(["content" => $return, "title" => "Import Services Without Categories"]);
                                                            } else {
//Code for ajax_data.php
                                                               
if ($action == "import_services_list") {
    $provider_id = isset($_POST["provider"]) ? $_POST["provider"] : 0;
    $category_id = isset($_POST["category"]) ? $_POST["category"] : 0;
    $smmapi = new SMMApi();
    
    // Fetch provider info.
    $provider = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
    $provider->execute(["id" => $provider_id]);
    $provider = $provider->fetch(PDO::FETCH_ASSOC);
    
    if (!$provider) {
        echo '<div class="alert alert-danger">Provider not found. Please select a valid provider.</div>';
        return;
    }
    
    // Fetch all available categories from the database.
    $categoriesQuery = $conn->prepare("SELECT category_id, category_name FROM categories ORDER BY category_line ASC");
    $categoriesQuery->execute();
    $availableCategories = $categoriesQuery->fetchAll(PDO::FETCH_ASSOC);
    
    if ($provider["api_type"] == 1) {
        // 1. Get all services already imported for this provider.
        $stmt = $conn->prepare("SELECT api_service FROM services WHERE service_api = :provider_id");
        $stmt->execute(["provider_id" => $provider_id]);
        // Build an array of service IDs already imported (as strings for safe comparison)
        $existingServices = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        
        // 2. Get services from API.
        try {
            $services = $smmapi->action(
                ["key" => $provider["api_key"], "action" => "services"],
                $provider["api_url"]
            );
            
            if (!$services) {
                throw new Exception("No services returned from provider API");
            }
        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error fetching services from provider: ' . $e->getMessage() . '</div>';
            return;
        }
        
        if ($services) {
            // 3. Group services by category.
            $groupedServices = [];
            $allCategories = [];
            
            foreach ($services as $service) {
                $cat = $service->category;
                $allCategories[$cat] = true;
                
                if (!isset($groupedServices[$cat])) {
                    $groupedServices[$cat] = [];
                }
                $groupedServices[$cat][] = $service;
            }
            
            // Check which categories don't exist in the database
            $newCategories = [];
            foreach (array_keys($allCategories) as $apiCategoryName) {
                $categoryExists = false;
                foreach ($availableCategories as $dbCategory) {
                    if ($dbCategory['category_name'] === $apiCategoryName) {
                        $categoryExists = true;
                        break;
                    }
                }
                
                if (!$categoryExists) {
                    $newCategories[] = $apiCategoryName;
                }
            }
            
            // 4. Output the search box, toggle for existing services, and categorized service list.
            echo '<style>
                    /* Global styles and font improvements */
                    body {
                      font-family: Arial, sans-serif;
                      line-height: 1.6;
                      background: #f9f9f9;
                      color: #333;
                    }

                    .modal-dialog {
                      max-width: 80%;
                      margin: auto;
                    }
                    
                    /* Search input improvements */
                    #searchServices {
                      margin-bottom: 15px;
                      padding: 10px;
                      font-size: 16px;
                      border: 1px solid #ccc;
                      border-radius: 4px;
                      width: 100%;
                      box-sizing: border-box;
                    }
                    
                    /* Toggle button for existing services */
                    #toggleExistingContainer {
                      margin-bottom: 15px;
                      font-size: 14px;
                    }
                    
                    #toggleExistingBtn {
                      cursor: pointer;
                      color: #007bff;
                      text-decoration: none;
                    }
                    
                    #toggleExistingBtn:hover {
                      text-decoration: underline;
                    }
                    
                    /* Category card styling */
                    #servicesContainer .category-group {
                      margin-bottom: 20px;
                      border-radius: 4px;
                      overflow: hidden;
                      background: #fff;
                      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                    }
                    
                    /* Category header default style */
                    #servicesContainer .category-header {
                      background: #007bff;
                      color: #fff;
                      padding: 12px 15px;
                      cursor: pointer;
                      display: flex;
                      flex-wrap: wrap;
                      justify-content: space-between;
                      align-items: center;
                    }
                    
                    /* If all services exist, override header background to grey */
                    #servicesContainer .category-header.all-existing-header {
                      background: #ccc;
                      color: #333;
                    }
                    
                    /* New category indicator */
                    .new-category-badge {
                      display: inline-block;
                      background: #ff7700;
                      color: white;
                      font-size: 11px;
                      padding: 2px 6px;
                      border-radius: 10px;
                      margin-left: 8px;
                      font-weight: normal;
                    }
                    
                    /* Table styling improvements */
                    #servicesContainer .category-services {
                      border-top: 1px solid #007bff;
                      display: none;
                    }
                    
                    #servicesContainer .category-table {
                      width: 100%;
                      margin: 0;
                      border-collapse: collapse;
                    }
                    
                    #servicesContainer .category-table th,
                    #servicesContainer .category-table td {
                      padding: 12px 15px;
                      border: 1px solid #ddd;
                      vertical-align: middle;
                      text-align: left;
                    }
                    
                    #servicesContainer .category-table th {
                      background: #f7f7f7;
                    }
                    
                    .selectService {
                    width:15px;
                   height:15px;
                   border-radius:2px;
                      margin-right: 8px;
                    }
                    
                    .selectCategory {
                   width:15px;
                   height:15px;
                   border-radius:2px;
                      margin-right: 8px;
                    }
                    
                    
                    #servicesContainer .selectCategory {
                      vertical-align: middle;
                      margin-top: 0;
                      margin-right: 8px;
                    }


                    /* Service box styling for refill and cancel options */
                    .service-box {
                      display: inline-block;
                      padding: 4px 8px;
                      margin: 4px 4px 0 0;
                      border-radius: 4px;
                      font-size: 12px;
                      font-weight: bold;
                    }
                    
                    .service-refill {
                      background-color: #d4edda;
                      color: #155724;
                      border: 1px solid #c3e6cb;
                    }
                    
                    .service-cancel {
                      background-color: #f8d7da;
                      color: #721c24;
                      border: 1px solid #f5c6cb;
                    }
                    
                    .service-count-badge {
                      background: #28a745;
                      color: white;
                      padding: 2px 8px;
                      border-radius: 10px;
                      font-size: 12px;
                      margin-left: 8px;
                    }
                    
                    /* Horizontal alignment for service row items */
                    .service-item {
                      display: flex;
                      align-items: center;
                      gap: 10px;
                      padding: 5px 0;
                    }
                    
                    .service-item input.selectService {
                      flex-shrink: 0;
                      margin: 0;
                      margin-top: 3.2px;
                      align-self: flex-start;
                    }
                    

                    /* Service text container split into name and options */
                    .service-text {
                      display: flex;
                      flex-direction: column;
                      margin: 0;
                      padding: 0;
                    }
                    
                    .service-options {
                      margin-top: 8px;
                    }
                    
                    .badge {
                      margin-left: 8px;
                    }
                    
                    /* Category assignment styles */
                    .category-assignment {
                      display: flex;
                      align-items: center;
                      margin-top: 8px;
                      background: rgba(255, 255, 255, 0.2);
                      padding: 5px 10px;
                      border-radius: 4px;
                      font-size: 14px;
                      width: 100%;
                    }
                    
                    .category-assignment-label {
                      font-weight: bold;
                      margin-right: 10px;
                    }
                    
                    .category-selected {
                      margin-right: 10px;
                    }
                    
                    .category-change-btn {
                      background: #fff;
                      color: #007bff;
                      border: none;
                      padding: 2px 8px;
                      border-radius: 3px;
                      cursor: pointer;
                      font-size: 12px;
                    }
                    
                    .category-save-btn {
                      background: #28a745;
                      color: #fff;
                      border: none;
                      padding: 2px 8px;
                      border-radius: 3px;
                      cursor: pointer;
                      font-size: 12px;
                      margin-left: 5px;
                    }
                    
                    .category-dropdown {
                      padding: 2px 5px;
                      border-radius: 3px;
                      border: 1px solid #ccc;
                      color:black;
                    }
                    


                    /* Create new category option */
                    .create-new-option {
                      background-color: #f0f8ff;
                      color: #0066cc;
                    }
                    
                    /* Category info alert */
                    .category-info-alert {
                      margin-bottom: 15px;
                      padding: 10px 15px;
                      border-radius: 4px;
                      background-color: #e7f3fe;
                      border-left: 5px solid #2196F3;
                      color: #0c5460;
                    }
                    
                    /* Responsive improvements */
                    @media (max-width: 768px) {
                      #servicesContainer .category-header, 
                      #servicesContainer .category-table th, 
                      #servicesContainer .category-table td {
                        font-size: 14px;
                        padding: 10px;
                      }
                      
                      .category-assignment {
                        flex-direction: column;
                        align-items: flex-start;
                      }
                      
                      .category-change-btn,
                      .category-save-btn {
                        margin-top: 5px;
                      }
                    }
                    
                    #servicesContainer .selectCategory {
                      vertical-align: middle;
                      margin-top: -3px;
                    }

                    .dropdown-menu {
    border:1px solid black;
  }

                  </style>';
            
            // Ensure Font Awesome is loaded.
            echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css" 
      integrity="sha256-AbA177XfpSnFEvgpYu1jMygiLabzPCJCRIBtR5jGc0k=" 
      crossorigin="anonymous" referrerpolicy="no-referrer" />';
            
            
            // Search input field.
            echo '<input type="text" id="searchServices" placeholder="Search services...">';
            
            // Toggle button for existing services.
            echo '<div id="toggleExistingContainer">
                    <a href="#" id="toggleExistingBtn"><i class="fa-solid fa-eye-slash"></i> Hide added services</a>
                  </div>';
            
            // Service counter.
            echo '<div class="mb-3">
                    <span>Selected: <span id="selectedCount" class="service-count-badge">0</span></span>
                  </div>';
            
            echo '<div id="servicesContainer">';
            
            foreach ($groupedServices as $categoryName => $categoryServices) {
                $count = count($categoryServices);
                $categoryId = 'cat-' . preg_replace('/[^a-zA-Z0-9]/', '', $categoryName);
                
                // Check if this is a new category
                $isNewCategory = in_array($categoryName, $newCategories);
                
                // Normalize service IDs.
                $categoryServiceIds = array_map(function($service) {
                    return (string)$service->service;
                }, $categoryServices);
                
                // Count existing services.
                $existingCount = 0;
                foreach ($categoryServiceIds as $serviceId) {
                    if (in_array($serviceId, $existingServices)) {
                        $existingCount++;
                    }
                }
                $allExisting = ($existingCount == $count);
                
                echo '<div class="category-group" id="' . $categoryId . '" data-total="' . $count . '" data-existing="' . $existingCount . '">';
                
                // Set header class conditionally.
                $headerClass = "category-header";
                if ($allExisting) {
                    $headerClass .= " all-existing-header";
                }
                
                // Category header.
                echo '<div class="' . $headerClass . '" data-catname="' . htmlspecialchars($categoryName) . '">';
                
                // First row with category name and checkbox.
                echo '<span class="cat-name">';
                if ($allExisting) {
                    echo '<input type="checkbox" class="selectCategory" data-category="' . htmlspecialchars($categoryName) . '" disabled> ' 
                         . htmlspecialchars($categoryName) . ' <small class="text-muted">(All services exist)</small>';
                } else {
                    echo '<input type="checkbox" class="selectCategory" data-category="' . htmlspecialchars($categoryName) . '"> ' 
                         . htmlspecialchars($categoryName);
                         
                    
                    echo ' <small class="text-muted">(' . ($count - $existingCount) . ' new)</small>';
                }
                echo '</span>';
                
                echo '<span class="toggle-text">Show services (' . $count . ') <i class="fa-solid fa-caret-down"></i></span>';
                
                // Category assignment section (inside header)
                echo '<div class="category-assignment" id="assignment-' . $categoryId . '">';
                echo '<span class="category-assignment-label">Assigned →</span>';
                
                // Default display of selected category (from provider)
                $displayValue = $isNewCategory ? $categoryName . '' : $categoryName;
                echo '<span class="category-selected" id="selected-' . $categoryId . '">' . htmlspecialchars($displayValue) . '</span>';
                
                // Change button
                echo '<button class="category-change-btn" data-category="' . htmlspecialchars($categoryName) . '" data-categoryid="' . $categoryId . '">Change</button>';
                
                // Hidden dropdown (shown when Change is clicked)
                echo '<select class="category-dropdown" id="dropdown-' . $categoryId . '" style="display: none;" data-original="' . htmlspecialchars($categoryName) . '">';
                
                // Option to keep original (or create new) category
                if ($isNewCategory) {
                    echo '<option value="' . htmlspecialchars($categoryName) . '" class="create-new-option">' . htmlspecialchars($categoryName) . ' (Default)</option>';
                } else {
                    echo '<option value="' . htmlspecialchars($categoryName) . '">' . htmlspecialchars($categoryName) . ' (Default)</option>';
                }
                
                // Add all available categories from database.
                foreach ($availableCategories as $category) {
                    echo '<option value="' . $category['category_id'] . '">' . htmlspecialchars($category['category_name']) . '</option>';
                }
                
                echo '</select>';
                
                // Save button (hidden by default)
                echo '<button class="category-save-btn" id="save-' . $categoryId . '" style="display: none;">Save</button>';
                
                // Hidden input to store the category mapping.
                echo '<input type="hidden" name="category_mapping[' . htmlspecialchars($categoryName) . ']" id="mapping-' . $categoryId . '" value="">';
                
                echo '</div>'; // End category assignment.
                
                echo '</div>'; // End category header.
                
                // Category services container.
                echo '<div class="category-services">';
                echo '<table class="table category-table">';
                echo '<thead><tr><th>Services</th><th>Rate</th></tr></thead>';
                echo '<tbody>';
                foreach ($categoryServices as $service) {
                    $isExisting = in_array((string)$service->service, $existingServices);
                    $disabled = $isExisting ? ' disabled' : '';
                    $disabledClass = $isExisting ? ' text-muted' : '';
                    
                    echo '<tr class="service-row' . $disabledClass . '">';
                    echo '<td>';
                    // Flex container for horizontal alignment.
                    echo '<div class="service-item">';
                      // Modified to include the category name as a data attribute and persistent hidden input
                      $sid = htmlspecialchars($service->service);
                      echo '<input type="checkbox" class="selectService service-check" name="services[]" '
                           . 'data-provider="' . $provider["id"] . '" '
                           . 'data-category="' . htmlspecialchars($categoryName) . '" '
                           . 'data-existing="' . ($isExisting ? '1' : '0') . '" '
                           . 'data-id="' . $sid . '" '
                           . 'value="' . $sid . '"' . $disabled . '>';
                      // Hidden input to persist per-service category selection to backend
                      echo '<input type="hidden" name="service_category[' . $sid . ']" value="' . htmlspecialchars($category_id) . '" />';
                      echo '<div class="service-text">';
                        echo '<div class="service-name">';
                          echo '<strong>' . htmlspecialchars($service->service) . '</strong> - ' . htmlspecialchars($service->name);
                          if ($isExisting) {
                              echo ' <span class="badge badge-secondary">Already exists</span>';
                          }
                        echo '</div>';
                        echo '<div class="service-options">';
                          if (!empty($service->refill)) {
                              echo '<span class="service-box service-refill"><i class="fa-solid fa-recycle"></i> Refill</span>';
                          }
                          if (!empty($service->cancel)) {
                              echo '<span class="service-box service-cancel"><i class="fa-solid fa-ban"></i> Cancel</span>';
                          }
                        echo '</div>';
                      echo '</div>';
                    echo '</div>'; // End .service-item.
                    echo '</td>';
                    echo '<td>' . priceFormat($service->rate) . '</td>';
                    echo '</tr>';
                }
                echo '</tbody>';
                echo '</table>';
                echo '</div>'; // End .category-services.
                echo '</div>'; // End .category-group.
            }
            echo '</div>'; // End #servicesContainer.
            
            // Hidden input for category.
            echo '<input type="hidden" name="category" value="' . $category_id . '">';
            
            // Hidden input to track which categories are new and should be created
            echo '<input type="hidden" id="new_categories" name="new_categories" value="' . htmlspecialchars(json_encode($newCategories)) . '">';
            ?>
            
            <script>
           // Improved JavaScript without console.log statements

$(document).ready(function(){
    var showAdded = true; // Default state: show existing services.
    
    // Get new categories from hidden input
    var newCategories = [];
    try {
        newCategories = JSON.parse($('#new_categories').val());
    } catch (e) {
        // Silent error handling
    }
    
    // Toggle button for added services.
    $('#toggleExistingBtn').on('click', function(e) {
        e.preventDefault();
        showAdded = !showAdded;
        if (showAdded) {
            $(this).html('<i class="fa-solid fa-eye-slash"></i> Hide added services');
        } else {
            $(this).html('<i class="fa-solid fa-eye"></i> Show added services');
        }
        filterRows();
    });
    
    function filterRows() {
        var query = $('#searchServices').val().toLowerCase().trim();
        
        $('.category-group').each(function(){
            var $group = $(this);
            var visibleCount = 0;
            
            $group.find('.service-row').each(function(){
                var $row = $(this);
                var rowText = $row.text().toLowerCase();
                var match = query === '' || rowText.includes(query);
                var isExisting = $row.find('.selectService').attr('data-existing') === "1";
                if (!showAdded && isExisting) { match = false; }
                $row.toggle(match);
                if (match) { visibleCount++; }
            });
            
            if (visibleCount > 0) {
                $group.show();
                if ($group.find('.category-services').is(':visible')) {
                    $group.find('.toggle-text').html('Hide services (' + visibleCount + ') <i class="fa-solid fa-caret-up"></i>');
                } else {
                    $group.find('.toggle-text').html('Show services (' + visibleCount + ') <i class="fa-solid fa-caret-down"></i>');
                }
            } else {
                $group.hide();
            }
        });
    }
    
    $('#searchServices').on('keyup', filterRows);
    
    $('.category-header').click(function(e){
        if ($(e.target).hasClass('selectCategory') || $(e.target).is('label')) return;
        
        var $header = $(this);
        var $servicesDiv = $header.next('.category-services');
        var totalCount = $servicesDiv.find('tbody tr').length;
        
        if ($servicesDiv.is(':visible')) {
            $servicesDiv.slideUp();
            $header.find('.toggle-text').html('Show services (' + totalCount + ') <i class="fa-solid fa-caret-down"></i>');
        } else {
            $servicesDiv.slideDown();
            $header.find('.toggle-text').html('Hide services (' + totalCount + ') <i class="fa-solid fa-caret-up"></i>');
        }
    });
    
    function updateSelectedCount() {
        var count = $('.selectService:checked:not(:disabled)').length;
        $('#selectedCount').text(count);
        if (window.parent && window.parent.document.getElementById('nextStep')) {
            window.parent.document.getElementById('nextStep').disabled = count === 0;
        }
    }

    // Client-side persistent selection state for import wizard
    var importState = { selected: new Set() };

    function persistSelections() {
        var arr = Array.from(importState.selected);
        try { sessionStorage.setItem('importSelectedServices', JSON.stringify(arr)); } catch (e) {}
        if (!$('#selected-services-json').length) {
            $('<input>').attr({type:'hidden', id:'selected-services-json', name:'selected_services_json', value: JSON.stringify(arr)}).appendTo('form');
        } else {
            $('#selected-services-json').val(JSON.stringify(arr));
        }
    }

    function hydrateSelectionsFromStorage() {
        var raw = null;
        try { raw = sessionStorage.getItem('importSelectedServices'); } catch (e) { raw = null; }
        if (!raw) return;
        try {
            var arr = JSON.parse(raw) || [];
            importState.selected = new Set(arr.map(String));
            arr.forEach(function(id){ $('input.service-check[data-id="'+id+'"]').prop('checked', true); });
        } catch (e) {}
        updateNextButton();
    }

    function updateNextButton() {
        var enabled = importState.selected.size > 0;
        if (window.parent && window.parent.document.getElementById('nextStep')) {
            window.parent.document.getElementById('nextStep').disabled = !enabled;
        }
        // Also update modal-specific next button if present
        var hasAny = $('#secondStep').find('input.selectService:checked').length > 0;
        $('#nextStep').prop('disabled', !hasAny);
    }

    // Utility: ensure hidden input exists/updated inside the modal form
    function setOrUpdateHidden(name, value) {
        var $f = $('#importWithCategoriesForm');
        if (!$f.length) $f = $('form');
        var selector = 'input[type="hidden"][name="' + name.replace(/([\[\]])/g, '\\$1') + '"]';
        var $h = $f.find(selector);
        if ($h.length) $h.val(value);
        else $f.append('<input type="hidden" name="' + name + '" value="' + value + '">');
    }

    function buildAllMappingsJson() {
        var mappings = {};
        $('#importWithCategoriesForm').find('input[name^="category_mapping["]').each(function () {
            var match = this.name.match(/^category_mapping\[(.*)\]$/);
            if (match) mappings[match[1]] = this.value;
        });
        setOrUpdateHidden('all_category_mappings', JSON.stringify(mappings));
    }

    // Ensure persistent wizard-level hidden inputs (provider id, selected services JSON)
    function ensureWizardStateInputs() {
        // modal container that persists between step loads
        var $modal = $('#modalDiv');
        if (!$modal.length) $modal = $('body');

        if (!$('#selected-provider-id').length) {
            $('<input>', { type: 'hidden', id: 'selected-provider-id', name: 'selected_provider_id', value: '' }).appendTo($modal);
        }
        if (!$('#selected-services-json').length) {
            $('<input>', { type: 'hidden', id: 'selected-services-json', name: 'selected_services_json', value: '[]' }).appendTo($modal);
        }
    }

    function readProviderId() {
        return ($('#selected-provider-id').val() || '').trim();
    }
    function writeProviderId(v) {
        $('#selected-provider-id').val((v || '').trim());
    }

    function updateStep1NextButton() {
        // Use the main next button (#nextStep) for Step 1; button id btnGoToStep2 may not exist.
        var enabled = !!readProviderId();
        $('#nextStep').prop('disabled', !enabled);
        // Also update optional stable id if present
        if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', !enabled);
    }

    function initStep1AfterLoad() {
        // restore provider select value into the Step 1 select with id #provider
        var saved = readProviderId();
        if (saved) {
            try { $('#provider').val(saved).trigger('change'); } catch (e) {}
        }
        updateStep1NextButton();
        // As a fallback, if we have a saved provider ensure Next is enabled
        if (saved) {
            try { $('#nextStep').prop('disabled', false); } catch (e) {}
            if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', false);
        }
    }

    // when provider select changes, persist and toggle button
    $(document).on('change', '#provider', function() {
        var v = $(this).val();
        writeProviderId(v);
        updateStep1NextButton();
    });

    // Call ensureWizardStateInputs at script init so hidden inputs exist outside step content
    try { ensureWizardStateInputs(); } catch(e){}

    // 1) When a service checkbox changes, update state
    $(document).on('change', 'input.service-check', function() {
      var id = String($(this).data('id'));
      if (this.checked) importState.selected.add(id); else importState.selected.delete(id);
      persistSelections();
      updateNextButton();
    });

    // 2) Mirror per-service category dropdown changes into hidden inputs
    $(document).on('change', '.service-category-select', function() {
      var sid = $(this).data('service-id');
      var val = $(this).val();
      $('input[name="service_category['+sid+']"]').val(val);
    });

    // 3) When entering step 2 (re-showing panel) rehydrate selections
    function onEnterStep2() {
      hydrateSelectionsFromStorage();
      $('.service-category-select').each(function(){ var sid = $(this).data('service-id'); var val = $(this).val(); $('input[name="service_category['+sid+']"]').val(val); });
    }

    // Hook common back/prev buttons to rehydrate when returning to step2
    $(document).on('click', '#prevToStep2Btn, #goBackToChooseServices, .btn-prev-step-2', function(){ setTimeout(onEnterStep2, 0); });

    // Ensure we persist before going forward
    $(document).on('click', '#nextStep, #nextStepBtn', function(){ persistSelections(); });
    
    $('.selectCategory').on('change', function(){
        var isChecked = $(this).prop('checked');
        $(this).closest('.category-group').find('.selectService:not([data-existing="1"]):not(:disabled)').prop('checked', isChecked);
        updateSelectedCount();
    });
    
    $('.selectService').on('change', function() {
        var $categoryGroup = $(this).closest('.category-group');
        var $categoryCheckbox = $categoryGroup.find('.selectCategory');
        if ($categoryCheckbox.prop('disabled')) return;
        
        var availableServices = $categoryGroup.find('.selectService:not([data-existing="1"]):not(:disabled)');
        var totalAvailable = availableServices.length;
        var selectedAvailable = availableServices.filter(':checked').length;
        
        if (selectedAvailable === 0) {
            $categoryCheckbox.prop('checked', false).prop('indeterminate', false);
        } else if (selectedAvailable === totalAvailable) {
            $categoryCheckbox.prop('checked', true).prop('indeterminate', false);
        } else {
            $categoryCheckbox.prop('indeterminate', true);
        }
        updateSelectedCount();
    });
    
    // Category assignment functionality
    $('.category-change-btn').click(function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var categoryId = $(this).data('categoryid');
        // Hide the selected text and Change button
        $('#selected-' + categoryId).hide();
        $(this).hide();
        
        // Show the dropdown and Save button
        $('#dropdown-' + categoryId).show();
        $('#save-' + categoryId).show();
    });
    
    // Improved category save button handler
    $('.category-save-btn').click(function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var categoryId = $(this).attr('id').replace('save-', '');
        var $dropdown = $('#dropdown-' + categoryId);
        var selectedValue = $dropdown.val();
        var selectedText = $dropdown.find('option:selected').text();
        var originalCategory = $dropdown.data('original');
        var isNewCategory = newCategories.includes(originalCategory);
        
        // If "Create new" option is selected (value is the original category name)
        if (isNewCategory && selectedValue === originalCategory) {
            // Leave the value as a string (category name) to signal that a new category should be created
            selectedText = originalCategory + '';
        } else {
            // Otherwise it's an existing category ID, which is numeric
            
            // Remove any explanatory text
            if (selectedText.includes(' (Default)')) {
                selectedText = selectedText.replace(' (Default)', '');
            } else if (selectedText.includes(' (Create new)')) {
                selectedText = selectedText.replace(' (Create new)', '');
            }
        }
        
        // Update the selected category display
        $('#selected-' + categoryId).text(selectedText);
        
        // Update the hidden input for form submission
        var $hiddenInput = $('#mapping-' + categoryId);
        $hiddenInput.val(selectedValue);
        
        // Hide the dropdown and Save button
        $dropdown.hide();
        $(this).hide();
        
        // Show the selected text and Change button
        $('#selected-' + categoryId).show();
        $('.category-change-btn[data-categoryid="' + categoryId + '"]').show();
        
        // Update all service checkboxes in this category group
        $('#' + categoryId).find('.selectService').each(function() {
            // Update data-category attribute 
            $(this).attr('data-category', selectedValue);
        });
    });
    
    // Add validation before form submission
    if (window.parent && window.parent.document.getElementById('nextStep')) {
        $(window.parent.document.getElementById('nextStep')).on('click', function() {
            if ($(this).attr('data-step') === 'second') {
                // Process category mappings
                var mappings = {};
                $('input[name^="category_mapping"]').each(function() {
                    var name = $(this).attr('name');
                    var catName = name.match(/category_mapping\[(.*?)\]/)[1];
                    var value = $(this).val();
                    
                    mappings[catName] = value;
                });
                
                // Store mappings in a hidden field
                if (!$('#all_category_mappings').length) {
                    $('<input>').attr({
                        type: 'hidden',
                        id: 'all_category_mappings',
                        name: 'all_category_mappings',
                        value: JSON.stringify(mappings)
                    }).appendTo('form');
                } else {
                    $('#all_category_mappings').val(JSON.stringify(mappings));
                }
                
                // Prepare selected services data
                var selectedServices = [];
                $('.selectService:checked:not(:disabled)').each(function() {
                    var serviceId = $(this).val();
                    var categoryInfo = $(this).attr('data-target-category') || $(this).attr('data-category');
                    
                    selectedServices.push({
                        id: serviceId,
                        price: $(this).closest('tr').find('td:last').text().trim(),
                        category: categoryInfo
                    });
                });
                
                // Store this in a hidden input for the next step
                if (!$('#selected_services_data').length) {
                    $('<input>').attr({
                        type: 'hidden',
                        id: 'selected_services_data',
                        name: 'selected_services_data',
                        value: JSON.stringify(selectedServices)
                    }).appendTo('form');
                } else {
                    $('#selected_services_data').val(JSON.stringify(selectedServices));
                }
            }
        });
    }
    
    // Prevent clicks in the category assignment area (and its children) from triggering the header click.
    $('.category-assignment, .category-assignment *, .category-change-btn, .category-save-btn, .category-dropdown').click(function(e) {
        e.stopPropagation();
    });
    
    updateSelectedCount();
});
            </script>
            
            <?php
        } else {
            echo '<div class="alert alert-danger">Failed to retrieve services from provider API. Please check your connection and try again later.</div>';
        }
    } else {
        echo '<div class="alert alert-warning">This provider type is not supported for importing services.</div>';
    }
}







elseif ($action == "import_service") {
    $providers = $conn->prepare("SELECT * FROM service_api ORDER BY api_name");
    $providers->execute();
    $providers = $providers->fetchAll(PDO::FETCH_ASSOC);

    $return = <<<HTML
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/css/selectize.bootstrap3.min.css" integrity="sha256-ze/OEYGcFbPRmvCnrSeKbRTtjG4vGLHXgOqsyLFTRjg=" crossorigin="anonymous" />
<style>
  /* Loader Icon */
  .loader-icon {
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      color: #555;
      padding: 20px;
      margin: 20px 0;
  }
  .loader-icon i {
      margin-right: 10px;
      font-size: 24px;
      color: #9EC600;
  }
  /* Fixed modal footer using sticky positioning */
  .modal-footer {
      position: sticky;
      bottom: 0;
      left: 0;
      right: 0;
      background: #fff;
      border-top: 1px solid #e5e5e5;
      padding: 10px 20px;
      z-index: 1;
  }
  /* Ensure the modal body has enough bottom padding so content isn't hidden behind the sticky footer */
  .modal-body { 
  padding-bottom: 30px; 

  
  }
  
  
  .selectize-dropdown-content{
      z-index:9999;
  }
  
  /* Step indicators */
  .steps-indicator { display: flex; margin-bottom: 20px; }
  .step {
      flex: 1;
      text-align: center;
      padding: 10px;
      background: #f8f9fa;
      border: 1px solid #e9ecef;
      position: relative;
  }
  .step.active {
      background: #e9f5ff;
      border-color: #007bff;
      font-weight: bold;
  }
  .step.completed { background: #d4edda; border-color: #28a745; }
  .step:not(:last-child):after {
      content: '';
      position: absolute;
      right: -10px;
      top: 50%;
      transform: translateY(-50%);
      width: 20px;
      height: 2px;
      background: #dee2e6;
      z-index: 1;
  }


  .dropdown-menu {
    border:1px solid black;
  }
  
</style>
<form class="form" action="
HTML;
    $return .= site_url("admin/services/get_service_add/");
    $return .= <<<HTML
" method="post" data-xhr="true">
  <div class="modal-body">
    <!-- Step indicators -->
    <div class="steps-indicator">
      <div class="step active"><span>1. Select Provider</span></div>
      <div class="step"><span>2. Choose Services</span></div>
      <div class="step"><span>3. Configure Pricing</span></div>
    </div>
    <div id="firstStep">
      <div class="service-mode__block">
        <div class="form-group">
          <label>Service Provider</label>
          <select class="form-control" name="provider" id="provider">
            
HTML;
    foreach ($providers as $provider) {
        $return .= '<option value="' . $provider["id"] . '">' . htmlspecialchars($provider["api_name"]) . '</option>';
    }
    $return .= <<<HTML
          </select>
        </div>
      </div>
    </div>
    <div id="secondStep"></div>
    <div id="thirdStep"></div>
  </div>
  <div class="modal-footer">
    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
    <button type="button" class="btn btn-secondary" id="prevStep" style="display:none;">Previous</button>
    <button type="button" class="btn btn-primary" id="nextStep" data-step="first" disabled>Next step</button>
    <button type="submit" class="btn btn-success" id="submitStep" style="display:none;">Add services</button>
  </div>
</form>

<!-- Inline scripts to avoid external dependency -->
<script>
(function() {
    // Load script dynamically
    function loadScript(url, callback) {
        var script = document.createElement('script');
        script.type = 'text/javascript';
        script.src = url;
        
        script.onload = function() {
            if (callback) callback(true);
        };
        
        script.onerror = function() {
            if (callback) callback(false);
        };
        
        document.head.appendChild(script);
    }
    
    // Initialize selectize
    function initializeSelectize() {
        if (typeof jQuery === 'undefined') {
            loadScript('https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js', function(success) {
                if (success) {
                    loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
                        if (success) initializeSelectize();
                    });
                }
            });
            return;
        }
        
        if (typeof jQuery.fn.selectize === 'undefined') {
            loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
                if (success) initializeSelectize();
            });
            return;
        }
        
        var $ = jQuery;
        var providerSelect = $('#provider');
        
        if (providerSelect.length === 0) {
            return;
        }
        
        // Check if it's already selectized
        if (providerSelect[0].selectize) {
            providerSelect[0].selectize.destroy();
        }
        
        try {
            var selectize = providerSelect.selectize({
                placeholder: 'Choose provider',
                allowEmptyOption: true,
                create: false,
                sortField: 'text',
                selectOnTab: true,
                onInitialize: function() {
                    this.setValue('', false);
                },
                onChange: function(value) {
                    $("#nextStep").prop('disabled', !value);
                }
            });
        } catch (e) {
            console.error('Error initializing Selectize:', e);
        }
    }
    
    // Global variables to track state
    var currentStep = "first";
    var servicesLoaded = false;
    
    // Initialize the form functionalities
    function initializeForm() {
        if (typeof jQuery === 'undefined') {
            return;
        }
        
        var $ = jQuery;
        
        $("#submitStep, #prevStep").hide();
        
        function navigateToStep(step) {
            if (step === "first") {
                $(".steps-indicator .step").removeClass("active completed");
                $(".steps-indicator .step:nth-child(1)").addClass("active");
                $("#firstStep").show(); $("#secondStep, #thirdStep").hide();
                $("#prevStep").hide(); $("#nextStep").show().attr("data-step", "first"); $("#submitStep").hide();
                servicesLoaded = false;
            } else if (step === "second") {
                $(".steps-indicator .step").removeClass("active completed");
                $(".steps-indicator .step:nth-child(1)").addClass("completed");
                $(".steps-indicator .step:nth-child(2)").addClass("active");
                $("#firstStep").hide(); $("#secondStep").show(); $("#thirdStep").hide();
                $("#prevStep").show(); $("#nextStep").show().attr("data-step", "second"); $("#submitStep").hide();
                // Initially disable next button until services are loaded and selected
                $("#nextStep").prop("disabled", true);
                // If we navigated back into step 2, re-evaluate the next button in case selections persisted
                setTimeout(function(){ if (typeof updateNextStepButton === 'function') updateNextStepButton(); }, 0);
            } else if (step === "third") {
                $(".steps-indicator .step").removeClass("active completed");
                $(".steps-indicator .step:nth-child(1), .steps-indicator .step:nth-child(2)").addClass("completed");
                $(".steps-indicator .step:nth-child(3)").addClass("active");
                $("#firstStep, #secondStep").hide(); $("#thirdStep").show();
                $("#prevStep").show(); $("#nextStep").hide(); $("#submitStep").show();
            }
            
            currentStep = step;
        }
        
        // Remove any existing event listeners to prevent duplicates
        $(document).off("click", "#prevStep");
        $(document).off("click", "#nextStep");
        $(document).off("change", ".selectService");
        
        // Add event listeners with delegation
        $(document).on("click", "#prevStep", function() {
            if (currentStep === "second") {
                navigateToStep("first");
                // rehydrate Step 1 after navigation completes
                setTimeout(function(){ try { initStep1AfterLoad(); } catch(e){} }, 0);
                // Ensure Next button is enabled shortly after rehydration (fallback for race conditions)
                setTimeout(function(){ try { if (readProviderId()) { $('#nextStep').prop('disabled', false); if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', false); } } catch(e){} }, 50);
                setTimeout(function(){ try { if (readProviderId()) { $('#nextStep').prop('disabled', false); if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', false); } } catch(e){} }, 250);
            }
            else if (currentStep === "third") {
                navigateToStep("second");
                // rehydrate Step 2 after navigation completes
                setTimeout(function(){ try { initStep2AfterLoad(); } catch(e){} }, 0);
            }
        });
        
        function updateNextStepButton() {
            if (currentStep === "second") {
                var count = $(".selectService:checked:not(:disabled)").length;
                $("#nextStep").prop("disabled", count === 0);
            }
        }
        
        // Delegate the change event for service checkboxes
        $(document).on("change", ".selectService", function() {
            updateNextStepButton();
        });
        
        $(document).on("click", "#nextStep", function() {
            var now_step = $(this).attr("data-step");
            var provider = $("#provider").val();
            
            if (now_step === "first") {
                if (!provider) {
                    if (typeof $.toast !== 'undefined') {
                        $.toast({ 
                            heading: "Unsuccessful", 
                            text: "Please select service provider", 
                            icon: "error", 
                            loader: true, 
                            loaderBg: "#9EC600" 
                        });
                    } else {
                        alert("Please select service provider");
                    }
                } else {
                    // Navigate to second step first
                    navigateToStep("second");
                    servicesLoaded = false;
                    
                    // Show loading indicator
                    $("#secondStep").html('<div class="loader-icon"><i class="fa fa-spinner fa-spin"></i> Loading services...</div>');
                    
                    // Load services
                    $.ajax({
                        url: "admin/ajax_data",
                        type: "POST",
                        data: { 
                            provider: provider, 
                            category: "",
                            action: "import_services_list" 
                        },
                        success: function(data) {
                            $("#secondStep").html(data);
                            servicesLoaded = true;
                            updateNextStepButton();
                        },
                        error: function(xhr, status, error) {
                            console.error('Error loading services:', error);
                            $("#secondStep").html('<div class="alert alert-danger">Failed to load services. Please try again later.</div>');
                            servicesLoaded = false;
                            $("#nextStep").prop("disabled", true);
                        }
                    });
                }
            } else if (now_step === "second") {
                // Only proceed if services have been loaded
                if (!servicesLoaded) {
                    if (typeof $.toast !== 'undefined') {
                        $.toast({ 
                            heading: "Unsuccessful", 
                            text: "Please wait for services to load", 
                            icon: "error", 
                            loader: true, 
                            loaderBg: "#9EC600" 
                        });
                    } else {
                        alert("Please wait for services to load");
                    }
                    return;
                }
                
                var services = [];
                $(".selectService:checked:not(:disabled)").each(function() {
                    services.push({ 
                        id: $(this).val(), 
                        category: $(this).attr("data-category") 
                    });
                });
                
                if (services.length === 0) {
                    if (typeof $.toast !== 'undefined') {
                        $.toast({ 
                            heading: "Unsuccessful", 
                            text: "Please select at least 1 service you want to add", 
                            icon: "error", 
                            loader: true, 
                            loaderBg: "#9EC600" 
                        });
                    } else {
                        alert("Please select at least 1 service you want to add");
                    }
                    return;
                }
                
                navigateToStep("third");
                $("#thirdStep").html('<div class="loader-icon"><i class="fa fa-spinner fa-spin"></i> Loading pricing details...</div>');
                
                $.ajax({
                    url: "admin/ajax_data",
                    type: "POST",
                    data: { 
                        provider: provider, 
                        action: "import_services_last", 
                        services: services 
                    },
                    success: function(data) {
                        $("#thirdStep").html(data);
                    },
                    error: function(xhr, status, error) {
                        console.error('Error loading pricing details:', error);
                        $("#thirdStep").html('<div class="alert alert-danger">Failed to load service details. Please try again later.</div>');
                    }
                });
            }
        });
    }
    
    // Main initialization function
    function initialize() {
        if (typeof jQuery === 'undefined') {
            loadScript('https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js', function(success) {
                if (success) {
                    loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
                        if (success) {
                            initializeForm();
                            initializeSelectize();
                        }
                    });
                }
            });
        } else if (typeof jQuery.fn.selectize === 'undefined') {
            loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
                if (success) {
                    initializeForm();
                    initializeSelectize();
                }
            });
        } else {
            initializeForm();
            initializeSelectize();
        }
        
        // Setup observer to reinitialize if modal is shown/hidden
        if (typeof MutationObserver !== 'undefined') {
            var targetNode = document.querySelector('.modal');
            if (targetNode) {
                var observer = new MutationObserver(function(mutations) {
                    mutations.forEach(function(mutation) {
                        if (mutation.attributeName === 'class' && targetNode.classList.contains('show')) {
                            // Modal is shown, initialize selectize with delay
                            setTimeout(function() {
                                initializeSelectize();
                                initializeForm(); // Reinitialize form to reset state
                            }, 300);
                        }
                    });
                });
                
                observer.observe(targetNode, { attributes: true });
            }
        }
    }
    
    // Start initialization
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        setTimeout(initialize, 100); // Short delay to ensure DOM is ready
    }
    
    // Try again after a longer delay as a fallback
    setTimeout(initialize, 500);
})();
</script>
HTML;

    echo json_encode(["content" => $return, "title" => "Import Services With Categories"]);
}



else {
if ($action == "import_services_last") {
    // Validate and obtain POST data
    $provider_id = $_POST["provider"] ?? null;
    if (!$provider_id) {
        exit("Provider ID not provided");
    }
    
    // Capture the category mapping from the form
    $categoryMapping = $_POST["category_mapping"] ?? [];
    
    // Fetch provider information
    $smmapi = new SMMApi();
    $stmt = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
    $stmt->execute(["id" => $provider_id]);
    $provider = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$provider) {
        exit("Provider not found");
    }
    
    // Get API services from provider
    $apiServices = $smmapi->action(
        ["key" => $provider["api_key"], "action" => "services"],
        $provider["api_url"]
    );
    
    // Debug: Check if API services were retrieved
    if (empty($apiServices)) {
        echo "<div style='color: red; padding: 20px; background: #ffeeee; border: 1px solid #ffcccc; margin-bottom: 20px;'>
                No services returned from API. Please check your API connection.
              </div>";
    }
    
    // Get services from POST
    $services = $_POST["services"] ?? [];
    
    // Debug: Check if services were selected
    if (empty($services)) {
        echo "<div style='color: red; padding: 20px; background: #ffeeee; border: 1px solid #ffcccc; margin-bottom: 20px;'>
                No services selected. Please go back and select services to import.
              </div>";
    }
    
    // Process services to use the correct categories
    $processedServices = [];
    foreach ($services as $service) {
        $serviceItem = (object)$service;
        $originalCategoryName = "";
        foreach ($apiServices as $apiService) {
            if ($apiService->service == $serviceItem->id) {
                $originalCategoryName = $apiService->category;
                break;
            }
        }
        // Apply mapping if available
        if (!empty($originalCategoryName) && isset($categoryMapping[$originalCategoryName]) && !empty($categoryMapping[$originalCategoryName])) {
            $serviceItem->category = $categoryMapping[$originalCategoryName];
        }
        $processedServices[] = $serviceItem;
    }
    
    // Group by category (fallback grouping if array_group_by function is not available)
    $grouped = [];
    if (function_exists('array_group_by')) {
        $grouped = array_group_by($processedServices, "category");
    } else {
        foreach ($processedServices as $item) {
            $cat = isset($item->category) ? $item->category : 'uncategorized';
            if (!isset($grouped[$cat])) {
                $grouped[$cat] = [];
            }
            $grouped[$cat][] = $item;
        }
    }
    ?>
   
    
    <style>

        
        :root {
          --primary-color: #3B82F6;
          --secondary-color: #6366F1;
          --accent-color: #8B5CF6;
          --success-color: #10B981;
          --danger-color: #EF4444;
          --warning-color: #F59E0B;
          --background-light: #F8FAFC;
          --text-primary: #1E293B;
          --text-secondary: #64748B;
          --border-color: #E2E8F0;
          --radius-lg: 12px;
          --radius-md: 8px;
          --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
          --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
        }

        
        .services-import * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
        }
        
        .services-import {
            display: flex;
            flex-direction: column;
            background: #fff;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            margin: 20px;
        }
        
        .services-import__fields {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 1.5rem;
            padding: 2rem;
            background: var(--background-light);
            border-bottom: 1px solid var(--border-color);
        }
        
        .services-import__step3-field {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            max-width: 200px;
            width: 100%;
        }
        
        #raise-fixed,
        #raise-percent {
            width: 100%;
            padding-top: 2rem;
        }
        
        .services-import__step3-plus {
            font-size: 2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0.5rem 1rem;
            min-width: 3rem;
            background: var(--background-light);
            border-radius: var(--radius);
        }
        
        .services-import__step3-actions {
            margin-left: auto;
        }
        
        .services-import input[type="number"],
        .services-import input[type="text"] {
            padding: 1rem;
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
        }
        
        .services-import input[type="number"]:focus,
        .services-import input[type="text"]:focus,
        .services-import textarea:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        
        .services-import__placeholder-title {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-secondary);
            margin-bottom: 0.25rem;
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius);
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
        }
        
        .btn-primary {
            background: var(--primary-color);
            color: white;
            border: none;
        }
        
        .btn-primary:hover {
            background: var(--secondary-color);
        }
        
        .btn-secondary {
            background: var(--background-light);
            color: var(--text-primary);
            border: 1px solid var(--border-color);
        }
        
        .btn-secondary:hover {
            background: var(--border-color);
        }
        
        .services-import__scroll-wrap {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
            max-height: 70vh;
        }
        
        .providerCategory {
            margin-bottom: 2rem;
        }
        
        .services-import__category {
            background: var(--primary-color);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: var(--radius);
            margin-bottom: 1rem;
        }
        
        .services-import__category-title {
            font-size: 1.125rem;
            font-weight: 600;
        }
        
        .services-import__packages ul {
            display: grid;
            gap: 0.75rem;
            list-style: none;
        }
        
        .services-import__packages li {
            display: grid;
            grid-template-columns: 1fr auto;
            align-items: center;
            gap: 1.5rem;
            padding: 1rem;
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            transition: all 0.2s ease;
        }
        
        .service-item-info {
            display: grid;
            gap: 0.25rem;
        }
        
        .service-item-info span:first-child {
            font-size: 1rem;
            font-weight: 500;
            color: var(--text-primary);
        }
        
        .service-item-info span:last-child {
            font-size: 0.875rem;
            color: var(--text-secondary);
        }
        
        .services-import__price {
            width: 100%;
            max-width: 120px;
            padding: 0.5rem;
            text-align: right;
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            font-family: monospace;
        }
        
        .service-item-actions {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }
        
        .services-import__packages-price-lock {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 3rem;
            height: 3rem;
            border-radius: 50%;
            cursor: pointer;
            transition: all 0.2s ease;
            padding: 0.5rem;
            box-shadow: var(--shadow-sm);
        }
        
        .services-import__packages-price-lock.delete {
            color: var(--danger);
            background: rgba(239, 68, 68, 0.1);
        }
        
        .services-import__packages-price-lock.delete:hover {
            background: rgba(239, 68, 68, 0.2);
        }
        
        .services-import__packages-price-lock.lock {
            color: var(--text-secondary);
            background: rgba(156, 163, 175, 0.1);
        }
        
        .services-import__packages-price-lock.lock:hover {
            background: rgba(156, 163, 175, 0.2);
        }
        
        .service-edit-form {
            grid-column: 1 / -1;
            display: none;
            padding: 1.5rem;
            background: var(--background-light);
            border-radius: var(--radius);
            margin-top: 1rem;
            border: 1px solid var(--border-color);
        }
        
        .service-edit-form.active {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        .service-edit-form .form-group {
            margin-bottom: 1.5rem;
        }
        
        .service-edit-form label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--text-primary);
        }
        
        .service-edit-form input[type="text"],
        .service-edit-form textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
        }
        
        .service-edit-form textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .service-edit-checkboxes {
            display: flex;
            flex-wrap: wrap;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 0.2rem;
        }
        
        .service-info-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 0.5rem;
        }
        
        .service-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.5rem;
            border-radius: var(--radius);
            font-size: 0.75rem;
            background: var(--background-light);
            border: 1px solid var(--border-color);
            transition: all 0.2s ease;
        }
        
        .service-edit-button {
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
        }
        
        .service-edit-full-width {
            grid-column: 1 / -1;
        }
        
        .service-feature-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.5rem;
            height: 1.5rem;
            border-radius: 50%;
            font-size: 0.75rem;
        }
        
        .icon-refill {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }
        
        .icon-cancel {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }
        
        .icon-drip {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .feature-dripfeed,
        .feature-refill, 
        .feature-cancel {
            display: none;
        }
        
        .feature-dripfeed.active,
        .feature-refill.active, 
        .feature-cancel.active {
            display: inline-flex;
            animation: highlight-badge 1s ease;
        }
        
        @keyframes highlight-badge {
            0% { background-color: rgba(16, 185, 129, 0.2); }
            100% { background-color: var(--background-light); }
        }
        
        @media (max-width: 768px) {
            .services-import__fields {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .services-import__step3-plus {
                width: auto;
                padding: 0.5rem;
            }
            
            .services-import__step3-actions {
                margin-left: 0;
                margin-top: 1rem;
            }
            
            .services-import__packages li {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .service-item-actions {
                justify-content: flex-end;
            }
            
            .services-import__price {
                width: 100%;
                max-width: none;
            }
            
            .service-edit-form.active {
                grid-template-columns: 1fr;
            }
            
            .service-edit-checkboxes {
                flex-direction: column;
                gap: 1rem;
            }
            
            .service-save-button,
            .service-cancel-button {
                width: 100%;
                margin: 0.5rem 0;
            }
        }
        
        .highlight {
            background: rgba(37, 187, 128, 0.1);
            transition: background 0.2s ease;
        }
        
        .debug-info {
            padding: 1.5rem;
            background: var(--background-light);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            margin: 1.5rem;
            font-size: 0.875rem;
        }
        
        .services-import .fa {
    font-family: 'Font Awesome 5 Free' !important;
    /* If using Solid style, add: */
    font-weight: 900;
}

/* Loading Animation */
@keyframes loading-pulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.5; }
}

.loading {
  animation: loading-pulse 1.5s infinite;
}

/* Enhanced Feature Icons */
.service-feature-icon {
  width: 24px;
  height: 24px;
  border-radius: 6px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.icon-refill {
  background: rgba(16, 185, 129, 0.1);
  color: var(--success-color);
}

.icon-cancel {
  background: rgba(239, 68, 68, 0.1);
  color: var(--danger-color);
}

.icon-drip {
  background: rgba(245, 158, 11, 0.1);
  color: var(--warning-color);
}

/* Hover Effects */
.services-import__packages-price-lock {
  transition: all 0.2s ease;
  cursor: pointer;
}

.services-import__packages-price-lock:hover {
  transform: scale(1.1);
}

.service-edit-controls {
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100%;
    margin-top: 1.5rem;
}

.checkbox-container {
    display: flex;
    gap: 1.5rem;
    flex-wrap: nowrap;
}

.button-container {
    display: flex;
    gap: 0.5rem;
}

/* For mobile responsiveness */
@media (max-width: 768px) {
    .service-edit-controls {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    
    .checkbox-container {
        flex-wrap: wrap;
    }
    
    .button-container {
        width: 100%;
        justify-content: flex-end;
        margin-top: 1rem;
    }
}


.checkbox-wrapper {
    display: flex;
    align-items: center;
    margin-right: 0.8rem;
}

.checkbox-wrapper input[type="checkbox"] {
    margin: 0;
    margin-right: 2px;
    position: relative;
    top: -1.3px; /* Slight adjustment to align with text/icon */
    vertical-align: middle;
}

.checkbox-wrapper label {
    display: flex;
    align-items: center;
    margin: 0;
    cursor: pointer;
}

.service-feature-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 4px;
    margin-right: 5px;
}

/* Keep your existing icon styles */
.icon-refill {
    background: rgba(16, 185, 129, 0.1);
    color: var(--success-color);
}

.icon-cancel {
    background: rgba(239, 68, 68, 0.1);
    color: var(--danger-color);
}

.icon-drip {
    background: rgba(245, 158, 11, 0.1);
    color: var(--warning-color);
}

/* Container for all checkboxes */
.checkbox-container {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
}

/* Modified from previous solution */
.service-edit-controls {
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100%;
    margin-top: 1.5rem;
}

.button-container {
    display: flex;
    gap: 0.5rem;
}

/* For mobile responsiveness */
@media (max-width: 768px) {
    .service-edit-controls {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    
    .checkbox-container {
        flex-wrap: wrap;
    }
    
    .button-container {
        width: 100%;
        justify-content: flex-end;
        margin-top: 1rem;
    }
}

.dripfeed-checkbox{
   
    width:17px;
    height:17px;
}
.refill-checkbox{

    width:17px;
    height:17px;
}

input[class="cancel-checkbox"]{
 
    width:17px;
    height:17px;
}


.dropdown-menu {
    border:1px solid black;
  }
        
    </style>
    
    
    <div class="services-import">
        <!-- Debug information -->
        <?php if (empty($services) || empty($apiServices) || empty($grouped)): ?>
            <div class="debug-info">
                <p><strong>Debug Information:</strong></p>
                <p>Selected services: <?php echo count($services); ?></p>
                <p>API services: <?php echo count($apiServices); ?></p>
                <p>Grouped categories: <?php echo count($grouped); ?></p>
                <p>If these numbers are 0, please go back and select services to import.</p>
            </div>
        <?php endif; ?>
        
        <div class="services-import__fields">
            <div class="services-import__step3-field">
                <div class="services-import__placeholder-title" style="font-size:13px;">Fixed Amount (1.00)</div>
                <input type="number" placeholder="0" id="raise-fixed" name="fixed" step="0.01">
            </div>
            <div class="services-import__step3-plus" style="font-size:25px;font-weight:bold;">+</div>
            <div class="services-import__step3-field">
                <div class="services-import__placeholder-title" style="font-size:13px;">Percent (%)</div>
                <input type="number" placeholder="0" id="raise-percent" name="percent" step="0.01">
            </div>
            <div class="services-import__step3-actions">
                <button type="button" class="btn btn-default">Reset Calculations</button>
            </div>
        </div>
        
        <div class="services-import__list-wrap">
            <div class="services-import__scroll-wrap">
                <!-- Hidden inputs for category mappings -->
                <div style="display:none;">
                    <?php 
                    foreach ($categoryMapping as $originalCatName => $targetCatId) {
                        if (!empty($targetCatId)) {
                            echo '<input type="hidden" name="category_mapping[' . htmlspecialchars($originalCatName) . ']" value="' . htmlspecialchars($targetCatId) . '">';
                        }
                    } 
                    ?>
                </div>
                
                <?php
                if (empty($grouped)) {
                    echo '<div style="padding: 30px; text-align: center; color: #6c757d;">
                        <p><strong>No services found to display.</strong></p>
                        <p>Please check that you have selected services to import.</p>
                    </div>';
                }
                
                $categoryCount = 0;
                foreach ($grouped as $category => $categoryGroup) {
                    if (empty($categoryGroup)) continue;
                    
                    // Determine display name for category
                    $displayCategoryName = "";
                    if (is_numeric($category)) {
                        $catStmt = $conn->prepare("SELECT category_name FROM categories WHERE category_id = :id");
                        $catStmt->execute(["id" => $category]);
                        $catResult = $catStmt->fetch(PDO::FETCH_ASSOC);
                        if ($catResult) {
                            $displayCategoryName = $catResult['category_name'];
                        }
                    }
                    if (empty($displayCategoryName)) {
                        $firstService = $categoryGroup[0];
                        foreach ($apiServices as $apiService) {
                            if ($firstService->id == $apiService->service) {
                                $displayCategoryName = $apiService->category;
                                break;
                            }
                        }
                    }
                    if (empty($displayCategoryName)) {
                        $displayCategoryName = "Category #{$category}";
                    }
                    
                    $categoryCount++;
                    ?>
                    <span class="providerCategory" id="providerCategory-<?php echo $categoryCount; ?>">
                        <div class="services-import__category">
                            <div class="services-import__category-title">
                                <label style="font-size:19px;"><?php echo htmlspecialchars($displayCategoryName); ?></label>
                            </div>
                        </div>
                        <div class="services-import__packages">
                            <ul>
                                <?php 
                                $serviceCount = 0;
                                foreach ($categoryGroup as $serviceItem) {
                                    foreach ($apiServices as $apiService) {
                                        if ($apiService->service == $serviceItem->id) { 
                                            $serviceCount++;
                                            
                                            // Check if the service has refill/cancel capabilities
                                            $hasRefill = isset($apiService->refill) && $apiService->refill == true;
                                            $hasCancel = isset($apiService->cancel) && $apiService->cancel == true;
                                            
                                            // Get the min/max values
                                            $minAmount = $apiService->min ?? 0;
                                            $maxAmount = $apiService->max ?? 0;
                                            
                                            // Get service name and description
                                            $serviceName = htmlspecialchars($apiService->name);
                                            $serviceDescription = isset($apiService->description) ? htmlspecialchars($apiService->description) : '';
                                            ?>
                                            <li id="providerService-<?php echo $apiService->service; ?>" data-category="<?php echo htmlspecialchars($category); ?>" class="service-item">
                                                <div class="service-item-info">
                                                    <span style="font-size:15px;" class="service-name"><?php echo htmlspecialchars($apiService->service); ?> - <?php echo $serviceName; ?></span>
                                                    <div class="service-info-row">
                                                        <span class="service-badge">Min: <?php echo $minAmount; ?> - Max: <?php echo $maxAmount; ?></span>
                                                      
                                                        <div class="service-features">
                                                            <?php if ($hasRefill): ?>
                                                                <span class="service-badge feature-refill active" style="font-size:10px;font-weight:500;">
                                                                    <span class="service-feature-icon icon-refill"><i class="fa fa-refresh"></i></span>
                                                                    Refill
                                                                </span>
                                                            <?php endif; ?>
                                                            
                                                            <?php if ($hasCancel): ?>
                                                                <span class="service-badge feature-cancel active" style="font-size:10px;font-weight:500;">
                                                                    <span class="service-feature-icon icon-cancel"><i class="fa fa-times"></i></span>
                                                                    Cancel
                                                                </span>
                                                            <?php endif; ?>
                                                            
                                                            <span class="service-badge feature-dripfeed" style="font-size:10px;font-weight:500;">
                                                                <span class="service-feature-icon icon-drip"><i class="fa fa-tint"></i></span>
                                                                Drip-feed
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <div class="service-item-actions">
                                                    <input 
                                                        id="servicePriceCal<?php echo $apiService->service; ?>" 
                                                        type="text" 
                                                        class="services-import__price" 
                                                        data-rate="<?php echo priceFormat($apiService->rate); ?>" 
                                                        data-service="<?php echo $apiService->service; ?>" 
                                                        name="servicesList[<?php echo $apiService->service; ?>][price]" 
                                                        value="<?php echo priceFormat($apiService->rate); ?>"
                                                    >
                                                    <div class="services-import__packages-price-lock delete" 
                                                         data-category="<?php echo $categoryCount; ?>" 
                                                         data-id="servicedelete-<?php echo $apiService->service; ?>" 
                                                         data-service="<?php echo $apiService->service; ?>">
                                                        <i class="fa fa-trash"></i>
                                                    </div>
                                                    <!--<div class="services-import__packages-price-lock lock" -->
                                                    <!--     data-id="servicelock-<?php echo $apiService->service; ?>" -->
                                                    <!--     data-service="<?php echo $apiService->service; ?>">-->
                                                    <!--    <i class="fa fa-unlock"></i>-->
                                                    <!--</div>-->
                                                    <button type="button" class="btn btn-secondary service-edit-button"   style="font-size:12px;font-weight:600px;min-width:50px;"
                                                            data-id="serviceedit-<?php echo $apiService->service; ?>" 
                                                            data-service="<?php echo $apiService->service; ?>">
                                                            <i class="fa fa-pencil"></i> Edit
                                                    </button>
                                                </div>
                                                
                                                <!-- Edit Form (Hidden by default) -->
                                                <div class="service-edit-form" id="serviceEditForm-<?php echo $apiService->service; ?>">
                                                    <div class="form-group service-edit-full-width">
                                                        <div class="service-edit-controls service-edit-full-width">
    <div class="checkbox-container">
        <!-- Drip-feed checkbox -->
        <div class="checkbox-wrapper">
            <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][dripfeed]" value="0">
            <input type="checkbox" id="dripfeed-<?php echo $apiService->service; ?>" 
                   class="dripfeed-checkbox"
                   name="servicesList[<?php echo $apiService->service; ?>][dripfeed]" value="1">
            <label for="dripfeed-<?php echo $apiService->service; ?>">
                <span class="service-feature-icon icon-drip"><i class="fa fa-tint"></i></span>
                Drip-feed
            </label>
        </div>
        
        <?php if ($hasRefill): ?>
        <!-- Refill checkbox -->
        <div class="checkbox-wrapper">
            <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][refill]" value="0">
            <input type="checkbox" id="refill-<?php echo $apiService->service; ?>" 
                   class="refill-checkbox"
                   name="servicesList[<?php echo $apiService->service; ?>][refill]" value="1"
                   <?php echo $hasRefill ? 'checked' : ''; ?>>
            <label for="refill-<?php echo $apiService->service; ?>">
                <span class="service-feature-icon icon-refill"><i class="fa fa-refresh"></i></span>
                Refill
            </label>
        </div>
        <?php endif; ?>
        
        <?php if ($hasCancel): ?>
        <!-- Cancel checkbox -->
        <div class="checkbox-wrapper">
            <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][cancel]" value="0">
            <input type="checkbox" id="cancel-<?php echo $apiService->service; ?>" 
                   class="cancel-checkbox"
                   name="servicesList[<?php echo $apiService->service; ?>][cancel]" value="1"
                   <?php echo $hasCancel ? 'checked' : ''; ?>>
            <label for="cancel-<?php echo $apiService->service; ?>">
                <span class="service-feature-icon icon-cancel"><i class="fa fa-times"></i></span>
                Cancel
            </label>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="button-container">
        <button type="button" class="btn btn-primary service-save-button" 
                data-service="<?php echo $apiService->service; ?>">
            <i class="fa fa-floppy-o" aria-hidden="true"></i> Save Changes
        </button>
        <button type="button" class="btn btn-secondary service-cancel-button" 
                data-service="<?php echo $apiService->service; ?>">
            Cancel
        </button>
    </div>
</div>
                                                        
                                                        
                                                        
                                                        <label style="margin-top:20px;" for="name-<?php echo $apiService->service; ?>">Service Name:</label>
                                                        <input type="text" id="name-<?php echo $apiService->service; ?>" 
                                                               class="service-name-input"
                                                               name="servicesList[<?php echo $apiService->service; ?>][name]" 
                                                               value="<?php echo $serviceName; ?>">
                                                    </div>
                                                    
                                                    <div class="form-group service-edit-full-width">
                                                        <label for="description-<?php echo $apiService->service; ?>">Description:</label>
                                                        <textarea id="description-<?php echo $apiService->service; ?>" 
                                                                  class="service-description-input"
                                                                  name="servicesList[<?php echo $apiService->service; ?>][description]"><?php echo $serviceDescription; ?></textarea>
                                                    </div>
                                                    

                                                    
                                                    <!-- Hidden fields to store original values -->
                                                    <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][min]" value="<?php echo $minAmount; ?>">
                                                    <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][max]" value="<?php echo $maxAmount; ?>">
                                                    <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][service_id]" value="<?php echo $apiService->service; ?>">
                                                    <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][category]" value="<?php echo htmlspecialchars($category); ?>">
                                                    
                                                    <!-- Hidden fields to track if editing is complete -->
                                                    <input type="hidden" class="edit-completed" name="servicesList[<?php echo $apiService->service; ?>][edit_completed]" value="0">
                                                    <input type="hidden" class="original-name" value="<?php echo $serviceName; ?>">
                                                    <input type="hidden" class="original-description" value="<?php echo $serviceDescription; ?>">
                                                    <input type="hidden" class="original-refill" value="<?php echo $hasRefill ? '1' : '0'; ?>">
                                                    <input type="hidden" class="original-cancel" value="<?php echo $hasCancel ? '1' : '0'; ?>">
                                                    <input type="hidden" class="original-dripfeed" value="0">
                                                </div>
                                            </li>
                                        <?php 
                                        }
                                    }
                                }
                                
                                if ($serviceCount == 0) {
                                    echo '<li style="padding: 15px; text-align: center; color: #6c757d;">No services found in this category.</li>';
                                }
                                ?>
                            </ul>
                        </div>
                    </span>
                <?php } ?>
            </div>
        </div>
    </div>
    
    <script>
// Fixed JavaScript in import_services_last
// Fixed JavaScript in import_services_last
$(document).ready(function() {
    // Format currency function
    function formatCurrency(total) {
        var neg = total < 0;
        total = Math.abs(total);
        return (neg ? '-' : '') + total.toFixed(2).replace(/(\d)(?=(\d{3})+\.)/g, "$1,");
    }
    
    // Format fixed amount to remove trailing zeros after decimal
    function formatFixedAmount(value) {
        // First ensure we have at most 4 decimal places
        let formattedValue = parseFloat(parseFloat(value).toFixed(4));
        return formattedValue.toString();
    }
    
    // Sum function for an array of numbers
    function sum(input) {
        if (!Array.isArray(input)) return 0;
        return input.reduce(function(total, num) {
            var n = parseFloat(num);
            return !isNaN(n) ? total + n : total;
        }, 0);
    }
    
    // Prevent decimal input in percent field
    $("#raise-percent").on("keypress", function(e) {
        // Prevent decimal point (.) from being entered
        if (e.key === '.') {
            e.preventDefault();
            return false;
        }
    });
    
    // Additional validation to ensure only integers in percent field
    $("#raise-percent").on("input", function() {
        // Remove any non-digit characters
        let value = $(this).val().replace(/[^\d]/g, '');
        // Update the field with digits only
        $(this).val(value);
    });
    
    // Charge service function with visual feedback
    function chargeService() {
        var add_fixed = parseFloat($("#raise-fixed").val()) || 0;
        var add_percent = parseInt($("#raise-percent").val()) || 0;
        
        $(".services-import__price").each(function() {
            if (!$(this).prop("readonly")) {
                var rate = parseFloat($(this).attr("data-rate")) || 0;
                var service = $(this).attr("data-service");
                var total = sum([rate, (rate * add_percent / 100), add_fixed]);
                
                // Store the original rate and applied increases for later retrieval
                $(this).attr("data-original-rate", rate);
                $(this).attr("data-applied-percent", add_percent);
                $(this).attr("data-applied-fixed", add_fixed);
                
                var $input = $("#servicePriceCal" + service);
                $input.val(formatCurrency(total));
                $input.addClass("highlight");
                
                setTimeout(function() {
                    $input.removeClass("highlight");
                }, 1000);
            }
        });
    }
    
    // Validation for Fixed Amount input (max 4 decimal places)
    $("#raise-fixed").on("change", function() {
        let value = parseFloat($(this).val()) || 0;
        
        // Format to max 4 decimal places and remove trailing zeros
        let formattedValue = formatFixedAmount(value);
        
        // Set the formatted value back to the input
        $(this).val(formattedValue);
        
        // Update prices with the new value
        chargeService();
    });
    
    // Validation for Percent input (integers only)
    $("#raise-percent").on("change", function() {
        let value = parseInt($(this).val()) || 0;
        $(this).val(value);
        
        // Update prices with the new value
        chargeService();
    });
    
    // Delete service
    $("[data-id^='servicedelete-']").click(function() {
        var id = $(this).attr("data-service");
        var category = $(this).attr("data-category");
        $("#providerService-" + id).remove();
        
        if ($("#providerCategory-" + category + " .services-import__packages ul li").length === 0) {
            $("#providerCategory-" + category).remove();
        }
    });
    
    // Edit Service Details
    $("[data-id^='serviceedit-']").click(function() {
        var service_id = $(this).attr("data-service");
        var $form = $("#serviceEditForm-" + service_id);
        var $button = $(this);
        
        $form.addClass("active");
        $button.html('<i class="fa fa-pencil"></i> Editing...');
        
        if ($form.find(".edit-completed").val() === "0") {
            var originalName = $form.find(".original-name").val();
            var originalDesc = $form.find(".original-description").val();
            var originalRefill = $form.find(".original-refill").val() === "1";
            var originalCancel = $form.find(".original-cancel").val() === "1";
            var originalDripfeed = $form.find(".original-dripfeed").val() === "1";
            
            $form.find(".service-name-input").val(originalName);
            $form.find(".service-description-input").val(originalDesc);
            
            if ($form.find(".refill-checkbox").length) {
                $form.find(".refill-checkbox").prop("checked", originalRefill);
            }
            
            if ($form.find(".cancel-checkbox").length) {
                $form.find(".cancel-checkbox").prop("checked", originalCancel);
            }
            
            $form.find(".dripfeed-checkbox").prop("checked", originalDripfeed);
        }
    });
    
    // Save edited service
    $(".service-save-button").click(function() {
        var service_id = $(this).data("service");
        var $form = $("#serviceEditForm-" + service_id);
        var $serviceItem = $("#providerService-" + service_id);
        
        var editedName = $form.find(".service-name-input").val();
        var editedDesc = $form.find(".service-description-input").val();
        var editedDripfeed = $form.find(".dripfeed-checkbox").is(":checked");
        var editedRefill = $form.find(".refill-checkbox").length ? $form.find(".refill-checkbox").is(":checked") : false;
        var editedCancel = $form.find(".cancel-checkbox").length ? $form.find(".cancel-checkbox").is(":checked") : false;
        
        var serviceIdText = $serviceItem.find(".service-name").text().split(" - ")[0];
        $serviceItem.find(".service-name").text(serviceIdText + " - " + editedName);
        
        $serviceItem.find(".feature-refill").toggleClass("active", editedRefill);
        $serviceItem.find(".feature-cancel").toggleClass("active", editedCancel);
        $serviceItem.find(".feature-dripfeed").toggleClass("active", editedDripfeed);
        
        $form.find(".edit-completed").val("1");
        
        $form.find(".original-name").val(editedName);
        $form.find(".original-description").val(editedDesc);
        $form.find(".original-refill").val(editedRefill ? "1" : "0");
        $form.find(".original-cancel").val(editedCancel ? "1" : "0");
        $form.find(".original-dripfeed").val(editedDripfeed ? "1" : "0");
        
        $form.removeClass("active");
        $serviceItem.find(".service-edit-button").html('<i class="fa fa-pencil"></i> Edit');
    });
    
    // Cancel editing
    $(".service-cancel-button").click(function() {
        var service_id = $(this).data("service");
        var $form = $("#serviceEditForm-" + service_id);
        var $serviceItem = $("#providerService-" + service_id);
        $form.removeClass("active");
        $serviceItem.find(".service-edit-button").html('<i class="fa fa-pencil"></i> Edit');
    });
    
    // Reset calculations with visual feedback
    $(".btn.btn-default").click(function() {
        $("#raise-fixed").val("");
        $("#raise-percent").val("");
        
        $(".services-import__price").each(function() {
            if (!$(this).prop("readonly")) {
                var rate = $(this).attr("data-rate");
                var service = $(this).attr("data-service");
                var $input = $("#servicePriceCal" + service);
                
                // Clear the applied increases
                $(this).attr("data-applied-percent", "0");
                $(this).attr("data-applied-fixed", "0");
                
                $input.val(formatCurrency(parseFloat(rate)));
                $input.addClass("highlight");
                
                setTimeout(function() {
                    $input.removeClass("highlight");
                }, 1000);
            }
        });
    });
    
    // Real-time calculation
    $("#raise-fixed, #raise-percent").on("input", function() {
        chargeService();
    });
    
    // Form submission handler
    $("form").on("submit", function() {
        // Close any open edit forms without saving
        $(".service-edit-form.active").each(function() {
            var service_id = $(this).attr("id").replace("serviceEditForm-", "");
            var $editButton = $("[data-id='serviceedit-" + service_id + "']");
            var $form = $(this);
            
            if ($form.find(".edit-completed").val() === "0") {
                var originalName = $form.find(".original-name").val();
                var originalDesc = $form.find(".original-description").val();
                var originalRefill = $form.find(".original-refill").val() === "1";
                var originalCancel = $form.find(".original-cancel").val() === "1";
                var originalDripfeed = $form.find(".original-dripfeed").val() === "1";
                
                $form.find(".service-name-input").val(originalName);
                $form.find(".service-description-input").val(originalDesc);
                
                if ($form.find(".refill-checkbox").length) {
                    $form.find(".refill-checkbox").prop("checked", originalRefill);
                }
                
                if ($form.find(".cancel-checkbox").length) {
                    $form.find(".cancel-checkbox").prop("checked", originalCancel);
                }
                
                $form.find(".dripfeed-checkbox").prop("checked", originalDripfeed);
            }
            
            $form.removeClass("active");
            $editButton.html('<i class="fa fa-pencil"></i> Edit');
        });
        
        // Format price values and create hidden fields with calculation info
        $(".services-import__price").each(function() {
            var price = parseFloat($(this).val().replace(/,/g, ''));
            if (!isNaN(price)) {
                $(this).val(price.toFixed(2));
                
                // Add hidden fields to indicate that we've already applied the percentage
                var serviceId = $(this).attr("data-service");
                var appliedPercent = $(this).attr("data-applied-percent") || "0";
                var appliedFixed = $(this).attr("data-applied-fixed") || "0";
                
                var $percentField = $('<input>').attr({
                    type: 'hidden',
                    name: 'servicesList[' + serviceId + '][applied_percent]',
                    value: appliedPercent
                });
                
                var $fixedField = $('<input>').attr({
                    type: 'hidden',
                    name: 'servicesList[' + serviceId + '][applied_fixed]',
                    value: appliedFixed
                });
                
                // Add these fields to the form
                $(this).after($percentField);
                $(this).after($fixedField);
            }
        });
        
        // Format and clean the values before adding to hidden fields
        var fixedAmount = formatFixedAmount($("#raise-fixed").val() || "");
        var percentValue = parseInt($("#raise-percent").val() || "");
        
        // Create hidden fields for the global percentage and fixed amount
        $('<input>').attr({
            type: 'hidden',
            name: 'global_percent',
            value: percentValue
        }).appendTo(this);
        
        $('<input>').attr({
            type: 'hidden',
            name: 'global_fixed',
            value: fixedAmount
        }).appendTo(this);
        
        return true;
    });
});
    </script>
    <?php
}




else {
                                                                        if ($action == "price_providerCal") {
                                                                            $fixed = $_POST["fixed"];
                                                                            $percent = $_POST["percent"];
                                                                            $rate = $_POST["rate"];
                                                                            $total = $rate;
                                                                            if (is_numeric($percent) && 0 < $percent) {
                                                                                $total = $total + $rate * $percent / 100;
                                                                            }
                                                                            if (is_numeric($fixed) && 0 < $fixed) {
                                                                                $total = $total + $fixed;
                                                                            }
                                                                            echo $total;
                                                                        } else {
                                                                            if ($action == "new_ticket") {
                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/tickets/new") . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Username</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"username\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Subject</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"subject\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Your message</label>\r\n            <textarea class=\"form-control\" name=\"message\" rows=\"4\"></textarea>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Create new request</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                echo json_encode(["content" => $return, "title" => "New support request"]);
                                                                            } else {
                                                                                if ($action == "edit_category") {
                                                                                    $id = $_POST["id"];
                                                                                    $subject = $conn->prepare("SELECT * FROM ticket_subject WHERE subject_id=:id ");
                                                                                    $subject->execute(["id" => $id]);
                                                                                    $category = $category->fetch(PDO::FETCH_ASSOC);
                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/services/edit-category/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Category name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $category["category_name"] . "\">\r\n          </div>\r\n \r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Personal Category (Only the people you choose can see it.)</label>\r\n              <select class=\"form-control\" name=\"secret\">\r\n                    <option value=\"2\"";
                                                                                    if ($category["category_secret"] == 2) {
                                                                                        $return .= "selected";
                                                                                    }
                                                                                    $return .= ">No</option>\r\n                    <option value=\"1\"";
                                                                                    if ($category["category_secret"] == 1) {
                                                                                        $return .= "selected";
                                                                                    }
                                                                                    $return .= ">Yes</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Edit Support Title</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                    echo json_encode(["content" => $return, "title" => "Edit Support Title (ID:" . $id . ")"]);
                                                                                } else {
                                                                                    if ($action == "edit_paymentmethod" && $_POST["id"] == "paytr") {
                                                                                        $id = $_POST["id"];
                                                                                        $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                        $method->execute(["id" => $id]);
                                                                                        $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                        $extra = json_decode($method["method_extras"], true);
                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                        if ($method["method_type"] == 2) {
                                                                                            $return .= "selected";
                                                                                        }
                                                                                        $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                        if ($method["method_type"] == 1) {
                                                                                            $return .= "selected";
                                                                                        }
                                                                                        $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                        $return .= site_url("payment/" . $method["method_get"]);
                                                                                        $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Merchant id</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"merchant_id\" value=\"" . $extra["merchant_id"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Merchant key</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"merchant_key\" value=\"" . $extra["merchant_key"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Merchant salt</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"merchant_salt\" value=\"" . $extra["merchant_salt"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                        echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                    } else {
                                                                                        if ($action == "edit_paymentmethod" && $_POST["id"] == "paytr_havale") {
                                                                                            $id = $_POST["id"];
                                                                                            $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                            $method->execute(["id" => $id]);
                                                                                            $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                            $extra = json_decode($method["method_extras"], true);
                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                            if ($method["method_type"] == 2) {
                                                                                                $return .= "selected";
                                                                                            }
                                                                                            $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                            if ($method["method_type"] == 1) {
                                                                                                $return .= "selected";
                                                                                            }
                                                                                            $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                            $return .= site_url("payment/paytr");
                                                                                            $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Merchant id</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"merchant_id\" value=\"" . $extra["merchant_id"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Merchant key</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"merchant_key\" value=\"" . $extra["merchant_key"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Merchant salt</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"merchant_salt\" value=\"" . $extra["merchant_salt"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                            echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                        } else {
                                                                                            if ($action == "edit_paymentmethod" && $_POST["id"] == "paywant") {
                                                                                                $id = $_POST["id"];
                                                                                                $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                $method->execute(["id" => $id]);
                                                                                                $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                $extra = json_decode($method["method_extras"], true);
                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                if ($method["method_type"] == 2) {
                                                                                                    $return .= "selected";
                                                                                                }
                                                                                                $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                if ($method["method_type"] == 1) {
                                                                                                    $return .= "selected";
                                                                                                }
                                                                                                $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                $return .= site_url("payment/" . $method["method_get"]);
                                                                                                $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiKey</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiKey\" value=\"" . $extra["apiKey"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiSecret</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiSecret\" value=\"" . $extra["apiSecret"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Paywant Commission</label>\r\n              <select class=\"form-control\" name=\"commissionType\">\r\n                    <option value=\"2\"";
                                                                                                if ($extra["commissionType"] == 2) {
                                                                                                    $return .= "selected";
                                                                                                }
                                                                                                $return .= ">Project to user</option>\r\n                    <option value=\"1\"";
                                                                                                if ($extra["commissionType"] == 1) {
                                                                                                    $return .= "selected";
                                                                                                }
                                                                                                $return .= ">Mirroring to the user</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label>Payment methods</label>\r\n              <div class=\"form-group col-md-12\">\r\n                  <div class=\"row\">\r\n                    <label class=\"checkbox-inline col-md-3\">\r\n                      <input type=\"checkbox\" class=\"access\" name=\"payment_type[]\" value=\"1\"";
                                                                                                if (in_array(1, $extra["payment_type"])) {
                                                                                                    $return .= " checked";
                                                                                                }
                                                                                                $return .= "> Mobil Payment\r\n                    </label>\r\n                    <label class=\"checkbox-inline col-md-3\">\r\n                      <input type=\"checkbox\" class=\"access\" name=\"payment_type[]\" value=\"2\"";
                                                                                                if (in_array(2, $extra["payment_type"])) {
                                                                                                    $return .= " checked";
                                                                                                }
                                                                                                $return .= "> Credit/Debit Card\r\n                    </label>\r\n                    <label class=\"checkbox-inline col-md-3\">\r\n                      <input type=\"checkbox\" class=\"access\" name=\"payment_type[]\" value=\"3\"";
                                                                                                if (in_array(3, $extra["payment_type"])) {
                                                                                                    $return .= " checked";
                                                                                                }
                                                                                                $return .= "> Wire Transfer/EFT\r\n                    </label>\r\n                  </div>\r\n              </div>\r\n            </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                            } else {
                                                                                                if ($action == "edit_paymentmethod" && $_POST["id"] == "coinpayments") {
                                                                                                    $id = $_POST["id"];
                                                                                                    $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                    $method->execute(["id" => $id]);
                                                                                                    $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                    $extra = json_decode($method["method_extras"], true);
                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                    if ($method["method_type"] == 2) {
                                                                                                        $return .= "selected";
                                                                                                    }
                                                                                                    $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                    if ($method["method_type"] == 1) {
                                                                                                        $return .= "selected";
                                                                                                    }
                                                                                                    $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                    $return .= site_url("payment/" . $method["method_get"]);
                                                                                                    $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n<div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Coinpayments Public Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"coinpayments_public_key\" value=\"" . $extra["coinpayments_public_key"] . "\">\r\n </div>\r\n\r\n<div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Coinpayments Private Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"coinpayments_private_key\" value=\"" . $extra["coinpayments_private_key"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Coinpayments Crypto Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"coinpayments_currency\" value=\"" . $extra["coinpayments_currency"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Merchant ID</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"merchant_id\" value=\"" . $extra["merchant_id"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">IPN Secret</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"ipn_secret\" value=\"" . $extra["ipn_secret"] . "\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                    echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                } else {
                                                                                                    if ($action == "edit_paymentmethod" && $_POST["id"] == "2checkout") {
                                                                                                        $id = $_POST["id"];
                                                                                                        $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                        $method->execute(["id" => $id]);
                                                                                                        $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                        $extra = json_decode($method["method_extras"], true);
                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                        if ($method["method_type"] == 2) {
                                                                                                            $return .= "selected";
                                                                                                        }
                                                                                                        $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                        if ($method["method_type"] == 1) {
                                                                                                            $return .= "selected";
                                                                                                        }
                                                                                                        $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                        $return .= site_url("payment/" . $method["method_get"]);
                                                                                                        $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Seller ID</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"seller_id\" value=\"" . $extra["seller_id"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Private Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"private_key\" value=\"" . $extra["private_key"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"" . $extra["currency"] . "\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                        echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                    }
    
    
    
    
    
    
    
    
    
    
    
    
    
    
elseif (($action == 'edit_paymentmethod') && ($_POST['id'] == 'easypaisa')) {
$id = $_POST['id'];
  $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
  $method->execute(['id' => $id]);
  $method = $method->fetch(PDO::FETCH_ASSOC);
  $extra = json_decode($method['method_extras'], true);
  $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

  if ($method['method_type'] == 2) {
    $return .= 'selected';
  }

  $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

  if ($method['method_type'] == 1) {
    $return .= 'selected';
  }

  $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
  $return .= site_url('payment/' . $method['method_get']);
  $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" .  '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Email</label>' . "\r\n" . '  <input type="text" class="form-control" name="email" value="' . $extra['email'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">App Pass</label>' . "\r\n" . '  <input type="text" class="form-control" name="pass" value="' . $extra['pass'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">How To Get App Password</label>' . "\r\n" . '  <input type="text" class="form-control" name="fees" value="Visit https://youtu.be/xhQxxZyhyis"disabled>' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
  
echo json_encode(['content' => $return, 'title' => '']);

}
    
    
    
    
    
    
    
                                                                                                        if ($action == "edit_paymentmethod" && $_POST["id"] == "cardlink") {
                                                                                                            $id = $_POST["id"];
                                                                                                            $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                            $method->execute(["id" => $id]);
                                                                                                            $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                            $extra = json_decode($method["method_extras"], true);
                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                            if ($method["method_type"] == 2) {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                            if ($method["method_type"] == 1) {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                            $return .= site_url("payment/" . $method["method_get"]);
                                                                                                            $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Shop ID</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"shop_id\" value=\"" . $extra["shop_id"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Private Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"private_key\" value=\"" . $extra["private_key"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"" . $extra["currency"] . "\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                            echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                        }
                                                                                                        if ($action == "edit_paymentmethod" && $_POST["id"] == "paypal") {
                                                                                                            $id = $_POST["id"];
                                                                                                            $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                            $method->execute(["id" => $id]);
                                                                                                            $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                            $extra = json_decode($method["method_extras"], true);
                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                            if ($method["method_type"] == 2) {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                            if ($method["method_type"] == 1) {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n     <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Mode</label>\r\n              <select class=\"form-control\" name=\"mode\">\r\n                    <option value=\"live\"";
                                                                                                            if ($extra["mode"] == "live") {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Live</option>\r\n                    <option value=\"test\"";
                                                                                                            if ($extra["mode"] == "test") {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Test</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                            $return .= site_url("payment/" . $method["method_get"]);
                                                                                                            $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Client Id</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"clientId\" value=\"" . $extra["clientId"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Client Secret</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"clientSecret\" value=\"" . $extra["clientSecret"] . "\">\r\n </div>\r\n \r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"" . $extra["currency"] . "\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                            echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                        }
                                                                                                    else {
                                                                                                        if ($action == "edit_paymentmethod" && $_POST["id"] == "paytm") {
                                                                                                            $id = $_POST["id"];
                                                                                                            $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                            $method->execute(["id" => $id]);
                                                                                                            $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                            $extra = json_decode($method["method_extras"], true);
                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                            if ($method["method_type"] == 2) {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                            if ($method["method_type"] == 1) {
                                                                                                                $return .= "selected";
                                                                                                            }
                                                                                                            $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                            $return .= site_url("payment/" . $method["method_get"]);
                                                                                                            $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Merchant Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"merchant_key\" value=\"" . $extra["merchant_key"] . "\">\r\n </div>\r\n<div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Merchant MID</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"merchant_mid\" value=\"" . $extra["merchant_mid"] . "\">\r\n </div>\r\n<div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Merchant Website</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"merchant_website\" value=\"" . $extra["merchant_website"] . "\">\r\n </div>\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"INR\" readonly=\"\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                            echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                        } 
                                                                                                        
                                                                  elseif (($action == 'edit_paymentmethod') && ($_POST['id'] == 'paytmqr')) {
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Paytm QR Image Link</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_key" value="' . $extra['merchant_key'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant MID</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_mid" value="' . $extra['merchant_mid'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant Website</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_website" value="' . $extra['merchant_website'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Commission, %</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '                        <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control summernote" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . '</div>' . "\r\n\r\n" . '                                  </div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);

}                                        
                                                                                elseif (($action == 'edit_paymentmethod') && ($_POST['id'] == 'razorpay')) {
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Public Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="public_key" value="' . $extra['public_key'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Key Secret</label>' . "\r\n" . '  <input type="text" class="form-control" name="key_secret" value="' . $extra['key_secret'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant Website</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_website" value="' . $extra['merchant_website'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Commission, %</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
} 

    elseif( $action == "edit_paymentmethod" && $_POST["id"] == "webmoney" ){
      $id = $_POST['id'];
          $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
          $method->execute(['id' => $id]);
          $method = $method->fetch(PDO::FETCH_ASSOC);
          $extra = json_decode($method['method_extras'], true);
          $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';
      
          if ($method['method_type'] == 2) {
              $return .= 'selected';
          }
      
          $return .= '>Active</option>' . "\r\n" . '  <option value="1"';
      
          if ($method['method_type'] == 1) {
              $return .= 'selected';
          }
      
          $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
          $return .= site_url('payment/' . $method['method_get']);
          $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">WMID</label>' . "\r\n" . '  <input type="text" class="form-control" name="wmid" value="' . $extra['wmid'] . '">' . "\r\n".'<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">MERCHANT PURSE</label>' . "\r\n" . '  <input type="text" class="form-control" name="purse" value="' . $extra['purse'] . '">' . "\r\n" . ' </div>'. "\r\n".'<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Secret key</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret_key" value="' . $extra['secret_key'] . '">' . "\r\n" . ' </div>'
          .'<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">COMMISSION</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . ' </div>' . "\r\n\r\n\r\n" . '</div>'. ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
          echo json_encode(['content' => $return, 'title' => '']);
                                                                                                    }




elseif( $action == "edit_paymentmethod" && $_POST["id"] == "payeer" ){
 $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

   
 if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

  $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Account</label>' . "\r\n" . '  <input type="text" class="form-control" name="account" value="' . $extra['account'] . '">'. '  <label class="form-group__service-name">Client Secret</label>' . "\r\n" . '  <input type="text" class="form-control" name="client_secret" value="' . $extra['client_secret'] . '">'. '  <label class="form-group__service-name">User id</label>' . "\r\n" . '  <input type="text" class="form-control" name="user_id" value="' . $extra['user_id'] . '">'. '  <label class="form-group__service-name">User pass</label>' . "\r\n" . '  <input type="text" class="form-control" name="user_pass" value="' . $extra['user_pass'] . '">' .'<label class="form-group__service-name">M Shop</label>' . "\r\n" . '  <input type="text" class="form-control" name="m_shop" value="' . $extra['m_shop'] . '">'  . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '                           <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control summernote" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . '</div>' . "\r\n\r\n" . '                                </div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    
    echo json_encode(['content' => $return, 'title' => '']);
}





elseif( $action == "edit_paymentmethod" && $_POST["id"] == "gbprimepay" ){
    $id = $_POST['id'];
  $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
  $method->execute(['id' => $id]);
  $method = $method->fetch(PDO::FETCH_ASSOC);
  $extra = json_decode($method['method_extras'], true);
  $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

  if ($method['method_type'] == 2) {
    $return .= 'selected';
  }

  $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

  if ($method['method_type'] == 1) {
    $return .= 'selected';
  }

  $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
  $return .= site_url('payment/' . $method['method_get']);
  $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" .  '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Token(Customer key)</label>' . "\r\n" . '  <input type="text" class="form-control" name="token" value="' . $extra['token'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
      echo json_encode(['content' => $return, 'title' => '']);
}





elseif (($action == 'edit_paymentmethod') && ($_POST['id'] == 'flutterwave')) {
$id = $_POST['id'];
$method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
$method->execute(['id' => $id]);
$method = $method->fetch(PDO::FETCH_ASSOC);
$extra = json_decode($method['method_extras'], true);
$return = '
<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">
   ' . "\r\n\r\n" . '
   <div class="modal-body">
      ' . "\r\n\r\n" . ' 
      <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>
      ' . "\r\n\r\n" . ' 
      <div class="service-mode__block">
         ' . "\r\n" . '  
         <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';
            if ($method['method_type'] == 2) {
            $return .= 'selected';
            }
            $return .= '>Active</option>' . "\r\n" . '  <option value="1"';
            if ($method['method_type'] == 1) {
            $return .= 'selected';
            }
            $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  
         </div>
         ' . "\r\n" . ' 
      </div>
      ' . "\r\n\r\n" . ' 
      <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>
      ' . "\r\n\r\n" . ' 
       <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '" >' . "\r\n" . ' </div>
      ' . "\r\n\r\n" . ' 
      <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>
      ' . "\r\n\r\n" . ' 
      <hr>
      ' . "\r\n" . '  
      <p class="card-description">' . "\r\n" . '
      <ul>
         ' . "\r\n" . '
         <li>' . "\r\n" . ' API callback address: <code>';
            $return .= site_url('payment/' . $method['method_get']);
            $return .= '</code>' . "\r\n" . '
         </li>
         ' . "\r\n" . '
      </ul>
      ' . "\r\n" . '  </p>' . "\r\n" . ' 
      <hr>
      ' . "\r\n\r\n" . ' 
      <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Public Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="public_key" value="' . $extra['public_key'] . '">' . "\r\n" . ' </div>
      ' . "\r\n" . ' 
     
      
      <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Currency</label>' . "\r\n" . '  <input type="text" class="form-control" name="currency" value="' . $extra['currency'] . '">' . "\r\n" . ' </div>
      ' . "\r\n\r\n\r\n" . '
   </div>
   ' . "\r\n\r\n" . ' 
   <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>
   ' . "\r\n" . ' 
</form>
';
echo json_encode(['content' => $return, 'title' => '']);
}





elseif (($action == 'edit_paymentmethod') && ($_POST['id'] == 'toyyibpay')) {   $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Secret_Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret_key" value="' . $extra['secret_key'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Category_Code</label>' . "\r\n" . '  <input type="text" class="form-control" name="category_code" value="' . $extra['category_code'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant Website</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_website" value="' . $extra['merchant_website'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Commission, %</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
   echo json_encode(['content' => $return, 'title' => '']);
}





elseif( $action == "edit_paymentmethod" && $_POST["id"] == "mollie" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($extra['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($extra['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Api key</label>' . "\r\n" . '  <input type="text" class="form-control" name="api_key" value="' . $extra['api_key'] . '">'.  '  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}




elseif( $action == "edit_paymentmethod" && $_POST["id"] == "mercadopago" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($method['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($method['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Access token</label>' . "\r\n" . '  <input type="text" class="form-control" name="access_token" value="' . $extra['access_token'] . '">'. '  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}

























elseif( $action == "yeni_kupon" ){
    $return = '<form class="form" action="'.site_url("admin/kuponlar/new").'" method="post" data-xhr="true">
        <div class="modal-body">

          <div class="form-group">
            <label class="form-group__service-name">Coupon Code</label>
            <input type="text" class="form-control" name="kuponadi" value="">
          </div>

          <div class="form-group">
            <label class="form-group__service-name">Piece</label>
            <input type="text" class="form-control" name="adet" value="">
          </div>

          <div class="form-group">
            <label class="form-group__service-name">Amount</label>
            <input type="text" class="form-control" name="tutar" value="">
          </div>


        </div>

          <div class="modal-footer">
            <button type="submit" class="btn btn-primary">Create new coupon</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
          </div>
          </form>
          ';
    echo json_encode(["content"=>$return,"title"=>"Create new coupon"]);
    }elseif( $action == "edit_paymentmethod" && $_POST["id"] == "wish_money" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="mode">' . "\r\n" . '  <option value="test"';

    if ($extra['mode'] == 'test') {
        $return .= 'selected';
    }

    $return .= '>Test</option>' . "\r\n" . '  <option value="live"';

    if ($extra['mode'] == 'live') {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Channel</label>' . "\r\n" . '  <input type="text" class="form-control" name="channel" value="' . $extra['channel'] . '">'. '  <label class="form-group__service-name"> Secret</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret" value="' . $extra['secret'] . '">'. '  <label class="form-group__service-name">Website</label>' . "\r\n" . '  <input type="text" class="form-control" name="website" value="' . $extra['website'] . '">'. '  <label class="form-group__service-name">Fee</label>' . "\r\n" . '  <input type="number" class="form-control" name="fee" value="' . $extra['fee'] . '">'.  "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}
elseif( $action == "edit_paymentmethod" && $_POST["id"] == "opay" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($method['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($method['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant id</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_id" value="' . $extra['merchant_id'] . '">'. '  <label class="form-group__service-name"> Secret Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret_key" value="' . $extra['secret_key'] . '">'. '  <label class="form-group__service-name">Public key</label>' . "\r\n" . '  <input type="text" class="form-control" name="public_key" value="' . $extra['public_key'] . '">'. '  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}


elseif( $action == "edit_paymentmethod" && $_POST["id"] == "thawani" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($extra['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($extra['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" .'  <label class="form-group__service-name"> Secret Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret_key" value="' . $extra['secret_key'] . '">'. '  <label class="form-group__service-name">Publishable key</label>' . "\r\n" . '  <input type="text" class="form-control" name="publishable_key" value="' . $extra['publishable_key'] . '">'. '  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="0" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">'.'  <label class="form-group__service-name">Fee  (%)</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}


elseif( $action == "edit_paymentmethod" && $_POST["id"] == "youcan" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($extra['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($extra['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" .'  <label class="form-group__service-name"> Private Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="private_key" value="' . $extra['private_key'] . '">'. '  <label class="form-group__service-name">Public key</label>' . "\r\n" . '  <input type="text" class="form-control" name="public_key" value="' . $extra['public_key'] . '">'.'  <label class="form-group__service-name">Fee  (%)</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}


elseif( $action == "edit_paymentmethod" && $_POST["id"] == "esewa" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($extra['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($extra['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" .'  <label class="form-group__service-name"> Merchant id</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_id" value="' . $extra['merchant_id'] . '">'. '  <label class="form-group__service-name">Fee  (%)</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="fee" value="' . $extra['fee'] . '">' . '  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}



elseif( $action == "edit_paymentmethod" && $_POST["id"] == "khalti" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' .  "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" .'  <label class="form-group__service-name">Public key</label>' . "\r\n" . '  <input type="text" class="form-control" name="public_key" value="' . $extra['public_key'] . '">'.'  <label class="form-group__service-name">Secret key</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret_key" value="' . $extra['secret_key'] . '">'. '  <label class="form-group__service-name">Fee  (%)</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="fee" value="' . $extra['fee'] . '">' . '  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}


elseif( $action == "edit_paymentmethod" && $_POST["id"] == "kashier" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Mode</label>' . "\r\n" . '<select class="form-control" name="is_demo">' . "\r\n" . '  <option value="1"';

    if ($method['is_demo'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Demo</option>' . "\r\n" . '  <option value="0"';

    if ($method['is_demo'] == 0) {
        $return .= 'selected';
    }

    $return .= '>Live</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant id</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_id" value="' . $extra['merchant_id'] . '">'. '  <label class="form-group__service-name"> Secret Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="secret_key" value="' . $extra['secret_key'] . '">'. '  <label class="form-group__service-name">Api key</label>' . "\r\n" . '  <input type="text" class="form-control" name="api_key" value="' . $extra['api_key'] . '">'.'  <label class="form-group__service-name">Dollar rate</label>' . "\r\n" . '  <input type="number" step="0.01" min="1" class="form-control" name="dollar_rate" value="' . $extra['dollar_rate'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}



elseif ($action == "edit_paymentmethod" && $_POST["id"] == "stripe"){
  $id = $_POST['id'];
  $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
  $method->execute(['id' => $id]);
  $method = $method->fetch(PDO::FETCH_ASSOC);
  $extra = json_decode($method['method_extras'], true);
  $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

  if ($method['method_type'] == 2) {
    $return .= 'selected';
  }

  $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

  if ($method['method_type'] == 1) {
    $return .= 'selected';
  }

  $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
  $return .= site_url('payment/' . $method['method_get']);
  $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Stripe Publishable Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="stripe_publishable_key" value="' . $extra['stripe_publishable_key'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Stripe Secret Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="stripe_secret_key" value="' . $extra['stripe_secret_key'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Stripe Webhooks Secret</label>' . "\r\n" . '  <input type="text" class="form-control" name="stripe_webhooks_secret" value="' . $extra['stripe_webhooks_secret'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Commission, %</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Currency</label>' . "\r\n" . '  <input type="text" class="form-control" name="currency" value="' . $extra['currency'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '             <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control summernote" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . '</div>' . "\r\n\r\n" . '                      </div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
  echo json_encode(['content' => $return, 'title' => '']);
}

elseif( $action == "edit_paymentmethod" && $_POST["id"] == "coinbase" ){
            $id = $_POST['id'];
                $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
                $method->execute(['id' => $id]);
                $method = $method->fetch(PDO::FETCH_ASSOC);
                $extra = json_decode($method['method_extras'], true);
                $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';
            
                if ($method['method_type'] == 2) {
                    $return .= 'selected';
                }
            
                $return .= '>Active</option>' . "\r\n" . '  <option value="1"';
            
                if ($method['method_type'] == 1) {
                    $return .= 'selected';
                }
            
                $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
                $return .= site_url('payment/' . $method['method_get']);
                $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">API KEY</label>' . "\r\n" . '  <input type="text" class="form-control" name="api_key" value="' . $extra['api_key'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '' . "\r\n\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">WEBHOOK SHARED API KEY</label>' . "\r\n" . '  <input type="text" class="form-control" name="webhook_api" value="' . $extra['webhook_api'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" .'<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">COMMISSION</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . '         <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control summernote" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . '</div>' . "\r\n\r\n" . '                 </div>'. ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
                echo json_encode(['content' => $return, 'title' => '']);
                
}
            


elseif ($action == "edit_paymentmethod" && $_POST["id"] == "payumoney") {
  $id = $_POST['id'];
  $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
  $method->execute(['id' => $id]);
  $method = $method->fetch(PDO::FETCH_ASSOC);
  $extra = json_decode($method['method_extras'], true);
  $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

  if ($method['method_type'] == 2) {
    $return .= 'selected';
  }

  $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

  if ($method['method_type'] == 1) {
    $return .= 'selected';
  }

  $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
  $return .= site_url('payment/' . $method['method_get']);
  $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_key" value="' . $extra['merchant_key'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Salt Key</label>' . "\r\n" . '  <input type="text" class="form-control" name="salt" value="' . $extra['salt'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Commission, %</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Currency</label>' . "\r\n" . '  <input type="text" class="form-control" name="currency" value="' . $extra['currency'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '         <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control summernote" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . '</div>' . "\r\n\r\n" . '             </div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
  echo json_encode(['content' => $return, 'title' => '']);
}














elseif( $action == "edit_paymentmethod" && $_POST["id"] == "custom3" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n";
    $return .= '' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}




elseif( $action == "edit_paymentmethod" && $_POST["id"] == "custom2" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n";
    $return .= '' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}







elseif( $action == "edit_paymentmethod" && $_POST["id"] == "custom" ){
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

    $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n";
    $return .= '' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '</div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
}
elseif (($action == 'edit_paymentmethod') && ($_POST['id'] == 'perfectmoney')) {
    $id = $_POST['id'];
    $method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
    $method->execute(['id' => $id]);
    $method = $method->fetch(PDO::FETCH_ASSOC);
    $extra = json_decode($method['method_extras'], true);
    $return = '<form class="form" action="' . site_url('admin/settings/payment-methods/edit/' . $id) . '" method="post" data-xhr="true">' . "\r\n\r\n" . '<div class="modal-body">' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Method name</label>' . "\r\n" . '  <input type="text" class="form-control" readonly value="' . $method['method_name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="service-mode__block">' . "\r\n" . '  <div class="form-group">' . "\r\n" . '  <label>Visibility</label>' . "\r\n" . '<select class="form-control" name="method_type">' . "\r\n" . '  <option value="2"';

    if ($method['method_type'] == 2) {
        $return .= 'selected';
    }

    $return .= '>Active</option>' . "\r\n" . '  <option value="1"';

    if ($method['method_type'] == 1) {
        $return .= 'selected';
    }

     $return .= '>Inactive</option>' . "\r\n" . '</select>' . "\r\n" . '  </div>' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Visible name</label>' . "\r\n" . '  <input type="text" class="form-control" name="name" value="' . $extra['name'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Minimum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="min" value="' . $extra['min'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Maximum Payment</label>' . "\r\n" . '  <input type="text" class="form-control" name="max" value="' . $extra['max'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n" . ' <hr>' . "\r\n" . '  <p class="card-description">' . "\r\n" . '<ul>' . "\r\n" . '<li>' . "\r\n" . ' API callback address: <code>';
    $return .= site_url('payment/' . $method['method_get']);
    $return .= '</code>' . "\r\n" . '</li>' . "\r\n" . '</ul>' . "\r\n" . '  </p>' . "\r\n" . ' <hr>' . "\r\n\r\n" . ' <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Alternate Passphrase</label>' . "\r\n" . '  <input type="text" class="form-control" name="passphrase" value="' . $extra['passphrase'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">USD ID</label>' . "\r\n" . '  <input type="text" class="form-control" name="usd" value="' . $extra['usd'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Merchant Website Name</label>' . "\r\n" . '  <input type="text" class="form-control" name="merchant_website" value="' . $extra['merchant_website'] . '">' . "\r\n" . ' </div>' . "\r\n" . '<div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Commission, %</label>' . "\r\n" . '  <input type="text" class="form-control" name="fee" value="' . $extra['fee'] . '">' . "\r\n" . ' </div>' . "\r\n\r\n\r\n" . '            <div class="form-group">' . "\r\n" . '  <label class="form-group__service-name">Content</label>' . "\r\n" . '  <textarea  class="form-control summernote" name="content" id="custom-payment-content">' . $extra['content'] . '</textarea>' . "\r\n" . '</div>' . "\r\n\r\n" . '                    </div>' . "\r\n\r\n" . ' <div class="modal-footer">' . "\r\n" . '  <button type="submit" class="btn btn-primary">Update</button>' . "\r\n" . '  <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' . "\r\n" . ' </div>' . "\r\n" . ' </form>';
    echo json_encode(['content' => $return, 'title' => '']);
} 
                                                                                                        else {
                                                                                                            if ($action == "edit_paymentmethod" && $_POST["id"] == "weepay") {
                                                                                                                $id = $_POST["id"];
                                                                                                                $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                                $method->execute(["id" => $id]);
                                                                                                                $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                                $extra = json_decode($method["method_extras"], true);
                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                                if ($method["method_type"] == 2) {
                                                                                                                    $return .= "selected";
                                                                                                                }
                                                                                                                $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                                if ($method["method_type"] == 1) {
                                                                                                                    $return .= "selected";
                                                                                                                }
                                                                                                                $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>There is no need for a return address.</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Dealer ID</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"bayi_id\" value=\"" . $extra["bayi_id"] . "\">\r\n </div>\r\n<div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">API Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"api_key\" value=\"" . $extra["api_key"] . "\">\r\n </div>\r\n<div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Secret Key</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"secret_key\" value=\"" . $extra["secret_key"] . "\">\r\n </div>\r\n\r\n <div class=\"form-group\">\r\n  <label class=\"form-group__service-name\">Currency</label>\r\n  <input type=\"text\" class=\"form-control\" name=\"currency\" value=\"" . $extra["currency"] . "\">\r\n </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                            } else {
                                                                                                                if ($action == "new_bankaccount") {
                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/bank-accounts/new") . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">The name of the Bank</label>\r\n            <input type=\"text\" name=\"bank_name\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Recipient name</label>\r\n            <input type=\"text\" name=\"bank_alici\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Branch no</label>\r\n            <input type=\"text\" name=\"bank_sube\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Account number</label>\r\n            <input type=\"text\" name=\"bank_hesap\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">IBAN</label>\r\n            <input type=\"text\" name=\"bank_iban\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add new bank account</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                    echo json_encode(["content" => $return, "title" => "new bank account"]);
                                                                                                                } else {
                                                                                                                    if ($action == "edit_bankaccount") {
                                                                                                                        $id = $_POST["id"];
                                                                                                                        $bank = $conn->prepare("SELECT * FROM bank_accounts WHERE id=:id ");
                                                                                                                        $bank->execute(["id" => $id]);
                                                                                                                        $bank = $bank->fetch(PDO::FETCH_ASSOC);
                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/bank-accounts/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">The name of the Bank</label>\r\n            <input type=\"text\" name=\"bank_name\" class=\"form-control\" value=\"" . $bank["bank_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Recipient name</label>\r\n            <input type=\"text\" name=\"bank_alici\" class=\"form-control\" value=\"" . $bank["bank_alici"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Branch no</label>\r\n            <input type=\"text\" name=\"bank_sube\" class=\"form-control\" value=\"" . $bank["bank_sube"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Account number</label>\r\n            <input type=\"text\" name=\"bank_hesap\" class=\"form-control\" value=\"" . $bank["bank_hesap"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">IBAN</label>\r\n            <input type=\"text\" name=\"bank_iban\" class=\"form-control\" value=\"" . $bank["bank_iban"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n        <div class=\"modal-footer\">\r\n          <a id=\"delete-row\" data-url=\"" . site_url("admin/settings/bank-accounts/delete/" . $bank["id"]) . "\" class=\"btn btn-danger pull-left\">remove account</a>\r\n          <button type=\"submit\" class=\"btn btn-primary\">Update bank account</button>\r\n          <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n        </div>\r\n        </form>\r\n        <script src=\"https://unpkg.com/sweetalert/dist/sweetalert.min.js\"></script>\r\n        <script>\r\n        \$(\"#delete-row\").click(function(){\r\n          var action = \$(this).attr(\"data-url\");\r\n          swal({\r\n            title: \"Are you sure you want to delete?\",\r\n            text: \"If you confirm, this content will be deleted, it may not be possible to restore it.\",\r\n            icon: \"warning\",\r\n            buttons: true,\r\n            dangerMode: true,\r\n            buttons: [\"Close\", \"Yes, I am sure!\"],\r\n          })\r\n          .then((willDelete) => {\r\n            if (willDelete) {\r\n              \$.ajax({\r\n                url:  action,\r\n                type: \"GET\",\r\n                dataType: \"json\",\r\n                cache: false,\r\n                contentType: false,\r\n                processData: false\r\n              })\r\n              .done(function(result){\r\n                if( result.s == \"error\" ){\r\n                  var heading = \"Unsuccessful\";\r\n                }else{\r\n                  var heading = \"Successful\";\r\n                }\r\n                  \$.toast({\r\n                      heading: heading,\r\n                      text: result.m,\r\n                      icon: result.s,\r\n                      loader: true,\r\n                      loaderBg: \"#9EC600\"\r\n                  });\r\n                  if (result.r!=null) {\r\n                    if( result.time ==null ){ result.time = 3; }\r\n                    setTimeout(function(){\r\n                      window.location.href  = result.r;\r\n                    },result.time*1000);\r\n                  }\r\n              })\r\n              .fail(function(){\r\n                \$.toast({\r\n                    heading: \"Unsuccessful\",\r\n                    text: \"The request could not be fulfilled\",\r\n                    icon: \"error\",\r\n                    loader: true,\r\n                    loaderBg: \"#9EC600\"\r\n                });\r\n              });\r\n              /* Content deletion confirmed */\r\n            } else {\r\n              \$.toast({\r\n                  heading: \"Unsuccessful\",\r\n                  text: \"Deletion request denied\",\r\n                  icon: \"error\",\r\n                  loader: true,\r\n                  loaderBg: \"#9EC600\"\r\n              });\r\n            }\r\n          });\r\n        });\r\n        </script>\r\n          </form>";
                                                                                                                        echo json_encode(["content" => $return, "title" => "Update bank account"]);
                                                                                                                    } else {
                                                                                                                        if ($action == "edit_paymentmethod" && $_POST["id"] == "shopier") {
                                                                                                                            $id = $_POST["id"];
                                                                                                                            $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                                            $method->execute(["id" => $id]);
                                                                                                                            $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                                            $extra = json_decode($method["method_extras"], true);
                                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                                            if ($method["method_type"] == 2) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                                            if ($method["method_type"] == 1) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                                            $return .= site_url("payment/" . $method["method_get"]);
                                                                                                                            $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiKey</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiKey\" value=\"" . $extra["apiKey"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiSecret</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiSecret\" value=\"" . $extra["apiSecret"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n          <label>Return</label>\r\n            <select class=\"form-control\" name=\"website_index\">\r\n                  <option value=\"1\"";
                                                                                                                            if ($extra["website_index"] == 1) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Return URL (1)</option>\r\n                  <option value=\"2\"";
                                                                                                                            if ($extra["website_index"] == 2) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Return URL (2)</option>\r\n                  <option value=\"3\"";
                                                                                                                            if ($extra["website_index"] == 3) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Return URL (3)</option>\r\n                  <option value=\"4\"";
                                                                                                                            if ($extra["website_index"] == 4) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Return URL (4)</option>\r\n                  <option value=\"5\"";
                                                                                                                            if ($extra["website_index"] == 5) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Return URL (5)</option>\r\n              </select>\r\n          </div>\r\n          <div class=\"form-group\">\r\n          <label>Transaction fee (0.49)</label>\r\n            <select class=\"form-control\" name=\"processing_fee\">\r\n                  <option value=\"1\"";
                                                                                                                            if ($extra["processing_fee"] == 1) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">reflect</option>\r\n                  <option value=\"0\"";
                                                                                                                            if ($extra["processing_fee"] == 0) {
                                                                                                                                $return .= "selected";
                                                                                                                            }
                                                                                                                            $return .= ">Projection</option>\r\n              </select>\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                            echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                                        } else {
                                                                                                                            if ($action == "edit_paymentmethod" && $_POST["id"] == "shoplemo") {
                                                                                                                                $id = $_POST["id"];
                                                                                                                                $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                                                $method->execute(["id" => $id]);
                                                                                                                                $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                                                $extra = json_decode($method["method_extras"], true);
                                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                                                if ($method["method_type"] == 2) {
                                                                                                                                    $return .= "selected";
                                                                                                                                }
                                                                                                                                $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                                                if ($method["method_type"] == 1) {
                                                                                                                                    $return .= "selected";
                                                                                                                                }
                                                                                                                                $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Minimum Payment</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"min\" value=\"" . $extra["min"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Maximum Payout</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"max\" value=\"" . $extra["max"] . "\">\r\n          </div>\r\n\r\n          <hr>\r\n            <p class=\"card-description\">\r\n              <ul>\r\n                <li>\r\n                  API Return Address: <code>";
                                                                                                                                $return .= site_url("payment/" . $method["method_get"]);
                                                                                                                                $return .= "</code>\r\n                </li>\r\n              </ul>\r\n            </p>\r\n          <hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiKey</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiKey\" value=\"" . $extra["apiKey"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">apiSecret</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apiSecret\" value=\"" . $extra["apiSecret"] . "\">\r\n          </div>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Commission, %</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"fee\" value=\"" . $extra["fee"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                                            } else {
                                                                                                                                if ($action == "edit_paymentmethod" && $_POST["id"] == "havale-eft") {
                                                                                                                                    $id = $_POST["id"];
                                                                                                                                    $method = $conn->prepare("SELECT * FROM payment_methods WHERE method_get=:id ");
                                                                                                                                    $method->execute(["id" => $id]);
                                                                                                                                    $method = $method->fetch(PDO::FETCH_ASSOC);
                                                                                                                                    $extra = json_decode($method["method_extras"], true);
                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-methods/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Method name</label>\r\n            <input type=\"text\" class=\"form-control\" readonly value=\"" . $method["method_name"] . "\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Visibility</label>\r\n              <select class=\"form-control\" name=\"method_type\">\r\n                    <option value=\"2\"";
                                                                                                                                    if ($method["method_type"] == 2) {
                                                                                                                                        $return .= "selected";
                                                                                                                                    }
                                                                                                                                    $return .= ">Active</option>\r\n                    <option value=\"1\"";
                                                                                                                                    if ($method["method_type"] == 1) {
                                                                                                                                        $return .= "selected";
                                                                                                                                    }
                                                                                                                                    $return .= ">Passive</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">visible name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $extra["name"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                    echo json_encode(["content" => $return, "title" => "Edit payment method (Method: " . $method["method_name"] . ")"]);
                                                                                                                                } else {
                                                                                                                                    if ($action == "new_paymentbonus") {
                                                                                                                                        $methodList = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' ");
                                                                                                                                        $methodList->execute([]);
                                                                                                                                        $methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-bonuses/new") . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n          <label>Method</label>\r\n            <select class=\"form-control\" name=\"method_type\">";
                                                                                                                                        foreach ($methodList as $method) {
                                                                                                                                            $return .= "<option value=\"" . $method["id"] . "\">" . $method["method_name"] . "</option>";
                                                                                                                                        }
                                                                                                                                        $return .= "</select>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Bonus amount (%)</label>\r\n            <input type=\"text\" name=\"amount\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">From (<i class=\"fa fa-try\"></i>)</label>\r\n            <input type=\"text\" name=\"from\" class=\"form-control\" value=\"\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add new bonus</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                        echo json_encode(["content" => $return, "title" => "New payout bonus"]);
                                                                                                                                    } else {
                                                                                                                                        if ($action == "payment_bankedit") {
                                                                                                                                            $id = $_POST["id"];
                                                                                                                                            $payment = $conn->prepare("SELECT * FROM payments INNER JOIN bank_accounts ON bank_accounts.id=payments.payment_bank INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_id=:id");
                                                                                                                                            $payment->execute(["id" => $id]);
                                                                                                                                            $payment = $payment->fetch(PDO::FETCH_ASSOC);
                                                                                                                                            $bank = $conn->prepare("SELECT * FROM bank_accounts ");
                                                                                                                                            $bank->execute();
                                                                                                                                            $bank = $bank->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/payments/edit-bank/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment bank</label>\r\n              <select class=\"form-control\" name=\"bank\">";
                                                                                                                                            foreach ($bank as $banka) {
                                                                                                                                                $return .= "<option value=\"" . $banka["id"] . "\"";
                                                                                                                                                if ($payment["payment_bank"] == $banka["id"]) {
                                                                                                                                                    $return .= "selected";
                                                                                                                                                }
                                                                                                                                                $return .= ">" . $banka["bank_name"] . "</option>";
                                                                                                                                            }
                                                                                                                                            $return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment status</label>\r\n              <select class=\"form-control\" ";
                                                                                                                                            if ($payment["payment_status"] == 3) {
                                                                                                                                                $return .= "disabled";
                                                                                                                                            }
                                                                                                                                            $return .= " name=\"status\">\r\n                    <option value=\"1\"";
                                                                                                                                            if ($payment["payment_status"] == 1) {
                                                                                                                                                $return .= "selected";
                                                                                                                                            }
                                                                                                                                            $return .= ">pending</option>\r\n                    <option value=\"2\"";
                                                                                                                                            if ($payment["payment_status"] == 2) {
                                                                                                                                                $return .= "selected";
                                                                                                                                            }
                                                                                                                                            $return .= ">Cancel</option>\r\n                    <option value=\"3\"";
                                                                                                                                            if ($payment["payment_status"] == 3) {
                                                                                                                                                $return .= "selected";
                                                                                                                                            }
                                                                                                                                            $return .= ">Approved</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">NOTE</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"" . $payment["payment_note"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                            echo json_encode(["content" => $return, "title" => "Issue bank payment (ID: " . $id . ") "]);
                                                                                                                                        } else {
                                                                                                                                            if ($action == "payment_banknew") {
                                                                                                                                                $bank = $conn->prepare("SELECT * FROM bank_accounts ");
                                                                                                                                                $bank->execute();
                                                                                                                                                $bank = $bank->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/payments/new-bank/") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Username</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"username\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Tutar</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"amount\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment bank</label>\r\n              <select class=\"form-control\" name=\"bank\">";
                                                                                                                                                foreach ($bank as $banka) {
                                                                                                                                                    $return .= "<option value=\"" . $banka["id"] . "\">" . $banka["bank_name"] . "</option>";
                                                                                                                                                }
                                                                                                                                                $return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">NOTE</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add payment</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                echo json_encode(["content" => $return, "title" => "Add bank payment"]);
                                                                                                                                            } else {
                                                                                                                                                if ($action == "edit_paymentbonus") {
                                                                                                                                                    $id = $_POST["id"];
                                                                                                                                                    $bonus = $conn->prepare("SELECT * FROM payments_bonus WHERE bonus_id=:id ");
                                                                                                                                                    $bonus->execute(["id" => $id]);
                                                                                                                                                    $bonus = $bonus->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                    $methodList = $conn->prepare("SELECT * FROM payment_methods  WHERE id!='7' ");
                                                                                                                                                    $methodList->execute([]);
                                                                                                                                                    $methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-bonuses/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n          <label>Method</label>\r\n            <select class=\"form-control\" name=\"method_type\">";
                                                                                                                                                    foreach ($methodList as $method) {
                                                                                                                                                        $return .= "<option value=\"" . $method["id"] . "\"";
                                                                                                                                                        if ($bonus["bonus_method"] == $method["id"]) {
                                                                                                                                                            $return .= "selected";
                                                                                                                                                        }
                                                                                                                                                        $return .= ">" . $method["method_name"] . "</option>";
                                                                                                                                                    }
                                                                                                                                                    $return .= "</select>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Bonus amount (%)</label>\r\n            <input type=\"text\" name=\"amount\" class=\"form-control\" value=\"" . $bonus["bonus_amount"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">From (<i class=\"fa fa-try\"></i>)</label>\r\n            <input type=\"text\" name=\"from\" class=\"form-control\" value=\"" . $bonus["bonus_from"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update bonus</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>  \r\n            <a id=\"delete-row\" data-url=\"" . site_url("admin/settings/payment-bonuses/delete/" . $bonus["bonus_id"]) . "\" class=\"btn btn-link pull-right deactivate-integration-btn\">remove bonus</a>\r\n\r\n          </div>\r\n          </form>\r\n          <script src=\"https://unpkg.com/sweetalert/dist/sweetalert.min.js\"></script>\r\n          <script>\r\n          \$(\"#delete-row\").click(function(){\r\n            var action = \$(this).attr(\"data-url\");\r\n            swal({\r\n              title: \"Are you sure you want to delete?\",\r\n              text: \"If you confirm, this content will be deleted, it may not be possible to restore it.\",\r\n              icon: \"warning\",\r\n              buttons: true,\r\n              dangerMode: true,\r\n              buttons: [\"Close\", \"Yes, I am sure!\"],\r\n            })\r\n            .then((willDelete) => {\r\n              if (willDelete) {\r\n                \$.ajax({\r\n                  url:  action,\r\n                  type: \"GET\",\r\n                  dataType: \"json\",\r\n                  cache: false,\r\n                  contentType: false,\r\n                  processData: false\r\n                })\r\n                .done(function(result){\r\n                  if( result.s == \"error\" ){\r\n                    var heading = \"Unsuccessful\";\r\n                  }else{\r\n                    var heading = \"Successful\";\r\n                  }\r\n                    \$.toast({\r\n                        heading: heading,\r\n                        text: result.m,\r\n                        icon: result.s,\r\n                        loader: true,\r\n                        loaderBg: \"#9EC600\"\r\n                    });\r\n                    if (result.r!=null) {\r\n                      if( result.time ==null ){ result.time = 3; }\r\n                      setTimeout(function(){\r\n                        window.location.href  = result.r;\r\n                      },result.time*1000);\r\n                    }\r\n                })\r\n                .fail(function(){\r\n                  \$.toast({\r\n                      heading: \"Unsuccessful\",\r\n                      text: \"The request could not be fulfilled\",\r\n                      icon: \"error\",\r\n                      loader: true,\r\n                      loaderBg: \"#9EC600\"\r\n                  });\r\n                });\r\n                /* Content deletion confirmed */\r\n              } else {\r\n                \$.toast({\r\n                    heading: \"Unsuccessful\",\r\n                    text: \"Deletion request denied\",\r\n                    icon: \"error\",\r\n                    loader: true,\r\n                    loaderBg: \"#9EC600\"\r\n                });\r\n              }\r\n            });\r\n          });\r\n          </script>\r\n          ";
                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Update payment bonus"]);
                                                                                                                                                } else {
                                                                                                                                                    if ($action == "new_provider") {
                                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/providers/new") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">API URL</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"url\" value=\"\">\r\n          </div>\r\n          \r\n                    <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">API Key</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"key\" value=\"\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add provider</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                        echo json_encode(["content" => $return, "title" => "Add new provider"]);
                                                                                                                                                    } else {
                                                                                                                                                        if ($action == "edit_provider") {
                                                                                                                                                            $id = $_POST["id"];
                                                                                                                                                            $provider = $conn->prepare("SELECT * FROM service_api WHERE id=:id ");
                                                                                                                                                            $provider->execute(["id" => $id]);
                                                                                                                                                            $provider = $provider->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                            $services = $conn->prepare("SELECT * FROM services WHERE service_api=:api");
                                                                                                                                                            $services->execute(["api" => $id]);
                                                                                                                                                            if ($settings["guard_apikey_type"] == 2 && $settings["guard_system_status"] == 2) {
                                                                                                                                                                $key = crypt(crc32(md5(sha1(str_rot13(base64_encode($provider["api_key"]))))));
                                                                                                                                                            } else {
                                                                                                                                                                $key = $provider["api_key"];
                                                                                                                                                            }
                                                                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/providers/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Provider Name</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"name\" value=\"" . $provider["api_name"] . "\">\r\n          </div>\r\n<hr>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">API URL</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"url\" value=\"" . $provider["api_url"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">API Key</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"apikey\" value=\"" . $key . "\">\r\n          </div>\r\n<hr>\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Balance Limit <small>(You will receive a notification if your balance drops below this amount)</small></label>\r\n            <input type=\"text\" class=\"form-control\" name=\"limit\" value=\"" . $provider["api_limit"] . "\">\r\n          </div>\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n         <button type=\"submit\" class=\"btn btn-primary\">Update</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>";
                                                                                                                                                            if (!$services->rowCount()) {
                                                                                                                                                                $return .= " <a id=\"delete-row\" data-url=\"" . site_url("admin/settings/providers/delete/" . $provider["id"]) . "\" class=\"btn btn-link pull-right deactivate-integration-btn\">Delete Provider</a>";
                                                                                                                                                            }
                                                                                                                                                            $return .= "\r\n          </div>\r\n          </form>\r\n          \r\n               <script src=\"https://unpkg.com/sweetalert/dist/sweetalert.min.js\"></script>\r\n          <script>\r\n          \$(\"#delete-row\").click(function(){\r\n            var action = \$(this).attr(\"data-url\");\r\n            swal({\r\n              title: \"Are you sure you want to delete?\",\r\n              text: \"If you confirm, this content will be deleted, it may not be possible to restore it.\",\r\n              icon: \"warning\",\r\n              buttons: true,\r\n              dangerMode: true,\r\n              buttons: [\"Close\", \"Yes, I am sure!\"],\r\n            })\r\n            .then((willDelete) => {\r\n              if (willDelete) {\r\n                \$.ajax({\r\n                  url:  action,\r\n                  type: \"GET\",\r\n                  dataType: \"json\",\r\n                  cache: false,\r\n                  contentType: false,\r\n                  processData: false\r\n                })\r\n                .done(function(result){\r\n                  if( result.s == \"error\" ){\r\n                    var heading = \"Unsuccessful\";\r\n                  }else{\r\n                    var heading = \"Successful\";\r\n                  }\r\n                    \$.toast({\r\n                        heading: heading,\r\n                        text: result.m,\r\n                        icon: result.s,\r\n                        loader: true,\r\n                        loaderBg: \"#9EC600\"\r\n                    });\r\n                    if (result.r!=null) {\r\n                      if( result.time ==null ){ result.time = 3; }\r\n                      setTimeout(function(){\r\n                        window.location.href  = result.r;\r\n                      },result.time*1000);\r\n                    }\r\n                })\r\n                .fail(function(){\r\n                  \$.toast({\r\n                      heading: \"Unsuccessful\",\r\n                      text: \"The request could not be fulfilled\",\r\n                      icon: \"error\",\r\n                      loader: true,\r\n                      loaderBg: \"#9EC600\"\r\n                  });\r\n                });\r\n                /* Content deletion confirmed */\r\n              } else {\r\n                \$.toast({\r\n                    heading: \"Unsuccessful\",\r\n                    text: \"Deletion request denied\",\r\n                    icon: \"error\",\r\n                    loader: true,\r\n                    loaderBg: \"#9EC600\"\r\n                });\r\n              }\r\n            });\r\n          });\r\n          </script>";
                                                                                                                                                            echo json_encode(["content" => $return, "title" => "Edit provider(" . $provider["api_name"] . ") "]);
                                                                                                                                                        } else {
                                                                                                                                                            if ($action == "new_news") {
                                                                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/appearance/news/new") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n        \r\n     <div class=\"form-group\">\r\n                            <label class=\"control-label\" for=\"createorderform-currency\">Announcement Icon</label>\r\n                            <select class=\"form-control\" name=\"icon\">\r\n                            <option value=\"duyuru\">General Announcement</option>\r\n                            <option value=\"yildiz\">Star</option>\r\n                            <option value=\"instagram\">Instagram</option>\r\n                            <option value=\"facebook\">Facebook</option>\r\n                            <option value=\"youtube\">Youtube</option>\r\n                            <option value=\"twitter\">Twitter</option>\r\n                            <option value=\"tiktok\">TikTok</option>  \r\n                            <option value=\"spotify\">Spotify</option>\r\n                            <option value=\"pinterest\">Pinterest</option>\r\n                            <option value=\"telegram\">Telegram</option>\r\n                            <option value=\"twitch\">Twitch</option>\r\n\r\n                                                            </select>\r\n                        </div>\r\n                        \r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Announcement Title</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"title\"></textarea>\r\n          </div>\r\n          \r\n        <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Announcement Content</label>\r\n            <textarea class=\"form-control\" name=\"content\"></textarea>\r\n          </div>\r\n</div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add announcement</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                echo json_encode(["content" => $return, "title" => "Add new announcement"]);
                                                                                                                                                            } else {
                                                                                                                                                                if ($action == "edit_news") {
                                                                                                                                                                    $id = $_POST["id"];
                                                                                                                                                                    $news = $conn->prepare("SELECT * FROM news WHERE id=:id ");
                                                                                                                                                                    $news->execute(["id" => $id]);
                                                                                                                                                                    $news = $news->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/appearance/news/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n     <div class=\"form-group\">\r\n                            <label class=\"control-label\" for=\"createorderform-currency\">Announcement Icon</label>\r\n                            <select class=\"form-control\" name=\"icon\">\r\n                            <option value=\"" . $news["news_icon"] . "\">selected: " . $news["news_icon"] . "</option>\r\n                            <option value=\"duyuru\">General Announcement</option>\r\n                            <option value=\"yildiz\">Star</option>\r\n                            <option value=\"instagram\">Instagram</option>\r\n                            <option value=\"facebook\">Facebook</option>\r\n                            <option value=\"youtube\">Youtube</option>\r\n                            <option value=\"twitter\">Twitter</option>\r\n                            <option value=\"tiktok\">TikTok</option>  \r\n                            <option value=\"spotify\">Spotify</option>\r\n                            <option value=\"pinterest\">Pinterest</option>\r\n                            <option value=\"telegram\">Telegram</option>\r\n                            <option value=\"twitch\">Twitch</option>\r\n                                                            </select>\r\n                        </div>\r\n                        \r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Announcement Title</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"title\" value=\"" . $news["news_title"] . "\"></textarea>\r\n          </div>\r\n          \r\n        <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Announcement Content</label>\r\n            <textarea class=\"form-control\" name=\"content\" rows=\"7\" >" . $news["news_content"] . "</textarea>\r\n          </div>\r\n\r\n\r\n          \r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n         <button type=\"submit\" class=\"btn btn-primary\">Update</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n         \r\n      <a id=\"delete-row\" data-url=\"" . site_url("admin/appearance/news/delete/" . $news["id"]) . "\" class=\"btn btn-link pull-right deactivate-integration-btn\">Delete Announcement</a>\r\n          \r\n          </div>\r\n          </form>\r\n          \r\n               <script src=\"https://unpkg.com/sweetalert/dist/sweetalert.min.js\"></script>\r\n          <script>\r\n          \$(\"#delete-row\").click(function(){\r\n            var action = \$(this).attr(\"data-url\");\r\n            swal({\r\n              title: \"Are you sure you want to delete?\",\r\n              text: \"If you confirm, this content will be deleted, it may not be possible to restore it.\",\r\n              icon: \"warning\",\r\n              buttons: true,\r\n              dangerMode: true,\r\n              buttons: [\"Close\", \"Yes, I am sure!\"],\r\n            })\r\n            .then((willDelete) => {\r\n              if (willDelete) {\r\n                \$.ajax({\r\n                  url:  action,\r\n                  type: \"GET\",\r\n                  dataType: \"json\",\r\n                  cache: false,\r\n                  contentType: false,\r\n                  processData: false\r\n                })\r\n                .done(function(result){\r\n                  if( result.s == \"error\" ){\r\n                    var heading = \"Unsuccessful\";\r\n                  }else{\r\n                    var heading = \"Successful\";\r\n                  }\r\n                    \$.toast({\r\n                        heading: heading,\r\n                        text: result.m,\r\n                        icon: result.s,\r\n                        loader: true,\r\n                        loaderBg: \"#9EC600\"\r\n                    });\r\n                    if (result.r!=null) {\r\n                      if( result.time ==null ){ result.time = 3; }\r\n                      setTimeout(function(){\r\n                        window.location.href  = result.r;\r\n                      },result.time*1000);\r\n                    }\r\n                })\r\n                .fail(function(){\r\n                  \$.toast({\r\n                      heading: \"Unsuccessful\",\r\n                      text: \"The request could not be fulfilled\",\r\n                      icon: \"error\",\r\n                      loader: true,\r\n                      loaderBg: \"#9EC600\"\r\n                  });\r\n                });\r\n                /* Content deletion confirmed */\r\n              } else {\r\n                \$.toast({\r\n                    heading: \"Unsuccessful\",\r\n                    text: \"Deletion request denied\",\r\n                    icon: \"error\",\r\n                    loader: true,\r\n                    loaderBg: \"#9EC600\"\r\n                });\r\n              }\r\n            });\r\n          });\r\n          </script>";
                                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Edit Announcement (" . $provider["api_name"] . ") "]);
                                                                                                                                                                } else {
                                                                                                                                                                    if ($action == "export_user") {
                                                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/clients/export") . "\" method=\"post\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Membership Status</label>\r\n              <select class=\"form-control\" name=\"client_status\">\r\n                    <option value=\"all\">All members</option>\r\n                    <option value=\"1\">Passive</option>\r\n                    <option value=\"2\">Active</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Email Status</label>\r\n              <select class=\"form-control\" name=\"email_status\">\r\n                    <option value=\"all\">All members</option>\r\n                    <option value=\"1\">Unapproved</option>\r\n                    <option value=\"2\">Onaylı</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Format</label>\r\n              <select class=\"form-control\" name=\"format\">\r\n                    <option value=\"json\">JSON</option>\r\n                </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Member information</label>\r\n              <div class=\"form-group\">\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[client_id]\" checked value=\"1\"> ID\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[email]\" checked value=\"1\"> Email\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[name]\" checked value=\"1\"> Surname\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[username]\" checked value=\"1\"> Username\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[telephone]\" checked value=\"1\"> Phone Number\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[balance]\" checked value=\"1\"> Balance\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[spent]\" checked value=\"1\"> Spending\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[register_date]\" checked value=\"1\"> Date of registration\r\n                  </label>\r\n                  <label class=\"checkbox-inline\">\r\n                    <input type=\"checkbox\" class=\"access\" name=\"exportcolumn[login_date]\" checked value=\"1\"> Last login date\r\n                  </label>\r\n              </div>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Backup users</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                        echo json_encode(["content" => $return, "title" => "Backup users"]);
                                                                                                                                                                    } else {
                                                                                                                                                                        if ($action == "all_numbers") {
                                                                                                                                                                            $rows = $conn->prepare("SELECT * FROM clients");
                                                                                                                                                                            $rows->execute([]);
                                                                                                                                                                                $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                                                $numbers = "";
                                                                                                                                                                                $emails = "";
                                                                                                                                                                                    foreach ($rows as $row) {
                                                                                                                                                                                if ($row["telephone"]) {
                                                                                                                                                                                    $numbers .= $row["telephone"] . "\n";
                                                                                                                                                                                        }
                                                                                                                                                                                $emails .= $row["email"] . "\n";
                                                                                                                                                                                        }
                                                                                                                                                                                $return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Member Phone Numbers</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>" . $numbers . "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Member E-mail Addresses</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>" . $emails . "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                echo json_encode(["content" => $return, "title" => "User information"]);
                                                                                                                                                                        } else {
                                                                                                                                                                            if ($action == "details") {
                                                                                                                                                                                $toplamkullanici = $conn->prepare("SELECT * FROM clients");
                                                                                                                                                                                $toplamkullanici->execute();
                                                                                                                                                                                $toplamkullanici = $toplamkullanici->rowCount();
                                                                                                                                                                                $query = $conn->query("SELECT sum(balance) as toplambakiye FROM clients")->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                $query2 = $conn->query("SELECT sum(order_charge) as order_charge FROM orders")->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                $negatifbakiye = $conn->prepare("SELECT * FROM clients where balance < 0");
                                                                                                                                                                                $negatifbakiye->execute();
                                                                                                                                                                                $negatifbakiye = $negatifbakiye->rowCount();
                                                                                                                                                                                $bakiyesiz = $conn->prepare("SELECT * FROM clients where balance = 0");
                                                                                                                                                                                $bakiyesiz->execute();
                                                                                                                                                                                $bakiyesiz = $bakiyesiz->rowCount();
                                                                                                                                                                                $return = "<form>\r\n        <div class=\"modal-body\">\r\n\t\t\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Total Users : " . $toplamkullanici . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Total Available Balance : " . $query["toplambakiye"] . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Total Balance Spent : " . $query2["order_charge"] . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>User with Negative Balance : " . $negatifbakiye . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>User with Zero Balance : " . $bakiyesiz . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                echo json_encode(["content" => $return, "title" => "Detail"]);
                                                                                                                                                                            } else {
                                                                                                                                                                                if ($action == "price_user") {
                                                                                                                                                                                    $id = $_POST["id"];
                                                                                                                                                                                    $price = $conn->prepare("SELECT *,services.service_id as serviceid,services.service_price as price,clients_price.service_price as clientprice FROM services LEFT JOIN clients_price ON clients_price.service_id=services.service_id && clients_price.client_id=:id ");
                                                                                                                                                                                    $price->execute(["id" => $id]);
                                                                                                                                                                                    $price = $price->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/clients/price/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n        <div class=\"majer\">\r\n               <div>\r\n                  <div class=\"services-import__list-wrap services-import__list-active\">\r\n                     <div class=\"services-import__scroll-wrap\">\r\n                        <span>\r\n                             <div class=\"services-import__packages\">\r\n                                <ul>";
                                                                                                                                                                                    foreach ($price as $row) {
                                                                                                                                                                                        $return .= "<li id=\"service-" . $row["serviceid"] . "\">\r\n                                     <label class=\"row\" style=\"margin:0\">\r\n                                     <p class=\"col-md-8 col-xs-10\" style=\"margin-top:5px;padding:0px;\">\r\n                                        <span class=\"label-id\" style=\"margin-right:7px\">" . $row["serviceid"] . "</span>" . $row["service_name"] . "</p>\r\n                                        \r\n                                           <span class=\"col-md-1 col-xs-2\" style=\"margin-top:5px\">" . $row["price"] . "</span>\r\n                                        <span class=\"col-md-2 col-xs-10\" >\r\n                                        <div class=\"input-group\" style=\"width:100%\">\r\n                                           <input type=\"text\" style=\"border-radius:5px\" class=\"form_field field_price form-control\" name=\"price[" . $row["serviceid"] . "]\" value=\"" . $row["clientprice"] . "\">\r\n                                           </div>\r\n                                        </span>\r\n                                        \r\n                                           <div class=\"col-md-1 col-xs-2\" style=\"text-align:right;font-size:17px;top:5;right:17px;\"  data-id=\"servicedelete-" . $row["serviceid"] . "\" data-service=\"" . $row["serviceid"] . "\">\r\n                                             <span class=\"fa fa-trash\"></span>\r\n                                           </div>\r\n                                        \r\n                                        \r\n                                     </label>\r\n                                    </li>";
                                                                                                                                                                                    }
                                                                                                                                                                                    $return .= "</ul>\r\n                             </div>\r\n                          </span></div>\r\n                  </div>\r\n               </div>\r\n            </div>\r\n            <script>\r\n\r\n              \$('[data-id^=\"servicedelete-\"]').click(function(){\r\n                var id        = \$(this).attr(\"data-service\");\r\n                \$(\"[name='price[\"+id+\"]']\").val(\"\");\r\n                //\$(\"ul > li#service-\"+id).remove();\r\n              });\r\n\r\n            </script>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Special Pricing"]);
                                                                                                                                                                                } else {
                                                                                                                                                                                    if ($action == "order_errors") {
                                                                                                                                                                                        $id = $_POST["id"];
                                                                                                                                                                                        $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                        $row->execute(["id" => $id]);
                                                                                                                                                                                        $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                        $errors = json_decode($row["order_error"]);
                                                                                                                                                                                        $return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Information from the (provider: " . funwithai($row["order_api"]) . ")</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
                                                                                                                                                                                        $return .= print_r($errors, true);
                                                                                                                                                                                        $return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                        echo json_encode(["content" => $return, "title" => "details (ID: " . $row["order_id"] . ") "]);
                                                                                                                                                                                    } else {
                                                                                                                                                                                        if ($action == "order_comment") {
                                                                                                                                                                                            $id = $_POST["id"];
                                                                                                                                                                                            $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                            $row->execute(["id" => $id]);
                                                                                                                                                                                            $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                            $arr = json_decode($row["order_extras"], true);
                                                                                                                                                                                            $cnazede = $arr["comments"];
                                                                                                                                                                                            $return = "<form>\r\n        <div class=\"modal-body\">\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Comments</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
                                                                                                                                                                                            $return .= print_r($cnazede, true);
                                                                                                                                                                                            $return .= "</textarea>\r\n            </div>\r\n          </div>\r\n        </div>\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                            echo json_encode(["content" => $return, "title" => "Comments"]);
                                                                                                                                                                                        } else {
                                                                                                                                                                                            if ($action == "order_details") {
                                                                                                                                                                                                $id = $_POST["id"];
                                                                                                                                                                                                $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                                $row->execute(["id" => $id]);
                                                                                                                                                                                                $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                $detail = json_decode($row["order_detail"]);
                                                                                                                                                                                                $return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Information from the provider</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
                                                                                                                                                                                                $return .= print_r($detail, true);
                                                                                                                                                                                                $return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Order ID</label>\r\n              <input class=\"form-control\" value=\"" . $row["api_orderid"] . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n     <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Provider Name</label>\r\n              <input class=\"form-control\" value=\"" . funwithai($row["order_api"]) . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n                <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Last update</label>\r\n              <input class=\"form-control\" value=\"" . $row["last_check"] . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);
                                                                                                                                                                                            } else {
                                                                                                                                                                                                if ($action == "order_orderurl") {
                                                                                                                                                                                                    $id = $_POST["id"];
                                                                                                                                                                                                    $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                                    $row->execute(["id" => $id]);
                                                                                                                                                                                                    $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                    $detail = json_decode($row["order_detail"]);
                                                                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/orders/set_orderurl/" . $id) . "\" method=\"post\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Order Link</label>\r\n              <input class=\"form-control\" value=\"" . $row["order_url"] . "\" name=\"url\">\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);
                                                                                                                                                                                                } else {
                                                                                                                                                                                                    if ($action == "order_startcount") {
                                                                                                                                                                                                        $id = $_POST["id"];
                                                                                                                                                                                                        $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                                        $row->execute(["id" => $id]);
                                                                                                                                                                                                        $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                        $detail = json_decode($row["order_detail"]);
                                                                                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/orders/set_startcount/" . $id) . "\" method=\"post\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Number of starts</label>\r\n              <input class=\"form-control\" value=\"" . $row["order_start"] . "\" name=\"start\">\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                        echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);
                                                                                                                                                                                                    } else {
                                                                                                                                                                                                        if ($action == "order_partial") {
                                                                                                                                                                                                            $id = $_POST["id"];
                                                                                                                                                                                                            $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                                            $row->execute(["id" => $id]);
                                                                                                                                                                                                            $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                            $detail = json_decode($row["order_detail"]);
                                                                                                                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/orders/set_partial/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Amount not gone</label>\r\n              <input class=\"form-control\" name=\"remains\">\r\n            </div>\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                            echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);
                                                                                                                                                                                                        } else {
                                                                                                                                                                                                            if ($action == "subscriptions_expiry") {
                                                                                                                                                                                                                $id = $_POST["id"];
                                                                                                                                                                                                                $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
                                                                                                                                                                                                                $row->execute(["id" => $id]);
                                                                                                                                                                                                                $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                $detail = json_decode($row["order_detail"]);
                                                                                                                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/subscriptions/set_expiry/" . $id) . "\" method=\"post\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Number of starts</label>\r\n              <input class=\"form-control datetime\" value=\"";
                                                                                                                                                                                                                if ($row["subscriptions_expiry"] != "1970-01-01") {
                                                                                                                                                                                                                    $return .= date("d/m/Y", strtotime($row["subscriptions_expiry"]));
                                                                                                                                                                                                                }
                                                                                                                                                                                                                $return .= "\" name=\"expiry\">\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>\r\n          <link rel=\"stylesheet\" type=\"text/css\" href=\"" . site_url("js/") . "datepicker/css/bootstrap-datepicker3.min.css\">\r\n          <script type=\"text/javascript\" src=\"" . site_url("js/") . "datepicker/js/bootstrap-datepicker.min.js\"></script>\r\n          <script type=\"text/javascript\" src=\"" . site_url("js/") . "datepicker/locales/bootstrap-datepicker.tr.min.js\"></script>\r\n          ";
                                                                                                                                                                                                                echo json_encode(["content" => $return, "title" => "Subscription end date (ID: " . $row["order_id"] . ") "]);
                                                                                                                                                                                                            } else {
                                                                                                                                                                                                                if ($action == "payment_edit") {
                                                                                                                                                                                                                    $id = $_POST["id"];
                                                                                                                                                                                                                    $payment = $conn->prepare("SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_id=:id");
                                                                                                                                                                                                                    $payment->execute(["id" => $id]);
                                                                                                                                                                                                                    $payment = $payment->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                    $methods = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' ");
                                                                                                                                                                                                                    $methods->execute();
                                                                                                                                                                                                                    $methods = $methods->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/payments/edit-online/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment method</label>\r\n              <select class=\"form-control\" name=\"method\">";
                                                                                                                                                                                                                    foreach ($methods as $method) {
                                                                                                                                                                                                                        $return .= "<option value=\"" . $method["id"] . "\"";
                                                                                                                                                                                                                        if ($payment["payment_method"] == $method["id"]) {
                                                                                                                                                                                                                            $return .= "selected";
                                                                                                                                                                                                                        }
                                                                                                                                                                                                                        $return .= ">" . $method["method_name"] . "</option>";
                                                                                                                                                                                                                    }
                                                                                                                                                                                                                    $return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">NOTE</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"" . $payment["payment_note"] . "\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Arrange payment online (ID: " . $id . ") "]);
                                                                                                                                                                                                                } else {
                                                                                                                                                                                                                    if ($action == "payment_new") {
                                                                                                                                                                                                                        $methods = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' ");
                                                                                                                                                                                                                        $methods->execute();
                                                                                                                                                                                                                        $methods = $methods->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/payments/new-online") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Username</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"username\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">Amount</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"amount\" value=\"\">\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Add/Retract</label>\r\n              <select class=\"form-control\" name=\"add-remove\">\r\n                <option value=\"add\">Add</option>\r\n                <option value=\"remove\">subtract</option>\r\n            </select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment method</label>\r\n              <select class=\"form-control\" name=\"method\">";
                                                                                                                                                                                                                        foreach ($methods as $method) {
                                                                                                                                                                                                                            $return .= "<option value=\"" . $method["id"] . "\">" . $method["method_name"] . "</option>";
                                                                                                                                                                                                                        }
                                                                                                                                                                                                                        $return .= "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\">NOTE</label>\r\n            <input type=\"text\" class=\"form-control\" name=\"note\" value=\"\">\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Add payment</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                                        echo json_encode(["content" => $return, "title" => "Online Add payment"]);
                                                                                                                                                                                                                    } else {
                                                                                                                                                                                                                        if ($action == "payment_detail") {
                                                                                                                                                                                                                            $id = $_POST["id"];
                                                                                                                                                                                                                            $row = $conn->prepare("SELECT * FROM payments WHERE payment_id=:id ");
                                                                                                                                                                                                                            $row->execute(["id" => $id]);
                                                                                                                                                                                                                            $row = $row->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                            $detail = json_decode($row["payment_extra"]);
                                                                                                                                                                                                                            $return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment info</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
                                                                                                                                                                                                                            $return .= print_r($detail, true);
                                                                                                                                                                                                                            $return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Last update</label>\r\n              <input class=\"form-control\" value=\"" . $row["payment_update_date"] . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                                            echo json_encode(["content" => $return, "title" => "Payment details (ID: " . $row["payment_id"] . ") "]);
                                                                                                                                                                                                                        } else {
                                                                                                                                                                                                                            if ($action == "module_ref") {
                                                                                                                                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/ref") . "\" method=\"post\" data-xhr=\"true\">    \r\n        <div class=\"modal-body\">\r\n        <div class=\"form-group\">\r\n              <label class=\"control-label\">Reference System</label>\r\n              <select class=\"form-control\" name=\"referral\">\r\n                <option value=\"2\" ";
                                                                                                                                                                                                                                if ($settings["referral"] == 2) {
                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                $return .= ">Active</option>\r\n                <option value=\"1\" ";
                                                                                                                                                                                                                                if ($settings["referral"] == 1) {
                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                $return .= ">Passive</option>\r\n              </select>\r\n            </div>\r\n              <hr />\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Referral Bonus %</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_bonus\" value=\"" . $settings["ref_bonus"] . "\">\r\n            </div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Max Loading Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"ref_max\" value=\"" . $settings["ref_max"] . "\">\r\n\t\t\t  <p class=\"help-block\">\r\n                <small>You can get a reference bonus for loading up to a maximum of Amount.</small>\r\n\t\t\t  </p>\r\n\t\t\t</div>\r\n\t\t\t<div class=\"form-group\">\r\n              <label class=\"control-label\">Reference Type</label>\r\n              <select class=\"form-control\" name=\"ref_type\">\r\n                <option value=\"1\" ";
                                                                                                                                                                                                                                if ($settings["ref_type"] == 1) {
                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                $return .= ">On First</option>\r\n                <option value=\"0\" ";
                                                                                                                                                                                                                                if ($settings["ref_type"] == 0) {
                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                $return .= ">On Every Upload</option>\r\n              </select>\r\n            </div>\r\n   \r\n        </div>\r\n\r\n          <div class=\"modal-footer\">            \r\n          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
                                                                                                                                                                                                                                echo json_encode(["content" => $return, "title" => "Reference System"]);
                                                                                                                                                                                                                            } else {
                                                                                                                                                                                                                                if ($action == "module_child") {
                                                                                                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/module_child") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n     \r\n     <div class=\"form-group\">\r\n          <label class=\"control-label\">Child panel Satışı</label>\r\n          <select class=\"form-control\" name=\"panel_selling\">\r\n            <option value=\"2\" ";
                                                                                                                                                                                                                                    if ($settings["panel_selling"] == 2) {
                                                                                                                                                                                                                                        $return .= "selected";
                                                                                                                                                                                                                                    }
                                                                                                                                                                                                                                    $return .= ">Active</option>\r\n            <option value=\"1\" ";
                                                                                                                                                                                                                                    if ($settings["panel_selling"] == 1) {
                                                                                                                                                                                                                                        $return .= "selected";
                                                                                                                                                                                                                                    }
                                                                                                                                                                                                                                    $return .= ">Passive</option>\r\n          </select>\r\n        </div>\r\n     \r\n     <div class=\"form-group\">\r\n              <label class=\"control-label\">Monthly Fee</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"panel_price\" value=\"" . $settings["panel_price"] . "\">\r\n            </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">            \r\n          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n      </form>  ";
                                                                                                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Child Panel"]);
                                                                                                                                                                                                                                } else {
                                                                                                                                                                                                                                    if ($action == "module_balance") {
                                                                                                                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/module_balance") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n     \r\n     <div class=\"form-group\">\r\n          <label class=\"control-label\">Free Balance</label>\r\n          <select class=\"form-control\" name=\"free_balance\">\r\n            <option value=\"2\" ";
                                                                                                                                                                                                                                        if ($settings["free_balance"] == 2) {
                                                                                                                                                                                                                                            $return .= "selected";
                                                                                                                                                                                                                                        }
                                                                                                                                                                                                                                        $return .= ">Active</option>\r\n            <option value=\"1\" ";
                                                                                                                                                                                                                                        if ($settings["free_balance"] == 1) {
                                                                                                                                                                                                                                            $return .= "selected";
                                                                                                                                                                                                                                        }
                                                                                                                                                                                                                                        $return .= ">Passive</option>\r\n          </select>\r\n        </div>\r\n     \r\n     <div class=\"form-group\">\r\n              <label class=\"control-label\">Gift Amount</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"free_amount\" value=\"" . $settings["free_amaount"] . "\">\r\n            </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">            \r\n          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n      </form>  ";
                                                                                                                                                                                                                                        echo json_encode(["content" => $return, "title" => "Free Balance"]);
                                                                                                                                                                                                                                    } else {
                                                                                                                                                                                                                                        if ($action == "module_cache") {
                                                                                                                                                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/settings/modules/module_cache") . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n        <div class=\"modal-body\">\r\n\r\n     \r\n     <div class=\"form-group\">\r\n          <label class=\"control-label\">Cache Sistemi</label>\r\n          <select class=\"form-control\" name=\"cache\">\r\n            <option value=\"2\" ";
                                                                                                                                                                                                                                            if ($settings["cache"] == 2) {
                                                                                                                                                                                                                                                $return .= "selected";
                                                                                                                                                                                                                                            }
                                                                                                                                                                                                                                            $return .= ">Active</option>\r\n            <option value=\"1\" ";
                                                                                                                                                                                                                                            if ($settings["cache"] == 1) {
                                                                                                                                                                                                                                                $return .= "selected";
                                                                                                                                                                                                                                            }
                                                                                                                                                                                                                                            $return .= ">Passive</option>\r\n          </select>\r\n        </div>\r\n     \r\n     <div class=\"form-group\">\r\n              <label class=\"control-label\">Cache Time (Hours)</label>\r\n              <input type=\"text\" class=\"form-control\" name=\"cache_time\" value=\"" . $settings["cache_time"] . "\">\r\n            </div>\r\n\r\n        </div>\r\n        \r\n        </div>\r\n\r\n          <div class=\"modal-footer\">            \r\n          <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n      </form>  ";
                                                                                                                                                                                                                                            echo json_encode(["content" => $return, "title" => "Systems Cache"]);
                                                                                                                                                                                                                                        } else {
                                                                                                                                                                                                                                            if ($action == "edit_code") {
                                                                                                                                                                                                                                                $id = $_POST["id"];
                                                                                                                                                                                                                                                $int = $conn->prepare("SELECT * FROM integrations WHERE id=:id");
                                                                                                                                                                                                                                                $int->execute(["id" => $id]);
                                                                                                                                                                                                                                                $int = $int->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                                                $return = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n\r\n       <div class=\"modal-body\">\r\n                            <div id=\"editIntegrationError\" class=\"error-summary alert alert-danger hidden\"></div>                <div class=\"form edit-integration-modal-body\">\r\n                                <div class=\"form-group field-editintegrationform-code\">\r\n            <label class=\"control-label\" for=\"editintegrationform-code\">code area</label>\r\n            <textarea id=\"editintegrationform-code\" class=\"form-control\" name=\"code\" rows=\"7\" placeholder=\"\">" . $int["code"] . "</textarea>\r\n            </div>                    <div class=\"form-group field-editintegrationform-visibility\">\r\n            <label class=\"control-label\" for=\"editintegrationform-visibility\">Visibility</label>\r\n            <select class=\"form-control\" name=\"visibility\">\r\n            <option value=\"1\" ";
                                                                                                                                                                                                                                                if ($int["visibility"] == 1) {
                                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                                $return .= ">all pages</option>\r\n            <option value=\"2\" ";
                                                                                                                                                                                                                                                if ($int["visibility"] == 2) {
                                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                                $return .= ">Not logged in</option>\r\n            <option value=\"3\" ";
                                                                                                                                                                                                                                                if ($int["visibility"] == 3) {
                                                                                                                                                                                                                                                    $return .= "selected";
                                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                                $return .= ">Signed in</option>\r\n            </select>\r\n            </div>                </div>\r\n                        </div>\r\n                        <div class=\"modal-footer\">\r\n                            <button type=\"submit\" class=\"btn btn-primary\">\r\n                                Update                </button>\r\n                            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">\r\n                                Close                </button>\r\n                            <a href=\"/admin/settings/integrations/disabled/" . $id . "\" class=\"btn btn-link pull-right deactivate-integration-btn\">\r\n                                deactivate\r\n                            </a>\r\n                        </div>\r\n                        </form>    ";
                                                                                                                                                                                                                                                echo json_encode(["content" => $return, "title" => "Edit integration (ID: " . $id . ")"]);
                                                                                                                                                                                                                                            } else {
                                                                                                                                                                                                                                                if ($action == "edit_google") {
                                                                                                                                                                                                                                                    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/google") . "\" method=\"post\" data-xhr=\"true\">\r\n            \r\n                    <div class=\"modal-body\">\r\n\r\n                 \r\n                 <div class=\"form-group\">\r\n                          <label class=\"control-label\">Site Key</label>\r\n                          <input type=\"text\" class=\"form-control\" name=\"pwd\" value=\"" . $settings["recaptcha_key"] . "\">\r\n                        </div>\r\n            \r\n                        <div class=\"form-group\">\r\n                        <label class=\"control-label\">Secret Key</label>\r\n                        <input type=\"text\" class=\"form-control\" name=\"secret\" value=\"" . $settings["recaptcha_secret"] . "\">\r\n                      </div>\r\n                    </div>\r\n            \r\n                      <div class=\"modal-footer\">            \r\n                      <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n                        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n                      </div>\r\n                  </form>  ";
                                                                                                                                                                                                                                                    echo json_encode(["content" => $return, "title" => "Google reCAPTCHA v2"]);
                                                                                                                                                                                                                                                } else {
                                                                                                                                                                                                                                                    if ($action == "edit_seo") {
                                                                                                                                                                                                                                                        $return = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/seo") . "\" method=\"post\" data-xhr=\"true\">\r\n            \r\n                    <div class=\"modal-body\">\r\n        <div class=\"form-group\">\r\n          <label for=\"\" class=\"control-label\">Title</label>\r\n          <input type=\"text\" class=\"form-control\" name=\"title\" value=\"" . $settings["site_title"] . "\">\r\n        </div>\r\n        <div class=\"form-group\">\r\n          <label for=\"\" class=\"control-label\">Keywords</label>\r\n          <input type=\"text\" class=\"form-control\" name=\"keywords\" value=\"" . $settings["site_keywords"] . "\">\r\n        </div>\r\n        <div class=\"form-group\">\r\n          <label class=\"control-label\">Description</label>\r\n          <textarea class=\"form-control\" rows=\"3\" name=\"description\">" . $settings["site_description"] . "</textarea>\r\n        </div>\r\n                      \r\n                      \r\n                    </div>\r\n            \r\n                      <div class=\"modal-footer\">            \r\n                      <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n                        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n                      </div>\r\n                  </form>  ";
                                                                                                                                                                                                                                                        echo json_encode(["content" => $return, "title" => "SEO Adjustments"]);
                                                                                                                                                                                                                                                    } else {
                                                                                                                                                                                                                                                        if ($action == "edit_ticket") {
                                                                                                                                                                                                                                                            $id = $_POST["id"];
                                                                                                                                                                                                                                                            $tickets = $conn->prepare("SELECT * FROM ticket_reply WHERE id=:id");
                                                                                                                                                                                                                                                            $tickets->execute(["id" => $id]);
                                                                                                                                                                                                                                                            $tickets = $tickets->fetch(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                                                            $return = "<form class=\"form\" action=\"" . site_url("admin/tickets/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n            \r\n                    <div class=\"modal-body\">\r\n        <div class=\"form-group\">\r\n          <label class=\"control-label\">Message Content</label>\r\n          <textarea class=\"form-control\" rows=\"5\" name=\"description\">" . $tickets["message"] . "</textarea>\r\n        </div>\r\n                    </div>\r\n                      <div class=\"modal-footer\">            \r\n                      <button type=\"submit\" class=\"btn btn-primary\">Update</button>\r\n                        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n                      </div>\r\n                  </form>  ";
                                                                                                                                                                                                                                                            echo json_encode(["content" => $return, "title" => "Edit support message"]);
                                                                                                                                                                                                                                                        }
                                                                                                                                                                                                                                                    }
                                                                                                                                                                                                                                                }
                                                                                                                                                                                                                                            }
                                                                                                                                                                                                                                        }
                                                                                                                                                                                                                                    }
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                            }
                                                                                                                                                                                                                        }
                                                                                                                                                                                                                    }
                                                                                                                                                                                                                }
                                                                                                                                                                                                            }
                                                                                                                                                                                                        }
                                                                                                                                                                                                    }
                                                                                                                                                                                                }
                                                                                                                                                                                            }
                                                                                                                                                                                        }
                                                                                                                                                                                    }
                                                                                                                                                                                }
                                                                                                                                                                            }
                                                                                                                                                                        }
                                                                                                                                                                    }
                                                                                                                                                                }
                                                                                                                                                            }
                                                                                                                                                        }
                                                                                                                                                    }
                                                                                                                                                }
                                                                                                                                            }
                                                                                                                                        }
                                                                                                                                    }
                                                                                                                                }
                                                                                                                            }
                                                                                                                        }
                                                                                                                    }
                                                                                                                }
                                                                                                            }
                                                                                                        }
                                                                                                    }
                                                                                                }
                                                                                            }
                                                                                        }
                                                                                    }
                                                                                }
                                                                            }
                                                                        }
                                                                    }
                                                                }
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    // Fixed unmatched closing braces and improved structure
        }
    }
}

if( $action == "add_currency" ){
            $currency_code = abcus("id", $settings["site_currency"], "name");

    $return = '<form class="form" action="'.site_url("admin/settings/currency/add").'" method="post" data-xhr="true">

        <div class="modal-body">

          <div class="form-group">
            <label class="form-group__service-name">Currency symbol</label>
            <input type="text" class="form-control" name="symbol" value="">
          </div>

          
          <div class="form-group">
            <label class="form-group__service-name">Currency Name</label>
            <input type="text" class="form-control" name="name" value="">
          </div>

          <div class="form-group">
            <label class="form-group__service-name">1 '.$currency_code.' = </label>
            <input type="text" class="form-control" name="value" value="">
          </div>
       
          <div class="modal-footer">
            <button type="submit" class="btn btn-primary">Add Currency</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
          </div>
          </form>';
    echo json_encode(["content"=>$return,"title"=>"Add Currency"]);
    }
if( $action == "edit_currency" ){
    $id         = $_POST["id"];
    $provider   = $conn->prepare("SELECT * FROM currency WHERE id=:id ");
    $provider   ->execute(array("id"=>$id));
    $provider   = $provider->fetch(PDO::FETCH_ASSOC);
    $cur=$provider["name"];
    if($provider["rate"]==2){
                      $provider["value"]=liverate($cur);  
    }else{
                           $provider["value"]=$provider["value"];  
   
    }
                        
               
    $return = '<form class="form" action="'.site_url("admin/settings/currency/edit/".$id).'" method="post" data-xhr="true">

        <div class="modal-body">

          <div class="form-group">
            <label class="form-group__service-name">Currency Name</label>
            <input type="text" class="form-control" name="name" value="'.$provider["name"].'">
          </div>
          <div class="form-group">
            <label class="form-group__service-name">Currency Symbol</label>
            <input type="text" class="form-control" name="symbol" value="'.$provider["symbol"].'">
          </div>
<div class="form-group">
            <label class="form-group__service-name">Exchange Rates</label>
            <input type="text" class="form-control" name="currencyvalue" value="'.$provider["value"].'">
          </div> 


<div class="service-mode__block">
                <div class="form-group">
                <label>Currency Status</label>
                  <select class="form-control" name="status">
                      <option value="1"'; if( $provider["status"] == 1 ): $return.='selected'; endif; $return.='>Enabled</option>
                      <option value="2"'; if( $provider["status"] == 2 ): $return.='selected'; endif; $return.='>Disabled</option>
                  </select>
                </div>
              </div>


          </div>
          
          

          <div class="modal-footer">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>

         </form>';  
    echo json_encode(["content"=>$return,"title"=>"Edit currency (".$provider["name"].") "]);
   

 }
 elseif( $action == "coustm_rate" ){
    $id     = $_POST["id"];
    $row    = $conn->prepare("SELECT * FROM clients WHERE client_id=:id ");
    $row ->execute(array("id"=>$id));
    $row    = $row->fetch(PDO::FETCH_ASSOC);
    
    $return = '<form class="form" action="'.site_url("admin/clients/set_discount/".$id).'" method="post" data-xhr="true">
        <div class="modal-body">

          <div class="service-mode__block">
            <div class="form-group">
            <label>Discount Percentage (%)</label>
              <input class="form-control" name="coustm_rate" placeholder="25"   value="'.$row["coustm_rate"].'"    >
            </div>
          </div>

        </div>

          <div class="modal-footer">
            <button type="submit" class="btn btn-primary">Save</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
          </div>
          </form>';
    echo json_encode(["content"=>$return,"title"=>"Bulk Discount (For: ".$row["username"].") "]);


}
?>






