<?php
$baseCode = (string) abcus('id', $settings['site_currency'], 'name');
$options = '<option value="">Custom currency</option>';
$stmt = $conn->query("SELECT name, display_name, symbol, value FROM currency WHERE nouse='1' ORDER BY name ASC");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $code = htmlspecialchars((string)$row['name'], ENT_QUOTES, 'UTF-8');
    $label = htmlspecialchars((string)($row['display_name'] ?: $row['name']), ENT_QUOTES, 'UTF-8');
    $symbol = htmlspecialchars((string)$row['symbol'], ENT_QUOTES, 'UTF-8');
    $value = htmlspecialchars((string)$row['value'], ENT_QUOTES, 'UTF-8');
    $options .= '<option value="'.$code.'" data-name="'.$label.'" data-symbol="'.$symbol.'" data-value="'.$value.'">'.$code.' — '.$label.'</option>';
}

$return = '<form class="form" action="'.site_url('admin/settings/currency/add').'" method="post" data-xhr="true">
  <input type="hidden" name="csrf_token" value="'.htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8').'">
  <div class="modal-body">
    <div class="form-group"><label>Restore hidden currency</label><select class="form-control" id="currency_quick_select">'.$options.'</select></div>
    <div class="form-group"><label>ISO 4217 code</label><input type="text" maxlength="3" pattern="[A-Za-z]{3}" class="form-control" name="name" id="currency_name" required></div>
    <div class="form-group"><label>Currency name</label><input type="text" maxlength="255" class="form-control" name="display_name" id="currency_display_name" required></div>
    <div class="form-group"><label>Currency symbol</label><input type="text" maxlength="16" class="form-control" name="symbol" id="currency_symbol" required></div>
    <div class="form-group"><label>1 '.htmlspecialchars($baseCode, ENT_QUOTES, 'UTF-8').' equals</label><input type="number" step="any" min="0.000000000001" class="form-control" name="value" id="currency_value" required></div>
    <p class="help-block">Saving a custom rate keeps automatic updates off until you enable them from the currency table.</p>
  </div>
  <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Currency</button><button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button></div>
  <script>$("#currency_quick_select").on("change",function(){var o=$(this).find(":selected");if(!o.val())return;$("#currency_name").val(o.val());$("#currency_display_name").val(o.data("name"));$("#currency_symbol").val(o.data("symbol"));$("#currency_value").val(o.data("value"));});</script>
</form>';
echo json_encode(['content'=>$return, 'title'=>'Add currency'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
