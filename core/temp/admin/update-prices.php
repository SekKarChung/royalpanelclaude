<?php
$deferAdminDocumentClose = true;
include 'header.php';

$e = 'at_e';
$old = is_array($priceOld ?? null) ? $priceOld : [];
$oldDirection = ($old['direction'] ?? 'increase') === 'decrease' ? 'decrease' : 'increase';
$oldMethod = ($old['method'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
$oldScope = in_array($old['scope'] ?? '', PRICE_UPDATE_SCOPES, true) ? $old['scope'] : 'all';
$oldCats = array_map('intval', (array) ($old['category_ids'] ?? []));
$fmt = function ($value) use ($pricePrecision) {
    return number_format((float) $value, (int) $pricePrecision, '.', ',');
};
$currencyLabel = $priceCurrency !== '' ? $priceCurrency : 'amount';
$successText = $priceFlash && $priceFlash['type'] === 'success' ? $priceFlash['message'] : '';
$errorText = $priceFlash && $priceFlash['type'] !== 'success' ? $priceFlash['message'] : '';
?>
<link rel="stylesheet" href="/assets/css/admin/admin-tools.css?v=20261122">
<div class="container-fluid at-page" id="pricePage">

  <header class="at-hero">
    <div class="at-hero-text">
      <span class="at-eyebrow"><i class="fa-solid fa-tags" aria-hidden="true"></i> Pricing tools</span>
      <h1>Bulk price update</h1>
      <p>Raise or lower selling prices for many services at once. Preview the result before applying, and undo a change from the history if you need to.</p>
    </div>
    <div class="at-hero-actions">
      <a class="at-btn at-btn-ghost" href="<?php echo site_url('admin/services'); ?>"><i class="fa-solid fa-list" aria-hidden="true"></i> Services</a>
    </div>
  </header>

  <?php if ($priceFlash): ?>
    <div class="at-alert at-alert-<?php echo $e($priceFlash['type']); ?>" role="<?php echo $priceFlash['type'] === 'success' ? 'status' : 'alert'; ?>">
      <i class="fa-solid <?php echo $priceFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation'; ?>" aria-hidden="true"></i>
      <span><?php echo $e($priceFlash['message']); ?></span>
      <button type="button" class="at-alert-close" data-at-dismiss aria-label="Dismiss">&times;</button>
    </div>
  <?php endif; ?>

  <section class="at-stats" aria-label="Service pricing overview">
    <div class="at-stat"><div class="at-stat-icon tone-violet"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($priceStats['total']); ?></div><div class="at-stat-label">Services</div></div></div>
    <div class="at-stat"><div class="at-stat-icon tone-amber"><i class="fa-solid fa-hand" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($priceStats['manual']); ?></div><div class="at-stat-label">Manual services</div></div></div>
    <div class="at-stat"><div class="at-stat-icon tone-blue"><i class="fa-solid fa-plug" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo number_format($priceStats['api']); ?></div><div class="at-stat-label">API services</div></div></div>
    <div class="at-stat"><div class="at-stat-icon tone-green"><i class="fa-solid fa-coins" aria-hidden="true"></i></div><div><div class="at-stat-value"><?php echo $e($fmt($priceStats['avg'])); ?> <small><?php echo $e($priceCurrency); ?></small></div><div class="at-stat-label">Average price per 1000</div></div></div>
  </section>

  <div class="at-grid">
    <form class="at-card" id="priceForm" method="post" action="<?php echo site_url('admin/update-prices/apply'); ?>"
          data-preview-url="<?php echo site_url('admin/update-prices/preview'); ?>"
          data-precision="<?php echo (int) $pricePrecision; ?>" data-currency="<?php echo $e($priceCurrency); ?>" novalidate>
      <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
      <div class="at-card-head">
        <div><h2>New price change</h2><p>Prices are rounded to <?php echo (int) $pricePrecision; ?> decimals (your rate rounding setting).</p></div>
      </div>
      <div class="at-card-body">

        <div class="at-section">
          <div class="at-step"><span class="at-step-num">1</span><h3>Change<small>Which way, and by how much.</small></h3></div>
          <div class="at-field">
            <div class="at-seg at-seg-block is-direction" role="radiogroup" aria-label="Direction">
              <input type="radio" name="direction" id="dirUp" value="increase"<?php echo $oldDirection === 'increase' ? ' checked' : ''; ?>>
              <label for="dirUp"><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i> Increase prices</label>
              <input type="radio" name="direction" id="dirDown" value="decrease"<?php echo $oldDirection === 'decrease' ? ' checked' : ''; ?>>
              <label for="dirDown"><i class="fa-solid fa-arrow-trend-down" aria-hidden="true"></i> Decrease prices</label>
            </div>
          </div>
          <div class="at-row">
            <div class="at-field">
              <span class="at-label">Method</span>
              <div class="at-seg at-seg-block" role="radiogroup" aria-label="Method">
                <input type="radio" name="method" id="methodPct" value="percent"<?php echo $oldMethod === 'percent' ? ' checked' : ''; ?>>
                <label for="methodPct">Percentage</label>
                <input type="radio" name="method" id="methodFixed" value="fixed"<?php echo $oldMethod === 'fixed' ? ' checked' : ''; ?>>
                <label for="methodFixed">Fixed amount</label>
              </div>
            </div>
            <div class="at-field">
              <label class="at-label" for="priceValue">Amount</label>
              <div class="at-input-group">
                <input type="text" inputmode="decimal" class="at-input" id="priceValue" name="value" value="<?php echo $e($old['value'] ?? ''); ?>" placeholder="e.g. 10" autocomplete="off" required>
                <span class="at-addon" id="priceUnit" data-currency-label="<?php echo $e($currencyLabel); ?>"><?php echo $oldMethod === 'fixed' ? $e($currencyLabel) : '%'; ?></span>
              </div>
            </div>
          </div>
          <div class="at-chips" id="priceQuick" aria-label="Quick amounts">
            <?php foreach ([5, 10, 15, 20, 25, 50] as $q): ?>
              <button type="button" class="at-chip" data-quick="<?php echo $q; ?>"><?php echo $q; ?></button>
            <?php endforeach; ?>
          </div>
          <small class="at-help" id="priceExample">Example: a service priced 1.0000 becomes …</small>
        </div>

        <div class="at-section">
          <div class="at-step"><span class="at-step-num">2</span><h3>Services<small>Choose which services the change applies to.</small></h3></div>
          <div class="at-options" role="radiogroup" aria-label="Service type">
            <?php foreach (['all' => ['All services', 'fa-layer-group', $priceStats['total']], 'manual' => ['Manual', 'fa-hand', $priceStats['manual']], 'api' => ['API', 'fa-plug', $priceStats['api']]] as $value => [$label, $icon, $count]): ?>
              <label class="at-option">
                <input type="radio" name="scope" value="<?php echo $value; ?>"<?php echo $oldScope === $value ? ' checked' : ''; ?>>
                <span class="at-option-box"><strong><i class="fa-solid <?php echo $icon; ?>" aria-hidden="true"></i> <?php echo $label; ?></strong><span><?php echo number_format($count); ?> services</span></span>
              </label>
            <?php endforeach; ?>
          </div>

          <div class="at-field" id="providerField" style="margin-top:14px"<?php echo $oldScope === 'api' ? '' : ' hidden'; ?>>
            <label class="at-label" for="providerSelect">Provider <span class="at-optional">optional</span></label>
            <select class="at-select" id="providerSelect" name="provider_id">
              <option value="0">All providers</option>
              <?php foreach ($priceProviders as $pid => $pname): ?>
                <option value="<?php echo (int) $pid; ?>"<?php echo (int) ($old['provider_id'] ?? 0) === (int) $pid ? ' selected' : ''; ?>><?php echo $e($pname); ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="at-field" style="margin-top:14px">
            <span class="at-label">Categories <span class="at-optional" id="catCount"><?php echo $oldCats ? count($oldCats) . ' selected' : 'All categories'; ?></span></span>
            <?php if ($priceCategories): ?>
              <div class="at-checklist">
                <div class="at-checklist-tools">
                  <input type="search" class="at-input" id="catSearch" placeholder="Filter categories…" aria-label="Filter categories">
                  <button type="button" class="at-link-btn" data-cat="all">Select shown</button>
                  <button type="button" class="at-link-btn" data-cat="none">Clear</button>
                </div>
                <div class="at-checklist-items" id="catList">
                  <?php foreach ($priceCategories as $cat): ?>
                    <label class="at-check" data-name="<?php echo $e(mb_strtolower(strip_tags((string) $cat['category_name']))); ?>">
                      <input type="checkbox" name="category_ids[]" value="<?php echo (int) $cat['category_id']; ?>"<?php echo in_array((int) $cat['category_id'], $oldCats, true) ? ' checked' : ''; ?>>
                      <span><?php echo $e(strip_tags((string) $cat['category_name'])); ?></span>
                      <em><?php echo (int) $cat['services']; ?></em>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <small class="at-help">Leave everything unticked to include every category.</small>
            <?php else: ?>
              <small class="at-help">No categories found. The change will apply to every category.</small>
            <?php endif; ?>
          </div>

          <div class="at-field" style="margin-top:14px">
            <label class="at-switch">
              <input type="checkbox" name="include_custom" value="1"<?php echo !empty($old['include_custom']) ? ' checked' : ''; ?>>
              <span class="at-switch-track" aria-hidden="true"></span>
              <span class="at-switch-text"><strong>Also adjust custom client prices</strong><span><?php echo number_format($priceStats['custom']); ?> special prices set for individual clients on these services.</span></span>
            </label>
          </div>
        </div>
      </div>
      <div class="at-card-foot">
        <button type="button" class="at-btn at-btn-ghost" id="pricePreviewBtn"><i class="fa-solid fa-eye" aria-hidden="true"></i> Refresh preview</button>
        <button type="submit" class="at-btn at-btn-primary" id="priceApplyBtn"><i class="fa-solid fa-bolt" aria-hidden="true"></i> Apply price change</button>
      </div>
    </form>

    <div class="at-stack at-sticky">
      <section class="at-card" id="pricePreview" aria-live="polite">
        <div class="at-card-head"><div><h2>Preview</h2><p>Updates as you change the form. Nothing is saved yet.</p></div></div>
        <div class="at-card-body">
          <div class="at-summary" id="pvSummary">Enter an amount to see which services change.</div>
          <div id="pvBody" hidden>
            <div style="display:flex;gap:24px;flex-wrap:wrap;margin:18px 0 6px">
              <div><div class="at-big" id="pvCount">0</div><div class="at-muted">services change</div></div>
              <div><div class="at-big" style="font-size:20px;margin-top:6px"><span id="pvAvgBefore">0</span><span class="at-arrow">→</span><span id="pvAvgAfter">0</span></div><div class="at-muted">average price</div></div>
            </div>
            <p class="at-muted" id="pvCustom" hidden></p>
            <div class="at-alert at-alert-warning" id="pvFloored" hidden style="margin:12px 0 0"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span></span></div>
            <div class="at-table-wrap" style="margin-top:14px">
              <table class="at-table at-table-compact">
                <thead><tr><th>Service</th><th class="at-num">Now</th><th class="at-num">After</th></tr></thead>
                <tbody id="pvRows"></tbody>
              </table>
            </div>
          </div>
          <div class="at-alert at-alert-error" id="pvError" hidden style="margin:14px 0 0"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span></span></div>
        </div>
      </section>

      <section class="at-card">
        <div class="at-card-head"><div><h2>Recent changes</h2><p>The last <?php echo PRICE_SNAPSHOT_KEEP; ?> bulk changes can be undone.</p></div></div>
        <?php if (!$priceHistory): ?>
          <div class="at-empty" style="padding:28px 20px"><p style="margin:0">No bulk price changes yet.</p></div>
        <?php else: ?>
          <ul class="at-timeline">
            <?php foreach ($priceHistory as $i => $snap):
                $isUp = (($snap['params']['direction'] ?? '') !== 'decrease');
                $undone = !empty($snap['undone_at']);
            ?>
              <li>
                <span class="at-timeline-dot <?php echo $undone ? 'tone-slate' : ($isUp ? 'tone-green' : 'tone-red'); ?>"><i class="fa-solid <?php echo $undone ? 'fa-rotate-left' : ($isUp ? 'fa-arrow-up' : 'fa-arrow-down'); ?>" aria-hidden="true"></i></span>
                <div class="at-timeline-body">
                  <strong><?php echo $e($snap['summary'] ?? 'Price change'); ?></strong>
                  <small title="<?php echo $e($snap['created_at'] ?? ''); ?>">
                    <?php echo (int) $snap['service_count']; ?> services<?php echo $snap['custom_count'] ? ', ' . (int) $snap['custom_count'] . ' custom' : ''; ?>
                    · <?php echo $e(at_relative_time($snap['created_at'] ?? null)); ?>
                    <?php if (!empty($snap['admin'])): ?> · by <?php echo $e($snap['admin']); ?><?php endif; ?>
                    <?php if ($undone): ?> · <b>undone</b><?php endif; ?>
                  </small>
                </div>
                <?php if (!$undone): ?>
                  <form method="post" action="<?php echo site_url('admin/update-prices/undo'); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION['csrf_token'] ?? ''); ?>">
                    <input type="hidden" name="snapshot" value="<?php echo $e($snap['id']); ?>">
                    <button type="submit" class="at-btn at-btn-ghost at-btn-sm" data-at-confirm="Undo this price change? Prices edited since then are left alone." data-at-confirm-ok="Undo change"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Undo</button>
                  </form>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>
<?php include 'footer.php'; ?>
<script src="/assets/js/admin/admin-tools.js?v=20261122"></script>
<script src="/assets/js/admin/update-prices.js?v=20261122"></script>
</body>
</html>
