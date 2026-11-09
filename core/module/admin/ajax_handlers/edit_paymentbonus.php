<?php
// edit_paymentbonus.php — modal form builder for editing an existing bonus

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(["t" => "error", "m" => "Invalid bonus ID.", "s" => "error"]);
    exit();
}

$bonus = $conn->prepare("SELECT * FROM payments_bonus WHERE bonus_id = :id LIMIT 1");
$bonus->execute(["id" => $id]);
$bonus = $bonus->fetch(PDO::FETCH_ASSOC);

if (!$bonus) {
    echo json_encode(["t" => "error", "m" => "Bonus record not found.", "s" => "error"]);
    exit();
}

// Get enabled payment methods
$methodList = $conn->prepare("SELECT id, method_name FROM payment_methods WHERE method_type = '2' ORDER BY method_name ASC");
$methodList->execute();
$methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);

// Get default currency symbol
$currency = $conn->prepare("SELECT symbol FROM currency WHERE `default` = '1' LIMIT 1");
$currency->execute();
$currency = $currency->fetch(PDO::FETCH_ASSOC);
$symbol = htmlspecialchars($currency['symbol'] ?? '$', ENT_QUOTES, 'UTF-8');

// CSRF token
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');

// Build method options with correct pre-selection
$methodOptions = '';
foreach ($methodList as $method) {
    $selected = ((int)$bonus['bonus_method'] === (int)$method['id']) ? ' selected' : '';
    $methodOptions .= '<option value="' . (int)$method['id'] . '"' . $selected . '>'
        . htmlspecialchars($method['method_name'], ENT_QUOTES, 'UTF-8')
        . '</option>';
}

// Build bonus_type options
$isFixed = ((int)$bonus['bonus_type'] === 1);
$selPerc  = $isFixed ? '' : ' selected';
$selFixed = $isFixed ? ' selected' : '';

// S-ADM-06: delete is a POST + CSRF action; the token is submitted in the request
// body by the shared .deactivate-integration-btn handler (never in a URL).
$deleteUrl = site_url("admin/settings/payment-bonuses/delete/" . $id);

$return = '
<form class="form" action="' . site_url("admin/settings/payment-bonuses/edit/" . $id) . '" method="post" data-xhr="true">
  <input type="hidden" name="csrf_token" value="' . $csrf . '">
  <div class="modal-body">

    <div class="form-group">
      <label>Payment Method</label>
      <select class="form-control" name="method_type" required>
        ' . $methodOptions . '
      </select>
    </div>

    <div class="form-group">
      <label>Bonus Type</label>
      <select class="form-control" name="bonus_type">
        <option value="2"' . $selPerc . '>Percentage (%)</option>
        <option value="1"' . $selFixed . '>Fixed Amount</option>
      </select>
    </div>

    <div class="form-group">
      <label>Bonus Amount</label>
      <input type="number" step="0.01" min="0" name="amount" class="form-control"
        value="' . htmlspecialchars($bonus['bonus_amount'], ENT_QUOTES, 'UTF-8') . '" required>
    </div>

    <div class="form-group">
      <label>Minimum Payment (' . $symbol . ')</label>
      <input type="number" step="0.01" min="0" name="from" class="form-control"
        value="' . htmlspecialchars($bonus['bonus_from'], ENT_QUOTES, 'UTF-8') . '" required>
    </div>

  </div>
  <div class="modal-footer">
    <button type="submit" class="btn btn-primary">Update Bonus</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
    <a class="btn btn-link pull-right text-danger deactivate-integration-btn" style="cursor:pointer;"
       data-post-url="' . htmlspecialchars($deleteUrl, ENT_QUOTES, 'UTF-8') . '"
       data-confirm-text="Are you sure you want to delete this bonus?">
      Remove Bonus
    </a>
  </div>
</form>';

echo json_encode(["content" => $return, "title" => "Edit Payment Bonus"]);
