<?php
/**
 * RoyalPanel Theme Builder  -  GrapesJS visual editor
 * Loaded via: include admin_view('appearance/themes-builder');
 * Routed at:  /admin/appearance/themes/{theme}/builder
 *
 * route(3) holds the theme name (e.g. "Perfect")
 * Save/load/publish endpoints live under /admin/appearance/themes/{theme}/builder/{action}
 */
require_once __DIR__ . "/../../../lib/theme_builder_pages.php";
require_once __DIR__ . "/../../../lib/theme_builder_blocks.php";
require_once __DIR__ . "/../../../lib/theme_builder_base_nodes.php";

$builderTheme = route(3) ?: "default";
$builderThemeEsc = htmlspecialchars($builderTheme, ENT_QUOTES, "UTF-8");
$urlSave = site_url(
    "admin/appearance/themes/" . $builderTheme . "/builder/save",
);
$urlLoad = site_url(
    "admin/appearance/themes/" . $builderTheme . "/builder/load",
);
$urlPublish = site_url(
    "admin/appearance/themes/" . $builderTheme . "/builder/publish",
);
$urlRevert = site_url(
    "admin/appearance/themes/" . $builderTheme . "/builder/revert",
);
$urlPreview = site_url(
    "admin/appearance/themes/" . $builderTheme . "/builder/preview",
);
$urlBack = site_url("admin/appearance/themes");
$smmPlugin = site_url("assets/js/builder/smm-blocks.js");
$cssBuilder = site_url("assets/css/admin/builder.css");
$builderAssetVersion = static function (string $relativePath): string {
    $absolutePath =
        dirname(__DIR__, 4) .
        DIRECTORY_SEPARATOR .
        str_replace("/", DIRECTORY_SEPARATOR, $relativePath);

    return is_file($absolutePath) ? (string) filemtime($absolutePath) : "1";
};
$csrfToken = htmlspecialchars(
    $_SESSION["csrf_token"] ?? "",
    ENT_QUOTES,
    "UTF-8",
);
// Cache the pages array to avoid 4 identical DB queries.
$builderAllPages = themeBuilderPages();
$builderPageMap = [];
foreach ($builderAllPages as $slug => $page) {
    $builderPageMap[$slug] = $page["label"];
}
$builderPageCssMap = themeBuilderCssMap(
    "core/temp/client/" . $builderTheme . "/",
);

// Build bootstrap data for external JS
$builderBlockPolicies = [];
$builderBaseNodes = [];
foreach (array_keys($builderAllPages) as $pageSlug) {
    $builderBlockPolicies[$pageSlug] = themeBuilderBlockPolicyForPage(
        $pageSlug,
    );
    $builderBaseNodes[$pageSlug] = themeBuilderBaseNodesForPage($pageSlug);
}
$builderSections = array_map(static function ($page) {
    return $page["sections"] ?? ["page-main" => "Page Content"];
}, $builderAllPages);
$bootstrap = [
    "siteUrl" => site_url(),
    "csrf" => $_SESSION["csrf_token"] ?? "",
    "csrfRefreshUrl" => site_url(
        "admin/appearance/themes/" . $builderTheme . "/builder/csrf",
    ),
    "themeName" => $builderTheme,
    "initialPage" => $builderPageSlug,
    "builderAllowedProps" => themeBuilderAllowedComponentPropNames(),
    "themeAssetBase" => "core/temp/client/" . $builderTheme . "/",
    "builderPages" => $builderPageMap,
    "builderPageCss" => $builderPageCssMap,
    "builderSections" => $builderSections,
    "builderSchemaVersion" => THEME_BUILDER_SCHEMA_VERSION,
    "builderMode" => THEME_BUILDER_MODE,
    "builderBlockPolicies" => $builderBlockPolicies,
    "builderBaseNodes" => $builderBaseNodes,
    "schemaReady" => $builderSchemaStatus["ready"] ?? false,
    "schemaVersion" => $builderSchemaStatus["version"] ?? 0,
    "schemaMissing" => $builderSchemaStatus["missing"] ?? [],
    "assetManifest" => themeBuilderAssetManifest(
        "core/temp/client/" . $builderTheme . "/",
    ),
    "canvasViewport" => themeBuilderCanvasViewportConfig(),
];

