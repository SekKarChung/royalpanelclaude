<?php
$id = $_POST["id"];
$row = $conn->prepare("SELECT payments.*, payment_methods.method_name FROM payments LEFT JOIN payment_methods ON payment_methods.id = payments.payment_method WHERE payments.payment_id=:id ");
$row->execute(["id" => $id]);
$row = $row->fetch(PDO::FETCH_ASSOC);

// Merge current and legacy metadata without disclosing filesystem paths.
$decode = static function ($value): array {
    if (is_array($value)) return $value;
    if (!is_string($value) || $value === '') return [];
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
};
$paymentExtra = array_replace($decode($row['payment_extra'] ?? null), $decode($row['payment_note'] ?? null));
$hasReceipt = !empty($paymentExtra['image']);
unset($paymentExtra['image']);

// Start building the form
$return =
    "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment Info</label>\r\n              <textarea class=\"form-control\" rows=\"10\" readonly style=\"font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 12px; word-break: break-all; white-space: pre-wrap;\">";

// Format payment extra data for display
if (is_array($paymentExtra) && !empty($paymentExtra)) {
    // Pretty print the JSON data
    $return .= htmlspecialchars(
        json_encode($paymentExtra, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ENT_QUOTES,
        "UTF-8",
    );
} else {
    $return .= "(No payment info available)";
}

if ($hasReceipt && !empty($row['payment_id'])) {
    $url = site_url('admin/payments/receipt/' . (int) $row['payment_id']);
    $receiptLink = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">Download receipt</a>';
} else {
    $receiptLink = '';
}

$return .=
    "</textarea>" . $receiptLink . "\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Payment Status</label>\r\n              <input class=\"form-control\" value=\"";

// Display payment status
$status_text = "Unknown";
switch ((int) $row["payment_status"]) {
    case 1:
        $status_text = "Pending";
        break;
    case 2:
        $status_text = "Canceled";
        break;
    case 3:
        $status_text = "Completed";
        break;
    case 4:
        $status_text = "Expired";
        break;
}
$return .= htmlspecialchars($status_text, ENT_QUOTES, "UTF-8");
$return .=
    "\" readonly>\r
            </div>\r
          </div>\r
\r
          <div class=\"service-mode__block\">\r
            <div class=\"form-group\">\r
            <label>Payment Method</label>\r
              <input class=\"form-control\" value=\"";

// Display payment method
if ($row["payment_method"] == 0) {
    $method_text = "Bonus";
} elseif ($row["payment_method"] == -1) {
    $method_text = "Free";
} else {
    $method_text = isset($row["method_name"]) ? $row["method_name"] : "Unknown";
}
$return .= htmlspecialchars($method_text, ENT_QUOTES, "UTF-8");
$return .=
    "\" readonly>\r
            </div>\r
          </div>\r
\r
          <div class=\"service-mode__block\">\r
            <div class=\"form-group\">\r
            <label>Payment Mode</label>\r
              <input class=\"form-control\" value=\"";

// Display payment mode
$mode_text =
    isset($row["payment_mode"]) && $row["payment_mode"] === "Otomatik"
        ? "Automatic"
        : "Manual";
$return .= htmlspecialchars($mode_text, ENT_QUOTES, "UTF-8");
$return .=
    "\" readonly>\r
            </div>\r
          </div>\r
\r
          <div class=\"service-mode__block\">\r
            <div class=\"form-group\">\r
            <label>Amount</label>\r
              <input class=\"form-control\" value=\"";
$return .= htmlspecialchars(
    number_format((float) $row["payment_amount"], 2, ".", ","),
    ENT_QUOTES,
    "UTF-8",
);
$return .=
    "\" readonly>\r
            </div>\r
          </div>\r
\r
          <div class=\"service-mode__block\">\r
            <div class=\"form-group\">\r
            <label>Last Update</label>\r
              <input class=\"form-control\" value=\"" .
    htmlspecialchars(
        date("M d, Y H:i", strtotime($row["payment_update_date"])),
        ENT_QUOTES,
        "UTF-8",
    ) .
    "\" readonly>\r
            </div>\r
          </div>\r
\r
        </div>\r
\r
          <div class=\"modal-footer\">\r
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r
          </div>\r
          </form>";

echo json_encode([
    "content" => $return,
    "title" =>
        "Payment Details (ID: " .
        htmlspecialchars((int) $row["payment_id"], ENT_QUOTES, "UTF-8") .
        ")",
]);
?>
