<?php include 'header.php'; ?>
<?php
require_once __DIR__ . '/../../lib/broadcast_helpers.php';

$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$notifications = is_array($notifications ?? null) ? $notifications : [];
$pageNames = is_array($pageNames ?? null) ? $pageNames : [];
$csrf = $e($_SESSION["csrf_token"] ?? '');

$stateCounts = ['live' => 0, 'scheduled' => 0, 'draft' => 0, 'expired' => 0];
$totalViews = 0;
$totalClicks = 0;
$totalDismissed = 0;
foreach ($notifications as $i => $notif) {
    $state = broadcast_state($notif);
    $notifications[$i]['_state'] = $state;
    $stateCounts[$state]++;
    $totalViews += (int) ($notif['view_count'] ?? 0);
    $totalClicks += (int) ($notif['click_count'] ?? 0);
    $totalDismissed += (int) ($notif['dismiss_count'] ?? 0);
}
$totalBroadcasts = count($notifications);
$overallCTR = $totalViews > 0 ? round(($totalClicks / $totalViews) * 100, 1) : 0;
$dismissRate = $totalViews > 0 ? round(($totalDismissed / $totalViews) * 100, 1) : 0;

$stateMeta = [
    'live' => ['Live', 'fa-tower-broadcast'],
    'scheduled' => ['Scheduled', 'fa-clock'],
    'draft' => ['Paused', 'fa-pause'],
    'expired' => ['Expired', 'fa-hourglass-end'],
];
$priorityMeta = [
    'low' => ['Low', 'fa-arrow-down'],
    'normal' => ['Normal', 'fa-minus'],
    'high' => ['High', 'fa-arrow-up'],
    'urgent' => ['Urgent', 'fa-circle-exclamation'],
];
$iconMeta = [
    'info' => 'fa-circle-info', 'success' => 'fa-circle-check', 'warning' => 'fa-circle-exclamation',
    'error' => 'fa-triangle-exclamation', 'question' => 'fa-circle-question',
];
$today = new DateTimeImmutable('today');
$relativeDays = static function (string $date) use ($today): string {
    $target = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    if (!$target) {
        return '';
    }
    $days = (int) $today->diff($target)->format('%r%a');
    if ($days === 0) return 'today';
    if ($days === 1) return 'tomorrow';
    if ($days === -1) return 'yesterday';
    return $days > 0 ? 'in ' . $days . ' days' : abs($days) . ' days ago';
};
?>

