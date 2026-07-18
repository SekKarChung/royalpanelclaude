<div class="col-md-10">
  <div class="settings-header__table" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:15px">
    <button type="button" class="btn btn-default" data-toggle="modal" data-target="#modalDiv" data-action="add_currency">Add Currency</button>
    <button type="button" class="btn btn-primary" id="update-all-rates">Update Auto-Rates</button>
    <button type="button" class="btn btn-default" id="sync-catalogue">Sync Available Currencies</button>
    <input type="search" class="form-control" id="currency-search" placeholder="Search code or currency name" style="max-width:260px;margin-left:auto">
  </div>

  <p class="text-muted">
    Rates mean <strong>1 <?php echo htmlspecialchars((string) abcus('id', $settings['site_currency'], 'name')); ?></strong>
    equals the displayed amount. Automatic rates are fetched server-side and stored at full precision.
  </p>

  <div class="table-responsive">
    <table class="table report-table" style="border:1px solid #ddd" id="currency-table">
      <thead>
        <tr>
          <th style="width:45px;text-align:center"><i class="fa fa-bars text-muted" title="Drag to reorder"></i></th>
          <th>Currency</th>
          <th>Auto-rate</th>
          <th>Symbol</th>
          <th>Exchange rate</th>
          <th>Updated</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($currencies as $currencie):
          $isDefault = (int) $currencie['id'] === (int) $settings['site_currency'];
          $searchText = strtolower(($currencie['name'] ?? '') . ' ' . ($currencie['display_name'] ?? ''));
        ?>
          <tr class="<?php echo (int)$currencie['status'] === 2 ? 'grey' : ''; ?>"
              data-id="<?php echo (int)$currencie['id']; ?>"
              data-currency-id="<?php echo (int)$currencie['id']; ?>"
              data-search="<?php echo htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8'); ?>">
            <td style="text-align:center">
              <?php if ($isDefault): ?>
                <span class="badge" style="background:#007bff">Default</span>
              <?php else: ?>
                <i class="fa fa-bars drag-handle" style="color:#999;cursor:move" title="Drag to reorder"></i>
              <?php endif; ?>
            </td>
            <td>
              <strong><?php echo htmlspecialchars((string)$currencie['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
              <?php if (!empty($currencie['display_name']) && $currencie['display_name'] !== $currencie['name']): ?>
                <div class="text-muted" style="font-size:12px"><?php echo htmlspecialchars((string)$currencie['display_name'], ENT_QUOTES, 'UTF-8'); ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($isDefault): ?>
                <span class="text-muted">Base</span>
              <?php else: ?>
                <button type="button" class="btn btn-link tt-switch-color" style="padding:0;font-size:1.5em;color:#0672ff" aria-label="Toggle automatic rate">
                  <i class="<?php echo (int)$currencie['rate'] === 2 ? 'tt-switch-on' : 'tt-switch-off'; ?>"></i>
                </button>
              <?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars((string)$currencie['symbol'], ENT_QUOTES, 'UTF-8'); ?></td>
            <td class="cell--mono"><?php echo htmlspecialchars(currencyFormatExchangeRate($currencie['value']), ENT_QUOTES, 'UTF-8'); ?></td>
            <td class="text-muted" style="white-space:nowrap">
              <?php echo !empty($currencie['rate_updated_at']) ? htmlspecialchars((string)$currencie['rate_updated_at'], ENT_QUOTES, 'UTF-8') : 'Manual'; ?>
            </td>
            <td class="text-right">
              <div class="dropdown pull-right">
                <button type="button" class="btn btn-default btn-xs dropdown-toggle" data-toggle="dropdown">Options <span class="caret"></span></button>
                <ul class="dropdown-menu dropdown-menu-right">
                  <li><a data-toggle="modal" data-target="#modalDiv" data-action="edit_currency" data-id="<?php echo (int)$currencie['id']; ?>">Edit</a></li>
                  <?php if (!$isDefault): ?>
                    <li><a href="#" class="delete-currency" data-id="<?php echo (int)$currencie['id']; ?>" data-name="<?php echo htmlspecialchars((string)$currencie['name'], ENT_QUOTES, 'UTF-8'); ?>">Remove</a></li>
                    <li class="divider"></li>
                    <li><a href="#" class="set-default-currency" data-id="<?php echo (int)$currencie['id']; ?>" data-name="<?php echo htmlspecialchars((string)$currencie['name'], ENT_QUOTES, 'UTF-8'); ?>">Set as Default</a></li>
                  <?php endif; ?>
                </ul>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="updateRatesModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="updateRatesModalLabel">Currency update</h5></div>
    <div class="modal-body"><p id="updateRatesMessage"></p></div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
  </div></div>
</div>

<script>
$(function () {
  var csrf = $('meta[name="csrf-token"]').attr('content') || '';
  var baseUrl = <?php echo json_encode(site_url('admin/settings/currency/')); ?>;

  function notify(title, message, success, reload) {
    $('#updateRatesModalLabel').text(title);
    $('#updateRatesMessage').text(message);
    $('#updateRatesModal .modal-header').toggleClass('bg-success', !!success).toggleClass('bg-danger', !success);
    $('#updateRatesModal').modal('show').off('hidden.bs.modal.currency');
    if (reload) $('#updateRatesModal').on('hidden.bs.modal.currency', function () { location.reload(); });
  }

  function post(action, data) {
    return $.ajax({url: baseUrl + action, method: 'POST', headers: {'X-CSRF-Token': csrf}, data: data || {}, dataType: 'json'});
  }

  if ($.fn.sortable) {
    $('#currency-table tbody').sortable({
      handle: '.drag-handle',
      items: 'tr:has(.drag-handle)',
      helper: function (e, tr) {
        var originals = tr.children(), helper = tr.clone();
        helper.children().each(function (i) { $(this).width(originals.eq(i).outerWidth()); });
        return helper;
      },
      update: function () {
        var order = $('#currency-table tbody tr').map(function () { return $(this).data('currency-id'); }).get();
        post('save_order', {order: order}).fail(function () { notify('Error', 'Could not save the currency order.', false, true); });
      }
    });
  }

  $('#currency-search').on('input', function () {
    var query = $.trim($(this).val().toLowerCase());
    $('#currency-table tbody tr').each(function () { $(this).toggle(!query || String($(this).data('search')).indexOf(query) !== -1); });
  });

  $(document).on('click', '.tt-switch-color', function () {
    var button = $(this), icon = button.find('i'), turnOn = icon.hasClass('tt-switch-off');
    button.prop('disabled', true);
    post('toggle_rate', {id: button.closest('tr').data('id'), rate_status: turnOn ? 'on' : 'off'})
      .done(function (response) {
        if (response.success) icon.toggleClass('tt-switch-on', turnOn).toggleClass('tt-switch-off', !turnOn);
        else notify('Error', response.message, false, false);
      })
      .fail(function () { notify('Error', 'Could not update the auto-rate setting.', false, false); })
      .always(function () { button.prop('disabled', false); });
  });

  $(document).on('click', '.delete-currency', function (e) {
    e.preventDefault();
    var link = $(this), name = link.data('name');
    if (!confirm('Remove "' + name + '" from the available currencies?')) return;
    post('delete/' + link.data('id')).done(function (response) {
      if (response.success) link.closest('tr').remove(); else notify('Error', response.message, false, false);
    }).fail(function () { notify('Error', 'Could not remove the currency.', false, false); });
  });

  $(document).on('click', '.set-default-currency', function (e) {
    e.preventDefault();
    var link = $(this), name = link.data('name');
    if (!confirm('Set "' + name + '" as the base currency? All exchange rates will be rebased.')) return;
    post('set_default', {id: link.data('id')}).done(function (response) {
      notify(response.success ? 'Success' : 'Error', response.message, response.success, response.success);
    }).fail(function () { notify('Error', 'Could not change the base currency.', false, false); });
  });

  function runUpdate(button, action) {
    var original = button.text();
    button.prop('disabled', true).text('Working...');
    post(action).done(function (response) {
      notify(response.success ? 'Success' : 'Error', response.message, response.success, response.success);
    }).fail(function () { notify('Error', 'The currency provider could not be reached.', false, false); })
      .always(function () { button.prop('disabled', false).text(original); });
  }
  $('#update-all-rates').on('click', function () { runUpdate($(this), 'update_all_rates'); });
  $('#sync-catalogue').on('click', function () { runUpdate($(this), 'sync_catalogue'); });
});
</script>
