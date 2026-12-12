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
// Cache-busted script URL and content type (Round 3 / F10): prefer the
// minified build when `npm run build:builder` has produced it; plain
// sources keep working when it has not.
$builderScriptVersion = static function (string $relativePath) use (
    $builderAssetVersion,
): string {
    $minRelative = preg_replace("/\.js$/", ".min.js", $relativePath);
    $absoluteMin =
        dirname(__DIR__, 4) .
        DIRECTORY_SEPARATOR .
        str_replace("/", DIRECTORY_SEPARATOR, (string) $minRelative);
    $chosen =
        $minRelative && is_file($absoluteMin) ? $minRelative : $relativePath;

    return site_url($chosen) . "?v=" . $builderAssetVersion($chosen);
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
$builderPreviewSnapshotStatus = [];
if (
    isset($builderSchemaStatus) &&
    function_exists("themeBuilderPreviewSnapshotStatus")
) {
    $snapshotConn =
        isset($conn) ? $conn : ($GLOBALS["conn"] ?? null);
    if (is_object($snapshotConn)) {
        try {
            $builderPreviewSnapshotStatus = themeBuilderPreviewSnapshotStatus(
                $snapshotConn,
            );
        } catch (Throwable $e) {
            $builderPreviewSnapshotStatus = [
                "ready" => false,
                "reason" => "Preview snapshot availability could not be " .
                    "checked.",
            ];
        }
    }
}
if (!$builderPreviewSnapshotStatus) {
    $builderPreviewSnapshotStatus = [
        "ready" => false,
        "reason" => "Preview snapshot availability was not reported " .
            "by the server.",
    ];
}
$bootstrap = [
    "accountId" => (int) ($user["client_id"] ?? 0),
    "siteUrl" => site_url(),
    "csrf" => $_SESSION["csrf_token"] ?? "",
    "csrfRefreshUrl" => site_url(
        "admin/appearance/themes/" . $builderTheme . "/builder/csrf",
    ),
    "themeName" => $builderTheme,
    "initialPage" => $builderPageSlug,
    "builderAllowedProps" => themeBuilderAllowedComponentPropNames(),
    "themeAssetBase" => "assets/" . rawurlencode($builderTheme) . "/",
    "builderPages" => $builderPageMap,
    "builderPageCss" => $builderPageCssMap,
    "builderSections" => $builderSections,
    // Logo and favicon drafts need migration 20261110_brand_image_drafts.
    "brandImageDrafts" =>
        (isset($conn) && function_exists("themeBuilderBrandImageColumnsReady"))
            ? themeBuilderBrandImageColumnsReady($conn)
            : false,
    "builderSchemaVersion" => THEME_BUILDER_SCHEMA_VERSION,
    "builderMode" => THEME_BUILDER_MODE,
    "builderBlockPolicies" => $builderBlockPolicies,
    "builderBaseNodes" => $builderBaseNodes,
    // Data-list blocks render live rows on the storefront and ignore saved
    // children; the builder mirrors that so preview snapshots are not saved.
    "builderDynamicPreviewBlocks" =>
        function_exists("themeBuilderDynamicRenderIgnoredTypes")
            ? themeBuilderDynamicRenderIgnoredTypes()
            : [],
    // Optional preview snapshot table (F05/F06): availability is reported
    // without joining the global schemaReady blocking gate.
    "previewSnapshotReady" =>
        (bool) ($builderPreviewSnapshotStatus["ready"] ?? false),
    "previewSnapshotUnavailableReason" =>
        $builderPreviewSnapshotStatus["reason"] ?? null,
    "schemaReady" => $builderSchemaStatus["ready"] ?? false,
    "schemaVersion" => $builderSchemaStatus["version"] ?? 0,
    "schemaMissing" => $builderSchemaStatus["missing"] ?? [],
    "assetManifest" => themeBuilderAssetManifest(
        "core/temp/client/" . $builderTheme . "/",
    ),
    "canvasViewport" => themeBuilderCanvasViewportConfig(),
];

// Easy Studio is the default for the Perfect theme. It needs the same gates as
// the guided workspace, computed here because <body> carries the class.
$builderEasyStudio = ($_GET["designer"] ?? "new") !== "classic"
    && $builderTheme === "Perfect"
    && ($_GET["workspace"] ?? "guided") !== "classic"
    && ($_GET["studio"] ?? "easy") !== "guided";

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
<body class="builder-active<?= $builderEasyStudio ? " bld-easy" : "" ?>">
<script>
  // Apply the saved Simple/Pro mode before first paint so the Advanced tab
  // and other Pro-only chrome can never flash in front of a non-technical
  // user, and stay hidden even if the main editor script is slow to boot.
  (function () {
    var mode = "simple";
    try {
      mode = window.localStorage.getItem("rp_bld_mode") || "simple";
    } catch (e) {}
    document.body.classList.add(
      mode === "pro" ? "bld-mode-pro" : "bld-mode-simple",
    );
  })();
</script>

<?php
  // Designer v2 is the default (plan step 6.6). ?designer=classic opens the previous builder.
  $designerV2 = ($_GET["designer"] ?? "new") !== "classic";
  $guidedWorkspace = $designerV2
      && $builderTheme === "Perfect"
      && ($_GET["workspace"] ?? "guided") !== "classic";
  $builderPageGroups = [
    "Customer area" => ["dashboard", "neworder", "massorder", "orders", "completed-orders", "services", "subscriptions", "dripfeeds", "refill", "addfunds", "transferfunds", "affiliates", "tickets", "viewticket", "api", "child-panels", "kupon"],
    "Sign-in pages" => ["login", "signup", "resetpassword", "verify"],
    "Shared parts" => ["header", "footer"],
    "Content pages" => ["blog", "blogpost", "terms", "faq", "404"],
  ];
  $builderGroupedPageMap = [];
  $builderGroupedAssigned = [];
  foreach ($builderPageGroups as $groupLabel => $groupSlugs) {
    foreach ($groupSlugs as $groupSlug) {
      if (isset($builderPageMap[$groupSlug])) {
        $builderGroupedPageMap[$groupLabel][$groupSlug] = $builderPageMap[$groupSlug];
        $builderGroupedAssigned[$groupSlug] = true;
      }
    }
  }
  foreach ($builderPageMap as $otherSlug => $otherLabel) {
    if (!isset($builderGroupedAssigned[$otherSlug])) {
      $builderGroupedPageMap["Your pages"][$otherSlug] = $otherLabel;
    }
  }
?>
<div class="builder-shell<?= $designerV2 ? " bld-designer-v2" : "" ?><?= $guidedWorkspace ? " bld-guided" : "" ?>" id="builderShell">

  <a href="#gjs-editor" class="bld-skip-link">Skip to canvas</a>
<?php if ($designerV2): ?>
  <section class="bld-home" id="bldStudioHome" aria-labelledby="bldHomeTitle"<?= isset($_GET["page"]) ? " hidden" : "" ?>>
    <div class="bld-home__inner">
<?php if ($builderEasyStudio): ?>
      <header class="bld-home__header">
        <div>
          <a class="bld-home__back" href="<?= htmlspecialchars($urlBack, ENT_QUOTES) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Themes</a>
          <span class="bld-home__theme"><?= $builderThemeEsc ?></span>
<?php endif; ?>
      <h1 class="bld-home__title" tabindex="-1" id="bldHomeTitle" data-i18n="designer.home.title">Website designer</h1>
<?php if ($builderEasyStudio): ?>
        </div>
        <button type="button" class="tb-btn tb-btn--primary" id="bldHomeContinue">Open editor <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
      </header>
<?php else: ?>
      <p class="bld-home__lead">Pick a task to start editing your website.</p>
<?php endif; ?>
      <div class="bld-wizard" id="bldWizard" role="region" aria-label="Setup guide" hidden>
        <div class="bld-wizard__step" data-wizard-step="1">
          <h2 class="bld-wizard__title">Choose a starting look</h2>
          <p class="bld-wizard__copy">Step 1 of 3. Select a palette to save it privately. You can change it any time.</p>
          <div class="bld-home__kit-grid">
            <button type="button" class="bld-home__kit" data-kit="gold"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#ffd700"></span><strong>Gold dark</strong></button>
            <button type="button" class="bld-home__kit" data-kit="clean"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#2563eb"></span><strong>Clean white</strong></button>
            <button type="button" class="bld-home__kit" data-kit="ocean"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#06b6d4"></span><strong>Ocean</strong></button>
            <button type="button" class="bld-home__kit" data-kit="emerald"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#10b981"></span><strong>Emerald</strong></button>
          </div>
          <div class="bld-wizard__actions"><button type="button" class="tb-btn tb-btn--primary" data-wizard-next>Next</button><button type="button" class="tb-btn" data-wizard-skip>Skip for now</button></div>
        </div>
        <div class="bld-wizard__step" data-wizard-step="2" hidden>
          <h2 class="bld-wizard__title">Check it on a phone</h2>
          <p class="bld-wizard__copy">Step 2 of 3. Preview your saved draft on a phone before publishing.</p>
          <div class="bld-wizard__actions"><button type="button" class="tb-btn" data-goal="phone">Open phone preview</button><button type="button" class="tb-btn tb-btn--primary" data-wizard-next>Next</button></div>
        </div>
        <div class="bld-wizard__step" data-wizard-step="3" hidden>
          <h2 class="bld-wizard__title">Your changes are private for now</h2>
          <p class="bld-wizard__copy">Step 3 of 3. Customers keep seeing the live site until you publish.</p>
          <div class="bld-wizard__actions"><button type="button" class="tb-btn tb-btn--primary" data-goal="publish">Publish now</button><button type="button" class="tb-btn" data-wizard-finish>Look around first</button></div>
        </div>
      </div>
<?php if ($builderEasyStudio): ?>
      <div class="bld-home__main">
<?php endif; ?>
      <form class="bld-home__search" id="bldHomeSearchForm" role="search">
        <label for="bldHomeSearch" class="bld-home__search-label" data-i18n="designer.home.searchLabel">Search for what you want to do</label>
        <input type="search" id="bldHomeSearch" class="bld-home__search-input" placeholder="For example: change my logo, publish, phone, undo" data-i18n-placeholder="designer.home.searchPlaceholder" autocomplete="off" aria-describedby="bldHomeSearchHint">
        <button type="submit" class="tb-btn bld-home__match" id="bldHomeSearchMatch" hidden></button>
<?php if ($guidedWorkspace): ?>
        <div class="bld-task-examples" role="group" aria-label="Example tasks">
          <button type="button" class="tb-btn" data-task-example="change my logo">Change my logo</button>
          <button type="button" class="tb-btn" data-task-example="add a banner">Add a banner</button>
          <button type="button" class="tb-btn" data-task-example="preview on phone">Preview on phone</button>
        </div>
<?php endif; ?>
        <p class="bld-home__search-hint" id="bldHomeSearchHint" aria-live="polite"></p>
      </form>
      <h2 class="bld-home__subtitle" data-i18n="designer.home.question">What would you like to do?</h2>
      <div class="bld-home__grid">
        <button type="button" class="bld-home__card" data-goal="look"><i class="fa-solid fa-palette" aria-hidden="true"></i><strong data-i18n="designer.card.look">Change my colours and logo</strong><small>One change updates the whole site</small></button>
        <button type="button" class="bld-home__card" data-goal="pages"><i class="fa-solid fa-file-pen" aria-hidden="true"></i><strong data-i18n="designer.card.pages">Edit a page</strong><small>Change words, pictures and sections</small></button>
        <button type="button" class="bld-home__card" data-goal="add"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i><strong data-i18n="designer.card.add">Add an announcement or section</strong><small>Banners, pricing, FAQ and more</small></button>
        <button type="button" class="bld-home__card" data-goal="phone"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i><strong data-i18n="designer.card.phone">See it on my phone</strong><small>Scan a code with your camera</small></button>
        <button type="button" class="bld-home__card" data-goal="makeover"><i class="fa-solid fa-layer-group" aria-hidden="true"></i><strong data-i18n="designer.card.makeover">Start from a ready-made page</strong><small>Answer 4 quick questions</small></button>
        <button type="button" class="bld-home__card" data-goal="history"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><strong data-i18n="designer.card.history">Go back to an earlier version</strong><small>Restore a version you published</small></button>
        <button type="button" class="bld-home__card" data-goal="help"><i class="fa-regular fa-circle-question" aria-hidden="true"></i><strong data-i18n="designer.card.help">Get help</strong></button>
        <button type="button" class="bld-home__card" data-goal="pro"><i class="fa-solid fa-sliders" aria-hidden="true"></i><strong data-i18n="designer.card.pro">Pro tools (optional)</strong></button>
      </div>
<?php if ($builderEasyStudio): ?>
      </div>
      <aside class="bld-home__sidebar" aria-label="Website status and setup">
<?php endif; ?>
      <div class="bld-home__status" id="bldHomeStatus" data-state="live" role="status">
        <span class="bld-home__dot" aria-hidden="true"></span>
        <span class="bld-home__status-text" id="bldHomeStatusText">Checking your website&hellip;</span>
        <button type="button" class="tb-btn" data-goal="view" data-i18n="designer.home.viewSite">View my website</button>
      </div>
      <div class="bld-home__next">
        <div class="bld-home__next-label" data-i18n="designer.home.nextLabel">Recommended next step</div>
        <div class="bld-home__next-card">
          <span id="bldHomeNextText">Add your best-selling services to the home page.</span>
          <button type="button" class="tb-btn tb-btn--primary" id="bldHomeNextBtn" data-goal="add">Do it</button>
        </div>
      </div>
      <div class="bld-home__kits">
        <div class="bld-home__next-label">Start with a look <small>Saved as private changes. Nothing goes live until you publish.</small></div>
        <div class="bld-home__kit-grid">
          <button type="button" class="bld-home__kit" data-kit="gold"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#ffd700"></span><strong>Gold dark</strong><small>Bold, for sales pages</small></button>
          <button type="button" class="bld-home__kit" data-kit="clean"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#2563eb"></span><strong>Clean white</strong><small>Light and trustworthy</small></button>
          <button type="button" class="bld-home__kit" data-kit="ocean"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#06b6d4"></span><strong>Ocean</strong><small>Cool and modern</small></button>
          <button type="button" class="bld-home__kit" data-kit="emerald"><span class="bld-home__kit-swatch" aria-hidden="true" style="background:#10b981"></span><strong>Emerald</strong><small>Fresh and friendly</small></button>
        </div>
      </div>
      <div class="bld-home__setup">
        <div class="bld-home__next-label">Setup progress <span id="bldHomeSetupCount">0 of 4</span></div>
        <ol class="bld-home__steps" aria-label="Setup steps">
          <li data-home-step="1"><span class="bld-home__tick" aria-hidden="true"></span>Add your first section</li>
          <li data-home-step="2"><span class="bld-home__tick" aria-hidden="true"></span>Click something to edit it</li>
          <li data-home-step="4"><span class="bld-home__tick" aria-hidden="true"></span>Check the phone view</li>
          <li data-home-step="5"><span class="bld-home__tick" aria-hidden="true"></span>Publish your changes</li>
        </ol>
      </div>
      <p class="bld-home__role-note" id="bldHomeRoleNote" hidden>You can edit and save privately. Only the site owner can publish your changes.</p>
      <div class="bld-home__team" id="bldHomeTeam" hidden>
        <div class="bld-home__next-label">Team roles <small>Designers can edit and save. Only owners publish.</small></div>
        <ul class="bld-home__team-list" id="bldHomeTeamList" aria-label="Team roles"></ul>
        <p class="bld-home__team-status" id="bldHomeTeamStatus" aria-live="polite"></p>
      </div>
      <div class="bld-home__activity">
        <div class="bld-home__next-label">Recent publishes</div>
        <ul class="bld-home__activity-list" id="bldHomeActivity" aria-label="Recent publishes"><li>Loading&hellip;</li></ul>
      </div>
<?php if ($builderEasyStudio): ?>
      </aside>
<?php endif; ?>
    </div>
  </section>
<?php endif; ?>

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
      <button type="button" class="tb-iconbtn tb-theme-toggle" id="tbThemeToggle" aria-pressed="false" title="Switch to the light editor" aria-label="Switch between light and dark editor">
        <i class="fa-regular fa-sun" id="tbThemeToggleIcon" aria-hidden="true"></i>
      </button>
    </div>

    <div class="tb-right">
      <button type="button" class="tb-command-trigger" id="tbCommandPalette" title="Search pages, elements, and actions (Ctrl/Cmd+K)">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <span>Search</span><kbd>Ctrl K</kbd>
      </button>
      <?php if ($guidedWorkspace): ?>
      <div class="bld-save-summary" id="bldSaveSummaryGroup" role="status" aria-live="polite" aria-atomic="true">
        <strong id="bldSaveSummary">Opening your page…</strong>
        <span id="bldSaveExplanation">Editing starts when the preview is ready.</span>
        <button type="button" id="bldSummaryRetry" class="tb-btn" hidden>Retry saving</button>
        <button type="button" id="bldSummaryStyle" class="tb-btn" hidden>Open Site style</button>
      </div>
<?php endif; ?>
      <span class="tb-status tb-status-chip" id="tbStatus" data-state="idle" aria-live="polite" title="Your save state - click to review changes that are not live yet">
        <span class="dot"></span><span class="label">All changes saved</span>
        <span class="tb-status__pending" id="tbStatusPending" data-pending="0"></span>
        <span class="last-save" aria-hidden="true"></span>
      </span>
      <span class="tb-status-ts" id="tbTimestamp"></span>

      <button type="button" class="tb-iconbtn" id="tbUndo" title="Undo (Ctrl/Cmd+Z)" aria-label="Undo" disabled>
        <i class="fa-solid fa-rotate-left"></i>
      </button>
      <button type="button" class="tb-iconbtn" id="tbRedo" title="Redo (Ctrl/Cmd+Shift+Z)" aria-label="Redo" disabled>
        <i class="fa-solid fa-rotate-right"></i>
      </button>



      <button type="button" class="tb-btn tb-btn--ghost" id="tbPreviewMode" aria-pressed="false" title="Preview the page without editor controls">
        <i class="fa-regular fa-eye" aria-hidden="true"></i><span>Preview</span>
      </button>
      <button type="button" class="tb-btn" id="tbSave" title="Saves privately. Visitors do not see this until you Go live. (Ctrl/Cmd+S)">
        <i class="fa-regular fa-floppy-disk"></i><span>Save</span>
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
          <button type="button" id="tbPhonePreview" role="menuitem"><i class="fa-solid fa-qrcode" aria-hidden="true"></i><span><strong>Preview on your phone</strong><small>Scan a code to see your saved draft</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Versions</div>
          <button type="button" id="tbHistory" role="menuitem"><i class="fa-solid fa-timeline" aria-hidden="true"></i><span><strong>Restore points</strong><small>Go back to a version you saved before</small></span></button>
          <button type="button" id="tbRevert" role="menuitem" class="is-danger"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><strong>Go back to the live version</strong><small>Discard your unsaved draft changes</small></span></button>
          <button type="button" id="tbColorScheme" role="menuitem" hidden><i class="fa-solid fa-palette" aria-hidden="true"></i><span><strong>Brand &amp; colours</strong><small>Open Brand from the left bar</small></span></button>
          <div class="tb-more-menu__label tb-pro-only" role="presentation">View</div>
          <button type="button" id="tbGridOverlay" role="menuitem" class="tb-pro-only" title="Show a 12-column grid over the page"><i class="fa-solid fa-table-columns" aria-hidden="true"></i><span><strong>Grid overlay</strong><small>Line up your sections to a 12-column grid</small></span></button>
          <button type="button" id="tbDarkCanvas" role="menuitem" class="tb-pro-only" title="Preview the page on a dark background"><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i><span><strong>Dark canvas</strong><small>Preview with a dark page background</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Editor settings</div>
<?php if ($builderEasyStudio): ?>
          <button type="button" id="bldEasyChromeToggle" role="menuitem"><i class="fa-regular fa-sun" aria-hidden="true"></i><span><strong>Light or dark editor</strong><small>Your customers are not affected</small></span></button>
<?php endif; ?>
          <button type="button" id="tbBiggerText" role="menuitem" aria-pressed="false" title="Make the editor text bigger"><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i><span><strong>Bigger editor text</strong><small>Increase the text size of this editor</small></span></button>
          <button type="button" id="tbGuideMe" role="menuitem"><i class="fa-solid fa-compass" aria-hidden="true"></i><span><strong>Guide me</strong><small>Step-by-step help for common tasks</small></span></button>
          <button type="button" id="tbHelp" role="menuitem"><i class="fa-regular fa-circle-question" aria-hidden="true"></i><span><strong>Help &amp; guide</strong><small>Answers, tips and keyboard shortcuts</small></span></button>
          <div class="tb-more-menu__label" role="presentation">Saved sections &amp; backup</div>
          <button type="button" id="tbSaveMyBlock" role="menuitem" title="Save the selected section so you can reuse it on any page"><i class="fa-regular fa-bookmark" aria-hidden="true"></i><span><strong>Save as a reusable section</strong><small>Reuse the selected section later</small></span></button>
          <button type="button" id="tbExport" role="menuitem"><i class="fa-solid fa-download" aria-hidden="true"></i><span><strong>Download backup</strong><small>Save a copy of this page to your computer</small></span></button>
          <button type="button" id="tbImportHtml" role="menuitem" class="tb-pro-only"><i class="fa-solid fa-file-code" aria-hidden="true"></i><span><strong>Import HTML</strong><small>Paste HTML code (Pro tool)</small></span><em class="tb-menu-tag" title="Pro tool" aria-label="Pro tool"><i class="fa-solid fa-lock" aria-hidden="true"></i></em></button>
        </div>
      </div>
    </div>
    <div class="bld-designer-banner" id="bldDesignerBanner" role="status" aria-live="polite" hidden>
      <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
      <span class="bld-designer-banner__text" data-i18n="designer.banner.private">You are editing private changes. Customers cannot see them until you Go live.</span>
    </div>
    <div class="bld-workspace-bar" role="group" aria-label="Page and preview controls">
      <div class="bld-workspace-page">
<?php if ($builderEasyStudio): ?>
      <button type="button" class="bld-easy-page" id="bldEasyPageButton" aria-haspopup="true">
        <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
        <span class="bld-easy-page__text"><small id="bldEasyPageCaption">Editing page</small><strong id="bldEasyPageName">Page</strong></span>
        <span class="bld-easy-page__dot" id="bldEasyPageDot" data-state="live" aria-hidden="true"></span>
        <i class="fa-solid fa-chevron-down bld-easy-page__chevron" aria-hidden="true"></i>
      </button>
<?php endif; ?>
      <label class="bld-workspace-label" for="tbPageSelect">Editing page</label>
      <select class="tb-page-select" id="tbPageSelect" aria-label="Select page to edit">
<?php if ($designerV2): ?>
<?php foreach ($builderGroupedPageMap as $groupLabel => $groupPages): ?>
        <optgroup label="<?= htmlspecialchars($groupLabel, ENT_QUOTES, "UTF-8") ?>">
<?php foreach ($groupPages as $slug => $label): ?>
          <option
            value="<?= htmlspecialchars($slug, ENT_QUOTES, "UTF-8") ?>"
            <?= $slug === $builderPageSlug ? 'selected="selected"' : "" ?>
            <?php if (
                isset($draftPages[$slug])
            ): ?>data-has-draft="1"<?php endif; ?>>
            <?= htmlspecialchars($label, ENT_QUOTES, "UTF-8") ?>
<?php if (isset($draftPages[$slug])): ?> *<?php endif; ?></option>
<?php endforeach; ?>
        </optgroup>
<?php endforeach; ?>
<?php else: ?>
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
<?php endif; ?>
      </select>
      <span class="tb-page-state" id="tbPageState" data-state="live" title="Current page status">
        <span class="dot" aria-hidden="true"></span><span class="label">Live</span>
      </span>
<?php if ($designerV2): ?>
      <select id="bldViewAs" class="tb-audience-select" title="See the page with sample data for a different kind of customer" aria-label="View as sample customer">
        <option value="default">View as: sample customer</option>
        <option value="new">View as: new customer</option>
      </select>
<?php endif; ?>
      <select id="tbPreviewAudience" class="tb-audience-select" title="Preview the header or footer the way guests and signed-in members see it" aria-label="Preview audience">
        <option value="auth">Signed-in member</option>
        <option value="guest">Guest visitor</option>
      </select>
      </div>
    <div class="tb-center bld-workspace-preview">
      <button type="button" class="tb-iconbtn" id="tbToggleBlocks" aria-pressed="true" title="Show or hide the Add panel" aria-label="Show or hide the Add panel">
        <i class="fa-solid fa-plus" aria-hidden="true"></i>
      </button>
      <div class="tb-devices" role="group" aria-label="Device preview">
        <button type="button" class="tb-device is-active" data-device="Desktop" aria-pressed="true" aria-label="Preview on desktop" title="See the page as it looks on a computer (1280 px)">
          <i class="fa-solid fa-desktop"></i><span>Desktop</span>
        </button>
        <button type="button" class="tb-device" data-device="Tablet" aria-pressed="false" aria-label="Preview on tablet" title="See the page as it looks on a tablet (768 px)">
          <i class="fa-solid fa-tablet-screen-button"></i><span>Tablet</span>
        </button>
        <button type="button" class="tb-device" data-device="Mobile" aria-pressed="false" aria-label="Preview on phone" title="See the page as it looks on a phone (375 px)">
          <i class="fa-solid fa-mobile-screen-button"></i><span>Phone</span>
        </button>
      </div>
      <button type="button" class="tb-iconbtn" id="tbRotateDevice" title="Rotate the device preview" aria-label="Rotate device preview" aria-pressed="false" hidden>
        <i class="fa-solid fa-rotate" aria-hidden="true"></i>
      </button>
      <button type="button" class="tb-iconbtn" id="tbToggleInspector" aria-pressed="true" title="Show or hide the Edit panel" aria-label="Show or hide the Edit panel">
        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
      </button>
    </div>

    </div>
  </header>

  <!-- ─── Main body ─── -->
  <div class="builder-body">

    <!-- LEFT: Icon rail (five destinations) -->
    <nav class="builder-rail" id="builderRail" aria-label="Editor sections">
<?php if ($designerV2): ?>
      <button type="button" class="rail-btn" id="bldRailHome" title="Back to the Website designer home"><i class="fa-solid fa-house" aria-hidden="true"></i><span>Home</span></button>
<?php endif; ?>
      <button type="button" class="rail-btn" data-rail-tab="pages" title="Choose which page to edit">
        <i class="fa-regular fa-file-lines" aria-hidden="true"></i><span>Pages</span>
        <span class="rail-btn__ring" id="bldRailProgress" data-ring="0" data-done="0" title="Getting started: 0 of 4 done"><span class="sr-only">Getting started: 0 of 4 done</span></span>
      </button>
      <button type="button" class="rail-btn is-active" data-rail-tab="add" aria-current="page" title="Add ready-made sections and elements">
        <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add content</span>
      </button>
      <button type="button" class="rail-btn" data-rail-tab="brand" title="Colours and branding for the whole site">
        <i class="fa-solid fa-palette" aria-hidden="true"></i><span>Site style</span>
      </button>
<?php if ($builderEasyStudio): ?>
      <button type="button" class="rail-btn" id="bldPhoneEdit" aria-label="Edit selection"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Edit</span></button>
<?php endif; ?>
      <button type="button" class="rail-btn" data-rail-tab="layers" title="Page structure: see every part of the page (Pro tool)">
        <i class="fa-solid fa-layer-group" aria-hidden="true"></i><span>Structure</span><em class="rail-pro-tag" title="Pro tool" aria-label="Pro tool"><i class="fa-solid fa-lock" aria-hidden="true"></i></em>
      </button>
      <span class="rail-spacer" aria-hidden="true"></span>
      <button type="button" class="rail-btn" data-rail-tab="help" title="Help, answers and tips">
        <i class="fa-regular fa-circle-question" aria-hidden="true"></i><span>Help</span>
      </button>
    </nav>

    <!-- LEFT: Blocks library -->
    <aside class="builder-panel builder-panel--left" aria-label="Add sections and elements">
      <div id="bldContentLibrary" class="bld-side-view">
      <div class="panel-head">
        <div class="panel-title">Build your page <span class="count" id="blocksCount"> - </span></div>
        <p class="panel-description sr-only" id="bldLibraryHint">Start with a ready-made page, or add one section at a time.</p>
        <div class="bld-insert-destination">
          <span id="bldInsertDestination" role="status" aria-live="polite"></span>
          <button type="button" id="bldClearInsertDestination" hidden>
            Cancel position
          </button>
          <button type="button" id="bldToggleReplaceMode" class="bld-replace-toggle" hidden aria-pressed="false" title="Swap the selected section with a new template in one click">
            <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><span>Replace selected section</span>
          </button>
        </div>
        <button type="button" class="bld-makeover-promo" id="tbMakeoverMenu" title="Build a starting layout with a few quick questions">
          <i class="fa-solid fa-wand-sparkles" aria-hidden="true"></i>
          <span><strong>Start from a ready-made page</strong><small>Answer 4 quick questions and we set up the layout</small></span>
        </button>
        <label class="panel-search">
          <i class="fa-solid fa-magnifying-glass"></i>
          <span class="sr-only">Search sections and basic elements</span>
          <input type="search" id="blockSearch" placeholder="Search sections... try &quot;pricing&quot; or &quot;FAQ&quot;" autocomplete="off" aria-controls="blocksContainer">
          <button type="button" id="bldClearSearch" class="bld-search-clear" aria-label="Clear section search" hidden>
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
          </button>
        </label>
        <div class="bld-goal-chips" id="bldGoalChips" role="group" aria-label="Filter sections">
          <button type="button" class="bld-goal-chip is-active" data-goal="all" aria-pressed="true">All</button>
          <button type="button" class="bld-goal-chip" data-goal="recommended" aria-pressed="false">Recommended</button>
          <button type="button" class="bld-goal-chip" data-goal="favourites" aria-pressed="false">&#9733; Saved</button>
          <button type="button" class="bld-goal-chip" data-goal="recent" aria-pressed="false">Recent</button>
          <button type="button" class="bld-goal-chip" data-goal="attention" aria-pressed="false">Get attention</button>
          <button type="button" class="bld-goal-chip" data-goal="sell" aria-pressed="false">Sell services</button>
          <button type="button" class="bld-goal-chip" data-goal="trust" aria-pressed="false">Build trust</button>
          <button type="button" class="bld-goal-chip" data-goal="help" aria-pressed="false">Help customers</button>
          <button type="button" class="bld-goal-chip" data-goal="basics" aria-pressed="false">Basic elements</button>
        </div>
      </div>
      <div class="bld-quick-guide is-collapsed" id="bldQuickGuide">
        <button type="button" class="bld-quick-guide__toggle" id="bldQuickGuideToggle" aria-expanded="false">
          <span><i class="fa-regular fa-lightbulb" aria-hidden="true"></i> Quick start</span>
          <i class="fa-solid fa-chevron-up" aria-hidden="true"></i>
        </button>
        <ol class="bld-quick-guide__steps">
          <li data-guide-step="add"><span>1</span><p><strong>Add something</strong><small>Click or drag an element below.</small></p></li>
          <li data-guide-step="edit"><span>2</span><p><strong>Make it yours</strong><small>Select it and use the Edit panel.</small></p></li>
          <li data-guide-step="save"><span>3</span><p><strong>Save, then go live</strong><small>Your draft stays private until you go live.</small></p></li>
        </ol>
      </div>
      <p class="bld-library-context" id="bldLibraryContext"></p>
      <div class="bld-library-results" id="bldLibraryResults" role="status" aria-live="polite"></div>
      <div class="panel-scroll bld-section-library" id="blocksContainer" aria-describedby="bldLibraryHint"></div>
      <div class="bld-my-blocks" id="bldMyBlocks" hidden>
        <div class="bld-my-blocks__head"><span>Saved sections</span><small>Saved by you</small></div>
        <div class="bld-my-blocks__grid" id="bldMyBlocksGrid"></div>
      </div>
      <button type="button" class="bld-hidden-note" id="bldHiddenNote" hidden></button>
      <div class="panel-empty-search" id="blockSearchEmpty" hidden>
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <strong>No matching sections or elements</strong>
        <span>Try another search or choose All.</span>
        <button type="button" class="tb-btn" id="bldResetLibrary">
          Show all sections
        </button>
      </div>
      </div>
      <section id="bldPageNavigator" class="bld-side-view" aria-label="Website pages" hidden>
        <div class="panel-head">
          <div class="panel-eyebrow">Your website</div>
          <h2 class="panel-title">Choose a page</h2>
          <p class="panel-description">Select a page to edit. Header and Footer are shared across your site.</p>
          <label class="panel-search">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <span class="sr-only">Find a page</span>
            <input type="search" id="bldPageSearch" placeholder="Find a page…" autocomplete="off" aria-controls="bldPageList">
          </label>
        </div>
<?php if ($guidedWorkspace): ?>
        <label class="bld-private-filter">
          <input type="checkbox" id="bldPrivatePagesOnly" aria-controls="bldPageList">
          Private changes only
        </label>
<?php endif; ?>
        <nav id="bldPageList" class="panel-scroll bld-page-list" aria-label="Choose a website page"></nav>
        <p id="bldPageSearchEmpty" class="bld-page-empty" role="status" hidden>No pages match your search.</p>
        <button type="button" id="bldResetPageFilters" class="tb-btn bld-page-reset" hidden>Show all pages</button>
<?php if ($guidedWorkspace): ?>
        <section class="bld-simple-outline" aria-labelledby="bldOutlinePage">
          <h4 id="bldOutlinePage">On this page</h4>
          <p id="bldOutlineHelpText">Choose a section to edit. Use the arrow buttons to move your additions.</p>
          <label class="bld-outline-filter"><input type="checkbox" id="bldOnlyAdditions" aria-controls="bldSimpleOutline"> My additions only</label>
          <ul id="bldSimpleOutline" aria-label="Sections on the current page"></ul>
          <p class="sr-only" id="bldOutlineAnnouncement" role="status" aria-live="polite"></p>
        </section>
<?php endif; ?>
        <p class="bld-page-note">Edits stay private until you publish.</p>
      </section>
    </aside>

    <!-- CENTER: Canvas -->
    <main class="builder-canvas" data-device="desktop">
<?php if ($guidedWorkspace): ?>
      <p class="bld-sample-note" id="bldSampleNote">
        Preview uses sample customer data. Orders, balances and payments stay managed by your panel.
      </p>
<?php endif; ?>
      <div class="bld-coach" id="bldCoach" role="region" aria-label="Guide me" hidden></div>
      <div class="canvas-guide" id="canvasGuide" role="status">
        <span><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><strong>Tip:</strong> Click anything on the page to edit it.</span>
        <button type="button" id="canvasGuideAdd"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add an element</button>
        <button type="button" id="canvasGuideDismiss" aria-label="Dismiss tip"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </div>
      <div class="bld-hidden-banner" id="bldHiddenBanner" role="status" hidden></div>
      <div class="bld-save-error" id="bldSaveErrorBanner" role="alert" hidden>
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <span class="bld-save-error__text">Could not save your latest changes. Your edits are still on this screen.</span>
        <button type="button" class="tb-btn" id="bldSaveErrorRetry">Retry saving</button>
        <button type="button" class="tb-iconbtn" id="bldSaveErrorDismiss" aria-label="Hide this message"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
      </div>
      <div class="bld-preview-banner" id="bldVersionPreviewBanner" role="status" hidden>
        <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
        <span><strong id="bldVersionPreviewLabel">Previewing a restore point</strong> - this is not your current draft.</span>
        <button type="button" class="tb-btn" id="bldVersionPreviewRestore">Restore this version</button>
        <button type="button" class="tb-btn tb-btn--primary" id="bldVersionPreviewExit">Back to my draft</button>
      </div>
      <div id="builderErrorPanel" class="builder-error-panel" role="alert" aria-live="polite">
        <div class="builder-error-panel__header">
          <span class="builder-error-panel__title">Something went wrong</span>
          <button type="button" class="builder-error-panel__close" aria-label="Dismiss" onclick="document.getElementById('builderErrorPanel').classList.remove('is-visible')">&times;</button>
        </div>
        <p class="builder-error-panel__hint">Your saved pages are safe. Try the action again, or reload the builder. If it keeps happening, share the details below with support.</p>
        <button type="button" class="builder-error-panel__toggle" id="builderErrorToggle" aria-expanded="false" aria-controls="builderErrorDetails">Show technical details</button>
        <pre class="builder-error-panel__details" id="builderErrorDetails" hidden></pre>
      </div>
      <div class="canvas-frame">
        <div id="gjs-editor" tabindex="-1" aria-label="Page canvas" data-block-data-url="<?= htmlspecialchars(
            site_url(
                "admin/appearance/themes/" .
                    $builderTheme .
                    "/builder/block-data",
            ),
            ENT_QUOTES,
        ) ?>"></div>
        <div class="bld-canvas-skeleton" id="canvasSkeleton" aria-hidden="true">
          <div class="bld-canvas-skeleton__bar"></div>
          <div class="bld-canvas-skeleton__block bld-canvas-skeleton__block--hero"></div>
          <div class="bld-canvas-skeleton__row">
            <div class="bld-canvas-skeleton__block"></div>
            <div class="bld-canvas-skeleton__block"></div>
            <div class="bld-canvas-skeleton__block"></div>
          </div>
          <p class="bld-canvas-skeleton__label">Opening your page...</p>
        </div>
        <div class="bld-loader" id="canvasLoader">
          <div class="bld-loader__ring" aria-hidden="true"></div>
          <div class="bld-loader__label">Preparing canvas</div>
        </div>
      </div>
      <div class="bld-floating-toolbar" id="bldFloatingToolbar" hidden role="toolbar" aria-label="Selected element actions">
        <button type="button" id="ftMoveUp" title="Move up" aria-label="Move up"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
        <button type="button" id="ftMoveDown" title="Move down" aria-label="Move down"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
        <button type="button" id="ftDuplicate" title="Duplicate" aria-label="Duplicate"><i class="fa-regular fa-copy" aria-hidden="true"></i><span class="ft-easy-label">Copy</span></button>
        <button type="button" id="ftSwap" title="Replace this section with another design" aria-label="Swap design" hidden><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><span class="ft-easy-label">Swap design</span></button>
        <button type="button" id="ftHideDevice" title="Hide on this device" aria-label="Hide on this device"><i class="fa-regular fa-eye-slash" aria-hidden="true"></i><span class="ft-easy-label">Hide</span></button>
        <button type="button" id="ftDelete" class="is-danger" title="Delete" aria-label="Delete"><i class="fa-regular fa-trash-can" aria-hidden="true"></i><span class="ft-easy-label">Delete</span></button>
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
          <span class="count" id="inspectorTarget">Nothing selected</span>
          <button type="button" class="tb-iconbtn bld-inspector-close" id="bldInspectorClose" aria-label="Close edit panel" title="Close edit panel"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="panel-title" id="inspectorTitle">Edit your page</div>
        <p class="panel-description" id="inspectorDescription">Pick something on the page and its friendly edit tools appear here.</p>
