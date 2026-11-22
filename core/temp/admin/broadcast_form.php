<?php
/**
 * Shared create/edit broadcast form.
 *
 * Expects: $broadcastEditing (bool), $pages (rows with page_get/page_name),
 * $notifData (edit mode) and optionally $broadcastOld (create mode, values
 * re-filled after a failed save).
 */
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$defaults = [
    'id' => '', 'title' => '', 'icon' => 'info', 'priority' => 'normal', 'description' => '', 'action_link' => '', 'action_text' => '',
    'isAllPage' => 1, 'allPages' => '[]', 'isAllUser' => 0, 'position' => 'center', 'animation' => 'fade', 'backdrop_style' => 'dimmed',
    'start_date' => '', 'expiry_date' => date('Y-m-d', strtotime('+7 days')), 'display_duration' => 0, 'sound_alert' => 0, 'status' => 1,
];
if ($broadcastEditing) {
    $f = array_merge($defaults, array_filter((array) ($notifData ?? []), static fn ($v) => $v !== null));
} else {
    $f = array_merge($defaults, is_array($broadcastOld ?? null) ? array_filter($broadcastOld, static fn ($v) => $v !== null) : []);
}
$f['status'] = (string) $f['status'] === '1' ? '1' : '0';
$sel = static fn (string $field, $value): string => ((string) $f[$field] === (string) $value) ? ' selected' : '';
$selectedPages = json_decode((string) $f['allPages'], true) ?: [];
$isAllPage = (string) $f['isAllPage'] === '1';
$startValue = ($f['start_date'] && strtotime((string) $f['start_date'])) ? date('Y-m-d\TH:i', strtotime((string) $f['start_date'])) : '';
$pages = is_array($pages ?? null) ? $pages : [];
$titleMax = defined('BROADCAST_TITLE_MAX') ? BROADCAST_TITLE_MAX : 120;
$iconChoices = [
    'info' => ['Info', 'fa-circle-info'], 'success' => ['Success', 'fa-circle-check'], 'warning' => ['Warning', 'fa-circle-exclamation'],
    'error' => ['Alert', 'fa-triangle-exclamation'], 'question' => ['Question', 'fa-circle-question'],
];
?>
<?php if ($broadcastEditing): ?>
<form class="form-premium-layout" action="<?php echo site_url("admin/broadcasts/edit"); ?>" method="POST" id="editBroadcastForm" name="new" novalidate>
<?php else: ?>
<form class="form-premium-layout" action="<?php echo site_url("admin/broadcasts/new"); ?>" method="POST" id="createBroadcastForm" name="new" novalidate>
<?php endif; ?>
  <input type="hidden" name="csrf_token" value="<?php echo $e($_SESSION["csrf_token"] ?? ''); ?>">
<?php if ($broadcastEditing): ?>
  <input type="hidden" name="id" value="<?php echo $e($f['id']); ?>">
