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

/* Long links wrap & show an "open" icon on hover */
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

/* Service cell layout */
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
.table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 60px !important; min-width: 60px !important; position: relative; z-index: 10; }
.table.order-table th:nth-child(2), .table.order-table td:nth-child(2) { width: 72px; }
.table.order-table th:nth-child(3), .table.order-table td:nth-child(3) { width: 110px; }
.table.order-table th:nth-child(4), .table.order-table td:nth-child(4) { width: 90px; }
.table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { width: auto; }
.table.order-table th:nth-child(6), .table.order-table td:nth-child(6) { width: 80px; }
.table.order-table th:nth-child(7), .table.order-table td:nth-child(7) { width: 230px; }
.table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { width: 100px; }
.table.order-table th:nth-child(9), .table.order-table td:nth-child(9) { width: 80px; }
.table.order-table th:nth-child(10), .table.order-table td:nth-child(10) { width: 100px; }
.table.order-table th:nth-child(11), .table.order-table td:nth-child(11) { width: 150px; }
.table.order-table th:nth-child(12), .table.order-table td:nth-child(12) { width: 100px; }
.table.order-table th:nth-child(13), .table.order-table td:nth-child(13) { width: 90px; }

/* Grouped bulk bar */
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
.bulk-actions-visible .bulkbar__panel { display: inline-flex; }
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
  .table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 50px !important; min-width: 50px !important; }
  .btn-xs { font-size: 10px; padding: 3px 6px; }
}
</style>

