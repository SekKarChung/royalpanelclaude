<?php include "header.php"; ?>
<?php
$assignmentModuleQuery = $conn->prepare("SELECT status FROM modules WHERE id = 9 LIMIT 1");
$assignmentModuleQuery->execute();
$assignmentModule = $assignmentModuleQuery->fetch(PDO::FETCH_ASSOC);
$assignmentEnabled = ($assignmentModule && (int)$assignmentModule["status"] === 2);
?>
<div class="container-fluid">
        <link rel="stylesheet" href="/assets/css/admin/tickets.css">

        <div class="orders-toolbar">
          <div class="orders-toolbar__left">
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#modalDiv" data-action="new_ticket" style="margin-right:5px">Create Tickets</button>
            <?php if (($filterQuery["read_status"] ?? "") === "unread") { ?>
              <a href="<?= site_url(
                  "admin/tickets",
              ) ?>" class="btn btn-outline-primary" style="margin-right:5px">Show All</a>
            <?php } else { ?>
              <a href="<?= site_url(
                  "admin/tickets",
              ) ?>?search=unread" class="btn btn-outline-primary" style="margin-right:5px">Show Unread</a>
            <?php } ?>
          </div>
          <div class="orders-toolbar__right">
            <form id="ordersSearchForm" method="get"
                  action="<?= site_url("admin/tickets") ?>"
                  class="form-inline orders-search-form">
<?php if (!empty($filterQuery["read_status"])): ?>
<input type="hidden" name="read_status" value="<?= htmlspecialchars($filterQuery["read_status"], ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
<?php if (!empty($filterQuery["status"])): ?>
<input type="hidden" name="status" value="<?= htmlspecialchars($filterQuery["status"], ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
<?php if (!empty($filterQuery["sort_by"])): ?>
<input type="hidden" name="sort_by" value="<?= htmlspecialchars($filterQuery["sort_by"], ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
<?php if (!empty($filterQuery["sort_dir"])): ?>
<input type="hidden" name="sort_dir" value="<?= htmlspecialchars($filterQuery["sort_dir"], ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
<?php if (!empty($filterQuery["assignee_id"])): ?>
<input type="hidden" name="assignee_id" value="<?= htmlspecialchars($filterQuery["assignee_id"], ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>

              <div class="form-group search-input-wrapper">
                <span class="search-icon">
                  <i class="fa fa-search"></i>
                </span>
                <input type="text" name="search" class="form-control orders-search__input"
                       value="<?= htmlspecialchars(
                           $filterQuery["search"] ?? "",
                           ENT_QUOTES,
                       ) ?>"
                       placeholder="Search...">
              </div>

              <div class="form-group orders-search__select-wrapper">
                <select name="search_type" class="form-control orders-search__select">
                  <option value="ticket_id" <?= ($filterQuery["search_type"] ??
                      "") ===
                  "ticket_id"
                      ? "selected"
                      : "" ?>>Ticket ID</option>
                  <option value="subject"   <?= ($filterQuery["search_type"] ??
                      "") ===
                  "subject"
                      ? "selected"
                      : "" ?>>Subject</option>
                  <option value="message"   <?= ($filterQuery["search_type"] ??
                      "") ===
                  "message"
                      ? "selected"
                      : "" ?>>Message</option>
                  <option value="client"    <?= ($filterQuery["search_type"] ??
                      "") ===
                  "client"
                      ? "selected"
                      : "" ?>>User</option>
                </select>
              </div>

              <div class="form-group">
                <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
              </div>
            </form>
          </div>
        </div>

        <form
          id="changebulkForm"
          action="<?= htmlspecialchars(
              site_url("admin/tickets/multi-action"),
              ENT_QUOTES,
              "UTF-8",
          ) ?>"
          method="post"
        >
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
              $_SESSION["csrf_token"] ?? "",
              ENT_QUOTES,
              "UTF-8",
          ) ?>">
          <input type="hidden" name="bulkStatus" id="bulkStatus" value="">
        </form>

