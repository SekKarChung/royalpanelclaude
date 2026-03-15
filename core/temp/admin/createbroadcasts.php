<?php include 'header.php'; ?>

<div class="container container-md">
  <div class="row">
    <div class="col-md-12">
      <div class="panel panel-default">
        <div class="panel-heading" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none;">
          <h3 class="panel-title" style="color: white; font-size: 20px; font-weight: 600; margin: 0; padding: 8px 0;">
            <i class="fa fa-plus-circle"></i> Create New Broadcast Notification
          </h3>
        </div>
        <div class="panel-body" style="padding: 30px;">

          <?php
          $return = '<form class="form" action="'.site_url("admin/broadcasts/new").'" method="POST" id="createBroadcastForm" name="new">
              
              <!-- Title Field -->
              <div class="form-group">
                <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                  <i class="fa fa-heading" style="color: #667eea; margin-right: 5px;"></i>
                  Notification Title <span style="color: #e74c3c;">*</span>
                </label>
                <input type="text" class="form-control" name="title" value="" 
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
                  <option value="success"><i class="fas fa-check-circle"></i> Success (Green Check)</option>
                  <option value="error"><i class="fas fa-exclamation-triangle"></i> Error (Red Alert)</option>
                  <option value="warning"><i class="fas fa-exclamation-circle"></i> Warning (Orange)</option>
                  <option value="info" selected><i class="fas fa-info-circle"></i> Info (Cyan)</option>
                  <option value="question"><i class="fas fa-question-circle"></i> Question (Yellow)</option>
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
                  <option value="low"><i class="fas fa-arrow-down"></i> Low Priority</option>
                  <option value="normal" selected><i class="fas fa-minus"></i> Normal Priority</option>
                  <option value="high"><i class="fas fa-arrow-up"></i> High Priority</option>
                  <option value="urgent"><i class="fas fa-exclamation"></i> Urgent (Non-dismissible)</option>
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
                          style="border-radius: 8px; border: 2px solid #e1e8ed; padding: 12px 15px; font-size: 14px;"></textarea>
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
                    <input type="url" class="form-control" name="action_link" value="" 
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
                    <input type="text" class="form-control" name="action_text" value="" 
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
                    <input type="checkbox" id="isAllPage" name="isAllPage" value="1" style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-globe" style="color: #667eea; margin-right: 5px;"></i> Display on All Pages</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Check this to show the notification across your entire website</small>
                </div>
                
                <div class="form-group" id="allPages" style="margin-bottom: 0; background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6;">
                  <label class="control-label" style="font-weight: 500; color: #2c3e50; margin-bottom: 12px; display: block; font-size: 14px;">
                    <i class="fas fa-list" style="color: #667eea; margin-right: 5px;"></i> Select Specific Pages
                  </label>
                  <div style="max-height: 300px; overflow-y: auto; border: 2px solid #e1e8ed; border-radius: 8px; padding: 10px;">';
                    foreach($pages as $page){
                      $return .= '
                        <div class="checkbox" style="margin: 0; padding: 10px; border-bottom: 1px solid #f0f0f0; transition: all 0.2s;" onmouseover="this.style.background=\'#f8f9fa\'" onmouseout="this.style.background=\'transparent\'">
                          <label style="font-weight: 400; cursor: pointer; display: flex; align-items: center; margin: 0; font-size: 14px;">
                            <input type="checkbox" name="allPages[]" value="'.$page['page_get'].'" style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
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
                    <input type="radio" name="isAllUser" value="0" checked style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-globe-americas" style="color: #3498db; margin-right: 5px;"></i> All Visitors</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Show to everyone including guests and logged-in users</small>
                </div>
                <div class="radio" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6; transition: all 0.3s;">
                  <label style="font-weight: 500; cursor: pointer; display: flex; align-items: center; font-size: 15px;">
                    <input type="radio" name="isAllUser" value="1" style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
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
                        <option value="center" selected>Center (Default)</option>
                        <option value="top">Top</option>
                        <option value="top-right">Top Right</option>
                        <option value="top-left">Top Left</option>
                        <option value="bottom-right">Bottom Right</option>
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
                        <option value="fade" selected>Fade (Default)</option>
                        <option value="slide">Slide</option>
                        <option value="zoom">Zoom</option>
                        <option value="bounce">Bounce</option>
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
                        <option value="dimmed" selected>Dimmed (Default)</option>
                        <option value="transparent">Transparent</option>
                        <option value="none">None</option>
                      </select>
                    </div>
                  </div>
                </div>
                
                <div class="checkbox" style="background: white; padding: 15px; border-radius: 8px; border: 1px solid #dee2e6;">
                  <label style="font-weight: 500; cursor: pointer; display: flex; align-items: center; font-size: 15px;">
                    <input type="checkbox" name="sound_alert" value="1" style="margin-right: 10px; width: 18px; height: 18px; cursor: pointer;">
                    <span style="color: #34495e;"><i class="fas fa-volume-up" style="color: #667eea; margin-right: 5px;"></i> Play Sound Alert</span>
                  </label>
                  <small class="text-muted" style="margin-top: 8px; display: block; margin-left: 28px;">Play a notification sound when the popup appears</small>
                </div>
              </div>

              <div class="row">
                <div class="col-md-6">
                  <!-- Start Date -->
                  <div class="form-group">
                    <label class="control-label" style="font-weight: 600; color: #2c3e50; margin-bottom: 8px; display: block;">
                      <i class="fa fa-clock" style="color: #667eea; margin-right: 5px;"></i>
                      Start Date & Time <span style="color: #95a5a6; font-size: 12px;">(Optional)</span>
                    </label>
                    <input type="datetime-local" class="form-control" name="start_date" value=""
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
                    <input type="date" class="form-control" name="expiry_date" value="" required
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
                      <option value="0" selected>Manual Dismiss Only</option>
                      <option value="3">3 Seconds</option>
                      <option value="5">5 Seconds</option>
                      <option value="10">10 Seconds</option>
                      <option value="15">15 Seconds</option>
                      <option value="30">30 Seconds</option>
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
                      <option value="0"><i class="fas fa-times-circle"></i> Inactive (Hidden from users)</option>
                      <option value="1" selected><i class="fas fa-check-circle"></i> Active (Visible to users)</option>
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
                  <i class="fa fa-plus-circle"></i> Create Broadcast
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
  $('#createBroadcastForm').on('submit', function(e) {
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