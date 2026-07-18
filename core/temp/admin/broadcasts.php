<?php include 'header.php'; ?>

<?php
// Calculate statistics from the loaded notifications list
$totalBroadcasts = count($notifications);
$activeBroadcasts = 0;
$totalViews = 0;
$totalClicks = 0;
$totalDismissed = 0;

foreach ($notifications as $notif) {
    if (isset($notif['status']) && $notif['status'] == 1) {
        $activeBroadcasts++;
    }
    $totalViews += $notif['view_count'] ?? 0;
    $totalClicks += $notif['click_count'] ?? 0;
    $totalDismissed += $notif['dismiss_count'] ?? 0;
}

$overallCTR = $totalViews > 0 ? round(($totalClicks / $totalViews) * 100, 1) : 0;
$overallEngagement = $totalViews > 0 ? round((($totalClicks + $totalDismissed) / $totalViews) * 100, 1) : 0;
?>

<div class="container-fluid broadcasts-dashboard">

  <!-- Header Banner Section -->
  <div class="broadcasts-banner-card">
    <div class="row align-items-center">
      <div class="col-md-8">
        <h2 class="banner-title"><i class="fa-solid fa-bullhorn"></i> Broadcast Notifications</h2>
        <p class="banner-subtitle">Configure system alerts, flash announcements, and marketing popups shown to visitors on specific pages.</p>
      </div>
      <div class="col-md-4 text-right">
        <a href="<?php echo site_url("admin/broadcasts/create") ?>" class="btn-premium-create">
          <i class="fa-solid fa-plus-circle"></i> Create New Broadcast
        </a>
      </div>
    </div>
  </div>

  <!-- Dynamic Statistics Dashboard Cards -->
  <div class="row mb-4">
    <!-- Stat Item: Total Active -->
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-icon icon-active"><i class="fa-solid fa-circle-check"></i></div>
        <div class="stat-info">
          <h3><?php echo $activeBroadcasts; ?> <span class="stat-total">/ <?php echo $totalBroadcasts; ?></span></h3>
          <p>Active Notifications</p>
        </div>
      </div>
    </div>
    <!-- Stat Item: Total Views -->
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-icon icon-views"><i class="fa-solid fa-eye"></i></div>
        <div class="stat-info">
          <h3><?php echo number_format($totalViews); ?></h3>
          <p>Accumulated Views</p>
        </div>
      </div>
    </div>
    <!-- Stat Item: Total Clicks -->
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-icon icon-clicks"><i class="fa-solid fa-arrow-pointer"></i></div>
        <div class="stat-info">
          <h3><?php echo number_format($totalClicks); ?></h3>
          <p>Action Clicks</p>
        </div>
      </div>
    </div>
    <!-- Stat Item: Click-Through Rate -->
    <div class="col-md-3">
      <div class="stat-card">
        <div class="stat-icon icon-ctr"><i class="fa-solid fa-chart-line"></i></div>
        <div class="stat-info">
          <h3><?php echo $overallCTR; ?>%</h3>
          <p>Average CTR</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Data Table Container -->
  <div class="decoration-card table-wrapper-card">
    <div class="card-header-premium">
      <h5 class="m-0"><i class="fa-solid fa-list-check"></i> Manage Notifications</h5>
    </div>

    <div class="table-responsive pt-2">
      <table class="table premium-data-table">
        <thead>
          <tr>
            <th width="4%">ID</th>
            <th width="20%">Notification Details</th>
            <th width="10%">Priority</th>
            <th width="12%">Action Link</th>
            <th width="8%" class="text-center">Target Pages</th>
            <th width="8%" class="text-center">Target Audience</th>
            <th width="10%">Expiry Date</th>
            <th width="14%">Performance Stats</th>
            <th width="8%" class="text-center">Status</th>
            <th width="10%" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($notifications)): ?>
            <tr>
              <td colspan="10" class="text-center py-5 empty-table-state">
                <i class="fa-solid fa-bullhorn-slash"></i>
                <p>No broadcast notifications found. Create your first announcement above!</p>
              </td>
            </tr>
          <?php endif; ?>

          <?php
          foreach($notifications as $notification):
              $viewCount = $notification['view_count'] ?? 0;
              $clickCount = $notification['click_count'] ?? 0;
              $dismissCount = $notification['dismiss_count'] ?? 0;
              $ctr = $viewCount > 0 ? round(($clickCount / $viewCount) * 100, 1) : 0;

              $priority = $notification['priority'] ?? 'normal';
              $priorityClasses = [
                'low' => 'priority-badge-low',
                'normal' => 'priority-badge-normal',
                'high' => 'priority-badge-high',
                'urgent' => 'priority-badge-urgent'
              ];
              $priorityIcons = [
                'low' => 'fa-arrow-down',
                'normal' => 'fa-minus',
                'high' => 'fa-arrow-up',
                'urgent' => 'fa-circle-exclamation'
              ];
          ?>
            <tr class="table-row-hover">
              <td class="font-weight-bold text-muted">#<?php echo $notification["id"] ?></td>
              <td>
                <div class="notif-title-cell">
                  <span class="icon-indicator-bullet <?php echo $priorityClasses[$priority]; ?>"></span>
                  <strong class="notif-title-text"><?php echo htmlspecialchars($notification["title"]) ?></strong>
                </div>
                <?php if(isset($notification['start_date']) && $notification['start_date']): ?>
                  <div class="start-date-text">
                    <i class="fa-regular fa-calendar-check"></i> Starts: <?php echo date('M d, Y H:i', strtotime($notification['start_date'])); ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge-premium <?php echo $priorityClasses[$priority]; ?>">
                  <i class="fa-solid <?php echo $priorityIcons[$priority]; ?>"></i> <?php echo ucfirst($priority); ?>
                </span>
              </td>
              <td>
                <?php if (!empty($notification["action_link"])): ?>
                  <a href="<?php echo $notification["action_link"]; ?>" target="_blank" class="premium-action-link" title="<?php echo htmlspecialchars($notification["action_link"]); ?>">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    <?php
                      $linkText = str_replace(['https://', 'http://'], '', $notification["action_link"]);
                      echo strlen($linkText) > 18 ? substr($linkText, 0, 15) . '...' : $linkText;
                    ?>
                  </a>
                <?php else: ?>
                  <span class="text-muted"><i class="fa-solid fa-ban"></i> None</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <?php if($notification["isAllPage"]): ?>
                  <span class="badge-scope badge-scope-all" title="Displaying everywhere"><i class="fa-solid fa-earth-americas"></i> All Pages</span>
                <?php else: ?>
                  <span class="badge-scope badge-scope-custom" title="Displaying on selected pages"><i class="fa-solid fa-file-invoice"></i> Specific</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <?php if($notification["isAllUser"]): ?>
                  <span class="badge-scope badge-scope-users" title="Logged-in accounts only"><i class="fa-solid fa-user-lock"></i> Members</span>
                <?php else: ?>
                  <span class="badge-scope badge-scope-all" title="Everyone including guests"><i class="fa-solid fa-users"></i> All Visitors</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="expiry-date-tag <?php echo (strtotime($notification["expiry_date"]) < time()) ? 'expired' : ''; ?>">
                  <i class="fa-regular fa-clock"></i> <?php echo date('M d, Y', strtotime($notification["expiry_date"])) ?>
                </span>
              </td>
              <td>
                <div class="notif-performance-metrics">
                  <div class="metric-row">
                    <span class="metric-label"><i class="fa-solid fa-eye text-info"></i> Views:</span>
                    <strong><?php echo number_format($viewCount); ?></strong>
                  </div>
                  <div class="metric-row">
                    <span class="metric-label"><i class="fa-solid fa-arrow-pointer text-success"></i> Clicks:</span>
                    <strong><?php echo number_format($clickCount); ?> <span class="metric-ctr-pill"><?php echo $ctr; ?>% CTR</span></strong>
                  </div>
                </div>
              </td>
              <td class="text-center">
                <?php if($notification["status"] == 1): ?>
                  <span class="status-pill status-active"><span class="pulse-dot"></span> Active</span>
                <?php else: ?>
                  <span class="status-pill status-inactive">Inactive</span>
                <?php endif; ?>
              </td>
              <td class="text-right actions-column">
                <form action="<?php echo site_url("admin/broadcasts/delete") ?>" method="post" onsubmit="return confirm('Are you sure you want to delete this notification? This action cannot be undone.');" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ''; ?>">
                  <input type="hidden" name="notification_id" value="<?php echo $notification["id"] ?>">
                  <div class="actions-btn-group">
                    <a href="<?php echo site_url("admin/broadcasts/edit/".$notification["id"]) ?>" class="btn-action-premium edit" title="Edit Announcement">
                      <i class="fa-solid fa-pen-to-square"></i>
                    </a>
                    <button type="submit" class="btn-action-premium delete" title="Delete Announcement">
                      <i class="fa-solid fa-trash-can"></i>
                    </button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<style>