// Query draft pages for visual indicator
$draftPages = [];
try {
    $draftStmt = $conn->prepare(
        "SELECT page_slug FROM theme_layouts WHERE theme_name = :theme AND status = 'draft'",
    );
    $draftStmt->execute([":theme" => $builderTheme]);
    while ($draftRow = $draftStmt->fetch(PDO::FETCH_ASSOC)) {
        $draftPages[$draftRow["page_slug"]] = true;
    }
} catch (Exception $e) {
    // Silently ignore - draft indicator is cosmetic
}
?>
<!DOCTYPE html>
<html lang="en" class="builder-active">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= $csrfToken ?>">
  <base href="<?= site_url() ?>">
  <title>Builder - <?= $builderThemeEsc ?> - RoyalPanel</title>

  <!-- Local Font Awesome (no CDN dependency) -->
  <link rel="stylesheet" href="<?= site_url(
      "assets/css/fontawesome-all.min.css",
  ) ?>">

  <!-- GrapesJS Core -->
  <link rel="stylesheet" href="<?= site_url(
      "assets/vendor/grapesjs/grapes.min.css",
  ) ?>">

  <!-- Builder-specific stylesheet (cache-busted) -->
  <link rel="stylesheet" href="<?= $cssBuilder ?>?v=<?= $builderAssetVersion(
      "assets/css/admin/builder.css",
  ) ?>">
</head>
<body class="builder-active">

<div class="builder-shell" id="builderShell">

  <!-- ─── Top toolbar ─── -->
  <header class="builder-topbar" role="toolbar" aria-label="Builder toolbar">
    <div class="tb-left">
      <a href="<?= htmlspecialchars(
          $urlBack,
          ENT_QUOTES,
      ) ?>" class="tb-back" id="tbBack" title="Back to themes (Esc)">
        <i class="fa-solid fa-arrow-left"></i>
        <span>Themes</span>
      </a>
      <span class="tb-divider" aria-hidden="true"></span>
      <span class="tb-project">
        <span class="tb-eyebrow">Website editor</span>
        <span class="tb-theme-name"><?= $builderThemeEsc ?></span>
      </span>
      <label class="sr-only" for="tbPageSelect">Page to edit</label>
      <select class="tb-page-select" id="tbPageSelect" aria-label="Select page to edit">
<?php foreach ($builderPageMap as $slug => $label): ?>
        <option
          value="<?= htmlspecialchars($slug, ENT_QUOTES, "UTF-8") ?>"
          <?= $slug === $builderPageSlug ? 'selected="selected"' : "" ?>
          <?php if (
              isset($draftPages[$slug])
          ): ?>data-has-draft="1"<?php endif; ?>>
          <?= htmlspecialchars($label, ENT_QUOTES, "UTF-8") ?>
