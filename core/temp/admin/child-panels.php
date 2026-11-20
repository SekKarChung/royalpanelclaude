<?php include "header.php"; ?>
<link rel="stylesheet" href="/assets/css/admin/child-panels.css">

<div class="container-fluid">
  <div class="col-md-10 col-md-offset-1">

    <?php if ($success): ?>
      <div class="alert alert-success"><?php echo htmlspecialchars(
          $successText,
          ENT_QUOTES,
          "UTF-8",
      ); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?php echo htmlspecialchars(
          $errorText,
          ENT_QUOTES,
          "UTF-8",
      ); ?></div>
    <?php endif; ?>

    <div class="orders-toolbar child-panels-toolbar">
      <div class="orders-toolbar__left">
        <div class="btn-group mb-3" role="group" aria-label="Panel status filter">
          <?php
          $statusOptions = [
              "all" => "All",
              "pending" => "Pending",
              "active" => "Active",
              "frozen" => "Frozen",
              "expired" => "Expired",
              "canceled" => "Canceled",
          ];
          foreach ($statusOptions as $statusValue => $statusLabel):

              $query = $paginationQuery !== "" ? "?" . $paginationQuery : "";
              $url = site_url("admin/child-panels/1/" . $statusValue) . $query;
              $countValue =
                  $statusValue === "all"
                      ? $allStatusCount
                      : (isset($statusCounts[$statusValue])
                          ? $statusCounts[$statusValue]
                          : 0);
              ?>
            <a
              href="<?= htmlspecialchars($url, ENT_QUOTES, "UTF-8") ?>"
              class="<?= $status === $statusValue
                  ? "btn btn-primary"
                  : "btn btn-outline-primary" ?>"
            >
              <?= htmlspecialchars($statusLabel, ENT_QUOTES, "UTF-8") ?>
              <span class="status-badge"><?= (int) $countValue ?></span>
            </a>
          <?php
          endforeach;
          ?>
        </div>
      </div>

      <div class="orders-toolbar__right">
        <form
          id="childPanelsSearchForm"
          method="get"
          action="<?= site_url("admin/child-panels/1/" . $status) ?>"
          class="form-inline orders-search-form"
        >
          <div class="form-group search-input-wrapper">
            <span class="search-icon" aria-hidden="true">
              <i class="fa fa-search"></i>
            </span>
            <input
              type="text"
              name="search"
              class="form-control orders-search__input"
              value="<?= htmlspecialchars($search_word, ENT_QUOTES, "UTF-8") ?>"
              placeholder="Search"
            >
          </div>
          <div class="form-group orders-search__select-wrapper">
            <select
              name="search_type"
              class="form-control orders-search__select"
              aria-label="Search child panels by"
            >
              <option value="panel_id" <?= $search_where === "panel_id"
                  ? "selected"
                  : "" ?>>Panel ID</option>
              <option value="username" <?= $search_where === "username"
                  ? "selected"
                  : "" ?>>User</option>
              <option value="domain" <?= $search_where === "domain"
                  ? "selected"
                  : "" ?>>Domain</option>
            </select>
          </div>
          <div class="form-group">
            <button
              class="btn btn-primary orders-search__btn"
              type="submit"
              aria-label="Search"
            >
              <i class="fa fa-search"></i>
            </button>
          </div>
        </form>
      </div>
    </div>

    <div class="table-responsive child-panels-table-wrap">
      <table class="table table-grey child-panels-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>User</th>
            <th>Domain</th>
            <th>Currency</th>
            <th>Fee Paid</th>
            <th>Status</th>
            <th>Admin Username</th>
            <th>Admin Password</th>
            <th>Order Date</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>

