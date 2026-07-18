<?php
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
$stmt = $conn->prepare("SELECT * FROM currency WHERE id=:id AND nouse='2' LIMIT 1");
$stmt->execute(['id' => $id]);
$provider = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$provider) {
    echo json_encode(['content'=>'Currency not found.', 'title'=>'Error']);
    exit;
}
$isBase = (int)$provider['id'] === (int)$settings['site_currency'];
$esc = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$statusField = $isBase
    ? '<input type="hidden" name="status" value="1"><input type="text" class="form-control" value="Enabled (base currency)" disabled>'
    : '<select class="form-control" name="status"><option value="1"'.((int)$provider['status']===1?' selected':'').'>Enabled</option><option value="2"'.((int)$provider['status']===2?' selected':'').'>Disabled</option></select>';

$return = '<form class="form" action="'.site_url('admin/settings/currency/edit/'.$provider['id']).'" method="post" data-xhr="true">
  <input type="hidden" name="csrf_token" value="'.$esc($_SESSION['csrf_token']).'">
  <div class="modal-body">
    <div class="form-group"><label>ISO 4217 code</label><input type="text" class="form-control" value="'.$esc($provider['name']).'" disabled></div>
    <div class="form-group"><label>Currency name</label><input type="text" maxlength="255" class="form-control" name="display_name" value="'.$esc($provider['display_name'] ?: $provider['name']).'" required></div>
    <div class="form-group"><label>Currency symbol</label><input type="text" maxlength="16" class="form-control" name="symbol" value="'.$esc($provider['symbol']).'" required></div>
    <div class="form-group"><label>Exchange rate</label><input type="number" step="any" min="0.000000000001" class="form-control" name="currencyvalue" value="'.$esc($provider['value']).'"'.($isBase?' readonly':'').' required></div>
    <div class="form-group"><label>Currency status</label>'.$statusField.'</div>
    '.(!$isBase?'<p class="help-block">Saving an exchange rate switches this currency to manual updates.</p>':'').'
  </div>
  <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button><button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button></div>
</form>';
echo json_encode(['content'=>$return, 'title'=>'Edit currency ('.$esc($provider['name']).')'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
