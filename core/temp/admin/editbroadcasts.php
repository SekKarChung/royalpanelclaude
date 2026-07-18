<?php include 'header.php'; ?>

<div class="container-fluid create-broadcast-page">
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
          <form class="form-premium-layout" action="<?php echo site_url("admin/broadcasts/edit"); ?>" method="POST" id="editBroadcastForm" name="new">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ''; ?>">

            <input type="hidden" name="id" value="<?php echo $notifData['id']; ?>">

            <!-- SECTION 1: Content & Details -->
            <div class="form-section-card">
              <div class="section-card-header">
                <h5><i class="fa-solid fa-pen-nib"></i> 1. Content & Styling</h5>
              </div>
              <div class="section-card-body">
                <!-- Title -->
                <div class="form-group-premium">
                  <label class="premium-label">Notification Title <span class="required-star">*</span></label>
                  <input type="text" class="premium-input-field" name="title" value="<?php echo htmlspecialchars($notifData['title']); ?>" placeholder="e.g., Scheduled Database Maintenance" required>
                  <small class="helper-text">Appears as the main bold heading in the announcement popup.</small>
                </div>

                <div class="row">
                  <!-- Icon selection -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Icon Theme Type</label>
                      <select class="premium-select-field" name="icon" id="icon-select" required>
                        <option value="success" <?php echo ($notifData['icon'] == 'success') ? 'selected' : ''; ?>>✓ Success (Green Check)</option>
                        <option value="error" <?php echo ($notifData['icon'] == 'error') ? 'selected' : ''; ?>>✗ Error (Red Cross)</option>
                        <option value="warning" <?php echo ($notifData['icon'] == 'warning') ? 'selected' : ''; ?>>⚠ Warning (Orange Triangle)</option>
                        <option value="info" <?php echo ($notifData['icon'] == 'info' || empty($notifData['icon'])) ? 'selected' : ''; ?>>🛈 Info (Cyan)</option>
                        <option value="question" <?php echo ($notifData['icon'] == 'question') ? 'selected' : ''; ?>>? Question (Yellow Mark)</option>
                      </select>
                    </div>
                  </div>
                  <!-- Priority selection -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Priority Level <span class="required-star">*</span></label>
                      <select class="premium-select-field" name="priority" id="priority-select" required>
                        <option value="low" <?php echo (isset($notifData['priority']) && $notifData['priority'] == 'low') ? 'selected' : ''; ?>>Low Priority</option>
                        <option value="normal" <?php echo (!isset($notifData['priority']) || $notifData['priority'] == 'normal') ? 'selected' : ''; ?>>Normal Priority</option>
                        <option value="high" <?php echo (isset($notifData['priority']) && $notifData['priority'] == 'high') ? 'selected' : ''; ?>>High Priority</option>
                        <option value="urgent" <?php echo (isset($notifData['priority']) && $notifData['priority'] == 'urgent') ? 'selected' : ''; ?>>Urgent (Non-dismissible)</option>
                      </select>
                    </div>
                  </div>
                </div>

                <!-- Description -->
                <div class="form-group-premium">
                  <label class="premium-label">Description / Message Content</label>
                  <textarea class="form-control" id="summernote" rows="5" name="description" placeholder="Type notification text..." required><?php echo htmlspecialchars($notifData['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                  <small class="helper-text">Detailed message content shown to users. HTML formatting is supported.</small>
                </div>

                <div class="row">
                  <!-- Action Link -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Button Action Link <span class="optional-tag">(Optional)</span></label>
                      <input type="url" class="premium-input-field" name="action_link" id="action-link-input" value="<?php echo htmlspecialchars($notifData['action_link']); ?>" placeholder="https://example.com/action">
                      <small class="helper-text">Redirect destination when user clicks the button.</small>
                    </div>
                  </div>
                  <!-- Action Button Text -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Button Display Text <span class="optional-tag">(Optional)</span></label>
                      <input type="text" class="premium-input-field" name="action_text" id="action-text-input" value="<?php echo htmlspecialchars($notifData['action_text']); ?>" placeholder="e.g., Learn More" maxlength="30">
                      <small class="helper-text">Defaults to "PROCEED" if left blank.</small>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- SECTION 2: Target & Audience -->
            <div class="form-section-card mt-4">
              <div class="section-card-header">
                <h5><i class="fa-solid fa-users-viewfinder"></i> 2. Target Audience & Scope</h5>
              </div>
              <div class="section-card-body">
                <!-- Page Target Setting -->
                <div class="audience-box-container">
                  <div class="premium-checkbox-wrapper">
                    <label class="custom-checkbox-container">
                      <input type="checkbox" id="isAllPage" name="isAllPage" value="1" <?php echo ($notifData['isAllPage'] == 1) ? 'checked' : ''; ?>>
                      <span class="checkmark-box"></span>
                      <span class="checkbox-label-text"><i class="fa-solid fa-globe"></i> Display on All Pages</span>
                    </label>
                    <small class="checkbox-help-text">Uncheck this if you only want to display this alert on specific selected pages.</small>
                  </div>

                  <!-- Specific Pages Selection -->
                  <div class="form-group-premium mt-3" id="allPages" <?php echo ($notifData['isAllPage'] == 1) ? 'style="display:none;"' : ''; ?>>
                    <label class="premium-label">Select Target Pages</label>
                    <div class="pages-list-container">
                      <?php
                        $selectedPages = json_decode($notifData['allPages'], true) ?: [];
                        foreach($pages as $page):
                          $checked = in_array($page['page_get'], $selectedPages) ? 'checked' : '';
                      ?>
                        <div class="pages-list-item">
                          <label class="custom-checkbox-container label-small">
                            <input type="checkbox" name="allPages[]" value="<?php echo $page['page_get']; ?>" <?php echo $checked; ?>>
                            <span class="checkmark-box"></span>
                            <span class="checkbox-label-text"><?php echo htmlspecialchars($page['page_name']); ?></span>
                          </label>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>

                <!-- Target Audience Radio Button Group -->
                <div class="audience-box-container mt-4">
                  <label class="premium-label">Target Users</label>
                  <div class="row">
                    <div class="col-md-6">
                      <label class="custom-radio-container">
                        <input type="radio" name="isAllUser" value="0" <?php echo ($notifData['isAllUser'] == 0) ? 'checked' : ''; ?>>
                        <span class="radio-mark"></span>
                        <div class="radio-text-wrapper">
                          <span class="radio-title-text"><i class="fa-solid fa-users"></i> All Visitors</span>
                          <span class="radio-desc-text">Visible to guests and logged-in members.</span>
                        </div>
                      </label>
                    </div>
                    <div class="col-md-6">
                      <label class="custom-radio-container">
                        <input type="radio" name="isAllUser" value="1" <?php echo ($notifData['isAllUser'] == 1) ? 'checked' : ''; ?>>
                        <span class="radio-mark"></span>
                        <div class="radio-text-wrapper">
                          <span class="radio-title-text"><i class="fa-solid fa-user-lock"></i> Members Only</span>
                          <span class="radio-desc-text">Visible to authenticated client accounts only.</span>
                        </div>
                      </label>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- SECTION 3: Controls & Timing -->
            <div class="form-section-card mt-4">
              <div class="section-card-header">
                <h5><i class="fa-solid fa-sliders"></i> 3. Display Controls & Schedule</h5>
              </div>
              <div class="section-card-body">
                <div class="row">
                  <!-- Position -->
                  <div class="col-md-4">
                    <div class="form-group-premium">
                      <label class="premium-label">Popup Position</label>
                      <select class="premium-select-field" name="position" id="position-select">
                        <option value="center" <?php echo (!isset($notifData['position']) || $notifData['position'] == 'center') ? 'selected' : ''; ?>>Center (Default)</option>
                        <option value="top" <?php echo (isset($notifData['position']) && $notifData['position'] == 'top') ? 'selected' : ''; ?>>Top</option>
                        <option value="top-right" <?php echo (isset($notifData['position']) && $notifData['position'] == 'top-right') ? 'selected' : ''; ?>>Top Right</option>
                        <option value="top-left" <?php echo (isset($notifData['position']) && $notifData['position'] == 'top-left') ? 'selected' : ''; ?>>Top Left</option>
                        <option value="bottom-right" <?php echo (isset($notifData['position']) && $notifData['position'] == 'bottom-right') ? 'selected' : ''; ?>>Bottom Right</option>
                      </select>
                    </div>
                  </div>
                  <!-- Animation -->
                  <div class="col-md-4">
                    <div class="form-group-premium">
                      <label class="premium-label">Entrance Animation</label>
                      <select class="premium-select-field" name="animation" id="animation-select">
                        <option value="fade" <?php echo (!isset($notifData['animation']) || $notifData['animation'] == 'fade') ? 'selected' : ''; ?>>Fade (Default)</option>
                        <option value="slide" <?php echo (isset($notifData['animation']) && $notifData['animation'] == 'slide') ? 'selected' : ''; ?>>Slide In</option>
                        <option value="zoom" <?php echo (isset($notifData['animation']) && $notifData['animation'] == 'zoom') ? 'selected' : ''; ?>>Zoom In</option>
                        <option value="bounce" <?php echo (isset($notifData['animation']) && $notifData['animation'] == 'bounce') ? 'selected' : ''; ?>>Bounce In</option>
                      </select>
                    </div>
                  </div>
                  <!-- Backdrop Style -->
                  <div class="col-md-4">
                    <div class="form-group-premium">
                      <label class="premium-label">Backdrop overlay</label>
                      <select class="premium-select-field" name="backdrop_style" id="backdrop-select">
                        <option value="dimmed" <?php echo (!isset($notifData['backdrop_style']) || $notifData['backdrop_style'] == 'dimmed') ? 'selected' : ''; ?>>Dimmed Dark</option>
                        <option value="transparent" <?php echo (isset($notifData['backdrop_style']) && $notifData['backdrop_style'] == 'transparent') ? 'selected' : ''; ?>>Transparent Blur</option>
                        <option value="none" <?php echo (isset($notifData['backdrop_style']) && $notifData['backdrop_style'] == 'none') ? 'selected' : ''; ?>>No Backdrop</option>
                      </select>
                    </div>
                  </div>
                </div>

                <div class="row">
                  <!-- Start Date -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Start Date & Time <span class="optional-tag">(Optional)</span></label>
                      <input type="datetime-local" class="premium-input-field" name="start_date" value="<?php echo (isset($notifData['start_date']) && $notifData['start_date'] ? date('Y-m-d\TH:i', strtotime($notifData['start_date'])) : ''); ?>">
                      <small class="helper-text">Leave empty to activate immediately.</small>
                    </div>
                  </div>
                  <!-- Expiry Date -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Expiry Date <span class="required-star">*</span></label>
                      <input type="date" class="premium-input-field" name="expiry_date" value="<?php echo $notifData['expiry_date']; ?>" required>
                      <small class="helper-text">The popup will auto-hide after this date.</small>
                    </div>
                  </div>
                </div>

                <div class="row align-items-center">
                  <!-- Auto-Dismiss -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Auto-Dismiss Timer</label>
                      <select class="premium-select-field" name="display_duration">
                        <option value="0" <?php echo (!isset($notifData['display_duration']) || $notifData['display_duration'] == 0) ? 'selected' : ''; ?>>Manual Close Only</option>
                        <option value="3" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 3) ? 'selected' : ''; ?>>3 Seconds</option>
                        <option value="5" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 5) ? 'selected' : ''; ?>>5 Seconds</option>
                        <option value="10" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 10) ? 'selected' : ''; ?>>10 Seconds</option>
                        <option value="15" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 15) ? 'selected' : ''; ?>>15 Seconds</option>
                        <option value="30" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 30) ? 'selected' : ''; ?>>30 Seconds</option>
                      </select>
                    </div>
                  </div>
                  <!-- Sound Alert & Status -->
                  <div class="col-md-6">
                    <div class="form-group-premium pt-3">
                      <label class="custom-checkbox-container">
                        <input type="checkbox" name="sound_alert" value="1" <?php echo (isset($notifData['sound_alert']) && $notifData['sound_alert'] == 1) ? 'checked' : ''; ?>>
                        <span class="checkmark-box"></span>
                        <span class="checkbox-label-text"><i class="fa-solid fa-volume-high"></i> Play Sound Alert</span>
                      </label>
                    </div>
                  </div>
                </div>

                <div class="row mt-2">
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Initial Status</label>
                      <select class="premium-select-field" name="status" required>
                        <option value="1" <?php echo ($notifData['status'] == 1) ? 'selected' : ''; ?>>✓ Active (Visible immediately)</option>
                        <option value="0" <?php echo ($notifData['status'] == 0) ? 'selected' : ''; ?>>✗ Inactive (Hidden / Draft)</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- ACTION BUTTONS -->
            <div class="action-footer-buttons mt-4">
              <a href="<?php echo site_url('admin/broadcasts'); ?>" class="btn-cancel-premium">
                <i class="fa-solid fa-xmark"></i> Cancel
              </a>
              <button type="submit" class="btn-submit-premium">
                <i class="fa-solid fa-save"></i> Update Broadcast
              </button>
            </div>

          </form>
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
                  <span class="metric-number"><?php echo ($notifData['view_count'] > 0 ? round(($notifData['click_count'] / $notifData['view_count']) * 100, 1) : 0); ?>%</span>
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

        <div class="preview-card-banner">
          <h5><i class="fa-solid fa-display"></i> Interactive Live Preview</h5>
          <p>This is a live simulation of the Cyberpunk announcement shown to your users.</p>
        </div>

        <!-- Simulated Screen Viewport -->
        <div class="simulated-viewport-backdrop" id="viewport-backdrop">

          <!-- Cyberpunk SweetAlert2 Popup Replica -->
          <div class="preview-cyberpunk-popup" id="preview-popup">
            <div class="preview-cyberpunk-wrapper">

              <!-- Corner Accents -->
              <div class="preview-corner-accent top-left"></div>
              <div class="preview-corner-accent top-right"></div>
              <div class="preview-corner-accent bottom-left"></div>
              <div class="preview-corner-accent bottom-right"></div>

              <!-- Glow Effect -->
              <div class="preview-glow-effect"></div>

              <!-- Icon -->
              <div class="preview-icon-container" id="preview-icon-box">
                <i class="fa-solid fa-circle-info preview-icon-info" id="preview-icon-graphic"></i>
              </div>

              <!-- Title -->
              <h2 class="preview-title" id="preview-title-text">ANNOUNCEMENT</h2>

              <!-- Divider -->
              <div class="preview-divider"></div>

              <!-- Description -->
              <div class="preview-description" id="preview-desc-body">
                Enter your description text in the editor on the left to see it render here.
              </div>

              <!-- Actions Buttons -->
              <div class="preview-actions">
                <button type="button" class="preview-btn-confirm" id="preview-confirm-btn-el">PROCEED</button>
                <button type="button" class="preview-btn-cancel" id="preview-cancel-btn-el">DISMISS</button>
              </div>

            </div>
          </div>

        </div>
      </div>
    </div>

  </div>
