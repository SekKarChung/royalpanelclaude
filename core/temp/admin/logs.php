<?php
$deferAdminDocumentClose = true;
include 'header.php';

$e = 'at_e';
$f = $logFilters;
$isAdminView = $f['view'] === 'admin';
$base = site_url('admin/logs');
$returnQuery = log_query($f);
$hasFilters = $f['q'] !== '' || $f['cat'] !== '' || $f['client'] > 0 || $f['action'] !== '' || $f['from'] || $f['to'];
$errorText = $logFlash && $logFlash['type'] !== 'success' ? $logFlash['message'] : '';
$firstRow = $count ? ($f['page'] - 1) * $f['per'] + 1 : 0;
$lastRow = min($count, $f['page'] * $f['per']);
?>
<link rel="stylesheet" href="/assets/css/admin/admin-tools.css?v=20261122">
<div class="container-fluid at-page" id="logsPage">

  <header class="at-hero is-slate">
    <div class="at-hero-text">
      <span class="at-eyebrow"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Monitoring</span>
      <h1>Activity logs</h1>
      <p><?php echo $isAdminView ? 'Changes made by admins and staff, such as refunds, price updates and coupon edits. This audit trail is read-only.' : 'Sign-ins, orders, balance changes and account events from your clients.'; ?></p>
    </div>
    <div class="at-hero-actions">
      <a class="at-btn at-btn-ghost" href="<?php echo $e($base . '/export' . log_query($f, ['page' => null])); ?>"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Export CSV</a>
      <?php if (!$isAdminView): ?>
        <button type="button" class="at-btn at-btn-primary" data-at-open="#purgeDialog"><i class="fa-solid fa-broom" aria-hidden="true"></i> Clean up old logs</button>
      <?php endif; ?>
    </div>
  </header>

  <nav class="at-tabs" aria-label="Log types" style="margin-bottom:18px;display:inline-flex">
    <a class="at-tab<?php echo !$isAdminView ? ' is-active' : ''; ?>" href="<?php echo $base; ?>"<?php echo !$isAdminView ? ' aria-current="page"' : ''; ?>><i class="fa-solid fa-users" aria-hidden="true"></i> Client activity</a>
    <a class="at-tab<?php echo $isAdminView ? ' is-active' : ''; ?>" href="<?php echo $base; ?>?view=admin"<?php echo $isAdminView ? ' aria-current="page"' : ''; ?>><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Admin activity <span><?php echo number_format($logStats['admin']); ?></span></a>
    <a class="at-tab" href="<?php echo site_url('admin/provider_logs'); ?>"><i class="fa-solid fa-plug" aria-hidden="true"></i> Provider logs</a>
    <a class="at-tab" href="<?php echo site_url('admin/guard_logs'); ?>"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Protection logs<?php if ($guardCount): ?> <span><?php echo number_format($guardCount); ?></span><?php endif; ?></a>
  </nav>

  <?php if ($logFlash): ?>
    <div class="at-alert at-alert-<?php echo $e($logFlash['type']); ?>" role="<?php echo $logFlash['type'] === 'success' ? 'status' : 'alert'; ?>">
      <i class="fa-solid <?php echo $logFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation'; ?>" aria-hidden="true"></i>
      <span><?php echo $e($logFlash['message']); ?></span>
      <button type="button" class="at-alert-close" data-at-dismiss aria-label="Dismiss">&times;</button>
    </div>
  <?php endif; ?>

  <?php if (!$isAdminView): ?>
    <section class="at-stats" aria-label="Activity overview">
      <div class="at-stat"><div class="at-stat-icon tone-slate"><i class="fa-solid fa-database" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($logStats['total']); ?></div><div class="at-stat-label">Log entries stored</div></div></div>
      <div class="at-stat"><div class="at-stat-icon tone-violet"><i class="fa-solid fa-bolt" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($logStats['today']); ?></div><div class="at-stat-label">Events today</div></div></div>
      <div class="at-stat"><div class="at-stat-icon tone-blue"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($logStats['logins']); ?></div><div class="at-stat-label">Sign-ins today</div></div></div>
      <div class="at-stat"><div class="at-stat-icon tone-teal"><i class="fa-solid fa-network-wired" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($logStats['ips']); ?></div><div class="at-stat-label">Unique IPs (24 h)</div></div></div>
    </section>
  <?php endif; ?>

  <section class="at-card">
    <form class="at-toolbar" method="get" action="<?php echo $base; ?>" role="search">
      <?php if ($isAdminView): ?><input type="hidden" name="view" value="admin"><?php endif; ?>
      <?php if ($f['client'] > 0): ?><input type="hidden" name="client" value="<?php echo (int) $f['client']; ?>"><?php endif; ?>
      <?php if ($f['cat'] !== ''): ?><input type="hidden" name="cat" value="<?php echo $e($f['cat']); ?>"><?php endif; ?>
      <div class="at-filter-form">
        <label class="at-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Search logs</span>
          <input type="search" class="at-input" name="q" value="<?php echo $e($f['q']); ?>" placeholder="<?php echo $isAdminView ? 'Action, detail, admin or IP…' : 'Search logs…'; ?>">
        </label>
        <?php if (!$isAdminView): ?>
          <select class="at-select" name="field" aria-label="Search in">
            <?php foreach (['all' => 'Everywhere', 'username' => 'Username', 'action' => 'Event', 'ip' => 'IP address'] as $value => $label): ?>
              <option value="<?php echo $value; ?>"<?php echo $f['field'] === $value ? ' selected' : ''; ?>><?php echo $label; ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <select class="at-select" name="action" aria-label="Action type">
            <option value="">All actions</option>
            <?php foreach ($adminActions as $a): ?>
              <option value="<?php echo $e($a['action']); ?>"<?php echo $f['action'] === $a['action'] ? ' selected' : ''; ?>><?php echo $e(log_humanize_action((string) $a['action'])); ?> (<?php echo (int) $a['n']; ?>)</option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <input type="date" class="at-input" name="from" value="<?php echo $e($f['from'] ?? ''); ?>" aria-label="From date" max="<?php echo date('Y-m-d'); ?>">
        <input type="date" class="at-input" name="to" value="<?php echo $e($f['to'] ?? ''); ?>" aria-label="To date" max="<?php echo date('Y-m-d'); ?>">
      </div>
      <div class="at-toolbar-right">
        <select class="at-select" name="per" aria-label="Rows per page" data-autosubmit>
          <?php foreach (LOG_PER_PAGE_OPTIONS as $n): ?>
            <option value="<?php echo $n; ?>"<?php echo $f['per'] === $n ? ' selected' : ''; ?>><?php echo $n; ?> / page</option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="at-btn at-btn-primary at-btn-sm"><i class="fa-solid fa-filter" aria-hidden="true"></i> Apply</button>
        <?php if ($hasFilters): ?><a class="at-btn at-btn-ghost at-btn-sm" href="<?php echo $base . ($isAdminView ? '?view=admin' : ''); ?>">Reset</a><?php endif; ?>
      </div>
    </form>

    <?php if (!$isAdminView): ?>
      <div class="at-toolbar" style="padding-top:10px;padding-bottom:10px">
        <div class="at-chips" style="margin:0" aria-label="Event type">
          <a class="at-chip<?php echo $f['cat'] === '' ? ' is-active' : ''; ?>" href="<?php echo $e($base . log_query($f, ['cat' => null, 'page' => null])); ?>">All events</a>
          <?php foreach (log_categories() as $key => [$label, $icon]): ?>
            <a class="at-chip<?php echo $f['cat'] === $key ? ' is-active' : ''; ?>" href="<?php echo $e($base . log_query($f, ['cat' => $key, 'page' => null])); ?>"><i class="fa-solid <?php echo $icon; ?>" aria-hidden="true"></i> <?php echo $label; ?></a>
          <?php endforeach; ?>
        </div>
        <?php if ($logClient): ?>
          <span class="at-chip is-active">Client: <?php echo $e($logClient['username'] ?? ('#' . $logClient['client_id'])); ?>
            <a href="<?php echo $e($base . log_query($f, ['client' => null, 'page' => null])); ?>" style="color:#fff" aria-label="Remove client filter">&times;</a></span>
        <?php endif; ?>
      </div>

      <form class="at-bulkbar" id="logBulk" method="post" action="<?php echo $base; ?>/multi-action" hidden>
        <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
        <input type="hidden" name="return" value="<?php echo $e($returnQuery); ?>">
        <strong><span id="logBulkCount">0</span> selected</strong>
        <button type="submit" class="at-btn at-btn-danger-ghost at-btn-sm" data-at-confirm="Delete the selected log entries? This cannot be undone." data-at-confirm-ok="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete selected</button>
        <button type="button" class="at-link-btn" id="logBulkClear">Clear selection</button>
      </form>
    <?php endif; ?>

    <?php if (!$logs): ?>
      <div class="at-empty">
        <div class="at-empty-icon"><i class="fa-solid <?php echo $hasFilters ? 'fa-filter-circle-xmark' : 'fa-clock-rotate-left'; ?>" aria-hidden="true"></i></div>
        <h3><?php echo $hasFilters ? 'No logs match these filters' : 'No logs yet'; ?></h3>
        <p><?php echo $hasFilters ? 'Try a wider date range or a different search.' : ($isAdminView ? 'Admin actions such as refunds and price changes will appear here.' : 'Client sign-ins, orders and account changes will appear here.'); ?></p>
        <?php if ($hasFilters): ?><a class="at-btn at-btn-ghost" href="<?php echo $base . ($isAdminView ? '?view=admin' : ''); ?>">Clear filters</a><?php endif; ?>
      </div>
    <?php elseif ($isAdminView): ?>
      <div class="at-table-wrap">
        <table class="at-table is-responsive">
          <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Detail</th><th>IP address</th></tr></thead>
          <tbody>
            <?php foreach ($logs as $log): ?>
              <tr>
                <td data-label="When" class="at-nowrap" title="<?php echo $e($log['created_at']); ?>"><?php echo $e(at_relative_time($log['created_at'])); ?><span class="at-cell-sub"><?php echo $e($log['created_at']); ?></span></td>
                <td data-label="Admin"><?php echo $log['admin_username'] !== null ? $e($log['admin_username']) : '<span class="at-muted">#' . (int) $log['admin_id'] . '</span>'; ?></td>
                <td data-label="Action"><a class="at-badge no-dot tone-violet" style="text-decoration:none" href="<?php echo $e($base . log_query($f, ['action' => $log['action'], 'page' => null])); ?>"><?php echo $e(log_humanize_action((string) $log['action'])); ?></a></td>
                <td data-label="Detail" style="max-width:520px;word-break:break-word"><?php echo $e($log['detail'] ?? ''); ?></td>
                <td data-label="IP address" class="at-mono"><?php echo $e($log['ip_address']); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="at-table-wrap">
        <table class="at-table is-responsive" id="logTable">
          <thead>
            <tr>
              <th class="at-col-check"><input type="checkbox" id="logCheckAll" aria-label="Select all logs on this page"></th>
              <th>Client</th>
              <th>Event</th>
              <th>IP address</th>
              <th>When</th>
              <th class="at-col-actions"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $log):
                $name = trim(($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? '')); ?>
              <tr>
                <td class="at-col-check"><input type="checkbox" class="log-check" value="<?php echo (int) $log['id']; ?>" aria-label="Select log entry <?php echo (int) $log['id']; ?>"></td>
                <td data-label="Client">
                  <?php if ($log['username'] === null): ?>
                    <span class="at-muted">Deleted client #<?php echo (int) $log['client_id']; ?></span>
                  <?php else: ?>
                    <a class="at-plain at-cell-title" href="<?php echo $e($base . log_query($f, ['client' => (int) $log['client_id'], 'page' => null])); ?>" title="Show only this client's activity"><?php echo $e($log['username']); ?></a>
                    <span class="at-cell-sub"><?php echo $e($name !== '' ? $name : ($log['email'] ?? '')); ?></span>
                  <?php endif; ?>
                </td>
                <td data-label="Event" style="max-width:460px;word-break:break-word"><span class="at-badge <?php echo log_action_tone((string) $log['action']); ?>" style="white-space:normal"><?php echo $e($log['action']); ?></span></td>
                <td data-label="IP address" class="at-nowrap">
                  <a class="at-plain at-mono" href="<?php echo $e($base . log_query($f, ['q' => $log['report_ip'], 'field' => 'ip', 'client' => null, 'page' => null])); ?>" title="Show all activity from this IP"><?php echo $e($log['report_ip']); ?></a>
                  <a class="at-copy" href="https://dnschecker.org/ip-location.php?ip=<?php echo urlencode((string) $log['report_ip']); ?>" target="_blank" rel="noopener noreferrer" title="Look up IP location" aria-label="Look up location of <?php echo $e($log['report_ip']); ?>"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></a>
                </td>
                <td data-label="When" class="at-nowrap" title="<?php echo $e($log['report_date']); ?>"><?php echo $e(at_relative_time($log['report_date'])); ?><span class="at-cell-sub"><?php echo $e($log['report_date']); ?></span></td>
                <td class="at-col-actions">
                  <form method="post" action="<?php echo $base; ?>/delete">
                    <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
                    <input type="hidden" name="id" value="<?php echo (int) $log['id']; ?>">
                    <input type="hidden" name="return" value="<?php echo $e($returnQuery); ?>">
                    <button type="submit" class="at-btn at-btn-danger-ghost at-btn-icon" title="Delete" aria-label="Delete log entry <?php echo (int) $log['id']; ?>" data-at-confirm="Delete this log entry?" data-at-confirm-ok="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($count > 0): ?>
      <nav class="at-pager" aria-label="Log pages">
        <span class="at-pager-info">Showing <?php echo number_format($firstRow); ?>–<?php echo number_format($lastRow); ?> of <?php echo number_format($count); ?></span>
        <?php if ($pageCount > 1): ?>
          <div class="at-pages">
            <a class="at-page-link<?php echo $f['page'] <= 1 ? ' is-disabled' : ''; ?>" href="<?php echo $e($base . log_query($f, ['page' => $f['page'] - 1])); ?>" aria-label="Previous page">&lsaquo;</a>
            <?php foreach (at_pagination_window($f['page'], $pageCount) as $p): ?>
              <?php if ($p === null): ?><span class="at-page-gap">…</span><?php else: ?>
                <a class="at-page-link<?php echo $p === $f['page'] ? ' is-active' : ''; ?>" href="<?php echo $e($base . log_query($f, ['page' => $p])); ?>"<?php echo $p === $f['page'] ? ' aria-current="page"' : ''; ?>><?php echo $p; ?></a>
              <?php endif; ?>
            <?php endforeach; ?>
            <a class="at-page-link<?php echo $f['page'] >= $pageCount ? ' is-disabled' : ''; ?>" href="<?php echo $e($base . log_query($f, ['page' => $f['page'] + 1])); ?>" aria-label="Next page">&rsaquo;</a>
          </div>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </section>
