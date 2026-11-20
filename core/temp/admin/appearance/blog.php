<?php if (route(3) == "ai"): ?>
    <?php include __DIR__ . '/blog-ai.php'; ?>
<?php elseif (route(3) == "categories"): ?>
    <div class="col-md-9">
        <?php if ($success): ?>
            <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
        <ul class="nav nav-tabs">
            <li class="p-b"><a href="<?php echo site_url('admin/appearance/blog'); ?>">Blog Posts</a></li>
            <li class="p-b active"><a href="<?php echo site_url('admin/appearance/blog/categories'); ?>">Categories</a></li>
            <li class="p-b"><a href="<?php echo site_url('admin/appearance/blog/ai'); ?>"><i class="fa fa-magic"></i> AI Auto Blog</a></li>
        </ul>
        <div class="panel panel-default">
            <div class="panel-body">
                <form action="<?php echo site_url('admin/appearance/blog/categories') ?>" method="post">
                    <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                    <div class="form-group">
                        <label for="name" class="control-label">Category Name</label>
                        <input type="text" class="form-control" name="name">
                    </div>
                    <button type="submit" class="btn btn-primary">Create Category</button>
                </form>
            </div>
        </div>
        <table class="table">
            <thead>
            <tr>
                <th>Category Name</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($categories as $category): ?>
                <tr>
                    <td><?php echo htmlspecialchars($category["name"], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="service-block__action">
                        <div class="dropdown pull-right">
                            <form action="<?php echo site_url('admin/appearance/blog/categories/delete/' . (int)$category["id"]) ?>" method="post" style="display:inline;">
                                <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                                <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this category?');">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php elseif (!route(4)): ?>
    <div class="col-md-9">
        <?php if ($success): ?>
            <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
        <ul class="nav nav-tabs">
            <li class="p-b active"><a href="<?php echo site_url('admin/appearance/blog'); ?>">Blog Posts</a></li>
            <li class="p-b"><a href="<?php echo site_url('admin/appearance/blog/categories'); ?>">Categories</a></li>
            <li class="p-b"><a href="<?php echo site_url('admin/appearance/blog/ai'); ?>"><i class="fa fa-magic"></i> AI Auto Blog</a></li>
            <li class="p-b pull-right">
                <button class="btn btn-primary" onclick="showMe('gizlebeni');">
                    <i class="fa fa-plus"></i> Create New Blog Post
                </button>
            </li>
        </ul>

        <div class="panel panel-default" id="gizlebeni" style="display: none; margin-top: 20px; border-top: 3px solid #337ab7;">
            <div class="panel-heading">
                <h3 class="panel-title">Create New Blog Post</h3>
            </div>
            <div class="panel-body">
                <form action="<?php echo site_url('admin/appearance/blog') ?>" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                    <div class="row">
                        <div class="col-md-8">
                            <div class="panel panel-default">
                                <div class="panel-heading">Featured Image</div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <input type="file" name="logo" id="preferenceLogo" class="form-control">
                                        <p class="help-block">Recommended: 800 x 450px</p>
                                    </div>
                                </div>
                            </div>

                            <div class="panel panel-default">
                                <div class="panel-heading">SEO Settings</div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label for="meta_title" class="control-label">Meta Title</label>
                                        <input type="text" class="form-control" name="meta_title">
                                    </div>
                                    <div class="form-group">
                                        <label for="meta_description" class="control-label">Meta Description</label>
                                        <textarea class="form-control" name="meta_description" rows="3"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="meta_keywords" class="control-label">Meta Keywords</label>
                                        <input type="text" class="form-control" name="meta_keywords">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="" class="control-label">Blog Name</label>
                                <input type="text" class="form-control" name="name" placeholder="Enter blog title">
                            </div>
                            <div class="form-group">
                                <label class="control-label">Blog Content</label>
                                <textarea class="form-control" id="summernote" rows="10" name="content" placeholder="Write your content here..."></textarea>
                            </div>

                            <div class="faq-section" style="margin-top: 20px; border: 1px solid #ddd; padding: 15px; border-radius: 4px;">
                                <h4 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px;">Frequently Asked Questions (FAQs)</h4>
                                <div class="faq-container">
                                    <!-- Dynamic FAQs will appear here -->
                                </div>
                                <button type="button" class="btn btn-info btn-sm add-faq-btn"><i class="fa fa-plus"></i> Add FAQ</button>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="panel panel-default">
                                <div class="panel-heading">Publishing</div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label for="status" class="control-label">Status</label>
                                        <select class="form-control" name="status" id="status">
                                            <option value="published">Published</option>
                                            <option value="draft">Draft</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="categories" class="control-label">Categories</label>
                                        <div style="max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; border-radius: 4px;">
                                            <?php foreach($all_categories as $category): ?>
                                                <div class="checkbox">
                                                    <label>
                                                        <input type="checkbox" name="categories[]" value="<?php echo (int)$category['id']; ?>">
                                                        <?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-block">Publish</button>
                                </div>
                            </div>

                        </div>
                    </div>
                </form>
            </div>
        </div>

        <table class="table table-striped" style="margin-top: 20px;">
            <thead>
            <tr>
                <th>Blog Name</th>
                <th>Status</th>
                <th>Release date</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($postList as $post): ?>
                <tr>
                    <td>
                        <?php echo htmlspecialchars((string) $post["blog_title"], ENT_QUOTES, 'UTF-8'); ?> <?php if ($post['blog_status'] === 'published'): ?><a
                                href="<?php echo site_url('blog/' . htmlspecialchars((string) $post["url"], ENT_QUOTES, 'UTF-8')); ?>"
                                class="order-link" target="_blank">
                            <span class="fa fa-external-link"></span>
                        </a>
                        <?php endif; ?>
                        <?php if (in_array((int) $post["id"], $aiPostIds ?? [], true)): ?>
                            <span class="label label-info" title="Written by AI Auto Blog">AI</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="label label-<?php echo $post['blog_status'] == 'published' ? 'success' : 'warning'; ?>">
                            <?php echo ucfirst($post['blog_status']); ?>
                        </span>
                    </td>
                    <td>
                        <?php echo htmlspecialchars((string) $post["blog_created"], ENT_QUOTES, 'UTF-8'); ?>
                    </td>
                    <td class="service-block__action">
                        <div class="dropdown pull-right">
                            <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret"
                                    data-toggle="dropdown">Actions <span class="caret"></span></button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a href="<?php echo site_url('admin/appearance/blog/edit/' . (int)$post["id"]) ?>">Edit</a>
                                </li>
                                <li>
                                    <form action="<?php echo site_url('admin/appearance/blog/delete/' . (int)$post["id"]) ?>" method="post" style="display:inline;">
                                        <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                                        <button type="submit" class="btn btn-link btn-xs" style="padding: 3px 20px; color: #333; text-decoration: none;" onclick="return confirm('Are you sure you want to delete this post?');">Delete</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <nav>
            <ul class="pagination">
                <?php for ($i = 1; $i <= ceil($total / $perPage); $i++): ?>
                    <li class="<?php if ($page == $i) echo 'active'; ?>"><a href="<?php echo site_url('admin/appearance/blog?page=' . $i); ?>"><?php echo $i; ?></a></li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>
    <script type="text/javascript">
        function showMe(blockId) {
            if (document.getElementById(blockId).style.display == 'none') {
                $(document.getElementById(blockId)).slideDown();
            } else {
                $(document.getElementById(blockId)).slideUp();
            }
        }
    </script>
<?php elseif (route(3) == "edit"): ?>
    <div class="col-md-9">
        <?php if ($success): ?>
            <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>
        <div class="panel panel-default" style="border-top: 3px solid #337ab7;">
            <div class="panel-heading">
                <h3 class="panel-title">Edit Blog Post</h3>
            </div>
            <div class="panel-body">
                <form action="<?php echo site_url('admin/appearance/blog/edit/' . route(4)) ?>" method="post"
                      enctype="multipart/form-data">
                    <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                    <div class="row">
                        <div class="col-md-8">
                            <div class="panel panel-default">
                                <div class="panel-heading">Featured Image</div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <input type="file" name="logo" id="preferenceLogo" class="form-control">
                                        <p class="help-block">Recommended: 800 x 450px</p>
                                    </div>
                                    <?php if ($post["blog_image"]): ?>
                                        <div class="setting-block__image" style="margin-top: 10px; position: relative;">
                                            <img class="img-thumbnail" src="<?php echo htmlspecialchars((string) $post["blog_image"], ENT_QUOTES, 'UTF-8'); ?>" style="max-width: 200px;">
                                            <div class="setting-block__image-remove" style="position: absolute; top: 5px; right: 5px;">
                                                <a href="#" class="btn btn-danger btn-xs" data-toggle="modal" data-target="#confirmChange"
                                                   data-href="<?php echo site_url("admin/appearance/blog/delete-image/" . (int)$post['id']) ?>"><i class="fa fa-times"></i></a>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="panel panel-default">
                                <div class="panel-heading">SEO Settings</div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label for="meta_title" class="control-label">Meta Title</label>
                                        <input type="text" class="form-control" name="meta_title" value="<?php echo htmlspecialchars((string) $post['meta_title'], ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="meta_description" class="control-label">Meta Description</label>
                                        <textarea class="form-control" name="meta_description" rows="3"><?php echo htmlspecialchars((string) $post['meta_description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="meta_keywords" class="control-label">Meta Keywords</label>
                                        <input type="text" class="form-control" name="meta_keywords" value="<?php echo htmlspecialchars((string) $post['meta_keywords'], ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group ">
                                <label for="" class="control-label">Blog Name</label>
                                <input type="text" class="form-control" name="name"
                                       value="<?php echo htmlspecialchars((string) $post["blog_title"], ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="form-group">
                                <label class="control-label">Blog Content</label>
                                <textarea class="form-control" id="summernote" rows="10" name="content"
                                          placeholder=""><?php echo htmlspecialchars((string) $post["blog_content"], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>

                            <div class="faq-section" style="margin-top: 20px; border: 1px solid #ddd; padding: 15px; border-radius: 4px;">
                                <h4 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px;">Frequently Asked Questions (FAQs)</h4>
                                <div class="faq-container">
                                    <?php
                                    $faqs = !empty($post['faqs']) ? json_decode($post['faqs'], true) : [];
                                    if ($faqs && is_array($faqs)):
                                        foreach ($faqs as $faq):
                                    ?>
                                    <div class="faq-item row" style="margin-bottom: 10px;">
                                        <div class="col-md-5">
                                            <input type="text" class="form-control" name="faq_question[]" placeholder="Question" value="<?php echo htmlspecialchars($faq['question'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <textarea class="form-control" name="faq_answer[]" placeholder="Answer" rows="1"><?php echo htmlspecialchars($faq['answer'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="col-md-1">
                                            <button type="button" class="btn btn-danger btn-sm remove-faq"><i class="fa fa-times"></i></button>
                                        </div>
                                    </div>
                                    <?php endforeach; endif; ?>
                                </div>
                                <button type="button" class="btn btn-info btn-sm add-faq-btn"><i class="fa fa-plus"></i> Add FAQ</button>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="panel panel-default">
                                <div class="panel-heading">Publishing</div>
                                <div class="panel-body">
                                    <div class="form-group">
                                        <label for="status" class="control-label">Status</label>
                                        <select class="form-control" name="status" id="status">
                                            <option value="published" <?php if ($post['blog_status'] == 'published') echo 'selected'; ?>>Published</option>
                                            <option value="draft" <?php if ($post['blog_status'] == 'draft') echo 'selected'; ?>>Draft</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="categories" class="control-label">Categories</label>
                                        <div style="max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; border-radius: 4px;">
                                            <?php foreach($all_categories as $category): ?>
                                                <div class="checkbox">
                                                    <label>
                                                        <input type="checkbox" name="categories[]" value="<?php echo (int)$category['id']; ?>" <?php if(in_array($category['id'], $post_categories)) echo 'checked'; ?>>
                                                        <?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-block">Update</button>
                                    <a href="<?php echo site_url('admin/appearance/blog'); ?>" class="btn btn-default btn-block">Back</a>
                                </div>
                            </div>

                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal fade" id="confirmChange" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                <h4 class="modal-title" id="myModalLabel">Confirm Action</h4>
            </div>
            <div class="modal-body">
                Are you sure you want to delete this image?
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
                <form id="deleteImageForm" method="post" style="display:inline;">
                    <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                    <button type="submit" id="confirmYes" class="btn btn-primary">Yes</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Wire delete-image modal to use POST form with CSRF
    $(document).ready(function() {
        $('#confirmChange').on('show.bs.modal', function(e) {
            var href = $(e.relatedTarget).data('href');
            $('#deleteImageForm').attr('action', href);
        });
    });

    $(document).ready(function() {
        $(document).on('click', '.add-faq-btn', function() {
            var html = `
                <div class="faq-item row" style="margin-bottom: 10px;">
                    <div class="col-md-5">
                        <input type="text" class="form-control" name="faq_question[]" placeholder="Question">
                    </div>
                    <div class="col-md-6">
                        <textarea class="form-control" name="faq_answer[]" placeholder="Answer" rows="1"></textarea>
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-danger btn-sm remove-faq"><i class="fa fa-times"></i></button>
                    </div>
                </div>`;
            $(this).closest('.faq-section').find('.faq-container').append(html);
        });

        $(document).on('click', '.remove-faq', function() {
            $(this).closest('.faq-item').remove();
        });

        // Meta Keywords Logic
        $('input[name="meta_keywords"]').each(function() {
            var $input = $(this);
            var $display = $('<div class="form-control meta-keywords-display" style="height:auto; min-height: 34px; cursor: text; padding-bottom: 0;"></div>');
            $input.hide().after($display);

            function updateDisplay() {
                var val = $input.val();
                if (!val) {
                    $display.html('<span style="color:#999; opacity:0.5;">Enter keywords separated by comma</span>');
                    return;
                }
                var tags = val.split(',').filter(function(item) { return item.trim() !== ''; });
                $display.empty();
                tags.forEach(function(tag, index) {
                    var chip = $('<span class="label label-default">').css({
                        display: 'inline-block', margin: '0 5px 5px 0', padding: '5px 10px'
                    }).text(tag.trim() + ' ');
                    $('<i class="fa fa-times remove-tag">').attr('data-index', index)
                        .css('cursor', 'pointer').appendTo(chip);
                    $display.append(chip);
                });
            }

            $display.on('click', '.remove-tag', function(e) {
                e.stopPropagation(); // Prevent opening the input
                var index = $(this).data('index');
                var val = $input.val();
                var tags = val.split(',').filter(function(item) { return item.trim() !== ''; });
                tags.splice(index, 1);
                $input.val(tags.join(','));
                updateDisplay();
            });

            $display.on('click', function(e) {
                if ($(e.target).hasClass('remove-tag')) return;
                $display.hide();
                $input.show().focus();
            });

            $input.on('blur', function() {
                $input.hide();
                updateDisplay();
                $display.show();
            });

            // Initial update
            updateDisplay();
        });
    });
</script>