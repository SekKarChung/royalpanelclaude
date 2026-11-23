<?php
$deferAdminDocumentClose = true;
include 'header.php';

$e = 'at_e';
$money = function ($v) {
    $v = (float) $v;
    return rtrim(rtrim(number_format($v, 4, '.', ','), '0'), '.') ?: '0';
};
$stateMeta = [
    'active' => ['Active', 'tone-green'],
    'paused' => ['Paused', 'tone-slate'],
    'expired' => ['Expired', 'tone-red'],
    'depleted' => ['Used up', 'tone-amber'],
];
$stateCounts = ['all' => count($kuponlar), 'active' => 0, 'paused' => 0, 'expired' => 0, 'depleted' => 0];
foreach ($kuponlar as $k) {
    $stateCounts[$k['state']]++;
}
$hasLifecycle = $couponFeatures['is_active'] && $couponFeatures['expires_at'];
$errorText = $couponFlash && $couponFlash['type'] !== 'success' ? $couponFlash['message'] : '';
$successText = $couponFlash && $couponFlash['type'] === 'success' ? $couponFlash['message'] : '';
$redeemQuery = function (array $over = []) use ($redeemSearch, $redeemCoupon) {
    $q = array_filter(['rq' => $redeemSearch, 'coupon' => $redeemCoupon] + [], 'strlen');
    $q = array_merge($q, $over);
    $q = array_filter($q, function ($v) { return $v !== null && $v !== ''; });
    return $q ? '?' . http_build_query($q) : '';
};
$today = date('Y-m-d');
?>
<link rel="stylesheet" href="/assets/css/admin/admin-tools.css?v=20261122">
<div class="container-fluid at-page" id="couponPage">

  <header class="at-hero is-teal">
    <div class="at-hero-text">
      <span class="at-eyebrow"><i class="fa-solid fa-ticket" aria-hidden="true"></i> Marketing</span>
      <h1>Coupons</h1>
      <p>Create codes that add balance to a client's account. Each client can redeem a code once, until its uses run out<?php echo $hasLifecycle ? ' or it expires' : ''; ?>.</p>
    </div>
    <div class="at-hero-actions">
      <button type="button" class="at-btn at-btn-primary" data-coupon-new><i class="fa-solid fa-plus" aria-hidden="true"></i> New coupon</button>
    </div>
  </header>

  <?php if ($couponFlash): ?>
    <div class="at-alert at-alert-<?php echo $e($couponFlash['type']); ?>" role="<?php echo $couponFlash['type'] === 'success' ? 'status' : 'alert'; ?>">
      <i class="fa-solid <?php echo $couponFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation'; ?>" aria-hidden="true"></i>
      <span><?php echo $e($couponFlash['message']); ?></span>
      <button type="button" class="at-alert-close" data-at-dismiss aria-label="Dismiss">&times;</button>
    </div>
  <?php endif; ?>

  <?php if (!$hasLifecycle): ?>
    <div class="at-alert at-alert-info">
      <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
      <span>Expiry dates, pausing and redemption dates are available after running the coupon migration:
        <code>php core/module/admin/migrations/run_migration_cli.php --apply --only=20261204_coupon_lifecycle.php</code></span>
    </div>
  <?php endif; ?>

  <section class="at-stats" aria-label="Coupon overview">
    <div class="at-stat"><div class="at-stat-icon tone-green"><i class="fa-solid fa-ticket" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($couponStats['active']); ?> <small>/ <?php echo number_format(count($kuponlar)); ?></small></div><div class="at-stat-label">Active coupons</div></div></div>
    <div class="at-stat"><div class="at-stat-icon tone-blue"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($couponStats['uses_left']); ?></div><div class="at-stat-label">Uses left on active coupons</div></div></div>
    <div class="at-stat"><div class="at-stat-icon tone-violet"><i class="fa-solid fa-users" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($couponStats['redemptions']); ?></div><div class="at-stat-label">Redemptions<?php echo $couponFeatures['used_at'] ? ' · ' . number_format($couponStats['last30']) . ' in 30 days' : ''; ?></div></div></div>
    <div class="at-stat"><div class="at-stat-icon tone-amber"><i class="fa-solid fa-coins" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo $e($money($couponStats['credited'])); ?> <small><?php echo $e($couponCurrency); ?></small></div><div class="at-stat-label">Total credited to clients</div></div></div>
  </section>

  <section class="at-card" style="margin-bottom:20px">
    <div class="at-toolbar">
      <div class="at-tabs" role="tablist" aria-label="Filter coupons by status">
        <?php foreach (['all' => 'All', 'active' => 'Active', 'paused' => 'Paused', 'expired' => 'Expired', 'depleted' => 'Used up'] as $key => $label):
            if ($key !== 'all' && $key !== 'active' && $stateCounts[$key] === 0) continue; ?>
          <button type="button" class="at-tab<?php echo $key === 'all' ? ' is-active' : ''; ?>" data-coupon-filter="<?php echo $key; ?>" role="tab" aria-selected="<?php echo $key === 'all' ? 'true' : 'false'; ?>"><?php echo $label; ?> <span><?php echo $stateCounts[$key]; ?></span></button>
        <?php endforeach; ?>
      </div>
      <div class="at-toolbar-right">
        <label class="at-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Search coupons</span>
          <input type="search" class="at-input" id="couponSearch" placeholder="Search codes…" autocomplete="off">
        </label>
      </div>
    </div>

    <form class="at-bulkbar" id="couponBulk" method="post" action="<?php echo site_url('admin/kuponlar/bulk'); ?>" hidden>
      <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
      <strong><span id="couponBulkCount">0</span> selected</strong>
      <?php if ($couponFeatures['is_active']): ?>
        <button type="submit" name="op" value="activate" class="at-btn at-btn-ghost at-btn-sm"><i class="fa-solid fa-play" aria-hidden="true"></i> Activate</button>
        <button type="submit" name="op" value="pause" class="at-btn at-btn-ghost at-btn-sm"><i class="fa-solid fa-pause" aria-hidden="true"></i> Pause</button>
      <?php endif; ?>
      <button type="submit" name="op" value="delete" class="at-btn at-btn-danger-ghost at-btn-sm" data-at-confirm="Delete the selected coupons? Their redemption history is kept." data-at-confirm-ok="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete</button>
      <button type="button" class="at-link-btn" id="couponBulkClear">Clear selection</button>
    </form>

    <?php if (!$kuponlar): ?>
      <div class="at-empty">
        <div class="at-empty-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></div>
        <h3>No coupons yet</h3>
        <p>Create a coupon code to give clients free balance, for example as a welcome gift or a promotion.</p>
        <button type="button" class="at-btn at-btn-primary" data-coupon-new><i class="fa-solid fa-plus" aria-hidden="true"></i> Create your first coupon</button>
      </div>
    <?php else: ?>
      <div class="at-table-wrap">
        <table class="at-table is-responsive" id="couponTable">
          <thead>
            <tr>
              <th class="at-col-check"><input type="checkbox" id="couponCheckAll" aria-label="Select all coupons"></th>
              <th>Coupon code</th>
              <th class="at-num">Amount</th>
              <th>Usage</th>
              <?php if ($couponFeatures['expires_at']): ?><th>Expires</th><?php endif; ?>
              <th>Status</th>
              <th class="at-col-actions"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($kuponlar as $kupon):
                $used = (int) $kupon['used_count'];
                $left = (int) $kupon['adet'];
                $capacity = $used + max(0, $left);
                $pct = $capacity > 0 ? min(100, round($used / $capacity * 100)) : 0;
                [$stateLabel, $stateTone] = $stateMeta[$kupon['state']];
                $editData = [
                    'id' => (int) $kupon['id'],
                    'code' => (string) $kupon['kuponadi'],
                    'amount' => $money($kupon['tutar']),
                    'uses' => $left,
                    'used' => $used,
                    'expires' => !empty($kupon['expires_at']) ? substr((string) $kupon['expires_at'], 0, 10) : '',
                    'active' => !isset($kupon['is_active']) || (string) $kupon['is_active'] === '1',
                ];
            ?>
              <tr data-state="<?php echo $e($kupon['state']); ?>" data-code="<?php echo $e(mb_strtolower((string) $kupon['kuponadi'])); ?>">
                <td class="at-col-check"><input type="checkbox" class="coupon-check" value="<?php echo (int) $kupon['id']; ?>" aria-label="Select coupon <?php echo $e($kupon['kuponadi']); ?>"></td>
                <td data-label="Coupon code">
                  <span class="at-code"><?php echo $e($kupon['kuponadi']); ?><button type="button" class="at-copy" data-at-copy="<?php echo $e($kupon['kuponadi']); ?>" aria-label="Copy code <?php echo $e($kupon['kuponadi']); ?>"><i class="fa-regular fa-copy" aria-hidden="true"></i></button></span>
                  <?php if (!empty($kupon['created_at'])): ?><span class="at-cell-sub">Created <?php echo $e(date('M j, Y', strtotime((string) $kupon['created_at']))); ?></span><?php endif; ?>
                </td>
                <td class="at-num" data-label="Amount"><strong><?php echo $e($money($kupon['tutar'])); ?></strong> <span class="at-muted"><?php echo $e($couponCurrency); ?></span></td>
                <td data-label="Usage" style="min-width:150px">
                  <strong><?php echo number_format($used); ?></strong> used · <?php echo number_format(max(0, $left)); ?> left
                  <div class="at-meter" aria-hidden="true"><span style="width:<?php echo $pct; ?>%"></span></div>
                  <?php if ($used > 0): ?><a class="at-cell-sub" href="<?php echo $e(site_url('admin/kuponlar') . '?' . http_build_query(['coupon' => $kupon['kuponadi']]) . '#redemptions'); ?>">View redemptions (<?php echo $e($money($kupon['credited'])); ?> credited)</a><?php endif; ?>
                </td>
                <?php if ($couponFeatures['expires_at']): ?>
                  <td data-label="Expires" class="at-nowrap">
                    <?php if (empty($kupon['expires_at'])): ?>
                      <span class="at-muted">Never</span>
                    <?php else:
                        $days = (int) floor((strtotime(substr((string) $kupon['expires_at'], 0, 10)) - strtotime($today)) / 86400); ?>
                      <?php echo $e(date('M j, Y', strtotime((string) $kupon['expires_at']))); ?>
                      <span class="at-cell-sub"><?php echo $days < 0 ? 'Expired ' . abs($days) . ' d ago' : ($days === 0 ? 'Ends today' : 'In ' . $days . ' d'); ?></span>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
                <td data-label="Status"><span class="at-badge <?php echo $stateTone; ?>"><?php echo $stateLabel; ?></span></td>
                <td class="at-col-actions">
                  <div class="at-actions">
                    <button type="button" class="at-btn at-btn-ghost at-btn-sm" data-coupon-edit="<?php echo $e(json_encode($editData)); ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button>
                    <?php if ($couponFeatures['is_active']): ?>
                      <form method="post" action="<?php echo site_url('admin/kuponlar/toggle'); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
                        <input type="hidden" name="id" value="<?php echo (int) $kupon['id']; ?>">
                        <button type="submit" class="at-btn at-btn-ghost at-btn-icon" title="<?php echo $editData['active'] ? 'Pause' : 'Resume'; ?>" aria-label="<?php echo ($editData['active'] ? 'Pause' : 'Resume') . ' ' . $e($kupon['kuponadi']); ?>"><i class="fa-solid <?php echo $editData['active'] ? 'fa-pause' : 'fa-play'; ?>" aria-hidden="true"></i></button>
                      </form>
                    <?php endif; ?>
                    <form method="post" action="<?php echo site_url('admin/kuponlar/delete'); ?>">
                      <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
                      <input type="hidden" name="id" value="<?php echo (int) $kupon['id']; ?>">
                      <button type="submit" class="at-btn at-btn-danger-ghost at-btn-icon" title="Delete" aria-label="Delete <?php echo $e($kupon['kuponadi']); ?>" data-at-confirm="Delete coupon <?php echo $e($kupon['kuponadi']); ?>? Clients will no longer be able to redeem it. Its redemption history is kept." data-at-confirm-ok="Delete"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="at-empty" id="couponNoMatch" hidden style="padding:32px 20px"><p style="margin:0">No coupons match this filter.</p></div>
    <?php endif; ?>
  </section>

  <section class="at-card" id="redemptions">
    <div class="at-card-head">
      <div><h2>Redemptions</h2><p>Who redeemed which coupon<?php echo $couponFeatures['used_at'] ? ' and when' : ''; ?>.</p></div>
      <div class="at-toolbar-right">
        <form class="at-filter-form" method="get" action="<?php echo site_url('admin/kuponlar'); ?>#redemptions">
          <?php if ($redeemCoupon !== ''): ?><input type="hidden" name="coupon" value="<?php echo $e($redeemCoupon); ?>"><?php endif; ?>
          <label class="at-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span class="sr-only">Search redemptions</span>
            <input type="search" class="at-input" name="rq" value="<?php echo $e($redeemSearch); ?>" placeholder="Client, email or code…">
          </label>
          <button type="submit" class="at-btn at-btn-ghost at-btn-sm">Search</button>
        </form>
        <a class="at-btn at-btn-ghost at-btn-sm" href="<?php echo $e(site_url('admin/kuponlar/export') . ($redeemCoupon !== '' ? '?' . http_build_query(['coupon' => $redeemCoupon]) : '')); ?>"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Export CSV</a>
      </div>
    </div>
    <?php if ($redeemCoupon !== '' || $redeemSearch !== ''): ?>
      <div class="at-bulkbar" style="background:var(--at-soft);border-color:var(--at-line)">
        <span class="at-muted">Filtered:</span>
        <?php if ($redeemCoupon !== ''): ?><span class="at-chip is-active">Coupon <?php echo $e($redeemCoupon); ?></span><?php endif; ?>
        <?php if ($redeemSearch !== ''): ?><span class="at-chip is-active">“<?php echo $e($redeemSearch); ?>”</span><?php endif; ?>
        <a class="at-link-btn" href="<?php echo site_url('admin/kuponlar'); ?>#redemptions">Clear filters</a>
      </div>
    <?php endif; ?>
    <?php if (!$kupon_kullananlar): ?>
      <div class="at-empty" style="padding:32px 20px"><p style="margin:0"><?php echo ($redeemCoupon !== '' || $redeemSearch !== '') ? 'No redemptions match this filter.' : 'No coupons have been redeemed yet.'; ?></p></div>
    <?php else: ?>
      <div class="at-table-wrap">
        <table class="at-table is-responsive">
          <thead><tr><th>Client</th><th>Email</th><th>Coupon</th><th class="at-num">Amount</th><?php if ($couponFeatures['used_at']): ?><th>Redeemed</th><?php endif; ?></tr></thead>
          <tbody>
            <?php foreach ($kupon_kullananlar as $kupons):
                $name = trim(($kupons['first_name'] ?? '') . ' ' . ($kupons['last_name'] ?? '')); ?>
              <tr>
                <td data-label="Client">
                  <?php if ($kupons['username'] === null): ?>
                    <span class="at-muted">Deleted client #<?php echo (int) $kupons['uye_id']; ?></span>
                  <?php else: ?>
                    <span class="at-cell-title"><?php echo $e($name !== '' ? $name : $kupons['username']); ?></span>
                    <span class="at-cell-sub">@<?php echo $e($kupons['username']); ?></span>
                  <?php endif; ?>
                </td>
                <td data-label="Email"><?php echo $e($kupons['email'] ?? ''); ?></td>
                <td data-label="Coupon"><a class="at-plain at-mono" href="<?php echo $e(site_url('admin/kuponlar') . '?' . http_build_query(['coupon' => $kupons['kuponadi']]) . '#redemptions'); ?>"><?php echo $e($kupons['kuponadi']); ?></a></td>
                <td class="at-num" data-label="Amount"><?php echo $e($money($kupons['tutar'])); ?> <span class="at-muted"><?php echo $e($couponCurrency); ?></span></td>
                <?php if ($couponFeatures['used_at']): ?>
                  <td data-label="Redeemed" class="at-nowrap" title="<?php echo $e($kupons['used_at'] ?? ''); ?>"><?php echo $e(at_relative_time($kupons['used_at'] ?? null) ?: '—'); ?></td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($redeemPages > 1): ?>
        <nav class="at-pager" aria-label="Redemption pages">
          <span class="at-pager-info">Showing <?php echo number_format(($redeemPage - 1) * $redeemPerPage + 1); ?>–<?php echo number_format(min($redeemTotal, $redeemPage * $redeemPerPage)); ?> of <?php echo number_format($redeemTotal); ?></span>
          <div class="at-pages">
            <a class="at-page-link<?php echo $redeemPage <= 1 ? ' is-disabled' : ''; ?>" href="<?php echo $e(site_url('admin/kuponlar') . $redeemQuery(['rpage' => $redeemPage - 1])); ?>#redemptions" aria-label="Previous page">&lsaquo;</a>
            <?php foreach (at_pagination_window($redeemPage, $redeemPages) as $p): ?>
              <?php if ($p === null): ?><span class="at-page-gap">…</span><?php else: ?>
                <a class="at-page-link<?php echo $p === $redeemPage ? ' is-active' : ''; ?>" href="<?php echo $e(site_url('admin/kuponlar') . $redeemQuery(['rpage' => $p])); ?>#redemptions"<?php echo $p === $redeemPage ? ' aria-current="page"' : ''; ?>><?php echo $p; ?></a>
              <?php endif; ?>
            <?php endforeach; ?>
            <a class="at-page-link<?php echo $redeemPage >= $redeemPages ? ' is-disabled' : ''; ?>" href="<?php echo $e(site_url('admin/kuponlar') . $redeemQuery(['rpage' => $redeemPage + 1])); ?>#redemptions" aria-label="Next page">&rsaquo;</a>
          </div>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<dialog class="at-dialog" id="couponDialog" aria-labelledby="couponDialogTitle"
        data-old="<?php echo $e($couponOld ? json_encode($couponOld) : ''); ?>"
        data-suggested="<?php echo $e($suggestedCode); ?>">
  <form method="post" id="couponForm" action="<?php echo site_url('admin/kuponlar/new'); ?>"
        data-new-action="<?php echo site_url('admin/kuponlar/new'); ?>" data-edit-action="<?php echo site_url('admin/kuponlar/edit'); ?>" novalidate>
    <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
    <input type="hidden" name="id" id="couponId" value="">
    <div class="at-dialog-head">
      <h2 id="couponDialogTitle">New coupon</h2>
      <button type="button" class="at-dialog-close" data-at-close aria-label="Close">&times;</button>
    </div>
    <div class="at-dialog-body">
      <div class="at-form-error" id="couponFormError" role="alert" hidden></div>
      <div class="at-field">
        <label class="at-label" for="couponCode">Coupon code</label>
        <div class="at-input-group">
          <input type="text" class="at-input at-mono" id="couponCode" name="kuponadi" maxlength="64" autocomplete="off" spellcheck="false" placeholder="e.g. WELCOME10" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{2,63}">
          <button type="button" class="at-btn at-btn-ghost" id="couponGenerate" title="Generate a random code"><i class="fa-solid fa-shuffle" aria-hidden="true"></i> Generate</button>
        </div>
        <small class="at-help" id="couponCodeHelp">3–64 characters: letters, numbers, dashes and underscores. Codes can't be changed later.</small>
      </div>
      <div class="at-row">
        <div class="at-field">
          <label class="at-label" for="couponAmount">Balance added</label>
          <div class="at-input-group">
            <input type="text" inputmode="decimal" class="at-input" id="couponAmount" name="tutar" autocomplete="off" placeholder="e.g. 5">
            <span class="at-addon"><?php echo $e($couponCurrency !== '' ? $couponCurrency : 'amount'); ?></span>
          </div>
        </div>
        <div class="at-field">
          <label class="at-label" for="couponUses"><span id="couponUsesLabel">Number of uses</span></label>
          <input type="number" min="0" step="1" class="at-input" id="couponUses" name="adet" placeholder="e.g. 100">
          <small class="at-help" id="couponUsesHelp">How many clients can redeem it.</small>
        </div>
      </div>
      <?php if ($couponFeatures['expires_at']): ?>
        <div class="at-field">
          <label class="at-label" for="couponExpires">Expires <span class="at-optional">optional</span></label>
          <input type="date" class="at-input" id="couponExpires" name="expires_at" min="<?php echo $e($today); ?>">
          <div class="at-chips" id="couponExpiryQuick">
            <button type="button" class="at-chip" data-days="7">7 days</button>
            <button type="button" class="at-chip" data-days="30">30 days</button>
            <button type="button" class="at-chip" data-days="90">90 days</button>
            <button type="button" class="at-chip" data-days="">No expiry</button>
          </div>
          <small class="at-help">The code stops working at the end of this day.</small>
        </div>
      <?php endif; ?>
      <?php if ($couponFeatures['is_active']): ?>
        <div class="at-field">
          <label class="at-switch">
            <input type="checkbox" name="is_active" id="couponActive" value="1" checked>
            <span class="at-switch-track" aria-hidden="true"></span>
            <span class="at-switch-text"><strong>Active</strong><span>Clients can redeem the code right away.</span></span>
          </label>
        </div>
      <?php endif; ?>
      <div class="at-summary" id="couponSummary" style="font-weight:500">Fill in the amount and number of uses.</div>
    </div>
    <div class="at-dialog-foot">
      <button type="button" class="at-btn at-btn-ghost" data-at-close>Cancel</button>
      <button type="submit" class="at-btn at-btn-primary" id="couponSubmit"><i class="fa-solid fa-check" aria-hidden="true"></i> <span>Create coupon</span></button>
    </div>
  </form>
</dialog>

<?php include 'footer.php'; ?>
<script src="/assets/js/admin/admin-tools.js?v=20261122"></script>
<script src="/assets/js/admin/coupons-page.js?v=20261122"></script>
</body>
</html>