</div>

<style>
/* ==========================================================================
   PREMIUM STYLING FOR EDIT BROADCAST PAGE WITH SIDE-BY-SIDE PREVIEW
   ========================================================================== */

.create-broadcast-page {
    background: #f8fafc;
    border-radius: 16px;
    padding: 8px;
}

.panel-premium-container {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.01);
    overflow: hidden;
}
.panel-premium-header {
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    padding: 24px;
    color: #ffffff;
}
.panel-title-premium {
    margin: 0 0 6px 0;
    font-size: 20px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 10px;
}
.panel-subtitle-premium {
    margin: 0;
    font-size: 13px;
    opacity: 0.9;
}
.panel-premium-body {
    padding: 24px;
}

/* Sections Inside Form */
.form-section-card {
    background: #ffffff;
    border: 1px solid #f1f5f9;
    border-radius: 12px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.01);
}
.section-card-header {
    background: #f8fafc;
    border-bottom: 1px solid #f1f5f9;
    padding: 14px 18px;
    border-radius: 12px 12px 0 0;
}
.section-card-header h5 {
    margin: 0;
    font-size: 14.5px;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}
.section-card-body {
    padding: 20px;
}

/* Premium Form Elements */
.form-group-premium {
    margin-bottom: 20px;
}
.premium-label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 8px;
}
.required-star {
    color: #ef4444;
}
.optional-tag {
    font-size: 11px;
    color: #94a3b8;
    font-weight: 500;
}
.premium-input-field, .premium-select-field {
    width: 100%;
    height: 46px;
    padding: 10px 14px;
    background: #ffffff;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    font-size: 13.5px;
    color: #334155;
    font-weight: 500;
    transition: all 0.25s;
    outline: none;
}
.premium-input-field:focus, .premium-select-field:focus {
    border-color: #0284c7;
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.1);
}
.helper-text {
    display: block;
    margin-top: 5px;
    font-size: 11.5px;
    color: #64748b;
}

