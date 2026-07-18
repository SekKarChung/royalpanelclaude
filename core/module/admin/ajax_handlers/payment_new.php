<?php
$methods = $conn->prepare("SELECT * FROM payment_methods WHERE id!='7' AND method_type='2' ");
$methods->execute();
$methods = $methods->fetchAll(PDO::FETCH_ASSOC);

// Fetch all bonus rules for client-side bonus calculation
$bonusRules = $conn->prepare("SELECT bonus_method, bonus_from, bonus_amount, bonus_type FROM payments_bonus ORDER BY bonus_method, bonus_from DESC");
$bonusRules->execute();
$bonusRules = $bonusRules->fetchAll(PDO::FETCH_ASSOC);

// Generate idempotency key to prevent duplicate submissions
$idempotencyKey = bin2hex(random_bytes(16));
if (!isset($_SESSION["payment_idempotency_keys"])) {
    $_SESSION["payment_idempotency_keys"] = [];
}
$_SESSION["payment_idempotency_keys"][$idempotencyKey] = time();

$return = '<form class="form" action="' . site_url("admin/payments/new-online") . '" method="post" data-xhr="true">' . "\n" .
    '  <input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') . '">' . "\n" .
    '  <input type="hidden" name="idempotency_key" value="' . $idempotencyKey . '">' . "\n" .
    '  <div class="modal-body">' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Username</label>' . "\n" .
    '      <input type="text" class="form-control" name="username" value="" required>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Amount</label>' . "\n" .
    '      <input type="text" class="form-control" name="amount" id="newPaymentAmount" value="" required>' . "\n" .
    '      <small class="form-text text-muted">Enter a positive value to add balance, or a negative value to deduct.</small>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Payment method</label>' . "\n" .
    '      <select class="form-control" name="method" id="newPaymentMethod">' . "\n" .
    '        <option value="0">Bonus</option>' . "\n" .
    '        <option value="-1">Free</option>' . "\n";
foreach ($methods as $method) {
    $mId = (int) $method["id"];
    $mName = htmlspecialchars($method["method_name"], ENT_QUOTES, "UTF-8");
    $return .= '        <option value="' . $mId . '">' . $mName . '</option>' . "\n";
}
$return .= '      </select>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group" id="bonusCheckboxWrap" style="display:none;">' . "\n" .
    '      <label style="font-weight:600;">' . "\n" .
    '        <input type="checkbox" name="apply_bonus" value="1" id="applyBonusCheckbox"> ' . "\n" .
    '        <span id="bonusLabel">Apply bonus</span>' . "\n" .
    '      </label>' . "\n" .
    '      <small class="form-text text-muted" id="bonusHint"></small>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Memo</label>' . "\n" .
    '      <input type="text" class="form-control" name="note" value="">' . "\n" .
    '    </div>' . "\n" .
    '  </div>' . "\n" .
    '  <div class="modal-footer">' . "\n" .
    '    <button type="submit" class="btn btn-primary">Add payment</button>' . "\n" .
    '    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>' . "\n" .
    '  </div>' . "\n" .
    '</form>' . "\n" .
    '<script>' . "\n" .
    '(function(){' . "\n" .
    '  var rules = ' . json_encode($bonusRules) . ';' . "\n" .
    '  function checkBonus() {' . "\n" .
    '    var amt = parseFloat(document.getElementById("newPaymentAmount").value) || 0;' . "\n" .
    '    var method = parseInt(document.getElementById("newPaymentMethod").value) || 0;' . "\n" .
    '    var wrap = document.getElementById("bonusCheckboxWrap");' . "\n" .
    '    var label = document.getElementById("bonusLabel");' . "\n" .
    '    var hint = document.getElementById("bonusHint");' . "\n" .
    '    if (amt <= 0 || method <= 0) { wrap.style.display = "none"; return; }' . "\n" .
    '    var best = null;' . "\n" .
    '    for (var i = 0; i < rules.length; i++) {' . "\n" .
    '      if (parseInt(rules[i].bonus_method) === method && parseFloat(rules[i].bonus_from) <= amt) {' . "\n" .
    '        if (!best || parseFloat(rules[i].bonus_from) > parseFloat(best.bonus_from)) { best = rules[i]; }' . "\n" .
    '      }' . "\n" .
    '    }' . "\n" .
    '    if (!best) { wrap.style.display = "none"; return; }' . "\n" .
    '    var bonusVal = 0;' . "\n" .
    '    if (parseInt(best.bonus_type) === 1) { bonusVal = parseFloat(best.bonus_amount); }' . "\n" .
    '    else { bonusVal = Math.round(amt * parseFloat(best.bonus_amount) / 100 * 100) / 100; }' . "\n" .
    '    if (bonusVal <= 0) { wrap.style.display = "none"; return; }' . "\n" .
    '    wrap.style.display = "block";' . "\n" .
    '    var typeLabel = parseInt(best.bonus_type) === 1 ? "fixed" : best.bonus_amount + "%";' . "\n" .
    '    label.textContent = "Apply bonus (+" + bonusVal.toFixed(2) + ")";' . "\n" .
    '    hint.textContent = "Bonus rule: " + typeLabel + " for amounts >= " + parseFloat(best.bonus_from).toFixed(2);' . "\n" .
    '  }' . "\n" .
    '  document.getElementById("newPaymentAmount").addEventListener("input", checkBonus);' . "\n" .
    '  document.getElementById("newPaymentMethod").addEventListener("change", checkBonus);' . "\n" .
    '})();' . "\n" .
    '</script>';
echo json_encode(["content" => $return, "title" => "Add payment"]);