</div>

<?php if (!$isAdminView): ?>
<dialog class="at-dialog" id="purgeDialog" aria-labelledby="purgeTitle">
  <form method="post" action="<?php echo $base; ?>/purge">
    <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
    <div class="at-dialog-head">
      <h2 id="purgeTitle">Clean up old logs</h2>
      <button type="button" class="at-dialog-close" data-at-close aria-label="Close">&times;</button>
    </div>
    <div class="at-dialog-body">
      <p class="at-muted" style="margin-top:0">Old client activity logs take up database space. Delete everything older than:</p>
      <div class="at-options" style="grid-template-columns:repeat(2,minmax(0,1fr))">
        <?php foreach (LOG_PURGE_DAYS as $i => $days): ?>
          <label class="at-option">
            <input type="radio" name="days" value="<?php echo $days; ?>"<?php echo $days === 180 ? ' checked' : ''; ?>>
            <span class="at-option-box"><strong><?php echo $days >= 365 ? '1 year' : $days . ' days'; ?></strong><span>Before <?php echo date('M j, Y', strtotime("-{$days} days")); ?></span></span>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="at-alert at-alert-warning" style="margin:16px 0 0"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>This permanently deletes client activity logs. Admin activity is never deleted.</span></div>
    </div>
    <div class="at-dialog-foot">
      <button type="button" class="at-btn at-btn-ghost" data-at-close>Cancel</button>
      <button type="submit" class="at-btn at-btn-danger"><i class="fa-solid fa-broom" aria-hidden="true"></i> Delete old logs</button>
    </div>
  </form>
</dialog>
<?php endif; ?>

<?php include 'footer.php'; ?>
<script src="/assets/js/admin/admin-tools.js?v=20261122"></script>
<script src="/assets/js/admin/logs-page.js?v=20261122"></script>
</body>
</html>