/* Checkbox Restyling */
.custom-checkbox-container {
    display: inline-flex;
    align-items: center;
    position: relative;
    cursor: pointer;
    user-select: none;
    margin: 0;
}
.custom-checkbox-container input {
    position: absolute;
    opacity: 0;
    cursor: pointer;
    height: 0;
    width: 0;
}
.checkmark-box {
    height: 20px;
    width: 20px;
    background-color: #ffffff;
    border: 2px solid #cbd5e1;
    border-radius: 6px;
    display: inline-block;
    margin-right: 10px;
    position: relative;
    transition: all 0.2s;
    flex-shrink: 0;
}
.custom-checkbox-container:hover input ~ .checkmark-box {
    border-color: #94a3b8;
}
.custom-checkbox-container input:checked ~ .checkmark-box {
    background-color: #0284c7;
    border-color: #0284c7;
}
.checkmark-box:after {
    content: "";
    position: absolute;
    display: none;
    left: 6px;
    top: 2px;
    width: 5px;
    height: 10px;
    border: solid white;
    border-width: 0 2px 2px 0;
    transform: rotate(45deg);
}
.custom-checkbox-container input:checked ~ .checkmark-box:after {
    display: block;
}
.checkbox-label-text {
    font-size: 13.5px;
    font-weight: 600;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 6px;
}
.checkbox-help-text {
    display: block;
    margin-left: 30px;
    font-size: 11.5px;
    color: #64748b;
    margin-top: 4px;
}

