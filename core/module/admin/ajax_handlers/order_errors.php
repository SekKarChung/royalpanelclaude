<?php
$id = $_POST["id"];
$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);
$errors = json_decode($row["order_error"]);
$return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Information from the (provider: " . funwithai($row["order_api"]) . ")</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
$return .= print_r($errors, true);
$return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "details (ID: " . $row["order_id"] . ") "]);