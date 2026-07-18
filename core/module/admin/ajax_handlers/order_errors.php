<?php
$id = (int)$_POST["id"];
if ($id <= 0) {
    echo json_encode(["content" => "Invalid order ID", "title" => "Error"]);
    exit;
}
$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);

$rawError = $row["order_error"];

// Attempt JSON decode; fall back to raw string if decode fails
$decoded = json_decode($rawError);
if ($decoded !== null) {
    $errorDisplay = print_r($decoded, true);
} else {
    $errorDisplay = $rawError; // Plain text error string
}

$return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Information from the (provider: " . htmlspecialchars(funwithai($row["order_api"])) . ")</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
$return .= htmlspecialchars($errorDisplay);
$return .= "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Error details (ID: " . (int)$row["order_id"] . ") "]);
