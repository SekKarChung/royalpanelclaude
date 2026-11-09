<div class="col-md-8">
        <?php if($enabled_modules): ?>
            <div class="settings-emails__block">
    <div class="settings-emails__block-title">
        Enabled (<?php echo count($enabled_modules); ?>)    </div>
    <div class="settings-emails__block-body">
        <table>
            <thead>
            <tr>
                <th class="settings-emails__th-name"></th>
                <th class="settings-emails__th-actions"></th>
            </tr>
            </thead>
            <tbody>

<?php foreach( $enabled_modules as $module ){ ?>
                            <tr class="settings-emails__row">
                    <td>
                        <div class="settings-emails__row-name"><?=$module["name"]?></div>
                        <div class="settings-emails__row-description">
                           <?=$module["description"]?></div>
                    </td>

                        <td class="settings-emails__td-actions">
                       <div class="tt" style="font-size: 1.5em;">
                           <?php
                           // Skip toggle for modules that don't have enable/disable URLs
                           $no_toggle_modules = []; // Empty array allows all modules to be toggled
                           if(!in_array($module["id"], $no_toggle_modules)): ?>
                        <a href="/admin/settings/modules/disable/<?=$module["id"]?>"
   class="module-toggle module-disable"
   data-module-id="<?=$module["id"]?>"
   data-module-name="<?=htmlspecialchars($module["name"], ENT_QUOTES, 'UTF-8')?>">
    <span class="tt-icon tt-switch-color" style="color: rgb(0, 102, 255);"><i class="tt-switch-on"></i></span>
</a>
                    <?php endif; ?>
                        </div>
                        </td>
                    <td class="settings-emails__td-actions">
                        <?php
                        // Determine edit action based on module type
                        if($module["id"] == 4): // Subject/Auto Reply module
                            $edit_url = site_url("admin/settings/subject");
                            echo '<a href="' . $edit_url . '" class="btn btn-default btn-xs pull-right">Edit</a>';
                        elseif(!empty($module["ajax_name"])):
                            echo '<button type="button" class="btn btn-default btn-xs pull-right" data-toggle="modal" data-target="#modalDiv" data-action="' . htmlspecialchars($module["ajax_name"], ENT_QUOTES, 'UTF-8') . '">Edit</button>';
                        endif;
                        ?>
                    </td>
                </tr>

                <?php } ?>

                        </tbody>
        </table>
    </div>
</div>
<?php else: ?>
    <div class="settings-emails__block">
        <div class="settings-emails__block-title">
            Enabled (0)
        </div>
        <div class="settings-emails__block-body">
            <div class="alert alert-info">
                No modules are currently enabled. Activate a module from the Disabled section below.
            </div>
        </div>
    </div>
<?php endif; ?>
<?php if($disabled_modules): ?>
    <div class="settings-emails__block">
        <div class="settings-emails__block-title">
        Disabled (<?php echo count($disabled_modules); ?>)        </div>
        <div class="settings-emails__block-body">
            <table>
                <thead>
                <tr>
                    <th class="settings-emails__th-name"></th>
                    <th class="settings-emails__th-actions"></th>
                </tr>
                </thead>
                <tbody>


<?php foreach( $disabled_modules as $module_1 ){ ?>

 <tr class="settings-emails__row settings-emails__row-disable">
                        <td>
                            <div class="settings-emails__row-name"><?=$module_1["name"]?></div>
                            <div class="settings-emails__row-description">
                             <?=$module_1["description"]?></div>
                        </td>

                        <td class="settings-emails__td-actions">

                        <a href="/admin/settings/modules/enable/<?=$module_1["id"]?>"
   class="btn btn-default btn-xs pull-right module-toggle"
   data-module-id="<?=$module_1["id"]?>">
    Activate
</a>
                        </td>
                    </tr>

<?php } ?>


                                </tbody>
            </table>
        </div>
    </div>
    <?php else: ?>
    <div class="settings-emails__block">
        <div class="settings-emails__block-title">
        Disabled (0)
        </div>
        <div class="settings-emails__block-body">
            <div class="alert alert-success">
                All available modules are currently enabled.
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<script>
// S-ADM-06: module enable/disable is a POST + CSRF action; never put the session
// token in a URL. Intercept the toggle links and submit a one-off POST form.
(function () {
  function submitPost(action) {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? (meta.getAttribute("content") || "") : "";
    var form = document.createElement("form");
    form.method = "post";
    form.action = action;
    form.style.display = "none";
    var input = document.createElement("input");
    input.type = "hidden";
    input.name = "csrf_token";
    input.value = token;
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
  }
  window.addEventListener("click", function (e) {
    var el = e.target;
    while (el && el.tagName !== "A") { el = el.parentElement; }
    if (!el) return;
    var href = el.getAttribute("href") || "";
    if (!/\/admin\/settings\/modules\/(enable|disable)\//.test(href)) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    var name = el.getAttribute("data-module-name") || "this module";
    if (/\/disable\//.test(href) && !window.confirm('Are you sure you want to disable "' + name + '"?')) return;
    submitPost(href);
  }, true);
})();
</script>