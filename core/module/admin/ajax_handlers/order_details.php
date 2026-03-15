<?php
$id = $_POST["id"];
$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);
$detail = json_decode($row["order_detail"]);
$return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Information from the provider</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
$return .= print_r($detail, true);
$return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Order ID</label>\r\n              <input class=\"form-control\" value=\"" . $row["api_orderid"] . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n     <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Provider Name</label>\r\n              <input class=\"form-control\" value=\"" . funwithai($row["order_api"]) . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n                <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Last update</label>\r\n              <input class=\"form-control\" value=\"" . $row["last_check"] . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Order details (ID: " . $row["order_id"] . ") "]);