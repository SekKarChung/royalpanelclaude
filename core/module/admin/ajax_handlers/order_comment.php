<?php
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