<?php endif; ?>

  <div class="bf-error-summary" id="bfErrorSummary" role="alert" hidden></div>

  <!-- 1. Message -->
  <section class="form-section-card" id="bf-section-message">
    <div class="section-card-header">
      <span class="bf-step">1</span>
      <div>
        <h5>Message</h5>
        <p>What your users will read.</p>
      </div>
    </div>
    <div class="section-card-body">
      <div class="form-group-premium">
        <label class="premium-label" for="bf-title">Title <span class="required-star">*</span>
          <span class="bf-counter" data-counter-for="bf-title"><span>0</span>/<?php echo (int) $titleMax; ?></span>
        </label>
        <input type="text" class="premium-input-field" id="bf-title" name="title" value="<?php echo $e($f['title']); ?>" placeholder="e.g. Scheduled maintenance on Sunday" maxlength="<?php echo (int) $titleMax; ?>" required autocomplete="off">
        <small class="helper-text">Shown as the bold heading of the popup.</small>
      </div>

      <div class="form-group-premium">
        <span class="premium-label">Style</span>
        <div class="bf-icon-picker" role="radiogroup" aria-label="Popup style">
          <?php foreach ($iconChoices as $value => [$label, $glyph]): ?>
            <button type="button" class="bf-icon-option type-<?php echo $value; ?><?php echo (string) $f['icon'] === $value ? ' is-active' : ''; ?>" data-bf-style="<?php echo $value; ?>" role="radio" aria-checked="<?php echo (string) $f['icon'] === $value ? 'true' : 'false'; ?>">
              <i class="fa-solid <?php echo $glyph; ?>"></i><span><?php echo $label; ?></span>
            </button>
          <?php endforeach; ?>
        </div>
        <select class="premium-select-field bf-visually-hidden" name="icon" id="icon-select" aria-label="Popup style" tabindex="-1">
          <?php foreach ($iconChoices as $value => [$label]): ?>
            <option value="<?php echo $value; ?>"<?php echo $sel('icon', $value); ?>><?php echo $label; ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group-premium">
        <label class="premium-label" for="summernote">Message <span class="required-star">*</span></label>
        <textarea class="form-control" id="summernote" rows="5" name="description" placeholder="Type the announcement..."><?php echo $e($f['description']); ?></textarea>
        <small class="helper-text">Bold, italic, lists and links are kept. Scripts, images and embeds are removed when saved.</small>
      </div>
    </div>
  </section>

  <!-- 2. Call to action -->
  <section class="form-section-card" id="bf-section-action">
    <div class="section-card-header">
      <span class="bf-step">2</span>
      <div>
        <h5>Call to action <span class="optional-tag">Optional</span></h5>
        <p>Send people somewhere when they press the main button.</p>
      </div>
    </div>
    <div class="section-card-body">
      <div class="row">
        <div class="col-md-7">
          <div class="form-group-premium">
            <label class="premium-label" for="action-link-input">Button link</label>
            <input type="url" class="premium-input-field" name="action_link" id="action-link-input" value="<?php echo $e($f['action_link']); ?>" placeholder="https://example.com/offer" inputmode="url">
            <small class="helper-text">Must start with http:// or https://. Leave empty for an acknowledge-only button.</small>
          </div>
        </div>
        <div class="col-md-5">
          <div class="form-group-premium">
            <label class="premium-label" for="action-text-input">Button text
              <span class="bf-counter" data-counter-for="action-text-input"><span>0</span>/30</span>
            </label>
            <input type="text" class="premium-input-field" name="action_text" id="action-text-input" value="<?php echo $e($f['action_text']); ?>" placeholder="PROCEED" maxlength="30">
            <div class="bf-suggestions" data-target="action-text-input">
              <?php foreach (['Learn more', 'Shop now', 'Got it', 'View details'] as $suggestion): ?>
                <button type="button" class="bf-suggestion"><?php echo $suggestion; ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 3. Audience -->
  <section class="form-section-card" id="bf-section-audience">
    <div class="section-card-header">
      <span class="bf-step">3</span>
      <div>
        <h5>Audience &amp; pages</h5>
        <p>Who sees it, and where.</p>
      </div>
    </div>
    <div class="section-card-body">
      <span class="premium-label">Who should see it?</span>
      <div class="bf-choice-grid">
        <label class="custom-radio-container">
          <input type="radio" name="isAllUser" value="0"<?php echo (string) $f['isAllUser'] !== '1' ? ' checked' : ''; ?>>
          <span class="radio-mark"></span>
          <div class="radio-text-wrapper">
            <span class="radio-title-text"><i class="fa-solid fa-users"></i> Everyone</span>
            <span class="radio-desc-text">Guests and logged-in members.</span>
          </div>
        </label>
        <label class="custom-radio-container">
          <input type="radio" name="isAllUser" value="1"<?php echo (string) $f['isAllUser'] === '1' ? ' checked' : ''; ?>>
          <span class="radio-mark"></span>
          <div class="radio-text-wrapper">
            <span class="radio-title-text"><i class="fa-solid fa-user-lock"></i> Members only</span>
            <span class="radio-desc-text">Only signed-in client accounts.</span>
          </div>
        </label>
      </div>

      <div class="audience-box-container mt-3">
        <label class="bf-switch">
          <input type="checkbox" id="isAllPage" name="isAllPage" value="1"<?php echo $isAllPage ? ' checked' : ''; ?>>
          <span class="bf-switch-track" aria-hidden="true"></span>
          <span class="bf-switch-text"><strong>Show on every page</strong><small>Turn off to choose specific pages.</small></span>
        </label>

        <div class="form-group-premium mt-3 mb-0" id="allPages"<?php echo $isAllPage ? ' style="display:none;"' : ''; ?>>
          <div class="bf-pages-head">
            <label class="premium-label mb-0">Target pages <span class="bf-pages-count" id="bfPagesCount"></span></label>
            <div class="bf-pages-tools">
              <button type="button" class="bf-link" data-pages="all">Select all</button>
              <button type="button" class="bf-link" data-pages="none">Clear</button>
            </div>
          </div>
          <?php if (count($pages) > 6): ?>
            <input type="search" class="premium-input-field bf-pages-search" id="bfPagesSearch" placeholder="Filter pages..." aria-label="Filter pages">
          <?php endif; ?>
          <div class="pages-list-container">
            <?php if (!$pages): ?>
              <p class="helper-text m-0">No pages found. Create pages under Appearance › Pages first.</p>
            <?php endif; ?>
            <?php foreach ($pages as $page): ?>
              <div class="pages-list-item" data-page-name="<?php echo $e(mb_strtolower((string) ($page['page_name'] ?? ''))); ?>">
                <label class="custom-checkbox-container label-small">
                  <input type="checkbox" name="allPages[]" value="<?php echo $e($page['page_get']); ?>"<?php echo in_array((string) $page['page_get'], array_map('strval', $selectedPages), true) ? ' checked' : ''; ?>>
                  <span class="checkmark-box"></span>
                  <span class="checkbox-label-text"><?php echo $e($page['page_name']); ?> <code><?php echo $e($page['page_get']); ?></code></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 4. Appearance -->
  <section class="form-section-card" id="bf-section-appearance">
    <div class="section-card-header">
      <span class="bf-step">4</span>
      <div>
        <h5>Appearance &amp; behaviour</h5>
        <p>How the popup enters, where it sits and how it closes.</p>
      </div>
    </div>
    <div class="section-card-body">
      <div class="row">
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="priority-select">Priority</label>
            <select class="premium-select-field" name="priority" id="priority-select" required>
              <option value="low"<?php echo $sel('priority', 'low'); ?>>Low</option>
              <option value="normal"<?php echo $sel('priority', 'normal'); ?>>Normal</option>
              <option value="high"<?php echo $sel('priority', 'high'); ?>>High (shown first)</option>
              <option value="urgent"<?php echo $sel('priority', 'urgent'); ?>>Urgent (cannot be dismissed)</option>
            </select>
            <small class="helper-text" id="bfPriorityHint">Higher priority broadcasts are shown before others.</small>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="position-select">Position</label>
            <select class="premium-select-field" name="position" id="position-select">
              <option value="center"<?php echo $sel('position', 'center'); ?>>Center</option>
              <option value="top"<?php echo $sel('position', 'top'); ?>>Top</option>
              <option value="top-right"<?php echo $sel('position', 'top-right'); ?>>Top right</option>
              <option value="top-left"<?php echo $sel('position', 'top-left'); ?>>Top left</option>
              <option value="bottom-right"<?php echo $sel('position', 'bottom-right'); ?>>Bottom right</option>
            </select>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="animation-select">Entrance animation</label>
            <select class="premium-select-field" name="animation" id="animation-select">
              <option value="fade"<?php echo $sel('animation', 'fade'); ?>>Fade</option>
              <option value="slide"<?php echo $sel('animation', 'slide'); ?>>Slide in</option>
              <option value="zoom"<?php echo $sel('animation', 'zoom'); ?>>Zoom in</option>
              <option value="bounce"<?php echo $sel('animation', 'bounce'); ?>>Bounce in</option>
            </select>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="backdrop-select">Backdrop</label>
            <select class="premium-select-field" name="backdrop_style" id="backdrop-select">
              <option value="dimmed"<?php echo $sel('backdrop_style', 'dimmed'); ?>>Dimmed</option>
              <option value="transparent"<?php echo $sel('backdrop_style', 'transparent'); ?>>Blurred</option>
              <option value="none"<?php echo $sel('backdrop_style', 'none'); ?>>None (page stays visible)</option>
            </select>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="duration-select">Auto-close</label>
            <select class="premium-select-field" name="display_duration" id="duration-select">
              <option value="0"<?php echo $sel('display_duration', 0); ?>>Never (user closes it)</option>
              <?php foreach ([3, 5, 10, 15, 30, 60] as $seconds): ?>
                <option value="<?php echo $seconds; ?>"<?php echo $sel('display_duration', $seconds); ?>>After <?php echo $seconds; ?> seconds</option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium bf-inline-toggle">
            <label class="bf-switch">
              <input type="checkbox" name="sound_alert" id="sound-alert-input" value="1"<?php echo (string) $f['sound_alert'] === '1' ? ' checked' : ''; ?>>
              <span class="bf-switch-track" aria-hidden="true"></span>
              <span class="bf-switch-text"><strong><i class="fa-solid fa-volume-high"></i> Play a chime</strong><small>Short sound when it appears (if the browser allows).</small></span>
            </label>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 5. Schedule -->
  <section class="form-section-card" id="bf-section-schedule">
    <div class="section-card-header">
      <span class="bf-step">5</span>
      <div>
        <h5>Schedule &amp; status</h5>
        <p>When it goes live and when it stops.</p>
      </div>
    </div>
    <div class="section-card-body">
      <div class="row">
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="start-date-input">Start <span class="optional-tag">Optional</span></label>
            <input type="datetime-local" class="premium-input-field" id="start-date-input" name="start_date" value="<?php echo $e($startValue); ?>">
            <small class="helper-text">Empty = goes live as soon as it is saved.</small>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium">
            <label class="premium-label" for="expiry-date-input">Expires after <span class="required-star">*</span></label>
            <input type="date" class="premium-input-field" id="expiry-date-input" name="expiry_date" value="<?php echo $e($f['expiry_date']); ?>" min="<?php echo date('Y-m-d'); ?>" required>
            <div class="bf-suggestions" id="bfExpiryPresets">
              <button type="button" class="bf-suggestion" data-days="1">1 day</button>
              <button type="button" class="bf-suggestion" data-days="7">1 week</button>
              <button type="button" class="bf-suggestion" data-days="30">30 days</button>
              <button type="button" class="bf-suggestion" data-days="90">90 days</button>
            </div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="form-group-premium mb-0">
            <label class="premium-label" for="status-select">Status</label>
            <select class="premium-select-field" name="status" id="status-select" required>
              <option value="1"<?php echo $sel('status', 1); ?>>Active</option>
              <option value="0"<?php echo $sel('status', 0); ?>>Paused (draft)</option>
            </select>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Actions -->
  <div class="action-footer-buttons">
    <a href="<?php echo site_url('admin/broadcasts'); ?>" class="btn-cancel-premium">Cancel</a>
    <div class="bf-action-group">
      <!-- Primary button comes first in the DOM so pressing Enter publishes; CSS shows it on the right. -->
      <button type="submit" name="save_mode" value="publish" class="btn-submit-premium">
<?php if ($broadcastEditing): ?>
        <i class="fa-solid fa-check"></i> Save changes
<?php else: ?>
        <i class="fa-solid fa-paper-plane"></i> Publish broadcast
<?php endif; ?>
      </button>
      <button type="submit" name="save_mode" value="draft" class="btn-cancel-premium bf-btn-draft">
        <i class="fa-regular fa-floppy-disk"></i> <?php echo $broadcastEditing ? 'Save &amp; pause' : 'Save as draft'; ?>
      </button>
    </div>
  </div>
</form>
