<?php include 'header.php'; ?>

<div class="container container-md">
  <div class="row">
    <div class="col-md-12">
      <div class="panel panel-default">
        <div class="panel-heading" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none;">
          <h3 class="panel-title" style="color: white; font-size: 20px; font-weight: 600; margin: 0; padding: 8px 0;">
            <i class="fa fa-edit"></i> Edit Broadcast Notification
          </h3>
        </div>
        <div class="panel-body" style="padding: 30px;">

          <?php
          $return = '<form class="form" action="'.site_url("admin/broadcasts/edit").'" method="POST" id="editBroadcastForm" name="new">
              
              <input type="hidden" name="id" value="'.$notifData['id'].'">
              
              <!-- Title Field -->
              <div class="form-group">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                  <i class="fa fa-heading" style="color: #667eea; margin-right: 5px;"></i>
                  Notification Title <span style="color: #e74c3c;">*</span>
                </label>
                <input type="text" class="form-control" name="title" value="'.$notifData['title'].'" 
                       placeholder="Enter a clear and concise title..." required
                       style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                <small class="text-muted" style="margin-top: 5px; display: block;">This will appear as the main heading in the notification</small>
              </div>

              <!-- Icon Selection -->
              <div class="form-group">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                  <i class="fa fa-icons" style="color: #667eea; margin-right: 5px;"></i>
                  Icon Type
                </label>
                <select class="form-control" name="icon" required
                        style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                  <option value="">Select an icon type</option>
                  <option value="success" '.($notifData['icon'] == 'success' ? 'selected' : '').'><i class="fas fa-check-circle"></i> Success (Green Check)</option>
                  <option value="error" '.($notifData['icon'] == 'error' ? 'selected' : '').'><i class="fas fa-exclamation-triangle"></i> Error (Red Alert)</option>
                  <option value="warning" '.($notifData['icon'] == 'warning' ? 'selected' : '').'><i class="fas fa-exclamation-circle"></i> Warning (Orange)</option>
                  <option value="info" '.($notifData['icon'] == 'info' ? 'selected' : '').'><i class="fas fa-info-circle"></i> Info (Cyan)</option>
                  <option value="question" '.($notifData['icon'] == 'question' ? 'selected' : '').'><i class="fas fa-question-circle"></i> Question (Yellow)</option>
                </select>
                <small class="text-muted" style="margin-top: 5px; display: block;">Choose the icon that will appear in the notification popup</small>
              </div>

              <!-- Priority Level -->
              <div class="form-group">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                  <i class="fa fa-star" style="color: #667eea; margin-right: 5px;"></i>
                  Priority Level <span style="color: #e74c3c;">*</span>
                </label>
                <select class="form-control" name="priority" required
                        style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                  <option value="low" '.(isset($notifData['priority']) && $notifData['priority'] == 'low' ? 'selected' : '').'><i class="fas fa-arrow-down"></i> Low Priority</option>
                  <option value="normal" '.(!isset($notifData['priority']) || $notifData['priority'] == 'normal' ? 'selected' : '').'><i class="fas fa-minus"></i> Normal Priority</option>
                  <option value="high" '.(isset($notifData['priority']) && $notifData['priority'] == 'high' ? 'selected' : '').'><i class="fas fa-arrow-up"></i> High Priority</option>
                  <option value="urgent" '.(isset($notifData['priority']) && $notifData['priority'] == 'urgent' ? 'selected' : '').'><i class="fas fa-exclamation"></i> Urgent (Non-dismissible)</option>
                </select>
                <small class="text-muted" style="margin-top: 5px; display: block;">High priority notifications appear first. Urgent notifications require action.</small>
              </div>

              <!-- Description -->
              <div class="form-group">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                  <i class="fa fa-align-left" style="color: #667eea; margin-right: 5px;"></i>
                  Description
                </label>
                <textarea class="form-control" id="summernote" rows="5" name="description" 
                          placeholder="Enter notification description..." required
                          style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px;">'.$notifData['description'].'</textarea>
                <small class="text-muted" style="margin-top: 5px; display: block;">This message will be displayed to users</small>
              </div>

              <div class="row">
                <div class="col-md-6">
                  <!-- Action Link -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-link" style="color: #667eea; margin-right: 5px;"></i>
                      Action Link <span style="color: #95a5a6; font-size: 12px;">(Optional)</span>
                    </label>
                    <input type="url" class="form-control" name="action_link" value="'.$notifData['action_link'].'" 
                           placeholder="https://example.com/action"
                           style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                    <small class="text-muted" style="margin-top: 5px; display: block;">Users will be redirected here when clicking the action button</small>
                  </div>
                </div>
                <div class="col-md-6">
                  <!-- Button Text -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-mouse-pointer" style="color: #667eea; margin-right: 5px;"></i>
                      Button Text <span style="color: #95a5a6; font-size: 12px;">(Optional)</span>
                    </label>
                    <input type="text" class="form-control" name="action_text" value="'.$notifData['action_text'].'" 
                           placeholder="e.g., Learn More, View Details, Got It"
                           maxlength="30"
                           style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                    <small class="text-muted" style="margin-top: 5px; display: block;">Leave empty to use default: "PROCEED"</small>
                  </div>
                </div>
              </div>

              <!-- Page Selection Section -->
              <div class="form-group" style="background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); padding: 20px; border-radius: 12px; border: 2px solid #dee2e6; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 15px; display: block; font-size: 16px;">
                  <i class="fa fa-file-alt" style="color: #667eea; margin-right: 8px;"></i>
                  Page Display Settings
                </label>
                
                <div class="checkbox" style="margin-bottom: 15px; background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6;">
                  <label style="font-weight: 500; cursor: pointer; font-size: 15px; display: flex; align-items: center;">
                    <input type="checkbox" id="isAllPage" name="isAllPage" value="1"'.(($notifData['isAllPage']==1)? ' checked' : '').' style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-globe" style="color: #667eea; margin-right: 5px;"></i> Display on All Pages</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Check this to show the notification across your entire website</small>
                </div>
                
                <div class="form-group" id="allPages"'.(($notifData['isAllPage']==1)? ' style="display:none"' : '').' style="margin-bottom: 0; background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6;">
                  <label class="control-label" style="font-weight: 500; color: #2c3e50; margin-bottom: 12px; display: block; font-size: 14px;">
                    <i class="fas fa-list" style="color: #667eea; margin-right: 5px;"></i> Select Specific Pages
                  </label>
                  <div style="max-height: 300px; overflow-y: auto; border: 2px solid #e1e8ed; border-radius: 8px; padding: 10px;">';
                    foreach($pages as $page){
                      $checked = (strpos($notifData['allPages'], $page['page_get']) !== false) ? ' checked' : '';
                      $return .= '
                        <div class="checkbox" style="margin: 0; padding: 10px; border-bottom: 1px solid #f0f0f0; transition: all 0.2s;" onmouseover="this.style.background=\'#f8f9fa\'" onmouseout="this.style.background=\'transparent\'">
                          <label style="font-weight: 400; cursor: pointer; display: flex; align-items: center; margin: 0; font-size: 14px;">
                            <input type="checkbox" name="allPages[]" value="'.$page['page_get'].'"'.$checked.' style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                            <span style="color: #34495e;">'.$page['page_name'].'</span>
                          </label>
                        </div>';
                    }
                  $return .= '</div>
                  <small class="text-muted" style="margin-top: 8px; display: block;">
                    <i class="fas fa-info-circle" style="color: #3498db;"></i> 
                    Check all pages where you want to display this notification
                  </small>
                </div>
              </div>

              <!-- User Selection -->
              <div class="form-group" style="background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); padding: 20px; border-radius: 12px; border: 2px solid #dee2e6; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 15px; display: block; font-size: 16px;">
                  <i class="fa fa-users" style="color: #667eea; margin-right: 8px;"></i>
                  Target Audience <span style="color: #e74c3c;">*</span>
                </label>
                <div class="radio" style="margin-bottom: 12px; background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6; transition: all 0.3s;">
                  <label style="font-weight: 500; cursor: pointer; display: flex; align-items: center; font-size: 15px;">
                    <input type="radio" name="isAllUser" value="0"'.(($notifData['isAllUser']==0)? ' checked' : '').' style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-globe-americas" style="color: #3498db; margin-right: 5px;"></i> All Visitors</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Show to everyone including guests and logged-in users</small>
                </div>
                <div class="radio" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6; transition: all 0.3s;">
                  <label style="font-weight: 500; cursor: pointer; display: flex; align-items: center; font-size: 15px;">
                    <input type="radio" name="isAllUser" value="1"'.(($notifData['isAllUser']==1)? ' checked' : '').' style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-user-lock" style="color: #e67e22; margin-right: 5px;"></i> Logged-In Users Only</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Show only to authenticated users</small>
                </div>
              </div>

              <!-- Display Controls -->
              <div class="form-group" style="background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); padding: 20px; border-radius: 12px; border: 2px solid #dee2e6; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 15px; display: block; font-size: 16px;">
                  <i class="fa fa-palette" style="color: #667eea; margin-right: 8px;"></i>
                  Display Controls
                </label>
                
                <div class="row">
                  <div class="col-md-4">
                    <div class="form-group" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6; margin-bottom: 15px;">
                      <label class="control-label" style="font-weight: 500; color: #2c3e50; margin-bottom: 10px; display: block; font-size: 14px;">
                        <i class="fas fa-map-marker-alt" style="color: #667eea; margin-right: 5px;"></i> Position
                      </label>
                      <select class="form-control" name="position"
                              style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; line-height: 1.5; transition: all 0.3s;">
                        <option value="center" '.(!isset($notifData['position']) || $notifData['position'] == 'center' ? 'selected' : '').'>Center (Default)</option>
                        <option value="top" '.(isset($notifData['position']) && $notifData['position'] == 'top' ? 'selected' : '').'>Top</option>
                        <option value="top-right" '.(isset($notifData['position']) && $notifData['position'] == 'top-right' ? 'selected' : '').'>Top Right</option>
                        <option value="top-left" '.(isset($notifData['position']) && $notifData['position'] == 'top-left' ? 'selected' : '').'>Top Left</option>
                        <option value="bottom-right" '.(isset($notifData['position']) && $notifData['position'] == 'bottom-right' ? 'selected' : '').'>Bottom Right</option>
                      </select>
                    </div>
                  </div>
                  
                  <div class="col-md-4">
                    <div class="form-group" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6; margin-bottom: 15px;">
                      <label class="control-label" style="font-weight: 500; color: #2c3e50; margin-bottom: 10px; display: block; font-size: 14px;">
                        <i class="fas fa-magic" style="color: #667eea; margin-right: 5px;"></i> Animation
                      </label>
                      <select class="form-control" name="animation"
                              style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; line-height: 1.5; transition: all 0.3s;">
                        <option value="fade" '.(!isset($notifData['animation']) || $notifData['animation'] == 'fade' ? 'selected' : '').'>Fade (Default)</option>
                        <option value="slide" '.(isset($notifData['animation']) && $notifData['animation'] == 'slide' ? 'selected' : '').'>Slide</option>
                        <option value="zoom" '.(isset($notifData['animation']) && $notifData['animation'] == 'zoom' ? 'selected' : '').'>Zoom</option>
                        <option value="bounce" '.(isset($notifData['animation']) && $notifData['animation'] == 'bounce' ? 'selected' : '').'>Bounce</option>
                      </select>
                    </div>
                  </div>
                  
                  <div class="col-md-4">
                    <div class="form-group" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6; margin-bottom: 15px;">
                      <label class="control-label" style="font-weight: 500; color: #2c3e50; margin-bottom: 10px; display: block; font-size: 14px;">
                        <i class="fas fa-layer-group" style="color: #667eea; margin-right: 5px;"></i> Backdrop Style
                      </label>
                      <select class="form-control" name="backdrop_style"
                              style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; line-height: 1.5; transition: all 0.3s;">
                        <option value="dimmed" '.(!isset($notifData['backdrop_style']) || $notifData['backdrop_style'] == 'dimmed' ? 'selected' : '').'>Dimmed (Default)</option>
                        <option value="transparent" '.(isset($notifData['backdrop_style']) && $notifData['backdrop_style'] == 'transparent' ? 'selected' : '').'>Transparent</option>
                        <option value="none" '.(isset($notifData['backdrop_style']) && $notifData['backdrop_style'] == 'none' ? 'selected' : '').'>None</option>
                      </select>
                    </div>
                  </div>
                </div>
                
                <div class="checkbox" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6;">
                  <label style="font-weight: 500; cursor: pointer; display: flex; align-items: center; font-size: 15px;">
                    <input type="checkbox" name="sound_alert" value="1" '.(isset($notifData['sound_alert']) && $notifData['sound_alert'] == 1 ? 'checked' : '').' style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-volume-up" style="color: #667eea; margin-right: 5px;"></i> Play Sound Alert</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Play a notification sound when the popup appears</small>
                </div>
              </div>

              <!-- Interaction Tracking Stats (Read-Only) -->
              '.((isset($notifData['view_count']) || isset($notifData['click_count'])) ? '
              <div class="form-group" style="background: linear-gradient(135deg, #e8f4f8 0%, #d4e9f2 100%); padding: 20px; border-radius: 12px; border: 2px solid #b8dce8; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 15px; display: block; font-size: 16px;">
                  <i class="fa fa-chart-bar" style="color: #3498db; margin-right: 8px;"></i>
                  Performance Analytics
                </label>
                
                <div class="row">
                  <div class="col-md-4">
                    <div class="text-center" style="background: white; padding: 20px; border-radius: 8px; border: 1px solid #b8dce8;">
                      <i class="fas fa-eye" style="font-size: 24px; color: #3498db; margin-bottom: 10px;"></i>
                      <h3 style="margin: 10px 0 5px; color: #2c3e50; font-weight: 700;">'.($notifData['view_count'] ?? 0).'</h3>
                      <p style="margin: 0; color: #7f8c8d; font-size: 14px;">Total Views</p>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="text-center" style="background: white; padding: 20px; border-radius: 8px; border: 1px solid #b8dce8;">
                      <i class="fas fa-mouse-pointer" style="font-size: 24px; color: #27ae60; margin-bottom: 10px;"></i>
                      <h3 style="margin: 10px 0 5px; color: #2c3e50; font-weight: 700;">'.($notifData['click_count'] ?? 0).'</h3>
                      <p style="margin: 0; color: #7f8c8d; font-size: 14px;">Button Clicks</p>
                    </div>
                  </div>
                  <div class="col-md-4">
                    <div class="text-center" style="background: white; padding: 20px; border-radius: 8px; border: 1px solid #b8dce8;">
                      <i class="fas fa-times-circle" style="font-size: 24px; color: #e74c3c; margin-bottom: 10px;"></i>
                      <h3 style="margin: 10px 0 5px; color: #2c3e50; font-weight: 700;">'.($notifData['dismiss_count'] ?? 0).'</h3>
                      <p style="margin: 0; color: #7f8c8d; font-size: 14px;">Dismissals</p>
                    </div>
                  </div>
                </div>
                
                <div class="row" style="margin-top: 15px;">
                  <div class="col-md-12">
                    <div style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #b8dce8;">
                      <p style="margin: 0; color: #2c3e50; font-size: 14px;">
                        <i class="fas fa-chart-line" style="color: #3498db; margin-right: 5px;"></i>
                        <strong>Click-Through Rate:</strong> 
                        <span style="color: #27ae60; font-weight: 600;">'.($notifData['view_count'] > 0 ? round(($notifData['click_count'] / $notifData['view_count']) * 100, 2) : 0).'%</span>
                        &nbsp;|&nbsp;
                        <strong>Engagement Rate:</strong> 
                        <span style="color: #e67e22; font-weight: 600;">'.($notifData['view_count'] > 0 ? round((($notifData['click_count'] + $notifData['dismiss_count']) / $notifData['view_count']) * 100, 2) : 0).'%</span>
                      </p>
                    </div>
                  </div>
                </div>
              </div>
              ' : '').'

              <div class="row">
                <div class="col-md-6">
                  <!-- Start Date -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-clock" style="color: #667eea; margin-right: 5px;"></i>
                      Start Date & Time <span style="color: #95a5a6; font-size: 12px;">(Optional)</span>
                    </label>
                    <input type="datetime-local" class="form-control" name="start_date" value="'.(isset($notifData['start_date']) && $notifData['start_date'] ? date('Y-m-d\TH:i', strtotime($notifData['start_date'])) : '').'"
                           style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                    <small class="text-muted" style="margin-top: 5px; display: block;">When to start showing this notification (leave empty for immediate)</small>
                  </div>
                </div>
                <div class="col-md-6">
                  <!-- Expiry Date -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-calendar-alt" style="color: #667eea; margin-right: 5px;"></i>
                      Expiry Date <span style="color: #e74c3c;">*</span>
                    </label>
                    <input type="date" class="form-control" name="expiry_date" value="'.$notifData['expiry_date'].'" required
                           style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                    <small class="text-muted" style="margin-top: 5px; display: block;">Notification will automatically hide after this date</small>
                  </div>
                </div>
              </div>

              <div class="row">
                <div class="col-md-6">
                  <!-- Display Duration -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-hourglass-half" style="color: #667eea; margin-right: 5px;"></i>
                      Auto-Dismiss Duration <span style="color: #95a5a6; font-size: 12px;">(Optional)</span>
                    </label>
                    <select class="form-control" name="display_duration"
                            style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                      <option value="0" '.((!isset($notifData['display_duration']) || $notifData['display_duration'] == 0) ? 'selected' : '').'>Manual Dismiss Only</option>
                      <option value="3" '.(isset($notifData['display_duration']) && $notifData['display_duration'] == 3 ? 'selected' : '').'>3 Seconds</option>
                      <option value="5" '.(isset($notifData['display_duration']) && $notifData['display_duration'] == 5 ? 'selected' : '').'>5 Seconds</option>
                      <option value="10" '.(isset($notifData['display_duration']) && $notifData['display_duration'] == 10 ? 'selected' : '').'>10 Seconds</option>
                      <option value="15" '.(isset($notifData['display_duration']) && $notifData['display_duration'] == 15 ? 'selected' : '').'>15 Seconds</option>
                      <option value="30" '.(isset($notifData['display_duration']) && $notifData['display_duration'] == 30 ? 'selected' : '').'>30 Seconds</option>
                    </select>
                    <small class="text-muted" style="margin-top: 5px; display: block;">Auto-close notification after specified time (0 = user must close)</small>
                  </div>
                </div>
                <div class="col-md-6">
                  <!-- Status -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-toggle-on" style="color: #667eea; margin-right: 5px;"></i>
                      Status
                    </label>
                    <select class="form-control" name="status" required
                            style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px; min-height: 52px; height: 52px; transition: all 0.3s;">
                      <option value="0"'.(($notifData['status']==0)? ' selected' : '').'><i class="fas fa-times-circle"></i> Inactive (Hidden from users)</option>
                      <option value="1"'.(($notifData['status']==1)? ' selected' : '').'><i class="fas fa-check-circle"></i> Active (Visible to users)</option>
                    </select>
                    <small class="text-muted" style="margin-top: 5px; display: block;">Set to Active to show the notification to users</small>
                  </div>
                </div>
              </div>

              <hr style="margin: 30px 0; border-top: 2px solid #e1e8ed;">
              
              <!-- Action Buttons -->
              <div class="text-right">
                <a href="'.site_url('admin/broadcasts').'" class="btn btn-default" 
                   style="padding: 12px 30px; border-radius: 8px; font-weight: 600; margin-right: 10px; border: 2px solid #e1e8ed;">
                  <i class="fa fa-times"></i> Cancel
                </a>
                <button type="submit" class="btn btn-primary" 
                        style="padding: 12px 30px; border-radius: 8px; font-weight: 600; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none; box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);">
                  <i class="fa fa-save"></i> Update Broadcast
                </button>
              </div>
            </form>';
          echo $return;
          ?>

        </div>
      </div>
    </div>
  </div>
