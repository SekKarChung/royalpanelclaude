<?php ob_start(); ?>
<style>
/* ============================
   SUBSCRIPTIONS TABLE
   Matches orders table styling
   ============================ */

.table.subscriptions-table {
  table-layout: fixed;
  width: 100%;
  font-size: 13px;
  border-collapse: collapse;
  color: #212529;
  word-wrap: break-word;
  overflow-wrap: break-word;
}

.table.subscriptions-table thead th {
  position: sticky;
  top: 0;
  z-index: 3;
  background: #f8f9fa;
  padding: 10px 10px;
  border-bottom: 2px solid #dee2e6;
  text-align: left;
  vertical-align: middle;
}

.table.subscriptions-table th,
.table.subscriptions-table td {
  padding: 8px 10px;
  vertical-align: top;
  line-height: 1.35;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}

@media (max-width: 1200px){
  .table.subscriptions-table { font-size: 12.5px; }
  .table.subscriptions-table th, .table.subscriptions-table td { padding: 7px 8px; }
}
@media (max-width: 992px){
  .table.subscriptions-table { font-size: 12px; }
  .table.subscriptions-table th, .table.subscriptions-table td { padding: 6px 8px; }
}

/* Bottom subtext inside a cell, neatly anchored */
.table.subscriptions-table td.td-has-sub { position: relative; padding-bottom: 28px; }
.table.subscriptions-table td.td-has-sub .sub {
  position: absolute; left: 10px; right: 10px; bottom: 6px;
  color: #8b8b8b; font-size: 12px; margin: 0;
}

/* Link cell */
.table.subscriptions-table .cell--link {
  word-wrap: break-word;
  word-break: break-all;
  overflow-wrap: break-word;
}

/* Service cell */
.table.subscriptions-table .service-cell {
  line-height: 1.3;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}
.table.subscriptions-table .service-cell .id-badge {
  display: inline-block; min-width: 40px; text-align: center;
  background: #f1f1f1; border-radius: 3px; padding: 2px 6px; margin-right: 6px;
  font-size: 12px; color: #555;
  flex-shrink: 0;
}
.table.subscriptions-table .service-cell .title {
  font-weight: 500;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}

/* Nicer label badges inside service cell */
.table.subscriptions-table .service-cell .label {
  display: inline-block;
  padding: 3px 7px;
  font-size: 11px;
  font-weight: 600;
  line-height: 1.4;
  color: #fff;
  border: none;
  border-radius: 4px;
  text-transform: uppercase;
  letter-spacing: 0.3px;
  vertical-align: middle;
  margin: 0 3px 2px 0;
}
.table.subscriptions-table .service-cell .label.label-default {
  background: #6c757d;
}
.table.subscriptions-table .service-cell .label.label-danger {
  background: #dc3545;
}
/* API-SUB override */
.table.subscriptions-table .service-cell .label[title="Provider-native subscription"] {
  background: #7c3aed;
}

/* Keep Actions compact */
.table.subscriptions-table .service-block__action { white-space: nowrap; }

/* Bulk bar — matches orders page design */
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
.table.subscriptions-table thead .checkAll-th.bulk-actions-visible { z-index: 4; }
.bulkbar__check input[type="checkbox"] {
  margin: 0;
  vertical-align: middle;
  width: 18px;
  height: 16px;
}
.bulkbar__panel .dropdown { position: relative; z-index: 1000; }
.bulkbar__panel .dropdown-menu { z-index: 3000; min-width: 180px; }
.bulkbar__panel .dropdown-menu > li > a { cursor: pointer; }
</style>

