<?php
$id = $_POST["id"];
$payment = $conn->prepare(
    "SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_id=:id",
);
$payment->execute(["id" => $id]);
$payment = $payment->fetch(PDO::FETCH_ASSOC);

// Check if payment is in automatic mode - if so, deny edit
$isAutomatic = $payment["payment_mode"] === "Otomatik";

if ($isAutomatic) {
    // Automatic mode payments cannot be edited
    echo json_encode([
        "error" => true,
        "message" =>
            "Automatic mode payments cannot be edited. Please contact support if you need to modify this payment.",
    ]);
    exit();
}

$methods = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' ");
$methods->execute();
$methods = $methods->fetchAll(PDO::FETCH_ASSOC);

// Properly escape output to prevent XSS
$paymentNote = htmlspecialchars(
    $payment["payment_note"] ?? "",
    ENT_QUOTES,
    "UTF-8",
);
$selectedMethod = (int) $payment["payment_method"];

$return =
    "<form class=\"form\" action=\"" .
    site_url("admin/payments/edit-online/" . $id) .
    "\" method=\"post\" data-xhr=\"true\">\r\n" .
    "<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') . "\">\r\n" .
    "        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label for=\"payment_method\">Payment Method</label>\r\n              <select class=\"form-control\" id=\"payment_method\" name=\"method\" required>\r\n                <option value=\"\">-- Select Payment Method --</option>";

foreach ($methods as $method) {
    $methodId = (int) $method["id"];
    $methodName = htmlspecialchars($method["method_name"], ENT_QUOTES, "UTF-8");
    $selected = $selectedMethod === $methodId ? "selected" : "";
    $return .=
        "<option value=\"" .
        $methodId .
        "\" " .
        $selected .
        ">" .
        $methodName .
        "</option>";
}

$return .=
    "</select>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"form-group\">\r\n            <label class=\"form-group__service-name\" for=\"payment_note\">Payment Note / Memo</label>\r\n            <textarea class=\"form-control\" id=\"payment_note\" name=\"note\" rows=\"3\" placeholder=\"Enter any notes about this payment...\">" .
    $paymentNote .
    "</textarea>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"submit\" class=\"btn btn-primary\" aria-label=\"Update payment details\">Update Payment</button>\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\" aria-label=\"Close dialog\">Close</button>\r\n          </div>\r\n          </form>";

echo json_encode([
    "content" => $return,
    "title" =>
        "Update Payment Details (ID: " .
        htmlspecialchars($id, ENT_QUOTES, "UTF-8") .
        ")",
]);
