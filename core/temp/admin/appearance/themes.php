<?php if( !route(3) ): ?>
<div class="col-md-2 col-md-offset-1">
            <ul class="nav nav-pills nav-stacked p-b">
              <?php foreach($menuList as $menuName => $menuLink ): ?>
                <li class="settings_menus <?php if( route(2) == $menuLink ): echo "active"; endif; ?>"><a href="<?=site_url("admin/appearance/".$menuLink)?>"><?=$menuName?></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
<div class="col-md-9">
                <div class="row">
				<div class="col-lg-12">
                   <div class="settings-themes">

         <?php foreach($themes as $theme):
            $x = $theme['theme_dirname'];
            $isActive = ($settings["site_theme"] == $theme["theme_dirname"]);
            $isPreviewed = (isset($_SESSION['theme']) && $_SESSION['theme'] == $theme["theme_dirname"]);
            $eye = $isPreviewed ? ' <i class="fa fa-eye"></i>' : '';
            $badgeText = $isActive ? 'Active' : ($isPreviewed ? 'Previewing' : '');
         ?>
              <div class="col-lg-4 col-md-6 col-sm-6">
                <div class="settings-themes__card settings-themes__card-active">
                  <div class="settings-themes__card-preview" style="overflow: hidden;">
                    <iframe src="<?= site_url('auth?preview_theme='.$theme['theme_dirname']) ?>" style="width: 400%; height: 400%; border:0; transform: scale(0.25); transform-origin: 0 0; pointer-events: none; position: absolute; top: 0; left: 0;"></iframe>
                    <?php if ($badgeText): ?>
                      <span class="badge" style="position:absolute; right:10px; top:10px; z-index:999;"><?= $badgeText ?><?= $eye ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if (!$isActive): ?>
                    <div class="settings-themes__card--activate">
                      <form action="<?= site_url('admin/appearance/themes/active/'.$theme["theme_dirname"]) ?>" method="post" style="display:inline;">
                        <input type="hidden" name="_csrf" value="<?php echo $themesCsrfToken; ?>">
                        <button type="submit" class="btn btn-primary"
                           onclick="return confirm('Activate theme <?= htmlspecialchars($theme["theme_name"], ENT_QUOTES) ?>? This changes the live site immediately.')">Activate</button>
                      </form>
                    </div>
                  <?php endif; ?>
                  <div class="settings-themes__card-title">
                    <?= htmlspecialchars($theme["theme_name"]) ?>
                    <a href="<?= site_url('select-theme/'.$theme["theme_dirname"]) ?>" class="btn btn-default btn-xs" target="_blank"><i class="fa fa-eye"></i></a>
                     <a href="<?= site_url('admin/appearance/themes/'.$theme["theme_dirname"].'/builder') ?>" class="btn btn-primary btn-xs pull-right" title="Open visual drag-and-drop builder"><i class="fa fa-magic"></i> Builder</a>
                  </div>
                </div>
              </div>
         <?php endforeach; ?>
 </div></div>
<!-- Close col-md-9 -->
</div>

