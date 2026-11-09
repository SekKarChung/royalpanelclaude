<?php
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["content" => "Invalid order ID", "title" => "Error"]);
    exit;
}
$row = $conn->prepare("SELECT * FROM orders WHERE order_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    echo json_encode(["content" => "Order not found", "title" => "Error"]);
    exit;
}
$arr = json_decode((string) ($row["order_extras"] ?? ""), true);
if (!is_array($arr)) {
    $arr = [];
}
$comments = $arr["comments"] ?? "";

// Comments are stored as one array entry per line (see neworderBuildOrderExtras).
if (is_array($comments)) {
    $displayText = implode("\n", array_map("strval", $comments));
} else {
    $displayText = (string) $comments;
}
if (trim($displayText) === "") {
    $displayText = "No comments on this order.";
}

$return = "<form>\r\n        <div class=\"modal-body\">\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Comments</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>";
$return .= htmlspecialchars($displayText, ENT_QUOTES, 'UTF-8');
$return .= "</textarea>\r\n            </div>\r\n          </div>\r\n        </div>\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Comments"]);
