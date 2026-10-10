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
      <button type="button" class="tb-mode-pill" id="tbModeToggle" title="Simple mode is easier. Pro tools add the page structure, exact values and custom HTML." aria-label="Switch between Simple mode and Pro tools">
        <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
        <span id="tbModeLabel">Simple mode</span>
      </button>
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
      <select id="tbPreviewAudience" title="Preview the header the way guests and signed-in members see it" aria-label="Preview audience" style="display:none;margin-left:8px;">
        <option value="auth">Authenticated client</option>
        <option value="guest">Guest visitor</option>
      </select>
    </div>

    <div class="tb-center">
      <button type="button" class="tb-iconbtn" id="tbToggleBlocks" aria-pressed="true" title="Show or hide the Add panel" aria-label="Show or hide the Add panel">
        <i class="fa-solid fa-plus" aria-hidden="true"></i>
      </button>
      <div class="tb-devices" role="tablist" aria-label="Device preview">
        <button type="button" class="tb-device is-active" data-device="Desktop" aria-pressed="true" title="See the page as it looks on a computer (1920 px)">
          <i class="fa-solid fa-desktop"></i><span>Desktop</span>
        </button>
        <button type="button" class="tb-device" data-device="Tablet" aria-pressed="false" title="See the page as it looks on a tablet (768 px)">
          <i class="fa-solid fa-tablet-screen-button"></i><span>Tablet</span>
        </button>
        <button type="button" class="tb-device" data-device="Mobile" aria-pressed="false" title="See the page as it looks on a phone (375 px)">
          <i class="fa-solid fa-mobile-screen-button"></i><span>Phone</span>
        </button>
      </div>
      <button type="button" class="tb-iconbtn" id="tbRotateDevice" title="Rotate the device preview" aria-pressed="false" hidden>
        <i class="fa-solid fa-rotate" aria-hidden="true"></i>
      </button>
      <button type="button" class="tb-iconbtn" id="tbToggleInspector" aria-pressed="true" title="Show or hide the Edit panel" aria-label="Show or hide the Edit panel">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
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
        <i class="fa-regular fa-floppy-disk"></i><span>Save draft</span>
      </button>
      <button type="button" class="tb-btn tb-btn--primary" id="tbPublish" title="Put your changes on the live website">
        <i class="fa-solid fa-cloud-arrow-up"></i><span>Go live</span><span class="tb-count" id="tbPublishCount" hidden aria-live="polite"></span>
      </button>
      <div class="tb-more" id="tbMore">
        <button type="button" class="tb-iconbtn" id="tbMoreToggle" aria-haspopup="menu" aria-expanded="false" title="More tools" aria-label="More tools">
          <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
        </button>
        <div class="tb-more-menu" id="tbMoreMenu" role="menu" hidden>
          <div class="tb-more-menu__label" role="presentation">Preview</div>
          <button type="button" id="tbPreviewTab" role="menuitem"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i><span><strong>Preview in a new tab</strong><small>See this page with your latest changes</small></span></button>
          <button type="button" id="tbPhonePreview" role="menuitem" hidden><i class="fa-solid fa-qrcode" aria-hidden="true"></i><span><strong>Preview on your phone</strong><small>Coming soon</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Versions</div>
          <button type="button" id="tbHistory" role="menuitem"><i class="fa-solid fa-timeline" aria-hidden="true"></i><span><strong>Restore points</strong><small>Go back to a version you saved before</small></span></button>
          <button type="button" id="tbRevert" role="menuitem" class="is-danger"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><strong>Go back to the live version</strong><small>Discard your unsaved draft changes</small></span></button>
          <button type="button" id="tbColorScheme" role="menuitem" hidden><i class="fa-solid fa-palette" aria-hidden="true"></i><span><strong>Brand &amp; colours</strong><small>Open Brand from the left bar</small></span></button>
          <div class="tb-more-menu__label" role="presentation">View</div>
          <button type="button" id="tbGridOverlay" role="menuitem" title="Show a 12-column grid over the page"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span><strong>Grid overlay</strong><small>Line up your sections to a 12-column grid</small></span></button>
          <button type="button" id="tbDarkCanvas" role="menuitem" title="Preview the page on a dark background"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i><span><strong>Dark canvas</strong><small>Preview with a dark page background</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Editor settings</div>
          <button type="button" id="tbBiggerText" role="menuitem" aria-pressed="false" title="Make the editor text bigger"><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i><span><strong>Bigger editor text</strong><small>Increase the text size of this editor</small></span></button>
          <button type="button" id="tbLightChrome" role="menuitem" aria-pressed="false" title="Switch the editor to a light look"><i class="fa-regular fa-sun" aria-hidden="true"></i><span><strong>Light editor theme</strong><small>Switch the dark editor to light</small></span></button>
          <button type="button" id="tbHelp" role="menuitem"><i class="fa-regular fa-circle-question" aria-hidden="true"></i><span><strong>Help &amp; guide</strong><small>Answers, tips and keyboard shortcuts</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Saved sections &amp; backup</div>
          <button type="button" id="tbSaveMyBlock" role="menuitem" title="Save the selected section so you can reuse it on any page"><i class="fa-regular fa-bookmark" aria-hidden="true"></i><span><strong>Save as a reusable section</strong><small>Reuse the selected section later</small></span></button>
          <button type="button" id="tbExport" role="menuitem"><i class="fa-solid fa-download" aria-hidden="true"></i><span><strong>Download backup</strong><small>Save a copy of this page to your computer</small></span></button>
          <button type="button" id="tbImportHtml" role="menuitem" class="tb-pro-only"><i class="fa-solid fa-file-code" aria-hidden="true"></i><span><strong>Import HTML</strong><small>Paste HTML code (Pro tool)</small></span><em class="tb-menu-tag">Pro</em></button>
        </div>
      </div>
    </div>
  </header>

  <!-- ─── Main body ─── -->
  <div class="builder-body">

    <!-- LEFT: Icon rail (five destinations) -->
    <nav class="builder-rail" id="builderRail" aria-label="Editor sections">
      <button type="button" class="rail-btn" data-rail-tab="pages" title="Choose which page to edit">
        <i class="fa-regular fa-file-lines" aria-hidden="true"></i><span>Pages</span>
      </button>
      <button type="button" class="rail-btn is-active" data-rail-tab="add" title="Add ready-made sections and elements">
        <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add</span>
      </button>
      <button type="button" class="rail-btn" data-rail-tab="brand" title="Colours and branding for the whole site">
        <i class="fa-solid fa-palette" aria-hidden="true"></i><span>Brand</span>
      </button>
      <button type="button" class="rail-btn" data-rail-tab="layers" title="Page structure: see every part of the page (Pro tool)">
        <i class="fa-solid fa-layer-group" aria-hidden="true"></i><span>Structure</span><em class="rail-pro-tag">Pro</em>
      </button>
      <span class="rail-spacer" aria-hidden="true"></span>
      <button type="button" class="rail-btn" data-rail-tab="help" title="Help, answers and tips">
        <i class="fa-regular fa-circle-question" aria-hidden="true"></i><span>Help</span>
      </button>
    </nav>

    <!-- LEFT: Blocks library -->
    <aside class="builder-panel builder-panel--left" aria-label="Add sections and elements">
      <div class="panel-head">
        <div class="panel-eyebrow">
          <span>Add to your page</span>
          <span class="count" id="blocksCount"> - </span>
        </div>
        <div class="panel-title">Add elements</div>
        <p class="panel-description">Click an element to add it, or drag it exactly where you want it.</p>
        <button type="button" class="bld-makeover-promo" id="tbMakeoverMenu" title="Build a starting layout with a few quick questions">
          <i class="fa-solid fa-wand-sparkles" aria-hidden="true"></i>
          <span><strong>Start from a ready-made page</strong><small>Answer 4 quick questions and we set up the layout</small></span>
        </button>
        <label class="panel-search">
          <i class="fa-solid fa-magnifying-glass"></i>
          <span class="sr-only">Search elements</span>
          <input type="search" id="blockSearch" placeholder="Search elements... try &quot;pricing&quot; or &quot;reviews&quot;" autocomplete="off">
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
          <li data-guide-step="save"><span>3</span><p><strong>Save, then go live</strong><small>Your draft stays private until you go live.</small></p></li>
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
      <div class="bld-my-blocks" id="bldMyBlocks" hidden>
        <div class="bld-my-blocks__head"><span>Saved sections</span><small>Saved by you</small></div>
        <div class="bld-my-blocks__grid" id="bldMyBlocksGrid"></div>
      </div>
      <div class="bld-hidden-note" id="bldHiddenNote" hidden></div>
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
      <div class="bld-hidden-banner" id="bldHiddenBanner" role="status" hidden></div>
      <div class="bld-preview-banner" id="bldVersionPreviewBanner" role="status" hidden>
        <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
        <span><strong id="bldVersionPreviewLabel">Previewing a restore point</strong> - this is not your current draft.</span>
        <button type="button" class="tb-btn" id="bldVersionPreviewRestore">Restore this version</button>
        <button type="button" class="tb-btn tb-btn--primary" id="bldVersionPreviewExit">Back to my draft</button>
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
      <div class="bld-floating-toolbar" id="bldFloatingToolbar" hidden role="toolbar" aria-label="Selected element actions">
        <button type="button" id="ftMoveUp" title="Move up" aria-label="Move up"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
        <button type="button" id="ftMoveDown" title="Move down" aria-label="Move down"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
        <button type="button" id="ftDuplicate" title="Duplicate" aria-label="Duplicate"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
        <button type="button" id="ftHideDevice" title="Hide on this device" aria-label="Hide on this device"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i></button>
        <button type="button" id="ftDelete" class="is-danger" title="Delete" aria-label="Delete"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
        <span class="ft-divider" aria-hidden="true"></span>
        <button type="button" id="ftEdit" class="is-primary" title="Edit text, picture and style" aria-label="Edit this element"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Edit</span></button>
      </div>
      <div class="canvas-footer">
        <span class="bld-breadcrumb-path" id="bldBreadcrumbPath" aria-label="Selected element path">
          <button type="button" class="bld-crumb-item" id="crumbPageRoot" title="Select the whole page"><i class="fa-solid fa-house" aria-hidden="true"></i> <span id="crumbPageName">Page</span></button>
          <span class="bld-crumb-sep" id="crumbSectionSep" hidden>&rsaquo;</span>
          <button type="button" class="bld-crumb-item" id="crumbSectionItem" hidden><span id="crumbSectionName"></span></button>
          <span class="bld-crumb-sep" id="crumbComponentSep" hidden>&rsaquo;</span>
          <button type="button" class="bld-crumb-item is-active" id="crumbComponentItem" hidden><span id="crumbComponentName"></span></button>
        </span>
        <span class="crumb" id="crumbLegacy" hidden><span id="crumbSelected">Nothing selected</span></span>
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
          <span>Edit panel</span>
          <span class="count" id="inspectorTarget"> - </span>
        </div>
        <div class="panel-title" id="inspectorTitle">Edit element</div>
        <p class="panel-description">Select something on the page to change its text, pictures, colours, spacing and more.</p>
      </div>
      <div class="selection-actions" id="selectionActions" hidden aria-label="Selected element actions">
        <button type="button" id="selectionMoveUp" title="Move element up" aria-label="Move element up"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
        <button type="button" id="selectionMoveDown" title="Move element down" aria-label="Move element down"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
        <span class="selection-actions__divider" aria-hidden="true"></span>
        <button type="button" id="selectionDuplicate" title="Duplicate element (Ctrl/Cmd+D)" aria-label="Duplicate element"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
        <button type="button" id="selectionDelete" class="is-danger" title="Delete element (Delete)" aria-label="Delete element"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
      </div>
      <nav class="panel-tabs" role="tablist">
        <button type="button" class="panel-tab is-active" data-tab="design" role="tab" aria-selected="true">Edit</button>
        <button type="button" class="panel-tab" data-tab="layers" role="tab" aria-selected="false">Page structure</button>
        <button type="button" class="panel-tab" data-tab="advanced" role="tab" aria-selected="false">Advanced</button>
      </nav>

      <div class="panel-scroll">
        <div class="panel-pane" data-pane="design">
          <p class="fi-selection-help" id="selectionHelp">
            Click an element on the page, then press the water-drop button that appears on it to open the floating style editor.
          </p>
          <button type="button" class="fi-open-style-button" id="openStyleEditorButton" disabled>
            <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2.4C12 2.4 5.2 10.6 5.2 15.2a6.8 6.8 0 0 0 13.6 0C18.8 10.6 12 2.4 12 2.4Z"/></svg>
            Open style editor
          </button>
        </div>
        <div class="panel-pane" data-pane="layers" hidden>
          <div id="layersContainer"></div>
        </div>
        <div class="panel-pane" data-pane="advanced" hidden>
          <p class="fi-advanced-warning">
            Advanced settings can break the layout. Publish validation will reject unsafe values. Style changes made here with custom selectors are NOT saved — use the Design tab for styles that persist.
          </p>
          <div id="selectorsContainer"></div>
          <div id="stylesContainer"></div>
          <div id="traitsContainer"></div>
        </div>
      </div>
    </aside>

  </div><!-- /.builder-body -->

  <!-- ─── Global Color Scheme Drawer ─── -->
  <div class="bld-color-drawer" id="bldColorDrawer" aria-label="Brand and colours">
    <div class="bld-color-drawer__head">
      <span class="bld-color-drawer__title">Brand &amp; colours</span>
      <button type="button" id="bldColorDrawerClose" class="tb-iconbtn" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="bld-color-drawer__body">
      <p style="margin:0 0 8px;font-size:11px;color:var(--bld-fg-mute);line-height:1.45;">Pick a ready-made look, or set your own colours below. The preview shows changes before anything is saved.</p>
      <div class="bld-color-presets" id="bldColorPresets" role="group" aria-label="Colour presets"></div>
      <label class="bld-color-row"><span>Main colour<small>Buttons and highlights</small></span><input type="color" id="cssPrimary"   value="#ffd700" data-color-var="--smm-primary"></label>
      <label class="bld-color-row"><span>Dark bands<small>Header and footer sections</small></span><input type="color" id="cssSecondary" value="#1a1a2e" data-color-var="--smm-secondary"></label>
      <label class="bld-color-row"><span>Success colour<small>Completed orders and badges</small></span><input type="color" id="cssAccent"    value="#10b981" data-color-var="--smm-accent"></label>
      <label class="bld-color-row"><span>Cards<small>Panels, tables and boxes</small></span><input type="color" id="cssSurface"    value="#0a0a0a" data-color-var="--smm-surface"></label>
      <label class="bld-color-row"><span>Page background<small>The space behind everything</small></span><input type="color" id="cssBg"       value="#020204" data-color-var="--smm-bg"></label>
      <label class="bld-color-row"><span>Text<small>Headings and paragraphs</small></span><input type="color" id="cssText"      value="#e2e8f0" data-color-var="--smm-text"></label>
      <label class="bld-color-row"><span>Lines &amp; borders<small>Dividers between sections</small></span><input type="color" id="cssBorder"    value="#1e293b" data-color-var="--smm-border"></label>
      <div class="bld-color-readability" id="bldColorReadability" aria-live="polite">Checking how easy your text is to read&hellip;</div>
      <div class="bld-brand-section">
        <div class="bld-brand-section__title">Font pairing</div>
        <div class="bld-font-grid" id="bldFontPairing" role="group" aria-label="Font pairing">
          <button type="button" class="bld-font-card" data-pair="modern" style="font-family:Inter,-apple-system,'Segoe UI',sans-serif;"><span>Aa</span><small>Modern</small></button>
          <button type="button" class="bld-font-card" data-pair="elegant" style="font-family:Georgia,'Times New Roman',serif;"><span>Aa</span><small>Elegant</small></button>
          <button type="button" class="bld-font-card" data-pair="friendly" style="font-family:'Segoe UI',Verdana,sans-serif;"><span>Aa</span><small>Friendly</small></button>
          <button type="button" class="bld-font-card" data-pair="classic" style="font-family:'Courier New',monospace;"><span>Aa</span><small>Classic</small></button>
        </div>
      </div>
      <div class="bld-brand-section">
        <div class="bld-brand-section__title">Button style</div>
        <div class="bld-btnstyle-row" id="bldButtonStyle" role="group" aria-label="Button style">
          <button type="button" data-style="square" title="Square corners"><span style="border-radius:0;"></span><small>Square</small></button>
          <button type="button" data-style="rounded" title="Softly rounded"><span style="border-radius:6px;"></span><small>Rounded</small></button>
          <button type="button" data-style="pill" title="Fully rounded"><span style="border-radius:999px;"></span><small>Pill</small></button>
        </div>
      </div>
      <div class="bld-brand-section">
        <div class="bld-brand-section__title">Logo &amp; favicon</div>
        <p style="margin:0 0 8px;font-size:10.5px;color:var(--bld-fg-mute);line-height:1.45;">These change your live site immediately. You will be asked to confirm.</p>
        <div class="bld-brand-uploads">
          <div class="bld-brand-upload">
            <img id="bldLogoPreview" alt="Current logo" hidden>
            <label class="tb-btn" for="bldLogoInput"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload logo</label>
            <input type="file" id="bldLogoInput" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
          </div>
          <div class="bld-brand-upload">
            <img id="bldFaviconPreview" alt="Current favicon" hidden>
            <label class="tb-btn" for="bldFaviconInput"><i class="fa-solid fa-upload" aria-hidden="true"></i> Favicon</label>
            <input type="file" id="bldFaviconInput" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
          </div>
        </div>
        <p id="bldBrandingStatus" aria-live="polite" style="margin:6px 0 0;font-size:10.5px;color:var(--bld-fg-mute);"></p>
      </div>
    </div>
    <div class="bld-color-drawer__foot">
      <p class="bld-color-drawer__hint">
        Colours, fonts and button styles are private until you press &ldquo;Make colours live&rdquo;. Logo and favicon change your live site right away.
      </p>
      <div class="bld-color-drawer__actions">
        <button type="button" id="bldColorCancel" class="tb-btn">Cancel</button>
        <button type="button" id="bldColorApply" class="tb-btn">Save colours (private)</button>
        <button type="button" id="bldColorRevert" class="tb-btn">Discard colour changes</button>
        <button type="button" id="bldColorPublish" class="tb-btn tb-btn--primary">Make colours live</button>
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
    <p class="bld-welcome__intro">Everything here is visual. Pick a page, add an element, click it to make changes, then go live when you are happy. Nothing you do can break the live site - your work stays private until you go live.</p>
    <div class="bld-welcome__steps">
      <div><span>1</span><i class="fa-regular fa-file-lines" aria-hidden="true"></i><strong>Pick a page</strong><small>Choose which page of your site to work on.</small></div>
      <div><span>2</span><i class="fa-solid fa-arrow-pointer" aria-hidden="true"></i><strong>Click anything to edit</strong><small>Select an element and change it in plain words.</small></div>
      <div><span>3</span><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i><strong>Go live when ready</strong><small>Review your changes, then publish with one click.</small></div>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldWelcomeTour"><i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i> Show me where</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldWelcomeStart">Start editing</button>
    </div>
  </div>
