<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<meta name="csrf-token" content="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
<script>
window.csrfToken = "<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>";
</script>

<div class="col-md-8 providers-table">
            <?php if( $success ): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if( $error ): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>

<!-- Validation Summary -->
<div id="validation-summary" class="alert alert-dismissible" style="display: none;">
    <button type="button" class="close" data-dismiss="alert">&times;</button>
    <ul id="validation-errors"></ul>
</div>

<!-- Provider Statistics -->
<div class="panel panel-info">
    <div class="panel-heading">
        <h3 class="panel-title">Provider Statistics</h3>
    </div>
    <div class="panel-body">
        <div class="row">
            <div class="col-md-3">
                <strong>Total Providers:</strong> <?php echo count($providersList); ?>
            </div>
            <div class="col-md-3">
                <strong>Active:</strong> <span id="active-count"><?php echo count(array_filter($providersList, function($p) { return empty($p['balance_error']) && !empty($p['last_balance_check']); })); ?></span>
            </div>
            <div class="col-md-3">
                <strong>With Errors:</strong> <span id="error-count"><?php echo count(array_filter($providersList, function($p) { return !empty($p['balance_error']); })); ?></span>
            </div>
            <div class="col-md-3">
                <strong>Never Checked:</strong> <span id="never-checked-count"><?php echo count(array_filter($providersList, function($p) { return empty($p['balance_error']) && empty($p['last_balance_check']); })); ?></span>
            </div>
            <div class="col-md-3">
                <strong>Last Updated:</strong> <span id="last-updated"><?php echo date('Y-m-d H:i:s'); ?></span>
            </div>
        </div>
    </div>