<?php if ($guidedWorkspace): ?>
        <div class="bld-scope-box">
          <strong id="bldEditScope">Choose an item</strong>
          <p id="bldEditScopeHelp">Select text, a picture, or a section to see its editing scope.</p>
          <button type="button" id="bldOpenSimpleOutline" class="tb-btn">Find a section on this page</button>
        </div>
<?php endif; ?>
      </div>
      <div class="selection-actions" id="selectionActions" hidden aria-label="Selected element actions">
        <button type="button" id="selectionMoveUp" title="Move element up" aria-label="Move element up"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
        <button type="button" id="selectionMoveDown" title="Move element down" aria-label="Move element down"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
        <span class="selection-actions__divider" aria-hidden="true"></span>
        <button type="button" id="selectionDuplicate" title="Duplicate element (Ctrl/Cmd+D)" aria-label="Duplicate element"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
        <button type="button" id="selectionReplace" title="Replace this section with another" aria-label="Replace this section"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>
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
            Nothing is selected. Click any text, picture, button or section on the page to edit it here.
          </p>
          <div id="friendlyInspector"></div>
          <section class="bld-block-settings" id="bldBlockSettings" aria-label="Item settings" hidden>
            <h3 class="bld-block-settings__title">Item settings</h3>
            <p class="bld-block-settings__hint">Choose how this item looks and when it shows.</p>
            <div id="bldBlockSettingsBody"></div>
          </section>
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
      <span class="bld-color-drawer__title">Site style<small class="bld-easy-subtitle">Applies across your whole website</small></span>
      <button type="button" id="bldColorDrawerClose" class="tb-iconbtn" aria-label="Close site style"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="bld-color-drawer__body">
      <?php if ($guidedWorkspace): ?>
      <p class="bld-scope-notice"><strong>Across your website</strong><br>
        Colours, fonts and buttons apply across your theme. Choose Save site style privately here before reviewing.
        The page Save button saves the current page separately.
        Logo and icon upload controls explain whether private image drafts are available.
      </p>