</div>

<style>
/* Enhanced Form Styles */
.form-control:focus {
  border-color: #667eea !important;
  box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1) !important;
  outline: none !important;
}

.form-control:hover {
  border-color: #a8b3d9 !important;
}

.btn-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(102, 126, 234, 0.6) !important;
}

.btn-default:hover {
  background: #f8f9fa;
  border-color: #667eea !important;
  color: #667eea !important;
}

.checkbox label:hover,
.radio label:hover {
  color: #667eea !important;
}

input[type="checkbox"],
input[type="radio"] {
  transform: scale(1.1);
  cursor: pointer;
}

select[multiple] option:hover {
  background: #667eea !important;
  color: white !important;
}
</style>
<?php include 'footer.php'; ?>

<script>
$(document).ready(function() {
  // Toggle page selection visibility
  $('input#isAllPage').change(function() {
    if ($(this).prop('checked')) {
      $('div#allPages').slideUp(300);
    } else {
      $('div#allPages').slideDown(300);
    }
  });
  
  // Form validation feedback
  $('#editBroadcastForm').on('submit', function(e) {
    var expiryDate = new Date($('input[name="expiry_date"]').val());
    var today = new Date();
    today.setHours(0, 0, 0, 0);
    
    if (expiryDate < today) {
      e.preventDefault();
      alert('Error: Expiry date must be in the future!');
      return false;
    }
  });
  
  // Add hover effect on form controls
  $('.form-control').on('focus', function() {
    $(this).parent().find('label').css('color', '#667eea');
  }).on('blur', function() {
    $(this).parent().find('label').css('color', '#2c3e50');
  });
});
</script>