<?php include "header.php"; ?>

<div class="container-fluid">
            <?php if (isset($success) && $success): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if (isset($error) && $error): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
<link rel="stylesheet" href="/assets/css/admin/tables.css?v=20261112">
<style>
/* ======= CLIENTS TOOLBAR — matching orders page ======= */
.clients-toolbar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 15px; }
.clients-toolbar__left { display: flex; flex-wrap: wrap; gap: 6px; }
.clients-toolbar__right { margin-left: auto; display: flex; align-items: center; gap: 12px; }
.clients-toolbar__right .clients-search-form { display: flex; align-items: center; gap: 0; font-size: 14px; white-space: nowrap; }
.clients-toolbar .input-group > .form-control { min-width: 220px; }
.clients-search__select,
.clients-search__input,
.clients-search__btn { height: 34px; margin: 0; }
.clients-search__select { border-radius: 0; }
.clients-search__input {
  border-radius: 0; min-width: 260px;
  border-top-left-radius: 6px;
  border-bottom-left-radius: 6px;
  border-right: 0;
  padding-left: 32px;
}
.clients-search__btn { border-top-left-radius: 0; border-bottom-left-radius: 0; line-height: 1.42857143; padding: 6px 12px; }
.clients-search__btn i { margin: 0; }
.search-input-wrapper { position: relative; display: inline-block; }
.search-input-wrapper .search-icon {
  position: absolute; top: 50%; left: 10px; transform: translateY(-50%);
  color: #aaa; pointer-events: none; font-size: 14px; z-index: 5;
}
/* Ensure inline alignment for Bootstrap 3 */
.clients-toolbar__right .clients-search-form .form-group {
  display: inline-block;
  vertical-align: middle;
  margin: 0;
}
.clients-search-form { display: flex; align-items: center; gap: 0; font-size: 14px; }

.clients-export-link:hover { text-decoration: underline !important; }

/* Dropdown form buttons styled as links */
.btn-link-dropdown {
  background: none; border: none; color: #333; padding: 3px 20px;
  display: block; width: 100%; text-align: left; font-size: 14px;
  line-height: 1.42857143; cursor: pointer; white-space: nowrap;
}
.btn-link-dropdown:hover { background-color: #f5f5f5; color: #262626; text-decoration: none; }

/* Sortable headers */
th a.sort-header { color: inherit; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; }
th a.sort-header:hover { color: inherit; text-decoration: none; }

/* Status dropdown */
.status-dropdown-menu { padding: 5px 0; min-width: 220px; }
.status-dropdown-menu li { padding: 0; list-style: none; }
.status-dropdown-menu label { display: flex; align-items: center; justify-content: space-between; cursor: pointer; font-weight: normal; margin: 0; padding: 5px 15px; white-space: nowrap; }
.status-dropdown-menu label:hover { background: #f5f5f5; }
.status-dropdown-menu .divider { margin: 5px 0; }
.status-apply-btn { margin: 5px 15px; display: block; width: calc(100% - 30px); }

/* =========================
   ORDERS TABLE — CLEAN BASE
   ========================= */







@media (max-width: 1200px){
  .table.order-table { font-size: 12.5px; }
  .table.order-table th, .table.order-table td { padding: 7px 8px; }
}
@media (max-width: 992px){
  .table.order-table { font-size: 12px; }
  .table.order-table th, .table.order-table td { padding: 6px 8px; }
}

/* Keep the Actions column compact */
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

/* Grouped bulk bar — checkbox + panel share a single border box */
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

/* Ensure the first header cell has proper z-index and positioning */
.table.order-table thead th:nth-child(1) {
  position: relative;
  z-index: 50;
  overflow: visible;
}

@media (max-width: 768px){
  .table.order-table th, .table.order-table td { padding: 6px; }
  .table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 50px !important; min-width: 50px !important; }
  .btn-xs { font-size: 10px; padding: 3px 6px; }
}

/* ======= TOTALS (SHOW / HIDE TOTALS - IMAGES 3 & 4) ======= */
.clients-totals-divider {
  display: flex;
  align-items: center;
  text-align: center;
  margin: 14px 0 16px 0;
  cursor: pointer;
  user-select: none;
}
.clients-totals-divider::before,
.clients-totals-divider::after {
  content: '';
  flex: 1;
  border-bottom: 1px solid #e0e0e0;
}
.clients-totals-divider span {
  padding: 0 18px;
  color: #8c8c8c;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  transition: color 0.15s ease;
}
.clients-totals-divider:hover span {
  color: #337ab7;
}
.clients-totals-divider:hover::before,
.clients-totals-divider:hover::after {
  border-bottom-color: #bdbdbd;
}

.clients-totals-box {
  margin: 12px 0 18px 0;
  background: #ffffff;
}
.clients-totals-header {
  background-color: #ecf1f7;
  color: #507fb9;
  text-align: center;
  padding: 8px 12px;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.5px;
  border-radius: 4px;
  cursor: pointer;
  user-select: none;
  transition: background-color 0.15s ease, color 0.15s ease;
}
.clients-totals-header:hover {
  background-color: #e0e9f3;
  color: #337ab7;
}
.clients-totals-body {
  padding: 12px 8px 4px 8px;
}
.clients-totals-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 0;
  font-size: 15px;
}
.clients-totals-label {
  color: #666;
  font-weight: 400;
}
.clients-totals-value {
  color: #333;
  font-weight: 500;
  font-size: 15px;
}
</style>