</div>

<!-- Spotlight overlay for the guided tour -->
<div class="bld-spotlight" id="bldSpotlight" hidden aria-hidden="true">
  <div class="bld-spotlight__hole" id="bldSpotlightHole"></div>
  <div class="bld-spotlight__tip" id="bldSpotlightTip">
    <strong id="bldSpotlightTitle">Step 1</strong>
    <span id="bldSpotlightText"></span>
    <div class="bld-spotlight__actions">
      <button type="button" class="tb-btn" id="bldSpotlightSkip">Skip tour</button>
      <button type="button" class="tb-btn" id="bldSpotlightBack" hidden>Back</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldSpotlightNext">Next</button>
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
  <div class="bld-modal__card" style="width:min(620px,95vw)">
    <div class="bld-modal__eye">Restore</div>
    <h2 class="bld-modal__title" id="bldHistoryTitle">Restore points</h2>
    <p style="font-size:12px;color:var(--bld-fg-mute);margin:0 0 10px;">These are versions of this page that were put live before. Restoring brings one back as your private draft - the live site only changes when you press <strong>Go live</strong>.</p>
    <div class="bld-modal__body" id="bldHistoryBody" style="max-height:400px;overflow-y:auto;">
      <p style="color:var(--bld-fg-mute);font-size:13px;text-align:center;padding:40px 0;">Loading restore points&hellip;</p>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldHistoryClose">Close</button>
    </div>
  </div>
