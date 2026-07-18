<?php include 'header.php'; ?>
<div class="container-fluid">
        <?php if( isset($success) && $success ): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if( isset($error) && $error ): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>

        <!-- Tasks toolbar: search form (right) -->
        <style>
        .orders-toolbar {
          display: flex;
          align-items: center;
          justify-content: space-between;
          flex-wrap: wrap;
          gap: 12px;
        }
        .orders-toolbar__left { display: flex; flex-wrap: wrap; gap: 6px; }
        .orders-toolbar__right { margin-left: auto; }
        .orders-toolbar .input-group > .form-control { min-width: 220px; }
        .orders-toolbar__right .orders-search-form .form-group {
          display: inline-block;
          vertical-align: middle;
        }
        .orders-search-form .form-group { margin: 0; }
        .orders-search-form {
          display: flex;
          align-items: center;
          gap: 0;
          font-size: 14px;
        }
        .orders-search__select,
        .orders-search__input,
        .orders-search__btn {
          height: 34px;
          vertical-align: middle;
          margin: 0;
        }
        .orders-search__select-wrapper {
          position: relative;
          display: inline-block;
          vertical-align: middle;
        }
        .orders-search__select-wrapper::after {
          content: '\f0d7';
          font-family: "Font Awesome 5 Pro", "FontAwesome", sans-serif;
          font-weight: 900;
          position: absolute;
          right: 12px;
          top: 50%;
          transform: translateY(-50%);
          pointer-events: none;
          color: #555;
        }
        .orders-search__select {
          border-radius: 0px;
          -webkit-appearance: none;
          -moz-appearance: none;
          appearance: none;
          padding-right: 28px;
        }
        .orders-search__input {
          border-radius: 0;
          min-width: 260px;
          border-top-left-radius: 6px;
          border-bottom-left-radius: 6px;
          border-right: 0;
        }
        .orders-search__btn {
          border-top-left-radius: 0;
          border-bottom-left-radius: 0;
          line-height: 1.42857143;
          padding: 6px 12px;
        }
        .search-input-wrapper {
          position: relative;
          display: inline-block;
        }
        .search-input-wrapper .search-icon {
          position: absolute;
          top: 50%;
          left: 10px;
          transform: translateY(-50%);
          color: #aaa;
          pointer-events: none;
          font-size: 14px;
        }
        .orders-search__input {
          padding-left: 32px;
        }
        </style>

        <style>
/* =========================
   ORDERS TABLE — CLEAN BASE
   ========================= */

.table.order-table {
  table-layout: fixed;
  width: 100%;
  font-size: 13px;
  border-collapse: collapse;
  color: #212529;
  word-wrap: break-word;
  overflow-wrap: break-word;
}

.table.order-table thead th {
  position: sticky;
  top: 0;
  z-index: 3;
  background: #f8f9fa;
  padding: 10px 10px;
  border-bottom: 2px solid #dee2e6;
  text-align: left;
  vertical-align: middle;
}

.table.order-table th,
.table.order-table td {
  padding: 8px 10px;
  vertical-align: top;
  line-height: 1.35;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}

@media (max-width: 1200px){
  .table.order-table { font-size: 12.5px; }
  .table.order-table th, .table.order-table td { padding: 7px 8px; }
}
@media (max-width: 992px){
  .table.order-table { font-size: 12px; }
  .table.order-table th, .table.order-table td { padding: 6px 8px; }
}

/* Keep Actions column compact */
.service-block__action { white-space: nowrap; }

/* Monospace for numeric IDs */
.cell--mono { font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; }

/* Bottom subtext inside a cell */
.table.order-table td.td-has-sub { position: relative; padding-bottom: 28px; }
.table.order-table td.td-has-sub .sub {
  position: absolute; left: 10px; right: 10px; bottom: 6px;
  color: #8b8b8b; font-size: 12px; margin: 0;
}

/* Link wrapping */
.cell--link {
  position: relative;
  max-width: 0;
  width: 100%;
}
.cell--link .link-wrap {
  display: flex;
  align-items: center;
  gap: 6px;
  word-wrap: break-word;
  word-break: break-all;
  overflow-wrap: break-word;
  white-space: normal;
  line-height: 1.3;
}
.cell--link .link-text {
  word-wrap: break-word;
  word-break: break-all;
  overflow-wrap: break-word;
  white-space: normal;
  flex: 1;
  min-width: 0;
}
.cell--link .link-open-icon {
  opacity: 0;
  pointer-events: none;
  transition: opacity .15s ease-in-out;
  display: inline-flex;
  margin-left: 6px;
  line-height: 1;
  flex-shrink: 0;
}
.table.order-table tbody tr:hover td.cell--link .link-open-icon {
  opacity: 1;
  pointer-events: auto;
}