<?php endif; ?>
    <p class="bld-drawer-note">Pick a ready-made look, or set your own colours below. The preview shows changes before anything is saved.</p>
<?php if ($designerV2): ?>
      <div class="bld-easy-heading bld-easy-heading--tune">Fine-tune the colours</div>
      <div class="bld-look-simple" role="group" aria-label="Palette controls">
        <span class="bld-look-q">Page background</span>
        <div class="bld-look-bg" role="group" aria-label="Background">
          <button type="button" class="bld-look-choice" data-look-bg="light" aria-pressed="false">Light</button>
          <button type="button" class="bld-look-choice" data-look-bg="dark" aria-pressed="false">Dark</button>
        </div>
        <label class="bld-look-swatch" for="bldLookMain">
          <span>Main colour</span>
          <input type="color" class="bld-look-input" id="bldLookMain" value="#ffd700">
        </label>
        <label class="bld-look-swatch" for="bldLookAccent">
          <span>Accent colour</span>
          <input type="color" class="bld-look-input" id="bldLookAccent" value="#10b981">
        </label>
        <button type="button" class="tb-btn bld-look-fix" id="bldLookFix">Improve text contrast</button>
      </div>
<?php endif; ?>
      <div class="bld-easy-heading bld-easy-heading--presets">Pick a ready-made look</div>
      <div class="bld-color-presets" id="bldColorPresets" role="group" aria-label="Colour presets"></div>