/* Specific Page Picker List */
.pages-list-container {
    max-height: 200px;
    overflow-y: auto;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    padding: 8px;
    background: #fafafa;
}
.pages-list-item {
    padding: 8px;
    border-bottom: 1px solid #f1f5f9;
}
.pages-list-item:last-child {
    border-bottom: none;
}
.label-small .checkbox-label-text {
    font-size: 12.5px;
    font-weight: 500;
}

/* Custom Radio Restyling */
.custom-radio-container {
    display: flex;
    align-items: flex-start;
    position: relative;
    cursor: pointer;
    user-select: none;
    background: #ffffff;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    transition: all 0.25s;
    margin: 0;
}
.custom-radio-container input {
    position: absolute;
    opacity: 0;
    cursor: pointer;
}
.radio-mark {
    height: 20px;
    width: 20px;
    background-color: #ffffff;
    border: 2px solid #cbd5e1;
    border-radius: 50%;
    margin-right: 12px;
    position: relative;
    flex-shrink: 0;
    margin-top: 2px;
    transition: all 0.2s;
}
.custom-radio-container:hover input ~ .radio-mark {
    border-color: #94a3b8;
}
.custom-radio-container input:checked ~ .radio-mark {
    border-color: #0284c7;
    background-color: #0284c7;
}
.radio-mark:after {
    content: "";
    position: absolute;
    display: none;
    left: 6px;
    top: 6px;
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: white;
}
.custom-radio-container input:checked ~ .radio-mark:after {
    display: block;
}
.radio-text-wrapper {
    display: flex;
    flex-direction: column;
}
.radio-title-text {
    font-size: 13.5px;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 6px;
}
.radio-desc-text {
    font-size: 11.5px;
    color: #64748b;
    margin-top: 4px;
}
.custom-radio-container input:checked + .radio-mark + .radio-text-wrapper .radio-title-text {
    color: #0284c7;
}
.custom-radio-container input:checked {
    border-color: #0284c7;
}

