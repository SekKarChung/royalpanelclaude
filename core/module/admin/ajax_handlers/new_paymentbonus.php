<?php
// new_paymentbonus.php — modal form builder (GET request: render form only)
// Validation of submitted data happens in settings.php route handler.

// Get enabled payment methods (method_type=2 means active/enabled)
$methodList = $conn->prepare("SELECT id, method_name FROM payment_methods WHERE method_type = '2' ORDER BY method_name ASC");
$methodList->execute();
$methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);

// Get default currency symbol
$currency = $conn->prepare("SELECT symbol FROM currency WHERE `default` = '1' LIMIT 1");
$currency->execute();
$currency = $currency->fetch(PDO::FETCH_ASSOC);
$symbol = htmlspecialchars($currency['symbol'] ?? '$', ENT_QUOTES, 'UTF-8');

// CSRF token for the form
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');

// Build method options
$methodOptions = '';
foreach ($methodList as $method) {
    $methodOptions .= '<option value="' . (int)$method['id'] . '">'
        . htmlspecialchars($method['method_name'], ENT_QUOTES, 'UTF-8')
        . '</option>';
}

if (empty($methodOptions)) {
    $methodOptions = '<option value="" disabled>No active payment methods found</option>';
}

$return = '
<form class="form" action="' . site_url("admin/settings/payment-bonuses/new") . '" method="post" data-xhr="true">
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
        <option value="2">Percentage (%)</option>
        <option value="1">Fixed Amount</option>
      </select>
    </div>

    <div class="form-group">
      <label>Bonus Amount</label>
      <input type="number" step="0.01" min="0" name="amount" class="form-control" placeholder="e.g. 10 for 10%" required>
      <small class="text-muted">Enter percentage (0–100) for Percentage type, or fixed value for Fixed type.</small>
    </div>

    <div class="form-group">
      <label>Minimum Payment (' . $symbol . ')</label>
      <input type="number" step="0.01" min="0" name="from" class="form-control" placeholder="e.g. 50" required>
    </div>

  </div>
  <div class="modal-footer">
    <button type="submit" class="btn btn-primary">Add Bonus</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
  </div>
</form>';

echo json_encode(["content" => $return, "title" => "New Payment Bonus"]);