<?php if ($designerV2): ?>
      <details class="bld-look-advanced">
        <summary>Individual colours</summary>
<?php endif; ?>
      <label class="bld-color-row"><span>Main colour<small>Buttons and highlights</small></span><input type="color" id="cssPrimary"   value="#ffd700" data-color-var="--smm-primary"></label>
      <label class="bld-color-row"><span>Dark bands<small>Header and footer sections</small></span><input type="color" id="cssSecondary" value="#1a1a2e" data-color-var="--smm-secondary"></label>
      <label class="bld-color-row"><span>Success colour<small>Completed orders and badges</small></span><input type="color" id="cssAccent"    value="#10b981" data-color-var="--smm-accent"></label>
      <label class="bld-color-row"><span>Cards<small>Panels, tables and boxes</small></span><input type="color" id="cssSurface"    value="#0a0a0a" data-color-var="--smm-surface"></label>
      <label class="bld-color-row"><span>Page background<small>The space behind everything</small></span><input type="color" id="cssBg"       value="#020204" data-color-var="--smm-bg"></label>
      <label class="bld-color-row"><span>Text<small>Headings and paragraphs</small></span><input type="color" id="cssText"      value="#e2e8f0" data-color-var="--smm-text"></label>
      <label class="bld-color-row"><span>Lines &amp; borders<small>Dividers between sections</small></span><input type="color" id="cssBorder"    value="#1e293b" data-color-var="--smm-border"></label>
