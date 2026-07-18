<?php include 'header.php'; ?>

<style>
/* Fix dropdown overlap for submenus */
.service-block__action .dropdown-menu > li.dropdown-submenu {
  position: relative !important;
}
.service-block__action .dropdown-menu > li.dropdown-submenu > .dropdown-menu,
.service-block__action .dropdown-menu > li.dropdown-submenu > .submenu_drop {
  position: absolute !important;
  top: 0 !important;
  right: 100% !important;
  left: auto !important;
  margin-top: -1px !important;
  margin-right: -2px !important;
  display: none;
  min-width: 220px;
  z-index: 4000 !important;
  box-shadow: -2px 2px 10px rgba(0,0,0,0.1) !important;
}
.service-block__action .dropdown-menu > li.dropdown-submenu:hover > .dropdown-menu,
.service-block__action .dropdown-menu > li.dropdown-submenu:hover > .submenu_drop {
  display: block !important;
}

.api-value {
    font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
    font-size: 14px;
    display: block;
}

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
.table.order-table th:nth-child(3), .table.order-table td:nth-child(3) { width: 110px; }
.table.order-table th:nth-child(4), .table.order-table td:nth-child(4) { width: 90px; }
.table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { width: 70px; }
.table.order-table th:nth-child(6), .table.order-table td:nth-child(6) { width: 65px; }
.table.order-table th:nth-child(7), .table.order-table td:nth-child(7) { width: 200px; }
.table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { width: 100px; }
.table.order-table th:nth-child(9), .table.order-table td:nth-child(9) { width: 130px; }
.table.order-table th:nth-child(10), .table.order-table td:nth-child(10) { width: 75px; }
.table.order-table th:nth-child(11), .table.order-table td:nth-child(11) { width: 85px; }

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

