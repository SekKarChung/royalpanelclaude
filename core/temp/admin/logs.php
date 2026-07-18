<?php include 'header.php'; ?>
<div class="container-fluid">

        <!-- Logs toolbar: page nav (left) + search form (right) -->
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
            <a href="/admin/logs" class="btn btn-primary" style="margin-right:5px">System Logs</a>
            <a href="/admin/provider_logs" class="btn btn-outline-primary" style="margin-right:5px">Provider Logs</a>
            <a href="/admin/guard_logs" class="btn btn-outline-primary" style="margin-right:5px">
              Protection Logs
              <?php $guardCount = countRow(['table'=>'guard_log']); ?>
              <?php if($guardCount): ?>
                <span class="badge" style="background-color:#6d47bb; margin-left:4px;"><?= (int)$guardCount; ?></span>
              <?php endif; ?>
            </a>
          </div>
          <div class="orders-toolbar__right">
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/logs") ?>"
                  class="form-inline orders-search-form">

              <div class="form-group search-input-wrapper">
                <span class="search-icon">
                  <i class="fa fa-search"></i>
                </span>
                <input type="text" name="search" class="form-control orders-search__input"
                       value="<?= htmlspecialchars($search_word ?? "", ENT_QUOTES) ?>"
                       placeholder="Search...">
              </div>

              <div class="form-group orders-search__select-wrapper">
                <select name="search_type" class="form-control orders-search__select">
                  <option value="username" <?= ($search_where ?? "") == "username" ? "selected" : "" ?>>Username</option>
                  <option value="action"   <?= ($search_where ?? "") == "action"   ? "selected" : "" ?>>Event</option>
                </select>
              </div>

              <div class="form-group">
                <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
              </div>
            </form>
          </div>
        </div>

   <div class="row">
      <div class="col-lg-12">
         <div class="panel panel-default">

            <!-- /.panel-heading -->
            <div class="panel-body">
                 <h4>Loglar</h4>
               <div class="table-responsive">
                 <form id="changebulkForm" action="<?php echo site_url("admin/logs/multi-action") ?>" method="post">
                  <input type="hidden" name="csrf_token" value="<?php echo $_SESSION["csrf_token"] ?? ''; ?>">
                  <table class="table">
                     <thead>
                        <tr>
                          <th class="checkAll-th">
                             <div class="checkAll-holder">
                                <input type="checkbox" id="checkAll">
                                <input type="hidden" id="checkAllText" value="order">
                             </div>
                             <div class="action-block">
                                <ul class="action-list" style="margin:5px 0 0 0!important">
                                   <li><span class="countOrders"></span> log selected</li>
                                   <li>
                                      <div class="dropdown">
                                         <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown"> batch operations <span class="caret"></span></button>
                                         <ul class="dropdown-menu">
                                            <li>
                                              <a class="bulkorder" data-type="delete">delete</a>
                                            </li>
                                         </ul>
                                      </div>
                                   </li>
                                </ul>
                             </div>
                          </th>
                           <th>Username</th>
                           <th>Detail</th>
                           <th>IP Address</th>
                           <th>Date</th>
                        </tr>
                     </thead>
                       <tbody>
                         <?php if( !$logs ): ?>
                           <tr>
                             <td colspan="4"><center>No logs found</center></td>
                           </tr>
                         <?php endif; ?>
                         <?php foreach($logs as $log): ?>
                          <tr>
                            <td><input type="checkbox" class="selectOrder" name="log[<?php echo $log["id"] ?>]" value="1" style="border:1px solid #fff"></td>
                             <td><?php echo htmlspecialchars($log["username"], ENT_QUOTES, 'UTF-8') ?></td>
                             <td><?php echo htmlspecialchars($log["action"], ENT_QUOTES, 'UTF-8') ?></td>
                             <td><a href="https://dnschecker.org/ip-location.php?ip=<?php echo urlencode($log["report_ip"]) ?>"  target="_blank"><?php echo htmlspecialchars($log["report_ip"], ENT_QUOTES, 'UTF-8') ?></a></td>
                             <td><?php echo $log["report_date"] ?></td>
                          </tr>
                        <?php endforeach; ?>
                       </tbody>
                       <input type="hidden" name="bulkStatus" id="bulkStatus" value="0">
                  </table>
                 </form>
               </div>
            </div>
         </div>
         <?php if( $paginationArr["count"] > 1 ): ?>
           <div class="row">
              <div class="col-sm-8">
                 <nav>
                    <ul class="pagination">
                      <?php if( $paginationArr["current"] != 1 ): ?>
                       <li class="prev"><a href="<?php echo site_url("admin/logs/1/".$search_link) ?>">&laquo;</a></li>
                       <li class="prev"><a href="<?php echo site_url("admin/logs/".$paginationArr["previous"]."/".$search_link) ?>">&lsaquo;</a></li>
                       <?php
                           endif;
                           for ($page=1; $page<=$pageCount; $page++):
                             if( $page >= ($paginationArr['current']-9) and $page <= ($paginationArr['current']+9) ):
                       ?>
                       <li class="<?php if( $page == $paginationArr["current"] ): echo "active"; endif; ?> "><a href="<?php echo site_url("admin/logs/".$page.$search_link) ?>"><?=$page?></a></li>
                       <?php endif; endfor;
                             if( $paginationArr["current"] != $paginationArr["count"] ):
                       ?>
                       <li class="next"><a href="<?php echo site_url("admin/logs/".$paginationArr["next"]."/".$search_link) ?>" data-page="1">&rsaquo;</a></li>
                       <li class="next"><a href="<?php echo site_url("admin/logs/".$paginationArr["count"]."/".$search_link) ?>" data-page="1">&raquo;</a></li>
                       <?php endif; ?>
                    </ul>
                 </nav>
              </div>
           </div>
         <?php endif; ?>
      </div>
   </div>
</div>

<div class="modal modal-center fade" id="confirmChange" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" data-backdrop="static">
   <div class="modal-dialog modal-dialog-center" role="document">
      <div class="modal-content">
         <div class="modal-body text-center">
            <h4>Are you sure you want to perform the operation??</h4>
            <div align="center">
               <a class="btn btn-primary" href="" id="confirmYes">Yes</a>
               <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
            </div>
         </div>
      </div>
   </div>
</div>
<?php include 'footer.php'; ?>
