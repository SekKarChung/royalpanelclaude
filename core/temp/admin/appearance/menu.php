<div class="col-md-8">
    <div class="row">
        <div class="col-md-6">
            <button type="button" class="btn btn-success" data-toggle="modal" data-target="#addModal">Add New Menu Item</button>
        </div>
    </div>
    <br>
    <div class="panel panel-default">
        <div class="panel-body">
            <form id="menu-order-form">
                <div class="row settings-menu__row">
                    <div class="col-md-3">
                        <div class="settings-menu__title">Open to everyone</div>
                        <div class="settings-menu__description">Members who are not logged in</div>
                    </div>
                    <div class="col-md-9">
                        <div class="dd">
                            <ol class="dd-list" id="public_menu">
                                <?php foreach( $public as $module ){ ?>
                                <li class="dd-item" data-id="<?php echo $module['id']; ?>">
                                    <div class="dd-handle">
                                        <div <?php if($module["status"] == 1){ echo 'style="color:grey;"'; } ?>>
                                            <?php echo htmlspecialchars(strip_tags($module["name"]), ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </div>
                                    <div class="settings-menu__action">
                                        <a class="btn btn-default btn-xs" href="#" data-toggle="modal" data-target="#editModal" data-id="<?php echo $module['id']; ?>" data-name="<?php echo htmlspecialchars(strip_tags($module['name']), ENT_QUOTES, 'UTF-8'); ?>">Edit</a>
                                        <a class="btn btn-danger btn-xs" href="<?php echo site_url('admin/appearance/menu/delete/'.$module["id"]); ?>" onclick="return confirm('Are you sure you want to delete this item?');">Delete</a>
                                        <?php if($module["status"] == 2): ?>
                                        <div class="tt" style="font-size: 1.5em; display: inline-block; vertical-align: middle;">
                                            <a href="<?php echo site_url('admin/appearance/menu/public_false/'.$module["id"]); ?>"><span class="tt-icon tt-switch-color" style="color: rgb(0, 102, 255);"><i class="tt-switch-on"></i></span></a>
                                        </div>
                                        <?php else: ?>
                                        <div class="tt" style="font-size: 1.5em; display: inline-block; vertical-align: middle;">
                                            <a href="<?php echo site_url('admin/appearance/menu/public_true/'.$module["id"]); ?>"><span class="tt-icon tt-switch-color" style="color: rgb(153, 153, 153);"><i class="tt-switch-off"></i></span></a>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </li>
                                <?php } ?>
                            </ol>
                        </div>
                    </div>
                </div>
                <div class="row settings-menu__row">
                    <div class="col-md-3">
                        <div class="settings-menu__title">Members Only</div>
                        <div class="settings-menu__description">Users logged in</div>
                    </div>
                    <div class="col-md-9">
                        <div class="dd">
                            <ol class="dd-list" id="signed_menu">
                                <?php foreach( $nopublic as $module ){ ?>
                                <li class="dd-item" data-id="<?php echo $module['id']; ?>">
                                    <div class="dd-handle">
                                        <div <?php if($module["public"] == 1){ echo 'style="color:grey;"'; } ?>>
                                            <?php echo htmlspecialchars(strip_tags($module["name"]), ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </div>
                                    <div class="settings-menu__action">
                                        <a class="btn btn-default btn-xs" href="#" data-toggle="modal" data-target="#editModal" data-id="<?php echo $module['id']; ?>" data-name="<?php echo htmlspecialchars(strip_tags($module['name']), ENT_QUOTES, 'UTF-8'); ?>">Edit</a>
                                        <a class="btn btn-danger btn-xs" href="<?php echo site_url('admin/appearance/menu/delete/'.$module["id"]); ?>" onclick="return confirm('Are you sure you want to delete this item?');">Delete</a>
                                        <?php if($module["public"] == 2): ?>
                                        <div class="tt" style="font-size: 1.5em; display: inline-block; vertical-align: middle;">
                                            <a href="<?php echo site_url('admin/appearance/menu/nopublic_false/'.$module["id"]); ?>"><span class="tt-icon tt-switch-color" style="color: rgb(0, 102, 255);"><i class="tt-switch-on"></i></span></a>
                                        </div>
                                        <?php else: ?>
                                        <div class="tt" style="font-size: 1.5em; display: inline-block; vertical-align: middle;">
                                            <a href="<?php echo site_url('admin/appearance/menu/nopublic_true/'.$module["id"]); ?>"><span class="tt-icon tt-switch-color" style="color: rgb(153, 153, 153);"><i class="tt-switch-off"></i></span></a>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </li>
                                <?php } ?>
                            </ol>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-12 text-right">
                        <button type="button" id="save-menu-order" class="btn btn-primary">Save Order</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="addModalLabel">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="addModalLabel">Add New Menu Item</h4>
      </div>
      <form action="<?php echo site_url('admin/appearance/menu/new'); ?>" method="post">
        <div class="modal-body">
          <div class="form-group">
            <label for="new-menu-name">Name</label>
            <input type="text" class="form-control" id="new-menu-name" name="name" required>
          </div>
          <div class="form-group">
            <label for="new-menu-tag">Tag (slug for URL, e.g., 'contact-us')</label>
            <input type="text" class="form-control" id="new-menu-tag" name="tag" required>
          </div>
          <div class="form-group">
            <label>Visibility</label>
            <div class="radio">
              <label><input type="radio" name="visibility" value="public" checked> Open to everyone</label>
            </div>
            <div class="radio">
              <label><input type="radio" name="visibility" value="signed"> Members Only</label>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
          <button type="submit" class="btn btn-primary">Add Item</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-labelledby="editModalLabel">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="editModalLabel">Edit Menu Item</h4>
      </div>
      <form action="<?php echo site_url('admin/appearance/menu/edit'); ?>" method="post">
        <div class="modal-body">
          <div class="form-group">
            <label for="menu-name" class="control-label">Name:</label>
            <input type="text" class="form-control" id="menu-name" name="name">
          </div>
          <input type="hidden" id="menu-id" name="id">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
          <button type="submit" class="btn btn-primary">Save changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var publicMenu = document.getElementById('public_menu');
        var signedMenu = document.getElementById('signed_menu');

        new Sortable(publicMenu, {
            animation: 150,
            ghostClass: 'blue-background-class'
        });

        new Sortable(signedMenu, {
            animation: 150,
            ghostClass: 'blue-background-class'
        });

        $('#editModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget);
            var recipientName = button.data('name');
            var recipientId = button.data('id');
            var modal = $(this);
            modal.find('.modal-title').text('Edit Menu Item: ' + recipientName);
            modal.find('.modal-body #menu-name').val(recipientName);
            modal.find('.modal-body #menu-id').val(recipientId);
        });

        $('#save-menu-order').on('click', function() {
            var publicOrder = [];
            $('#public_menu li').each(function() {
                publicOrder.push($(this).data('id'));
            });

            var signedOrder = [];
            $('#signed_menu li').each(function() {
                signedOrder.push($(this).data('id'));
            });

            $.ajax({
                url: '<?php echo site_url('admin/appearance/menu/save_order'); ?>',
                type: 'POST',
                dataType: 'json',
                data: {
                    public_order: publicOrder,
                    signed_order: signedOrder
                },
                success: function(response) {
                    if (response.success) {
                        // Optionally, show a success message
                        alert('Menu order saved successfully!');
                    } else {
                        // Optionally, show an error message
                        alert('Failed to save menu order.');
                    }
                }
            });
        });
    });
</script>
   