<div class="container-fluid">

        <!-- Refill toolbar: status buttons (left) + search form (right) -->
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

        <div class="orders-toolbar">
          <div class="orders-toolbar__left">
            <div class="btn-group mb-3" role="group" aria-label="Status filter" style="margin-bottom:15px;">
            <?php
            $opts = [
                "all" => "All",
                "pending" => "Pending",
                "awaiting" => "Awaiting",
                "refilling" => "In progress",
                "completed" => "Completed",
                "rejected" => "Rejected",
                "error" => "Error",
            ];
            $current = strtolower($status ?? "all");
            foreach ($opts as $val => $label) {
                $url = site_url("admin/refill/1/" . $val . ($search_link ? $search_link : ""));
                $isActive = $current === $val;
                $active = $isActive ? "btn btn-primary" : "btn btn-outline-primary";
                echo '<a href="' . $url . '" class="' . $active . '" style="margin-right:5px">' . htmlspecialchars($label) . '</a>';
            }
            ?>
            </div>
          </div>
          <div class="orders-toolbar__right">
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/refill/1/" . ($status ?? "all")) ?>"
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
                  <option value="refill_id"   <?= ($search_where ?? "") == "refill_id"   ? "selected" : "" ?>>Refill ID</option>
                  <option value="refill_apiid" <?= ($search_where ?? "") == "refill_apiid" ? "selected" : "" ?>>Refill API ID</option>
                  <option value="order_id"    <?= ($search_where ?? "") == "order_id"    ? "selected" : "" ?>>Order ID</option>
                  <option value="username"    <?= ($search_where ?? "") == "username"    ? "selected" : "" ?>>Username</option>
                </select>
              </div>

              <div class="form-group">
                <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
              </div>
            </form>
          </div>
        </div>

  <form action="<?php echo site_url("admin/refill/multi-action".$search_link) ?>" method="post" id="changebulkForm">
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
                  <input type="hidden" id="checkAllText" value="refill">
                </label>
                <div class="bulkbar__panel">
                  <span class="countOrders"></span>&nbsp;refill selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu">
                      <li><a class="bulkorder" data-type="Pending">Refill Pending</a></li>
                      <li><a class="bulkorder" data-type="Refilling">Refilling</a></li>
                      <li><a class="bulkorder" data-type="Completed">Refill Completed</a></li>
                      <li><a class="bulkorder" data-type="Rejected">Refill Rejected</a></li>
                      <li><a class="bulkorder" data-type="Error">Refill Error</a></li>
                    </ul>
                  </div>
                </div>
              </div>
            </th>
            <th>ID</th>
            <th>User</th>
            <th>Order ID</th>
            <th>Start Count</th>
            <th>Quantity</th>
            <th>Service</th>
            <th>Status</th>
            <th>Created</th>
            <th>Mode</th>
            <th></th>
        </tr>
    </thead>

    <tbody>
     <?php foreach( $refills as $refill ): ?>
     <tr data-refill-id="<?php echo (int)$refill['id']; ?>">
          <td><input type="checkbox" <?php if( ($refill["refill_status"] ?? '') == "Completed" || ($refill["refill_status"] ?? '') == "Rejected" ): echo "disabled"; else: echo 'class="selectOrder"'; endif; ?> name="order[<?php echo $refill['id'] ?>]" value="1" style="border:1px solid #fff"></td>
          <td class="td-has-sub">
                    <div><?php echo (int) $refill["id"] ?></div>
       <?php if( $refill["refill_apiid"] != 0 ): echo '<small class="sub">' . htmlspecialchars((string) $refill["refill_apiid"], ENT_QUOTES, 'UTF-8') . '</small>'; endif; ?>
        </td>
         <td><?php echo htmlspecialchars($refill["username"], ENT_QUOTES, 'UTF-8'); if( $refill["refill_where"] == "api" ): echo ' <span class="label label-api">API</span>'; endif; ?> </td>
             <td class="td-has-sub">
                    <div><a target="_blank" href="<?= site_url(); ?>admin/orders?search=<?php echo $refill["order_id"]; ?>&search_type=order_id"><?php echo $refill["order_id"]; ?></a></div><?php if( isset($refill["order_apiid"]) && $refill["order_apiid"] != 0 ): echo '<small class="sub">'.$refill["order_apiid"].'</small>'; endif; ?>
        </td>
         <td><?php echo htmlspecialchars($refill["order_start"] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
         <td><?php echo htmlspecialchars($refill["order_quantity"] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
             <td class="service-cell">
               <?php if ($refill["service_id"]): ?>
                 <span class="id-badge"><?php echo (int) $refill["service_id"]; ?></span>
               <?php endif; ?>
               <span class="title"><?php echo htmlspecialchars($refill["service_name"]); ?></span>
             </td>
            <td>
                <?php
                    if( $refill["refill_status"] == "Pending" ):
                        $label = "label-warning";
                    elseif( $refill["refill_status"] == "Refilling" ):
                        $label = "label-info";
                    elseif( $refill["refill_status"] == "Completed" ):
                        $label = "label-success";
                    elseif( $refill["refill_status"] == "Rejected" ):
                        $label = "label-danger";
                    else:
                        $label = "label-default";
                    endif;
                ?>
                <span class="label <?php echo $label; ?>"><?php echo $refill["refill_status"]; ?></span>
            </td>
                   <td><?php $rc_parts = explode(' ', $refill["creation_date"]); echo $rc_parts[0]; ?><br><small style="font-size:12px;"><?php echo $rc_parts[1] ?? ''; ?></small></td>
            <td><?php echo $refill["refill_where"] == "api" ? "Auto" : "Manual"; ?></td>
            <td class="service-block__action">
           <div class="dropdown pull-right">
             <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
             <ul class="dropdown-menu">

               <li class="dropdown dropdown-submenu">
                   <a href="#" class="dropdown_menu">Update Refill Status</a>
                  <ul class="dropdown-menu submenu_drop">

                    <li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/refill/refill_refilling/".$refill["id"].$search_link)?>">Refilling</a></li>
                      <li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/refill/refill_complete/".$refill["id"].$search_link)?>">Refill Complete</a></li>

                      <li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/refill/refill_reject/".$refill["id"].$search_link)?>">Refill Reject</a></li>
<li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/refill/refill_Error/".$refill["id"].$search_link)?>">Refill Error</a></li>
<li><a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?=site_url("admin/refill/refill_Pending/".$refill["id"].$search_link)?>">Refill Pending</a></li>
                   </ul>
                 </li>
               </ul>
             </div>
            </td>
         </tr>

     <?php endforeach ?>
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
              <li class="prev"><a href="<?php echo site_url("admin/refill/1/".$status.$search_link) ?>">&laquo;</a></li>
              <li class="prev"><a href="<?php echo site_url("admin/refill/".$paginationArr["previous"]."/".$status.$search_link) ?>">&lsaquo;</a></li>
              <?php
                  endif;
                  for ($page=1; $page<=$pageCount; $page++):
                    if( $page >= ($paginationArr['current']-9) and $page <= ($paginationArr['current']+9) ):
              ?>
              <li class="<?php if( $page == $paginationArr["current"] ): echo "active"; endif; ?> "><a href="<?php echo site_url("admin/refill/".$page."/".$status.$search_link) ?>"><?=$page?></a></li>
              <?php endif; endfor;
                    if( $paginationArr["current"] != $paginationArr["count"] ):
              ?>
              <li class="next"><a href="<?php echo site_url("admin/refill/".$paginationArr["next"]."/".$status.$search_link) ?>" data-page="1">&rsaquo;</a></li>
              <li class="next"><a href="<?php echo site_url("admin/refill/".$paginationArr["count"]."/".$status.$search_link) ?>" data-page="1">&raquo;</a></li>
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
            <h4 id="confirmChangeTitle">Are you sure you want to update the status?</h4>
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
    var $form = $('#confirmChangeForm');
    $form.attr('action', href);
  });

  // Bulk action click handler
  $(document).on('click', '.bulkorder', function(e) {
    e.preventDefault();
    var actionType = $(this).data('type');
    var selectedIds = [];
    $('input.selectOrder:checked').each(function() {
      var $row = $(this).closest('tr');
      selectedIds.push($row.data('refill-id'));
    });

    if (selectedIds.length === 0) {
      alert('Please select at least one refill.');
      return;
    }

    // Build form and submit
    var $form = $('<form method="post" action="<?php echo site_url("admin/refill/multi-action"); ?>" style="display:none;">');
    $form.append('<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">');
    $form.append('<input type="hidden" name="bulkStatus" value="' + actionType + '">');
    $.each(selectedIds, function(i, id) {
      $form.append('<input type="hidden" name="order[' + id + ']" value="1">');
    });
    $('body').append($form);
    $form.submit();
  });

  // Initial state
  updateBatchOperations();
});
</script>
<?php include 'footer.php'; ?>