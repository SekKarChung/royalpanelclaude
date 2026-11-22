<?php include 'header.php'; ?>
<?php
$broadcastTemplates = [
    'maintenance' => ['Maintenance', 'fa-screwdriver-wrench', 'type-warning', [
        'title' => 'Scheduled maintenance', 'icon' => 'warning', 'priority' => 'high', 'action_text' => 'Got it', 'action_link' => '', 'days' => 3,
        'description' => '<p>We will be carrying out scheduled maintenance on <strong>[date]</strong> between <strong>[start] and [end]</strong>.</p><p>Some services may be briefly unavailable. Thank you for your patience!</p>',
    ]],
    'promotion' => ['Promotion', 'fa-tags', 'type-success', [
        'title' => 'Limited-time bonus on deposits', 'icon' => 'success', 'priority' => 'normal', 'action_text' => 'Add funds', 'action_link' => '', 'days' => 7,
        'description' => '<p>For a limited time, get an <strong>extra 10% bonus</strong> on every deposit.</p><ul><li>Applies automatically</li><li>Ends soon, so don\'t miss out</li></ul>',
    ]],
    'launch' => ['New service', 'fa-rocket', 'type-info', [
        'title' => 'New services just launched', 'icon' => 'info', 'priority' => 'normal', 'action_text' => 'View services', 'action_link' => '', 'days' => 14,
        'description' => '<p>We have added <strong>new services</strong> to the catalogue with faster delivery and better prices.</p><p>Take a look and place your first order today.</p>',
    ]],
    'update' => ['Price update', 'fa-chart-line', 'type-question', [
        'title' => 'Service price update', 'icon' => 'question', 'priority' => 'normal', 'action_text' => 'See prices', 'action_link' => '', 'days' => 7,
        'description' => '<p>Prices for some services will change on <strong>[date]</strong>. Orders placed before then keep the current price.</p>',
    ]],
    'urgent' => ['Urgent alert', 'fa-shield-halved', 'type-error', [
        'title' => 'Important security notice', 'icon' => 'error', 'priority' => 'urgent', 'action_text' => 'I understand', 'action_link' => '', 'days' => 2,
        'description' => '<p>Please <strong>never share your password or API key</strong> with anyone. Our team will never ask for it.</p>',
    ]],
];
?>

<div class="container-fluid create-broadcast-page bf-page">

  <div class="bf-topbar">
    <div>
      <a href="<?php echo site_url('admin/broadcasts'); ?>" class="bf-back"><i class="fa-solid fa-arrow-left"></i> All broadcasts</a>
      <h1 class="panel-title-premium">New broadcast</h1>
      <p class="panel-subtitle-premium">Compose a popup announcement, target it, and preview it live before publishing.</p>
    </div>
  </div>

  <?php if (!empty($broadcastFlash)): ?>
    <div class="bf-alert bf-alert-<?php echo $broadcastFlash['type'] === 'error' ? 'error' : 'success'; ?>" role="alert">
      <i class="fa-solid <?php echo $broadcastFlash['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'; ?>"></i>
      <span><?php echo htmlspecialchars((string) $broadcastFlash['text'], ENT_QUOTES, 'UTF-8'); ?></span>
    </div>
  <?php endif; ?>

  <section class="bf-templates" aria-label="Start from a template">
    <div class="bf-templates-head">
      <h2><i class="fa-solid fa-wand-magic-sparkles"></i> Start from a template</h2>
      <span>Fills in the form. You can change everything afterwards.</span>
    </div>
    <div class="bf-templates-grid">
      <?php foreach ($broadcastTemplates as $key => [$label, $glyph, $tone, $data]): ?>
        <button type="button" class="bf-template" data-template="<?php echo htmlspecialchars(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>">
          <span class="bf-template-icon <?php echo $tone; ?>"><i class="fa-solid <?php echo $glyph; ?>"></i></span>
          <span class="bf-template-name"><?php echo $label; ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="row bf-layout">
    <div class="col-lg-7">
      <?php $broadcastEditing = false; include __DIR__ . '/broadcast_form.php'; ?>
    </div>
    <div class="col-lg-5">
      <div class="sticky-preview-wrapper">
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
