<?php
/** AI Auto Blog admin page. Data comes from aiBlogAdminHandle() as $aiBlog. */
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
$aiUrl = site_url("admin/appearance/blog/ai");
$catalog = $aiBlog["catalog"];
$editProvider = $aiBlog["editProvider"];
$editCampaign = $aiBlog["editCampaign"];
$providerNames = [];
foreach ($aiBlog["providers"] as $providerRow) {
    $providerNames[(int) $providerRow["id"]] = $providerRow["label"];
}
$campaignDefaults = [
    "id" => 0, "name" => "", "status" => "active", "text_provider_id" => 0, "image_provider_id" => 0, "niche" => "", "topics" => "",
    "keywords" => "", "language" => "English", "tone" => "Friendly and professional", "word_count" => 1000, "faq_count" => 4,
    "featured_image" => 1, "inline_images" => 0, "image_style" => "", "category_ids" => "", "publish_status" => "published",
    "custom_instructions" => "", "frequency" => "daily", "run_time" => "09:00", "weekdays" => "1", "month_day" => 1, "interval_hours" => 72,
];
$c = $editCampaign ? array_merge($campaignDefaults, $editCampaign) : $campaignDefaults;
$cWeekdays = array_map("intval", explode(",", (string) $c["weekdays"]));
$cCategories = array_map("intval", array_filter(explode(",", (string) $c["category_ids"])));
$cIntervalDays = (int) $c["interval_hours"] % 24 === 0;
$p = $editProvider ?: ["id" => 0, "label" => "", "provider" => "openai", "base_url" => "", "text_model" => "", "image_model" => "", "status" => 1];
$textProviders = array_filter($aiBlog["providers"], static fn($row) => (int) $row["status"] === 1 && trim((string) $row["text_model"]) !== "");
$imageProviders = array_filter($aiBlog["providers"], static fn($row) => (int) $row["status"] === 1 && trim((string) $row["image_model"]) !== "");
?>
<div class="col-md-9">
    <?php if ($success): ?>
        <div class="alert alert-success" style="word-break: break-word;"><?php echo $successText; ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger" style="word-break: break-word;"><?php echo $errorText; ?></div>
    <?php endif; ?>
    <ul class="nav nav-tabs">
        <li class="p-b"><a href="<?php echo site_url('admin/appearance/blog'); ?>">Blog Posts</a></li>
        <li class="p-b"><a href="<?php echo site_url('admin/appearance/blog/categories'); ?>">Categories</a></li>
        <li class="p-b active"><a href="<?php echo $aiUrl; ?>"><i class="fa fa-magic"></i> AI Auto Blog</a></li>
    </ul>

<?php if (!$aiBlog["installed"]): ?>
    <div class="alert alert-warning" style="margin-top: 20px;">
        <strong>One-time setup needed.</strong> The AI Auto Blog database tables are not installed yet. Run this on the server, then reload the page:
        <pre style="margin-top: 10px;">php core/module/admin/migrations/run_migration_cli.php --apply --only=20261202_ai_blog.php</pre>
    </div>