<?php foreach ($panels as $panel): ?>
  <tr data-panel-id="<?= (int) $panel["id"] ?>">
    <td><?= (int) $panel["id"] ?></td>
    <td><?= htmlspecialchars(
        (string) $panel["username"],
        ENT_QUOTES,
        "UTF-8",
    ) ?></td>
    <td><?= htmlspecialchars(
        (string) $panel["panel_domain"],
        ENT_QUOTES,
        "UTF-8",
    ) ?></td>
    <td><?= htmlspecialchars(
        (string) $panel["panel_currency"],
        ENT_QUOTES,
        "UTF-8",
    ) ?></td>
    <td><?= number_format((float) $panel["panel_price"], 4) ?></td>
    <td>
      <span class="label panel-status panel-status--<?= htmlspecialchars(
          (string) $panel["panel_status"],
          ENT_QUOTES,
          "UTF-8",
      ) ?>">
        <?= htmlspecialchars(
            ucfirst((string) $panel["panel_status"]),
            ENT_QUOTES,
            "UTF-8",
        ) ?>
      </span>
      <?php if (!empty($panel["panel_db_name"]) && !empty($panel["panel_expires_at"])): ?>
        <br><small class="text-muted">Installed. Paid until <?= htmlspecialchars(substr((string) $panel["panel_expires_at"], 0, 10), ENT_QUOTES, "UTF-8") ?></small>
      <?php elseif ((string) $panel["panel_status"] === "pending" && !empty($panel["panel_provision_error"])): ?>
        <br><small class="text-danger">Install attempt <?= (int) $panel["panel_provision_attempts"] ?> failed: <?= htmlspecialchars((string) $panel["panel_provision_error"], ENT_QUOTES, "UTF-8") ?></small>
      <?php elseif ((string) $panel["panel_status"] === "pending"): ?>
        <br><small class="text-muted">Waiting for automatic install</small>
      <?php endif; ?>
    </td>
    <td><?= htmlspecialchars(
        (string) $panel["panel_admin_username"],
        ENT_QUOTES,
        "UTF-8",
    ) ?></td>
    <td>
      <button
        type="button"
        class="btn btn-default btn-xs reveal-credential-btn"
        data-panel-id="<?= (int) $panel["id"] ?>"
        aria-label="Reveal password for panel <?= (int) $panel["id"] ?>"
      >
        <i class="fa fa-eye"></i> Reveal
      </button>
      <span class="reveal-credential-result text-muted" style="display:none;margin-left:6px;font-family:monospace;"></span>
    </td>
    <td class="nowrap"><?= htmlspecialchars(
        (string) $panel["panel_created"],
        ENT_QUOTES,
        "UTF-8",
    ) ?></td>
    <td class="service-block__action">
      <div class="dropdown pull-right">
        <button
          type="button"
          class="btn btn-default btn-xs dropdown-toggle btn-xs-caret"
          data-toggle="dropdown"
        >
          Actions <span class="caret"></span>
        </button>
        <ul class="dropdown-menu">
          <?php
          $currentStatus = (string) $panel["panel_status"];
          foreach (["active", "frozen", "expired"] as $targetStatus):
              if (childPanelsCanTransition($currentStatus, $targetStatus)): ?>
            <li>
              <a
                href="#"
                class="panel-action"
                data-toggle="modal"
                data-target="#panelActionModal"
                data-action="<?= site_url(
                    "admin/child-panels/set-status/" . (int) $panel["id"],
                ) ?>"
                data-status="<?= $targetStatus ?>"
                data-message="Change panel #<?= (int) $panel[
                    "id"
                ] ?> to <?= htmlspecialchars(
     $targetStatus,
     ENT_QUOTES,
     "UTF-8",
 ) ?>?"
              >
                Mark <?= htmlspecialchars(
                    ucfirst($targetStatus),
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>
              </a>
            </li>
          <?php endif;
          endforeach;
          ?>
          <?php if (childPanelsCanTransition($currentStatus, "canceled")): ?>
            <li>
              <a
                href="#"
                class="panel-action"
                data-toggle="modal"
                data-target="#panelActionModal"
                data-action="<?= site_url(
                    "admin/child-panels/cancel/" . (int) $panel["id"],
                ) ?>"
                data-status="canceled"
                data-message="Cancel panel #<?= (int) $panel[
                    "id"
                ] ?> and refund <?= number_format(
     (float) $panel["panel_price"],
     4,
 ) ?>?"
              >
                Cancel and Refund
              </a>
            </li>
          <?php endif; ?>
        </ul>
      </div>
    </td>
  </tr>
<?php endforeach; ?>

<?php if (!$panels): ?>
  <tr>
    <td colspan="10" class="text-center child-panels-empty">
      No child panels match the selected filters.
    </td>
  </tr>
