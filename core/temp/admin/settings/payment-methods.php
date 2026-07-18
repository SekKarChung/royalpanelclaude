<div class="col-md-8">
<div class="settings-header__table">

<div class="settings-header__table">
<a href="/admin/settings/bank-accounts">
<button type="button" class="btn btn-default m-b">Bank Accounts</button>
</a>
<button type="button" class="btn btn-primary m-b pull-right" data-toggle="modal" data-target="#modalDiv" data-action="import_paymentmethod">Add Payment Method</button>
</div>

            <?php if( $success ): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if( $error ): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
   <div class="bulk-actions-container" style="margin-bottom: 15px;">
  <div class="row">
    <div class="col-md-6">
      <div class="btn-group">
        <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
          <span class="fa fa-cog"></span> Bulk Actions <span class="caret"></span>
        </button>
        <ul class="dropdown-menu">
          <li><a href="#" class="bulk-action" data-action="activate" data-label="Set Active">Set Active</a></li>
          <li><a href="#" class="bulk-action" data-action="deactivate" data-label="Set Inactive">Set Inactive</a></li>
          <li role="separator" class="divider"></li>
          <li><a href="#" class="bulk-action" data-action="hide" data-label="Hide from Page">Hide from Page</a></li>
          <li><a href="#" class="bulk-action" data-action="show" data-label="Show Selected">Show on Page</a></li>
        </ul>
      </div>
      <button type="button" class="btn btn-primary" id="apply-bulk-action" style="margin-left: 10px;" disabled>Apply</button>
    </div>
    <div class="col-md-6 text-right">
      <div class="form-inline">
        <input type="text" class="form-control" id="payment-method-search" placeholder="Search methods..." style="width: 200px;">
        <button type="button" class="btn btn-default" id="clear-search">Clear</button>
      </div>
    </div>
  </div>
</div>

