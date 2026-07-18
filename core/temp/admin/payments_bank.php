<?php include "header.php"; ?>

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
  z-index: 5;
  background: #f8f9fa;
  padding: 10px 10px;
  border-bottom: 2px solid #dee2e6;
  text-align: left;
  vertical-align: middle;
  overflow: visible !important;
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

/* Column widths matching Bank Payments columns */
.table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 72px; }  /* ID */
.table.order-table th:nth-child(2), .table.order-table td:nth-child(2) { width: 120px; } /* User */
.table.order-table th:nth-child(3), .table.order-table td:nth-child(3) { width: 100px; } /* Amount */
.table.order-table th:nth-child(4), .table.order-table td:nth-child(4) { width: 150px; } /* Bank */
.table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { width: 90px; }  /* Receipt */
.table.order-table th:nth-child(6), .table.order-table td:nth-child(6) { width: 115px; } /* Status */
.table.order-table th:nth-child(7), .table.order-table td:nth-child(7) { width: auto; }  /* Note/Memo */
.table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { width: 150px; } /* Created */
.table.order-table th:nth-child(9), .table.order-table td:nth-child(9) { width: 150px; } /* Updated */
.table.order-table th:nth-child(10), .table.order-table td:nth-child(10) { width: 90px; } /* Actions */

