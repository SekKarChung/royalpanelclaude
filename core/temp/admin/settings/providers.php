<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<div class="col-md-8 providers-table">
            <?php if( $success ): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if( $error ): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
  <div class="settings-header__table">
    <button type="button" class="btn btn-default m-b" data-toggle="modal" data-target="#modalDiv" data-action="new_provider">Add New Provider</button> 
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
                <td><?php echo $provider['api_name']; ?></td>
                <td class="balance-cell"><?php echo $provider['balance']; ?></td>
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
                      <li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="edit_provider" data-id="<?php echo $provider['id']; ?>">Edit</a></li>
                      <li><a href="#" class="delete-provider" data-href="<?php echo site_url('admin/settings/providers/delete/'.$provider['id']); ?>">Delete</a></li>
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
    var maxPolls = 15;
    var pollingInterval = setInterval(function() {
        pollingCount++;
        if (pollingCount > maxPolls) {
            clearInterval(pollingInterval);
            row.find('.status-cell').html('<small class="text-danger">Sync timed out.</small>');
            row.find('.dropdown-toggle').prop('disabled', false); // Re-enable actions button
            return;
        }
        $.ajax({
            url: '<?php echo site_url("admin/ajax_data"); ?>',
            type: 'POST',
            data: { action: 'get_provider_status', id: providerId },
            dataType: 'json',
            success: function(response) {
                if (response && (response.status === 'complete' || response.status === 'error')) {
                    clearInterval(pollingInterval);
                    if (response.status === 'complete') {
                        row.find('.balance-cell').text(response.balance);
                        var statusHtml = '';
                        if (response.last_balance_check_formatted) {
                            statusHtml = response.last_balance_check_formatted;
                        } else {
                            statusHtml = '<span>Never</span>';
                        }
                        row.find('.status-cell').html(statusHtml);
                    } else { // Handles response.status === 'error'
                        row.find('.balance-cell').text('N/A');
                        row.find('.status-cell').html('<small class="text-danger">' + (response.message || 'Error checking status.') + '</small>');
                    }
                    row.find('.dropdown-toggle').prop('disabled', false); // Re-enable actions button on completion or error
                }
                // If status is 'pending', do nothing and let it poll again.
            },
            error: function() {
                 clearInterval(pollingInterval);
                 row.find('.status-cell').html('<small class="text-danger">Error checking status.</small>');
                 row.find('.dropdown-toggle').prop('disabled', false); // Re-enable actions button on error
            }
        });
    }, 2000);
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
</script>
   