<?php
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