</div>

<!-- Go live review -->
<div class="bld-modal" id="bldGoLiveModal" role="dialog" aria-modal="true" aria-labelledby="bldGoLiveTitle" aria-hidden="true">
  <div class="bld-modal__card bld-golive-card">
    <div class="bld-modal__eye">Ready to publish</div>
    <h2 class="bld-modal__title" id="bldGoLiveTitle">Go live with your changes?</h2>
    <p class="bld-golive-intro">Here is a quick check of what will change. Nothing is public until you confirm.</p>
    <div class="bld-golive-summary">
      <div class="bld-golive-row">
        <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
        <div><strong>Page: <span id="bldGoLivePage">this page</span></strong><span>Your saved draft replaces the live version of this page. Only this page changes - every other page stays exactly as it is.</span></div>
      </div>
      <div class="bld-golive-row">
        <i class="fa-solid fa-users" aria-hidden="true"></i>
        <div><strong>Visitors see it immediately</strong><span>Open visitors get the new page as soon as you press "Yes, go live".</span></div>
      </div>
      <div class="bld-golive-row">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <div><strong>You can undo this</strong><span>Every go-live is saved as a restore point you can return to later.</span></div>
      </div>
    </div>
    <div class="bld-golive-checks" id="bldGoLiveChecks" aria-live="polite" hidden></div>
    <div class="bld-golive-compare" id="bldGoLiveCompare" hidden>
      <div class="bld-golive-compare__head">
        <span class="bld-golive-compare__title"><i class="fa-regular fa-images" aria-hidden="true"></i> Before / after preview</span>
        <div class="bld-golive-compare__devices" role="group" aria-label="Preview device">
          <button type="button" class="is-active" data-cmp-device="desktop" aria-pressed="true">Desktop</button>
          <button type="button" data-cmp-device="phone" aria-pressed="false">Phone</button>
        </div>
      </div>
      <div class="bld-golive-compare__grid" id="bldGoLiveCompareGrid">
        <figure>
          <figcaption><span class="dot dot--live"></span> Live now</figcaption>
          <div class="bld-golive-frame"><iframe id="bldGoLiveFrameLive" title="How this page looks live right now" tabindex="-1"></iframe></div>
        </figure>
        <figure>
          <figcaption><span class="dot dot--draft"></span> After you go live</figcaption>
          <div class="bld-golive-frame"><iframe id="bldGoLiveFrameDraft" title="How this page will look after going live" tabindex="-1"></iframe></div>
        </figure>
      </div>
      <p class="bld-golive-compare__hint" id="bldGoLiveCompareHint">Loading the before / after preview&hellip;</p>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldGoLiveCancel">Keep editing</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldGoLiveConfirm">Yes, go live</button>
    </div>
  </div>
