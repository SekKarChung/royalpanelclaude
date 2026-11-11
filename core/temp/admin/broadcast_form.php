<?php if ($broadcastEditing): ?>
          <form class="form-premium-layout" action="<?php echo site_url("admin/broadcasts/edit"); ?>" method="POST" id="editBroadcastForm" name="new">
<?php else: ?>
          <form class="form-premium-layout" action="<?php echo site_url("admin/broadcasts/new"); ?>" method="POST" id="createBroadcastForm" name="new">
<?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string) ($_SESSION["csrf_token"] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
<?php if ($broadcastEditing): ?>

            <input type="hidden" name="id" value="<?php echo htmlspecialchars((string) $notifData['id'], ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>

            <!-- SECTION 1: Content & Details -->
            <div class="form-section-card">
              <div class="section-card-header">
                <h5><i class="fa-solid fa-pen-nib"></i> 1. Content & Styling</h5>
              </div>
              <div class="section-card-body">
                <!-- Title -->
                <div class="form-group-premium">
                  <label class="premium-label">Notification Title <span class="required-star">*</span></label>
<?php if ($broadcastEditing): ?>
                  <input type="text" class="premium-input-field" name="title" value="<?php echo htmlspecialchars($notifData['title']); ?>" placeholder="e.g., Scheduled Database Maintenance" required>
<?php else: ?>
                  <input type="text" class="premium-input-field" name="title" placeholder="e.g., Scheduled Database Maintenance" required>
<?php endif; ?>
                  <small class="helper-text">Appears as the main bold heading in the announcement popup.</small>
                </div>

                <div class="row">
                  <!-- Icon selection -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Icon Theme Type</label>
                      <select class="premium-select-field" name="icon" id="icon-select" required>
<?php if ($broadcastEditing): ?>
                        <option value="success" <?php echo ($notifData['icon'] == 'success') ? 'selected' : ''; ?>>✓ Success (Green Check)</option>
                        <option value="error" <?php echo ($notifData['icon'] == 'error') ? 'selected' : ''; ?>>✗ Error (Red Cross)</option>
                        <option value="warning" <?php echo ($notifData['icon'] == 'warning') ? 'selected' : ''; ?>>⚠ Warning (Orange Triangle)</option>
                        <option value="info" <?php echo ($notifData['icon'] == 'info' || empty($notifData['icon'])) ? 'selected' : ''; ?>>🛈 Info (Cyan)</option>
                        <option value="question" <?php echo ($notifData['icon'] == 'question') ? 'selected' : ''; ?>>? Question (Yellow Mark)</option>
<?php else: ?>
                        <option value="info" selected>🛈 Info (Cyan)</option>
                        <option value="success">✓ Success (Green Check)</option>
                        <option value="warning">⚠ Warning (Orange Triangle)</option>
                        <option value="error">✗ Error (Red Cross)</option>
                        <option value="question">? Question (Yellow Mark)</option>
<?php endif; ?>
                      </select>
                    </div>
                  </div>
                  <!-- Priority selection -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Priority Level <span class="required-star">*</span></label>
                      <select class="premium-select-field" name="priority" id="priority-select" required>
<?php if ($broadcastEditing): ?>
                        <option value="low" <?php echo (isset($notifData['priority']) && $notifData['priority'] == 'low') ? 'selected' : ''; ?>>Low Priority</option>
                        <option value="normal" <?php echo (!isset($notifData['priority']) || $notifData['priority'] == 'normal') ? 'selected' : ''; ?>>Normal Priority</option>
                        <option value="high" <?php echo (isset($notifData['priority']) && $notifData['priority'] == 'high') ? 'selected' : ''; ?>>High Priority</option>
                        <option value="urgent" <?php echo (isset($notifData['priority']) && $notifData['priority'] == 'urgent') ? 'selected' : ''; ?>>Urgent (Non-dismissible)</option>
<?php else: ?>
                        <option value="low">Low Priority</option>
                        <option value="normal" selected>Normal Priority</option>
                        <option value="high">High Priority</option>
                        <option value="urgent">Urgent (Non-dismissible)</option>
<?php endif; ?>
                      </select>
                    </div>
                  </div>
                </div>

                <!-- Description -->
                <div class="form-group-premium">
                  <label class="premium-label">Description / Message Content</label>
<?php if ($broadcastEditing): ?>
                  <textarea class="form-control" id="summernote" rows="5" name="description" placeholder="Type notification text..." required><?php echo htmlspecialchars($notifData['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
<?php else: ?>
                  <textarea class="form-control" id="summernote" rows="5" name="description" placeholder="Type notification text..." required></textarea>
<?php endif; ?>
                  <small class="helper-text">Detailed message content shown to users. HTML formatting is supported.</small>
                </div>

                <div class="row">
                  <!-- Action Link -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Button Action Link <span class="optional-tag">(Optional)</span></label>
<?php if ($broadcastEditing): ?>
                      <input type="url" class="premium-input-field" name="action_link" id="action-link-input" value="<?php echo htmlspecialchars($notifData['action_link']); ?>" placeholder="https://example.com/action">
<?php else: ?>
                      <input type="url" class="premium-input-field" name="action_link" id="action-link-input" placeholder="https://example.com/action">
<?php endif; ?>
                      <small class="helper-text">Redirect destination when user clicks the button.</small>
                    </div>
                  </div>
                  <!-- Action Button Text -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Button Display Text <span class="optional-tag">(Optional)</span></label>
<?php if ($broadcastEditing): ?>
                      <input type="text" class="premium-input-field" name="action_text" id="action-text-input" value="<?php echo htmlspecialchars($notifData['action_text']); ?>" placeholder="e.g., Learn More" maxlength="30">
<?php else: ?>
                      <input type="text" class="premium-input-field" name="action_text" id="action-text-input" placeholder="e.g., Learn More" maxlength="30">
<?php endif; ?>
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
<?php if ($broadcastEditing): ?>
                      <input type="checkbox" id="isAllPage" name="isAllPage" value="1" <?php echo ($notifData['isAllPage'] == 1) ? 'checked' : ''; ?>>
<?php else: ?>
                      <input type="checkbox" id="isAllPage" name="isAllPage" value="1" checked>
<?php endif; ?>
                      <span class="checkmark-box"></span>
                      <span class="checkbox-label-text"><i class="fa-solid fa-globe"></i> Display on All Pages</span>
                    </label>
                    <small class="checkbox-help-text">Uncheck this if you only want to display this alert on specific selected pages.</small>
                  </div>

                  <!-- Specific Pages Selection -->
<?php if ($broadcastEditing): ?>
                  <div class="form-group-premium mt-3" id="allPages" <?php echo ($notifData['isAllPage'] == 1) ? 'style="display:none;"' : ''; ?>>
<?php else: ?>
                  <div class="form-group-premium mt-3" id="allPages" style="display:none;">
<?php endif; ?>
                    <label class="premium-label">Select Target Pages</label>
                    <div class="pages-list-container">
                      <?php
                        $selectedPages = $broadcastEditing ? (json_decode($notifData['allPages'], true) ?: []) : [];
                        foreach($pages as $page):
                          $checked = in_array($page['page_get'], $selectedPages) ? 'checked' : '';
                      ?>
                        <div class="pages-list-item">
                          <label class="custom-checkbox-container label-small">
<?php if ($broadcastEditing): ?>
                            <input type="checkbox" name="allPages[]" value="<?php echo htmlspecialchars((string) $page['page_get'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo $checked; ?>>
<?php else: ?>
                            <input type="checkbox" name="allPages[]" value="<?php echo htmlspecialchars((string) $page['page_get'], ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>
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
<?php if ($broadcastEditing): ?>
                        <input type="radio" name="isAllUser" value="0" <?php echo ($notifData['isAllUser'] == 0) ? 'checked' : ''; ?>>
<?php else: ?>
                        <input type="radio" name="isAllUser" value="0" checked>
<?php endif; ?>
                        <span class="radio-mark"></span>
                        <div class="radio-text-wrapper">
                          <span class="radio-title-text"><i class="fa-solid fa-users"></i> All Visitors</span>
                          <span class="radio-desc-text">Visible to guests and logged-in members.</span>
                        </div>
                      </label>
                    </div>
                    <div class="col-md-6">
                      <label class="custom-radio-container">
<?php if ($broadcastEditing): ?>
                        <input type="radio" name="isAllUser" value="1" <?php echo ($notifData['isAllUser'] == 1) ? 'checked' : ''; ?>>
<?php else: ?>
                        <input type="radio" name="isAllUser" value="1">
<?php endif; ?>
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
<?php if ($broadcastEditing): ?>
                        <option value="center" <?php echo (!isset($notifData['position']) || $notifData['position'] == 'center') ? 'selected' : ''; ?>>Center (Default)</option>
                        <option value="top" <?php echo (isset($notifData['position']) && $notifData['position'] == 'top') ? 'selected' : ''; ?>>Top</option>
                        <option value="top-right" <?php echo (isset($notifData['position']) && $notifData['position'] == 'top-right') ? 'selected' : ''; ?>>Top Right</option>
                        <option value="top-left" <?php echo (isset($notifData['position']) && $notifData['position'] == 'top-left') ? 'selected' : ''; ?>>Top Left</option>
                        <option value="bottom-right" <?php echo (isset($notifData['position']) && $notifData['position'] == 'bottom-right') ? 'selected' : ''; ?>>Bottom Right</option>
<?php else: ?>
                        <option value="center" selected>Center (Default)</option>
                        <option value="top">Top</option>
                        <option value="top-right">Top Right</option>
                        <option value="top-left">Top Left</option>
                        <option value="bottom-right">Bottom Right</option>
<?php endif; ?>
                      </select>
                    </div>
                  </div>
                  <!-- Animation -->
                  <div class="col-md-4">
                    <div class="form-group-premium">
                      <label class="premium-label">Entrance Animation</label>
                      <select class="premium-select-field" name="animation" id="animation-select">
<?php if ($broadcastEditing): ?>
                        <option value="fade" <?php echo (!isset($notifData['animation']) || $notifData['animation'] == 'fade') ? 'selected' : ''; ?>>Fade (Default)</option>
                        <option value="slide" <?php echo (isset($notifData['animation']) && $notifData['animation'] == 'slide') ? 'selected' : ''; ?>>Slide In</option>
                        <option value="zoom" <?php echo (isset($notifData['animation']) && $notifData['animation'] == 'zoom') ? 'selected' : ''; ?>>Zoom In</option>
                        <option value="bounce" <?php echo (isset($notifData['animation']) && $notifData['animation'] == 'bounce') ? 'selected' : ''; ?>>Bounce In</option>
<?php else: ?>
                        <option value="fade" selected>Fade (Default)</option>
                        <option value="slide">Slide In</option>
                        <option value="zoom">Zoom In</option>
                        <option value="bounce">Bounce In</option>
<?php endif; ?>
                      </select>
                    </div>
                  </div>
                  <!-- Backdrop Style -->
                  <div class="col-md-4">
                    <div class="form-group-premium">
                      <label class="premium-label">Backdrop overlay</label>
                      <select class="premium-select-field" name="backdrop_style" id="backdrop-select">
<?php if ($broadcastEditing): ?>
                        <option value="dimmed" <?php echo (!isset($notifData['backdrop_style']) || $notifData['backdrop_style'] == 'dimmed') ? 'selected' : ''; ?>>Dimmed Dark</option>
                        <option value="transparent" <?php echo (isset($notifData['backdrop_style']) && $notifData['backdrop_style'] == 'transparent') ? 'selected' : ''; ?>>Transparent Blur</option>
                        <option value="none" <?php echo (isset($notifData['backdrop_style']) && $notifData['backdrop_style'] == 'none') ? 'selected' : ''; ?>>No Backdrop</option>
<?php else: ?>
                        <option value="dimmed" selected>Dimmed Dark</option>
                        <option value="transparent">Transparent Blur</option>
                        <option value="none">No Backdrop</option>
<?php endif; ?>
                      </select>
                    </div>
                  </div>
                </div>

                <div class="row">
                  <!-- Start Date -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Start Date & Time <span class="optional-tag">(Optional)</span></label>
<?php if ($broadcastEditing): ?>
                      <input type="datetime-local" class="premium-input-field" name="start_date" value="<?php echo (isset($notifData['start_date']) && $notifData['start_date'] ? date('Y-m-d\TH:i', strtotime($notifData['start_date'])) : ''); ?>">
<?php else: ?>
                      <input type="datetime-local" class="premium-input-field" name="start_date">
<?php endif; ?>
                      <small class="helper-text">Leave empty to activate immediately.</small>
                    </div>
                  </div>
                  <!-- Expiry Date -->
                  <div class="col-md-6">
                    <div class="form-group-premium">
                      <label class="premium-label">Expiry Date <span class="required-star">*</span></label>
<?php if ($broadcastEditing): ?>
                      <input type="date" class="premium-input-field" name="expiry_date" value="<?php echo htmlspecialchars((string) $notifData['expiry_date'], ENT_QUOTES, 'UTF-8'); ?>" required>
<?php else: ?>
                      <input type="date" class="premium-input-field" name="expiry_date" required>
<?php endif; ?>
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
<?php if ($broadcastEditing): ?>
                        <option value="0" <?php echo (!isset($notifData['display_duration']) || $notifData['display_duration'] == 0) ? 'selected' : ''; ?>>Manual Close Only</option>
                        <option value="3" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 3) ? 'selected' : ''; ?>>3 Seconds</option>
                        <option value="5" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 5) ? 'selected' : ''; ?>>5 Seconds</option>
                        <option value="10" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 10) ? 'selected' : ''; ?>>10 Seconds</option>
                        <option value="15" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 15) ? 'selected' : ''; ?>>15 Seconds</option>
                        <option value="30" <?php echo (isset($notifData['display_duration']) && $notifData['display_duration'] == 30) ? 'selected' : ''; ?>>30 Seconds</option>
