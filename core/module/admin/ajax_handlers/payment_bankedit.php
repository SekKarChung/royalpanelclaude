<?php
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["error" => true, "message" => "Invalid payment ID."]);
    exit();
}

$payment = $conn->prepare(
    "SELECT * FROM payments INNER JOIN clients ON clients.client_id=payments.client_id WHERE payments.payment_id=:id"
);
$payment->execute(["id" => $id]);
$payment = $payment->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    echo json_encode(["error" => true, "message" => "Payment not found."]);
    exit();
}

$bank = $conn->prepare("SELECT * FROM bank_accounts ");
$bank->execute();
$bank = $bank->fetchAll(PDO::FETCH_ASSOC);

$isLocked = ((int) $payment["payment_status"] === 3 || (int) $payment["payment_status"] === 4);

$bonusCheckboxHtml = "";
if (!$isLocked && (float) $payment["payment_amount"] > 0) {
    $bonusInfo = paymentResolveBonus($conn, 7, (float) $payment["payment_amount"]);
    if ($bonusInfo["amount"] > 0) {
        $bonusCheckboxHtml = '    <div class="form-group" id="bankBonusCheckboxWrap" style="background:#e6f4ea;padding:10px;border-radius:4px;display:none;">' . "\n" .
            '      <label style="font-weight:600;margin-bottom:0;">' . "\n" .
            '        <input type="checkbox" name="apply_bonus" value="1" id="applyBankBonusCheckbox" checked> ' . "\n" .
            '        Apply bonus (+' . number_format($bonusInfo["amount"], 2) . ')' . "\n" .
            '      </label>' . "\n" .
            '      <br><small class="text-muted">Uncheck to skip bonus for this payment.</small>' . "\n" .
            '    </div>' . "\n";
    }
}

$return = '<form class="form" action="' . site_url("admin/payments/edit-bank/" . $id) . '" method="post" data-xhr="true">' . "\n" .
    '  <input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') . '">' . "\n" .
    '  <div class="modal-body">' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Payment bank</label>' . "\n" .
    '      <select class="form-control" name="bank">' . "\n";
foreach ($bank as $banka) {
    $selected = ((int) $payment["payment_bank"] === (int) $banka["id"]) ? " selected" : "";
    $return .= '        <option value="' . (int) $banka["id"] . '"' . $selected . '>' . htmlspecialchars($banka["bank_name"], ENT_QUOTES, "UTF-8") . '</option>' . "\n";
}
$return .= '      </select>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Payment status</label>' . "\n";
if ($isLocked) {
    $statusLabels = [1 => "Pending", 2 => "Canceled", 3 => "Completed", 4 => "Expired"];
    $currentLabel = $statusLabels[(int) $payment["payment_status"]] ?? "Unknown";
    $return .= '      <input class="form-control" value="' . htmlspecialchars($currentLabel, ENT_QUOTES, "UTF-8") . '" readonly>' . "\n" .
        '      <input type="hidden" name="status" value="' . (int) $payment["payment_status"] . '">' . "\n" .
        '      <small class="form-text text-muted">Status is locked — ' . $currentLabel . ' payments cannot change status.</small>' . "\n";
} else {
    $return .= '      <select class="form-control" name="status">' . "\n" .
        '        <option value="1"' . ((int) $payment["payment_status"] === 1 ? " selected" : "") . '>Pending</option>' . "\n" .
        '        <option value="2"' . ((int) $payment["payment_status"] === 2 ? " selected" : "") . '>Cancel</option>' . "\n" .
        '        <option value="3"' . ((int) $payment["payment_status"] === 3 ? " selected" : "") . '>Approved</option>' . "\n" .
        '        <option value="4"' . ((int) $payment["payment_status"] === 4 ? " selected" : "") . '>Expired</option>' . "\n" .
        '      </select>' . "\n";
}
$return .= '    </div>' . "\n" .
    $bonusCheckboxHtml .
    '    <div class="form-group">' . "\n" .
    '      <label>NOTE</label>' . "\n" .
    '      <input type="text" class="form-control" name="note" value="' . htmlspecialchars($payment["payment_note"] ?? "", ENT_QUOTES, "UTF-8") . '">' . "\n" .
    '    </div>' . "\n" .
    '  </div>' . "\n" .
    '  <div class="modal-footer">' . "\n" .
    '    <button type="submit" class="btn btn-primary">Update Settings</button>' . "\n" .
    '    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>' . "\n" .
    '  </div>' . "\n" .
    '</form>';

if (!empty($bonusCheckboxHtml)) {
    $return .= '<script>' . "\n" .
        '(function(){' . "\n" .
        '  var statusSelect = document.querySelector(\'select[name="status"]\');' . "\n" .
        '  var bonusWrap = document.getElementById("bankBonusCheckboxWrap");' . "\n" .
        '  if (statusSelect && bonusWrap) {' . "\n" .
        '    function toggleBonus() {' . "\n" .
        '      if (statusSelect.value === "3") {' . "\n" .
        '        bonusWrap.style.display = "block";' . "\n" .
        '      } else {' . "\n" .
        '        bonusWrap.style.display = "none";' . "\n" .
        '      }' . "\n" .
        '    }' . "\n" .
        '    statusSelect.addEventListener("change", toggleBonus);' . "\n" .
        '    toggleBonus();' . "\n" .
        '  }' . "\n" .
        '})();' . "\n" .
        '</script>';
}

echo json_encode(["content" => $return, "title" => "Edit bank payment (ID: " . $id . ")"]);