<?php else: ?>

    <p class="text-muted" style="margin-top: 15px;">
        Connect one or more AI models, then create schedules. Each schedule writes a full post (title, article, SEO fields, FAQs, images) and publishes it automatically.
        Server time is <strong><?php echo date("D, d M Y H:i"); ?></strong> (<?php echo $e(date_default_timezone_get()); ?>); all schedule times use it.
        Scheduled posts need the cron manager to be running.
    </p>

    <!-- ── Model connections ─────────────────────────────────────────── -->
    <div class="panel panel-default">
        <div class="panel-heading">
            <strong>1. AI models</strong>
            <button type="button" class="btn btn-primary btn-xs pull-right" onclick="$('#aiProviderForm').slideToggle();"><i class="fa fa-plus"></i> Add model connection</button>
        </div>
        <div class="panel-body" id="aiProviderForm" style="<?php echo $editProvider ? "" : "display:none;"; ?> border-bottom: 1px solid #ddd;">
            <form action="<?php echo $aiUrl; ?>" method="post" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                <input type="hidden" name="ai_action" value="save_provider">
                <input type="hidden" name="id" value="<?php echo (int) $p["id"]; ?>">
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label class="control-label">Provider</label>
                        <select class="form-control" name="provider" id="aiProviderType">
                            <?php foreach ($catalog as $key => $info): ?>
                                <option value="<?php echo $e($key); ?>" data-base="<?php echo $e($info["base_url"]); ?>" data-text="<?php echo $e($info["text_model"]); ?>" data-image="<?php echo $e($info["image_model"]); ?>" data-images="<?php echo $info["images"] ? 1 : 0; ?>" <?php if ($p["provider"] === $key) echo "selected"; ?>><?php echo $e($info["name"]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label class="control-label">Name (your label)</label>
                        <input type="text" class="form-control" name="label" maxlength="100" value="<?php echo $e($p["label"]); ?>" placeholder="e.g. OpenAI main">
                    </div>
                    <div class="col-md-4 form-group">
                        <label class="control-label">API key</label>
                        <input type="password" class="form-control" name="api_key" autocomplete="new-password" placeholder="<?php echo $editProvider ? "Leave blank to keep the saved key" : "Paste the API key"; ?>">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label class="control-label">Text model ID</label>
                        <input type="text" class="form-control" name="text_model" id="aiTextModel" maxlength="120" value="<?php echo $e($p["text_model"]); ?>">
                        <p class="help-block">Writes the article. Leave blank for an image-only connection.</p>
                    </div>
                    <div class="col-md-4 form-group">
                        <label class="control-label">Image model ID</label>
                        <input type="text" class="form-control" name="image_model" id="aiImageModel" maxlength="120" value="<?php echo $e($p["image_model"]); ?>">
                        <p class="help-block" id="aiImageHelp">Makes the cover and in-article images. Optional.</p>
                    </div>
                    <div class="col-md-4 form-group">
                        <label class="control-label">API URL</label>
                        <input type="text" class="form-control" name="base_url" id="aiBaseUrl" maxlength="255" value="<?php echo $e($p["base_url"]); ?>">
                        <p class="help-block">Leave blank for the provider default. Required for Custom.</p>
                    </div>
                </div>
                <div class="checkbox" style="margin-top: 0;">
                    <label><input type="checkbox" name="status" value="1" <?php if ((int) $p["status"] === 1) echo "checked"; ?>> Enabled</label>
                </div>
                <button type="submit" class="btn btn-primary"><?php echo $editProvider ? "Update connection" : "Save connection"; ?></button>
                <?php if ($editProvider): ?><a href="<?php echo $aiUrl; ?>" class="btn btn-default">Cancel</a><?php endif; ?>
                <span class="text-muted" style="margin-left: 10px;">Model names change often. After saving, use <strong>Test</strong> to see the model IDs your key can use.</span>
            </form>
        </div>
        <table class="table" style="margin-bottom: 0;">
            <thead><tr><th>Name</th><th>Provider</th><th>Text model</th><th>Image model</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$aiBlog["providers"]): ?>
                <tr><td colspan="6" class="text-muted">No models connected yet. Add one to start.</td></tr>
            <?php endif; ?>
            <?php foreach ($aiBlog["providers"] as $row): ?>
                <tr>
                    <td><?php echo $e($row["label"]); ?></td>
                    <td><?php echo $e($catalog[$row["provider"]]["name"] ?? $row["provider"]); ?></td>
                    <td><?php echo $row["text_model"] !== "" && $row["text_model"] !== null ? "<code>" . $e($row["text_model"]) . "</code>" : "-"; ?></td>
                    <td><?php echo $row["image_model"] !== "" && $row["image_model"] !== null ? "<code>" . $e($row["image_model"]) . "</code>" : "-"; ?></td>
                    <td><span class="label label-<?php echo (int) $row["status"] === 1 ? "success" : "default"; ?>"><?php echo (int) $row["status"] === 1 ? "Enabled" : "Disabled"; ?></span></td>
                    <td class="text-right" style="white-space: nowrap;">
                        <form action="<?php echo $aiUrl; ?>" method="post" style="display:inline;">
                            <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                            <input type="hidden" name="id" value="<?php echo (int) $row["id"]; ?>">
                            <button type="submit" name="ai_action" value="test_provider" class="btn btn-default btn-xs">Test</button>
                            <a href="<?php echo $aiUrl . "?edit_provider=" . (int) $row["id"]; ?>" class="btn btn-default btn-xs">Edit</a>
                            <button type="submit" name="ai_action" value="delete_provider" class="btn btn-danger btn-xs" onclick="return confirm('Delete this model connection?');">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- ── Schedules ─────────────────────────────────────────────────── -->
    <div class="panel panel-default">
        <div class="panel-heading">
            <strong>2. Auto-post schedules</strong>
            <?php if ($textProviders): ?>
                <button type="button" class="btn btn-primary btn-xs pull-right" onclick="$('#aiCampaignForm').slideToggle();"><i class="fa fa-plus"></i> New schedule</button>
            <?php endif; ?>
        </div>
        <?php if (!$textProviders): ?>
            <div class="panel-body text-muted">Add a model connection with a text model first.</div>
        <?php else: ?>
        <div class="panel-body" id="aiCampaignForm" style="<?php echo $editCampaign ? "" : "display:none;"; ?> border-bottom: 1px solid #ddd;">
            <form action="<?php echo $aiUrl; ?>" method="post">
                <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                <input type="hidden" name="ai_action" value="save_campaign">
                <input type="hidden" name="id" value="<?php echo (int) $c["id"]; ?>">

                <h4 style="margin-top: 0;">What to write about</h4>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label class="control-label">Schedule name</label>
                        <input type="text" class="form-control" name="name" maxlength="150" required value="<?php echo $e($c["name"]); ?>" placeholder="e.g. Instagram growth tips">
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="control-label">Subject area</label>
                        <input type="text" class="form-control" name="niche" maxlength="255" value="<?php echo $e($c["niche"]); ?>" placeholder="e.g. social media marketing for small businesses">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label class="control-label">Topic list (one per line, optional)</label>
                        <textarea class="form-control" name="topics" rows="5" placeholder="How to get more TikTok views&#10;Best time to post on Instagram"><?php echo $e($c["topics"]); ?></textarea>
                        <p class="help-block">Used in order, one per post<?php if ($editCampaign): ?> (<?php echo (int) $editCampaign["topic_cursor"]; ?> used so far)<?php endif; ?>. When the list runs out, or if you leave it empty, the AI picks new topics inside the subject area and avoids titles already on the blog.</p>
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="control-label">Keywords (comma separated, optional)</label>
                        <textarea class="form-control" name="keywords" rows="5" placeholder="smm panel, buy instagram followers, tiktok growth"><?php echo $e($c["keywords"]); ?></textarea>
                        <p class="help-block">Worked into every post naturally.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label class="control-label">Extra instructions (optional)</label>
                    <textarea class="form-control" name="custom_instructions" rows="2" placeholder="e.g. Mention our services page at /services once. Do not name competitors."><?php echo $e($c["custom_instructions"]); ?></textarea>
                </div>

                <h4>Writing</h4>
                <div class="row">
                    <div class="col-md-3 form-group">
                        <label class="control-label">Writing model</label>
                        <select class="form-control" name="text_provider_id" required>
                            <?php foreach ($textProviders as $row): ?>
                                <option value="<?php echo (int) $row["id"]; ?>" <?php if ((int) $c["text_provider_id"] === (int) $row["id"]) echo "selected"; ?>><?php echo $e($row["label"] . " - " . $row["text_model"]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">Language</label>
                        <input type="text" class="form-control" name="language" maxlength="60" value="<?php echo $e($c["language"]); ?>">
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">Tone</label>
                        <input type="text" class="form-control" name="tone" maxlength="60" value="<?php echo $e($c["tone"]); ?>">
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">Length (words)</label>
                        <input type="number" class="form-control" name="word_count" min="300" max="3000" step="50" value="<?php echo (int) $c["word_count"]; ?>">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-3 form-group">
                        <label class="control-label">FAQs per post</label>
                        <input type="number" class="form-control" name="faq_count" min="0" max="10" value="<?php echo (int) $c["faq_count"]; ?>">
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">After generating</label>
                        <select class="form-control" name="publish_status">
                            <option value="published" <?php if ($c["publish_status"] === "published") echo "selected"; ?>>Publish immediately</option>
                            <option value="draft" <?php if ($c["publish_status"] === "draft") echo "selected"; ?>>Save as draft for review</option>
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="control-label">Categories</label>
                        <div style="max-height: 74px; overflow-y: auto; border: 1px solid #ccc; padding: 4px 10px; border-radius: 4px;">
                            <?php if (!$aiBlog["categories"]): ?><span class="text-muted">No categories yet.</span><?php endif; ?>
                            <?php foreach ($aiBlog["categories"] as $category): ?>
                                <label class="checkbox-inline" style="margin-left: 0; margin-right: 10px;">
                                    <input type="checkbox" name="categories[]" value="<?php echo (int) $category["id"]; ?>" <?php if (in_array((int) $category["id"], $cCategories, true)) echo "checked"; ?>> <?php echo $e($category["name"]); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <h4>Images</h4>
                <div class="row">
                    <div class="col-md-3 form-group">
                        <label class="control-label">Image model</label>
                        <select class="form-control" name="image_provider_id">
                            <option value="0">No images</option>
                            <?php foreach ($imageProviders as $row): ?>
                                <option value="<?php echo (int) $row["id"]; ?>" <?php if ((int) $c["image_provider_id"] === (int) $row["id"]) echo "selected"; ?>><?php echo $e($row["label"] . " - " . $row["image_model"]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">Cover image</label>
                        <select class="form-control" name="featured_image">
                            <option value="1" <?php if ((int) $c["featured_image"] === 1) echo "selected"; ?>>Yes</option>
                            <option value="0" <?php if ((int) $c["featured_image"] === 0) echo "selected"; ?>>No</option>
                        </select>
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">Images inside the article</label>
                        <select class="form-control" name="inline_images">
                            <?php for ($n = 0; $n <= 3; $n++): ?>
                                <option value="<?php echo $n; ?>" <?php if ((int) $c["inline_images"] === $n) echo "selected"; ?>><?php echo $n; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-3 form-group">
                        <label class="control-label">Image style (optional)</label>
                        <input type="text" class="form-control" name="image_style" maxlength="255" value="<?php echo $e($c["image_style"]); ?>" placeholder="e.g. flat vector, purple brand colours">
                    </div>
                </div>

                <h4>When to post</h4>
                <div class="row">
                    <div class="col-md-3 form-group">
                        <label class="control-label">Frequency</label>
                        <select class="form-control" name="frequency" id="aiFrequency">
                            <option value="daily" <?php if ($c["frequency"] === "daily") echo "selected"; ?>>Every day</option>
                            <option value="weekly" <?php if ($c["frequency"] === "weekly") echo "selected"; ?>>Every week</option>
                            <option value="monthly" <?php if ($c["frequency"] === "monthly") echo "selected"; ?>>Every month</option>
                            <option value="custom" <?php if ($c["frequency"] === "custom") echo "selected"; ?>>Custom interval</option>
                        </select>
                    </div>
                    <div class="col-md-2 form-group">
                        <label class="control-label">Time</label>
                        <input type="time" class="form-control" name="run_time" value="<?php echo $e($c["run_time"]); ?>" required>
                    </div>
                    <div class="col-md-7 form-group ai-freq ai-freq-weekly">
                        <label class="control-label">On these days</label>
                        <div>
                            <?php foreach (["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"] as $dayNumber => $dayName): ?>
                                <label class="checkbox-inline"><input type="checkbox" name="weekdays[]" value="<?php echo $dayNumber; ?>" <?php if (in_array($dayNumber, $cWeekdays, true)) echo "checked"; ?>> <?php echo $dayName; ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="col-md-3 form-group ai-freq ai-freq-monthly">
                        <label class="control-label">Day of month (1-28)</label>
                        <input type="number" class="form-control" name="month_day" min="1" max="28" value="<?php echo (int) $c["month_day"]; ?>">
                    </div>
                    <div class="col-md-5 form-group ai-freq ai-freq-custom">
                        <label class="control-label">Repeat every</label>
                        <div class="row">
                            <div class="col-xs-6"><input type="number" class="form-control" name="interval_value" min="1" max="365" value="<?php echo $cIntervalDays ? (int) $c["interval_hours"] / 24 : (int) $c["interval_hours"]; ?>"></div>
                            <div class="col-xs-6">
                                <select class="form-control" name="interval_unit">
                                    <option value="days" <?php if ($cIntervalDays) echo "selected"; ?>>days</option>
                                    <option value="hours" <?php if (!$cIntervalDays) echo "selected"; ?>>hours</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-3 form-group">
                        <label class="control-label">Status</label>
                        <select class="form-control" name="status">
                            <option value="active" <?php if ($c["status"] === "active") echo "selected"; ?>>Active</option>
                            <option value="paused" <?php if ($c["status"] === "paused") echo "selected"; ?>>Paused</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><?php echo $editCampaign ? "Update schedule" : "Create schedule"; ?></button>
                <?php if ($editCampaign): ?><a href="<?php echo $aiUrl; ?>" class="btn btn-default">Cancel</a><?php endif; ?>
            </form>
        </div>
        <table class="table" style="margin-bottom: 0;">
            <thead><tr><th>Schedule</th><th>Models</th><th>When</th><th>Next post</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$aiBlog["campaigns"]): ?>
                <tr><td colspan="6" class="text-muted">No schedules yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($aiBlog["campaigns"] as $row): ?>
                <tr>
                    <td>
                        <strong><?php echo $e($row["name"]); ?></strong><br>
                        <small class="text-muted"><?php echo $e($row["niche"] !== "" && $row["niche"] !== null ? $row["niche"] : "Topic list"); ?> &middot; <?php echo $row["publish_status"] === "draft" ? "saves drafts" : "auto-publishes"; ?></small>
                    </td>
                    <td>
                        <small><?php echo $e($providerNames[(int) $row["text_provider_id"]] ?? "missing"); ?><?php if (!empty($row["image_provider_id"])): ?><br>+ <?php echo $e($providerNames[(int) $row["image_provider_id"]] ?? "missing"); ?> (images)<?php endif; ?></small>
                    </td>
                    <td><small><?php echo $e(aiBlogDescribeSchedule($row)); ?></small></td>
                    <td><small><?php echo $row["status"] === "active" && (int) $row["next_run_at"] > 0 ? $e(date("D, d M H:i", (int) $row["next_run_at"])) : "-"; ?></small></td>
                    <td>
                        <span class="label label-<?php echo $row["status"] === "active" ? "success" : "warning"; ?>"><?php echo $row["status"] === "active" ? "Active" : "Paused"; ?></span>
                        <?php if ((int) $row["fail_count"] > 0): ?><br><small class="text-danger"><?php echo (int) $row["fail_count"]; ?> failed in a row</small><?php endif; ?>
                    </td>
                    <td class="text-right" style="white-space: nowrap;">
                        <form action="<?php echo $aiUrl; ?>" method="post" style="display:inline;" class="ai-row-form">
                            <input type="hidden" name="_csrf" value="<?php echo $blogCsrfToken; ?>">
                            <input type="hidden" name="id" value="<?php echo (int) $row["id"]; ?>">
                            <button type="submit" name="ai_action" value="run_now" class="btn btn-success btn-xs ai-run-now" title="Write and save one post right now">Generate now</button>
                            <button type="submit" name="ai_action" value="toggle_campaign" class="btn btn-default btn-xs"><?php echo $row["status"] === "active" ? "Pause" : "Resume"; ?></button>
                            <a href="<?php echo $aiUrl . "?edit_campaign=" . (int) $row["id"]; ?>" class="btn btn-default btn-xs">Edit</a>
                            <button type="submit" name="ai_action" value="delete_campaign" class="btn btn-danger btn-xs" onclick="return confirm('Delete this schedule? Posts it created are kept.');">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- ── Run log ───────────────────────────────────────────────────── -->
    <div class="panel panel-default">
        <div class="panel-heading"><strong>3. Recent runs</strong></div>
        <table class="table" style="margin-bottom: 0;">
            <thead><tr><th>Started</th><th>Schedule</th><th>Post</th><th>Models</th><th>Result</th></tr></thead>
            <tbody>
            <?php if (!$aiBlog["runs"]): ?>
                <tr><td colspan="5" class="text-muted">Nothing has run yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($aiBlog["runs"] as $run): ?>
                <tr>
                    <td style="white-space: nowrap;"><small><?php echo $e($run["started_at"]); ?><br><span class="text-muted"><?php echo $run["trigger_type"] === "manual" ? "manual" : "scheduled"; ?></span></small></td>
                    <td><small><?php echo $e($run["campaign_name"] ?? "(deleted)"); ?></small></td>
                    <td>
                        <?php echo $e($run["topic"] ?? "-"); ?>
                        <?php if (!empty($run["post_id"]) && $run["post_url"] !== null): ?>
                            <a href="<?php echo site_url("admin/appearance/blog/edit/" . (int) $run["post_id"]); ?>" title="Edit post"><span class="fa fa-pencil"></span></a>
                            <?php if ($run["post_status"] === "published"): ?>
                                <a href="<?php echo site_url("blog/" . $e($run["post_url"])); ?>" target="_blank" title="View post"><span class="fa fa-external-link"></span></a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td><small><?php echo $e($run["text_model"] ?? "-"); ?><?php if ((int) $run["images_made"] > 0): ?><br><?php echo $e($run["image_model"]); ?> &times; <?php echo (int) $run["images_made"]; ?><?php endif; ?></small></td>
                    <td>
                        <span class="label label-<?php echo $run["status"] === "success" ? "success" : ($run["status"] === "failed" ? "danger" : "info"); ?>"><?php echo $e(ucfirst($run["status"])); ?></span>
                        <?php if (!empty($run["note"])): ?><br><small class="<?php echo $run["status"] === "failed" ? "text-danger" : "text-muted"; ?>" style="word-break: break-word;"><?php echo $e($run["note"]); ?></small><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <script>
        $(function () {
            var editingProvider = <?php echo $editProvider ? "true" : "false"; ?>;
            function syncProvider(fill) {
                var option = $('#aiProviderType option:selected');
                $('#aiTextModel').attr('placeholder', option.data('text') ? 'e.g. ' + option.data('text') : 'model ID');
                $('#aiImageModel').attr('placeholder', option.data('image') ? 'e.g. ' + option.data('image') : 'model ID');
                $('#aiBaseUrl').attr('placeholder', option.data('base') || 'https://your-server.example/v1');
                $('#aiImageModel').prop('disabled', String(option.data('images')) !== '1');
                $('#aiImageHelp').text(String(option.data('images')) === '1' ? 'Makes the cover and in-article images. Optional.' : 'This provider does not generate images. Add a second connection for images.');
                if (fill) {
                    $('#aiTextModel').val(option.data('text') || '');
                    $('#aiImageModel').val(String(option.data('images')) === '1' ? (option.data('image') || '') : '');
                }
            }
            $('#aiProviderType').on('change', function () { syncProvider(true); });
            syncProvider(!editingProvider && $('#aiTextModel').val() === '');

            function syncFrequency() {
                $('.ai-freq').hide();
                $('.ai-freq-' + $('#aiFrequency').val()).show();
            }
            $('#aiFrequency').on('change', syncFrequency);
            syncFrequency();

            // Generating a post takes a minute or two: show that something is happening.
            $('.ai-run-now').on('click', function () {
                var button = $(this);
                setTimeout(function () {
                    button.closest('tr').find('button, a.btn').addClass('disabled');
                    button.text('Generating... keep this page open');
                }, 0);
            });
        });
    </script>
<?php endif; ?>
</div>