<div class="clients-toolbar">
   <div class="clients-toolbar__left">
      <button class="btn btn-default" type="button" data-toggle="modal" data-target="#modalDiv" data-action="new_user">Add user</button>
      <button class="btn btn-default" type="button" data-toggle="modal" data-target="#modalDiv" data-action="alert_user">Send notification</button>
      <button class="btn btn-default" type="button" data-toggle="modal" data-target="#modalDiv" data-action="all_numbers">Contact information</button>
   </div>
   <div class="clients-toolbar__right">
      <a class="clients-export-link" data-toggle="modal" data-target="#modalDiv" data-action="export_user" style="color: #337ab7; cursor: pointer; text-decoration: none; margin-right: 12px; font-size: 16px; font-weight: 540;">Export</a>
      <form action="<?php echo site_url("admin/clients"); ?>" method="get" class="form-inline clients-search-form">
         <?php if (
             isset($sort_by) &&
             $sort_by !== ""
         ): ?><input type="hidden" name="sort_by" value="<?php echo htmlspecialchars(
    $sort_by,
); ?>"><?php endif; ?>
         <?php if (
             isset($sort_dir) &&
             $sort_dir !== ""
         ): ?><input type="hidden" name="sort_dir" value="<?php echo htmlspecialchars(
    $sort_dir,
); ?>"><?php endif; ?>
         <?php if (!empty($selectedStatusKeys)):
             foreach (
                 $selectedStatusKeys
                 as $sk
             ): ?><input type="hidden" name="status[]" value="<?php echo htmlspecialchars(
    $sk,
); ?>"><?php endforeach;
         endif; ?>
         <div class="form-group search-input-wrapper">
            <span class="search-icon"><i class="fa fa-search"></i></span>
            <input type="text" name="search" class="form-control clients-search__input" value="<?= isset(
                $search_word,
            )
                ? htmlspecialchars($search_word, ENT_QUOTES, 'UTF-8')
                : "" ?>" placeholder="Search user...">
         </div>
         <div class="form-group">
            <select name="search_type" class="form-control clients-search__select">
               <option value="username" <?php if (
                   isset($search_where) &&
                   $search_where == "username"
               ):
                   echo "selected";
               endif; ?>>Username</option>
               <option value="name" <?php if (
                   isset($search_where) &&
                   $search_where == "name"
               ):
                   echo "selected";
               endif; ?>>Name</option>
               <option value="email" <?php if (isset($search_where) && $search_where == "email"): echo "selected"; endif; ?>>Email</option>
               <option value="telephone" <?php if (isset($search_where) && $search_where == "telephone"): echo "selected"; endif; ?>>Phone</option>

            </select>
         </div>
         <div class="form-group">
            <button class="btn btn-primary clients-search__btn" type="submit"><i class="fa fa-search"></i></button>
         </div>
      </form>
   </div>