<div class="table-responsive orders-table-wrap">
   <table class="table order-table">
      <thead>
         <tr>
            <th class="checkAll-th">
              <div class="bulkbar">
                <label class="bulkbar__check">
                  <input type="checkbox" id="checkAll">
                  <input type="hidden" id="checkAllText" value="order">
                </label>
                <div class="bulkbar__panel">
                  <span class="countOrders"></span>&nbsp;request selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown"> batch operations<span class="caret"></span></button>
                    <ul class="dropdown-menu">
                      <li>
                         <a class="bulkorder" data-type="unread">Make All Unread</a>
                         <a class="bulkorder" data-type="read">Make All Read</a>
                         <a class="bulkorder" data-type="lock">Lock All</a>
                         <a class="bulkorder" data-type="unlock">Unlock All</a>
                         <a class="bulkorder" data-type="close">Close All</a>
                         <a class="bulkorder" data-type="pending">Put All On Hold</a>
                         <a class="bulkorder" data-type="answered">Make All Answered</a>
                         <a class="bulkorder" data-type="reopen">Reopen All</a>
                         <a class="bulkorder" data-type="delete">Delete</a>
                      </li>
                      <li class="dropdown-submenu">
                        <a href="#">Change Status</a>
                        <ul class="dropdown-menu">
                          <li><a class="bulkorder" data-type="pending">Pending</a></li>
                          <li><a class="bulkorder" data-type="answered">Answered</a></li>
                          <li><a class="bulkorder" data-type="close">Close</a></li>
                        </ul>
                      </li>
                    </ul>
                  </div>
                </div>
              </div>
            </th>
            <th>ID</th>
            <th>User</th>
            <th>Subject</th>
            <th class="dropdown-th">
               <div class="dropdown">
                  <button class="btn btn-th btn-default dropdown-toggle" type="button" id="dropdownMenu1" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">
                  Status <span class="caret"></span>
                  </button>
                  <ul class="dropdown-menu" aria-labelledby="dropdownMenu1">
                     <li class="active"><a href="<?= ticketsAdminUrl() ?>">All (<?= (int) $countRows[
    "total"
] ?>)</a></li>
                     <li><a href="<?= ticketsAdminUrl([
                         "status" => "pending",
                     ]) ?>">pending (<?= (int) $countRows[
    "pending_count"
] ?>)</a></li>
                     <li><a href="<?= ticketsAdminUrl([
                         "status" => "answered",
                     ]) ?>">Answered (<?= (int) $countRows[
    "answered_count"
] ?>)</a></li>
                     <li><a href="<?= ticketsAdminUrl([
                         "status" => "closed",
                     ]) ?>">It is closed (<?= (int) $countRows[
    "closed_count"
] ?>)</a></li>
                  </ul>
               </div>
            </th>
            <?php if ($assignmentEnabled): ?>
            <th class="dropdown-th">
               <?php
               $currentAssigneeText = "Assignee: All";
               if (($filterQuery["assignee_id"] ?? "") === "unassigned") {
                   $currentAssigneeText = "Assignee: Unassigned";
               } elseif (!empty($filterQuery["assignee_id"])) {
                   foreach ($admins as $adm) {
                       if ((int)$adm["client_id"] === (int)$filterQuery["assignee_id"]) {
                           $currentAssigneeText = "Assignee: " . htmlspecialchars($adm["username"], ENT_QUOTES, 'UTF-8');
                           break;
                       }
                   }
               }
               ?>
               <div class="dropdown">
                  <button class="btn btn-th btn-default dropdown-toggle" type="button" id="dropdownMenuAssignee" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">
                  <?= $currentAssigneeText ?> <span class="caret"></span>
                  </button>
                  <ul class="dropdown-menu" aria-labelledby="dropdownMenuAssignee">
                     <li class="<?= empty($filterQuery["assignee_id"]) ? "active" : "" ?>"><a href="<?= ticketsAdminUrl(["assignee_id" => ""]) ?>">All (<?= (int)$countRows["total"] ?>)</a></li>
                     <li class="<?= ($filterQuery["assignee_id"] ?? "") === "unassigned" ? "active" : "" ?>"><a href="<?= ticketsAdminUrl(["assignee_id" => "unassigned"]) ?>">Unassigned (<?= (int)$countRows["unassigned_count"] ?>)</a></li>
                     <li role="separator" class="divider"></li>
                     <?php foreach ($admins as $adm): ?>
                        <li class="<?= (int)($filterQuery["assignee_id"] ?? 0) === (int)$adm["client_id"] ? "active" : "" ?>">
                           <a href="<?= ticketsAdminUrl(["assignee_id" => $adm["client_id"]]) ?>"><?= htmlspecialchars((string)$adm["username"], ENT_QUOTES, 'UTF-8') ?> (<?= (int)$adm["ticket_count"] ?>)</a>
                        </li>
                     <?php endforeach; ?>
                  </ul>
               </div>
            </th>
            <?php endif; ?>
            <th class="dropdown-th">
               <div class="dropdown">
                  <button class="btn btn-th btn-default dropdown-toggle" type="button" id="dropdownMenuReadUnread" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true">
                  Read/Unread <span class="caret"></span>
                  </button>
                  <ul class="dropdown-menu" aria-labelledby="dropdownMenuReadUnread">
                     <li><a href="<?= ticketsAdminUrl() ?>">All (<?= (int) $countRows[
    "total"
] ?>)</a></li>
                     <li><a href="<?= ticketsAdminUrl([
                         "read_status" => "read",
                     ]) ?>">Read (<?= (int) $countRows[
    "read_count"
] ?>)</a></li>
                     <li><a href="<?= ticketsAdminUrl([
                         "read_status" => "unread",
                     ]) ?>">Unread (<?= (int) $countRows[
    "unread_count"
] ?>)</a></li>
                  </ul>
               </div>
            </th>
            <th>
                <a href="<?= ticketsAdminUrl([
                    "sort_by" => "time",
                    "sort_dir" =>
                        ($filterQuery["sort_by"] ?? "") === "time" &&
                        ($filterQuery["sort_dir"] ?? "desc") === "desc"
                            ? "asc"
                            : "desc",
                ]) ?>">
                    Created
                    <?php if (($filterQuery["sort_by"] ?? "") === "time"): ?>
                        <i class="fa fa-sort-<?php echo $filterQuery[
                            "sort_dir"
                        ] ?? "desc"; ?>"></i>
                    <?php else: ?>
                        <i class="fa fa-sort"></i>
                    <?php endif; ?>
                </a>
            </th>
            <th>
                <a href="<?= ticketsAdminUrl([
                    "sort_by" => "lastupdate_time",
                    "sort_dir" =>
                        ($filterQuery["sort_by"] ?? "") === "lastupdate_time" &&
                        ($filterQuery["sort_dir"] ?? "desc") === "desc"
                            ? "asc"
                            : "desc",
                ]) ?>">
                    Last update
                    <?php if (
                        ($filterQuery["sort_by"] ?? "") ===
                        "lastupdate_time"
                    ): ?>
                        <i class="fa fa-sort-<?php echo $filterQuery[
                            "sort_dir"
                        ] ?? "desc"; ?>"></i>
                    <?php else: ?>
                        <i class="fa fa-sort"></i>
                    <?php endif; ?>
                </a>
            </th>
            <th></th>
         </tr>
      </thead>
        <tbody>
          <?php foreach ($tickets as $ticket): ?>
              <tr>
                 <td><input type="checkbox" class="selectOrder" form="changebulkForm" name="ticket[<?= (int) $ticket[
                     "ticket_id"
                 ] ?>]" value="1"></td>
                 <td class="p-l"><?= (int) $ticket["ticket_id"] ?></td>
                 <td><?= htmlspecialchars(
                     (string) $ticket["username"],
                     ENT_QUOTES,
                     "UTF-8",
                 ) ?></td>
                 <td class="subject"><?php if ($ticket["canmessage"] == 1):
                     echo '<i class="fa fa-lock"></i> ';
                 endif; ?><a href="<?= site_url(
    "admin/tickets/read/" . (int) $ticket["ticket_id"],
) ?>"><?php
$clean_subject = ticketsCleanSubject((string) $ticket["subject"]);
if ($ticket["client_new"] == 2):
    echo "<b>" . htmlspecialchars($clean_subject, ENT_QUOTES, "UTF-8") . "</b>";