<?php $adminPageHead = ob_get_clean(); include 'header.php'; unset($adminPageHead); ?>
<div class="container-fluid">
            <?php if( isset($success) && $success ): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if( isset($error) && $error ): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
        <!-- Subscriptions toolbar: status buttons (left) + search form (right) -->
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
        .orders-toolbar .input-group > .form-control {
          min-width: 220px;
        }
        .orders-toolbar__right .orders-search-form .form-group {
          display: inline-block;
          vertical-align: middle;
        }
        .orders-search-form .form-group {
          margin: 0;
        }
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
                "paused" => "Stopped",
                "completed" => "Completed",
                "canceled" => "Canceled",
                "expired" => "Expired",
                "limit" => "Timed Packages",
                "processing" => "Processing",
            ];
            $current = strtolower($status ?? "all");
            foreach ($opts as $val => $label) {
                $url = site_url("admin/subscriptions/1/" . $val . ($search_link ? $search_link : ""));
                $isActive = $current === $val;
                $active = $isActive ? "btn btn-primary" : "btn btn-outline-primary";
                $titleAttr = ($val === "processing") ? ' title="Shows API-resold subscriptions currently being processed by provider"' : '';
                $icon = ($val === "processing") ? ' <i class="fa fa-question-circle" style="font-size:11px; color:#999;"></i>' : '';
                echo '<a href="' . $url . '" class="' . $active . '" style="margin-right:5px"' . $titleAttr . '>' . htmlspecialchars($label) . $icon . '</a>';
            }
            ?>
            </div>
          </div>
          <div class="orders-toolbar__right">
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/subscriptions/1/" . $status) ?>"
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
                  <option value="order_id"     <?= ($search_where ?? "") == "order_id"     ? "selected" : "" ?>>ID</option>
                  <option value="order_url"    <?= ($search_where ?? "") == "order_url"    ? "selected" : "" ?>>Link</option>
                  <option value="username"     <?= ($search_where ?? "") == "username"     ? "selected" : "" ?>>Client</option>
                  <option value="subs_username" <?= ($search_where ?? "") == "subs_username" ? "selected" : "" ?>>Subs User</option>
                </select>
              </div>

              <div class="form-group">
                <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
              </div>
            </form>
          </div>
        </div>
   <div class="table-responsive orders-table-wrap">
   <form id="changebulkForm" action="<?php echo site_url("admin/subscriptions/multi-action") ?>" method="post">
   <table class="table subscriptions-table">
      <colgroup>
        <col style="width:45px;">       <!-- checkbox -->
        <col style="width:60px;">      <!-- ID -->
        <col style="width:95px;">      <!-- User -->
        <col style="width:130px;">     <!-- Link -->
        <col style="width:65px;">      <!-- Quantity -->
        <col style="width:80px;">      <!-- New Posts -->
        <col style="width:80px;">      <!-- Old Posts -->
        <col style="width:75px;">      <!-- Lateness -->
        <col style="width:170px;">     <!-- Service -->
        <col style="width:80px;">      <!-- Status -->
        <col style="width:80px;">      <!-- Created (date/time stacked) -->
        <col style="width:80px;">      <!-- Last update (date/time stacked) -->
        <col style="width:75px;">      <!-- End Date -->
        <col style="width:75px;">      <!-- Actions -->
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
                  <span class="countOrders"></span>&nbsp;subscriptions selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu">
                      <li>
                        <?php if( $status  ==  "active" || $status == "all" ): ?>
                        <a class="bulkorder" data-type="paused">Stopped</a>
                        <?php endif; ?>
                        <?php if( $status  ==  "active" || $status  ==  "paused" || $status == "all" ): ?>
                        <a class="bulkorder" data-type="completed">Completed</a>
                        <?php endif; ?>
                        <?php if( $status  ==  "active" || $status  ==  "paused" || $status == "all" ): ?>
                        <a class="bulkorder" data-type="canceled">Canceled</a>
                        <?php endif; ?>
                        <?php if( $status  ==  "expired" || $status  ==  "paused" || $status  ==  "canceled" || $status == "all" ): ?>
                        <a class="bulkorder" data-type="active">Activate</a>
                        <?php endif; ?>
                      </li>
                    </ul>
                  </div>
                </div>
              </div>
            </th>
            <th>ID</th>
            <th>User</th>
            <th>Link</th>
            <th>Quantity</th>
            <th>New Posts</th>
            <th>Old Posts</th>
            <th>Delay</th>
            <th class="dropdown-th">
            Service
            </th>
            <th>Status</th>
            <th>Created</th>
            <th>Updated</th>
            <th>Expiry</th>
            <th></th>
         </tr>
      </thead>
      <tbody>
          <?php foreach( $orders as $order ): ?>
              <tr>
                 <td><input type="checkbox" <?php if( ($order["subscriptions_status"] ?? '') == "completed" ): echo "disabled"; else: echo 'class="selectOrder"'; endif; ?> name="order[<?php echo $order["order_id"] ?>]" value="1" style="border:1px solid #fff"></td>
                 <td class="td-has-sub">
                   <div><?php echo htmlspecialchars($order["order_id"], ENT_QUOTES, 'UTF-8'); ?></div>
                   <?php if (!empty($order["api_orderid"]) && $order["api_orderid"] != 0): ?>
                     <small class="sub">API: <?php echo htmlspecialchars($order["api_orderid"], ENT_QUOTES, 'UTF-8'); ?></small>
                   <?php endif; ?>
                 </td>
                 <td><?php echo htmlspecialchars($order["username"] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                 <td class="cell--link">
                   <?php if (!empty($order["subscriptions_username"])): ?>
                     <strong><?php echo htmlspecialchars($order["subscriptions_username"], ENT_QUOTES, 'UTF-8'); ?></strong>
                     <?php if (!empty($order["order_url"])): ?>
                       <br><small class="sub"><?php echo htmlspecialchars($order["order_url"], ENT_QUOTES, 'UTF-8'); ?></small>
                     <?php endif; ?>
                   <?php else: ?>
                     <?php echo htmlspecialchars($order["order_url"] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                   <?php endif; ?>
                 </td>
                 <td><?php echo htmlspecialchars(($order["subscriptions_min"] ?? 0)."-".($order["subscriptions_max"] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                 <td><?php echo "<a href='".site_url("admin/orders?subscription=".intval($order["order_id"])."&post_type=new")."'>".htmlspecialchars($order["count_new"] ?? 0, ENT_QUOTES, 'UTF-8'); ?></a>/<?php echo htmlspecialchars($order["subscriptions_posts"] ?? 0, ENT_QUOTES, 'UTF-8'); ?></td>
                 <td><?php echo "<a href='".site_url("admin/orders?subscription=".intval($order["order_id"])."&post_type=old")."'>".htmlspecialchars($order["count_old"] ?? 0, ENT_QUOTES, 'UTF-8'); ?></a>/<?php echo htmlspecialchars($order["subscriptions_old_posts"] ?? 0, ENT_QUOTES, 'UTF-8'); ?></td>
                 <td><?php if( ($order["subscriptions_delay"] ?? 0) == 0 ): echo "No Delay"; else: echo htmlspecialchars(round($order["subscriptions_delay"]/60, 2), ENT_QUOTES, 'UTF-8'); echo " minutes"; endif; ?></td>
                 <td class="service-cell">
                   <?php
                     $platformLabels = [
                       11 => '<span class="label label-default" style="background:#E1306C">IG</span>',
                       12 => '<span class="label label-default" style="background:#E1306C">IG Views</span>',
                       13 => '<span class="label label-default" style="background:#000">Threads</span>',
                       14 => '<span class="label label-default" style="background:#0088cc">TG</span>',
                       15 => '<span class="label label-default" style="background:#FF0000">YT</span>',
                       16 => '<span class="label label-default" style="background:#FF0000">YT Shorts</span>',
                       17 => '<span class="label label-default" style="background:#FF0000">YT Live</span>',
                       18 => '<span class="label label-default" style="background:#4C75A3">VK</span>',
                       19 => '<span class="label label-default" style="background:#000">TT</span>',
                     ];
                     $pkg = (int)($order["service_package"] ?? 0);
                     if ($pkg && isset($platformLabels[$pkg])): ?>
                       <?= $platformLabels[$pkg] ?>
                     <?php endif; ?>
                     <?php if ($order["service_id"]): ?>
                       <span class="id-badge"><?= (int)$order["service_id"] ?></span>
                     <?php endif; ?>
                     <span class="title"><?= htmlspecialchars($order["service_name"] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></span>
                     <?php $svcType = $order["api_servicetype"] ?? '';
                     if ($svcType === 'Subscription reselling'): ?>
                       <span class="label label-default" title="Provider-native subscription">API-SUB</span>
                     <?php elseif ($svcType === '1' || $svcType === 1): ?>
                       <span class="label label-danger" title="Service is DISABLED">DISABLED</span>
                     <?php endif; ?>
                 </td>
                 <td>
                    <?php
                      $s_label = [
                        'active' => 'label-success',
                        'paused' => 'label-warning',
                        'completed' => 'label-primary',
                        'canceled' => 'label-danger',
                        'expired' => 'label-default',
                        'limit' => 'label-info',
                        'processing' => 'label-info'
                      ];
                      $st_class = $s_label[$order["subscriptions_status"]] ?? 'label-default';
                    ?>
                    <?php
                       $completionTip = '';
                       if (($order["subscriptions_status"] ?? '') == 'active') {
                           $completionTip = ' title="Auto-completes when BOTH old (' . ($order["count_old"] ?? 0) . '/' . ($order["subscriptions_old_posts"] ?? 0) . ') AND new (' . ($order["count_new"] ?? 0) . '/' . ($order["subscriptions_posts"] ?? 0) . ') limits are reached"';
                       }
                     ?>
                     <span class="label <?php echo $st_class; ?>"<?php echo $completionTip; ?>><?php echo orderStatu($order["subscriptions_status"] ?? 'unknown'); ?></span>
                    <?php $lerr = (int)($order["last_error"] ?? 0); if ($lerr > 0): ?>
                      <span class="label label-warning" title="API submission retries" style="margin-left:2px;"><?php echo $lerr; ?>/3</span>
                    <?php endif; ?>
                 </td>
                 <td>
                   <?php
                      $oc_timestamp = strtotime($order["order_create"] ?? 'now');
                      if (isset($site_timezone_offset) && $site_timezone_offset !== null) {
                          $oc_timestamp += (int) $site_timezone_offset;
                      }
                      echo date("Y-m-d", $oc_timestamp);
                    ?><br><small style="font-size:12px;"><?php echo date("H:i:s", $oc_timestamp); ?></small>
                 </td>
                 <td>
                   <?php
                      $lastCheckRaw = !empty($order["last_check"]) ? strtotime($order["last_check"]) : 0;
                      $lastCheck = $lastCheckRaw;
                      if ($lastCheck > 0 && isset($site_timezone_offset) && $site_timezone_offset !== null) {
                          $lastCheck += (int) $site_timezone_offset;
                      }
                     $ageMinutes = (time() - $lastCheckRaw) / 60;
                     $checkClass = '';
                     if ($ageMinutes > 30) $checkClass = 'style="color:#e74c3c"';
                     elseif ($ageMinutes > 5) $checkClass = 'style="color:#f39c12"';
                     if ($lastCheck > 0): ?>
                       <span <?php echo $checkClass; ?>><?php echo date("Y-m-d", $lastCheck); ?></span><br><small style="font-size:12px;"><?php echo date("H:i:s", $lastCheck); ?></small>
                     <?php else: ?>
                       <span>Never</span>
                     <?php endif; ?>
                 </td>
                 <td><?php if( ($order["subscriptions_expiry"] ?? "1970-01-01") != "1970-01-01" ): echo date("Y-m-d", strtotime($order["subscriptions_expiry"])); else: echo "N/A"; endif; ?></td>
                 <td class="service-block__action">
                   <div class="dropdown pull-right">
                     <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
                     <ul class="dropdown-menu">
                       <?php if( ($order["subscriptions_status"] ?? '') == "active" ): ?>
                         <li><form method="post" action="<?=site_url("admin/subscriptions/force-refetch")?>" style="display:none" id="form-refetch-<?=intval($order["order_id"])?>">
                              <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8')?>">
                              <input type="hidden" name="id" value="<?=intval($order["order_id"])?>">
                            </form>
                            <a href="#" onclick="if(confirm('Force refetch order #<?=intval($order["order_id"])?>?')){document.getElementById('form-refetch-<?=intval($order["order_id"])?>').submit();}return false;">Force Refetch</a></li>
                       <?php endif; ?>
                       <?php if( ($order["subscriptions_status"] ?? '') == "active" || ($order["subscriptions_status"] ?? '') == "paused" ): ?>
                         <li><a href="#" data-toggle="modal" data-target="#subsDiv" data-action="subscriptions_expiry" data-subs="1" data-id="<?php echo intval($order["order_id"]); ?>">Set End Date</a></li>
                       <?php endif; ?>
                       <?php if( ($order["subscriptions_status"] ?? '') == "active" ): ?>
                         <li>
                           <form method="post" action="<?=site_url("admin/subscriptions/subscriptions_pause/".intval($order["order_id"]))?>" style="display:none" id="form-pause-<?=intval($order["order_id"])?>">
                             <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8')?>">
                           </form>
                           <a href="#" data-toggle="modal" data-target="#confirmChange" data-form="form-pause-<?=intval($order["order_id"])?>">Stop</a>
                         </li>
                       <?php endif; ?>
                       <?php if( ($order["subscriptions_status"] ?? '') == "paused" || ($order["subscriptions_status"] ?? '') == "active" ): ?>
                         <li>
                           <form method="post" action="<?=site_url("admin/subscriptions/subscriptions_complete/".intval($order["order_id"]))?>" style="display:none" id="form-complete-<?=intval($order["order_id"])?>">
                             <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8')?>">
                           </form>
                           <a href="#" data-toggle="modal" data-target="#confirmChange" data-form="form-complete-<?=intval($order["order_id"])?>">Complete</a>
                         </li>
                       <?php endif; ?>
                       <?php if( ($order["subscriptions_status"] ?? '') == "paused" || ($order["subscriptions_status"] ?? '') == "expired" || ($order["subscriptions_status"] ?? '') == "canceled" ): ?>
                         <li>
                           <form method="post" action="<?=site_url("admin/subscriptions/subscriptions_active/".intval($order["order_id"]))?>" style="display:none" id="form-active-<?=intval($order["order_id"])?>">
                             <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8')?>">
                           </form>
                           <a href="#" data-toggle="modal" data-target="#confirmChange" data-form="form-active-<?=intval($order["order_id"])?>">Activate</a>
                         </li>
                       <?php endif; ?>
                       <?php if( ($order["subscriptions_status"] ?? '') == "paused" || ($order["subscriptions_status"] ?? '') == "active" ): ?>
                         <li>
                           <form method="post" action="<?=site_url("admin/subscriptions/subscriptions_canceled/".intval($order["order_id"]))?>" style="display:none" id="form-canceled-<?=intval($order["order_id"])?>">
                             <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8')?>">
                           </form>
                           <a href="#" data-toggle="modal" data-target="#confirmChange" data-form="form-canceled-<?=intval($order["order_id"])?>">Cancel</a>
                         </li>
                       <?php endif; ?>
                     </ul>
                   </div>
                 </td>
              </tr>
            <?php endforeach; ?>
        </tbody>
   </table>
         <input type="hidden" name="bulkStatus" id="bulkStatus" value="0">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
      </form>
   </div>
   <?php if( $paginationArr["count"] > 1 ): ?>
     <div class="row">
        <div class="col-sm-8">
           <nav>
              <ul class="pagination">
                <?php if( $paginationArr["current"] != 1 ): ?>
                 <li class="prev"><a href="<?php echo site_url("admin/subscriptions/1/".$status.(isset($search_link) ? $search_link : '')) ?>">&laquo;</a></li>
                 <li class="prev"><a href="<?php echo site_url("admin/subscriptions/".$paginationArr["previous"]."/".$status.(isset($search_link) ? $search_link : '')) ?>">&lsaquo;</a></li>
                 <?php
                     endif;
                     for ($p=1; $p<=$pageCount; $p++):
                       if( $p >= ($paginationArr['current']-9) and $p <= ($paginationArr['current']+9) ):
                 ?>
                 <li class="<?php if( $p == $paginationArr["current"] ): echo "active"; endif; ?> "><a href="<?php echo site_url("admin/subscriptions/".$p."/".$status.(isset($search_link) ? $search_link : '')) ?>"><?=$p?></a></li>
                 <?php endif; endfor;
                       if( $paginationArr["current"] != $paginationArr["count"] ):
                 ?>
                 <li class="next"><a href="<?php echo site_url("admin/subscriptions/".$paginationArr["next"]."/".$status.(isset($search_link) ? $search_link : '')) ?>" data-page="1">&rsaquo;</a></li>
                 <li class="next"><a href="<?php echo site_url("admin/subscriptions/".$paginationArr["count"]."/".$status.(isset($search_link) ? $search_link : '')) ?>" data-page="1">&raquo;</a></li>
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
            <h4>Do you approve the transaction?</h4>
            <div align="center">
               <form id="confirmForm" method="post" action="" style="display:inline;">
                 <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                 <button type="submit" class="btn btn-primary">Yes</button>
               </form>
               <form id="confirmFormHidden" method="post" action="" style="display:none;">
                 <input type="hidden" name="csrf_token" value="">
                 <button type="submit" class="btn btn-primary">Yes</button>
               </form>
               <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
            </div>
         </div>
      </div>
   </div>
</div>


<script>
$('#confirmChange').on('show.bs.modal', function(e) {
    var href = $(e.relatedTarget).data('href') || '';
    var formId = $(e.relatedTarget).data('form') || '';
    if (href) {
        $('#confirmForm').attr('action', href);
        $('#confirmForm').show();
        $('#confirmFormHidden').hide();
    } else if (formId) {
        $('#confirmForm').hide();
        var $hiddenForm = $('#confirmFormHidden');
        $hiddenForm.attr('action', $('#' + formId).attr('action'));
        $hiddenForm.find('input[name="csrf_token"]').val($('#' + formId).find('input[name="csrf_token"]').val());
        $hiddenForm.show();
    }
});
</script>

<div class="modal modal-center fade" id="subsDiv" tabindex="-1" role="dialog" data-backdrop="static">
   <div class="modal-dialog modal-dialog-center" role="document">
      <div class="modal-content">
         <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal">&times;</button>
            <h4 class="modal-title">Set Subscription End Date</h4>
         </div>
         <form id="expiryForm" method="post" action="">
            <div class="modal-body">
               <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
               <div class="form-group">
                  <label>Expiry Date</label>
                  <input type="date" class="form-control" name="expiry" onclick="if(typeof this.showPicker === 'function') this.showPicker();">
               </div>
               <p class="text-muted">Set a future end date for this subscription. Leave empty and submit to remove any existing expiry.</p>
            </div>
            <div class="modal-footer">
               <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
               <button type="submit" class="btn btn-primary">Save</button>
            </div>
         </form>
      </div>
   </div>
</div>
<script>
$(document).ready(function() {
  function updateBulkActions() {
    var checkedCount = $('.selectOrder:checked').length;
    $('.countOrders').text(checkedCount);
    $('.checkAll-th').toggleClass('bulk-actions-visible', checkedCount > 0);
  }
  $(document).on('change', '.selectOrder, #checkAll', updateBulkActions);
});
</script>
<script>
$('#subsDiv').on('show.bs.modal', function(e) {
    var orderId = $(e.relatedTarget).data('id');
    var action = '<?=site_url("admin/subscriptions/set_expiry/")?>' + orderId;
    $('#expiryForm').attr('action', action);
});
</script>

<?php include 'footer.php'; ?>