</div>

<!-- Totals Divider (Show totals - Image 3) -->
<div class="clients-totals-divider" id="clientsTotalsDivider" title="Click to show totals">
   <span>SHOW TOTALS</span>
</div>

<!-- Totals Box (Hide totals & values - Image 4) -->
<div class="clients-totals-box" id="clientsTotalsBox" style="display: none;">
   <div class="clients-totals-header" id="btnHideTotals" title="Click to hide totals">
      HIDE TOTALS
   </div>
   <div class="clients-totals-body">
      <div class="clients-totals-row">
         <span class="clients-totals-label">Total user balance</span>
         <span class="clients-totals-value"><?php echo htmlspecialchars($displayTotalBalance ?? "0.00", ENT_QUOTES, 'UTF-8'); ?></span>
      </div>
      <div class="clients-totals-row">
         <span class="clients-totals-label">Total user spent</span>
         <span class="clients-totals-value"><?php echo htmlspecialchars($displayTotalSpent ?? "0.00", ENT_QUOTES, 'UTF-8'); ?></span>
      </div>
   </div>
</div>

    <div class="table-responsive orders-table-wrap">
        <table class="table order-table">
          <colgroup>
            <col style="width:60px;">
            <col style="width:72px;">
            <col style="width:130px;">
            <col style="width:180px;">
            <?php if (
                $settings["skype_area"] == 2
            ): ?><col style="width:90px;"><?php endif; ?>
            <col style="width:100px;">
            <col style="width:90px;">
            <col style="width:110px;">
            <col style="width:130px;">
            <col style="width:130px;">
            <col style="width:100px;">
            <col style="width:90px;">
            <col style="width:90px;">
          </colgroup>
      <thead>
      <?php
      $baseSortParts = [];
      if (isset($search_word) && $search_word !== "") {
          $baseSortParts[] = "search=" . urlencode($search_word);
          $baseSortParts[] = "search_type=" . urlencode($search_where);
      }
      if (!empty($selectedStatusKeys)) {
          foreach ($selectedStatusKeys as $sk) {
              $baseSortParts[] = "status[]=" . urlencode($sk);
          }
      }
      $curSortBy = isset($sort_by) ? $sort_by : "client_id";
      $curSortDir = isset($sort_dir) ? $sort_dir : "desc";
      if (!function_exists("buildClientsSortUrl")) {
          function buildClientsSortUrl($column, $sortBy, $sortDir, $baseParts)
          {
              $parts = $baseParts;
              $nextDir =
                  $sortBy === $column && $sortDir === "desc" ? "asc" : "desc";
              $parts[] = "sort_by=" . urlencode($column);
              $parts[] = "sort_dir=" . $nextDir;
              return site_url("admin/clients") . "?" . implode("&", $parts);
          }
      }
      ?>
      <tr>
        <th class="checkAll-th">
          <div class="bulkbar">
            <label class="bulkbar__check">
              <input type="checkbox" id="checkAll">
              <input type="hidden" id="checkAllText" value="client">
            </label>
            <div class="bulkbar__panel">
              <span class="countOrders"></span>&nbsp;client selected
              <div class="dropdown">
                <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                  Actions <span class="caret"></span>
                </button>
                <ul class="dropdown-menu">
                  <li><a class="bulkorder" data-type="deactive">Suspend all</a></li>
                  <li><a class="bulkorder" data-type="active">Activate all</a></li>
                  <li><a class="bulkorder" data-type="del_price">Delete custom rates</a></li>
                  <li><a class="bulkorder" data-type="copy_price">Copy rates from user</a></li>
                </ul>
              </div>
            </div>
          </div>
        </th>
        <th class="column-id">
            <a href="<?php echo buildClientsSortUrl(
                "client_id",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                ID <?php if (
                    $curSortBy == "client_id"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
         <th>Username</th>
         <th>Email</th>
    <?php if ($settings["skype_area"] == 2):
        echo " <th>WhatsApp</th>";
    endif; ?>
        <th>
            <a href="<?php echo buildClientsSortUrl(
                "balance",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                Balance <?php if (
                    $curSortBy == "balance"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
        <th>
            <a href="<?php echo buildClientsSortUrl(
                "spent",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                Spent <?php if (
                    $curSortBy == "spent"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
        <th>
            <div class="dropdown" style="display: inline-block;">
                <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true" style="font-size: inherit; font-family: inherit; font-weight: inherit;">
                    Statuses <?php if (
                        !empty($selectedStatusKeys)
                    ): ?>(<?php echo count(
    $selectedStatusKeys,
); ?>)<?php endif; ?> <span class="caret"></span>
                </button>
                <ul class="dropdown-menu status-dropdown-menu" aria-labelledby="dropdownMenuStatus">
                    <li><a href="<?php echo buildClientsSortUrl(
                        "client_type",
                        $curSortBy,
                        $curSortDir,
                        $baseSortParts,
                    ); ?>" style="padding: 5px 15px; display: block;">Sort by Status <?php if (
    $curSortBy == "client_type"
): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php endif; ?></a></li>
                    <li class="divider"></li>
                    <?php foreach ($statusLabels as $statusVal => $statusLabel):

                        $sKey = array_search($statusVal, $statusMap);
                        if ($sKey === false) {
                            continue;
                        }
                        ?>
                    <li>
                        <label>
                            <span><?php echo $statusLabel; ?> (<?php echo isset(
     $statusCounts[$sKey],
 )
     ? $statusCounts[$sKey]
     : 0; ?>)</span>
                            <input type="checkbox" class="status-filter-checkbox" value="<?php echo $sKey; ?>" <?php if (
    in_array($sKey, $selectedStatusKeys)
): ?>checked<?php endif; ?> style="margin-left: 8px;">
                        </label>
                    </li>
                    <?php
                    endforeach; ?>
                    <li class="divider"></li>
                    <li><button type="button" class="btn btn-primary btn-xs status-apply-btn" onclick="applyStatusFilter()">Apply</button></li>
                </ul>
            </div>
        </th>
        <th>
            <a href="<?php echo buildClientsSortUrl(
                "register_date",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                Created <?php if (
                    $curSortBy == "register_date"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
        <th>
            <a href="<?php echo buildClientsSortUrl(
                "login_date",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                Last auth <?php if (
                    $curSortBy == "login_date"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
        <th>
            <a href="<?php echo buildClientsSortUrl(
                "discount_count",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                Discount <?php if (
                    $curSortBy == "discount_count"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
        <th>
            <a href="<?php echo buildClientsSortUrl(
                "coustm_rate",
                $curSortBy,
                $curSortDir,
                $baseSortParts,
            ); ?>" class="sort-header">
                Rates <?php if (
                    $curSortBy == "coustm_rate"
                ): ?><i class="fa fa-sort-<?php echo $curSortDir; ?>"></i><?php else: ?><i class="fa fa-sort"></i><?php endif; ?>
            </a>
        </th>
        <th>Action</th>
      </tr>
      </thead>
        <tbody>

          <?php foreach ($clients as $client): ?>
            <tr class="<?php if ($client["client_type"] == 1):
                echo "grey";
            endif; ?>" data-client-id="<?php echo (int) $client[
    "client_id"
]; ?>" data-client-type="<?php echo (int) $client[
    "client_type"
]; ?>" data-username="<?php echo htmlspecialchars(
    $client["username"],
    ENT_QUOTES,
    "UTF-8",
); ?>">
               <td><input type="checkbox" class="selectOrder" name="client[<?php echo (int) $client[
                   "client_id"
               ]; ?>]" value="1" style="border:1px solid #fff"></td>
               <td><?php echo (int)$client["client_id"]; ?></td>
               <td><?php echo htmlspecialchars($client["username"], ENT_QUOTES, 'UTF-8'); ?></td>
               <td><?php echo htmlspecialchars($client["email"], ENT_QUOTES, 'UTF-8'); ?></td>
        <?php if ($settings["skype_area"] == 2):
            $phoneDigits = preg_replace("/[^0-9]/", "", $client["telephone"]);
            if (!empty($phoneDigits)):
                echo '<td><a href="https://wa.me/' .
                    $phoneDigits .
                    '" target="_blank" title="Open WhatsApp" style="text-decoration:none;"><i class="fa-brands fa-whatsapp" style="font-size:18px;color:#25D366;vertical-align:middle;"></i></a></td>';
            else:
                echo "<td>-</td>";
            endif;
        endif; ?>
               <td class="cell--mono"><?php echo conrate($client["balance"], "balance"); ?></td>
               <td class="cell--mono"><?php echo conrate($client["spent"], "balance"); ?></td>
               <td><?php echo isset($statusLabels[$client["client_type"]])
                   ? $statusLabels[$client["client_type"]]
                   : "Unknown"; ?></td>
               <td><?php $rc_parts = explode(' ', (string)($client["register_date"] ?? '')); echo $rc_parts[0]; ?><br><small style="font-size:12px;"><?php echo $rc_parts[1] ?? ''; ?></small></td>
               <td><?php $lc_parts = explode(' ', (string)($client["login_date"] ?? '')); echo $lc_parts[0]; ?><br><small style="font-size:12px;"><?php echo $lc_parts[1] ?? ''; ?></small></td>

                <?php
                $clientDiscountCount = $discountCounts[(int)$client["client_id"]] ?? 0;
                ?>
                <td><button type="button" class="btn btn-default btn-xs"
                    style="cursor:pointer"
                    data-toggle="modal" data-target="#modalDiv"
                    data-id="<?php echo (int)$client["client_id"]; ?>"
                    data-action="price_user">Special Pricing
                    <?php if ($clientDiscountCount > 0): ?>
                      <span class="badge badge-xs"><?php echo $clientDiscountCount; ?></span>
                    <?php endif; ?>
                </button></td>

               <td>
                                                        <button type="button" class="btn btn-default btn-xs" style="cursor:pointer" data-toggle="modal" data-target="#modalDiv" data-id="<?php echo $client[
    "client_id"
]; ?>" data-action="coustm_rate">Discount (<?php echo htmlspecialchars($client["coustm_rate"], ENT_QUOTES, 'UTF-8'); ?>%)</button>
                                                    </td>




               <td class="service-block__action">
                 <div class="dropdown pull-right">
                   <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
                   <ul class="dropdown-menu">
                     <li><a style="cursor:pointer;"  data-toggle="modal" data-target="#modalDiv" data-action="edit_user" data-id="<?= $client[
                         "client_id"
                     ] ?>">Edit User</a></li>
                   <?php if (
                       $client["client_type"] == 2
                   ): ?>  <li><form method="post" action="<?php echo site_url(
      "admin/clients/login/" . $client["client_id"],
  ); ?>" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ""; ?>"><button type="submit" class="btn-link-dropdown">Open Account</button></form></li> <?php endif; ?>

                     <li><a style="cursor:pointer;"  data-toggle="modal" data-target="#modalDiv" data-action="pass_user" data-id="<?= $client[
                         "client_id"
                     ] ?>">Change Password</a></li>
                     <li><a style="cursor:pointer;"  data-toggle="modal" data-target="#modalDiv" data-action="secret_user" data-id="<?= $client[
                         "client_id"
                     ] ?>">Special Categories</a></li>

                     <?php if ($client["client_type"] == 1):
                         $type = "active";
                     else:
                         $type = "deactive";
                     endif; ?>
                     <li><form method="post" action="<?php echo site_url(
                         "admin/clients/" . $type . "/" . $client["client_id"],
                     ); ?>" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ""; ?>"><button type="submit" class="btn-link-dropdown"><?php if ($client["client_type"] == 1):
    echo "Activate account";
