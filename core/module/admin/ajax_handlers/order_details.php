<?php
$id = (int)$_POST["id"];
if ($id <= 0) {
    echo json_encode(["content" => "Invalid order ID", "title" => "Error"]);
    exit;
}
$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);

$rawDetail = $row["order_detail"];
$decoded = json_decode($rawDetail);
if ($decoded !== null) {
    $detailDisplay = print_r($decoded, true);
} else {
    $detailDisplay = $rawDetail; // Fallback to raw string
}

$return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Information from the provider</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
$return .= htmlspecialchars($detailDisplay, ENT_QUOTES, 'UTF-8');
$return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Order ID</label>\r\n              <input class=\"form-control\" value=\"" . htmlspecialchars($row["api_orderid"]) . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n     <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Provider Name</label>\r\n              <input class=\"form-control\" value=\"" . htmlspecialchars(funwithai($row["order_api"])) . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n                <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Last update</label>\r\n              <input class=\"form-control\" value=\"" . htmlspecialchars($row["last_check"]) . "\" readonly>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Order details (ID: " . (int)$row["order_id"] . ") "]);