<?php if (isset($draftPages[$slug])): ?> *<?php endif; ?></option>
<?php endforeach; ?>
      </select>
      <span class="tb-page-state" id="tbPageState" data-state="live" title="Current page status">
        <span class="dot" aria-hidden="true"></span><span class="label">Live</span>
      </span>
      <select id="tbPreviewAudience" aria-label="Preview audience" style="display:none;margin-left:8px;">
        <option value="auth">Authenticated client</option>
        <option value="guest">Guest visitor</option>
      </select>
    </div>

    <div class="tb-center">
      <button type="button" class="tb-workspace-btn is-active" id="tbToggleBlocks" aria-pressed="true" title="Show or hide Add elements">
        <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add</span>
      </button>
      <div class="tb-devices" role="tablist" aria-label="Device preview">
        <button type="button" class="tb-device is-active" data-device="Desktop" aria-pressed="true">
          <i class="fa-solid fa-desktop"></i><span>Desktop</span>
        </button>
        <button type="button" class="tb-device" data-device="Tablet" aria-pressed="false">
          <i class="fa-solid fa-tablet-screen-button"></i><span>Tablet</span>
        </button>
        <button type="button" class="tb-device" data-device="Mobile" aria-pressed="false">
          <i class="fa-solid fa-mobile-screen-button"></i><span>Mobile</span>
        </button>
      </div>

        <button type="button" class="tb-iconbtn" id="tbDarkCanvas" title="Toggle Canvas Dark Mode" aria-pressed="false">
          <i class="fa-solid fa-circle-half-stroke"></i>
        </button>
        <button type="button" class="tb-iconbtn" id="tbGridOverlay" title="Toggle 12-col grid overlay" aria-pressed="false" style="margin-left:8px;">
          <i class="fa-solid fa-table-columns"></i>
        </button>
      <button type="button" class="tb-workspace-btn is-active" id="tbToggleInspector" aria-pressed="true" title="Show or hide Edit settings">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Edit</span>
      </button>
    </div>

    <div class="tb-right">
      <button type="button" class="tb-command-trigger" id="tbCommandPalette" title="Search pages, elements, and actions (Ctrl/Cmd+K)">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <span>Search</span><kbd>Ctrl K</kbd>
      </button>
      <span class="tb-status" id="tbStatus" data-state="idle" aria-live="polite">
        <span class="dot"></span><span class="label">All changes saved</span>
        <span class="last-save" style="font-size:10px;color:var(--bld-fg-mute);margin-left:6px;"></span>
      </span>
      <span class="tb-status-ts" id="tbTimestamp" style="font-family:var(--bld-font-mono);font-size:10px;color:var(--bld-fg-mute);margin-left:8px;display:none;"></span>

      <button type="button" class="tb-iconbtn" id="tbUndo" title="Undo (Ctrl/Cmd+Z)" aria-label="Undo" disabled>
        <i class="fa-solid fa-rotate-left"></i>
      </button>
      <button type="button" class="tb-iconbtn" id="tbRedo" title="Redo (Ctrl/Cmd+Shift+Z)" aria-label="Redo" disabled>
        <i class="fa-solid fa-rotate-right"></i>
      </button>



      <button type="button" class="tb-btn tb-btn--ghost" id="tbPreviewMode" aria-pressed="false" title="Preview the page without editor controls">
        <i class="fa-regular fa-eye" aria-hidden="true"></i><span>Preview</span>
      </button>
      <button type="button" class="tb-btn" id="tbSave" title="Save draft (Ctrl/Cmd+S)">
        <i class="fa-regular fa-floppy-disk"></i><span>Save Draft</span>
      </button>
      <button type="button" class="tb-btn tb-btn--primary" id="tbPublish" title="Publish layout">
        <i class="fa-solid fa-cloud-arrow-up"></i><span>Publish</span>
      </button>
      <div class="tb-more" id="tbMore">
        <button type="button" class="tb-iconbtn" id="tbMoreToggle" aria-haspopup="menu" aria-expanded="false" title="More tools" aria-label="More tools">
          <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
        </button>
        <div class="tb-more-menu" id="tbMoreMenu" role="menu" hidden>
          <button type="button" id="tbColorScheme" role="menuitem"><i class="fa-solid fa-palette" aria-hidden="true"></i><span><strong>Site colors</strong><small>Update your brand palette</small></span></button>
          <button type="button" id="tbHistory" role="menuitem"><i class="fa-solid fa-timeline" aria-hidden="true"></i><span><strong>Version history</strong><small>Restore an earlier design</small></span></button>
          <button type="button" id="tbRevert" role="menuitem" class="is-danger"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><strong>Discard draft</strong><small>Return to the published version</small></span></button>
          <button type="button" id="tbHelp" role="menuitem"><i class="fa-regular fa-circle-question" aria-hidden="true"></i><span><strong>Help &amp; shortcuts</strong><small>Open the quick guide</small></span></button>
          <div class="tb-more-menu__divider" role="separator"></div>
          <button type="button" id="tbExport" role="menuitem"><i class="fa-solid fa-download" aria-hidden="true"></i><span><strong>Export layout</strong><small>Download a validated backup</small></span></button>
          <button type="button" id="tbImportHtml" role="menuitem"><i class="fa-solid fa-file-code" aria-hidden="true"></i><span><strong>Import HTML</strong><small>Advanced users only</small></span></button>
        </div>
      </div>
    </div>
  </header>

  <!-- ─── Main body ─── -->
  <div class="builder-body">

    <!-- LEFT: Blocks library -->
    <aside class="builder-panel builder-panel--left" aria-label="Block library">
      <div class="panel-head">
        <div class="panel-eyebrow">
          <span>Library</span>
          <span class="count" id="blocksCount"> - </span>
        </div>
        <div class="panel-title">Add elements</div>
        <p class="panel-description">Click an element to add it, or drag it exactly where you want it.</p>
        <label class="panel-search">
          <i class="fa-solid fa-magnifying-glass"></i>
          <span class="sr-only">Search elements</span>
          <input type="search" id="blockSearch" placeholder="Search elements..." autocomplete="off">
        </label>
      </div>
      <div class="bld-quick-guide" id="bldQuickGuide">
        <button type="button" class="bld-quick-guide__toggle" id="bldQuickGuideToggle" aria-expanded="true">
          <span><i class="fa-regular fa-lightbulb" aria-hidden="true"></i> Quick start</span>
          <i class="fa-solid fa-chevron-up" aria-hidden="true"></i>
        </button>
        <ol class="bld-quick-guide__steps">
          <li data-guide-step="add"><span>1</span><p><strong>Add something</strong><small>Click or drag an element below.</small></p></li>
          <li data-guide-step="edit"><span>2</span><p><strong>Make it yours</strong><small>Select it and use the Edit panel.</small></p></li>
          <li data-guide-step="save"><span>3</span><p><strong>Save, then publish</strong><small>Your draft stays private until published.</small></p></li>
        </ol>
      </div>
      <div class="bld-quick-add" id="bldQuickAdd" aria-label="Popular sections">
        <div class="bld-quick-add__head">
          <span>Popular sections</span><small>One-click add</small>
        </div>
        <div class="bld-quick-add__grid">
          <button type="button" data-quick-block="hero-section"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i><span>Hero</span></button>
          <button type="button" data-quick-block="row-container"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span>Columns</span></button>
          <button type="button" data-quick-block="feature-cards-row"><i class="fa-regular fa-clone" aria-hidden="true"></i><span>Features</span></button>
          <button type="button" data-quick-block="stats-banner"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i><span>Stats</span></button>
        </div>
      </div>
      <div class="panel-scroll" id="blocksContainer"></div>
      <div class="panel-empty-search" id="blockSearchEmpty" hidden>
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <strong>No matching elements</strong>
        <span>Try a shorter search.</span>
      </div>
    </aside>

    <!-- CENTER: Canvas -->
    <main class="builder-canvas" data-device="desktop">
      <div class="canvas-guide" id="canvasGuide" role="status">
        <span><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><strong>Tip:</strong> Click anything on the page to edit it.</span>
        <button type="button" id="canvasGuideAdd"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add an element</button>
        <button type="button" id="canvasGuideDismiss" aria-label="Dismiss tip"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </div>
      <div id="builderErrorPanel" class="builder-error-panel" role="alert" aria-live="polite">
        <div class="builder-error-panel__header">
          <span class="builder-error-panel__title">Builder error</span>
          <button type="button" class="builder-error-panel__close" aria-label="Dismiss" onclick="document.getElementById('builderErrorPanel').classList.remove('is-visible')">&times;</button>
        </div>
        <pre class="builder-error-panel__details"></pre>
      </div>
      <div class="canvas-frame">
        <div id="gjs-editor" data-block-data-url="<?= htmlspecialchars(
            site_url(
                "admin/appearance/themes/" .
                    $builderTheme .
                    "/builder/block-data",
            ),
            ENT_QUOTES,
        ) ?>"></div>
        <div class="bld-loader" id="canvasLoader">
          <div class="bld-loader__ring" aria-hidden="true"></div>
          <div class="bld-loader__label">Preparing canvas</div>
        </div>
      </div>
      <div class="canvas-footer">
        <span class="crumb"><i class="fa-solid fa-arrow-pointer"></i><span id="crumbSelected">Nothing selected</span></span>
        <span class="spacer"></span>
        <span class="crumb">Theme - <span class="device-tag"><?= $builderThemeEsc ?></span></span>
        <span class="crumb">Viewport - <span class="device-tag" id="crumbDevice">Desktop</span></span>
        <span class="crumb">Zoom - <span class="device-tag" id="crumbZoom">100%</span></span>
      </div>
    </main>

    <!-- RIGHT: Style / Trait / Layers manager -->
    <aside class="builder-panel builder-panel--right" aria-label="Property editor">
      <div class="panel-head">
        <div class="panel-eyebrow">
          <span>Inspector</span>
          <span class="count" id="inspectorTarget"> - </span>
        </div>
        <div class="panel-title" id="inspectorTitle">Edit element</div>
        <p class="panel-description">Select something on the page to change its text, colors, spacing, and more.</p>
      </div>
      <div class="selection-actions" id="selectionActions" hidden aria-label="Selected element actions">
        <button type="button" id="selectionMoveUp" title="Move element up" aria-label="Move element up"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
        <button type="button" id="selectionMoveDown" title="Move element down" aria-label="Move element down"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
        <span class="selection-actions__divider" aria-hidden="true"></span>
        <button type="button" id="selectionDuplicate" title="Duplicate element (Ctrl/Cmd+D)" aria-label="Duplicate element"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
        <button type="button" id="selectionDelete" class="is-danger" title="Delete element (Delete)" aria-label="Delete element"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
      </div>
      <nav class="panel-tabs" role="tablist">
        <button type="button" class="panel-tab is-active" data-tab="design" role="tab" aria-selected="true">Design</button>
        <button type="button" class="panel-tab" data-tab="layers" role="tab" aria-selected="false">Layers</button>
        <button type="button" class="panel-tab" data-tab="advanced" role="tab" aria-selected="false">Advanced</button>
      </nav>

      <div class="panel-scroll">
        <div class="panel-pane" data-pane="design">
          <p class="fi-selection-help" id="selectionHelp">
            Select an element on the page to see simple editing controls here.
          </p>
          <div id="friendlyInspector"></div>
        </div>
        <div class="panel-pane" data-pane="layers" hidden>
          <div id="layersContainer"></div>
        </div>
        <div class="panel-pane" data-pane="advanced" hidden>
          <p class="fi-advanced-warning">
            Advanced settings can break the layout. Publish validation will reject unsafe values.
          </p>
          <div id="selectorsContainer"></div>
          <div id="stylesContainer"></div>
          <div id="traitsContainer"></div>
        </div>
      </div>
    </aside>

  </div><!-- /.builder-body -->

  <!-- ─── Global Color Scheme Drawer ─── -->
  <div class="bld-color-drawer" id="bldColorDrawer" aria-label="Global color scheme">
    <div class="bld-color-drawer__head">
      <span class="bld-color-drawer__title">Color Scheme</span>
      <button type="button" id="bldColorDrawerClose" class="tb-iconbtn" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="bld-color-drawer__body">
      <label class="bld-color-row"><span>Primary</span><input type="color" id="cssPrimary"   value="#ffd700" data-color-var="--smm-primary"></label>
      <label class="bld-color-row"><span>Secondary</span><input type="color" id="cssSecondary" value="#1a1a2e" data-color-var="--smm-secondary"></label>
      <label class="bld-color-row"><span>Accent</span><input type="color" id="cssAccent"    value="#10b981" data-color-var="--smm-accent"></label>
      <label class="bld-color-row"><span>Surface</span><input type="color" id="cssSurface"    value="#0a0a0a" data-color-var="--smm-surface"></label>
      <label class="bld-color-row"><span>Background</span><input type="color" id="cssBg"       value="#020204" data-color-var="--smm-bg"></label>
      <label class="bld-color-row"><span>Text</span><input type="color" id="cssText"      value="#e2e8f0" data-color-var="--smm-text"></label>
      <label class="bld-color-row"><span>Border</span><input type="color" id="cssBorder"    value="#1e293b" data-color-var="--smm-border"></label>
    </div>
    <div class="bld-color-drawer__foot">
      <p class="bld-color-drawer__hint">
        Changes are previewed on this page first. Save a color draft, then publish the colors when you are ready.
      </p>
      <div class="bld-color-drawer__actions">
        <button type="button" id="bldColorCancel" class="tb-btn">Cancel</button>
        <button type="button" id="bldColorApply" class="tb-btn tb-btn--primary">Save Color Draft</button>
        <button type="button" id="bldColorRevert" class="tb-btn">Revert Draft</button>
        <button type="button" id="bldColorPublish" class="tb-btn tb-btn--primary">Publish Colors</button>
      </div>
      <p id="bldColorStatus" aria-live="polite"></p>
    </div>
  </div>