</div>

  <div class="settings-header__table">
    <?php $providersLocked = function_exists('royalpanelIsChildPanel') && royalpanelIsChildPanel(); ?>
    <?php if ($providersLocked): ?>
      <div class="alert alert-info">This child panel is connected to the main panel as its only provider. Providers cannot be added, changed or removed here.</div>
      <div class="panel panel-default">
        <div class="panel-heading"><h3 class="panel-title">Import service details from the main panel</h3></div>
        <div class="panel-body">
          <p>Copies the main panel's descriptions and average times onto the services you imported from it. Your names and prices are not changed.</p>
          <form id="child-sync-details" class="form-inline">
            <label class="checkbox-inline"><input type="checkbox" name="descriptions" value="1" checked> Descriptions</label>
            <label class="checkbox-inline"><input type="checkbox" name="average_times" value="1" checked> Average time</label>
            <button type="submit" class="btn btn-primary" style="margin-left:12px">Import now</button>
            <span id="child-sync-details-result" style="margin-left:12px"></span>
          </form>
        </div>
      </div>
      <script>
      $(function () {
        $('#child-sync-details').on('submit', function (e) {
          e.preventDefault();
          var $result = $('#child-sync-details-result').removeClass('text-danger text-success').text('Importing...');
          var $button = $(this).find('button').prop('disabled', true);
          $.ajax({
            url: <?php echo json_encode(site_url('admin/settings/providers/sync-details')); ?>,
            type: 'POST',
            dataType: 'json',
            data: $(this).serialize() + '&csrf_token=' + encodeURIComponent(window.csrfToken)
          }).done(function (r) {
            $result.addClass(r.status === 'success' ? 'text-success' : 'text-danger').text(r.m || 'Done.');
          }).fail(function () {
            $result.addClass('text-danger').text('Import failed. Please try again.');
          }).always(function () { $button.prop('disabled', false); });
        });
      });
      </script>
    <?php else: ?>
    <button type="button" class="btn btn-default m-b" data-toggle="modal" data-target="#modalDiv" data-action="new_provider">Add New Provider</button>
    <?php endif; ?>
  </div>

  <div class="panel panel-default">
    <div class="panel-heading">
      <h3 class="panel-title">Your API Providers</h3>
    </div>
    <?php if (empty($providersList)): ?>
      <div class="panel-body">
        <div class="text-center" style="padding: 20px 0;">
          <p>You haven't added any API providers yet. Click the "Add New Provider" button to get started.</p>
        </div>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-striped table-bordered table-hover">
          <thead>
            <tr>
              <th>ID</th>
              <th>Provider Name</th>
              <th>Balance</th>
              <th>Last Checked / Status</th>
              <th class="text-center">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($providersList as $provider): ?>
              <tr id="provider-row-<?php echo $provider['id']; ?>">
                <td><?php echo $provider['id']; ?></td>
                <td><?php echo htmlspecialchars($provider['api_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                <td class="balance-cell"><?php echo (is_null($provider['balance']) || $provider['balance'] === '') ? '0.0000' : htmlspecialchars($provider['balance']); ?></td>
                <td class="status-cell">
                  <?php if (!empty($provider['last_balance_check'])): ?>
                    <?php echo date("Y-m-d H:i:s", strtotime($provider['last_balance_check'])); ?>
                  <?php else: ?>
                    <span>Never</span>
                    <?php if (!empty($provider['balance_error'])): ?>
                      <br><small class="text-danger">Reason: <?php echo htmlspecialchars($provider['balance_error']); ?></small>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                      <?php if (!$providersLocked): ?>
                      <li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="edit_provider" data-id="<?php echo $provider['id']; ?>">Edit</a></li>
                      <li><a href="#" class="delete-provider" data-href="<?php echo site_url('admin/settings/providers/delete/'.$provider['id']); ?>">Delete</a></li>
                      <?php endif; ?>
                    </ul>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.1.4/dist/sweetalert2.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.1.4/dist/sweetalert2.min.css">

<script>
function startPollingForRow(providerId) {
    var row = $('#provider-row-' + providerId);
    if (!row.length) return;

    var pollingCount = 0;
    var maxPolls = 20; // Increased from 15
    var pollingInterval;

    var pollFunction = function() {
        pollingCount++;
        if (pollingCount > maxPolls) {
            clearInterval(pollingInterval);
            row.find('.status-cell').html('<small class="text-danger">Sync timed out after ' + (maxPolls * 2) + ' seconds.</small>');
            row.find('.dropdown-toggle').prop('disabled', false);
            return;
        }

        $.ajax({
            url: '<?php echo site_url("admin/ajax_data"); ?>',
            type: 'POST',
            data: {
                action: 'get_provider_status',
                id: providerId,
                csrf_token: window.csrfToken || ''
            },
            dataType: 'json',
            success: function(response) {
                if (!response || response.status === 'error') {
                    clearInterval(pollingInterval);
                    row.find('.balance-cell').text('N/A');
                    row.find('.status-cell').html('<small class="text-danger">' + (response?.message || 'Error checking status') + '</small>');
                    row.find('.dropdown-toggle').prop('disabled', false);
                } else if (response.status === 'complete') {
                    clearInterval(pollingInterval);
                    row.find('.balance-cell').text(response.balance || '0.0000');
                    var statusHtml = response.last_balance_check_formatted || '<span>Never</span>';
                    if (response.balance_error) {
                        statusHtml += '<br><small class="text-danger">Error: ' + response.balance_error + '</small>';
                    }
                    row.find('.status-cell').html(statusHtml);
                    row.find('.dropdown-toggle').prop('disabled', false);
                }
                // If status is 'pending', continue polling
            },
            error: function(xhr, status, error) {
                clearInterval(pollingInterval);
                row.find('.status-cell').html('<small class="text-danger">Request failed: ' + error + '</small>');
                row.find('.dropdown-toggle').prop('disabled', false);
            }
        });
    };

    // Disable actions during polling
    row.find('.dropdown-toggle').prop('disabled', true);
    row.find('.status-cell').html('<small class="text-info">Checking balance...</small>');

    // Start polling
    pollingInterval = setInterval(pollFunction, 2000);
    // Initial immediate poll
    setTimeout(pollFunction, 500);
}

$(document).ready(function() {
    // This session-based polling is a fallback, real-time is preferred
    var newProviderId = <?php echo isset($_SESSION['new_provider_id_loading']) ? json_encode((string)$_SESSION['new_provider_id_loading']) : 'null'; ?>;
    <?php if (isset($_SESSION['new_provider_id_loading'])) unset($_SESSION['new_provider_id_loading']); ?>
    if (newProviderId) {
        startPollingForRow(newProviderId);
    }

    // Fix for dropdown menu being blocked by table container
    $('.table-responsive').on('show.bs.dropdown', function () {
         $('.table-responsive').css( "overflow", "inherit" );
    });

    $('.table-responsive').on('hide.bs.dropdown', function () {
         $('.table-responsive').css( "overflow", "auto" );
    });

    // Use event delegation for delete buttons
    $('.providers-table').on('click', '.delete-provider', function(e) {
      e.preventDefault();
      var deleteUrl = $(this).data('href');

      Swal.fire({
        title: 'Are you sure?',
        text: "You won't be able to revert this!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Yes, delete it!'
      }).then((result) => {
        if (result.isConfirmed) {
          $.ajax({
            url: deleteUrl,
            type: 'POST',
            data: { csrf_token: '<?php echo $_SESSION["csrf_token"]; ?>' },
            dataType: 'json',
            success: function(response) {
              if (response.s === 'success') {
                Swal.fire(
                  'Deleted!',
                  'The provider has been deleted.',
                  'success'
                ).then(() => {
                  location.reload();
                });
              } else {
                Swal.fire(
                  'Error!',
                  response.m || 'Could not delete the provider.',
                  'error'
                );
              }
            },
            error: function() {
              Swal.fire(
                'Error!',
                'An unexpected error occurred.',
                'error'
              );
            }
          });
        }
      });
    });
});

// Confirm before testing provider connection
$(document).on('click', '.test-provider', function(e) {
    e.preventDefault();
    var providerId = $(this).data('id');
    var providerName = $(this).data('name');

    Swal.fire({
        title: 'Test Connection?',
        text: 'Test connection to ' + providerName + '?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Test',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            $.ajax({
                url: '<?php echo site_url("admin/ajax_data"); ?>',
                type: 'POST',
                data: {
                    action: 'test_provider',
                    id: providerId,
                    csrf_token: window.csrfToken
                },
                success: function(response) {
                    if (response.success) {
                        Swal.fire('Success', 'Connection test successful!', 'success');
                    } else {
                        Swal.fire('Error', response.message || 'Connection failed', 'error');
                    }
                }
            });
        }
    });
});

// Add test button to provider rows
function addTestButtons() {
    $('.providers-table tbody tr').each(function() {
        var $row = $(this);
        var providerId = $row.attr('id').replace('provider-row-', '');
        var providerName = $row.find('td:nth-child(2)').text().trim();

        // Add test button to dropdown if not exists
        var $dropdown = $row.find('.dropdown-menu');
        if ($dropdown.length && !$dropdown.find('.test-provider').length) {
            $dropdown.prepend('<li><a href="#" class="test-provider" data-id="' + providerId + '" data-name="' + providerName + '">Test Connection</a></li>');
        }
    });
}

// Call after page load and after AJAX updates
$(document).ready(function() {
    addTestButtons();
    $(document).ajaxComplete(function() {
        setTimeout(addTestButtons, 100);
    });
});

// Auto-refresh provider statuses every 2 minutes
var _providerRefreshLock = false;
function refreshProviderStatuses() {
    if (_providerRefreshLock) return;
    _providerRefreshLock = true;
    var pending = 0;
    $('.providers-table tbody tr').each(function() {
        var $row = $(this);
        var providerId = ($row.attr('id') || '').replace('provider-row-', '');

        if (providerId && !$row.hasClass('refreshing')) {
            $row.addClass('refreshing');
            pending++;
            $.ajax({
                url: '<?php echo site_url("admin/ajax_data"); ?>',
                type: 'POST',
                data: {
                    action: 'get_provider_status',
                    id: providerId,
                    csrf_token: window.csrfToken
                },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'complete') {
                        $row.find('.balance-cell').text(response.balance || '0.0000');
                        var statusHtml = response.last_balance_check_formatted || '<span>Never</span>';
                        if (response.balance_error) {
                            statusHtml += '<br><small class="text-danger">Error: ' + response.balance_error + '</small>';
                        }
                        $row.find('.status-cell').html(statusHtml);
                    } else if (response.status === 'error') {
                        $row.find('.status-cell').html('<small class="text-danger">' + response.message + '</small>');
                    }
                },
                complete: function() {
                    $row.removeClass('refreshing');
                    pending--;
                    if (pending <= 0) {
                        _providerRefreshLock = false;
                    }
                }
            });
        }
    });
}