<?php elseif( route(3) ): ?>
  <div class="col-md-12">
    <div class="panel">
      <div class="panel-heading edit-theme-title"><strong><?php echo $theme["theme_name"] ?></strong> being held</div>

        <div class="row">
          <div class="col-md-3 padding-md-right-null">

            <div class="panel-body edit-theme-body">
              <div class="twig-editor-block">
                <?php
                  // Build CSS file list dynamically from the active theme folder
                  $cssFiles = [];
                  $cssDir = 'core/temp/client/'.$theme['theme_dirname'].'/css';
                  if (is_dir($cssDir)) {
                    $cssGlob = glob($cssDir.'/*.css');
                    if ($cssGlob) {
                      foreach ($cssGlob as $p) { $cssFiles[] = basename($p); }
                    }
                  }
                  if (empty($cssFiles)) { $cssFiles = ["bootstrap.css","style.css"]; }

                  // Build JS file list dynamically from the active theme folder
                  $jsFiles = [];
                  $jsDir = 'core/temp/client/'.$theme['theme_dirname'].'/js';
                  if (is_dir($jsDir)) {
                    $jsGlob = glob($jsDir.'/*.js');
                    if ($jsGlob) {
                      foreach ($jsGlob as $p) { $jsFiles[] = basename($p); }
                    }
                  }
                  if (empty($jsFiles)) { $jsFiles = ["bootstrap.js","script.js"]; }

                  $layouts  = [
                    "HTML"=>["header.twig","footer.twig","account.twig","addfunds.twig","api.twig",
                    "login.twig","signup.twig","neworder.twig","orders.twig","dripfeeds.twig","subscriptions.twig",
                    "services.twig","child-panels.twig","tickets.twig","viewticket.twig","blog.twig","blogpost.twig","verify.twig","affiliates.twig",
                    "resetpassword.twig",
                    "terms.twig","faq.twig","404.twig"],
                    "CSS"=>$cssFiles,
                    "JS"=>$jsFiles
                  ];
                foreach ($layouts as $style => $layout):
                  echo '<div class="twig-editor-list-title" data-toggle="collapse" href="#folder_'.$style.'"><span class="fa fa-folder-open"></span>'.$style.'</div><ul class="twig-editor-list collapse in" id="folder_'.$style.'">';
                  foreach ($layouts[$style] as $layout) :
                    if( $lyt == $layout ):
                      $active = ' class="active file-modified" ';
                    else:
                      $active = '';
                    endif;
                    echo '
                      <li '. $active .'><a href="'.site_url('admin/appearance/themes/'.$theme["theme_dirname"]).'?file='.$layout.'">'.$layout.'</a></li>';
                  endforeach;
                  echo '</ul>';
                endforeach;
              ?>
              </div>

            </div>
          </div>
          <div class="col-md-9 padding-md-left-null edit-theme__block-editor">
            <?php if( !$lyt ): ?>
              <div class="panel-body">
                <div class="row">
                   <div class="col-md-12">
                    <div class="theme-edit-block">
                      <div class="alert alert-info" role="alert">
                      Document will be added soon...<br>
                      You can access the theme codes of the page you want to edit from the left side..
                      </div>
                    </div>
                  </div>
                  </div>
              </div>
            <?php else: ?>
                  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.56.0/codemirror.min.js"></script>
                  <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.56.0/mode/xml/xml.min.js"></script>

                  <div id="fullscreen">

               <div class="panel-body">

                <?php
                if (file_exists($fn)) {
                    $file = fopen($fn, "r");
                    $size = filesize($fn);
                    $text = $size > 0 ? fread($file, $size) : "";
                    fclose($file);
                } else {
                    $text = "";
                }
                // Use htmlspecialchars for accurate textarea rendering
                $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
                ?>

                <div class="row">
                    <div class="col-md-8">
                      <strong class="edit-theme-filename"><?=$dir."/".$lyt?></strong>
                        </div>
                        <div class="col-md-4 text-right">
                                    <a class="btn btn-xs btn-default fullScreenButton">
                                        <span class="glyphicon glyphicon-fullscreen"></span>
                                        Edit Full Screen </a>
                                </div>
                  </div>


                <form action="<?php echo site_url("admin/appearance/themes/".$theme["theme_dirname"]."?file=".$lyt) ?>" method="post" class="twig-editor__form">
                    <input type="hidden" name="_csrf" value="<?php echo $themesCsrfToken; ?>">

                  <textarea id="code" name="code" class="codemirror-textarea"><?=$text;?></textarea>
                  <div class="edit-theme-body-buttons text-right">
                    <button class="btn btn-primary click">Update</button>
                  </div>
                </form>

              </div>
            <?php endif; ?>
          </div>
        </div>

<?php endif; ?>