</div>

<!-- Page Makeover wizard -->
<div class="bld-modal" id="bldMakeoverModal" role="dialog" aria-modal="true" aria-labelledby="bldMakeoverTitle" aria-hidden="true">
  <div class="bld-modal__card bld-makeover-card">
    <div class="bld-modal__eye">Page makeover</div>
    <h2 class="bld-modal__title" id="bldMakeoverTitle">Give your page a fresh start</h2>
    <p class="bld-makeover-subtitle">Answer a few quick questions and we will set up a matching colour palette. Your page content stays where it is - only the colours change, and nothing goes live until you publish.</p>

    <div class="bld-makeover-step">
      <span class="bld-makeover-step__num">1</span>
      <div class="bld-makeover-step__content">
        <h3>What kind of business are you?</h3>
        <div class="bld-niche-grid">
          <label class="bld-niche-card is-selected">
            <input type="radio" name="mkNiche" value="general" checked>
            <i class="fa-solid fa-star card-icon" aria-hidden="true"></i>
            <span class="card-meta"><strong>General SMM</strong><small>Followers, likes, views for everyone</small></span>
          </label>
          <label class="bld-niche-card">
            <input type="radio" name="mkNiche" value="instagram">
            <i class="fa-brands fa-instagram card-icon" aria-hidden="true"></i>
            <span class="card-meta"><strong>Instagram focused</strong><small>Reels, likes and story views</small></span>
          </label>
          <label class="bld-niche-card">
            <input type="radio" name="mkNiche" value="youtube">
            <i class="fa-brands fa-youtube card-icon" aria-hidden="true"></i>
            <span class="card-meta"><strong>YouTube focused</strong><small>Views, watch time and subs</small></span>
          </label>
          <label class="bld-niche-card">
            <input type="radio" name="mkNiche" value="reseller">
            <i class="fa-solid fa-server card-icon" aria-hidden="true"></i>
            <span class="card-meta"><strong>API / reseller</strong><small>Wholesale and automation</small></span>
          </label>
        </div>
      </div>
    </div>

    <div class="bld-makeover-step">
      <span class="bld-makeover-step__num">2</span>
      <div class="bld-makeover-step__content">
        <h3>Pick a colour mood</h3>
        <div class="bld-palette-grid">
          <label class="bld-palette-card is-selected">
            <input type="radio" name="mkPalette" value="gold" checked>
            <span class="palette-swatches" aria-hidden="true"><span style="background:#ffd700"></span><span style="background:#1a1a2e"></span><span style="background:#10b981"></span></span>
            <strong>Gold dark</strong>
          </label>
          <label class="bld-palette-card">
            <input type="radio" name="mkPalette" value="cyan">
            <span class="palette-swatches" aria-hidden="true"><span style="background:#06b6d4"></span><span style="background:#0f172a"></span><span style="background:#8b5cf6"></span></span>
            <strong>Ocean</strong>
          </label>
          <label class="bld-palette-card">
            <input type="radio" name="mkPalette" value="purple">
            <span class="palette-swatches" aria-hidden="true"><span style="background:#a855f7"></span><span style="background:#18181b"></span><span style="background:#ec4899"></span></span>
            <strong>Midnight</strong>
          </label>
          <label class="bld-palette-card">
            <input type="radio" name="mkPalette" value="emerald">
            <span class="palette-swatches" aria-hidden="true"><span style="background:#10b981"></span><span style="background:#064e3b"></span><span style="background:#84cc16"></span></span>
            <strong>Emerald</strong>
          </label>
        </div>
      </div>
    </div>

    <div class="bld-makeover-step">
      <span class="bld-makeover-step__num">3</span>
      <div class="bld-makeover-step__content">
        <h3>How should the page feel?</h3>
        <div class="bld-layout-grid">
          <label class="bld-layout-card is-selected">
            <input type="radio" name="mkLayout" value="bold" checked>
            <span class="layout-badge">Popular</span>
            <strong>Bold and direct</strong>
            <small>Big headline, strong call to action. Works for most panels.</small>
          </label>
          <label class="bld-layout-card">
            <input type="radio" name="mkLayout" value="calm">
            <strong>Calm and premium</strong>
            <small>Softer colours and more breathing room.</small>
          </label>
        </div>
      </div>
    </div>

    <div class="bld-makeover-step">
      <span class="bld-makeover-step__num">4</span>
      <div class="bld-makeover-step__content">
        <h3>Ready when you are</h3>
        <p style="margin:0;font-size:12px;color:var(--bld-fg-mute);">Press <strong>Apply makeover</strong> to preview the new colours on this page. You can still change everything afterwards, and nothing becomes public until you press Go live.</p>
        <div style="margin-top:12px;">
          <label class="fi-label" for="bldMakeoverTemplate" style="display:block;margin:0 0 6px;font-size:11px;color:var(--bld-fg-mute);text-transform:uppercase;letter-spacing:.5px;">Start from a ready-made layout (optional)</label>
          <select id="bldMakeoverTemplate" style="width:100%;background:var(--bld-bg-deep);color:var(--bld-fg);border:1px solid var(--bld-line);border-radius:8px;padding:8px 10px;font-size:12px;">
            <option value="">- Keep my current content -</option>
          </select>
          <div style="display:flex;gap:14px;margin-top:8px;font-size:11.5px;color:var(--bld-fg-soft);">
            <label style="display:flex;align-items:center;gap:5px;"><input type="radio" name="mkTemplateMode" value="replace" checked> Replace this page</label>
            <label style="display:flex;align-items:center;gap:5px;"><input type="radio" name="mkTemplateMode" value="append"> Add to the bottom</label>
          </div>
        </div>
      </div>
    </div>

    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldMakeoverCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldMakeoverApply">Apply makeover</button>
    </div>
  </div>