else:
    echo "Suspend account";
endif; ?></button></form></li>
                     <li><form method="post" action="<?php echo site_url(
                         "admin/clients/del_price/" . $client["client_id"],
                     ); ?>" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ""; ?>"><button type="submit" class="btn-link-dropdown">Delete Discounts</button></form></li>
                   </ul>
                 </div>
               </td>
             </tr>
          <?php endforeach; ?>

        </tbody>
        </table>
    </div>

    <?php if ($paginationArr["count"] > 1): ?>
      <nav>
        <ul class="pagination">
          <?php
          if ($paginationArr["current"] != 1): ?>
            <li class="page-item"><a class="page-link" href="<?php echo site_url(
                "admin/clients/1" . $search_link,
            ); ?>">&laquo;</a></li>
            <li class="page-item"><a class="page-link" href="<?php echo site_url(
                "admin/clients/" . $paginationArr["previous"] . $search_link,
            ); ?>">&lsaquo;</a></li>
          <?php endif;
          for ($page = 1; $page <= $pageCount; $page++):
              if (
                  $page >= $paginationArr["current"] - 9 and
                  $page <= $paginationArr["current"] + 9
              ): ?>
            <li class="page-item <?php if ($page == $paginationArr["current"]):
                echo "active";
            endif; ?> ">
              <a class="page-link" href="<?php echo site_url(
                  "admin/clients/" . $page . $search_link,
              ); ?>"><?php echo $page; ?></a>
            </li>
          <?php endif;
          endfor;
          if ($paginationArr["current"] != $paginationArr["count"]): ?>
            <li class="page-item"><a class="page-link" href="<?php echo site_url(
                "admin/clients/" . $paginationArr["next"] . $search_link,
            ); ?>">&rsaquo;</a></li>
            <li class="page-item"><a class="page-link" href="<?php echo site_url(
                "admin/clients/" . $paginationArr["count"] . $search_link,
            ); ?>">&raquo;</a></li>
          <?php endif;
          ?>
        </ul>
      </nav>
    <?php endif; ?>


