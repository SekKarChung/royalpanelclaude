<?php
$id = (string) ($_POST['id'] ?? '');
$stmt = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id');
$stmt->execute(['id' => $id]);
$method = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$method) {
    http_response_code(404);
    echo json_encode(['error' => 'Payment method not found']);
    return;
}
$extra = json_decode((string) ($method['method_extras'] ?? ''), true);
$extra = is_array($extra) ? $extra : [];
$esc = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$selected = static fn($actual, $expected) => (string) $actual === (string) $expected ? ' selected' : '';
$return = '<form class="form" action="' . $esc(site_url('admin/settings/payment-methods/edit/' . $id)) . '" method="post" data-xhr="true">';
$return .= '<input type="hidden" name="csrf_token" value="' . $esc($_SESSION['csrf_token'] ?? '') . '"><div class="modal-body">';
$return .= '<p class="alert alert-warning">Fiuu is unavailable to customers until its notification route and sandbox verification are complete.</p>';
$return .= '<div class="form-group"><label>Visibility</label><select class="form-control" name="method_type"><option value="2"' . $selected($method['method_type'], 2) . '>Active</option><option value="1"' . $selected($method['method_type'], 1) . '>Passive</option></select></div>';
foreach ([
    'name' => ['Visible name', $extra['name'] ?? 'Fiuu', 'text'],
    'min' => ['Minimum payment', $method['method_min'] ?? '1', 'text'],
    'max' => ['Maximum payment', $method['method_max'] ?? '1000', 'text'],
    'merchant_id' => ['Fiuu merchant ID', $extra['merchant_id'] ?? '', 'text'],
    'verify_key' => ['Fiuu verification key', $extra['verify_key'] ?? '', 'password'],
    'secret_key' => ['Fiuu notification secret key', $extra['secret_key'] ?? '', 'password'],
    'fee' => ['Commission, %', $extra['fee'] ?? '0', 'text'],
    'exchange_rate' => ['MYR exchange rate (0 uses currency catalogue)', $extra['exchange_rate'] ?? '0', 'text'],
] as $field => [$label, $value, $type]) {
    $return .= '<div class="form-group"><label>' . $esc($label) . '</label><input class="form-control" type="' . $esc($type) . '" name="' . $esc($field) . '" value="' . $esc($value) . '"></div>';
}
$return .= '<div class="form-group"><label>Environment</label><select class="form-control" name="sandbox_mode"><option value="0"' . $selected($extra['sandbox_mode'] ?? '0', '0') . '>Production</option><option value="1"' . $selected($extra['sandbox_mode'] ?? '0', '1') . '>Sandbox</option></select></div>';
$return .= '<p>Register the notification URL in the Fiuu merchant dashboard after the integration is approved.</p>';
$return .= '</div><div class="modal-footer"><button type="submit" class="btn btn-primary">Update Settings</button><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></form>';
echo json_encode(['content' => $return, 'title' => 'Edit payment method (Method: Fiuu)']);