</div>

<!-- AI headline helper popover -->
<div class="bld-ai-popover" id="bldAiPopover" hidden role="dialog" aria-label="Writing suggestions">
  <div class="bld-ai-popover__head">
    <span><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Writing suggestions</span>
    <button type="button" id="bldAiPopoverClose" aria-label="Close suggestions">&times;</button>
  </div>
  <div class="bld-ai-popover__tabs" role="tablist" aria-label="Suggestion tone">
    <button type="button" data-ai-tone="growth" class="is-active">Grow faster</button>
    <button type="button" data-ai-tone="trust">Build trust</button>
    <button type="button" data-ai-tone="wholesale">Wholesale</button>
    <button type="button" data-ai-tone="cta">Call to action</button>
  </div>
  <div class="bld-ai-popover__list" id="bldAiSuggestionsList"></div>
</div>

<!-- Save to My blocks -->
<div class="bld-modal" id="bldMyBlockModal" role="dialog" aria-modal="true" aria-labelledby="bldMyBlockTitle" aria-hidden="true">
  <div class="bld-modal__card" style="width:min(420px,95vw)">
    <div class="bld-modal__eye">Saved sections</div>
    <h2 class="bld-modal__title" id="bldMyBlockTitle">Save this section for reuse</h2>
    <p style="font-size:12px;color:var(--bld-fg-mute);margin:0 0 10px;">Give it a name. You can drop it onto any page later from the Add panel.</p>
    <input type="text" id="bldMyBlockName" placeholder="e.g. Summer sale hero" maxlength="60" style="width:100%;box-sizing:border-box;background:var(--bld-bg-deep);color:var(--bld-fg);border:1px solid var(--bld-line);border-radius:8px;padding:9px 10px;font-size:13px;">
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldMyBlockCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldMyBlockSave">Save section</button>
    </div>
  </div>