/* Service cell */
.service-cell {
  line-height: 1.3;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}
.service-cell .id-badge {
  display: inline-block; min-width: 40px; text-align: center;
  background: #f1f1f1; border-radius: 3px; padding: 2px 6px; margin-right: 6px;
  font-size: 12px; color: #555;
  flex-shrink: 0;
}
.service-cell .title {
  font-weight: 500;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}

/* Column widths */
.table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 45px !important; min-width: 45px !important; position: relative; z-index: 10; }
.table.order-table th:nth-child(2), .table.order-table td:nth-child(2) { width: 75px; }
.table.order-table th:nth-child(3), .table.order-table td:nth-child(3) { width: 105px; }
.table.order-table th:nth-child(4), .table.order-table td:nth-child(4) { width: 95px; }
.table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { width: 195px; }
.table.order-table th:nth-child(6), .table.order-table td:nth-child(6) { width: 200px; }
.table.order-table th:nth-child(7), .table.order-table td:nth-child(7) { width: 100px; }
.table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { width: 115px; }
.table.order-table th:nth-child(9), .table.order-table td:nth-child(9) { width: 80px; }
.table.order-table th:nth-child(10), .table.order-table td:nth-child(10) { width: 85px; }

/* Bulk bar */
.bulkbar {
  display: inline-flex;
  align-items: center;
  position: relative;
  z-index: 100;
}
.bulkbar__check {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 8px 12px;
  height: 40px;
  min-height: 40px;
  background: #fff;
  border: 1px solid #e9ecef;
  border-right: 0;
  border-radius: 4px 0 0 4px;
  cursor: pointer;
  margin: 0;
}
.bulkbar__panel {
  display: none;
  align-items: center;
  gap: 8px;
  padding: 4px 12px;
  height: 40px;
  min-height: 40px;
  background: #fff;
  border: 1px solid #e9ecef;
  border-left: 0;
  border-radius: 0 4px 4px 0;
  box-shadow: 0 2px 8px rgba(0,0,0,.1);
  white-space: nowrap;
  font-size: 12px;
  color: #495057;
}
.checkAll-th.show-action-menu .bulkbar__panel { display: inline-flex; }
.bulkbar__check input[type="checkbox"] {
  margin: 0;
  vertical-align: middle;
  width: 18px;
  height: 16px;
}
.bulkbar__panel .dropdown { position: relative; z-index: 1000; }
.bulkbar__panel .dropdown-menu { z-index: 3000; min-width: 180px; }
.bulkbar__panel .dropdown-menu > li > a { cursor: pointer; }

