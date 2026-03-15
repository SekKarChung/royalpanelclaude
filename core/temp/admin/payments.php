<?php include 'header.php'; ?>

<style>
/* Minimal, professional tweaks */
table.table {
    margin-bottom: 100px;
}

/* CRITICAL FIX: Remove overflow constraints on larger screens */
@media (min-width: 768px) {
    .table-responsive {
        overflow: visible !important; /* Allow dropdowns to fully escape */
        -webkit-overflow-scrolling: auto;
    }
}

/* For mobile/small screens, maintain horizontal scroll but allow vertical overflow */
@media (max-width: 767px) {
    .table-responsive {
        overflow-x: auto;
        overflow-y: visible;
        position: relative;
        -webkit-overflow-scrolling: touch;
    }
}

/* Sticky header baseline */
.table thead th {
    position: sticky;
    top: 0;
    background: #f8f9fa;
    z-index: 1; /* baseline */
    overflow: visible; /* let menus paint outside the cell */
}

/* When a header dropdown is open, raise that <th> above siblings */
.table thead th.dropdown-open {
    z-index: 3000;
}

/* Header dropdown container: position static so the menu can escape */
.table thead th .dropdown {
    position: static;
}

/* Header dropdown menu with dynamic positioning */
.table thead th .dropdown-menu {
    z-index: 3001;
    position: absolute !important;
    max-height: 400px; /* Default max height */
    overflow-y: auto;
    overflow-x: hidden;
    min-width: 160px;
    padding-top: 0;
}

/* Dynamic max-height will be set by JavaScript */
.table thead th .dropdown-menu.calculated-height {
    /* Height will be set inline by JS */
}

/* Search row inside dropdown */
.dropdown-menu .search-in-dropdown {
    position: sticky;
    top: 0;
    background: #fff;
    z-index: 10;
    padding: 6px;
    border-bottom: 1px solid #ccc;
    margin: 0;
}

.dropdown-menu .search-in-dropdown input {
    width: 100%;
    border-radius: 4px;
    border: 1px solid #ccc;
    padding: 6px 8px;
}

/* Table header links/buttons */
.table thead th a {
    color: #333;
    text-decoration: none;
}

.table thead th a .fa {
    margin-left: 5px;
}

.table th, .table td {
    vertical-align: middle;
}

.text-nowrap {
    white-space: nowrap;
}

.text-mono {
    font-variant-numeric: tabular-nums;
}

.note-truncate {
    max-width: 320px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding: 10px 0;
}

.toolbar .pull-right {
    margin-left: auto;
}

.nav.nav-tabs {
    margin-bottom: 10px;
}

.badge-pill {
    border-radius: 10px;
    padding: 3px 8px;
}

.table thead th .btn.btn-header {
    background: #fff;
    border: 1px solid #d0d5dd;
    color: #344054;
    font-weight: 600;
    padding: 4px 10px;
    line-height: 1.2;
    border-radius: 4px;
    box-shadow: none;
}

.table thead th .btn.btn-header:hover {
    background: #f3f4f6;
    border-color: #98a2b3;
    color: #111827;
}

.table thead th .btn.btn-header .caret {
    margin-left: 6px;
}

.table thead th .dropdown-toggle {
    text-decoration: none;
    color: #333;
    font-weight: bold;
    background: transparent;
    border: none;
    padding: 0;
}

.table thead th .dropdown-toggle:hover,
.table thead th .dropdown-toggle:focus {
    background: transparent;
    box-shadow: none;
}

.table thead th a .fa-solid {
    margin-left: 5px;
}

/* Ensure dropdowns on the right don't go off-screen */
.dropdown-menu-right {
    right: 0;
    left: auto !important;
}

/* Special handling for potentially long dropdowns */
.has-many-items {
    max-height: 60vh !important; /* Use viewport height */
}
</style>

