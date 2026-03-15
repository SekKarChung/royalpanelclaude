<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

        <div class="col-md-8">
	<div class="settings-header__table">
		<button type="button" class="btn btn-default m-b" data-toggle="modal" data-target="#modalDiv" data-action="add_currency">Add Currency</button>
		<button type="button" class="btn btn-primary m-b" id="update-all-rates">Update All Auto-Rates</button>
	</div>
	
	
<hr>
	
	
	<div class="col-md-12">
   <table class="table report-table" style="border:1px solid #ddd" id="currency-table">
      <thead>
         <tr>
            <th style="width: 30px; text-align: center;"><i class="fa fa-bars" style="color: #ccc;" title="Drag to reorder"></i></th>
            <th>Currency Name</th>
                        <th>Auto Currency Rate Update</th>

            <th>Symbol</th>
   <th>Exchange Rate</th>
   <th></th>
         </tr>
      </thead>
      <tbody>
         <?php foreach($currencies as $currencie): ?>
         <tr class="<?php if( $currencie["status"] == 2 ): echo "grey "; endif; ?>" data-toggle="<?php echo $currencie["id"]; ?>" data-id="<?php echo $currencie["id"]; ?>" data-currency-id="<?php echo $currencie["id"]; ?>">
            <td style="text-align: center;">
                <?php if($currencie["default"] != 1): ?>
                    <i class="fa fa-bars drag-handle" style="color: #999; font-size: 16px; cursor: move;" title="Drag to reorder"></i>
                <?php else: ?>
                    <span class="badge" style="background-color: #007bff; color: white; padding: 2px 6px; border-radius: 3px; font-size: 10px;">Default</span>
                <?php endif; ?>
            </td>
            <td>
                <?php echo $currencie["name"]; ?>
            </td>
         <td>
  <div class="tt" style="font-size: 1.5em;">
    <?php if ($currencie["rate"] == 2) : ?>
      <span class="tt-icon tt-switch-color" style="color: rgb(0, 102, 255);">
        <i class="tt-switch-on"></i>
      </span>
    <?php else : ?>
      <span class="tt-icon tt-switch-color" style="color: rgb(0, 102, 255);">
        <i class="tt-switch-off"></i>
      </span>
    <?php endif; ?>
  </div>
</td>
  
  <td> <?php echo $currencie["symbol"]; ?></td>
  <?php
  if ($currencie["rate"] == 2) :?>

  <td class="rate-<?=$currencie["name"]?>"><?php
 
    echo "loading...";

 ?> </td>
 
 <?php else: ?>
 
   <td><?php
 
    echo $currencie["value"];

 ?> </td>
 <?php endif;?>
             <td class="text-right col-md-1">
              <div class="dropdown pull-right">
                <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Options <span class="caret"></span></button>
                <ul class="dropdown-menu">
                  <li>
                <a  data-toggle="modal" data-target="#modalDiv" data-action="edit_currency" data-id="<?= $currencie["id"] ?>">Edit</a>
					
                  </li>

                   <li>
                     <a href="#" class="delete-currency" data-id="<?php echo $currencie["id"]; ?>" data-name="<?php echo htmlspecialchars($currencie["name"]); ?>">
                       Delete
                     </a>
                   </li>
                   <li class="divider"></li>
                   <li>
                     <a href="#" class="set-default-currency" data-id="<?php echo $currencie["id"]; ?>" data-name="<?php echo htmlspecialchars($currencie["name"]); ?>">
                       Set as Default
                     </a>
                   </li>
</td>
                  
                </ul>
              </div>
            </td>
         </tr>
         <?php endforeach; ?>
      </tbody>
   </table>
</div>

<!-- Custom Modal for Update Rates -->
<div class="modal fade" id="updateRatesModal" tabindex="-1" role="dialog" aria-labelledby="updateRatesModalLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="updateRatesModalLabel">Update Status</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <p id="updateRatesMessage"></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

 <script>