// Start auto-refresh
$(document).ready(function() {
    // Initial refresh after 5 seconds
    setTimeout(refreshProviderStatuses, 5000);

    // Refresh every 2 minutes
    setInterval(refreshProviderStatuses, 120000);

    // Add visual indicator for auto-refresh
    var $refreshIndicator = $('<div class="status-refresh-indicator" style="position: fixed; bottom: 10px; right: 10px; background: #f8f9fa; padding: 5px 10px; border-radius: 3px; font-size: 12px; display: none;">Refreshing...</div>');
    $('body').append($refreshIndicator);

    $(document).ajaxStart(function() {
        if ($('.refreshing').length) {
            $refreshIndicator.show();
        }
    }).ajaxStop(function() {
        $refreshIndicator.hide();
    });
});

// Update statistics
function updateProviderStats() {
    var total = $('.providers-table tbody tr').length;
    var errors = 0;
    var neverChecked = 0;
    $('.providers-table tbody tr').each(function() {
        var $row = $(this);
        if ($row.find('.text-danger').length) {
            errors++;
        } else if ($row.find('.status-cell span').text().trim() === 'Never') {
            neverChecked++;
        }
    });
    var active = total - errors - neverChecked;

    $('#active-count').text(active);
    $('#error-count').text(errors);
    $('#never-checked-count').text(neverChecked);
    $('#last-updated').text(new Date().toLocaleString());
}

// Call on page load and after updates
$(document).ready(function() {
    updateProviderStats();
    $(document).ajaxComplete(function() {
        setTimeout(updateProviderStats, 500);
    });
});
</script>