<?php if ($designerV2): ?>
      </details>
<?php endif; ?>
      <div class="bld-color-readability" id="bldColorReadability" aria-live="polite">Checking how easy your text is to read&hellip;</div>
      <div class="bld-brand-section">
        <div class="bld-brand-section__title">Font pairing</div>
        <div class="bld-font-grid" id="bldFontPairing" role="group" aria-label="Font pairing">
          <button type="button" class="bld-font-card" data-pair="modern"><span>Aa</span><small>Modern</small></button>
          <button type="button" class="bld-font-card" data-pair="elegant"><span>Aa</span><small>Elegant</small></button>
          <button type="button" class="bld-font-card" data-pair="friendly"><span>Aa</span><small>Friendly</small></button>
          <button type="button" class="bld-font-card" data-pair="classic"><span>Aa</span><small>Classic</small></button>
        </div>
      </div>
      <div class="bld-brand-section">
        <div class="bld-brand-section__title">Button style</div>
        <div class="bld-btnstyle-row" id="bldButtonStyle" role="group" aria-label="Button style">
          <button type="button" data-style="square" title="Square corners"><span></span><small>Square</small></button>
          <button type="button" data-style="rounded" title="Softly rounded"><span></span><small>Rounded</small></button>
          <button type="button" data-style="pill" title="Fully rounded"><span></span><small>Pill</small></button>
        </div>
      </div>
      <div class="bld-brand-section">
        <div class="bld-brand-section__title">Logo &amp; favicon</div>
        <p class="bld-drawer-note" id="bldBrandingNote">These change your live site immediately. You will be asked to confirm.</p>
        <div class="bld-brand-uploads">
          <div class="bld-brand-upload">
            <img id="bldLogoPreview" alt="Current logo" hidden>
            <label class="tb-btn" for="bldLogoInput"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload logo</label>
            <input type="file" id="bldLogoInput" accept="image/png,image/jpeg,image/gif,image/webp" class="sr-only">
          </div>
          <div class="bld-brand-upload">
            <img id="bldFaviconPreview" alt="Current favicon" hidden>
            <label class="tb-btn" for="bldFaviconInput"><i class="fa-solid fa-upload" aria-hidden="true"></i> Favicon</label>
            <input type="file" id="bldFaviconInput" accept="image/png,image/jpeg,image/gif,image/webp" class="sr-only">
          </div>
        </div>