/* Action buttons footer */
.action-footer-buttons {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    border-top: 1px solid #f1f5f9;
    padding-top: 20px;
}
.btn-cancel-premium {
    padding: 12px 24px;
    border-radius: 10px;
    border: 2px solid #cbd5e1;
    color: #475569;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none !important;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #ffffff;
    transition: all 0.2s;
}
.btn-cancel-premium:hover {
    background: #f8fafc;
    color: #1e293b;
    border-color: #94a3b8;
}
.btn-submit-premium {
    padding: 12px 26px;
    border-radius: 10px;
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    color: #ffffff;
    border: none;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(2, 132, 199, 0.3);
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-submit-premium:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(2, 132, 199, 0.45);
}

/* ==========================================
   LIVE PREVIEW SYSTEM STYLE BLOCK (CYBERPUNK)
   ========================================== */

.sticky-preview-wrapper {
    position: sticky;
    top: 80px;
    background: #0d1117;
    border: 1px solid #21262d;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
}
.preview-card-banner {
    border-bottom: 1px solid #21262d;
    padding-bottom: 14px;
    margin-bottom: 18px;
}
.preview-card-banner h5 {
    margin: 0 0 4px 0;
    font-size: 15px;
    font-weight: 700;
    color: #58a6ff;
    display: flex;
    align-items: center;
    gap: 8px;
}
.preview-card-banner p {
    margin: 0;
    font-size: 11.5px;
    color: #8b949e;
}

