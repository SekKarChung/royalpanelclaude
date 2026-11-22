<?php include 'header.php'; ?>
<?php
$bfViews = (int) ($notifData['view_count'] ?? 0);
$bfClicks = (int) ($notifData['click_count'] ?? 0);
$bfDismissed = (int) ($notifData['dismiss_count'] ?? 0);
$bfCtr = $bfViews > 0 ? round(($bfClicks / $bfViews) * 100, 1) : 0;
$bfDismissRate = $bfViews > 0 ? round(($bfDismissed / $bfViews) * 100, 1) : 0;
$bfState = function_exists('broadcast_state') ? broadcast_state($notifData) : '';
$bfStateLabels = ['live' => 'Live', 'scheduled' => 'Scheduled', 'draft' => 'Paused', 'expired' => 'Expired'];
?>

<div class="container-fluid create-broadcast-page edit-broadcast-page bf-page">

  <div class="bf-topbar">
    <div>
      <a href="<?php echo site_url('admin/broadcasts'); ?>" class="bf-back"><i class="fa-solid fa-arrow-left"></i> All broadcasts</a>
      <h1 class="panel-title-premium">Edit broadcast <span class="bf-id">#<?php echo (int) $notifData['id']; ?></span>
        <?php if ($bfState !== ''): ?><span class="bf-state state-<?php echo $bfState; ?>"><?php echo $bfStateLabels[$bfState]; ?></span><?php endif; ?>
      </h1>
      <p class="panel-subtitle-premium">
        <?php if (!empty($notifData['created_at'])): ?>Created <?php echo date('M j, Y', strtotime((string) $notifData['created_at'])); ?><?php endif; ?>
        <?php if (!empty($notifData['updated_at'])): ?> · Last updated <?php echo date('M j, Y H:i', strtotime((string) $notifData['updated_at'])); ?><?php endif; ?>
      </p>
    </div>
  </div>

  <?php if (!empty($broadcastFlash)): ?>
    <div class="bf-alert bf-alert-<?php echo $broadcastFlash['type'] === 'error' ? 'error' : 'success'; ?>" role="alert">
      <i class="fa-solid <?php echo $broadcastFlash['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'; ?>"></i>
      <span><?php echo htmlspecialchars((string) $broadcastFlash['text'], ENT_QUOTES, 'UTF-8'); ?></span>
    </div>
  <?php endif; ?>

  <div class="row bf-layout">
    <div class="col-lg-7">
      <?php $broadcastEditing = true; include __DIR__ . '/broadcast_form.php'; ?>
    </div>

    <div class="col-lg-5">
      <div class="sticky-preview-wrapper">
        <div class="analytics-card-container">
          <h5 class="analytics-title"><i class="fa-solid fa-chart-column"></i> Performance</h5>
          <div class="bf-metrics">
            <div class="metric-box"><span class="metric-number"><?php echo number_format($bfViews); ?></span><span class="metric-name">Views</span></div>
            <div class="metric-box"><span class="metric-number"><?php echo number_format($bfClicks); ?></span><span class="metric-name">Clicks</span></div>
            <div class="metric-box"><span class="metric-number"><?php echo $bfCtr; ?>%</span><span class="metric-name">CTR</span></div>
            <div class="metric-box"><span class="metric-number"><?php echo $bfDismissRate; ?>%</span><span class="metric-name">Dismissed</span></div>
          </div>
          <div class="engagement-summary">
            <div class="bf-ctr-bar"><span style="width: <?php echo min(100, $bfCtr); ?>%"></span></div>
            <p class="mb-0"><?php echo number_format($bfDismissed); ?> people closed it without clicking.</p>
          </div>
        </div>

        <?php include __DIR__ . '/broadcast_preview.php'; ?>
      </div>
    </div>
  </div>
</div>

<link rel="stylesheet" href="/assets/css/admin/broadcast-form.css?v=20261122">

<?php $deferAdminDocumentClose = true; include 'footer.php'; ?>

<!-- LIVE INTERACTIVE SYNC JS -->
<script src="/assets/third-party/admin/purify.min.js"></script>
<script src="/assets/js/admin/broadcast-form.js?v=20261122b"></script>
</body>
</html>
