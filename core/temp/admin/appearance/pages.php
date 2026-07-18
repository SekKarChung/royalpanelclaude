<?php if( !route(4) ): ?>
<div class="col-md-8">
    <!-- Frontend Pages Dashboard -->
    <div class="panel panel-default">
        <div class="panel-heading" style="display: flex; justify-content: space-between; align-items: center;">
            <h3 class="panel-title" style="margin: 0; font-weight: bold;">Frontend Pages</h3>
            <button type="button" class="btn btn-success btn-xs" data-toggle="modal" data-target="#addPageModal"><i class="fa fa-plus"></i> Create Custom Page</button>
        </div>
        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Page Name</th>
                            <th>Slug / Route</th>
                            <th>Type</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $systemSlugs = [
                            "dashboard", "neworder", "massorder", "login", "signup", "services",
                            "orders", "tickets", "blog", "blogpost", "terms", "faq", "addfunds",
                            "affiliates", "api", "subscriptions", "child-panels", "kupon",
                            "dripfeeds", "refill", "resetpassword", "transferfunds", "verify",
                            "viewticket", "account", "updates", "completed-orders",
                            "header", "footer", "custom", "404"
                        ];
                        foreach ($pageList as $p):
                            $isSystem = in_array($p['page_get'], $systemSlugs, true);
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($p['page_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                            <td><code>/<?php echo htmlspecialchars($p['page_get'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                            <td>
                                <?php if ($isSystem): ?>
                                    <span class="label label-info">System Page</span>
                                <?php else: ?>
                                    <span class="label label-warning">Custom Page</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="<?php echo site_url('admin/appearance/themes/' . htmlspecialchars(isset($settings['site_theme']) ? $settings['site_theme'] : 'Perfect', ENT_QUOTES, 'UTF-8') . '/builder?page=' . urlencode($p['page_get'])); ?>" class="btn btn-default btn-xs" target="_blank">
                                    <i class="fa fa-paint-brush"></i> Customize in Builder
                                </a>
                                <?php if (!$isSystem): ?>
                                    <form action="<?php echo site_url('admin/appearance/pages/delete_page/' . $p['page_get']); ?>" method="post" style="display:inline;">
                                        <input type="hidden" name="_csrf" value="<?php echo $pagesCsrfToken; ?>">
                                        <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this custom page? This will also remove associated menu items and builder layouts.');">
                                            <i class="fa fa-trash"></i> Delete
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Create Custom Page Modal -->
    <div class="modal fade" id="addPageModal" tabindex="-1" role="dialog" aria-labelledby="addPageModalLabel">
      <div class="modal-dialog" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="addPageModalLabel">Create Custom Page</h4>
          </div>
          <form action="<?php echo site_url('admin/appearance/pages/new_page'); ?>" method="post">
            <input type="hidden" name="_csrf" value="<?php echo $pagesCsrfToken; ?>">
            <div class="modal-body">
              <div class="form-group">
                <label for="page-name">Page Name</label>
                <input type="text" class="form-control" id="page-name" name="name" placeholder="e.g., About Us" required>
              </div>
              <div class="form-group">
                <label for="page-slug">Page Slug / URL Path</label>
                <input type="text" class="form-control" id="page-slug" name="slug" placeholder="e.g., about" required>
                <p class="help-block">Only lowercase letters, numbers, hyphens, and underscores are allowed. No spaces.</p>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
              <button type="submit" class="btn btn-primary">Create Page</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var pageNameInput = document.getElementById('page-name');
        var pageSlugInput = document.getElementById('page-slug');
        if (pageNameInput && pageSlugInput) {
            pageNameInput.addEventListener('input', function() {
                var name = pageNameInput.value;
                var slug = name.toLowerCase()
                               .replace(/[^a-z0-9\s-_]/g, '')
                               .replace(/\s+/g, '-')
                               .replace(/-+/g, '-');
                pageSlugInput.value = slug;
            });
        }
    });
    </script>
</div>
<?php endif; ?>