</div><!-- /.builder-shell -->

<!-- Toasts -->
<div class="bld-toast-wrap" id="toastWrap" aria-live="polite" aria-atomic="true"></div>

<!-- Universal command palette -->
<div class="bld-modal bld-command-palette" id="bldCommandModal" role="dialog" aria-modal="true" aria-labelledby="bldCommandTitle" aria-hidden="true">
  <div class="bld-command-palette__card">
    <h2 class="sr-only" id="bldCommandTitle">Search pages, elements, and actions</h2>
    <label class="bld-command-palette__search">
      <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
      <span class="sr-only">Search commands</span>
      <input type="search" id="bldCommandInput" placeholder="Search pages, elements, or actions..." autocomplete="off">
      <kbd>Esc</kbd>
    </label>
    <div class="bld-command-palette__results" id="bldCommandResults" role="listbox" aria-label="Search results"></div>
    <div class="bld-command-palette__foot">
      <span><kbd>&uarr;</kbd><kbd>&darr;</kbd> move</span><span><kbd>Enter</kbd> select</span>
    </div>
  </div>
</div>

<!-- Getting started guide -->
<div class="bld-modal bld-welcome" id="bldWelcomeModal" role="dialog" aria-modal="true" aria-labelledby="bldWelcomeTitle" aria-hidden="true">
  <div class="bld-modal__card bld-welcome__card">
    <div class="bld-modal__eye">Visual website editor</div>
    <h2 class="bld-modal__title" id="bldWelcomeTitle">Build your page without code</h2>
    <p class="bld-welcome__intro">Everything here is visual. Pick a page, add an element, click it to make changes, then publish when you are happy.</p>
    <div class="bld-welcome__steps">
      <div><span>1</span><i class="fa-solid fa-plus" aria-hidden="true"></i><strong>Add</strong><small>Click or drag elements from the left.</small></div>
      <div><span>2</span><i class="fa-solid fa-arrow-pointer" aria-hidden="true"></i><strong>Edit</strong><small>Select anything and use simple controls.</small></div>
      <div><span>3</span><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i><strong>Publish</strong><small>Drafts stay private until you publish.</small></div>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn tb-btn--primary" id="bldWelcomeStart">Start editing</button>
    </div>
  </div>