<?php if ($builderEasyStudio): ?>
        <p class="bld-ck-drop-hint">You can also drop a picture file onto either upload button.</p>
<?php endif; ?>
        <p id="bldBrandingStatus" class="bld-note bld-note--status" aria-live="polite"></p>
      </div>
    </div>
    <div class="bld-color-drawer__foot">
      <p class="bld-color-drawer__hint" id="bldColorHint">
        Colours, fonts and button styles are private until you press &ldquo;Make colours live&rdquo;. Logo and favicon change your live site right away.
      </p>
      <div class="bld-color-drawer__actions">
        <button type="button" id="bldColorCancel" class="tb-btn">Cancel</button>
        <button type="button" id="bldColorApply" class="tb-btn">Save colours (private)</button>
        <button type="button" id="bldColorRevert" class="tb-btn" hidden>Discard colour changes</button>
        <button type="button" id="bldColorPublish" class="tb-btn tb-btn--primary">Make colours live</button>
<?php if ($guidedWorkspace): ?>
        <button type="button" id="bldReviewSiteStyle" class="tb-btn tb-btn--primary" disabled>Review saved changes</button>
<?php endif; ?>
      </div>
      <p id="bldColorStatus" aria-live="polite"></p>
    </div>
  </div>

  <!-- Getting started checklist (floating; inside the shell so it layers
       above the panels but below the colour drawer and modals) -->
  <div class="bld-checklist is-minimized" id="bldChecklist" aria-label="Getting started checklist">
    <button type="button" class="bld-checklist__head" id="bldChecklistToggle" aria-expanded="false">
      <span class="bld-checklist__title"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Getting started <span class="bld-checklist__count" id="bldChecklistProgress">0/4</span></span>
      <i class="fa-solid fa-chevron-up bld-checklist__chevron" id="bldChecklistChevron" aria-hidden="true"></i>
    </button>
    <div class="bld-checklist__body">
      <label class="bld-checklist__item"><input type="checkbox" id="chkStep1" disabled> Add your first section</label>
      <label class="bld-checklist__item"><input type="checkbox" id="chkStep2" disabled> Click something to edit it</label>
      <label class="bld-checklist__item"><input type="checkbox" id="chkStep4" disabled> Check the phone view</label>
      <label class="bld-checklist__item"><input type="checkbox" id="chkStep5" disabled> Save and go live</label>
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
    <p class="bld-welcome__intro">Everything here is visual. Pick a page, add an element, click it to make changes, then go live when you are happy. Page layouts and brand colors stay in drafts until you choose Go live. Logo and favicon changes may apply immediately; review their confirmation before saving.</p>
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
  <div class="bld-modal__card bld-modal__card--wide">
    <div class="bld-modal__eye">Import</div>
    <h2 class="bld-modal__title" id="bldImportTitle">Paste HTML</h2>
    <textarea id="bldImportCode" class="bld-import-code" aria-label="HTML to import" placeholder="Paste your HTML here..."></textarea>
    <p class="bld-note bld-note--tight">Imported HTML will be appended to the current canvas. Existing components are preserved.</p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldImportCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldImportConfirm">Import</button>
    </div>
  </div>
</div>

<!-- History Modal -->
<div class="bld-modal" id="bldHistoryModal" role="dialog" aria-modal="true" aria-labelledby="bldHistoryTitle" aria-hidden="true">
  <div class="bld-modal__card bld-modal__card--history">
    <div class="bld-modal__eye">Restore</div>
    <h2 class="bld-modal__title" id="bldHistoryTitle">Restore points</h2>
    <p class="bld-note">Compare published designs with your saved draft. Restoring keeps changes private until you publish.</p>
    <div class="bld-history-activity" id="bldHistoryActivity" hidden></div>
    <div class="bld-modal__body bld-history-body" id="bldHistoryBody">
      <p class="bld-note bld-note--center">Loading restore points&hellip;</p>
    </div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldHistoryClose">Close</button>
    </div>
  </div>
</div>

<!-- Go live review -->
<div class="bld-modal" id="bldGoLiveModal" role="dialog" aria-modal="true" aria-labelledby="bldGoLiveTitle" aria-hidden="true">
  <div class="bld-modal__card bld-golive-card bld-golive-card--v2">
    <div class="bld-golive-head">
      <span class="bld-golive-pill"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Private changes</span>
      <h2 class="bld-modal__title" id="bldGoLiveTitle">Go live with your changes?</h2>
      <p class="bld-golive-intro">Customers will see them right away. You can go back later from Restore points.</p>
    </div>
    <div class="bld-golive-scroll">
      <div class="bld-golive-firsttime" id="bldGoLiveFirst" hidden>
        <p class="bld-golive-firsttime__title"><i class="fa-solid fa-seedling" aria-hidden="true"></i> Your first time</p>
        <ol class="bld-golive-firsttime__steps">
          <li><strong>Look at the preview</strong><span>Left is the live page; right is your version.</span></li>
          <li><strong>Check the phone view</strong><span>Press "Phone" above the previews to see the small-screen version.</span></li>
          <li><strong>Press the gold button</strong><span>You can go back later - every publish is saved as a restore point.</span></li>
        </ol>
      </div>
      <div class="bld-golive-summary">
        <div class="bld-golive-row">
          <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
          <div><strong>Page: <span id="bldGoLivePage">this page</span></strong><span>Your saved draft replaces the live version.</span></div>
        </div>
      </div>
      <div class="bld-golive-list" id="bldGoLiveList" hidden></div>
      <div class="bld-golive-checks" id="bldGoLiveChecks" aria-live="polite" hidden></div>
      <div class="bld-golive-compare" id="bldGoLiveCompare" hidden>
        <div class="bld-golive-compare__head">
          <span class="bld-golive-compare__title"><i class="fa-regular fa-images" aria-hidden="true"></i> <span id="bldCompareTitle">Before / after preview</span></span>
          <div class="bld-golive-compare__devices" role="group" aria-label="Preview device">
            <button type="button" class="is-active" data-cmp-device="desktop" aria-pressed="true">Desktop</button>
            <button type="button" data-cmp-device="phone" aria-pressed="false">Phone</button>
          </div>
        </div>
        <div class="bld-golive-compare__grid" id="bldGoLiveCompareGrid">
          <figure>
            <figcaption><span class="dot dot--live"></span> <span id="bldGoLiveLiveLabel">Live now</span></figcaption>
            <div class="bld-golive-frame"><iframe id="bldGoLiveFrameLive" title="How this page looks live right now" tabindex="-1"></iframe></div>
          </figure>
          <figure>
            <figcaption><span class="dot dot--draft"></span> <span id="bldGoLiveDraftLabel">After you publish</span></figcaption>
            <div class="bld-golive-frame"><iframe id="bldGoLiveFrameDraft" title="How this page will look after publishing" tabindex="-1"></iframe></div>
          </figure>
        </div>
        <p class="bld-golive-compare__hint" id="bldGoLiveCompareHint">Loading the before / after preview&hellip;</p>
        <button type="button" id="bldGoLiveCompareRetry" class="tb-btn" hidden>Refresh review</button>
      </div>
    </div>
    <div class="bld-modal__actions bld-golive-actions">
      <button type="button" class="tb-btn" id="bldGoLiveCancel">Keep editing</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldGoLiveConfirm">Yes, go live</button>
    </div>
  </div>
</div>


<!-- First successful go-live celebration -->
<div class="bld-modal" id="bldFirstLiveModal" role="dialog" aria-modal="true" aria-labelledby="bldFirstLiveTitle" aria-hidden="true">
  <div class="bld-modal__card bld-modal__card--sm">
    <div class="bld-modal__eye">Congratulations</div>
    <h2 class="bld-modal__title" id="bldFirstLiveTitle">Your selected changes are live</h2>
    <p class="bld-note">Visitors can see your changes now. Take a look, or share the link with the world.</p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldFirstLiveCopy"><i class="fa-regular fa-copy" aria-hidden="true"></i> Copy link</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldFirstLiveView"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> View my site</button>
      <button type="button" class="tb-btn" id="bldFirstLiveClose">Close</button>
    </div>
  </div>
</div>

<!-- Replace section picker (Round 3 / F5) -->
<div class="bld-modal" id="bldReplaceModal" role="dialog" aria-modal="true" aria-labelledby="bldReplaceTitle" aria-hidden="true">
  <div class="bld-modal__card bld-modal__card--wide">
    <div class="bld-modal__eye">Swap sections</div>
    <h2 class="bld-modal__title" id="bldReplaceTitle">Replace this section with...</h2>
    <p class="bld-note">Pick a ready-made section that fits this page. Your other sections stay exactly as they are, and Undo is available afterwards.</p>
    <div class="bld-replace-grid" id="bldReplaceGrid"></div>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldReplaceCancel">Keep my section</button>
    </div>
  </div>
