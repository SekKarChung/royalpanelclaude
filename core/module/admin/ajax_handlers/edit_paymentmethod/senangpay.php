<?php
$id = $_POST['id'];
$method = $conn->prepare('SELECT * FROM payment_methods WHERE method_get=:id ');
$method->execute(['id' => $id]);
$method = $method->fetch(PDO::FETCH_ASSOC);
$extraRaw = isset($method['method_extras']) ? $method['method_extras'] : '{}';
$extra = json_decode($extraRaw, true);
if (!is_array($extra)) { $extra = []; }

$method_name_sanitized = htmlspecialchars($method['method_name'], ENT_QUOTES, 'UTF-8');

ob_start();
?>
<form class="form" action="<?php echo site_url('admin/settings/payment-methods/edit/' . $id); ?>" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="modal-body">
        <div class="form-group">
            <label class="form-group__service-name">Method name</label>
            <input type="text" class="form-control" readonly value="<?php echo $method_name_sanitized; ?>">
        </div>
        <div class="service-mode__block">
            <div class="form-group">
                <label>Visibility</label>
                <select class="form-control" name="method_type">
                    <option value="2"<?php echo $method['method_type'] == 2 ? ' selected' : ''; ?>>Active</option>
                    <option value="1"<?php echo $method['method_type'] == 1 ? ' selected' : ''; ?>>Inactive</option>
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
                    API callback address: <code><?php echo site_url('payment/senangpay'); ?></code>
                </li>
            </ul>
        </p>
        <hr>
        <div class="form-group">
            <label class="form-group__service-name">Merchant ID</label>
            <input type="text" class="form-control" name="merchant_id" value="<?php echo htmlspecialchars($extra['merchant_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Secret Key</label>
            <input type="text" class="form-control" name="secret_key" value="<?php echo htmlspecialchars($extra['secret_key'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group">
            <label class="form-group__service-name">Commission, %</label>
            <input type="text" class="form-control" name="fee" value="<?php echo htmlspecialchars(isset($extra['fee']) ? (string)$extra['fee'] : '', ENT_QUOTES, 'UTF-8'); ?>">
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Update</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
    </div>
</form>
<?php
$content = ob_get_clean();
echo json_encode(['content' => $content, 'title' => 'Edit payment method (Method: ' . $method_name_sanitized . ')']);
?>


