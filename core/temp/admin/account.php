<?php include 'header.php'; ?>

<div class="container">
  <div class="row">
    <div class="col-md-8 col-md-offset-2">
              <?php if( $success ): ?>
          <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <?php echo htmlspecialchars($successText, ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php endif; ?>
        <?php if( $error ): ?>
          <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <?php echo htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php endif; ?>
      <div class="panel panel-default">
          <div class="panel-body">
        <form method="post" action="/admin/account">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION["csrf_token"] ?>">

          <div class="form-group">
            <label for="charge" class="control-label">Current Password</label>
            <input type="password" class="form-control" value="" name="current_password">
          </div>

          <div class="form-group">
            <label for="charge" class="control-label">New Password</label>
            <input type="password" class="form-control" value="" name="password">
          </div>

          <div class="form-group">
            <label for="charge" class="control-label">New Password (Again)</label>
            <input type="password" class="form-control" value="" name="confirm_password">
          </div>
          <button type="submit" class="btn btn-primary">Change Password</button>
        </form>
      </div>
</div>

    </div>
  </div>
</div>


<?php include 'footer.php'; ?>