/* Analytics Stats Card on Edit Page */
.analytics-card-container {
    background: #161b22;
    border: 1px solid #30363d;
    border-radius: 10px;
    padding: 16px;
}
.analytics-title {
    margin: 0;
    font-size: 13px;
    font-weight: 700;
    color: #c9d1d9;
    border-bottom: 1px solid #21262d;
    padding-bottom: 8px;
}
.metric-box {
    background: #0d1117;
    border: 1px solid #21262d;
    border-radius: 8px;
    padding: 12px 6px;
}
.metric-number {
    display: block;
    font-size: 18px;
    font-weight: 700;
    color: #58a6ff;
}
.metric-name {
    font-size: 11px;
    color: #8b949e;
    font-weight: 500;
    text-transform: uppercase;
}
.engagement-summary {
    background: #0d1117;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 12px;
    color: #8b949e;
}
.engagement-summary strong {
    color: #c9d1d9;
}

/* Screen Backdrop Preview Simulator */
.simulated-viewport-backdrop {
    height: 440px;
    background: #020204;
    border-radius: 10px;
    border: 2px solid #30363d;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.3s;
}

/* Backdrop classes */
.sim-backdrop-dimmed {
    background-color: rgba(2, 2, 4, 0.75) !important;
}
.sim-backdrop-transparent {
    background-color: rgba(2, 2, 4, 0.3) !important;
    background-image: radial-gradient(rgba(255, 255, 255, 0.15) 1px, transparent 1px);
    background-size: 16px 16px;
}
.sim-backdrop-none {
    background-color: #0d1117 !important;
}

/* SweetAlert Cyberpunk Popup Mock */
.preview-cyberpunk-popup {
    background: rgba(10, 10, 10, 0.75);
    backdrop-filter: blur(15px);
    -webkit-backdrop-filter: blur(15px);
    border: 2px solid #FCEE0A;
    box-shadow: 0 0 25px rgba(252, 238, 10, 0.25);
    width: 92%;
    max-width: 380px;
    position: absolute;
    overflow: visible;
    transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
    clip-path: polygon(
        0 0,
        calc(100% - 15px) 0,
        100% 15px,
        100% 100%,
        15px 100%,
        0 calc(100% - 15px)
    );
}

