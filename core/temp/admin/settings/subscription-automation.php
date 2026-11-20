<?php
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$ago = function (int $t): string {
    if ($t <= 0) {
        return 'never';
    }
    $d = time() - $t;
    if ($d < 90) { return $d . 's ago'; }
    if ($d < 5400) { return round($d / 60) . ' min ago'; }
    if ($d < 129600) { return round($d / 3600) . ' h ago'; }
    return round($d / 86400) . ' d ago';
};
$csrf = $h($_SESSION['csrf_token'] ?? '');
$platforms = sa_platforms();
$badge = ['ok' => 'success', 'warning' => 'warning', 'down' => 'danger', 'paused' => 'info', 'disabled' => 'default'];
$badgeText = ['ok' => 'Healthy', 'warning' => 'Failing', 'down' => 'Down', 'paused' => 'Paused', 'disabled' => 'Disabled'];
$anyDown = false;
?>
<div class="col-md-8">
  <?php if (!empty($saFlashData)): ?>
    <div class="alert alert-<?= $saFlashData['ok'] ? 'success' : 'danger' ?>"><?= $h($saFlashData['text']) ?></div>
  <?php endif; ?>

  <?php if ($saCronAge === null || $saCronAge > 1800): ?>
    <div class="alert alert-warning">
      <strong>Automation may not be running.</strong>
      <?= $saCronAge === null ? 'No cron log found.' : 'The subscription cron last wrote to its log ' . $h($ago(time() - $saCronAge)) . '.' ?>
      Start <code>start_cron_manager.bat</code> (or your scheduler) and check <code>logs/debug_cron_local_subs.log</code>.
    </div>
  <?php endif; ?>

  <!-- Health -->
  <div class="panel panel-default">
    <div class="panel-heading"><strong>Scraper health</strong></div>
    <div class="table-responsive">
      <table class="table table-bordered" style="margin:0;">
        <thead><tr><th>Platform</th><th>Status</th><th>Last OK</th><th>24h ok / fail</th><th>Last problem</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($platforms as $key => $def):
            $hl = array_replace(sa_blank_health(), $saState['health'][$key] ?? []);
            $st = sa_platform_status($hl, $saCfg, $key);
            $cls = $hl['last_error'] !== '' ? sa_classify_error($hl['last_error']) : null;
            if ($st === 'down') { $anyDown = true; }
        ?>
          <tr>
            <td><strong><?= $h($def['label']) ?></strong></td>
            <td><span class="label label-<?= $badge[$st] ?>"><?= $badgeText[$st] ?></span>
              <?php if ($st === 'paused'): ?><br><small>until <?= $h(date('H:i', (int) $hl['paused_until'])) ?></small><?php endif; ?>
            </td>
            <td><?= $h($ago((int) $hl['last_success'])) ?></td>
            <td><?= count($hl['successes_24h']) ?> / <?= count($hl['failures_24h']) ?></td>
            <td style="max-width:320px;">
              <?php if ($cls && $st !== 'ok'): ?>
                <strong><?= $h($cls['label']) ?></strong> <small class="text-muted"><?= $h($ago((int) $hl['last_failure'])) ?></small><br>
                <small><?= $h($cls['action']) ?></small>
              <?php else: ?><span class="text-muted">None</span><?php endif; ?>
            </td>
            <td style="white-space:nowrap;">
              <?php if (in_array($st, ['down', 'paused', 'warning'], true)): ?>
                <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                  <input type="hidden" name="sa_action" value="resume"><input type="hidden" name="platform" value="<?= $h($key) ?>">
                  <button class="btn btn-default btn-xs">Resume now</button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="panel-body">
      <form method="post" class="form-inline">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="sa_action" value="test">
        <strong>Run a live test:</strong>
        <select name="platform" class="form-control input-sm">
          <?php foreach ($platforms as $key => $def): ?><option value="<?= $h($key) ?>"><?= $h($def['label']) ?></option><?php endforeach; ?>
        </select>
        <input type="text" name="test_username" class="form-control input-sm" placeholder="username (no link)" maxlength="100" required>
        <button class="btn btn-primary btn-sm" onclick="this.innerHTML='Testing… up to 90s';">Run test</button>
      </form>
      <?php if (!empty($saTest)): ?>
        <p class="<?= $saTest['ok'] ? 'text-success' : 'text-danger' ?>" style="margin:10px 0 0;">
          <?= $h($platforms[$saTest['platform']]['label'] ?? '') ?> / <?= $h($saTest['username']) ?>:
          <?= $saTest['ok'] ? 'found ' . (int) $saTest['posts'] . ' posts in ' . $h($saTest['seconds']) . 's' : $h($saTest['error']) ?>
        </p>
      <?php endif; ?>
    </div>
  </div>

  <!-- Problem subscriptions -->
  <div class="panel panel-default">
    <div class="panel-heading"><strong>Subscriptions that failed to scrape</strong></div>
    <?php if (!$saProblemSubs): ?>
      <div class="panel-body text-muted">No failing subscriptions right now.</div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-bordered" style="margin:0;">
        <thead><tr><th>Order</th><th>Account</th><th>Platform</th><th>Fails</th><th>Reason and what to do</th><th></th></tr></thead>
        <tbody>
        <?php foreach (array_slice($saProblemSubs, 0, 100) as $sub): $c = sa_classify_error($sub['error']); ?>
          <tr>
            <td><a href="<?= $h(site_url('admin/subscriptions?subscription=' . $sub['order_id'])) ?>">#<?= (int) $sub['order_id'] ?></a></td>
            <td><?= $h($sub['username']) ?></td>
            <td><?= $h($platforms[$sub['platform']]['label'] ?? $sub['platform']) ?></td>
            <td><?= (int) $sub['fails'] ?></td>
            <td><strong><?= $h($c['label']) ?></strong><br><small><?= $h($c['action']) ?></small></td>
            <td><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
              <input type="hidden" name="sa_action" value="retry_sub"><input type="hidden" name="order_id" value="<?= (int) $sub['order_id'] ?>">
              <button class="btn btn-default btn-xs">Retry now</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- Sessions -->
  <div class="panel panel-default">
    <div class="panel-heading"><strong>Logged-in sessions</strong></div>
    <div class="panel-body">
      <p class="text-muted">Some platforms hide posts or show a CAPTCHA to logged-out visitors. Sign in once in a browser, save the session, and upload the file here.
        Create it on a trusted machine with <code>python core/lib/self_hosted_scraper.py &lt;platform&gt; session.json</code>.
        Use a dedicated account, never a personal one. Session files are stored privately and never shown.</p>
    </div>
    <table class="table table-bordered" style="margin:0;">
      <thead><tr><th>Platform</th><th>Session</th><th>Upload / replace</th><th></th></tr></thead>
      <tbody>
      <?php foreach (sa_session_platforms() as $key): $si = $saSessions[$key]; ?>
        <tr>
          <td><strong><?= $h($platforms[$key]['label']) ?></strong></td>
          <td>
            <?php if (!$si['exists']): ?><span class="label label-default">None</span>
            <?php elseif ($si['expired']): ?><span class="label label-danger">Expired</span>
            <?php else: ?><span class="label label-success">Saved</span><?php endif; ?>
            <?php if ($si['exists']): ?>
              <br><small><?= (int) $si['cookies'] ?> cookies, saved <?= $h($ago((int) $si['saved_at'])) ?><?= $si['source'] === 'env' ? ' (from .env path)' : '' ?>
              <?php if ($si['expires_at']): ?><br>first cookie expires <?= $h(date('Y-m-d', (int) $si['expires_at'])) ?><?php endif; ?></small>
            <?php endif; ?>
          </td>
          <td>
            <form method="post" enctype="multipart/form-data" class="form-inline">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="sa_action" value="upload_session">
              <input type="hidden" name="platform" value="<?= $h($key) ?>">
              <input type="file" name="session_file" accept=".json,application/json" style="display:inline-block;max-width:200px;" required>
              <button class="btn btn-primary btn-xs">Upload</button>
            </form>
          </td>
          <td>
            <?php if ($si['exists'] && $si['source'] === 'uploaded'): ?>
              <form method="post" onsubmit="return confirm('Remove this session?');"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="sa_action" value="delete_session"><input type="hidden" name="platform" value="<?= $h($key) ?>">
                <button class="btn btn-danger btn-xs">Remove</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Settings -->
  <div class="panel panel-default">
    <div class="panel-heading"><strong>Automation settings</strong></div>
    <div class="panel-body">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="sa_action" value="save">

        <div class="form-group">
          <label>Scraper mode</label>
          <select name="mode" class="form-control">
            <option value="self_hosted" <?= $saCfg['mode'] === 'self_hosted' ? 'selected' : '' ?>>Self-hosted (Playwright, recommended)</option>
            <option value="adspower" <?= $saCfg['mode'] === 'adspower' ? 'selected' : '' ?>>AdsPower (needs the Local API reachable from this server)</option>
          </select>
        </div>

        <div class="form-group">
          <label>Proxy (optional)</label>
          <input type="text" name="proxy" class="form-control" value="<?= $h($saCfg['proxy']) ?>" placeholder="http://user:pass@host:port">
          <small class="text-muted">Used by the self-hosted scraper. Residential proxies reduce blocks at higher volume.</small>
        </div>

        <div class="form-group">
          <label>Platforms to scrape</label><br>
          <?php foreach ($platforms as $key => $def): ?>
            <label class="checkbox-inline"><input type="checkbox" name="platform_<?= $h($key) ?>" value="1" <?= !empty($saCfg['platforms_enabled'][$key]) ? 'checked' : '' ?>> <?= $h($def['label']) ?></label>
          <?php endforeach; ?>
          <br><small class="text-muted">Unticked platforms are skipped; their subscriptions wait until you enable them.</small>
        </div>

        <hr>
        <div class="checkbox"><label><input type="checkbox" name="alerts_enabled" value="1" <?= $saCfg['alerts_enabled'] ? 'checked' : '' ?>> Email me when a platform keeps failing</label></div>
        <div class="row">
          <div class="col-sm-4 form-group"><label>Alert email</label>
            <input type="email" name="alert_email" class="form-control" value="<?= $h($saCfg['alert_email']) ?>" placeholder="uses the admin email"></div>
          <div class="col-sm-4 form-group"><label>Alert after N failures in a row</label>
            <input type="number" name="failure_threshold" class="form-control" min="1" max="50" value="<?= (int) $saCfg['failure_threshold'] ?>"></div>
          <div class="col-sm-4 form-group"><label>Minutes between repeat alerts</label>
            <input type="number" name="alert_cooldown_min" class="form-control" min="5" max="1440" value="<?= (int) $saCfg['alert_cooldown_min'] ?>"></div>
        </div>

        <div class="checkbox"><label><input type="checkbox" name="auto_pause_enabled" value="1" <?= $saCfg['auto_pause_enabled'] ? 'checked' : '' ?>> Pause a platform automatically when it is blocked (CAPTCHA, login wall, rate limit)</label></div>
        <div class="form-group" style="max-width:260px;"><label>Pause length (minutes)</label>
          <input type="number" name="auto_pause_min" class="form-control" min="5" max="720" value="<?= (int) $saCfg['auto_pause_min'] ?>">
          <small class="text-muted">Stops the cron from hammering a blocked site, which can get the IP or account banned.</small></div>

        <button class="btn btn-primary">Save settings</button>
      </form>
    </div>
  </div>

  <!-- Alerts -->
  <div class="panel panel-default">
    <div class="panel-heading"><strong>Recent alerts</strong></div>
    <?php if (empty($saState['alerts'])): ?>
      <div class="panel-body text-muted">No alerts.</div>
    <?php else: ?>
      <ul class="list-group">
        <?php foreach ($saState['alerts'] as $al): ?>
          <li class="list-group-item"><small class="text-muted"><?= $h(date('Y-m-d H:i', (int) $al['at'])) ?></small> &nbsp; <?= $h($al['message']) ?></li>
        <?php endforeach; ?>
      </ul>
      <div class="panel-body"><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="sa_action" value="clear_alerts"><button class="btn btn-default btn-xs">Clear alerts</button></form></div>
    <?php endif; ?>
  </div>
</div>