<div class="container-fluid">

  <?php if (isset($success) && $success): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($successText, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>

  <?php if (isset($error) && $error): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>

  <ul class="nav nav-tabs">
    <li class="p-b">
      <button class="btn btn-default" data-toggle="modal" data-target="#modalDiv" data-action="payment_new">
        <span class="export-title">Add/Remove Balance</span>
      </button>
    </li>

    <li class="pull-right custom-search">
      <form class="form-inline" action="<?php echo site_url('admin/payments/online') ?>" method="get" role="search" aria-label="Payments search">
        <div class="input-group">
          <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search_word ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Search…" aria-label="Search">
          <span class="input-group-btn search-select-wrap">
            <select class="form-control search-select" name="search_type" aria-label="Search field">
              <option value="username" <?php if ($search_where == 'username') echo 'selected'; ?>>Username</option>
              <option value="payment_id" <?php if ($search_where == 'payment_id') echo 'selected'; ?>>Payment ID</option>
              <option value="payment_note" <?php if ($search_where == 'payment_note') echo 'selected'; ?>>Memo</option>
              <option value="payment_ip" <?php if ($search_where == 'payment_ip') echo 'selected'; ?>>Payment IP</option>
            </select>
            <button type="submit" class="btn btn-default" aria-label="Search">
              <span class="fa fa-search" aria-hidden="true"></span>
            </button>
          </span>
        </div>
      </form>
    </li>

    <li class="pull-right export-li">
      <a href="/admin/payments/bank" class="export">
        <span class="export-title">
          <?php $bankPend = countRow(['table'=>'payments','where'=>['payment_method'=>7,'payment_status'=>1]]); ?>
          <?php if ($bankPend): ?>
            <span class="badge badge-pill" style="background-color:#f0ad4e"><?php echo (int)$bankPend; ?></span>
          <?php endif; ?>
          Bank Payment Notifications
        </span>
      </a>
    </li>
  </ul>

  <div class="toolbar">
    <div class="text-muted">Payments</div>
    <div class="pull-right text-muted">
      <?php
        $from = (($paginationArr['current'] - 1) * max(1, (int)($paginationArr['per_page'] ?? 0))) + 1;
        $to = $from + count($payments) - 1;
      ?>
      <?php if (!empty($payments)): ?>
        Showing <?php echo (int)$from; ?>–<?php echo (int)$to; ?>
      <?php endif; ?>
    </div>
  </div>

  <?php
    // Helper function to generate sorting links
    function get_sort_link($field, $current_sort, $current_dir) {
      $params = $_GET;
      $dir = ($current_sort == $field && $current_dir == 'asc') ? 'desc' : 'asc';
      $params['sort'] = $field;
      $params['dir'] = $dir;
      return site_url('admin/payments/online') . '?' . http_build_query($params);
    }
    
    // Helper function to generate filter links
    function get_filter_link($field, $value) {
        $params = $_GET;
        if (isset($params[$field]) && $params[$field] == $value) {
            unset($params[$field]); // Unset to clear filter
        } else {
            $params[$field] = $value;
        }
        return site_url('admin/payments/online') . '?' . http_build_query($params);
    }
    
    $current_sort = $_GET['sort'] ?? 'payment_id';
    $current_dir = $_GET['dir'] ?? 'desc';
  ?>

  <div class="table-responsive">
    <table class="table table-striped table-hover">
      <thead>
        <tr>
          <th class="p-l" scope="col">
            <a href="<?php echo get_sort_link('payment_id', $current_sort, $current_dir); ?>">
              ID <?php
                if ($current_sort == 'payment_id') {
                  echo '<i class="fa ' . ($current_dir == 'asc' ? 'fa-sort-asc' : 'fa-sort-desc') . '"></i>';
                } else {
                  echo '<i class="fa fa-sort"></i>';
                }
              ?>
            </a>
          </th>
          <th scope="col">User</th>
          <th scope="col" class="text-right">Balance</th>
          <th scope="col" class="text-right">Amount</th>
          
          <!-- Method -->
          <th scope="col">
            <div class="dropdown">
              <button class="btn btn-default btn-xs btn-header dropdown-toggle" type="button" data-toggle="dropdown" aria-expanded="false">
                Method <span class="caret"></span>
              </button>
              <ul class="dropdown-menu <?php echo (count($all_methods) > 10) ? 'has-many-items' : ''; ?>">
                <li class="search-in-dropdown"><input type="text" class="form-control" placeholder="Search..." onkeyup="filterDropdown(this)"></li>
                <li><a href="<?php echo get_filter_link('method', ''); ?>">All (<?php echo array_sum($method_counts_raw); ?>)</a></li>
                <?php foreach($all_methods as $id => $name): ?>
                  <li class="<?php if(isset($_GET['method']) && $_GET['method'] == $id) echo 'active'; ?>"><a href="<?php echo get_filter_link('method', $id); ?>"><?php echo $name; ?> (<?php echo $method_counts_raw[$id] ?? 0; ?>)</a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </th>
          
          <!-- Status -->
          <th scope="col">
            <div class="dropdown">
              <button class="btn btn-default btn-xs btn-header dropdown-toggle" type="button" data-toggle="dropdown" aria-expanded="false">
                Status <span class="caret"></span>
              </button>
              <ul class="dropdown-menu">
                <li><a href="<?php echo get_filter_link('status', ''); ?>">All (<?php echo array_sum($status_counts_raw); ?>)</a></li>
                <?php foreach($status_list as $id => $name): ?>
                  <li class="<?php if(isset($_GET['status']) && $_GET['status'] == $id) echo 'active'; ?>"><a href="<?php echo get_filter_link('status', $id); ?>"><?php echo $name; ?> (<?php echo $status_counts_raw[$id] ?? 0; ?>)</a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </th>
          
          <!-- Fraud risk -->
          <th scope="col">
            <div class="dropdown">
              <button class="btn btn-default btn-xs btn-header dropdown-toggle" type="button" data-toggle="dropdown" aria-expanded="false">
                Fraud risk <span class="caret"></span>
              </button>
              <ul class="dropdown-menu">
                <li><a href="<?php echo get_filter_link('fraud', ''); ?>">All (<?php echo array_sum($fraud_risk_counts_raw); ?>)</a></li>
                <?php foreach($fraud_risk_list as $id => $name): ?>
                  <li class="<?php if(isset($_GET['fraud']) && $_GET['fraud'] == $id) echo 'active'; ?>"><a href="<?php echo get_filter_link('fraud', $id); ?>"><?php echo $name; ?> (<?php echo $fraud_risk_counts_raw[$id] ?? 0; ?>)</a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </th>
          
          <th scope="col">Memo</th>
          <th scope="col" class="text-nowrap">
            <a href="<?php echo get_sort_link('payment_create_date', $current_sort, $current_dir); ?>">
              Created <?php
                if ($current_sort == 'payment_create_date') {
                  echo '<i class="fa ' . ($current_dir == 'asc' ? 'fa-sort-asc' : 'fa-sort-desc') . '"></i>';
                } else {
                  echo '<i class="fa fa-sort"></i>';
                }
              ?>
            </a>
          </th>
          <th scope="col" class="text-nowrap">
            <a href="<?php echo get_sort_link('payment_update_date', $current_sort, $current_dir); ?>">
              Updated <?php
                if ($current_sort == 'payment_update_date') {
                  echo '<i class="fa ' . ($current_dir == 'asc' ? 'fa-sort-asc' : 'fa-sort-desc') . '"></i>';
                } else {
                  echo '<i class="fa fa-sort"></i>';
                }
              ?>
            </a>
          </th>
          
          <!-- Mode -->
          <th scope="col">
            <div class="dropdown">
              <button class="btn btn-default btn-xs btn-header dropdown-toggle" type="button" data-toggle="dropdown" aria-expanded="false">
                Mode <span class="caret"></span>
              </button>
              <ul class="dropdown-menu dropdown-menu-right">
                <li><a href="<?php echo get_filter_link('mode', ''); ?>">All (<?php echo array_sum($mode_counts_raw); ?>)</a></li>
                <?php foreach($mode_counts_raw as $name => $count): 
                  $translated_name = $name;
                  if ($name == 'Otomatik') {
                    $translated_name = 'Automatic';
                  } elseif ($name == 'Manuel') {
                    $translated_name = 'Manual';
                  }
                ?>
                  <li class="<?php if(isset($_GET['mode']) && $_GET['mode'] == $name) echo 'active'; ?>"><a href="<?php echo get_filter_link('mode', $name); ?>"><?php echo $translated_name; ?> (<?php echo $count; ?>)</a></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </th>
          <th scope="col" class="text-right">Actions</th>
        </tr>
      </thead>

      <form id="changebulkForm" action="<?php echo site_url('admin/payments/online/multi-action') ?>" method="post">
        <tbody>
        <?php if (!empty($payments)): ?>
          <?php foreach ($payments as $payment): ?>
            <?php
              $pid = (int)$payment['payment_id'];
              $user = htmlspecialchars($payment['username'], ENT_QUOTES, 'UTF-8');
              $note = trim((string)$payment['payment_note']);
              $noteEsc = htmlspecialchars($note, ENT_QUOTES, 'UTF-8');
              
              $status_class = 'default';
              $status_text = 'Unknown';
              switch ($payment['payment_status']) {
                  case 1:
                      $status_class = 'warning';
                      $status_text = 'Pending';
                      break;
                  case 2:
                      $status_class = 'danger';
                      $status_text = 'Canceled';
                      break;
                  case 3:
                      $status_class = 'success';
                      $status_text = 'Completed';
                      break;
              }

              if ($payment['payment_method'] == 0) {
                $method = 'Bonus';
              } elseif ($payment['payment_method'] == -1) {
                $method = 'Free';
              } else {
                $method = htmlspecialchars($payment['method_name'], ENT_QUOTES, 'UTF-8');
              }

              $mode_raw = $payment['payment_mode'];
              if ($mode_raw == 'Otomatik') {
                $mode = 'Automatic';
              } else {
                $mode = 'Manual';
              }

              $isAuto = ($mode_raw == 'Otomatik');
              $created = htmlspecialchars($payment['payment_create_date'], ENT_QUOTES, 'UTF-8');
              $updated = htmlspecialchars($payment['payment_update_date'], ENT_QUOTES, 'UTF-8');
            ?>
            <tr>
              <td class="p-l"><?php echo $pid; ?></td>
              <td><?php echo $user; ?></td>
              <td class="text-right text-mono"><?php echo conrate($payment['client_balance']); ?></td>
              <td class="text-right text-mono"><?php echo conrate($payment['payment_amount']); ?></td>
              <td><?php echo $method; ?></td>
              <td><span class="label label-<?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
              <td><?php if ($payment['fraud_risk'] == 1): ?><span class="label label-danger">High</span><?php endif; ?></td>
              <td>
                <?php if ($note !== ''): ?>
                  <span class="note-truncate" data-toggle="tooltip" title="<?php echo $noteEsc; ?>">
                    <?php echo $noteEsc; ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap"><?php echo $created; ?></td>
              <td class="text-nowrap"><?php echo $updated; ?></td>
              <td>
                <span class="label <?php echo $isAuto ? 'label-success' : 'label-default'; ?>">
                  <?php echo $mode; ?>
                </span>
              </td>
              <td class="service-block__action text-right">
                <div class="dropdown">
                  <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                     <span class="caret"></span>
                  </button>
                  <ul class="dropdown-menu dropdown-menu-right">
                    <?php if ($isAuto): ?>
                      <li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="payment_detail" data-id="<?php echo $pid; ?>">Payment details</a></li>
                    <?php endif; ?>
                    <li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="payment_edit" data-id="<?php echo $pid; ?>">Edit</a></li>
                  </ul>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="12" class="text-center text-muted">No payments found.</td></tr>
        <?php endif; ?>
        </tbody>
        <input type="hidden" name="bulkStatus" id="bulkStatus" value="0">
      </form>
    </table>
  </div>

  <?php if ($paginationArr['count'] > 1): ?>
    <div class="row">
      <div class="col-sm-8">
        <nav aria-label="Payments pagination">
          <ul class="pagination">
            <?php if ($paginationArr['current'] != 1): ?>
              <li class="prev"><a href="<?php echo site_url('admin/payments/online/1' . $search_link) ?>" aria-label="First">&laquo;</a></li>
              <li class="prev"><a href="<?php echo site_url('admin/payments/online/' . $paginationArr['previous'] . $search_link) ?>" aria-label="Previous">&lsaquo;</a></li>
            <?php endif; ?>

            <?php for ($page = 1; $page <= $pageCount; $page++): ?>
              <?php if ($page >= ($paginationArr['current'] - 9) && $page <= ($paginationArr['current'] + 9)): ?>
                <li class="<?php echo ($page == $paginationArr['current']) ? 'active' : ''; ?>">
                  <a href="<?php echo site_url('admin/payments/online/' . $page . $search_link) ?>" aria-label="Page <?php echo $page; ?>"><?php echo $page; ?></a>
                </li>
              <?php endif; ?>
            <?php endfor; ?>

            <?php if ($paginationArr['current'] != $paginationArr['count']): ?>
              <li class="next"><a href="<?php echo site_url('admin/payments/online/' . $paginationArr['next'] . $search_link) ?>" aria-label="Next">&rsaquo;</a></li>
              <li class="next"><a href="<?php echo site_url('admin/payments/online/' . $paginationArr['count'] . $search_link) ?>" aria-label="Last">&raquo;</a></li>
            <?php endif; ?>
          </ul>
        </nav>
      </div>
    </div>
  <?php endif; ?>

</div>

<script>
// Bootstrap tooltip for truncated notes
(function() {
  if (typeof $ !== 'undefined' && $.fn.tooltip) {
    $('[data-toggle="tooltip"]').tooltip();
  }
})();

// Filter dropdown search
function filterDropdown(input) {
  var filter = input.value.toUpperCase();
  var ul = input.parentElement.parentElement;
  var li = ul.getElementsByTagName("li");
  for (var i = 0; i < li.length; i++) {
    if (li[i].className.includes('search-in-dropdown')) continue;
    var a = li[i].getElementsByTagName("a")[0];
    li[i].style.display = a && a.innerHTML.toUpperCase().indexOf(filter) > -1 ? "" : "none";
  }
}

/* Enhanced dropdown handling for long menus and responsive tables */
(function ($) {
  if (!$) return;
  
  var $table = $('.table');
  
  // Handle dropdown shown event
  $table.on('shown.bs.dropdown', 'thead th .dropdown', function () {
    var $th = $(this).closest('th');
    var $menu = $(this).find('.dropdown-menu');
    var $btn = $(this).find('.dropdown-toggle');
    
    // Add class to elevate z-index
    $th.addClass('dropdown-open');
    
    // Force table-responsive to allow overflow on desktop
    if ($(window).width() >= 768) {
      $('.table-responsive').css('overflow', 'visible');
    }
    
    // Calculate available viewport space
    var btnOffset = $btn.offset();
    var btnHeight = $btn.outerHeight();
    var viewportHeight = $(window).height();
    var scrollTop = $(window).scrollTop();
    
    // Space calculations
    var spaceBelow = viewportHeight - (btnOffset.top - scrollTop + btnHeight);
    var spaceAbove = btnOffset.top - scrollTop;
    
    // Determine if menu has many items
    var itemCount = $menu.find('li').not('.search-in-dropdown').length;
    var isLongMenu = itemCount > 10 || $menu.hasClass('has-many-items');
    
    // Calculate optimal height
    var optimalHeight;
    if (isLongMenu) {
      // For long menus, use more of the viewport
      optimalHeight = Math.min(viewportHeight * 0.7, 500);
    } else {
      // For short menus, use natural height up to 400px
      optimalHeight = Math.min(400, itemCount * 35 + 50); // ~35px per item + search
    }
    
    // Position dropdown based on available space
    if (spaceBelow < optimalHeight && spaceAbove > spaceBelow) {
      // Show above if more space there
      var maxHeightAbove = Math.min(optimalHeight, spaceAbove - 20);
      $menu.css({
        'max-height': maxHeightAbove + 'px',
        'top': 'auto',
        'bottom': '100%',
        'position': 'absolute'
      }).addClass('calculated-height');
    } else {
      // Show below (default)
      var maxHeightBelow = Math.min(optimalHeight, spaceBelow - 20);
      $menu.css({
        'max-height': maxHeightBelow + 'px',
        'top': '100%',
        'bottom': 'auto',
        'position': 'absolute'
      }).addClass('calculated-height');
    }
    
    // Ensure horizontal visibility
    setTimeout(function() {
      var menuOffset = $menu.offset();
      if (menuOffset) {
        var menuWidth = $menu.outerWidth();
        var windowWidth = $(window).width();
        
        // Adjust if menu goes off right edge
        if (menuOffset.left + menuWidth > windowWidth - 20) {
          $menu.css({
            'left': 'auto',
            'right': '0'
          });
        }
        
        // Adjust if menu goes off left edge
        if (menuOffset.left < 10) {
          $menu.css({
            'left': '0',
            'right': 'auto'
          });
        }
      }
    }, 10);
  });
  
  // Handle dropdown hidden event
  $table.on('hidden.bs.dropdown', 'thead th .dropdown', function () {
    $(this).closest('th').removeClass('dropdown-open');
    $(this).find('.dropdown-menu').removeClass('calculated-height').css({
      'max-height': '',
      'top': '',
      'bottom': '',
      'left': '',
      'right': '',
      'position': ''
    });
    
    // Restore table-responsive overflow on mobile
    if ($(window).width() < 768) {
      $('.table-responsive').css('overflow', '');
    }
  });
  
  // Handle window resize - recalculate open dropdowns
  var resizeTimer;
  $(window).on('resize', function() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function() {
      // Close and reopen any open dropdowns to recalculate position
      $('.table thead th.dropdown-open .dropdown').each(function() {
        var $dropdown = $(this);
        if ($dropdown.hasClass('open')) {
          $dropdown.find('.dropdown-toggle').dropdown('toggle');
          setTimeout(function() {
            $dropdown.find('.dropdown-toggle').dropdown('toggle');
          }, 10);
        }
      });
    }, 250);
  });
  
  // Prevent dropdown from closing when clicking search input
  $('.dropdown-menu .search-in-dropdown input').on('click', function(e) {
    e.stopPropagation();
  });
  
})(window.jQuery);
</script>

<?php include 'footer.php'; ?>