/* ==========================================================================
   PREMIUM CUSTOM STYLING FOR BROADCAST NOTIFICATIONS MANAGEMENT
   ========================================================================== */

.broadcasts-dashboard {
    background: #f8fafc;
    border-radius: 16px;
    padding: 10px;
}

/* Banner Header Layout */
.broadcasts-banner-card {
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 50%, #075985 100%);
    border-radius: 14px;
    padding: 28px 24px;
    margin-bottom: 24px;
    color: #ffffff;
    box-shadow: 0 8px 20px rgba(2, 132, 199, 0.15);
    position: relative;
    overflow: hidden;
}
.broadcasts-banner-card::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20%;
    width: 300px;
    height: 300px;
    background: radial-gradient(circle, rgba(255,255,255,0.12) 0%, transparent 70%);
    border-radius: 50%;
}
.banner-title {
    margin: 0 0 6px 0;
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.5px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.banner-subtitle {
    margin: 0;
    font-size: 14px;
    opacity: 0.9;
}
.btn-premium-create {
    background: #ffffff;
    color: #0369a1;
    border: none;
    border-radius: 10px;
    padding: 12px 22px;
    font-size: 13.5px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
    transition: transform 0.2s, box-shadow 0.2s, background-color 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none !important;
}
.btn-premium-create:hover {
    background-color: #f1f5f9;
    color: #0284c7;
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
}

/* Stats Cards Section */
.stat-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.01), 0 2px 4px -1px rgba(0, 0, 0, 0.006);
    transition: transform 0.2s;
}
.stat-card:hover {
    transform: translateY(-2px);
}
.stat-icon {
    width: 46px;
    height: 46px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}