</div>

<script>
// ---- Status filter function (existing) ----
function applyStatusFilter() {
    var statuses = [];
    $('.status-filter-checkbox:checked').each(function() {
        statuses.push('status[]=' + encodeURIComponent($(this).val()));
    });
    var url = '<?php echo site_url("admin/clients"); ?>';
    var parts = statuses;
    <?php if (isset($search_word) && $search_word !== ""): ?>
    parts.push('search=<?php echo urlencode($search_word); ?>');
    parts.push('search_type=<?php echo urlencode($search_where); ?>');
    <?php endif; ?>
    <?php if (
        isset($sort_by) &&
        $sort_by !== "" &&
        isset($sort_dir) &&
        $sort_dir !== ""
    ): ?>
    parts.push('sort_by=<?php echo urlencode($sort_by); ?>');
    parts.push('sort_dir=<?php echo urlencode($sort_dir); ?>');
    <?php endif; ?>
    if (parts.length > 0) {
        url += '?' + parts.join('&');
    }
    window.location.href = url;
}
$(document).on('click', '.status-dropdown-menu', function(e) {
    e.stopPropagation();
});

// ---- Bulk checkbox + bulkbar logic ----
$(document).ready(function() {
  // ---- Totals toggle (Show / Hide - Images 3 & 4) ----
  var totalsKey = 'royalpanel_clients_totals_visible';
  var isTotalsVisible = localStorage.getItem(totalsKey) === '1';
  if (isTotalsVisible) {
    $('#clientsTotalsDivider').hide();
    $('#clientsTotalsBox').show();
  } else {
    $('#clientsTotalsDivider').show();
    $('#clientsTotalsBox').hide();
  }

  $('#clientsTotalsDivider').on('click', function() {
    $('#clientsTotalsDivider').hide();
    $('#clientsTotalsBox').slideDown(150);
    localStorage.setItem(totalsKey, '1');
  });

  $('#btnHideTotals').on('click', function() {
    $('#clientsTotalsBox').slideUp(150, function() {
      $('#clientsTotalsDivider').fadeIn(150);
    });
    localStorage.setItem(totalsKey, '0');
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

  // Open "Copy custom rates" modal (Image 2)
  function openCopyCustomRatesModal(selectedIds) {
    var $modal = $('#modalDiv');
    $modal.find('#modalTitle').text('Copy custom rates');
    $modal.find('#modalContent').html(
      '<div class="modal-body text-center" style="padding:40px 20px;">' +
      '<i class="fa fa-spinner fa-spin fa-3x text-muted" aria-hidden="true"></i>' +
      '<p style="margin-top:15px;color:#777;">Loading users...</p>' +
      '</div>'
    );
    $modal.modal('show');

    var csrfToken = $('meta[name="csrf-token"]').attr('content') ||
                    $('input[name="csrf_token"]').val() ||
                    '<?php echo $_SESSION["csrf_token"] ?? ""; ?>';

    $.ajax({
      url: '<?php echo site_url("admin/ajax_data"); ?>',
      type: 'POST',
      data: {
        action: 'copy_price',
        ids: selectedIds,
        csrf_token: csrfToken
      },
      dataType: 'json',
      success: function(response) {
        if (response && response.content) {
          if (response.title) {
            $modal.find('#modalTitle').text(response.title);
          }
          $modal.find('#modalContent').html(response.content);
        } else {
          var err = (response && response.error) ? response.error : 'Failed to load user data.';
          $modal.find('#modalContent').html(
            '<div class="modal-body"><div class="alert alert-danger">' + err + '</div></div>' +
            '<div class="modal-footer" style="text-align:left;border-top:none;"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>'
          );
        }
      },
      error: function(xhr, status, error) {
        var err = 'An error occurred while loading the modal.';
        if (xhr && xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) {
          err = xhr.responseJSON.error || xhr.responseJSON.message;
        } else if (xhr && xhr.responseText) {
          try {
            var parsed = JSON.parse(xhr.responseText);
            if (parsed.error || parsed.message) err = parsed.error || parsed.message;
          } catch(e) {}
        }
        $modal.find('#modalContent').html(
          '<div class="modal-body"><div class="alert alert-danger">' + err + '</div></div>' +
          '<div class="modal-footer" style="text-align:left;border-top:none;"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>'
        );
      }
    });
  }

  // Bulk action click handler
  $(document).on('click', '.bulkorder', function(e) {
    e.preventDefault();
    var actionType = $(this).data('type');
    var selectedIds = [];
    $('input.selectOrder:checked').each(function() {
      var $row = $(this).closest('tr');
      selectedIds.push($row.data('client-id'));
    });

    if (selectedIds.length === 0) {
      alert('Please select at least one client.');
      return;
    }

    if (actionType === 'copy_price') {
      openCopyCustomRatesModal(selectedIds);
      return;
    }

    var confirmText = null;
    if (actionType === 'del_price') {
      confirmText = 'Delete custom rates for ' + selectedIds.length + ' client(s)? This cannot be undone.';
    } else if (actionType === 'deactive') {
      confirmText = 'Suspend ' + selectedIds.length + ' client(s)? They will not be able to place orders.';
    } else if (actionType === 'active') {
      confirmText = 'Activate ' + selectedIds.length + ' client(s)?';
    }
    if (confirmText && !confirm(confirmText)) {
      return;
    }

    // Build form and submit
    var $form = $('<form method="post" action="<?php echo site_url(
        "admin/clients/multi-action",
    ); ?>" style="display:none;">');
    $form.append('<input type="hidden" name="csrf_token" value="<?php echo $_SESSION[
        "csrf_token"
    ] ?? ""; ?>">');
    $form.append('<input type="hidden" name="bulkStatus" value="' + actionType + '">');
    $.each(selectedIds, function(i, id) {
      $form.append('<input type="hidden" name="client[' + id + ']" value="1">');
    });
    $('body').append($form);
    $form.submit();
  });

  // Initial state
  updateBatchOperations();
});
</script>

<?php include "footer.php"; ?>
