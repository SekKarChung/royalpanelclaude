<?php include 'header.php'; ?>
<div class="container container-md">
  <div class="row">
    <div class="col-md-12">
      <?php if( !empty($success) ): ?>
        <div class="alert alert-success"><?= htmlspecialchars((string) $successText, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if( !empty($error) ): ?>
        <div class="alert alert-danger"><?= htmlspecialchars((string) $errorText, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="panel panel-default">
        <div class="panel-body">
          <h4>Provider sync status</h4>
          <p class="help-block">
            Provider catalogue sync runs only from the cron jobs
            (<code>core/module/client/cron/providers.php</code> and <code>core/module/client/cron/sync.php</code>).
            This page never calls a provider directly. Use the button below to request an extra pass;
            the next cron run consumes the request flag.
          </p>
          <table class="table">
            <tr>
              <th style="width:40%">Last provider catalogue check</th>
              <td><?= htmlspecialchars($lastProviderRun !== "" ? $lastProviderRun : "never", ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
              <th>Last price/limit check</th>
              <td><?= htmlspecialchars($lastPriceRun !== "" ? $lastPriceRun : "never", ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <tr>
              <th>Manual sync request</th>
              <td><?= ((int) $syncRequested === 1) ? "queued" : "none" ?></td>
            </tr>
          </table>
          <form method="post" action="<?= site_url('admin/cron-sync') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="queue_sync" value="1">
            <button type="submit" class="btn btn-primary">Queue provider sync now</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<?php include 'footer.php'; ?>