</div>

<!-- Phone preview -->
<div class="bld-modal" id="bldPhoneModal" role="dialog" aria-modal="true" aria-labelledby="bldPhoneTitle" aria-hidden="true">
  <div class="bld-modal__card bld-phone-card" style="width:min(430px,95vw)">
    <div class="bld-modal__eye">Open on your phone</div>
    <h2 class="bld-modal__title" id="bldPhoneTitle">Continue on your phone</h2>
    <p class="bld-phone-intro">Scan the code with your phone camera, then sign in as an admin to keep editing. Your work stays private - only signed-in admins can open this.</p>
    <div class="bld-phone-body">
      <div class="bld-phone-qr"><img id="bldPhoneQr" alt="QR code that opens this editor on your phone" width="168" height="168" loading="lazy"></div>
      <div class="bld-phone-link">
        <label class="fi-label" for="bldPhoneUrl">Editor address</label>
        <input type="text" id="bldPhoneUrl" readonly>
        <button type="button" class="tb-btn" id="bldPhoneCopy"><i class="fa-regular fa-copy" aria-hidden="true"></i> Copy link</button>
      </div>
    </div>
    <p class="bld-phone-fallback" id="bldPhoneFallback" hidden>The QR image could not be loaded. Copy the link below instead.</p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldPhoneClose">Close</button>
    </div>
  </div>
