<?php include 'header.php'; ?>

<div class="container-fluid create-broadcast-page">
  <div class="row">

    <!-- LEFT COLUMN: Form Inputs -->
    <div class="col-md-7">
      <div class="panel-premium-container">

        <!-- Header banner -->
        <div class="panel-premium-header">
          <h3 class="panel-title-premium">
            <i class="fa-solid fa-circle-plus"></i> Create Broadcast Announcement
          </h3>
          <p class="panel-subtitle-premium">Compose a new visual notification and target it to specific pages or users.</p>
        </div>

        <div class="panel-premium-body">
          <?php $broadcastEditing = false; include __DIR__ . '/broadcast_form.php'; ?>
        </div>

      </div>
    </div>

    <!-- RIGHT COLUMN: Interactive Live Preview -->
    <div class="col-md-5">
      <div class="sticky-preview-wrapper">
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
