<?php
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["error" => true, "message" => "Invalid payment ID."]);
    exit();
}

$payment = $conn->prepare(
    "SELECT payments.*, clients.username, payment_methods.method_name
     FROM payments
     INNER JOIN clients ON clients.client_id = payments.client_id
     LEFT JOIN payment_methods ON payment_methods.id = payments.payment_method
     WHERE payments.payment_id = :id"
);
$payment->execute(["id" => $id]);
$payment = $payment->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    echo json_encode(["error" => true, "message" => "Payment not found."]);
    exit();
}

if ((int) $payment["payment_status"] === 3) {
    echo json_encode(["error" => true, "message" => "Payment is already completed."]);
    exit();
}

if ((int) $payment["payment_status"] === 4) {
    echo json_encode(["error" => true, "message" => "Payment is expired and cannot be completed."]);
    exit();
}

$username = htmlspecialchars($payment["username"], ENT_QUOTES, "UTF-8");
$amountFloat = (float) $payment["payment_amount"];
$amount = number_format($amountFloat, 2, ".", ",");
$methodName = htmlspecialchars($payment["method_name"] ?? "Unknown", ENT_QUOTES, "UTF-8");
$pid = (int) $payment["payment_id"];

// Resolve bonus for this payment method + amount
$bonusCheckboxHtml = "";
if ($amountFloat > 0 && (int) $payment["payment_method"] > 0) {
    $bonusStmt = $conn->prepare(
        "SELECT bonus_amount, bonus_type FROM payments_bonus
         WHERE bonus_method = :method AND bonus_from <= :amount
         ORDER BY bonus_from DESC LIMIT 1"
    );
    $bonusStmt->execute(["method" => (int) $payment["payment_method"], "amount" => $amountFloat]);
    $bonusRow = $bonusStmt->fetch(PDO::FETCH_ASSOC);
    if ($bonusRow) {
        $bonusAmount = (int) $bonusRow["bonus_type"] === 1
            ? (float) $bonusRow["bonus_amount"]
            : round($amountFloat * (float) $bonusRow["bonus_amount"] / 100, 2);
        $bonusAmount = max(0.0, $bonusAmount);
        if ($bonusAmount > 0) {
            $bonusCheckboxHtml = '<div class="form-group" style="background:#e6f4ea;padding:10px;border-radius:4px;">' .
                '<label style="font-weight:600;margin-bottom:0;">' .
                '<input type="checkbox" name="apply_bonus" value="1" checked> ' .
                'Apply bonus (+' . number_format($bonusAmount, 2) . ')' .
                '</label>' .
                '<br><small class="text-muted">Uncheck to skip bonus for this payment.</small>' .
                '</div>' . "\n";
        }
    }
}

$return = '<form class="form" action="' . site_url("admin/payments/complete-payment/" . $pid) . '" method="post" data-xhr="true">' . "\n" .
    '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') . '">' . "\n" .
    '<div class="modal-body">' . "\n" .
    '<div class="alert alert-warning" style="font-size:13px;">' .
    '<strong>Warning:</strong> This will mark the payment as <strong>Completed</strong> and credit the client balance.<br>' .
    'Use this only when the payment provider API failed to update but the client has actually paid.' .
    '</div>' . "\n" .
    '<div class="form-group"><label>Payment ID</label><input class="form-control" value="' . $pid . '" readonly></div>' . "\n" .
    '<div class="form-group"><label>Username</label><input class="form-control" value="' . $username . '" readonly></div>' . "\n" .
    '<div class="form-group"><label>Amount</label><input class="form-control" value="' . $amount . '" readonly></div>' . "\n" .
    '<div class="form-group"><label>Method</label><input class="form-control" value="' . $methodName . '" readonly></div>' . "\n" .
    $bonusCheckboxHtml .
    '<div class="form-group"><label>Admin Note (optional)</label><input type="text" class="form-control" name="admin_note" value="" placeholder="Reason for manual completion..."></div>' . "\n" .
    '</div>' . "\n" .
    '<div class="modal-footer">' .
    '<button type="submit" class="btn btn-success">Complete Payment</button>' .
    '<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>' .
    '</div>' . "\n" .
    '</form>';

echo json_encode([
    "content" => $return,
    "title" => "Complete Payment (ID: " . $pid . ")",
]);
