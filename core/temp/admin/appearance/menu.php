<div class="col-md-8">
    <?php if (!empty($successText)): ?>
        <div class="alert alert-success alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <?php echo htmlspecialchars($successText, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($errorText)): ?>
        <div class="alert alert-danger alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <?php echo htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>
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
                        <div class="settings-menu__description">Menus shown to visitors who are not logged in</div>
                    </div>
                    <div class="col-md-9">
                        <div class="dd">
                            <ol class="dd-list" id="public_menu">
                                <?php foreach ($public as $module): ?>
                                <li class="dd-item" data-id="<?php echo (int) $module["id"]; ?>">
                                    <div class="dd-handle">
                                        <span class="settings-menu__drag" title="Drag to reorder">
                                            <svg width="12" height="14" viewBox="0 0 24 24"><path fill="#999" d="M9 3h2v2H9V3m4 0h2v2h-2V3M9 7h2v2H9V7m4 0h2v2h-2V7m-4 4h2v2H9v-2m4 0h2v2h-2v-2m-4 4h2v2H9v-2m4 0h2v2h-2v-2m-4 4h2v2H9v-2m4 0h2v2h-2v-2Z"/></svg>
                                        </span>
                                        <div class="settings-menu__content">
                                            <div <?php if ((int) $module["status"] !== 2) { echo 'style="color:grey; display:inline-block;"'; } else { echo 'style="display:inline-block;"'; } ?>>
                                                <?php if (!empty($module["icon_class"])): ?>
                                                    <i class="<?php echo htmlspecialchars($module["icon_class"], ENT_QUOTES, "UTF-8"); ?>" style="margin-right:8px;"></i>
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars(strip_tags($module["name"]), ENT_QUOTES, "UTF-8"); ?>
                                                <?php if (!empty($module["is_system"])): ?>
                                                    <span class="label label-info" style="margin-left:8px;">System</span>
                                                <?php endif; ?>
                                                <?php if (!empty($module["guest_locked"])): ?>
                                                    <span class="label label-warning" style="margin-left:6px;">Always enabled</span>
                                                <?php endif; ?>
                                            </div>
                                            <small style="display:block;color:#888;margin-top:4px;">
                                                <?php echo htmlspecialchars((string) ($module["display_path"] ?? ("/" . ltrim((string) $module["tag"], "/"))), ENT_QUOTES, "UTF-8"); ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="settings-menu__action">
                                        <a
                                            class="btn btn-default btn-xs"
                                            href="#"
                                            data-toggle="modal"
                                            data-target="#editModal"
                                            data-id="<?php echo (int) $module["id"]; ?>"
                                            data-name="<?php echo htmlspecialchars(strip_tags($module["name"]), ENT_QUOTES, "UTF-8"); ?>"
                                            data-tag="<?php echo htmlspecialchars(strip_tags($module["tag"]), ENT_QUOTES, "UTF-8"); ?>"
                                            data-icon-class="<?php echo htmlspecialchars((string) ($module["icon_class"] ?? ""), ENT_QUOTES, "UTF-8"); ?>"
                                            data-tag-locked="<?php echo !empty($module["tag_locked"]) ? "1" : "0"; ?>"
                                        >Edit</a>

                                        <?php if (!empty($module["is_deletable"])): ?>
                                        <form method="post" action="<?php echo site_url("admin/appearance/menu/delete/" . (int) $module["id"]); ?>" style="display:inline">
                                            <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                                            <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this item?');">Delete</button>
                                        </form>
                                        <?php endif; ?>

                                        <?php if (!empty($module["guest_locked"])): ?>
                                        <span class="btn btn-xs btn-warning disabled" style="pointer-events:none;">Locked</span>
                                        <?php elseif ((int) $module["status"] === 2): ?>
                                        <div class="tt" style="font-size:1.5em;display:inline-block;vertical-align:middle;">
                                            <form method="post" action="<?php echo site_url("admin/appearance/menu/public_false/" . (int) $module["id"]); ?>" style="display:inline">
                                                <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                                                <button type="submit" class="btn btn-link" style="padding:0;border:none;background:none;">
                                                    <span class="tt-icon tt-switch-color" style="color:rgb(0, 102, 255);"><i class="tt-switch-on"></i></span>
                                                </button>
                                            </form>
                                        </div>
                                        <?php else: ?>
                                        <div class="tt" style="font-size:1.5em;display:inline-block;vertical-align:middle;">
                                            <form method="post" action="<?php echo site_url("admin/appearance/menu/public_true/" . (int) $module["id"]); ?>" style="display:inline">
                                                <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                                                <button type="submit" class="btn btn-link" style="padding:0;border:none;background:none;">
                                                    <span class="tt-icon tt-switch-color" style="color:rgb(153, 153, 153);"><i class="tt-switch-off"></i></span>
                                                </button>
                                            </form>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                    </div>
                </div>

                <div class="row settings-menu__row">
                    <div class="col-md-3">
                        <div class="settings-menu__title">Logged-in users</div>
                        <div class="settings-menu__description">Menus shown inside the member header or sidebar</div>
                    </div>
                    <div class="col-md-9">
                        <div class="dd">
                            <ol class="dd-list" id="signed_menu">
                                <?php foreach ($nopublic as $module): ?>
                                <li class="dd-item" data-id="<?php echo (int) $module["id"]; ?>">
                                    <div class="dd-handle">
                                        <span class="settings-menu__drag" title="Drag to reorder">
                                            <svg width="12" height="14" viewBox="0 0 24 24"><path fill="#999" d="M9 3h2v2H9V3m4 0h2v2h-2V3M9 7h2v2H9V7m4 0h2v2h-2V7m-4 4h2v2H9v-2m4 0h2v2h-2v-2m-4 4h2v2H9v-2m4 0h2v2h-2v-2m-4 4h2v2H9v-2m4 0h2v2h-2v-2Z"/></svg>
                                        </span>
                                        <div class="settings-menu__content">
                                            <div <?php if ((int) $module["public"] !== 2) { echo 'style="color:grey; display:inline-block;"'; } else { echo 'style="display:inline-block;"'; } ?>>
                                                <?php if (!empty($module["icon_class"])): ?>
                                                    <i class="<?php echo htmlspecialchars($module["icon_class"], ENT_QUOTES, "UTF-8"); ?>" style="margin-right:8px;"></i>
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars(strip_tags($module["name"]), ENT_QUOTES, "UTF-8"); ?>
                                                <?php if (!empty($module["is_system"])): ?>
                                                    <span class="label label-info" style="margin-left:8px;">System</span>
                                                <?php endif; ?>
                                                <?php if (!empty($module["auth_locked"])): ?>
                                                    <span class="label label-warning" style="margin-left:6px;">Always enabled</span>
                                                <?php endif; ?>
                                            </div>
                                            <small style="display:block;color:#888;margin-top:4px;">
                                                <?php echo htmlspecialchars((string) ($module["display_path"] ?? ("/" . ltrim((string) $module["tag"], "/"))), ENT_QUOTES, "UTF-8"); ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="settings-menu__action">
                                        <a
                                            class="btn btn-default btn-xs"
                                            href="#"
                                            data-toggle="modal"
                                            data-target="#editModal"
                                            data-id="<?php echo (int) $module["id"]; ?>"
                                            data-name="<?php echo htmlspecialchars(strip_tags($module["name"]), ENT_QUOTES, "UTF-8"); ?>"
                                            data-tag="<?php echo htmlspecialchars(strip_tags($module["tag"]), ENT_QUOTES, "UTF-8"); ?>"
                                            data-icon-class="<?php echo htmlspecialchars((string) ($module["icon_class"] ?? ""), ENT_QUOTES, "UTF-8"); ?>"
                                            data-tag-locked="<?php echo !empty($module["tag_locked"]) ? "1" : "0"; ?>"
                                        >Edit</a>

                                        <?php if (!empty($module["is_deletable"])): ?>
                                        <form method="post" action="<?php echo site_url("admin/appearance/menu/delete/" . (int) $module["id"]); ?>" style="display:inline">
                                            <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                                            <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this item?');">Delete</button>
                                        </form>
                                        <?php endif; ?>

                                        <?php if (!empty($module["auth_locked"])): ?>
                                        <span class="btn btn-xs btn-warning disabled" style="pointer-events:none;">Locked</span>
                                        <?php elseif ((int) $module["public"] === 2): ?>
                                        <div class="tt" style="font-size:1.5em;display:inline-block;vertical-align:middle;">
                                            <form method="post" action="<?php echo site_url("admin/appearance/menu/nopublic_false/" . (int) $module["id"]); ?>" style="display:inline">
                                                <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                                                <button type="submit" class="btn btn-link" style="padding:0;border:none;background:none;">
                                                    <span class="tt-icon tt-switch-color" style="color:rgb(0, 102, 255);"><i class="tt-switch-on"></i></span>
                                                </button>
                                            </form>
                                        </div>
                                        <?php else: ?>
                                        <div class="tt" style="font-size:1.5em;display:inline-block;vertical-align:middle;">
                                            <form method="post" action="<?php echo site_url("admin/appearance/menu/nopublic_true/" . (int) $module["id"]); ?>" style="display:inline">
                                                <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                                                <button type="submit" class="btn btn-link" style="padding:0;border:none;background:none;">
                                                    <span class="tt-icon tt-switch-color" style="color:rgb(153, 153, 153);"><i class="tt-switch-off"></i></span>
                                                </button>
                                            </form>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                    </div>
                </div>


            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="addModal" tabindex="-1" role="dialog" aria-labelledby="addModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="addModalLabel">Add New Menu Item</h4>
            </div>
            <form action="<?php echo site_url("admin/appearance/menu/new"); ?>" method="post">
                <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="new-menu-name">Name</label>
                        <input type="text" class="form-control" id="new-menu-name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="new-menu-tag">Tag (slug for URL, e.g. `contact-us`)</label>
                        <input type="text" class="form-control" id="new-menu-tag" name="tag" required>
                    </div>
                    <div class="form-group">
                        <label for="new-menu-icon">Icon Class</label>
                        <input type="text" class="form-control" id="new-menu-icon" name="icon_class" placeholder="fas fa-link">
                        <p class="help-block">Use a Font Awesome class such as <code>fas fa-link</code> or <code>fas fa-star</code>.</p>
                    </div>
                    <div class="form-group">
                        <label>Visibility</label>
                        <div class="radio">
                            <label><input type="radio" name="visibility" value="public" checked> Open to everyone</label>
                        </div>
                        <div class="radio">
                            <label><input type="radio" name="visibility" value="signed"> Logged-in users only</label>
                        </div>
                        <div class="radio">
                            <label><input type="radio" name="visibility" value="both"> Both audiences</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="create_page" value="1"> Also create a page for this menu item
                            </label>
                        </div>
                        <p class="help-block">When checked, a blank page will be created so the menu link loads actual content instead of an empty placeholder. You can edit the page content later from the Pages section or the Theme Builder.</p>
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

