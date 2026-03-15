<?php
$id = $_POST["id"];
$bonus = $conn->prepare("SELECT * FROM payments_bonus WHERE bonus_id=:id ");
$bonus->execute(["id" => $id]);
$bonus = $bonus->fetch(PDO::FETCH_ASSOC);

// Get active payment methods
$methodList = $conn->prepare("SELECT * FROM payment_methods WHERE method_type = '2' AND id != '7'");
$methodList->execute([]);
$methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);

// Get default currency
$currency = $conn->prepare("SELECT * FROM currency WHERE `default`=:default");
$currency->execute(array("default" => 1));
$currency = $currency->fetch(PDO::FETCH_ASSOC);

$return = "<form class=\"form\" action=\"" . site_url("admin/settings/payment-bonuses/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"form-group\">\r\n          <label>Method</label>\r\n            <select class=\"form-control\" name=\"method_type\">";
foreach ($methodList as $method) {
    $return .= "<option value=\"" . $method["id"] . "\"";
    if ($bonus["bonus_method"] == $method["id"]) {
        $return .= "selected";
    }
    $return .= ">" . $method["method_name"] . "</option>";
}
$return .= "</select>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">Bonus amount (%)</label>\r\n            <input type=\"text\" name=\"amount\" class=\"form-control\" value=\"" . $bonus["bonus_amount"] . "\">\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group\">From (" . $currency["symbol"] . ")</label>\r\n            <input type=\"text\" name=\"from\" class=\"form-control\" value=\"" . $bonus["bonus_from"] . "\">\r\n          </div>\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update bonus</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>  \r\n            <a id=\"delete-row\" data-url=\"" . site_url("admin/settings/payment-bonuses/delete/" . $bonus["bonus_id"]) . "\" class=\"btn btn-link pull-right deactivate-integration-btn\">remove bonus</a>\r\n\r\n          </div>\r\n          </form>\r\n          <script src=\"https://unpkg.com/sweetalert/dist/sweetalert.min.js\"></script>\r\n          <script>\r\n          \$(\"#delete-row\").click(function(){\r\n            var action = \$(this).attr(\"data-url\");\r\n            swal({\r\n              title: \"Are you sure you want to delete this bonus?\",\r\n              text: \"If you confirm, this content will be deleted, it may not be possible to restore it.\",\r\n              icon: \"warning\",\r\n              buttons: true,\r\n              dangerMode: true,\r\n              buttons: [\"Close\", \"Yes, I am sure!\"],\r\n            })\r\n            .then((willDelete) => {\r\n              if (willDelete) {\r\n                \$.ajax({\r\n                  url:  action,\r\n                  type: \"GET\",\r\n                  dataType: \"json\",\r\n                  cache: false,\r\n                  contentType: false,\r\n                  processData: false\r\n                })\r\n                .done(function(result){\r\n                  if( result.s == \"error\" ){\r\n                    var heading = \"Unsuccessful\";\r\n                  }else{\r\n                    var heading = \"Successful\";\r\n                  }\r\n                    \$.toast({\r\n                        heading: heading,\r\n                        text: result.m,\r\n                        icon: result.s,\r\n                        loader: true,\r\n                        loaderBg: \"#9EC600\"\r\n                    });\r\n                    if (result.r!=null) {\r\n                      if( result.time ==null ){ result.time = 3; }\r\n                      setTimeout(function(){\r\n                        window.location.href  = result.r;\r\n                      },result.time*1000);\r\n                    }\r\n                })\r\n                .fail(function(){\r\n                  \$.toast({\r\n                      heading: \"Unsuccessful\",\r\n                      text: \"The request could not be fulfilled\",\r\n                      icon: \"error\",\r\n                      loader: true,\r\n                      loaderBg: \"#9EC600\"\r\n                  });\r\n                });\r\n                /* Content deletion confirmed */\r\n              } else {\r\n                \$.toast({\r\n                    heading: \"Unsuccessful\",\r\n                    text: \"Deletion request denied\",\r\n                    icon: \"error\",\r\n                    loader: true,\r\n                    loaderBg: \"#9EC600\"\r\n                });\r\n              }\r\n            });\r\n          });\r\n          </script>\r\n          ";
echo json_encode(["content" => $return, "title" => "Update payment bonus"]);