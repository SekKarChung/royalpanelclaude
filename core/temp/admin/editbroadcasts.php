<?php include 'header.php'; ?>

<div class="container-fluid create-broadcast-page edit-broadcast-page">
  <div class="row">

    <!-- LEFT COLUMN: Form Inputs -->
    <div class="col-md-7">
      <div class="panel-premium-container">

        <!-- Header banner -->
        <div class="panel-premium-header">
          <h3 class="panel-title-premium">
            <i class="fa-solid fa-pen-to-square"></i> Edit Broadcast Announcement
          </h3>
          <p class="panel-subtitle-premium">Modify the existing notification details, targeting configurations, or display options.</p>
        </div>

        <div class="panel-premium-body">
          <?php $broadcastEditing = true; include __DIR__ . '/broadcast_form.php'; ?>
        </div>

      </div>
    </div>

    <!-- RIGHT COLUMN: Interactive Live Preview & Performance Stats -->
    <div class="col-md-5">
      <div class="sticky-preview-wrapper">

        <!-- Live Analytics Stats Card -->
        <?php if(isset($notifData['view_count']) || isset($notifData['click_count'])): ?>
          <div class="analytics-card-container mb-4">
            <h5 class="analytics-title"><i class="fa-solid fa-chart-column"></i> Performance Metrics</h5>
            <div class="row text-center mt-3">
              <div class="col-md-4">
                <div class="metric-box">
                  <span class="metric-number"><?php echo number_format($notifData['view_count'] ?? 0); ?></span>
                  <span class="metric-name">Views</span>
                </div>
              </div>
              <div class="col-md-4">
                <div class="metric-box">
                  <span class="metric-number"><?php echo number_format($notifData['click_count'] ?? 0); ?></span>
                  <span class="metric-name">Clicks</span>
                </div>
              </div>
              <div class="col-md-4">
                <div class="metric-box">
                  <span class="metric-number"><?php echo (($notifData['view_count'] ?? 0) > 0 ? round((($notifData['click_count'] ?? 0) / $notifData['view_count']) * 100, 1) : 0); ?>%</span>
                  <span class="metric-name">CTR</span>
                </div>
              </div>
            </div>

            <!-- Engagement Rate Summary -->
            <div class="engagement-summary mt-3">
              <p class="mb-0">
                <i class="fa-solid fa-circle-nodes"></i> Total Closed / Dismissed: <strong><?php echo number_format($notifData['dismiss_count'] ?? 0); ?></strong> times.
              </p>
            </div>
          </div>
        <?php endif; ?>

        <?php include __DIR__ . '/broadcast_preview.php'; ?>
      </div>
    </div>

  </div>
</div>

<link rel="stylesheet" href="/assets/css/admin/broadcast-form.css?v=20261112">

<?php $deferAdminDocumentClose = true; include 'footer.php'; ?>

<!-- LIVE INTERACTIVE SYNC JS -->
<script src="/assets/third-party/admin/purify.min.js"></script>
<script src="/assets/js/admin/broadcast-form.js?v=20261112"></script>
</body>
</html>