/* Status labels — simple colored text */
.label { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; }
.label-success { background: #e6f4ea; color: #1e7e34; }
.label-warning { background: #fff3e0; color: #856404; }
.label-danger { background: #fce8e6; color: #d93025; }
.label-default { background: #f1f3f4; color: #5f6368; }

@media (max-width: 768px){
  .table.order-table th, .table.order-table td { padding: 6px; }
  .btn-xs { font-size: 10px; padding: 3px 6px; }
}

/* Column filter dropdown buttons */

/* FIX: Remove overflow clipping so filter panels can extend below table header */
.orders-table-wrap,
.orders-table-wrap.table-responsive {
  overflow: visible !important;
}
.table.order-table { overflow: visible !important; }
.table.order-table thead th {
  position: sticky;
  top: 0;
  z-index: 5;
  overflow: visible !important;
}
.table.order-table thead th.filter-open { z-index: 100 !important; }

.col-filter-wrap { position: relative; display: inline-block; }
.col-filter-btn {
  background: #fff; border: 1px solid #c4c9cf; border-radius: 4px;
  padding: 3px 8px; cursor: pointer; user-select: none;
  color: #333; font-size: 12px; font-weight: 600; text-decoration: none;
  display: inline-flex; align-items: center; gap: 5px;
  line-height: 1.4;
}
.col-filter-btn:hover {
  background: #f1f3f4; border-color: #a0a7af;
}
.col-filter-btn:focus { outline: 2px solid #4285f4; outline-offset: -2px; }
.col-filter-btn .flt-caret { font-size: 10px; color: #5f6368; }
.col-filter-btn .filter-active { color: #1e7e34; font-size: 11px; }
.col-filter-panel {
  display: none; position: absolute; top: 100%; left: 0; z-index: 9999;
  background: #fff; border: 1px solid #e0e0e0; border-radius: 6px;
  box-shadow: 0 4px 16px rgba(0,0,0,0.10); min-width: 220px;
  max-height: 360px; overflow: hidden; padding: 0;
}
.col-filter-panel--right { left: auto; right: 0; }
.col-filter-panel.open { display: block; }
.col-filter-search {
  display: flex; align-items: center; padding: 8px 10px;
  border-bottom: 1px solid #eee; gap: 6px;
}
.col-filter-search input {
  flex: 1; border: 1px solid #ddd; border-radius: 4px;
  padding: 5px 8px; font-size: 12px; outline: none;
}
.col-filter-search input:focus { border-color: #333; }
.col-filter-list { list-style: none; margin: 0; padding: 4px 0; max-height: 280px; overflow-y: auto; }
.col-filter-list li { margin: 0; }
.col-filter-list li a {
  display: block; padding: 6px 14px; font-size: 13px;
  color: #333; text-decoration: none; white-space: nowrap;
}
.col-filter-list li a:hover { background: #f5f5f5; }
.col-filter-list li a.active { background: #f0f0f0; font-weight: 600; }
.col-filter-list li a .cnt { color: #999; font-weight: 400; }

/* Toolbar styling */
.orders-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 16px;
}
.orders-toolbar__left { display: flex; flex-wrap: wrap; gap: 6px; }
.orders-toolbar__right { margin-left: auto; display: flex; align-items: center; gap: 12px; }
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
#exportCsvLink:hover { text-decoration: underline !important; }

.dropdown-menu {
    display: none;
    position: absolute;
    right: 0;
    top: 100%;
    background: #fff;
    border: 1px solid #eee;
    border-radius: 6px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    z-index: 100;
    min-width: 140px;
    padding: 4px 0;
}
.dropdown.open .dropdown-menu {
    display: block;
}
.pagination {
    display: flex;
    list-style: none;
    padding: 24px 0 0 0;
    gap: 6px;
    margin: 0;
}
.pagination a {
    padding: 6px 12px;
    border: 1px solid #eee;
    border-radius: 4px;
    text-decoration: none;
    color: #555;
    background: #fff;
}
.pagination .active a {
    background: #111;
    color: #fff;
    border-color: #111;
}
.text-right { text-align: right; }
.text-mono { font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; font-size: 12px; }
</style>

<div class="container-fluid">

    <?php if (isset($success) && $success): ?>
        <div class="alert alert-success alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
            <?php echo htmlspecialchars($successText, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error) && $error): ?>
        <div class="alert alert-danger alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
            <?php echo htmlspecialchars($errorText, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <!-- Payments toolbar: actions (left) + search form (right) -->
    <div class="orders-toolbar">
        <div class="orders-toolbar__left">
            <button class="btn btn-primary" data-toggle="modal" data-target="#modalDiv" data-action="payment_banknew" aria-label="Add new bank payment" style="margin-right:5px">
                Add payment
            </button>
            <a href="/admin/payments" class="btn btn-outline-primary" aria-label="View online payments" style="margin-right:5px">
                Online Payments
            </a>
            <a href="/admin/payments/referral" class="btn btn-outline-primary" style="margin-right:5px">
                Referral Payouts
            </a>
        </div>
        <div class="orders-toolbar__right">
            <a id="exportCsvLink" style="color: #337ab7; cursor: pointer; text-decoration: none; font-size: 16px; font-weight: 530; line-height: 34px; display: inline-block;">Export</a>
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/payments/bank") ?>"
                  class="form-inline orders-search-form">

                <div class="form-group search-input-wrapper">
                    <span class="search-icon">
                        <i class="fa fa-search"></i>
                    </span>
                    <input type="text" name="search" class="form-control orders-search__input"
                           value="<?= htmlspecialchars($search_word ?? "", ENT_QUOTES, "UTF-8") ?>"
                           placeholder="Search bank payments...">
                </div>

                <div class="form-group orders-search__select-wrapper">
                    <select name="search_type" class="form-control orders-search__select">
                        <option value="username"   <?= ($search_where ?? "") == "username"   ? "selected" : "" ?>>Username</option>
                        <option value="payment_id" <?= ($search_where ?? "") == "payment_id" ? "selected" : "" ?>>Payment ID</option>
                        <option value="payment_note" <?= ($search_where ?? "") == "payment_note" ? "selected" : "" ?>>Memo</option>
                        <option value="payment_ip" <?= ($search_where ?? "") == "payment_ip" ? "selected" : "" ?>>IP</option>
                    </select>
                </div>

                <div class="form-group">
                    <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bank Payment Table -->
    <div class="table-responsive orders-table-wrap">
        <table class="table order-table">
            <?php
            // Sort helper: builds URL with sort/dir toggled, preserving all other GET params
            $buildSortUrl = function($col) use ($search_link, $sort_by, $sort_dir) {
                $newDir = ($sort_by === $col && $sort_dir === 'asc') ? 'desc' : 'asc';
                $base = site_url("admin/payments/bank/1");
                $params = [];
                if (!empty($search_link)) {
                    parse_str(ltrim($search_link, '?'), $params);
                }
                $params['sort'] = $col;
                $params['dir'] = $newDir;
                return $base . '?' . http_build_query($params);
            };
            $sortIcon = function($col) use ($sort_by, $sort_dir) {
                if ($sort_by !== $col) return ' <i class="fa fa-sort" style="color:#ccc;font-size:11px;"></i>';
                return $sort_dir === 'asc'
                    ? ' <i class="fa fa-sort-up" style="color:#333;font-size:11px;"></i>'
                    : ' <i class="fa fa-sort-down" style="color:#333;font-size:11px;"></i>';
            };
            // Filter URL builder: adds/changes a filter param while preserving all other params
            $buildFilterUrl = function($paramName, $paramValue) use ($search_link) {
                $base = site_url("admin/payments/bank/1");
                $params = [];
                if (!empty($search_link)) {
                    parse_str(ltrim($search_link, '?'), $params);
                }
                unset($params['url']);
                if ($paramValue === '' || $paramValue === null) {
                    unset($params[$paramName]);
                } else {
                    $params[$paramName] = $paramValue;
                }
                return $base . '?' . http_build_query($params);
            };
            // Get current filter values
            $currentBank = $_GET['bank'] ?? '';
            $currentStatus = $_GET['status'] ?? '';
            ?>
            <thead>
                <tr>
                    <th><a href="<?php echo $buildSortUrl('payment_id'); ?>" style="color:inherit;text-decoration:none;">ID<?php echo $sortIcon('payment_id'); ?></a></th>
                    <th>User</th>
                    <th class="text-right">Amount</th>
                    <th>
                        <div class="col-filter-wrap">
                            <button class="col-filter-btn" type="button">
                                Bank<?php if ($currentBank !== ''): ?> <span class="filter-active"><i class="fa fa-filter"></i></span><?php endif; ?> <span class="flt-caret">&#9662;</span>
                            </button>
                            <div class="col-filter-panel">
                                <div class="col-filter-search"><i class="fa fa-search" style="color:#aaa;font-size:12px;"></i><input type="text" placeholder="Search..."></div>
                                <ul class="col-filter-list">
                                    <?php
                                    $totalBankCount = array_sum(array_values($bank_counts_raw));
                                    $allBankUrl = $buildFilterUrl('bank', '');
                                    ?>
                                    <li><a href="<?php echo $allBankUrl; ?>" class="<?php echo $currentBank === '' ? 'active' : ''; ?>">All <span class="cnt">(<?php echo (int) $totalBankCount; ?>)</span></a></li>
                                    <?php foreach ($all_banks as $bId => $bName):
                                        $bCount = (int) ($bank_counts_raw[$bId] ?? 0);
                                        if ($bCount === 0 && (string) $bId != $currentBank) continue;
                                        $bUrl = $buildFilterUrl('bank', $bId);
                                        $bLabel = htmlspecialchars($bName, ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <li><a href="<?php echo $bUrl; ?>" class="<?php echo (string) $currentBank === (string) $bId ? 'active' : ''; ?>"><?php echo $bLabel; ?> <span class="cnt">(<?php echo $bCount; ?>)</span></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </th>
                    <th>Receipt</th>
                    <th>
                        <div class="col-filter-wrap">
                            <button class="col-filter-btn" type="button">
                                Status<?php if ($currentStatus !== ''): ?> <span class="filter-active"><i class="fa fa-filter"></i></span><?php endif; ?> <span class="flt-caret">&#9662;</span>
                            </button>
                            <div class="col-filter-panel">
                                <div class="col-filter-search"><i class="fa fa-search" style="color:#aaa;font-size:12px;"></i><input type="text" placeholder="Search..."></div>
                                <ul class="col-filter-list">
                                    <?php
                                    $totalStatusCount = array_sum(array_values($status_counts_raw));
                                    $allStatusUrl = $buildFilterUrl('status', '');
                                    ?>
                                    <li><a href="<?php echo $allStatusUrl; ?>" class="<?php echo $currentStatus === '' ? 'active' : ''; ?>">All <span class="cnt">(<?php echo (int) $totalStatusCount; ?>)</span></a></li>
                                    <?php foreach ($status_list as $sId => $sLabel):
                                        $sCount = (int) ($status_counts_raw[$sId] ?? 0);
                                        $sUrl = $buildFilterUrl('status', $sId);
                                    ?>
                                    <li><a href="<?php echo $sUrl; ?>" class="<?php echo (string) $currentStatus === (string) $sId ? 'active' : ''; ?>"><?php echo htmlspecialchars($sLabel, ENT_QUOTES, 'UTF-8'); ?> <span class="cnt">(<?php echo $sCount; ?>)</span></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </th>
                    <th>Note</th>
                    <th><a href="<?php echo $buildSortUrl('payment_create_date'); ?>" style="color:inherit;text-decoration:none;">Created<?php echo $sortIcon('payment_create_date'); ?></a></th>
                    <th><a href="<?php echo $buildSortUrl('payment_update_date'); ?>" style="color:inherit;text-decoration:none;">Updated<?php echo $sortIcon('payment_update_date'); ?></a></th>
                    <th></th>
                </tr>
            </thead>

            <tbody>
                <?php if (!empty($payments)): ?>
                    <?php foreach ($payments as $payment): ?>
                        <?php
                        $pid = (int) $payment["payment_id"];
                        $user = htmlspecialchars(
                            $payment["username"],
                            ENT_QUOTES,
                            "UTF-8",
                        );
                        $bankName = htmlspecialchars(
                            $payment["bank_name"] ?? "—",
                            ENT_QUOTES,
                            "UTF-8",
                        );
                        $note = trim((string) $payment["payment_note"]);
                        $noteEsc = htmlspecialchars($note, ENT_QUOTES, "UTF-8");

                        // Format amount
                        $amount = number_format(
                            (float) $payment["payment_amount"],
                            2,
                            ".",
                            ",",
                        );

                        // Format dates
                        $created = htmlspecialchars(
                            date(
                                "M d, Y H:i",
                                strtotime($payment["payment_create_date"]),
                            ),
                            ENT_QUOTES,
                            "UTF-8",
                        );
                        $updated = htmlspecialchars(
                            date(
                                "M d, Y H:i",
                                strtotime($payment["payment_update_date"]),
                            ),
                            ENT_QUOTES,
                            "UTF-8",
                        );

                        // Status
                        $status_class = "default";
                        $status_text = "Unknown";
                        switch ($payment["payment_status"]) {
                            case 1:
                                $status_text = "Pending";
                                $status_class = "warning";
                                break;
                            case 2:
                                $status_text = "Canceled";
                                $status_class = "danger";
                                break;
                            case 3:
                                $status_text = "Completed";
                                $status_class = "success";
                                break;
                            case 4:
                                $status_text = "Expired";
                                $status_class = "default";
                                break;
                        }

                        // Receipt image
                        $receipt_image = false;
                        if (
                            $payment_extra = @json_decode(
                                $payment["payment_extra"],
                                true,
                            )
                        ) {
                            if (isset($payment_extra["payment_bank_image"])) {
                                $receipt_image = htmlspecialchars(
                                    $payment_extra["payment_bank_image"],
                                    ENT_QUOTES,
                                    "UTF-8",
                                );
                            }
                        }
                        ?>

                        <tr>
                            <td><?php echo $pid; ?></td>
                            <td><?php echo $user; ?></td>
                            <td class="text-right text-mono"><?php echo $amount; ?></td>
                            <td><?php echo $bankName; ?></td>
                            <td>
                                <?php if ($receipt_image): ?>
                                    <a href="<?php echo site_url(
                                        $receipt_image,
                                    ); ?>" target="_blank" rel="noopener noreferrer">View</a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><span class="label label-<?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                            <td><?php echo !empty($note)
                                ? (strlen($note) > 40
                                    ? htmlspecialchars(
                                            substr($note, 0, 40),
                                            ENT_QUOTES,
                                            "UTF-8",
                                        ) . "..."
                                    : $noteEsc)
                                : "—"; ?></td>
                            <td class="text-nowrap"><?php echo $created; ?></td>
                            <td class="text-nowrap"><?php echo $updated; ?></td>
                            <td class="service-block__action">
                                <div class="dropdown">
                                    <button type="button" class="btn btn-xs btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Payment actions">
                                        Actions <span class="caret"></span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-right">
                                        <li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="payment_bankedit" data-id="<?php echo (int) $pid; ?>">Edit</a></li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="text-center" style="padding: 40px; color: #999;"></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination & Page Showing -->
    <div class="row" style="margin-top: 10px;">
        <div class="col-sm-8">
            <?php if ($paginationArr["count"] > 1): ?>
                <nav aria-label="Pagination">
                    <ul class="pagination">
                        <?php if ($paginationArr["current"] != 1): ?>
                            <li><a href="<?php echo site_url(
                                "admin/payments/bank/1" . $search_link,
                            ); ?>">First</a></li>
                            <li><a href="<?php echo site_url(
                                "admin/payments/bank/" .
                                    $paginationArr["previous"] .
                                    $search_link,
                            ); ?>">Previous</a></li>
                        <?php endif; ?>

                        <?php for ($page = 1; $page <= $pageCount; $page++): ?>
                            <?php if (
                                $page >= $paginationArr["current"] - 4 &&
                                $page <= $paginationArr["current"] + 4
                            ): ?>
                                <li <?php if (
                                    $page == $paginationArr["current"]
                                ) {
                                    echo 'class="active"';
                                } ?>>
                                    <a href="<?php echo site_url(
                                        "admin/payments/bank/" .
                                            $page .
                                            $search_link,
                                    ); ?>"><?php echo $page; ?></a>
                                </li>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if (
                            $paginationArr["current"] != $paginationArr["count"]
                        ): ?>
                            <li><a href="<?php echo site_url(
                                "admin/payments/bank/" .
                                    $paginationArr["next"] .
                                    $search_link,
                            ); ?>">Next</a></li>
                            <li><a href="<?php echo site_url(
                                "admin/payments/bank/" .
                                    $paginationArr["count"] .
                                    $search_link,
                            ); ?>">Last</a></li>
                        <?php endif; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
        <div class="col-sm-4 text-right text-muted" style="padding-top: 20px;">
            <?php
            $from = ($paginationArr["current"] - 1) * 50 + 1;
            $to = $from + count($payments) - 1;
            ?>
            <?php if (!empty($payments)): ?>
                Showing <?php echo (int) $from; ?>–<?php echo (int) $to; ?> of <?php echo (int) $count; ?>
            <?php else: ?>

            <?php endif; ?>
        </div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {

    // =============================================
    // 1. Actions column dropdown toggles (scoped to table area only)
    // =============================================
    document.querySelectorAll('.orders-table-wrap .dropdown-toggle').forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var parent = this.closest('.dropdown');
            if (!parent) return;
            var menu = parent.querySelector('.dropdown-menu');
            if (!menu) return;
            // Close all other dropdowns
            document.querySelectorAll('.dropdown.open').forEach(function(d) {
                if (d !== parent) d.classList.remove('open');
            });
            parent.classList.toggle('open');
        });
    });

    // =============================================
    // 2. Column filter dropdown toggles (Bank, Status)
    // =============================================
    document.querySelectorAll('.col-filter-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var wrap = this.closest('.col-filter-wrap');
            var panel = wrap.querySelector('.col-filter-panel');
            var isOpen = panel.classList.contains('open');

            // Close all other filter panels AND action dropdowns
            document.querySelectorAll('.col-filter-panel.open').forEach(function(p) {
                if (p !== panel) { p.classList.remove('open'); var pt = p.closest('th'); if (pt) pt.classList.remove('filter-open'); }
            });
            document.querySelectorAll('.dropdown.open').forEach(function(d) {
                d.classList.remove('open');
            });

            if (!isOpen) {
                var th = this.closest('th');
                if (th) th.classList.add('filter-open');
                panel.classList.add('open');
                var input = panel.querySelector('.col-filter-search input');
                if (input) { input.value = ''; setTimeout(function(){ input.focus(); }, 50); }
                panel.querySelectorAll('.col-filter-list li').forEach(function(li) {
                    li.style.display = '';
                });
            } else {
                var th = this.closest('th');
                if (th) th.classList.remove('filter-open');
                panel.classList.remove('open');
            }
        });
    });

    // Search filtering inside filter panels
    document.querySelectorAll('.col-filter-search input').forEach(function(input) {
        input.addEventListener('input', function() {
            var panel = this.closest('.col-filter-panel');
            var query = this.value.toLowerCase();
            panel.querySelectorAll('.col-filter-list li').forEach(function(li) {
                li.style.display = li.textContent.toLowerCase().indexOf(query) !== -1 ? '' : 'none';
            });
        });
        input.addEventListener('click', function(e) { e.stopPropagation(); });
    });

    // Prevent filter list link clicks from bubbling to outside-click handler
    document.querySelectorAll('.col-filter-list a').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    });

    // =============================================
    // 3. Global outside-click: close ALL open panels
    // =============================================
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.col-filter-wrap')) {
            document.querySelectorAll('.col-filter-panel.open').forEach(function(p) {
                p.classList.remove('open');
                var pt = p.closest('th');
                if (pt) pt.classList.remove('filter-open');
            });
        }
        if (!e.target.closest('.dropdown')) {
            document.querySelectorAll('.dropdown.open').forEach(function(d) {
                d.classList.remove('open');
            });
        }
    });

    // =============================================
    // 4. CSV Export
    // =============================================
    $('#exportCsvLink').on('click', function() {
        var rows = [];
        var headers = ['ID','User','Amount','Bank','Receipt','Status','Note','Created','Updated'];
        rows.push(headers.join(','));
        $('.table.order-table tbody tr').each(function() {
            var $tr = $(this);
            var cols = [];
            $tr.find('td').each(function(index) {
                if (index >= 9) return;
                var text = $(this).text().trim().replace(/\s+/g, ' ');
                if (text.indexOf(',') !== -1 || text.indexOf('"') !== -1 || text.indexOf('\n') !== -1) {
                    text = '"' + text.replace(/"/g, '""') + '"';
                }
                cols.push(text);
            });
            if (cols.length > 0) rows.push(cols.join(','));
        });
        if (rows.length <= 1) { alert('No payments to export.'); return; }
        var blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'bank_payments_export_' + new Date().toISOString().slice(0,10) + '.csv';
        link.click();
    });

});
</script>

<?php include "footer.php"; ?>