@media (max-width: 768px){
  .table.order-table th, .table.order-table td { padding: 6px; }
  .table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 40px !important; min-width: 40px !important; }
  .btn-xs { font-size: 10px; padding: 3px 6px; }
}
</style>

        <div class="orders-toolbar">
          <div class="orders-toolbar__left">
            <div class="btn-group mb-3" role="group" aria-label="Status filter" style="margin-bottom:15px;">
            <?php
            $opts = [
                "all" => "All",
                "awaiting" => "Awaiting Task",
                "pending" => "Pending Order",
                "success" => "Success",
                "canceled" => "Rejected",
            ];
            $current = strtolower($status ?? "all");
            foreach ($opts as $val => $label) {
                $url = site_url("admin/tasks/1/" . $val . ($search_link ? $search_link : ""));
                $isActive = $current === $val;
                $active = $isActive ? "btn btn-primary" : "btn btn-outline-primary";
                echo '<a href="' . $url . '" class="' . $active . '" style="margin-right:5px">' . htmlspecialchars($label) . '</a>';
            }
            ?>
            </div>
          </div>
          <div class="orders-toolbar__right">
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/tasks/1/" . ($status ?? "all")) ?>"
                  class="form-inline orders-search-form">

              <div class="form-group search-input-wrapper">
                <span class="search-icon">
                  <i class="fa fa-search"></i>
                </span>
                <input type="text" name="search" class="form-control orders-search__input"
                       value="<?= htmlspecialchars($search_word ?? "", ENT_QUOTES) ?>"
                       placeholder="Search">
              </div>

              <div class="form-group orders-search__select-wrapper">
                <select name="search_type" class="form-control orders-search__select">
                  <option value="order_id"  <?= ($search_where ?? "") == "order_id"  ? "selected" : "" ?>>Order ID</option>
                  <option value="username"  <?= ($search_where ?? "") == "username"  ? "selected" : "" ?>>Username</option>
                  <option value="task_id"   <?= ($search_where ?? "") == "task_id"   ? "selected" : "" ?>>Task ID</option>
                </select>
              </div>

              <div class="form-group">
                <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
              </div>
            </form>
          </div>
        </div>
   <form id="changebulkForm" action="<?php echo site_url("admin/tasks/multi-action") ?>" method="post">
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
  <input type="hidden" name="bulkStatus" id="bulkStatus" value="0">
  <div class="table-responsive orders-table-wrap">
  <table class="table order-table">
      <thead>
         <tr>
            <th class="checkAll-th">
              <div class="bulkbar">
                <label class="bulkbar__check">
                  <input type="checkbox" id="checkAll">
                  <input type="hidden" id="checkAllText" value="task">
                </label>
                <div class="bulkbar__panel">
                  <span class="countOrders"></span>&nbsp;task selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu">
                      <li><a class="bulkorder" data-type="success">Confirm All</a></li>
                      <li><a class="bulkorder" data-type="canceled">Cancel All</a></li>
                    </ul>
                  </div>
                </div>
              </div>
            </th>
          <th>Task ID</th>
          <th>User</th>
          <th>Order ID</th>
          <th>Link</th>
          <th>Service</th>
          <th>Status</th>
          <th>Created</th>
          <th>Mode</th>
          <th></th>
         </tr>
      </thead>
        <tbody>
          <?php foreach( $orders as $order ): ?>
              <tr data-task-id="<?php echo (int)$order['task_id']; ?>">
                 <td><input type="checkbox" <?php if( ($order["task_status"] ?? '') == "success" || ($order["task_status"] ?? '') == "canceled" ): echo "disabled"; else: echo 'class="selectOrder"'; endif; ?> name="task[<?php echo $order['task_id'] ?>]" value="1" style="border:1px solid #fff"></td>
                 <td class="td-has-sub">
                    <div><?=$order["task_id"]?></div>
                    <?php if($order["refill_orderid"]): ?>
                      <small class="sub"><?php echo htmlspecialchars((string) $order["refill_orderid"], ENT_QUOTES, 'UTF-8'); ?></small>
                    <?php endif; ?>
                 </td>
                 <td><?php echo htmlspecialchars($order["username"], ENT_QUOTES, 'UTF-8'); ?></td>
                 <td class="td-has-sub">
                    <div><a href="<?=site_url("admin/orders")?>?search=<?=urlencode($order["order_id"])?>&search_type=order_id"><?php echo $order["order_id"] ?></a></div>
                    <?php if($order["api_orderid"]): ?>
                      <small class="sub"><?php echo $order["api_orderid"]; ?></small>
                    <?php endif; ?>
                 </td>
                 <td class="cell--link">
                   <?php
                   $urlRaw = $order["order_url"] ?? "";
                   $urlText = htmlspecialchars(urldecode($urlRaw), ENT_QUOTES);
                   $isHttp = preg_match("#^https?://#i", $urlRaw);
                   ?>
                   <div class="link-wrap">
                     <?php if ($isHttp): ?>
                       <span class="link-text"><?= $urlText ?></span>
                       <a class="link-open-icon"
                          href="<?= htmlspecialchars($urlRaw, ENT_QUOTES) ?>"
                          target="_blank"
                          rel="noopener noreferrer"
                          title="Open in new tab">
                         <i class="fas fa-external-link-alt" aria-hidden="true"></i>
                         <span class="sr-only">Open link in new tab</span>
                       </a>
                     <?php else: ?>
                       <span class="link-text"><?= $urlText ?></span>
                     <?php endif; ?>
                   </div>
                 </td>
                 <td class="service-cell">
                   <?php if ($order["service_id"]): ?>
                     <span class="id-badge"><?php echo (int) $order["service_id"]; ?></span>
                   <?php endif; ?>
                   <span class="title"><?php echo htmlspecialchars($order["service_name"]); ?></span>
                 </td>
                 <td><?php if($order["task_status"] == "pending"): echo "Awaiting"; elseif($order["task_status"] == "success" || $order["task_status"] == "partial"): echo "Success"; elseif($order["task_status"] == "canceled"): echo "Rejected"; elseif($order["task_status"] == "failed"): echo "Failed"; endif; ?></td>
                 <td><?php $tc_parts = explode(' ', $order["task_date"]); echo $tc_parts[0]; ?><br><small style="font-size:12px;"><?php echo $tc_parts[1] ?? ''; ?></small></td>
                 <td><?php echo htmlspecialchars(ucfirst($order["service_mode"] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                 <td class="service-block__action">
                     <div class="dropdown pull-right">
                     <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown" <?php if( $order["task_status"] !== "pending" ):  echo "disabled"; endif; ?>>Actions <span class="caret"></span></button>
                       <ul class="dropdown-menu">
                           <li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/tasks/no/".$order["task_id"])?>" data-action-name="reject">reject</a></li>
                           <?php if($order["task_type"] == 1){ ?>
                           <li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/tasks/canceled/".$order["order_id"])?>" data-action-name="cancel and refund">Cancel and refund</a></li>
                           <?php } ?>
                       </ul>
                     </div>
                 </td>
              </tr>
            <?php endforeach; ?>
      </tbody>
   </table>
</div>
   </form>
   <?php if( $paginationArr["count"] > 1 ): ?>
     <div class="row">
        <div class="col-sm-8">
           <nav>
              <ul class="pagination">
                <?php if( $paginationArr["current"] != 1 ): ?>
                 <li class="prev"><a href="<?php echo site_url("admin/tasks/1/".$status.$search_link) ?>">&laquo;</a></li>
                 <li class="prev"><a href="<?php echo site_url("admin/tasks/".$paginationArr["previous"]."/".$status.$search_link) ?>">&lsaquo;</a></li>
                 <?php
                     endif;
                     for ($page=1; $page<=$pageCount; $page++):
                       if( $page >= ($paginationArr['current']-9) and $page <= ($paginationArr['current']+9) ):
                 ?>
                 <li class="<?php if( $page == $paginationArr["current"] ): echo "active"; endif; ?> "><a href="<?php echo site_url("admin/tasks/".$page."/".$status.$search_link) ?>"><?=$page?></a></li>
                 <?php endif; endfor;
                       if( $paginationArr["current"] != $paginationArr["count"] ):
                 ?>
                 <li class="next"><a href="<?php echo site_url("admin/tasks/".$paginationArr["next"]."/".$status.$search_link) ?>" data-page="1">&rsaquo;</a></li>
                 <li class="next"><a href="<?php echo site_url("admin/tasks/".$paginationArr["count"]."/".$status.$search_link) ?>" data-page="1">&raquo;</a></li>
                 <?php endif; ?>
              </ul>
           </nav>
        </div>
     </div>
   <?php endif; ?>
</div>
<div class="modal modal-center fade" id="confirmChange" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" data-backdrop="static">
   <div class="modal-dialog modal-dialog-center" role="document">
      <div class="modal-content">
         <div class="modal-body text-center">
            <h4 id="confirmChangeTitle">Confirmation</h4>
            <h5 id="confirmChangeBody">Are you sure you want to proceed?</h5>
            <form id="confirmChangeForm" method="post" action="" style="display:inline;">
               <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
               <div align="center">
                  <button type="submit" class="btn btn-primary" id="confirmYes">Yes</button>
                  <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
               </div>
            </form>
         </div>
      </div>
   </div>
</div>

<script>
$(document).ready(function() {
  function updateBatchOperations() {
    var checkedCount = $('input.selectOrder:checked').length;

    $('.countOrders').text(checkedCount);

    if (checkedCount > 0) {
      $('.action-block').css('display', 'block');
      $('.checkAll-th').addClass('show-action-menu');
    } else {
      $('.action-block').css('display', 'none');
      $('.checkAll-th').removeClass('show-action-menu');
    }
  }

  // Individual checkbox change
  $(document).on('change', 'input.selectOrder', function() {
    updateBatchOperations();
  });

  // checkAll checkbox
  $(document).on('change', '#checkAll', function() {
    var isChecked = $(this).prop('checked');
    $('input.selectOrder').prop('checked', isChecked);
    updateBatchOperations();
  });

  // Modal handler: set form action from clicked link's data-href
  $(document).on('show.bs.modal', '#confirmChange', function(e) {
    var $trigger = $(e.relatedTarget);
    var href = $trigger.data('href');
    var actionName = $trigger.data('action-name') || 'proceed';
    var $form = $('#confirmChangeForm');
    $form.attr('action', href);
    $('#confirmChangeTitle').text('Confirm ' + actionName);
    $('#confirmChangeBody').text('Are you sure you want to ' + actionName + '?');
  });

  // Bulk action click handler
  $(document).on('click', '.bulkorder', function(e) {
    e.preventDefault();
    var actionType = $(this).data('type');
    var selectedIds = [];
    $('input.selectOrder:checked').each(function() {
      var $row = $(this).closest('tr');
      selectedIds.push($row.data('task-id'));
    });

    if (selectedIds.length === 0) {
      alert('Please select at least one task.');
      return;
    }

    // Build form and submit
    var $form = $('<form method="post" action="<?php echo site_url("admin/tasks/multi-action"); ?>" style="display:none;">');
    $form.append('<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">');
    $form.append('<input type="hidden" name="bulkStatus" value="' + actionType + '">');
    $.each(selectedIds, function(i, id) {
      $form.append('<input type="hidden" name="task[' + id + ']" value="1">');
    });
    $('body').append($form);
    $form.submit();
  });

  // Initial state
  updateBatchOperations();
});
</script>

<?php include 'footer.php'; ?>
