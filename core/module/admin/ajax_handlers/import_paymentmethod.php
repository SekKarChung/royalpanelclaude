<?php
// Render modal to import/show hidden payment methods into the view list

// Check if column exists without altering table
$columnExists = false;
try {
    $check = $conn->query("SELECT method_visible FROM payment_methods LIMIT 1");
    $columnExists = true;
} catch (Exception $e) {
    // Column doesn't exist - this should be handled by database migration, not runtime
    error_log("Payment methods: method_visible column missing - run migration script");
}

// Find methods that are currently hidden or not visible
$query = $columnExists ?
    "SELECT id, method_name, method_get, method_min, method_max, method_type FROM payment_methods WHERE COALESCE(method_visible,1) = 0 AND LOWER(method_get) <> 'perfectmoney' ORDER BY method_name" :
    "SELECT id, method_name, method_get, method_min, method_max, method_type FROM payment_methods WHERE 1=0";
$stmt = $conn->prepare($query);
$stmt->execute();
$hidden = $stmt->fetchAll(PDO::FETCH_ASSOC);

ob_start();
?>
<form class="form" action="<?= site_url('admin/ajax_data'); ?>" method="post" data-xhr="true" id="importPaymentMethodForm">
  <input type="hidden" name="action" value="import_paymentmethod_apply">
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">

  <div class="modal-body">
    <div class="form-group">
      <label class="form-group__service-name">Available payment methods to add</label>
      <?php if (empty($hidden)): ?>
        <div class="alert alert-info" role="alert">No hidden payment methods available to add.</div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-striped">
          <thead>
            <tr>
              <th style="width:40px"><input type="checkbox" id="pm-check-all"></th>
              <th>Method</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hidden as $m): ?>
              <tr>
                <td><input type="checkbox" class="pm-check" name="ids[]" value="<?= (int)$m['id']; ?>"></td>
                <td><?= htmlspecialchars($m['method_name']); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="modal-footer">
    <button type="submit" class="btn btn-primary"<?= empty($hidden)?' disabled':''; ?>>Add selected</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
  </div>
</form>

<script>
$(function(){
  $('#pm-check-all').on('change', function(){
    $('.pm-check').prop('checked', this.checked);
  });
});
</script>
<?php
$content = ob_get_clean();
echo json_encode(['content' => $content, 'title' => 'Add Payment Method']);