$(document).ready(function() {
    // Initialize drag and drop functionality
    $("#currency-table tbody").sortable({
        handle: ".drag-handle",
        items: "tr:has(.drag-handle)", // Only make rows with drag-handle sortable
        helper: function(e, tr) {
            var $originals = tr.children();
            var $helper = tr.clone();
            $helper.children().each(function(index) {
                $(this).width($originals.eq(index).outerWidth());
            });
            return $helper;
        },
        update: function(event, ui) {
            var order = [];
            $("#currency-table tbody tr").each(function() {
                var currencyId = $(this).data('currency-id');
                if (currencyId) {
                    order.push(currencyId);
                }
            });

            // Send the new order to the server
            $.ajax({
                url: "<?=site_url("admin/settings/currency/save_order")?>",
                method: "POST",
                data: { order: order },
                dataType: "json",
                success: function(response) {
                    if (response.success) {
                        // Success - no notification needed for drag operations
                        console.log('Currency order updated successfully');
                    } else {
                        console.log('Failed to update order: ' + response.message);
                    }
                },
                error: function() {
                    console.log('Error updating currency order');
                }
            });
        }
    });
  $(".tt-switch-color").click(function() {
    var switchElement = $(this);
    var switchIcon = switchElement.find("i");
    var isSwitchOn = switchIcon.hasClass("tt-switch-on");
    var rowId = switchElement.closest("tr").data("id");
    var newStatus = isSwitchOn ? 'off' : 'on';

    // Toggle visual state immediately for responsiveness
    switchIcon.toggleClass("tt-switch-on tt-switch-off");

    $.ajax({
      url: "<?=site_url("admin/settings/currency/toggle_rate")?>",
      method: "POST",
      data: { 
        id: rowId,
        rate_status: newStatus
      },
      dataType: "json",
      success: function(response) {
        if (!response.success) {
          // Revert visual state on failure
          switchIcon.toggleClass("tt-switch-on tt-switch-off");
          alert('Error: ' + response.message);
        }
        // On success, no action needed as UI is already updated. Maybe a success notification could be added.
      },
      error: function(jqXHR, textStatus, errorThrown) {
        // Revert visual state on AJAX error
        switchIcon.toggleClass("tt-switch-on tt-switch-off");
        console.log("AJAX request error:", textStatus, errorThrown);
        alert('An unexpected error occurred. Please try again.');
      }
    });
  });

  // Handle currency deletion
  $(document).on('click', '.delete-currency', function(e) {
    e.preventDefault();
    var currencyId = $(this).data('id');
    var currencyName = $(this).data('name');
    var row = $(this).closest('tr');

    if (confirm('Are you sure you want to delete the currency "' + currencyName + '"?')) {
      $.ajax({
        url: "<?=site_url("admin/settings/currency/delete/")?>" + currencyId,
        method: "POST", // Using POST to prevent CSRF
        dataType: "json",
        success: function(response) {
          if (response.s === 'success') {
            row.fadeOut(300, function() { $(this).remove(); });
          } else {
            alert('Error: ' + response.m);
          }
        },
        error: function(jqXHR, textStatus, errorThrown) {
          console.log("AJAX request error:", textStatus, errorThrown);
          alert('An unexpected error occurred while trying to delete the currency.');
        }
      });
    }
  });

  // Handle Set as Default
  $(document).on('click', '.set-default-currency', function(e) {
    e.preventDefault();
    var currencyId = $(this).data('id');
    var currencyName = $(this).data('name');
    if (!currencyId) return;
    if (!confirm('Set "' + currencyName + '" as default currency?')) return;
    $.ajax({
      url: "<?=site_url("admin/settings/currency/set_default")?>",
      method: "POST",
      dataType: "json",
      data: { id: currencyId },
      success: function(resp){
        if (resp && resp.success) {
          location.reload();
        } else {
          alert('Error: ' + (resp && resp.message ? resp.message : 'Unknown error'));
        }
      },
      error: function(jqXHR, textStatus){
        alert('Failed: ' + textStatus);
      }
    });
  });

  // Handle Update All Rates button
  $('#update-all-rates').on('click', function() {
    var button = $(this);
    var originalText = button.text();
    button.prop('disabled', true).text('Updating...');

    // Show custom modal
    function showUpdateModal(title, message, isSuccess) {
      $('#updateRatesModalLabel').text(title);
      $('#updateRatesMessage').text(message);
      if (isSuccess) {
        $('#updateRatesModal .modal-header').removeClass('bg-danger').addClass('bg-success');
      } else {
        $('#updateRatesModal .modal-header').removeClass('bg-success').addClass('bg-danger');
      }
      $('#updateRatesModal').modal('show');
    }

    $.ajax({
      url: "<?=site_url("admin/settings/currency/update_all_rates")?>",
      method: "POST",
      data: { trigger: 1 },
      contentType: "application/x-www-form-urlencoded; charset=UTF-8",
      dataType: "json",
      success: function(response) {
        if (response.success) {
          showUpdateModal('Success', response.message, true);
          $('#updateRatesModal').on('hidden.bs.modal', function () {
            location.reload();
          });
        } else {
          showUpdateModal('Error', response.message, false);
        }
      },
      error: function(jqXHR, textStatus, errorThrown) {
        var errorMessage = 'An unexpected error occurred while updating rates.';
        if (jqXHR.responseText) {
          errorMessage += '\n\nServer Response:\n' + jqXHR.responseText.substring(0, 500);
        }
        showUpdateModal('Error (' + textStatus + ')', errorMessage, false);
      },
      complete: function() {
        button.prop('disabled', false).text(originalText);
      }
    });
  });
});
</script>
 
<script>

<?php if (!empty($currencies)) {
    $currency_codes = array();
    foreach ($currencies as $currency) {
        if($currency['rate']!==1){
            
            $currency_codes[] = $currency['name'];
        }
    }
    

    $currency_codes = array_unique($currency_codes);
    $currency_codes_str = "'" . implode("', '", $currency_codes) . "'";
    
        $currency_code = abcus("id", $settings["site_currency"], "name");
        $url = strtolower($currency_code);
?>
    var currency_codes = [<?php echo $currency_codes_str; ?>];
    var base_currency_code = '<?php echo strtolower($currency_code); ?>';
    var rate_api_url = 'https://www.floatrates.com/daily/' + base_currency_code + '.json';

    $.ajax({
        url: rate_api_url,
        type: 'GET',
        dataType: 'json',
        success: function(data) {
            for (var i = 0; i < currency_codes.length; i++) {
                var currency_name = currency_codes[i];
                var currency_code_lower = currency_name.toLowerCase();

                if (currency_code_lower === base_currency_code) {
                    $('.rate-' + currency_name).text('1.000');
                } else if (data[currency_code_lower]) {
                    var rate = parseFloat(data[currency_code_lower].rate).toFixed(3);
                    $('.rate-' + currency_name).text(rate);
                } else {
                    $('.rate-' + currency_name).text('N/A');
                }
            }
        },
        error: function(jqXHR, textStatus, errorThrown) {
            console.error("Error fetching currency rates: ", textStatus, errorThrown);
            for (var i = 0; i < currency_codes.length; i++) {
                var currency_name = currency_codes[i];
                $('.rate-' + currency_name).text('Error');
            }
        }
    });
<?php } ?>

</script>

 