<div class="container-fluid bc-page" id="broadcastsPage">

  <header class="bc-hero">
    <div class="bc-hero-text">
      <span class="bc-eyebrow"><i class="fa-solid fa-bullhorn"></i> Communication</span>
      <h1>Broadcasts</h1>
      <p>Popup announcements shown to visitors and members across your panel. Schedule them, target pages, and track how people respond.</p>
    </div>
    <div class="bc-hero-actions">
      <a href="<?php echo site_url("admin/broadcasts/create"); ?>" class="bc-btn bc-btn-primary">
        <i class="fa-solid fa-plus"></i> New broadcast
      </a>
    </div>
  </header>

  <?php if (!empty($broadcastFlash)): ?>
    <div class="bc-alert bc-alert-<?php echo $e($broadcastFlash['type']); ?>" role="<?php echo $broadcastFlash['type'] === 'error' ? 'alert' : 'status'; ?>">
      <i class="fa-solid <?php echo $broadcastFlash['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'; ?>"></i>
      <span><?php echo $e($broadcastFlash['text']); ?></span>
      <button type="button" class="bc-alert-close" aria-label="Dismiss message">&times;</button>
    </div>
  <?php endif; ?>

  <section class="bc-stats" aria-label="Broadcast statistics">
    <div class="bc-stat">
      <span class="bc-stat-icon tone-green"><i class="fa-solid fa-tower-broadcast"></i></span>
      <div>
        <div class="bc-stat-value"><?php echo $stateCounts['live']; ?><small> / <?php echo $totalBroadcasts; ?></small></div>
        <div class="bc-stat-label">Live right now</div>
        <?php if ($stateCounts['scheduled'] > 0): ?><div class="bc-stat-sub"><?php echo $stateCounts['scheduled']; ?> scheduled</div><?php endif; ?>
      </div>
    </div>
    <div class="bc-stat">
      <span class="bc-stat-icon tone-blue"><i class="fa-solid fa-eye"></i></span>
      <div>
        <div class="bc-stat-value"><?php echo number_format($totalViews); ?></div>
        <div class="bc-stat-label">Total views</div>
      </div>
    </div>
    <div class="bc-stat">
      <span class="bc-stat-icon tone-amber"><i class="fa-solid fa-arrow-pointer"></i></span>
      <div>
        <div class="bc-stat-value"><?php echo number_format($totalClicks); ?></div>
        <div class="bc-stat-label">Button clicks</div>
      </div>
    </div>
    <div class="bc-stat">
      <span class="bc-stat-icon tone-violet"><i class="fa-solid fa-chart-line"></i></span>
      <div>
        <div class="bc-stat-value"><?php echo $overallCTR; ?>%</div>
        <div class="bc-stat-label">Click-through rate</div>
        <div class="bc-stat-sub"><?php echo $dismissRate; ?>% dismissed</div>
      </div>
    </div>
  </section>

  <section class="bc-card">
    <div class="bc-toolbar">
      <div class="bc-tabs" role="tablist" aria-label="Filter by status">
        <button type="button" class="bc-tab is-active" data-filter="all" role="tab" aria-selected="true">All <span><?php echo $totalBroadcasts; ?></span></button>
        <?php foreach ($stateMeta as $key => [$label]): ?>
          <button type="button" class="bc-tab" data-filter="<?php echo $key; ?>" role="tab" aria-selected="false"><?php echo $label; ?> <span><?php echo $stateCounts[$key]; ?></span></button>
        <?php endforeach; ?>
      </div>
      <div class="bc-toolbar-right">
        <label class="bc-search">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="search" id="bcSearch" placeholder="Search title or message" aria-label="Search broadcasts">
        </label>
        <select id="bcPriorityFilter" class="bc-select" aria-label="Filter by priority">
          <option value="">Any priority</option>
          <?php foreach ($priorityMeta as $key => [$label]): ?>
            <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <form id="bcBulkForm" action="<?php echo site_url("admin/broadcasts/bulk"); ?>" method="post" class="bc-bulkbar" hidden>
      <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
      <span class="bc-bulk-count"><strong id="bcSelectedCount">0</strong> selected</span>
      <button type="submit" name="bulk_action" value="activate" class="bc-btn bc-btn-ghost"><i class="fa-solid fa-play"></i> Activate</button>
      <button type="submit" name="bulk_action" value="deactivate" class="bc-btn bc-btn-ghost"><i class="fa-solid fa-pause"></i> Pause</button>
      <button type="submit" name="bulk_action" value="delete" class="bc-btn bc-btn-danger-ghost" data-confirm="Delete the selected broadcasts? This cannot be undone."><i class="fa-solid fa-trash-can"></i> Delete</button>
      <button type="button" class="bc-link-btn" id="bcClearSelection">Clear</button>
    </form>

    <?php if ($totalBroadcasts === 0): ?>
      <div class="bc-empty">
        <div class="bc-empty-icon"><i class="fa-solid fa-bullhorn"></i></div>
        <h3>No broadcasts yet</h3>
        <p>Announce maintenance windows, promotions or new services with a popup your users can't miss.</p>
        <a href="<?php echo site_url("admin/broadcasts/create"); ?>" class="bc-btn bc-btn-primary"><i class="fa-solid fa-plus"></i> Create your first broadcast</a>
      </div>
    <?php else: ?>
      <div class="bc-table-wrap">
        <table class="bc-table">
          <thead>
            <tr>
              <th class="bc-col-check"><input type="checkbox" id="bcSelectAll" aria-label="Select all visible broadcasts"></th>
              <th>Broadcast</th>
              <th>Status</th>
              <th>Audience</th>
              <th>Schedule</th>
              <th>Performance</th>
              <th class="bc-col-actions"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($notifications as $n):
              $id = (int) $n['id'];
              $state = $n['_state'];
              $priority = isset($priorityMeta[$n['priority'] ?? '']) ? $n['priority'] : 'normal';
              $icon = $iconMeta[$n['icon'] ?? ''] ?? 'fa-bell';
              $views = (int) ($n['view_count'] ?? 0);
              $clicks = (int) ($n['click_count'] ?? 0);
              $dismissed = (int) ($n['dismiss_count'] ?? 0);
              $ctr = $views > 0 ? round(($clicks / $views) * 100, 1) : 0;
              $excerpt = broadcast_plain_text((string) ($n['description'] ?? ''), 90);
              $selectedPages = json_decode((string) ($n['allPages'] ?? ''), true) ?: [];
              $pageLabels = array_map(static fn ($p) => $pageNames[(string) $p] ?? (string) $p, $selectedPages);
              $isAllPage = (string) ($n['isAllPage'] ?? '0') === '1';
              $membersOnly = (string) ($n['isAllUser'] ?? '0') === '1';
              $expiry = (string) ($n['expiry_date'] ?? '');
              $start = (string) ($n['start_date'] ?? '');
              $search = mb_strtolower(($n['title'] ?? '') . ' ' . $excerpt);
          ?>
            <tr class="bc-row" data-state="<?php echo $state; ?>" data-priority="<?php echo $e($priority); ?>" data-search="<?php echo $e($search); ?>">
              <td class="bc-col-check"><input type="checkbox" class="bc-row-check" value="<?php echo $id; ?>" aria-label="Select broadcast <?php echo $id; ?>"></td>
              <td class="bc-col-main" data-label="Broadcast">
                <div class="bc-title-cell">
                  <span class="bc-type-icon type-<?php echo $e($n['icon'] ?? 'info'); ?>"><i class="fa-solid <?php echo $icon; ?>"></i></span>
                  <div class="bc-title-text">
                    <a href="<?php echo site_url("admin/broadcasts/edit/" . $id); ?>" class="bc-title-link"><?php echo $e($n['title'] ?? ''); ?></a>
                    <?php if ($excerpt !== ''): ?><div class="bc-excerpt"><?php echo $e($excerpt); ?></div><?php endif; ?>
                    <div class="bc-meta">
                      <span class="bc-chip prio-<?php echo $priority; ?>"><i class="fa-solid <?php echo $priorityMeta[$priority][1]; ?>"></i> <?php echo $priorityMeta[$priority][0]; ?></span>
                      <?php if (!empty($n['action_link'])): ?>
                        <a class="bc-chip bc-chip-link" href="<?php echo $e($n['action_link']); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo $e($n['action_link']); ?>">
                          <i class="fa-solid fa-link"></i> <?php echo $e(parse_url((string) $n['action_link'], PHP_URL_HOST) ?: 'Link'); ?>
                        </a>
                      <?php endif; ?>
                      <span class="bc-id">#<?php echo $id; ?></span>
                    </div>
                  </div>
                </div>
              </td>
              <td data-label="Status">
                <span class="bc-state state-<?php echo $state; ?>"><i class="fa-solid <?php echo $stateMeta[$state][1]; ?>"></i> <?php echo $stateMeta[$state][0]; ?></span>
              </td>
              <td data-label="Audience">
                <div class="bc-audience">
                  <span><i class="fa-solid <?php echo $membersOnly ? 'fa-user-lock' : 'fa-users'; ?>"></i> <?php echo $membersOnly ? 'Members only' : 'Everyone'; ?></span>
                  <?php if ($isAllPage): ?>
                    <span class="bc-muted"><i class="fa-solid fa-globe"></i> All pages</span>
                  <?php else: ?>
                    <span class="bc-muted" title="<?php echo $e(implode(', ', $pageLabels)); ?>"><i class="fa-regular fa-file-lines"></i>
                      <?php echo $pageLabels ? $e(count($pageLabels) === 1 ? $pageLabels[0] : count($pageLabels) . ' pages') : 'No pages'; ?>
                    </span>
                  <?php endif; ?>
                </div>
              </td>
              <td data-label="Schedule">
                <div class="bc-schedule">
                  <?php if ($start !== '' && strtotime($start)): ?>
                    <span class="bc-muted"><i class="fa-regular fa-calendar"></i> From <?php echo date('M j, H:i', strtotime($start)); ?></span>
                  <?php endif; ?>
                  <?php if ($expiry !== '' && strtotime($expiry)): ?>
                    <span class="<?php echo $state === 'expired' ? 'bc-text-danger' : ''; ?>"><i class="fa-regular fa-clock"></i> Until <?php echo date('M j, Y', strtotime($expiry)); ?></span>
                    <span class="bc-muted bc-small"><?php echo $state === 'expired' ? 'Expired ' : 'Ends '; ?><?php echo $relativeDays($expiry); ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td data-label="Performance">
                <div class="bc-perf">
                  <div class="bc-perf-nums">
                    <span title="Views"><i class="fa-solid fa-eye"></i> <?php echo number_format($views); ?></span>
                    <span title="Clicks"><i class="fa-solid fa-arrow-pointer"></i> <?php echo number_format($clicks); ?></span>
                    <span title="Dismissed"><i class="fa-solid fa-xmark"></i> <?php echo number_format($dismissed); ?></span>
                  </div>
                  <div class="bc-ctr" title="Click-through rate">
                    <div class="bc-ctr-bar"><span style="width: <?php echo min(100, $ctr); ?>%"></span></div>
                    <strong><?php echo $ctr; ?>%</strong>
                  </div>
                </div>
              </td>
              <td class="bc-col-actions">
                <div class="bc-actions">
                  <form action="<?php echo site_url("admin/broadcasts/toggle"); ?>" method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                    <input type="hidden" name="notification_id" value="<?php echo $id; ?>">
                    <?php if ((string) $n['status'] === '1'): ?>
                      <button type="submit" class="bc-icon-btn" title="Pause" aria-label="Pause broadcast <?php echo $id; ?>"><i class="fa-solid fa-pause"></i></button>
                    <?php else: ?>
                      <button type="submit" class="bc-icon-btn tone-go" title="Activate" aria-label="Activate broadcast <?php echo $id; ?>" <?php echo $state === 'draft' && $expiry < date('Y-m-d') ? 'disabled' : ''; ?>><i class="fa-solid fa-play"></i></button>
                    <?php endif; ?>
                  </form>
                  <a href="<?php echo site_url("admin/broadcasts/edit/" . $id); ?>" class="bc-icon-btn" title="Edit" aria-label="Edit broadcast <?php echo $id; ?>"><i class="fa-solid fa-pen"></i></a>
                  <div class="bc-menu">
                    <button type="button" class="bc-icon-btn bc-menu-toggle" aria-haspopup="true" aria-expanded="false" aria-label="More actions for broadcast <?php echo $id; ?>"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                    <div class="bc-menu-list" role="menu">
                      <form action="<?php echo site_url("admin/broadcasts/duplicate"); ?>" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                        <input type="hidden" name="notification_id" value="<?php echo $id; ?>">
                        <button type="submit" role="menuitem"><i class="fa-regular fa-copy"></i> Duplicate</button>
                      </form>
                      <form action="<?php echo site_url("admin/broadcasts/reset-stats"); ?>" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                        <input type="hidden" name="notification_id" value="<?php echo $id; ?>">
                        <button type="submit" role="menuitem" data-confirm="Reset views, clicks and dismissals for this broadcast?"><i class="fa-solid fa-rotate-left"></i> Reset stats</button>
                      </form>
                      <form action="<?php echo site_url("admin/broadcasts/delete"); ?>" method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                        <input type="hidden" name="notification_id" value="<?php echo $id; ?>">
                        <button type="submit" role="menuitem" class="is-danger" data-confirm="Delete &quot;<?php echo $e($n['title'] ?? ''); ?>&quot;? This cannot be undone."><i class="fa-solid fa-trash-can"></i> Delete</button>
                      </form>
                    </div>
                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <div class="bc-no-match" id="bcNoMatch" hidden>
          <i class="fa-solid fa-filter-circle-xmark"></i>
          <p>No broadcasts match these filters.</p>
          <button type="button" class="bc-link-btn" id="bcResetFilters">Reset filters</button>
        </div>
      </div>
    <?php endif; ?>
  </section>
</div>

<link rel="stylesheet" href="/assets/css/admin/broadcasts.css?v=20261122">

<?php $deferAdminDocumentClose = true; include 'footer.php'; ?>

<script src="/assets/js/admin/broadcasts-list.js?v=20261122"></script>
</body>
</html>
