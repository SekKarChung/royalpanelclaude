<div class="col-md-8">
  <?php if( $success ): ?>
    <div class="alert alert-success"><?php echo $successText; ?></div>
  <?php endif; ?>
  <?php if( $error ): ?>
    <div class="alert alert-danger"><?php echo $errorText; ?></div>
  <?php endif; ?>

  <div class="panel panel-default">
    <div class="panel-body">
      <h3>Fake Orders</h3>

      <div class="alert alert-info text-center">
        This feature will skip order IDs by a random amount between Min and Max every time a new order is placed.
      </div>

      <form method="post" action="<?= site_url('admin/settings/site_count') ?>">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION["csrf_token"] ?>">

        <div class="form-group">
          <label class="control-label">Status <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the fake order counter that skips order IDs to simulate higher order volume"></span></label>
          <select class="form-control" name="fake_order_service_enabled">
            <option value="1" <?= $settings["fake_order_service_enabled"] == 1 ? "selected" : ''; ?>>Disabled</option>
            <option value="2" <?= $settings["fake_order_service_enabled"] == 2 ? "selected" : ''; ?>>Enabled</option>
          </select>
        </div>

        <div class="form-group">
          <label class="control-label">Min <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Minimum random amount of order IDs to skip for each new order placed"></span></label>
          <input class="form-control" type="number" min="0" required name="min" value="<?= htmlspecialchars((string)($settings["min"] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="form-group">
          <label class="control-label">Max <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Maximum random amount of order IDs to skip for each new order placed"></span></label>
          <input class="form-control" type="number" min="0" required name="fake_order_max" value="<?= htmlspecialchars((string)($settings["fake_order_max"] ?? '0'), ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="form-group">
          <button class="btn btn-primary" type="submit">Submit</button>
        </div>
      </form>
    </div>
  </div>
</div>