<div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-labelledby="editModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="editModalLabel">Edit Menu Item</h4>
            </div>
            <form action="<?php echo site_url("admin/appearance/menu/edit"); ?>" method="post">
                <input type="hidden" name="_csrf" value="<?php echo $menuCsrfToken; ?>">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="menu-name" class="control-label">Name</label>
                        <input type="text" class="form-control" id="menu-name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="menu-tag" class="control-label">Tag (slug for URL)</label>
                        <input type="text" class="form-control" id="menu-tag" name="tag" required>
                        <p class="help-block" id="menu-tag-help" style="display:none;">System menu tags are fixed because they are linked to built-in routes.</p>
                    </div>
                    <div class="form-group">
                        <label for="menu-icon-class" class="control-label">Icon Class</label>
                        <input type="text" class="form-control" id="menu-icon-class" name="icon_class" placeholder="fas fa-link">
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

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js" crossorigin="anonymous"></script>
<style>
    /* SortableJS drag states */
    .dd-item.sortable-ghost {
        opacity: 0.4;
        background: #c8ebfb;
        border: 2px dashed #337ab7;
    }
    .dd-item.sortable-chosen {
        box-shadow: 0 4px 12px rgba(0,0,0,0.25);
        background: #fff;
    }
    .dd-item.sortable-drag {
        opacity: 0.85;
        box-shadow: 0 6px 16px rgba(0,0,0,0.3);
    }
    .dd-item {
        height: auto !important;
        min-height: 54px !important;
    }
    .dd-handle {
        display: flex !important;
        align-items: center !important;
        height: auto !important;
        min-height: 54px !important;
        padding: 8px 12px !important;
        cursor: grab !important;
    }
    .dd-handle:active {
        cursor: grabbing !important;
    }
    .settings-menu__content {
        margin-left: 10px !important;
        flex-grow: 1 !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: center !important;
    }
    .settings-menu__action {
        top: 50% !important;
        transform: translateY(-50%) !important;
    }