<?php else: ?>
                        <option value="0" selected>Manual Close Only</option>
                        <option value="3">3 Seconds</option>
                        <option value="5">5 Seconds</option>
                        <option value="10">10 Seconds</option>
                        <option value="15">15 Seconds</option>
                        <option value="30">30 Seconds</option>
<?php endif; ?>
                      </select>
                    </div>
                  </div>
                  <!-- Sound Alert & Status -->
                  <div class="col-md-6">
                    <div class="form-group-premium pt-3">
                      <label class="custom-checkbox-container">
<?php if ($broadcastEditing): ?>
                        <input type="checkbox" name="sound_alert" value="1" <?php echo (isset($notifData['sound_alert']) && $notifData['sound_alert'] == 1) ? 'checked' : ''; ?>>
<?php else: ?>
                        <input type="checkbox" name="sound_alert" value="1">
<?php endif; ?>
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
<?php if ($broadcastEditing): ?>
                        <option value="1" <?php echo ($notifData['status'] == 1) ? 'selected' : ''; ?>>✓ Active (Visible immediately)</option>
                        <option value="0" <?php echo ($notifData['status'] == 0) ? 'selected' : ''; ?>>✗ Inactive (Hidden / Draft)</option>
<?php else: ?>
                        <option value="1" selected>✓ Active (Visible immediately)</option>
                        <option value="0">✗ Inactive (Hidden / Draft)</option>
<?php endif; ?>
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
<?php if ($broadcastEditing): ?>
                <i class="fa-solid fa-save"></i> Update Broadcast
<?php else: ?>
                <i class="fa-solid fa-square-plus"></i> Create Broadcast
<?php endif; ?>
              </button>
            </div>

          </form>