</div>

<!-- Page Makeover wizard -->
<div class="bld-modal" id="bldMakeoverModal" role="dialog" aria-modal="true" aria-labelledby="bldMakeoverTitle" aria-hidden="true">
  <div class="bld-modal__card bld-makeover-card">
    <div class="bld-modal__eye">Page makeover</div>
    <h2 class="bld-modal__title" id="bldMakeoverTitle">Give your page a fresh start</h2>
    <p class="bld-makeover-subtitle">Four quick questions. Nothing goes live until you publish.</p>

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
            <span class="palette-swatches" aria-hidden="true"><span class="bld-swatch--gold-1"></span><span class="bld-swatch--gold-2"></span><span class="bld-swatch--gold-3"></span></span>
            <strong>Gold dark</strong>
          </label>
          <label class="bld-palette-card">
            <input type="radio" name="mkPalette" value="cyan">
            <span class="palette-swatches" aria-hidden="true"><span class="bld-swatch--cyan-1"></span><span class="bld-swatch--cyan-2"></span><span class="bld-swatch--cyan-3"></span></span>
            <strong>Ocean</strong>
          </label>
          <label class="bld-palette-card">
            <input type="radio" name="mkPalette" value="purple">
            <span class="palette-swatches" aria-hidden="true"><span class="bld-swatch--purple-1"></span><span class="bld-swatch--purple-2"></span><span class="bld-swatch--purple-3"></span></span>
            <strong>Midnight</strong>
          </label>
          <label class="bld-palette-card">
            <input type="radio" name="mkPalette" value="emerald">
            <span class="palette-swatches" aria-hidden="true"><span class="bld-swatch--emerald-1"></span><span class="bld-swatch--emerald-2"></span><span class="bld-swatch--emerald-3"></span></span>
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
        <p class="bld-note bld-note--plain">Press <strong>Apply makeover</strong> to preview the new colours on this page. You can still change everything afterwards, and nothing becomes public until you publish.</p>
        <div class="bld-makeover-template">
          <label class="fi-label bld-makeover-template-label" for="bldMakeoverTemplate">Start from a ready-made layout (optional)</label>
          <select id="bldMakeoverTemplate" class="bld-makeover-select">
            <option value="">- Keep my current content -</option>
          </select>
          <div class="bld-makeover-modes">
            <label><input type="radio" name="mkTemplateMode" value="replace" checked> Replace this page</label>
            <label><input type="radio" name="mkTemplateMode" value="append"> Add to the bottom</label>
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
  <div class="bld-modal__card bld-modal__card--sm">
    <div class="bld-modal__eye">Saved sections</div>
    <h2 class="bld-modal__title" id="bldMyBlockTitle">Save this section for reuse</h2>
    <p class="bld-note">Give it a name. You can drop it onto any page later from the Add panel.</p>
    <input type="text" id="bldMyBlockName" class="bld-text-input" aria-label="Name for saved section" placeholder="e.g. Summer sale hero" maxlength="60">
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldMyBlockCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldMyBlockSave">Save section</button>
    </div>
  </div>
</div>

<!-- Phone preview -->
<div class="bld-modal" id="bldPhoneModal" role="dialog" aria-modal="true" aria-labelledby="bldPhoneTitle" aria-hidden="true">
  <div class="bld-modal__card bld-phone-card">
    <div class="bld-modal__eye">Preview on your phone</div>
    <h2 class="bld-modal__title" id="bldPhoneTitle">See your draft on your phone</h2>
    <p class="bld-phone-intro">Point your phone camera at the code. You will see your saved draft, exactly as it will look after you go live. Nobody can change anything from this link.</p>
    <div class="bld-phone-body">
      <div class="bld-phone-qr"><img id="bldPhoneQr" alt="QR code that opens a private preview of your draft on your phone" width="168" height="168"></div>
      <div class="bld-phone-link">
        <label class="fi-label" for="bldPhoneUrl">Preview address</label>
        <input type="text" id="bldPhoneUrl" readonly>
        <button type="button" class="tb-btn" id="bldPhoneCopy"><i class="fa-regular fa-copy" aria-hidden="true"></i> Copy link</button>
      </div>
    </div>
    <p class="bld-phone-expiry" id="bldPhoneExpiry"></p>
    <p class="bld-phone-fallback" id="bldPhoneFallback" hidden>The QR code could not be drawn. Copy the preview address instead.</p>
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
        <p>Choose <b>Add</b> on the left bar and click a ready-made section. It is added below what you have selected. You can also drag it exactly where you want.</p>
      </div>
      <div class="bld-help-item" data-help-keys="picture image upload photo">
        <strong>How do I change a picture?</strong>
        <p>Click the picture, then press <b>Upload picture</b> in the panel on the right. Always write short alt text so visitors who cannot see the image still understand it.</p>
      </div>
      <div class="bld-help-item" data-help-keys="colour color brand palette theme">
        <strong>How do I change my colours?</strong>
        <p>Choose <b>Site style</b> on the left bar. Pick a ready-made look or set your own colours, press <b>Save site style privately</b>, then <b>Review &amp; publish</b> when you are happy.</p>
      </div>
      <div class="bld-help-item" data-help-keys="publish live go public">
        <strong>What happens when I publish?</strong>
        <p>You get a review screen first. Only when you confirm does the public page change. Every go-live creates a restore point you can return to.</p>
      </div>
      <div class="bld-help-item" data-help-keys="mistake undo restore back">
        <strong>I made a mistake - how do I undo it?</strong>
        <p>Press Ctrl + Z (or the undo arrow at the top). For bigger mistakes, open <b>Restore points</b> from the ⋯ menu and bring back an earlier version.</p>
      </div>
      <div class="bld-help-item" data-help-keys="hidden phone mobile device disappear">
        <strong>Something disappeared on phone preview</strong>
        <p>Some items are set to hide on small screens. Switch the device to Phone and look for dashed ghost outlines - select one and switch it back on in the <b>Show or hide</b> tab.</p>
      </div>
      <div class="bld-help-item" data-help-keys="safety break live site risk">
        <strong>Can I break my live website?</strong>
        <p>No. While you work you only change a private draft. Your visitors keep seeing the current live page until you publish, and everything can be undone.</p>
      </div>
      <div class="bld-help-empty" id="bldHelpEmpty" hidden>
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <strong>No answers found</strong>
        <span>Try a shorter search, or contact support from the button below.</span>
      </div>
    </div>
    <?php
    // Video guide slots (Step 32-B): a video card renders only when its
    // asset actually exists. Missing clips are simply omitted - no
    // filenames or mirroring paths are exposed to the administrator; the
    // text answers above cover the same topics.
    $builderHelpVideos = [
        ["id" => "change-your-headline", "title" => "Change your headline"],
        ["id" => "add-a-section", "title" => "Add a new section"],
        [
            "id" => "change-brand-colours",
            "title" => "Change your brand colours",
        ],
        ["id" => "go-live-safely", "title" => "Go live safely"],
    ];
    $builderHelpAvailableVideos = [];
    foreach ($builderHelpVideos as $builderHelpVideo) {
        $builderHelpVideoRel =
            "assets/videos/builder/" . $builderHelpVideo["id"] . ".mp4";
        $builderHelpVideoExists =
            (defined("PATH") &&
                is_file(PATH . "/public/" . $builderHelpVideoRel)) ||
            (defined("PATH") && is_file(PATH . "/" . $builderHelpVideoRel));
        if ($builderHelpVideoExists) {
            $builderHelpVideo["rel"] = $builderHelpVideoRel;
            $builderHelpAvailableVideos[] = $builderHelpVideo;
        }
    }
    ?>
    <?php if ($builderHelpAvailableVideos): ?>
    <div class="bld-help-videos" id="bldHelpVideos">
      <p class="bld-help-videos__title"><i class="fa-solid fa-clapperboard" aria-hidden="true"></i> Video guides</p>
      <?php foreach ($builderHelpAvailableVideos as $builderHelpVideo): ?>
        <div class="bld-help-video" data-help-video="<?= htmlspecialchars(
            $builderHelpVideo["id"],
            ENT_QUOTES,
            "UTF-8",
        ) ?>">
          <video controls preload="metadata" src="<?= htmlspecialchars(
              site_url($builderHelpVideo["rel"]),
              ENT_QUOTES,
              "UTF-8",
          ) ?>" aria-label="Video: <?= htmlspecialchars(
    $builderHelpVideo["title"],
    ENT_QUOTES,
    "UTF-8",
) ?>"></video>
          <div class="bld-help-video__info"><strong><?= htmlspecialchars(
              $builderHelpVideo["title"],
              ENT_QUOTES,
              "UTF-8",
          ) ?></strong><span>30 seconds</span></div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="bld-help-drawer__foot">
    <button type="button" class="tb-btn" id="bldHelpTour"><i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i> Replay the 30-second tour</button>
    <button type="button" class="tb-btn" id="bldHelpShortcuts"><i class="fa-solid fa-keyboard" aria-hidden="true"></i> Keyboard shortcuts</button>
    <a class="tb-btn" id="bldHelpSupport" href="<?= htmlspecialchars(site_url('admin/tickets'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-regular fa-life-ring" aria-hidden="true"></i> Contact support</a>
    <button type="button" class="tb-btn" id="bldHelpWelcome"><i class="fa-regular fa-lightbulb" aria-hidden="true"></i> Show getting started</button>
    <button type="button" class="tb-btn" id="bldShowTipsAgain"><i class="fa-solid fa-lightbulb" aria-hidden="true"></i> Show tips again</button>
  </div>