</div>

<!-- HTML Import Modal -->
<div class="bld-modal" id="bldImportModal" role="dialog" aria-modal="true" aria-labelledby="bldImportTitle" aria-hidden="true">
  <div class="bld-modal__card" style="width:min(640px,95vw)">
    <div class="bld-modal__eye">Import</div>
    <h2 class="bld-modal__title" id="bldImportTitle">Paste HTML</h2>
    <textarea id="bldImportCode" style="width:100%;height:240px;font-family:var(--bld-font-mono);font-size:12px;background:var(--bld-bg-deep);color:var(--bld-fg);border:1px solid var(--bld-line);border-radius:var(--bld-radius);padding:10px;resize:vertical;box-sizing:border-box;" placeholder="Paste your HTML here..."></textarea>
    <p style="font-size:11px;color:var(--bld-fg-mute);margin:6px 0 14px;">Imported HTML will be appended to the current canvas. Existing components are preserved.</p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldImportCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldImportConfirm">Import</button>
    </div>
  </div>
</div>

<!-- History Modal -->
<div class="bld-modal" id="bldHistoryModal" role="dialog" aria-modal="true" aria-labelledby="bldHistoryTitle" aria-hidden="true">
  <div class="bld-modal__card" style="width:min(540px,95vw)">
    <div class="bld-modal__eye">History</div>
    <h2 class="bld-modal__title" id="bldHistoryTitle">Version History</h2>
    <div class="bld-modal__body" id="bldHistoryBody" style="max-height:400px;overflow-y:auto;">
      <p style="color:var(--bld-fg-mute);font-size:13px;text-align:center;padding:40px 0;">Loading history&hellip;</p>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldHistoryClose">Close</button>
    </div>
  </div>