<?php include 'header.php'; ?>
<div class="container-fluid">
            <?php if( isset($success) && $success ): ?>
          <div class="alert alert-success "><?php echo htmlspecialchars($successText, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
           <?php if( isset($error) && $error ): ?>
          <div class="alert alert-danger "><?php echo htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <!-- Dripfeeds toolbar: status buttons (left) + search form (right) -->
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
                "active" => "Active",
                "completed" => "Completed",
                "canceled" => "Cancelled",
            ];
            $current = strtolower($status ?? "all");
            foreach ($opts as $val => $label) {
                $url = $val === "all"
                    ? site_url("admin/dripfeeds" . ($search_link ? $search_link : ""))
                    : site_url("admin/dripfeeds/1/" . $val . ($search_link ? $search_link : ""));
                $isActive = $current === $val;
                $active = $isActive ? "btn btn-primary" : "btn btn-outline-primary";
                echo '<a href="' . $url . '" class="' . $active . '" style="margin-right:5px">' . htmlspecialchars($label) . '</a>';
            }
            ?>
            </div>
          </div>
          <div class="orders-toolbar__right">
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/dripfeeds/1/" . ($status ?? "all")) ?>"
                  class="form-inline orders-search-form">

              <div class="form-group search-input-wrapper">
                <span class="search-icon">
                  <i class="fa fa-search"></i>
                </span>
                <input type="text" name="search" class="form-control orders-search__input"
                       value="<?= htmlspecialchars($search_word ?? "", ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Search">
              </div>

              <div class="form-group orders-search__select-wrapper">
                <select name="search_type" class="form-control orders-search__select">
                  <option value="order_id"  <?= ($search_where ?? "") == "order_id"  ? "selected" : "" ?>>ID</option>
                  <option value="order_url" <?= ($search_where ?? "") == "order_url" ? "selected" : "" ?>>Link</option>
                  <option value="username"  <?= ($search_where ?? "") == "username"  ? "selected" : "" ?>>Username</option>
                </select>
              </div>

              <div class="form-group">
                <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
              </div>
            </form>
          </div>
        </div>
   <div class="table-responsive orders-table-wrap">
   <table class="table order-table">
      <colgroup>
        <col style="width:60px;">       <!-- checkbox -->
        <col style="width:72px;">      <!-- ID -->
        <col style="width:110px;">     <!-- User -->
        <col style="width:90px;">      <!-- Total Fee -->
        <col style="width:180px;">    <!-- Link -->
        <col style="width:80px;">      <!-- Quantity -->
        <col style="width:230px;">     <!-- Service -->
        <col style="width:100px;">     <!-- Study -->
        <col style="width:80px;">      <!-- Again -->
        <col style="width:100px;">     <!-- Total Shipments -->
        <col style="width:150px;">     <!-- Date -->
        <col style="width:100px;">     <!-- Status -->
        <col style="width:90px;">      <!-- Actions -->
      </colgroup>
      <thead>
         <tr>
            <th class="checkAll-th">
              <div class="bulkbar">
                <label class="bulkbar__check">
                  <input type="checkbox" id="checkAll">
                  <input type="hidden" id="checkAllText" value="order">
                </label>
                <div class="bulkbar__panel">
                  <span class="countOrders"></span>&nbsp;drip-feeds selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu">
                      <li>
                        <a class="bulkorder" data-type="completed">Complete All</a>
                        <a class="bulkorder" data-type="canceled">Cancel and refund All</a>
                      </li>
                    </ul>
                  </div>
                </div>
              </div>
            </th>
            <th>ID</th>
            <th>User</th>
            <th>Total charge</th>
            <th>Link</th>
            <th>Quantity</th>
            <th class="dropdown-th">
            Service
            </th>
            <th>Runs</th>
            <th>Interval</th>
            <th>Total quantity</th>
            <th>Date</th>
            <th>Status</th>
            <th></th>
         </tr>
      </thead>
      <form id="changebulkForm" action="<?php echo site_url("admin/dripfeeds/multi-action") ?>" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
        <tbody>
          <?php foreach( $orders as $order ): ?>
              <tr>
                 <td><input type="checkbox" <?php if( $order["dripfeed_status"] != "active" ): echo "disabled"; else: echo 'class="selectOrder"'; endif; ?> name="order[<?php echo $order["order_id"] ?>]" value="1" style="border:1px solid #fff"></td>
                 <td><?php echo $order["order_id"] ?></td>
                 <td><?php echo htmlspecialchars($order["username"], ENT_QUOTES, 'UTF-8') ?></td>
                 <td><?php echo $order["dripfeed_totalcharges"] ?></td>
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
                 <td><?php echo $order["order_quantity"]; ?></td>
                 <td class="service-cell">
                   <?php if ($order["service_id"]): ?>
                     <span class="id-badge"><?php echo (int) $order["service_id"]; ?></span>
                   <?php endif; ?>
                   <span class="title"><?php echo htmlspecialchars($order["service_name"]); ?></span>
                 </td>
                 <td><?php echo "<a href='".site_url("admin/orders?dripfeed=".$order["order_id"])."'>".$order["dripfeed_delivery"]."</a>/".$order["dripfeed_runs"]; ?></td>
                 <td><?php echo $order["dripfeed_interval"]; ?></td>
                 <td><?php echo $order["dripfeed_totalquantity"]; ?></td>
                 <td><?php $dc_parts = explode(' ', $order["order_create"]); echo $dc_parts[0]; ?><br><small style="font-size:12px;"><?php echo $dc_parts[1] ?? ''; ?></small></td>
                 <td><?php echo orderStatu($order["dripfeed_status"]); ?></td>
                 <td class="service-block__action">
                   <?php if( $order["dripfeed_status"] == "active" ): ?>
                     <div class="dropdown pull-right">
                       <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
                       <ul class="dropdown-menu">
                           <li><a href="#" data-toggle="modal" data-target="#confirmDripfeed" data-drip-action="<?=site_url("admin/dripfeeds/dripfeed_completed/".(int)$order["order_id"])?>" data-drip-name="complete this drip-feed">Complete</a></li>
                           <li><a href="#" data-toggle="modal" data-target="#confirmDripfeed" data-drip-action="<?=site_url("admin/dripfeeds/dripfeed_canceled/".(int)$order["order_id"])?>" data-drip-name="cancel this drip-feed and refund the remaining runs">Cancel and refund</a></li>
                       </ul>
                     </div>
                  <?php endif; ?>
                 </td>
              </tr>
            <?php endforeach; ?>
        </tbody>
        <input type="hidden" name="bulkStatus" id="bulkStatus" value="0">
      </form>
   </table>
   </div>
   <?php if( $paginationArr["count"] > 1 ): ?>
     <div class="row">
        <div class="col-sm-8">
           <nav>
              <ul class="pagination">
                <?php if( $paginationArr["current"] != 1 ): ?>
                 <li class="prev"><a href="<?php echo site_url("admin/dripfeeds/1/".$status.(isset($search_link) ? $search_link : '')) ?>">&laquo;</a></li>
                 <li class="prev"><a href="<?php echo site_url("admin/dripfeeds/".$paginationArr["previous"]."/".$status.(isset($search_link) ? $search_link : '')) ?>">&lsaquo;</a></li>
                 <?php
                     endif;
                     for ($page=1; $page<=$pageCount; $page++):
                       if( $page >= ($paginationArr['current']-9) and $page <= ($paginationArr['current']+9) ):
                 ?>
                 <li class="<?php if( $page == $paginationArr["current"] ): echo "active"; endif; ?> "><a href="<?php echo site_url("admin/dripfeeds/".$page."/".$status.(isset($search_link) ? $search_link : '')) ?>"><?=$page?></a></li>
                 <?php endif; endfor;
                       if( $paginationArr["current"] != $paginationArr["count"] ):
                 ?>
                 <li class="next"><a href="<?php echo site_url("admin/dripfeeds/".$paginationArr["next"]."/".$status.(isset($search_link) ? $search_link : '')) ?>" data-page="1">&rsaquo;</a></li>
                 <li class="next"><a href="<?php echo site_url("admin/dripfeeds/".$paginationArr["count"]."/".$status.(isset($search_link) ? $search_link : '')) ?>" data-page="1">&raquo;</a></li>
                 <?php endif; ?>
              </ul>
           </nav>
        </div>
     </div>
   <?php endif; ?>