<?php endif; ?>

        </tbody>
      </table>
    </div>

    <?php $pageUrl = function (int $targetPage) use (
        $status,
        $paginationQuery,
    ): string {
        $url = site_url("admin/child-panels/" . $targetPage . "/" . $status);
        return $url . ($paginationQuery !== "" ? "?" . $paginationQuery : "");
    }; ?>

    <?php if ($paginationArr["count"] > 1): ?>
      <div class="row">
        <div class="col-sm-8">
          <nav>
            <ul class="pagination">
              <?php if ($paginationArr["current"] != 1): ?>
                <li class="prev"><a href="<?= htmlspecialchars(
                    $pageUrl(1),
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>">&laquo;</a></li>
                <li class="prev"><a href="<?= htmlspecialchars(
                    $pageUrl($paginationArr["previous"]),
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>">&lsaquo;</a></li>
              <?php endif; ?>
              <?php for ($pg = 1; $pg <= $paginationArr["count"]; $pg++):
                  if (
                      $pg >= $paginationArr["current"] - 9 &&
                      $pg <= $paginationArr["current"] + 9
                  ): ?>
                <li class="<?= $pg == $paginationArr["current"]
                    ? "active"
                    : "" ?>">
                  <a href="<?= htmlspecialchars(
                      $pageUrl($pg),
                      ENT_QUOTES,
                      "UTF-8",
                  ) ?>"><?= $pg ?></a>
                </li>
              <?php endif;
              endfor; ?>
              <?php if (
                  $paginationArr["current"] != $paginationArr["count"]
              ): ?>
                <li class="next"><a href="<?= htmlspecialchars(
                    $pageUrl($paginationArr["next"]),
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>">&rsaquo;</a></li>
                <li class="next"><a href="<?= htmlspecialchars(
                    $pageUrl($paginationArr["count"]),
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>">&raquo;</a></li>
              <?php endif; ?>
            </ul>
          </nav>
        </div>
      </div>
    <?php endif; ?>

  </div>
</div>

<div
  class="modal modal-center fade"
  id="panelActionModal"
  tabindex="-1"
  role="dialog"
  aria-labelledby="panelActionModalLabel"
  data-backdrop="static"
>
  <div class="modal-dialog modal-dialog-center" role="document">
    <div class="modal-content">
      <form id="panelActionForm" method="post" action="">
        <input
          type="hidden"
          name="csrf_token"
          value="<?= htmlspecialchars(
              isset($_SESSION["csrf_token"]) ? $_SESSION["csrf_token"] : "",
              ENT_QUOTES,
              "UTF-8",
          ) ?>"
        >
        <input
          type="hidden"
          name="panel_status"
          id="panelActionStatus"
          value=""
        >
        <div class="modal-header">
          <button
            type="button"
            class="close"
            data-dismiss="modal"
            aria-label="Close"
          >
            <span aria-hidden="true">&times;</span>
          </button>
          <h4 class="modal-title" id="panelActionModalLabel">
            Confirm Child Panel Action
          </h4>
        </div>
        <div class="modal-body text-center">
          <p id="panelActionMessage"></p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal">
            No
          </button>
          <button type="submit" class="btn btn-primary" id="panelActionSubmit">
            Yes
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="/assets/js/admin/child-panels.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
    var buttons = document.querySelectorAll('.reveal-credential-btn');
    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var panelId = this.getAttribute('data-panel-id');
            var resultSpan = this.nextElementSibling;
            this.disabled = true;
            this.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';

            var xhr = new XMLHttpRequest();
            xhr.open('POST', '/admin/child-panels/reveal-credential/' + panelId, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa fa-eye"></i> Reveal';
                try {
                    var resp = JSON.parse(xhr.responseText);
                    if (resp.t === 'success') {
                        resultSpan.textContent = resp.m;
                        resultSpan.style.display = 'inline';
                        // Auto-hide after 30 seconds
                        setTimeout(function () {
                            resultSpan.textContent = '';
                            resultSpan.style.display = 'none';
                        }, 30000);
                    } else {
                        resultSpan.textContent = 'Error: ' + (resp.m || 'Unknown');
                        resultSpan.style.display = 'inline';
                        resultSpan.style.color = 'red';
                    }
                } catch (e) {
                    resultSpan.textContent = 'Error: Invalid response';
                    resultSpan.style.display = 'inline';
                    resultSpan.style.color = 'red';
                }
            };
            xhr.send('csrf_token=' + encodeURIComponent(csrfToken));
        });
    });
});
</script>
<?php include "footer.php"; ?>