</div>

<!-- Keyboard Shortcuts Help -->
<div class="bld-modal" id="bldShortcutsModal" role="dialog" aria-modal="true" aria-labelledby="bldShortcutsTitle" aria-hidden="true">
  <div class="bld-modal__card">
    <div class="bld-modal__eye">Editor guide</div>
    <h2 class="bld-modal__title" id="bldShortcutsTitle">Help &amp; keyboard shortcuts</h2>
    <div class="bld-modal__body" style="column-count:2;column-gap:24px;">
      <p style="column-span:all;margin-top:0;"><strong>New here?</strong> Add elements from the left, click anything on the page to edit it on the right, save your private draft, and publish only when it is ready for visitors.</p>
      <table style="width:100%;font-size:12px;border-collapse:collapse">
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Save Draft</td><td><kbd>Ctrl/Cmd + S</kbd></td></tr>
                <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Publish</td><td><kbd>Ctrl/Cmd + Shift + S</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Duplicate block</td><td><kbd>Ctrl/Cmd + D</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Search everything</td><td><kbd>Ctrl/Cmd + K</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Move selected element</td><td><kbd>Alt + &uarr;/&darr;</kbd></td></tr>
                <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Undo</td><td><kbd>Ctrl/Cmd + Z</kbd></td></tr>
                <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Redo</td><td><kbd>Ctrl/Cmd + Shift + Z</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Close modal</td><td><kbd>Escape</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">This help</td><td><kbd>?</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Delete selected custom block</td><td><kbd>Delete</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Erase text</td><td><kbd>Backspace</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Back to themes</td><td><kbd>Escape</kbd> (when no modal)</td></tr>
      </table>
      <p style="margin:12px 0 0;font-size:11px;color:var(--bld-fg-mute);font-style:italic">Tip: Ctrl/Cmd + Z undoes recent content, layout, and design changes. Published versions are also available from Version History.</p>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldShowWelcome">Show getting started</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldShortcutsClose">Got it</button>
    </div>
  </div>