.icon-active { color: #10b981; background: #ecfdf5; }
.icon-views { color: #0284c7; background: #e0f2fe; }
.icon-clicks { color: #f59e0b; background: #fef3c7; }
.icon-ctr { color: #8b5cf6; background: #f5f3ff; }

.stat-info h3 {
    margin: 0 0 2px 0;
    font-size: 20px;
    font-weight: 700;
    color: #0f172a;
}
.stat-total {
    font-size: 13px;
    color: #94a3b8;
    font-weight: 500;
}
.stat-info p {
    margin: 0;
    font-size: 12.5px;
    color: #64748b;
    font-weight: 500;
}

/* Table Wrapper Card */
.table-wrapper-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 24px;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.02);
}
.card-header-premium {
    border-bottom: 1px solid #f1f5f9;
    padding-bottom: 16px;
    margin-bottom: 8px;
}
.card-header-premium h5 {
    font-size: 16px;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Data Table Restyling */
.premium-data-table {
    border-collapse: separate;
    border-spacing: 0 10px;
    margin-top: -10px;
}
.premium-data-table thead th {
    border: none !important;
    font-size: 11.5px;
    font-weight: 800;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    padding: 12px 16px;
}
.premium-data-table tbody tr {
    background: #ffffff;
    transition: background-color 0.2s, box-shadow 0.2s;
}
.premium-data-table tbody td {
    padding: 16px;
    vertical-align: middle;
    border-top: 1px solid #f1f5f9 !important;
    border-bottom: 1px solid #f1f5f9 !important;
}
.premium-data-table tbody tr td:first-child {
    border-left: 1px solid #f1f5f9 !important;
    border-radius: 10px 0 0 10px;
}
.premium-data-table tbody tr td:last-child {
    border-right: 1px solid #f1f5f9 !important;
    border-radius: 0 10px 10px 0;
}
.table-row-hover:hover {
    background-color: #f8fafc !important;
    box-shadow: inset 0 0 0 1px rgba(2, 132, 199, 0.08);
}

/* Notif Details Cell */
.notif-title-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}
.icon-indicator-bullet {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
}
.notif-title-text {
    color: #1e293b;
    font-size: 14px;
}
.start-date-text {
    font-size: 11.5px;
    color: #64748b;
    margin-top: 4px;
    margin-left: 16px;
}

/* Premium Badges */
.badge-premium {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 8px;
    font-size: 11.5px;
    font-weight: 700;
}
.priority-badge-low { color: #64748b; background: #f1f5f9; }
.priority-badge-normal { color: #0284c7; background: #e0f2fe; }
.priority-badge-high { color: #d97706; background: #fef3c7; }
.priority-badge-urgent { color: #e11d48; background: #ffe4e6; }

/* Custom Action Link Styling */
.premium-action-link {
    color: #0284c7;
    font-weight: 600;
    font-size: 12.5px;
    text-decoration: none !important;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: color 0.15s;
}
.premium-action-link:hover {
    color: #0369a1;
}

/* Badge Scope tags */
.badge-scope {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
}
.badge-scope-all { color: #0f766e; background: #ccfbf1; }
.badge-scope-custom { color: #6d28d9; background: #f3e8ff; }
.badge-scope-users { color: #b45309; background: #fef3c7; }

/* Expiry Tags */
.expiry-date-tag {
    font-size: 12.5px;
    font-weight: 600;
    color: #475569;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.expiry-date-tag.expired {
    color: #ef4444;
}

/* Performance Columns */
.notif-performance-metrics {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.metric-row {
    font-size: 12px;
    color: #334155;
    display: flex;
    justify-content: space-between;
}
.metric-label {
    color: #64748b;
    font-weight: 500;
}
.metric-ctr-pill {
    background: #dcfce7;
    color: #15803d;
    padding: 1px 5px;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 700;
    margin-left: 4px;
}

/* Status Pill Indicators */
.status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11.5px;
    font-weight: 700;
}
.status-active {
    color: #065f46;
    background: #d1fae5;
}
.status-inactive {
    color: #374151;
    background: #f3f4f6;
}
.pulse-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #059669;
    animation: active-pulse 1.8s infinite;
}
@keyframes active-pulse {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(5, 150, 105, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 5px rgba(5, 150, 105, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(5, 150, 105, 0); }
}

/* Column Actions styling */
.actions-btn-group {
    display: inline-flex;
    gap: 6px;
}
.btn-action-premium {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    cursor: pointer;
    font-size: 13px;
    transition: all 0.2s;
    text-decoration: none !important;
}
.btn-action-premium.edit {
    color: #0284c7;
}
.btn-action-premium.edit:hover {
    border-color: #0284c7;
    background: #f0f9ff;
}
.btn-action-premium.delete {
    color: #ef4444;
}
.btn-action-premium.delete:hover {
    border-color: #ef4444;
    background: #fef2f2;
}

/* Empty State Table */
.empty-table-state i {
    font-size: 40px;
    color: #94a3b8;
    margin-bottom: 12px;
}
.empty-table-state p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
    font-weight: 500;
}
</style>

<?php include 'footer.php'; ?>