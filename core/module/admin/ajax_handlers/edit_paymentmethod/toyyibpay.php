<?php
header('Content-Type: application/json; charset=utf-8');

$id = isset($_POST['id']) ? $_POST['id'] : '';
$stmt = $conn->prepare('SELECT * FROM payment_methods WHERE method_get = :id LIMIT 1');
$stmt->execute(['id' => $id]);
$method = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$method) {
    echo json_encode(['status' => 'error', 'error' => 'Payment method not found']);
    exit;
}

$extraRaw = isset($method['method_extras']) ? $method['method_extras'] : '{}';
$extra = json_decode($extraRaw, true);
$extra = is_array($extra) ? $extra : [];

$defaults = [
    'name' => '',
    'min' => '',
    'max' => '',
    'secret_key' => '',
    'category_code' => '',
    'merchant_website' => '',
    'fee' => '',
    'exchange_rate' => '',
    'sandbox_mode' => '0',
];

foreach ($defaults as $key => $default) {
    if (!isset($extra[$key])) {
        $extra[$key] = $default;
    }
}

$method_name_sanitized = htmlspecialchars($method['method_name'] ?? '', ENT_QUOTES, 'UTF-8');

ob_start();
?>
<form class="form" action="<?php echo site_url('admin/settings/payment-methods/edit/' . $id); ?>" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="modal-body">
        <div class="form-group">
            <label class="form-group__service-name">Method name</label>
            <input type="text" class="form-control" readonly value="<?php echo $method_name_sanitized; ?>">
        </div>
        <div class="service-mode__block">
            <div class="form-group">
                <label>Visibility</label>
                <select class="form-control" name="method_type">
                    <option value="2"<?php echo (isset($method['method_type']) && (int)$method['method_type'] == 2) ? ' selected' : ''; ?>>Active</option>
                    <option value="1"<?php echo (isset($method['method_type']) && (int)$method['method_type'] == 1) ? ' selected' : ''; ?>>Inactive</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Visible name</label>
            <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($extra['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Minimum Payment</label>
            <input type="text" class="form-control" name="min" value="<?php echo htmlspecialchars(isset($method['method_min']) ? (string)$method['method_min'] : '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Maximum Payment</label>
            <input type="text" class="form-control" name="max" value="<?php echo htmlspecialchars(isset($method['method_max']) ? (string)$method['method_max'] : '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <hr>
        <p class="card-description">
            <ul>
                <li>
                    API callback address: <code><?php echo site_url('toyyib'); ?></code>
                </li>
            </ul>
        </p>
        <hr>
        <div class="form-group">
            <label class="form-group__service-name">Secret Key</label>
            <input type="text" class="form-control" name="secret_key" value="<?php echo htmlspecialchars($extra['secret_key'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Category Code</label>
            <input type="text" class="form-control" name="category_code" value="<?php echo htmlspecialchars($extra['category_code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Merchant Website</label>
            <input type="text" class="form-control" name="merchant_website" value="<?php echo htmlspecialchars($extra['merchant_website'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Commission, %</label>
            <input type="text" class="form-control" name="fee" value="<?php echo htmlspecialchars(isset($extra['fee']) ? (string)$extra['fee'] : '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <input type="hidden" name="sandbox_mode" value="0">
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Update</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
    </div>
</form>
<?php
$content = ob_get_clean();
echo json_encode(['content' => $content, 'title' => 'Edit payment method (Method: ' . $method_name_sanitized . ')']);