</aside>

<!-- Keyboard Shortcuts Help -->
<div class="bld-modal" id="bldShortcutsModal" role="dialog" aria-modal="true" aria-labelledby="bldShortcutsTitle" aria-hidden="true">
  <div class="bld-modal__card">
    <div class="bld-modal__eye">Editor guide</div>
    <h2 class="bld-modal__title" id="bldShortcutsTitle">Help &amp; keyboard shortcuts</h2>
    <div class="bld-modal__body bld-shortcuts-body">
      <p class="bld-shortcuts-lead"><strong>New here?</strong> Add sections from the left, click anything on the page to edit it on the right, save privately, and publish only when it is ready for visitors.</p>
      <table class="bld-shortcuts-table">
        <tr><td>Save</td><td><kbd>Ctrl/Cmd + S</kbd></td></tr>
                <tr><td>Review &amp; publish</td><td><kbd>Ctrl/Cmd + Shift + S</kbd></td></tr>
        <tr><td>Duplicate selected section or element</td><td><kbd>Ctrl/Cmd + D</kbd></td></tr>
        <tr><td>Search everything</td><td><kbd>Ctrl/Cmd + K</kbd></td></tr>
        <tr><td>Move selected element</td><td><kbd>Alt + &uarr;/&darr;</kbd></td></tr>
                <tr><td>Undo</td><td><kbd>Ctrl/Cmd + Z</kbd></td></tr>
                <tr><td>Redo</td><td><kbd>Ctrl/Cmd + Shift + Z</kbd></td></tr>
        <tr><td>Close modal</td><td><kbd>Escape</kbd></td></tr>
        <tr><td>This help</td><td><kbd>?</kbd></td></tr>
<?php if ($builderEasyStudio): ?>
        <tr><td>Open the actions menu for the selected part</td><td>Right-click, or <kbd>Shift + F10</kbd></td></tr>
        <tr><td>Type new words for text on the page</td><td>Double-click the text</td></tr>
<?php endif; ?>
        <tr><td>Delete selected section or element</td><td><kbd>Delete</kbd></td></tr>
        <tr><td>Erase text</td><td><kbd>Backspace</kbd></td></tr>
<?php if ($builderEasyStudio): ?>
        <tr><td>Stop editing the selected item</td><td><kbd>Escape</kbd></td></tr>
<?php else: ?>
        <tr><td>Back to themes</td><td><kbd>Escape</kbd> (when no modal)</td></tr>
<?php endif; ?>
      </table>
      <p class="bld-shortcuts-tip">Tip: Ctrl/Cmd + Z undoes recent content, layout, and design changes. Published versions are also available from Restore points.</p>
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
      <button type="button" class="tb-btn" id="bldModalThird" hidden></button>
      <button type="button" class="tb-btn" id="bldModalCancel">Cancel</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldModalConfirm">Confirm</button>
    </div>
  </div>
</div>

<div class="bld-modal" id="bldSectionPreviewModal" role="dialog" aria-modal="true" aria-labelledby="bldSectionPreviewTitle" aria-describedby="bldSectionPreviewPurpose bldSectionPreviewNote" aria-hidden="true">
  <div class="bld-modal__card bld-section-preview-card">
    <div class="bld-modal__eye">Section preview</div>
    <h2 class="bld-modal__title" id="bldSectionPreviewTitle"></h2>
    <p id="bldSectionPreviewPurpose"></p>
    <div class="bld-section-preview-controls" id="bldSectionPreviewDevices" role="group" aria-label="Section preview size" hidden>
      <button type="button" data-preview-width="1000" class="is-active" aria-pressed="true">Desktop</button>
      <button type="button" data-preview-width="375" aria-pressed="false">Phone</button>
      <span>Preview the actual design</span>
    </div>
    <div id="bldSectionPreviewGraphic"></div>
    <p class="bld-section-preview-note" id="bldSectionPreviewNote"></p>
    <div class="bld-modal__actions">
      <button type="button" class="tb-btn" id="bldSectionPreviewClose">Back to sections</button>
      <button type="button" class="tb-btn tb-btn--primary" id="bldSectionPreviewAdd">Add section</button>
    </div>
  </div>
</div>

<!-- Too-small viewport gate -->
<div class="bld-too-small" role="alertdialog" aria-modal="true" aria-labelledby="tsTitle" aria-describedby="tsBody">
  <div class="bld-too-small__inner">
    <div class="bld-too-small__eye"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i> Mobile preview</div>
    <h1 class="bld-too-small__title" id="tsTitle">A larger screen is needed.</h1>
    <p class="bld-too-small__body" id="tsBody">
      Editing needs at least <strong>640&nbsp;px</strong> of width. You can review the saved <strong><?= $builderThemeEsc ?></strong> draft in a new tab on this device.
    </p>
    <button type="button" class="tb-btn tb-btn--primary" id="tsReviewButton"><i class="fa-regular fa-eye" aria-hidden="true"></i> Review on this device</button>
    <p id="tsReviewStatus" role="status"></p>
  </div>
</div>
<script>
(function () {
  if (document.body.classList.contains("bld-easy")) return;
  var viewport = window.matchMedia("(max-width: 639px)");
  var reviewButton = document.getElementById("tsReviewButton");
  var smallScreenGate = document.querySelector(".bld-too-small");
  var isShowing = false;
  var previousFocus = null;

  function syncSmallScreenGate() {
    if (viewport.matches) {
      if (isShowing) return;
      isShowing = true;
      previousFocus = document.activeElement;
      window.requestAnimationFrame(function () {
        if (
          isShowing &&
          viewport.matches &&
          reviewButton &&
          reviewButton.getClientRects().length
        ) {
          reviewButton.focus({ preventScroll: true });
        }
      });
      return;
    }

    if (!isShowing) return;
    isShowing = false;
    if (reviewButton && document.activeElement === reviewButton) {
      var restoreTarget =
        previousFocus &&
        previousFocus !== document.body &&
        previousFocus.isConnected &&
        previousFocus.getClientRects().length
          ? previousFocus
          : document.getElementById("tbPreviewTab");
      if (restoreTarget && typeof restoreTarget.focus === "function") {
        restoreTarget.focus({ preventScroll: true });
      }
    }
    previousFocus = null;
  }

  if (smallScreenGate) {
    smallScreenGate.addEventListener("keydown", function (event) {
      if (!isShowing || event.key !== "Tab") return;
      var focusable = Array.prototype.filter.call(
        smallScreenGate.querySelectorAll(
          'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
        function (element) {
          return element.getClientRects().length > 0;
        },
      );
      if (!focusable.length) return;
      var first = focusable[0];
      var last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus({ preventScroll: true });
      } else if (
        !event.shiftKey &&
        (document.activeElement === last ||
          !smallScreenGate.contains(document.activeElement))
      ) {
        event.preventDefault();
        first.focus({ preventScroll: true });
      }
    });
  }

  if (viewport.addEventListener) {
    viewport.addEventListener("change", syncSmallScreenGate);
  } else if (viewport.addListener) {
    viewport.addListener(syncSmallScreenGate);
  }
  syncSmallScreenGate();
})();
</script>

<!-- ─── Vendor scripts ─── -->
<script defer src="<?= site_url("assets/vendor/grapesjs/grapes.min.js") ?>"></script>
<!-- Copy dictionary first: the inspector and blocks read window.BuilderI18n. -->
<script defer src="<?= $builderScriptVersion("assets/js/builder/i18n-en.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/telemetry.js") ?>"></script>
<!-- preset-webpage removed: caused double panel render and drag-lag due to conflicting component lifecycle hooks -->
<!-- Custom SMM blocks plugin (registered globally as window.smmBlocksPlugin) -->
<script defer src="<?= $builderScriptVersion("assets/js/builder/section-library.js") ?>"></script>
<!-- Shared palette-aware design language for the ready-made section packs. -->
<script defer src="<?= $builderScriptVersion("assets/js/builder/section-design-core.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/section-design-pack-a.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/section-design-pack-b.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/section-design-basics.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/smm-blocks.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/base-node-utils.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/friendly-inspector.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/editor-interactions.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/page-state.js") ?>"></script>

<script id="themeBuilderBootstrap" type="application/json">
<?= json_encode(
    $bootstrap,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
) ?>
</script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/bootstrap-guard.js") ?>"></script>
<script defer src="<?= site_url(
    "assets/vendor/qrcode-generator/qrcode.js",
) ?>?v=<?= $builderAssetVersion(
    "assets/vendor/qrcode-generator/qrcode.js",
) ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/beginner-workspace.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/easy-studio.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/comfort-kit.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/task-coach.js") ?>"></script>
<script defer src="<?= $builderScriptVersion("assets/js/builder/editor-app.js") ?>"></script>

</body>
</html>