/* Position Classes for Mock Viewport */
.pos-center { top: 50%; left: 50%; transform: translate(-50%, -50%); }
.pos-top { top: 20px; left: 50%; transform: translateX(-50%); }
.pos-top-right { top: 20px; right: 15px; transform: none; }
.pos-top-left { top: 20px; left: 15px; transform: none; }
.pos-bottom-right { bottom: 20px; right: 15px; transform: none; }

.preview-cyberpunk-wrapper {
    position: relative;
    padding: 28px 20px 20px;
}
.preview-corner-accent {
    position: absolute;
    width: 14px;
    height: 14px;
    border: 2px solid #FCEE0A;
}
.preview-corner-accent.top-left { top: -2px; left: -2px; border-right: none; border-bottom: none; }
.preview-corner-accent.top-right { top: -2px; right: -2px; border-left: none; border-bottom: none; }
.preview-corner-accent.bottom-left { bottom: -2px; left: -2px; border-right: none; border-top: none; }
.preview-corner-accent.bottom-right { bottom: -2px; right: -2px; border-left: none; border-top: none; }

.preview-glow-effect {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 50px;
    background: radial-gradient(ellipse at top, rgba(252, 238, 10, 0.12) 0%, transparent 70%);
    pointer-events: none;
}

/* Icon classes */
.preview-icon-container {
    display: flex;
    justify-content: center;
    margin-bottom: 15px;
}
.preview-icon-container i {
    font-size: 40px;
}
.preview-icon-success { color: #00FF9F; filter: drop-shadow(0 0 10px #00FF9F); }
.preview-icon-error { color: #FF0055; filter: drop-shadow(0 0 10px #FF0055); }
.preview-icon-warning { color: #FFB800; filter: drop-shadow(0 0 10px #FFB800); }
.preview-icon-info { color: #00F0FF; filter: drop-shadow(0 0 10px #00F0FF); }
.preview-icon-question { color: #FCEE0A; filter: drop-shadow(0 0 10px #FCEE0A); }

/* Title & Description */
.preview-title {
    font-size: 16px !important;
    font-weight: 700 !important;
    color: #FCEE0A !important;
    text-transform: uppercase !important;
    letter-spacing: 2px !important;
    margin: 0 0 10px 0 !important;
    text-align: center !important;
    text-shadow: 1px 1px 0px #FF0055, -1px -1px 0px #00F0FF !important;
}
.preview-divider {
    width: 60px;
    height: 2px;
    background: linear-gradient(90deg, transparent, #FCEE0A, transparent);
    margin: 10px auto 14px;
}
.preview-description {
    font-size: 12px !important;
    color: #e2e8f0 !important;
    line-height: 1.6 !important;
    text-align: center !important;
    margin-bottom: 16px !important;
    max-height: 100px;
    overflow-y: auto;
}

/* Confirm and Cancel Buttons inside Cyberpunk Popup Mock */
.preview-actions {
    display: flex;
    gap: 8px;
    justify-content: center;
}
.preview-btn-confirm {
    background: transparent;
    color: #FCEE0A;
    border: 2.2px solid #FCEE0A;
    padding: 6px 16px;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    cursor: pointer;
    transition: all 0.2s;
    clip-path: polygon(6px 0, 100% 0, 100% calc(100% - 6px), calc(100% - 6px) 100%, 0 100%, 0 6px);
}
.preview-btn-confirm:hover {
    background: #FCEE0A;
    color: #000000;
    box-shadow: 0 0 10px rgba(252, 238, 10, 0.5);
}
.preview-btn-cancel {
    background: transparent;
    color: #A0A0A0;
    border: 2px solid #333333;
    padding: 6px 16px;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    cursor: pointer;
    transition: all 0.2s;
    clip-path: polygon(6px 0, 100% 0, 100% calc(100% - 6px), calc(100% - 6px) 100%, 0 100%, 0 6px);
}
.preview-btn-cancel:hover {
    border-color: #606060;
    color: #ffffff;
}
</style>

<?php include 'footer.php'; ?>

<!-- LIVE INTERACTIVE SYNC JS -->
<script>
$(document).ready(function() {

  // Toggle Page display panel
  $('#isAllPage').change(function() {
    if ($(this).prop('checked')) {
      $('#allPages').slideUp(250);
    } else {
      $('#allPages').slideDown(250);
    }
  });

  // Sync Input Elements with Live Preview
  function updateLivePreview() {
    // 1. Sync Title
    var titleVal = $('input[name="title"]').val().trim();
    if(titleVal === "") {
      $('#preview-title-text').text("ANNOUNCEMENT");
    } else {
      $('#preview-title-text').text(titleVal);
    }

    // 2. Sync Icon
    var selectedIcon = $('#icon-select').val();
    var iconGraphic = $('#preview-icon-graphic');

    // Clear existing classes
    iconGraphic.attr('class', 'fa-solid');

    switch(selectedIcon) {
      case 'success':
        iconGraphic.addClass('fa-circle-check preview-icon-success');
        break;
      case 'error':
        iconGraphic.addClass('fa-triangle-exclamation preview-icon-error');
        break;
      case 'warning':
        iconGraphic.addClass('fa-circle-exclamation preview-icon-warning');
        break;
      case 'info':
        iconGraphic.addClass('fa-circle-info preview-icon-info');
        break;
      case 'question':
        iconGraphic.addClass('fa-circle-question preview-icon-question');
        break;
      default:
        iconGraphic.addClass('fa-bell preview-icon-info');
    }

    // 3. Sync Buttons
    var actionText = $('#action-text-input').val().trim();
    if(actionText === "") {
      $('#preview-confirm-btn-el').text("PROCEED");
    } else {
      $('#preview-confirm-btn-el').text(actionText);
    }

    // Check if Urgent -> urgent priority has non-dismissible cancel button
    var priorityVal = $('#priority-select').val();
    if (priorityVal === 'urgent') {
      $('#preview-cancel-btn-el').hide();
      $('#preview-popup').css('border-color', '#FF0055');
      $('.preview-corner-accent').css('border-color', '#FF0055');
      $('#preview-title-text').css('text-shadow', '1px 1px 0px #00F0FF, -1px -1px 0px #FCEE0A');
    } else {
      $('#preview-cancel-btn-el').show();
      $('#preview-popup').css('border-color', '#FCEE0A');
      $('.preview-corner-accent').css('border-color', '#FCEE0A');
      $('#preview-title-text').css('text-shadow', '1px 1px 0px #FF0055, -1px -1px 0px #00F0FF');
    }

    // 4. Sync Position
    var positionVal = $('#position-select').val();
    var popupEl = $('#preview-popup');
    popupEl.removeClass('pos-center pos-top pos-top-right pos-top-left pos-bottom-right');
    popupEl.addClass('pos-' + positionVal);

    // 5. Sync Backdrop Style
    var backdropVal = $('#backdrop-select').val();
    var viewportEl = $('#viewport-backdrop');
    viewportEl.removeClass('sim-backdrop-dimmed sim-backdrop-transparent sim-backdrop-none');
    viewportEl.addClass('sim-backdrop-' + backdropVal);
  }

  // Trigger sync on input changes
  $('input[name="title"], #icon-select, #priority-select, #action-text-input, #position-select, #backdrop-select').on('input change', function() {
    updateLivePreview();
  });

  // Handle Summernote / Textarea Description update
  setInterval(function() {
    var descVal = $('#summernote').val();
    if (descVal.trim() === "" || descVal === "<p><br></p>") {
      $('#preview-desc-body').html("Enter your description text in the editor on the left to see it render here.");
    } else {
      $('#preview-desc-body').html(descVal);
    }
  }, 400);

  // Initialize preview on load
  updateLivePreview();

  // Validate date logic before submit
  $('#editBroadcastForm').on('submit', function(e) {
    var expiryDate = new Date($('input[name="expiry_date"]').val());
    var today = new Date();
    today.setHours(0,0,0,0);

    if (expiryDate < today) {
      e.preventDefault();
      alert('Error: Expiry date must be in the future!');
      return false;
    }
  });

});
</script>