</style>
<script>
(function () {
    if (typeof Sortable === 'undefined') {
        console.warn('SortableJS failed to load. Drag-and-drop reordering is unavailable.');
        return;
    }

    var publicMenu = document.getElementById('public_menu');
    var signedMenu = document.getElementById('signed_menu');

    function saveMenuOrder() {
        var publicOrder = [];
        var publicItems = document.querySelectorAll('#public_menu .dd-item');
        for (var i = 0; i < publicItems.length; i++) {
            publicOrder.push(publicItems[i].getAttribute('data-id'));
        }

        var signedOrder = [];
        var signedItems = document.querySelectorAll('#signed_menu .dd-item');
        for (var j = 0; j < signedItems.length; j++) {
            signedOrder.push(signedItems[j].getAttribute('data-id'));
        }

        $.ajax({
            url: '<?php echo site_url("admin/appearance/menu/save_order"); ?>',
            type: 'POST',
            dataType: 'json',
            data: {
                _csrf: '<?php echo $menuCsrfToken; ?>',
                public_order: publicOrder,
                signed_order: signedOrder
            },
            success: function (response) {
                // Remove existing alerts first to avoid stack up
                $('.alert-dismissible').remove();

                var alertHtml = '<div class="alert alert-' + (response.success ? 'success' : 'danger') + ' alert-dismissible" style="position:fixed;top:20px;right:20px;z-index:9999;">' +
                    '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                    (response.success ? 'Menu order saved successfully!' : 'Failed to save menu order.') +
                    '</div>';
                $('body').append(alertHtml);
                setTimeout(function () { $('.alert-dismissible').fadeOut(); }, 3000);
            },
            error: function () {
                $('.alert-dismissible').remove();

                var alertHtml = '<div class="alert alert-danger alert-dismissible" style="position:fixed;top:20px;right:20px;z-index:9999;">' +
                    '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                    'Failed to save menu order. Please try again.' +
                    '</div>';
                $('body').append(alertHtml);
                setTimeout(function () { $('.alert-dismissible').fadeOut(); }, 5000);
            }
        });
    }

    var sharedOpts = {
        animation: 200,
        handle: '.dd-handle',
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        dragClass: 'sortable-drag',
        onEnd: function () {
            saveMenuOrder();
        }
    };

    if (publicMenu) {
        new Sortable(publicMenu, sharedOpts);
    }

    if (signedMenu) {
        new Sortable(signedMenu, sharedOpts);
    }

    // Edit modal data-binding
    $('#editModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget);
        var modal = $(this);
        var tagLocked = String(button.data('tag-locked')) === '1';

        modal.find('.modal-title').text('Edit Menu Item: ' + button.data('name'));
        modal.find('#menu-name').val(button.data('name'));
        modal.find('#menu-tag').val(button.data('tag')).prop('readonly', tagLocked);
        modal.find('#menu-icon-class').val(button.data('icon-class'));
        modal.find('#menu-id').val(button.data('id'));
        modal.find('#menu-tag-help').toggle(tagLocked);
    });
})();
</script>
