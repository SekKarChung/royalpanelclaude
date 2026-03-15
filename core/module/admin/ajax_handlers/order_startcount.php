<?php
 $id = $_POST["id"];
 $row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
 $row->execute(["id" => $id]);
 $row = $row->fetch(PDO::FETCH_ASSOC);
 $detail = json_decode($row["order_detail"]);
 $return = "<form class=\"form\" action=\"" . site_url("admin/orders/set_startcount/" . $id) . "\" method=\"post\">\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Number of starts</label>\r\n              <input class=\"form-control\" value=\"" . $row["order_start"] . "\" name=\"start\">\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\">Update Settings</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
 echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);