</div>
<div class="modal modal-center fade" id="confirmDripfeed" tabindex="-1" role="dialog" aria-labelledby="confirmDripfeedTitle" data-backdrop="static">
   <div class="modal-dialog modal-dialog-center" role="document">
      <div class="modal-content">
         <form id="confirmDripfeedForm" method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <div class="modal-body text-center">
               <h4 id="confirmDripfeedTitle">Do you approve the transaction?</h4>
               <p id="confirmDripfeedBody"></p>
               <div align="center">
                  <button type="submit" class="btn btn-primary" id="confirmDripfeedYes">Yes</button>
                  <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
               </div>
            </div>
         </form>
      </div>
   </div>
</div>

<script>
$(document).ready(function() {
  // S-ADM-01: drip-feed cancel/complete now posts a CSRF-protected form
  // instead of navigating a GET link.
  $(document).on('show.bs.modal', '#confirmDripfeed', function(e) {
    var $trigger = $(e.relatedTarget);
    $('#confirmDripfeedForm').attr('action', $trigger.data('drip-action') || '');
    $('#confirmDripfeedBody').text('Are you sure you want to ' + ($trigger.data('drip-name') || 'proceed') + '?');
  });
  function updateBatchOperations() {
    var checkedCount = $('input.selectOrder:checked').length;
    $('.countOrders').text(checkedCount);
    if (checkedCount > 0) {
      $('.checkAll-th').addClass('bulk-actions-visible');
    } else {
      $('.checkAll-th').removeClass('bulk-actions-visible');
    }
  }

  $(document).on('change', 'input.selectOrder', function() {
    updateBatchOperations();
  });

  $(document).on('change', '#checkAll', function() {
    var isChecked = $(this).prop('checked');
    $('input.selectOrder').prop('checked', isChecked);
    updateBatchOperations();
  });

  updateBatchOperations();
});
</script>

<?php include 'footer.php'; ?>