<table class="table">
  <thead>
    <tr>
      <th style="width: 40px;">
        <input type="checkbox" id="select-all-methods">
      </th>
      <th>
        <span class="table__drag-header">Method</span>
      </th>
      <th>Visible Name</th>
      <th>Min</th>
      <th>Max</th>
      <th>Active</th>
      <th>Visible</th>
      <th></th>
    </tr>
  </thead>
      <tbody class="methods-sortable">
         <?php
         foreach($methodList as $method):
             $extra = json_decode($method["method_extras"],true) ?? [];
             $is_active = (int)$method["method_type"] === 2;
             $is_visible = isset($method["method_visible"]) ? (int)$method["method_visible"] === 1 : true;
         ?>
           <tr class="<?php if (!$is_active): ?>grey<?php endif; ?>" data-id="<?php echo (int)$method["id"]; ?>">
            <td>
              <input type="checkbox" class="method-checkbox" name="method_ids[]" value="<?php echo (int)$method['id']; ?>">
            </td>
            <td>
                 <div class="table__drag handle">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                       <title>Drag-Handle</title>
                       <path d="M7 2c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm6-8c1.104 0 2-.896 2-2s-.896-2-2-2-2 .896-2 2 .896 2 2 2zm0 2c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2z"></path>
                    </svg>
                 </div>
               <?php echo htmlspecialchars($method["method_name"]); ?>
            </td>
            <td><?php echo htmlspecialchars($extra["name"] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($method["method_min"] ?? '0'); ?></td>
            <td><?php
            if(empty($method["method_max"]) || $method["method_max"] == 0){
                echo("&infin;");
            }else{
                echo htmlspecialchars($method["method_max"]);
            }
            ?></td>
            <td>
               <span class="label label-<?php echo $is_active ? 'success' : 'default'; ?>">
                 <?php echo $is_active ? 'Active' : 'Inactive'; ?>
               </span>
            </td>
            <td>
               <input type="checkbox" class="tiny-toggle method-active-toggle"
                      data-tt-palette="blue"
                      data-url="<?=site_url("admin/settings/payment-methods/type")?>"
                      data-id="<?php echo (int)$method["id"]; ?>"
                      data-token="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                      <?php if($is_active): ?>checked<?php endif; ?>>
            </td>
            <td class="p-r">
               <div class="btn-group pull-right">
                 <button type="button" class="btn btn-default btn-xs edit-payment-method"
                         data-toggle="modal"
                         data-target="#modalDiv"
                         data-action="edit_paymentmethod"
                         data-id="<?php echo htmlspecialchars($method["method_get"]); ?>">Edit</button>
                 <button type="button" class="btn btn-danger btn-xs hide-payment-method"
                         data-id="<?php echo (int)$method['id']; ?>"
                         <?php if(!$is_visible): ?>disabled title="Already hidden"<?php endif; ?>>
                   <?php echo $is_visible ? 'Hide' : 'Hidden'; ?>
                 </button>
               </div>
            </td>
         </tr>
         <?php endforeach; ?>

      </tbody>
   </table>

<?php
// Use pagination data from controller
$current_page = $pagination_data['current_page'];
$total_pages = $pagination_data['total_pages'];
$total_items = $pagination_data['total_items'];

if ($total_pages > 1): ?>
<nav aria-label="Payment methods pagination">
  <ul class="pagination">
    <?php if ($current_page > 1): ?>
    <li class="page-item">
      <a class="page-link" href="?page=<?= $current_page - 1 ?>" aria-label="Previous">
        <span aria-hidden="true">&laquo;</span>
      </a>
    </li>
    <?php endif; ?>

    <?php
    // Show max 5 page links with current in middle
    $start = max(1, $current_page - 2);
    $end = min($total_pages, $current_page + 2);
    if ($end - $start < 4) {
        if ($start == 1) $end = min($total_pages, 5);
        else $start = max(1, $total_pages - 4);
    }
    ?>
    <?php for ($i = $start; $i <= $end; $i++): ?>
    <li class="page-item <?= $i == $current_page ? 'active' : '' ?>">
      <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
    </li>
    <?php endfor; ?>

    <?php if ($current_page < $total_pages): ?>
    <li class="page-item">
      <a class="page-link" href="?page=<?= $current_page + 1 ?>" aria-label="Next">
        <span aria-hidden="true">&raquo;</span>
      </a>
    </li>
    <?php endif; ?>
  </ul>
</nav>
<div class="text-center text-muted" style="font-size: 12px; margin-top: 10px;">
  Showing <?= (($current_page - 1) * $pagination_data['items_per_page']) + 1 ?> - <?= min($current_page * $pagination_data['items_per_page'], $total_items) ?> of <?= $total_items ?> methods
</div>
<?php endif; ?>
</div>

<script type="text/javascript">
// Bulk operations
$(function(){
  // Select all checkbox
  $('#select-all-methods').on('change', function(){
    $('.method-checkbox').prop('checked', this.checked);
    $('#apply-bulk-action').prop('disabled', !this.checked);
  });

  // Individual checkbox
  $(document).on('change', '.method-checkbox', function(){
    var anyChecked = $('.method-checkbox:checked').length > 0;
    $('#apply-bulk-action').prop('disabled', !anyChecked);
    $('#select-all-methods').prop('checked', $('.method-checkbox:checked').length === $('.method-checkbox').length);
  });

  // Set active bulk action
  $('.bulk-action').on('click', function(e){
    e.preventDefault();
    $('.bulk-action').removeClass('active');
    $(this).addClass('active');
    $('#apply-bulk-action').text($(this).data('label') || 'Apply ' + $(this).text());
  });

  // Apply bulk action
  $('#apply-bulk-action').on('click', function(){
    var checked = $('.method-checkbox:checked');
    if (checked.length === 0) {
      $.toast({ heading: 'No selection', text: 'Please select at least one payment method', icon: 'warning' });
      return;
    }

    var activeAction = $('.bulk-action.active');
    if (!activeAction.length) {
      $.toast({ heading: 'No action', text: 'Please select an action from the dropdown', icon: 'warning' });
      return;
    }

    var ids = checked.map(function(){ return $(this).val(); }).get();
    var action = activeAction.data('action');

    $.ajax({
      url: '<?= site_url('admin/ajax_data'); ?>',
      type: 'POST',
      dataType: 'json',
      data: {
        action: 'bulk_payment_method_action',
        method_ids: ids,
        bulk_action: action,
        csrf_token: '<?= htmlspecialchars($_SESSION['csrf_token']); ?>'
      }
    }).done(function(res){
      $.toast({
        heading: res.s === 'success' ? 'Success' : 'Error',
        text: res.m || '',
        icon: res.s === 'success' ? 'success' : 'error'
      });

      if (res.s === 'success') {
        setTimeout(function(){ location.reload(); }, 1500);
      }
    }).fail(function(xhr, status, error){
      $.toast({ heading: 'Error', text: 'Bulk operation failed: ' + error, icon: 'error' });
    });
  });

  // Search functionality with debounce
  var searchTimeout;
  $('#payment-method-search').on('keyup', function(){
    clearTimeout(searchTimeout);
    var search = $(this).val().trim();

    searchTimeout = setTimeout(function(){
      if (search.length > 0) {
        // Server-side search via AJAX
        $.ajax({
          url: '<?= site_url('admin/settings/payment-methods'); ?>',
          type: 'GET',
          data: { search: search, page: 1 },
          beforeSend: function() {
            $('tbody.methods-sortable').html('<tr><td colspan="8" class="text-center"><i class="fa fa-spinner fa-spin"></i> Searching...</td></tr>');
          }
        }).done(function(response) {
          // For now, fall back to client-side if server doesn't support
          $('tbody tr').each(function(){
            var text = $(this).text().toLowerCase();
            $(this).toggle(text.indexOf(search.toLowerCase()) > -1);
          });
        }).fail(function() {
          // Fallback to client-side
          $('tbody tr').each(function(){
            var text = $(this).text().toLowerCase();
            $(this).toggle(text.indexOf(search.toLowerCase()) > -1);
          });
        });
      } else {
        // Show all rows
        $('tbody tr').show();
      }
    }, 300);
  });

  $('#clear-search').on('click', function(){
    $('#payment-method-search').val('');
    $('tbody tr').show();
  });
});

$(function(){
  $(document).on('click', '.hide-payment-method', function(){
    var id = $(this).data('id');
    if (!id) return;
    var btn = $(this);
    btn.prop('disabled', true);
    $.ajax({
      url: '<?= site_url('admin/ajax_data'); ?>',
      type: 'POST',
      dataType: 'json',
      data: { action: 'delete_paymentmethod_display', id: id, csrf_token: '<?= htmlspecialchars($_SESSION['csrf_token']); ?>' }
    }).done(function(res){
      // Handle both "s" and "t" response keys for compatibility
      var status = res.s || res.t || 'error';
      var message = res.m || res.message || 'Operation completed';
      var success = (status === 'success');

      $.toast({
        heading: success ? 'Successful' : 'Unsuccessful',
        text: message,
        icon: success ? 'success' : 'error',
        loader: true,
        loaderBg: '#9EC600'
      });
      if (success) {
        $('tr[data-id="'+id+'"]').fadeOut(200, function(){ $(this).remove(); });
      }
    }).fail(function(xhr, status, error){
      $.toast({ heading: 'Unsuccessful', text: 'The request could not be fulfilled: ' + error, icon: 'error', loader: true, loaderBg: '#9EC600' });
    }).always(function(){ btn.prop('disabled', false); });
  });
});
</script>