</div>

<!-- Custom confirm modal (publish + leave) -->
<div class="bld-modal" id="bldModal" role="dialog" aria-modal="true" aria-labelledby="bldModalTitle" aria-hidden="true">
  <div class="bld-modal__card">
    <div class="bld-modal__eye" id="bldModalEye">Confirm</div>
    <h2 class="bld-modal__title" id="bldModalTitle">Publish layout?</h2>
    <p  class="bld-modal__body"  id="bldModalBody"></p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldModalCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldModalConfirm">Confirm</button>
    </div>
  </div>
</div>

<!-- Too-small viewport gate -->
<div class="bld-too-small" role="alertdialog" aria-labelledby="tsTitle">
  <div class="bld-too-small__inner">
    <div class="bld-too-small__eye"> -  Builder requires a wider canvas  - </div>
    <h1 class="bld-too-small__title" id="tsTitle">A larger screen is needed.</h1>
    <p class="bld-too-small__body">
      The visual builder is engineered for a minimum viewport of <strong>900&nbsp;px</strong>.
      Please switch to a desktop or external display to continue editing
      <em><?= $builderThemeEsc ?></em>.
    </p>
  </div>
</div>

<!-- ─── Vendor scripts ─── -->
<script src="<?= site_url("assets/vendor/grapesjs/grapes.min.js") ?>"></script>
<!-- preset-webpage removed: caused double panel render and drag-lag due to conflicting component lifecycle hooks -->
<!-- Custom SMM blocks plugin (registered globally as window.smmBlocksPlugin) -->
<script src="<?= htmlspecialchars(
    $smmPlugin,
    ENT_QUOTES,
) ?>?v=<?= $builderAssetVersion("assets/js/builder/smm-blocks.js") ?>"></script>
<script src="<?= site_url(
    "assets/js/builder/base-node-utils.js",
) ?>?v=<?= $builderAssetVersion(
    "assets/js/builder/base-node-utils.js",
) ?>"></script>
<script src="<?= site_url(
    "assets/js/builder/friendly-inspector.js",
) ?>?v=<?= $builderAssetVersion(
    "assets/js/builder/friendly-inspector.js",
) ?>"></script>
<script src="<?= site_url(
    "assets/js/builder/editor-interactions.js",
) ?>?v=<?= $builderAssetVersion(
    "assets/js/builder/editor-interactions.js",
) ?>"></script>

<script id="themeBuilderBootstrap" type="application/json">
<?= json_encode(
    $bootstrap,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
) ?>
</script>
<script src="<?= site_url(
    "assets/js/builder/bootstrap-guard.js",
) ?>?v=<?= $builderAssetVersion(
    "assets/js/builder/bootstrap-guard.js",
) ?>"></script>
<script src="<?= site_url(
    "assets/js/builder/editor-app.js",
) ?>?v=<?= $builderAssetVersion("assets/js/builder/editor-app.js") ?>"></script>

</body>
</html>