else:
    echo htmlspecialchars($clean_subject, ENT_QUOTES, "UTF-8");
endif;
?></a></td>
                 <td><?php
    $statusRaw = (string) ($ticket["status"] ?? "");
    $statusClass = match ($statusRaw) {
        "pending" => "label-warning",
        "answered" => "label-success",
        "closed" => "label-default",
        default => "label-info",
    };
    $statusLabel = ucfirst(htmlspecialchars($statusRaw, ENT_QUOTES, "UTF-8"));
    echo '<span class="label ' . $statusClass . '">' . $statusLabel . '</span>';
?></td>
                 <td><?php if ($assignmentEnabled): ?><?= !empty($ticket["assignee_username"]) ? htmlspecialchars((string) $ticket["assignee_username"], ENT_QUOTES, "UTF-8") : '<span class="text-muted">-</span>' ?><?php endif; ?></td>
                 <td><?php echo $ticket["client_new"] == 2
                     ? "Unread"
                     : "Read"; ?></td>
                 <td><?php
                 $tc_parts = explode(" ", (string) $ticket["time"]);
                 echo htmlspecialchars($tc_parts[0] ?? "", ENT_QUOTES, "UTF-8");
                 ?><br><small style="font-size:12px;"><?php echo htmlspecialchars(
    $tc_parts[1] ?? "",
    ENT_QUOTES,
    "UTF-8",
); ?></small></td>
                 <td><?php
                 $tlu_parts = explode(" ", (string) $ticket["lastupdate_time"]);
                 echo htmlspecialchars(
                     $tlu_parts[0] ?? "",
                     ENT_QUOTES,
                     "UTF-8",
                 );
                 ?><br><small style="font-size:12px;"><?php echo htmlspecialchars(
    $tlu_parts[1] ?? "",
    ENT_QUOTES,
    "UTF-8",
); ?></small></td>
                 <td class="service-block__action">
                   <div class="dropdown pull-right">
                     <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Options <span class="caret"></span></button>
                     <ul class="dropdown-menu">
                       <?php
                        if ($ticket["client_new"] == 1): ?>
                          <li>
                            <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                site_url(
                                    "admin/tickets/unread/" .
                                        (int) $ticket["ticket_id"],
                                ),
                                ENT_QUOTES,
                                "UTF-8",
                            ) ?>">
                              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                  $_SESSION["csrf_token"] ?? "",
                                  ENT_QUOTES,
                                  "UTF-8",
                              ) ?>">
                              <button type="submit" class="ticket-action-button">Make Unread</button>
                            </form>
                          </li>
                        <?php elseif ($ticket["client_new"] == 2): ?>
                          <li>
                            <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                                site_url(
                                    "admin/tickets/read/" .
                                        (int) $ticket["ticket_id"],
                                ),
                                ENT_QUOTES,
                                "UTF-8",
                            ) ?>">
                              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                  $_SESSION["csrf_token"] ?? "",
                                  ENT_QUOTES,
                                  "UTF-8",
                              ) ?>">
                              <button type="submit" class="ticket-action-button">Make Read</button>
                            </form>
                          </li>
                        <?php endif;
                       if ($ticket["canmessage"] == 2): ?>
                         <li>
                           <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                               site_url(
                                   "admin/tickets/lock/" .
                                       (int) $ticket["ticket_id"],
                               ),
                               ENT_QUOTES,
                               "UTF-8",
                           ) ?>">
                             <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                 $_SESSION["csrf_token"] ?? "",
                                 ENT_QUOTES,
                                 "UTF-8",
                             ) ?>">
                             <button type="submit" class="ticket-action-button">Lock</button>
                           </form>
                         </li>
                       <?php else: ?>
                         <li>
                           <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                               site_url(
                                   "admin/tickets/unlock/" .
                                       (int) $ticket["ticket_id"],
                               ),
                               ENT_QUOTES,
                               "UTF-8",
                           ) ?>">
                             <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                 $_SESSION["csrf_token"] ?? "",
                                 ENT_QUOTES,
                                 "UTF-8",
                             ) ?>">
                             <button type="submit" class="ticket-action-button">Unlock</button>
                           </form>
                         </li>
                       <?php endif;
                       if ($ticket["status"] != "closed"): ?>
                         <li>
                           <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                               site_url(
                                   "admin/tickets/close/" .
                                       (int) $ticket["ticket_id"],
                               ),
                               ENT_QUOTES,
                               "UTF-8",
                           ) ?>">
                             <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                 $_SESSION["csrf_token"] ?? "",
                                 ENT_QUOTES,
                                 "UTF-8",
                             ) ?>">
                             <button type="submit" class="ticket-action-button">Close Request</button>
                           </form>
                         </li>
                       <?php else: ?>
                         <li>
                           <form class="ticket-inline-action" method="post" action="<?= htmlspecialchars(
                               site_url(
                                   "admin/tickets/reopen/" .
                                       (int) $ticket["ticket_id"],
                               ),
                               ENT_QUOTES,
                               "UTF-8",
                           ) ?>">
                             <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(
                                 $_SESSION["csrf_token"] ?? "",
                                 ENT_QUOTES,
                                 "UTF-8",
                             ) ?>">
                             <button type="submit" class="ticket-action-button">Reopen Request</button>
                           </form>
                         </li>
                       <?php endif;
                       ?>
                     </ul>
                   </div>
                 </td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($tickets)): ?>
              <tr><td colspan="10"><div class="ticket-table-empty">No tickets found.</div></td></tr>
            <?php endif; ?>
        </tbody>
   </table>
