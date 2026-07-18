<?php
$bank = $conn->prepare("SELECT * FROM bank_accounts ");
$bank->execute();
$bank = $bank->fetchAll(PDO::FETCH_ASSOC);

// Fetch bonus rules for method=7 (bank)
$bonusRules = $conn->prepare("SELECT bonus_method, bonus_from, bonus_amount, bonus_type FROM payments_bonus WHERE bonus_method = 7 ORDER BY bonus_from DESC");
$bonusRules->execute();
$bonusRules = $bonusRules->fetchAll(PDO::FETCH_ASSOC);

// Generate idempotency key to prevent duplicate submissions
$idempotencyKey = bin2hex(random_bytes(16));
if (!isset($_SESSION["payment_idempotency_keys"])) {
    $_SESSION["payment_idempotency_keys"] = [];
}
$_SESSION["payment_idempotency_keys"][$idempotencyKey] = time();

$return = '<form class="form" action="' . site_url("admin/payments/new-bank/") . '" method="post" data-xhr="true">' . "\n" .
    '  <input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') . '">' . "\n" .
    '  <input type="hidden" name="idempotency_key" value="' . $idempotencyKey . '">' . "\n" .
    '  <div class="modal-body">' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Username</label>' . "\n" .
    '      <input type="text" class="form-control" name="username" value="" required>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Amount</label>' . "\n" .
    '      <input type="text" class="form-control" name="amount" id="newBankAmount" value="" required>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>Payment bank</label>' . "\n" .
    '      <select class="form-control" name="bank">' . "\n";
foreach ($bank as $banka) {
    $return .= '        <option value="' . (int) $banka["id"] . '">' . htmlspecialchars($banka["bank_name"], ENT_QUOTES, "UTF-8") . '</option>' . "\n";
}
$return .= '      </select>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group" id="bankBonusCheckboxWrap" style="display:none;">' . "\n" .
    '      <label style="font-weight:600;">' . "\n" .
    '        <input type="checkbox" name="apply_bonus" value="1" id="applyBankBonusCheckbox"> ' . "\n" .
    '        <span id="bankBonusLabel">Apply bonus</span>' . "\n" .
    '      </label>' . "\n" .
    '      <small class="form-text text-muted" id="bankBonusHint"></small>' . "\n" .
    '    </div>' . "\n" .
    '    <div class="form-group">' . "\n" .
    '      <label>NOTE</label>' . "\n" .
    '      <input type="text" class="form-control" name="note" value="">' . "\n" .
    '    </div>' . "\n" .
    '  </div>' . "\n" .
    '  <div class="modal-footer">' . "\n" .
    '    <button type="submit" class="btn btn-primary">Add payment</button>' . "\n" .
    '    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>' . "\n" .
    '  </div>' . "\n" .
    '</form>' . "\n";
if (!empty($bonusRules)) {
    $return .= '<script>' . "\n" .
        '(function(){' . "\n" .
        '  var rules = ' . json_encode($bonusRules) . ';' . "\n" .
        '  function checkBonus() {' . "\n" .
        '    var amt = parseFloat(document.getElementById("newBankAmount").value) || 0;' . "\n" .
        '    var wrap = document.getElementById("bankBonusCheckboxWrap");' . "\n" .
        '    var label = document.getElementById("bankBonusLabel");' . "\n" .
        '    var hint = document.getElementById("bankBonusHint");' . "\n" .
        '    if (amt <= 0) { wrap.style.display = "none"; return; }' . "\n" .
        '    var best = null;' . "\n" .
        '    for (var i = 0; i < rules.length; i++) {' . "\n" .
        '      if (parseFloat(rules[i].bonus_from) <= amt) {' . "\n" .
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
        '  document.getElementById("newBankAmount").addEventListener("input", checkBonus);' . "\n" .
        '})();' . "\n" .
        '</script>';
}
echo json_encode(["content" => $return, "title" => "Add bank payment"]);