</div>

<!-- Help drawer -->
<aside class="bld-help-drawer" id="bldHelpDrawer" aria-label="Help" aria-hidden="true">
  <div class="bld-help-drawer__head">
    <span class="bld-help-drawer__title"><i class="fa-regular fa-circle-question" aria-hidden="true"></i> Help &amp; guide</span>
    <button type="button" id="bldHelpClose" class="tb-iconbtn" aria-label="Close help"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
  </div>
  <div class="bld-help-drawer__body">
    <label class="panel-search bld-help-drawer__search">
      <i class="fa-solid fa-magnifying-glass"></i>
      <span class="sr-only">Search help</span>
      <input type="search" id="bldHelpSearch" placeholder="Search help... try “publish” or “picture”" autocomplete="off">
    </label>
    <div class="bld-help-drawer__list" id="bldHelpList">
      <div class="bld-help-item" data-help-keys="headline text edit change click">
        <strong>How do I change my headline?</strong>
        <p>Click the headline right on the preview, then type in the Edit panel on the right. Your change is saved as a private draft automatically.</p>
      </div>
      <div class="bld-help-item" data-help-keys="add section element block new">
        <strong>How do I add a new section?</strong>
        <p>Open the <b>Add</b> tab on the left and click a ready-made section. It is added below what you have selected. You can also drag it exactly where you want.</p>
      </div>
      <div class="bld-help-item" data-help-keys="picture image upload photo">
        <strong>How do I change a picture?</strong>
        <p>Select the picture, open the Edit panel and paste a new image address. Always write short alt text so visitors who cannot see the image still understand it.</p>
      </div>
      <div class="bld-help-item" data-help-keys="colour color brand palette theme">
        <strong>How do I change my colours?</strong>
        <p>Open <b>Brand</b> on the left rail. Pick a preset or set your own colours, then press Save draft and Go live when you are happy.</p>
      </div>
      <div class="bld-help-item" data-help-keys="publish live go public">
        <strong>What happens when I press Go live?</strong>
        <p>You get a review screen first. Only when you confirm does the public page change. Every go-live creates a restore point you can return to.</p>
      </div>
      <div class="bld-help-item" data-help-keys="mistake undo restore back">
        <strong>I made a mistake - how do I undo it?</strong>
        <p>Press Ctrl + Z (or the undo arrow at the top). For bigger mistakes, open <b>Restore points</b> from the ⋯ menu and bring back an earlier version.</p>
      </div>
      <div class="bld-help-item" data-help-keys="hidden phone mobile device disappear">
        <strong>Something disappeared on phone preview</strong>
        <p>Some items are set to hide on small screens. Switch the device to Phone and look for dashed ghost outlines - select one and switch it back on in Edit › Show hide.</p>
      </div>
      <div class="bld-help-item" data-help-keys="safety break live site risk">
        <strong>Can I break my live website?</strong>
        <p>No. While you work you only change a private draft. Your visitors keep seeing the current live page until you press Go live, and everything can be undone.</p>
      </div>
      <div class="bld-help-empty" id="bldHelpEmpty" hidden>
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <strong>No answers found</strong>
        <span>Try a shorter search, or contact support from the button below.</span>
      </div>
    </div>
    <?php
    // Video guide slots. The player switches on automatically as soon as the
    // clip file exists (checked here so no failed requests hit the console).
    $builderHelpVideos = [
        ["id" => "change-your-headline", "title" => "Change your headline"],
        ["id" => "add-a-section", "title" => "Add a new section"],
        [
            "id" => "change-brand-colours",
            "title" => "Change your brand colours",
        ],
        ["id" => "go-live-safely", "title" => "Go live safely"],
    ];
    ?>
    <div class="bld-help-videos" id="bldHelpVideos">
      <p class="bld-help-videos__title"><i class="fa-solid fa-clapperboard" aria-hidden="true"></i> Video guides</p>
      <?php foreach ($builderHelpVideos as $builderHelpVideo): ?>
        <?php
        $builderHelpVideoRel =
            "assets/videos/builder/" . $builderHelpVideo["id"] . ".mp4";
        $builderHelpVideoExists =
            (defined("PATH") &&
                is_file(PATH . "/public/" . $builderHelpVideoRel)) ||
            (defined("PATH") && is_file(PATH . "/" . $builderHelpVideoRel));
        ?>
        <div class="bld-help-video" data-help-video="<?= htmlspecialchars(
            $builderHelpVideo["id"],
            ENT_QUOTES,
            "UTF-8",
        ) ?>">
          <video controls preload="<?= $builderHelpVideoExists
              ? "metadata"
              : "none" ?>" src="<?= htmlspecialchars(
    site_url($builderHelpVideoRel),
    ENT_QUOTES,
    "UTF-8",
) ?>" aria-label="Video: <?= htmlspecialchars(
    $builderHelpVideo["title"],
    ENT_QUOTES,
    "UTF-8",
) ?>"<?= $builderHelpVideoExists ? "" : " hidden" ?>></video>
          <div class="bld-help-video__info"><strong><?= htmlspecialchars(
              $builderHelpVideo["title"],
              ENT_QUOTES,
              "UTF-8",
          ) ?></strong><span>30 seconds</span></div>
          <?php if (!$builderHelpVideoExists): ?>
            <p class="bld-help-video__missing">This clip has not been recorded yet. Save it as <code><?= htmlspecialchars(
                $builderHelpVideoRel,
                ENT_QUOTES,
                "UTF-8",
            ) ?></code> and mirror it to <code>public/<?= htmlspecialchars(
    $builderHelpVideoRel,
    ENT_QUOTES,
    "UTF-8",
) ?></code> to switch it on.</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="bld-help-drawer__foot">
    <button type="button" class="tb-btn" id="bldHelpTour"><i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i> Replay the 30-second tour</button>
    <button type="button" class="tb-btn" id="bldHelpShortcuts"><i class="fa-solid fa-keyboard" aria-hidden="true"></i> Keyboard shortcuts</button>
    <a class="tb-btn" id="bldHelpSupport" href="<?= htmlspecialchars(site_url('admin/tickets'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-regular fa-life-ring" aria-hidden="true"></i> Contact support</a>
    <button type="button" class="tb-btn" id="bldHelpWelcome"><i class="fa-regular fa-lightbulb" aria-hidden="true"></i> Show getting started</button>
  </div>