</div>
   <?php if ($paginationArr["count"] > 1): ?>
     <div class="row">
        <div class="col-sm-8">
           <nav>
              <ul class="pagination">
                <?php
                if ($paginationArr["current"] != 1): ?>
                 <li class="prev"><a href="<?php echo site_url(
                     "admin/tickets/1",
                 ) .
                     ($baseQueryString
                         ? "?" . htmlspecialchars($baseQueryString, ENT_QUOTES, 'UTF-8')
                         : ""); ?>">&laquo;</a></li>
                 <li class="prev"><a href="<?php echo site_url(
                     "admin/tickets/" . $paginationArr["previous"],
                 ) .
                     ($baseQueryString
                         ? "?" . htmlspecialchars($baseQueryString, ENT_QUOTES, 'UTF-8')
                         : ""); ?>">&lsaquo;</a></li>
                 <?php endif;
                for ($page = 1; $page <= $pageCount; $page++):
                    if (
                        $page >= $paginationArr["current"] - 9 and
                        $page <= $paginationArr["current"] + 9
                    ): ?>
                 <li class="<?php if ($page == $paginationArr["current"]):
                     echo "active";
                 endif; ?> "><a href="<?php echo site_url(
     "admin/tickets/" . $page,
 ) . ($baseQueryString ? "?" . htmlspecialchars($baseQueryString, ENT_QUOTES, 'UTF-8') : ""); ?>"><?= $page ?></a></li>
                 <?php endif;
                endfor;
                if ($paginationArr["current"] != $paginationArr["count"]): ?>
                 <li class="next"><a href="<?php echo site_url(
                     "admin/tickets/" . $paginationArr["next"],
                 ) .
                     ($baseQueryString
                         ? "?" . htmlspecialchars($baseQueryString, ENT_QUOTES, 'UTF-8')
                         : ""); ?>" data-page="1">&rsaquo;</a></li>
                 <li class="next"><a href="<?php echo site_url(
                     "admin/tickets/" . $paginationArr["count"],
                 ) .
                     ($baseQueryString
                         ? "?" . htmlspecialchars($baseQueryString, ENT_QUOTES, 'UTF-8')
                         : ""); ?>" data-page="1">&raquo;</a></li>
                 <?php endif;
                ?>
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
            <h4>Do you approve the transaction??</h4>
            <div align="center">
               <a class="btn btn-primary" href="" id="confirmYes">Yes</a>
               <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
            </div>
         </div>
      </div>
   </div>
</div>
<script src="/assets/js/admin/tickets-page.js" defer></script>
<?php include "footer.php"; ?>