</aside>

<!-- Keyboard Shortcuts Help -->
<div class="bld-modal" id="bldShortcutsModal" role="dialog" aria-modal="true" aria-labelledby="bldShortcutsTitle" aria-hidden="true">
  <div class="bld-modal__card">
    <div class="bld-modal__eye">Editor guide</div>
    <h2 class="bld-modal__title" id="bldShortcutsTitle">Help &amp; keyboard shortcuts</h2>
    <div class="bld-modal__body" style="column-count:2;column-gap:24px;">
      <p style="column-span:all;margin-top:0;"><strong>New here?</strong> Add elements from the left, click anything on the page to edit it on the right, save your private draft, and go live only when it is ready for visitors.</p>
      <table style="width:100%;font-size:12px;border-collapse:collapse">
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Save draft</td><td><kbd>Ctrl/Cmd + S</kbd></td></tr>
                <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Go live</td><td><kbd>Ctrl/Cmd + Shift + S</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Duplicate selected section or element</td><td><kbd>Ctrl/Cmd + D</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Search everything</td><td><kbd>Ctrl/Cmd + K</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Move selected element</td><td><kbd>Alt + &uarr;/&darr;</kbd></td></tr>
                <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Undo</td><td><kbd>Ctrl/Cmd + Z</kbd></td></tr>
                <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Redo</td><td><kbd>Ctrl/Cmd + Shift + Z</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Close modal</td><td><kbd>Escape</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">This help</td><td><kbd>?</kbd></td></tr>
        <tr><td style="padding:4px 8px 4px 0;color:var(--bld-fg-mute)">Delete selected section or element</td><td><kbd>Delete</kbd></td></tr>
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

<!-- Getting started checklist (floating) -->
<div class="bld-checklist" id="bldChecklist" aria-label="Getting started checklist">
  <button type="button" class="bld-checklist__head" id="bldChecklistToggle" aria-expanded="true">
    <span class="bld-checklist__title"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Getting started <span class="bld-checklist__count" id="bldChecklistProgress">0/5</span></span>
    <i class="fa-solid fa-chevron-down bld-checklist__chevron" id="bldChecklistChevron" aria-hidden="true"></i>
  </button>
  <div class="bld-checklist__body">
    <label class="bld-checklist__item"><input type="checkbox" id="chkStep1" disabled> Add your first section</label>
    <label class="bld-checklist__item"><input type="checkbox" id="chkStep2" disabled> Click something to edit it</label>
    <label class="bld-checklist__item"><input type="checkbox" id="chkStep4" disabled> Check the phone view</label>
    <label class="bld-checklist__item"><input type="checkbox" id="chkStep5" disabled> Save and go live</label>
  </div>
</div>

<!-- Custom confirm modal (publish + leave) -->
<div class="bld-modal" id="bldModal" role="dialog" aria-modal="true" aria-labelledby="bldModalTitle" aria-hidden="true">
  <div class="bld-modal__card">
    <div class="bld-modal__eye" id="bldModalEye">Confirm</div>
    <h2 class="bld-modal__title" id="bldModalTitle">Publish layout?</h2>
    <p  class="bld-modal__body"  id="bldModalBody"></p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldModalThird" hidden></button>
      <button type="button" class="tb-btn" id="bldModalCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldModalConfirm">Confirm</button>
    </div>
  </div>
</div>

<!-- Floating style editor (opened from the canvas water-drop button) -->
<div class="bld-style-modal" id="styleEditorModal" hidden role="dialog" aria-label="Edit styles">
  <div class="bld-style-modal__card">
    <div class="bld-style-modal__head">
      <span class="bld-style-modal__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="14" height="14" focusable="false"><path fill="currentColor" d="M12 2.4C12 2.4 5.2 10.6 5.2 15.2a6.8 6.8 0 0 0 13.6 0C18.8 10.6 12 2.4 12 2.4Z"/></svg>
      </span>
      <div class="bld-style-modal__titles">
        <span class="bld-style-modal__eye">Edit styles</span>
        <span class="bld-style-modal__target" id="styleEditorTarget">No element selected</span>
      </div>
      <button type="button" class="bld-style-modal__close" id="styleEditorClose" aria-label="Close style editor"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="bld-style-modal__body">
      <div id="friendlyInspector"></div>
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
    "assets/js/builder/i18n-en.js",
) ?>?v=<?= $builderAssetVersion("assets/js/builder/i18n-en.js") ?>"></script>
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
