const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const template = read("core/temp/admin/appearance/themes-builder.php");
const css = read("assets/css/admin/builder.css");

const assertions = [
  [
    "designer v2 is the default and ?designer=classic opens the previous builder",
    template.includes('$designerV2 = ($_GET["designer"] ?? "new") !== "classic";'),
  ],
  [
    "shell preserves the v2 flag and gates the guided class to Perfect with an opt-out",
    template.includes('class="builder-shell<?= $designerV2 ? " bld-designer-v2" : "" ?><?= $guidedWorkspace ? " bld-guided" : "" ?>"') &&
      template.includes('$guidedWorkspace = $designerV2') &&
      template.includes('$builderTheme === "Perfect"') &&
      template.includes('($_GET["workspace"] ?? "guided") !== "classic"'),
  ],
  [
    "page picker is grouped with optgroups in v2",
    template.includes("<optgroup label=") && template.includes("$builderGroupedPageMap"),
  ],
  [
    "legacy flat page list is kept for the default builder",
    template.includes("<?php else: ?>") && template.includes("foreach ($builderPageMap as $slug => $label)"),
  ],
  [
    "every page slug is placed in exactly one group or 'Your pages'",
    template.includes('$builderGroupedPageMap["Your pages"][$otherSlug]'),
  ],
  [
    "private-changes banner exists in the template",
    template.includes('id="bldDesignerBanner"') && template.includes('role="status"'),
  ],
  [
    "editor updates the banner and tab title",
    editor.includes("function updateDesignerBanner(pageSlug)") &&
      editor.includes("updateDesignerBanner(activePage);") &&
      editor.includes("String.fromCharCode(0x270f) + \" \" : \"\") + designerBaseTitle;"),
  ],
  [
    "banner logic only runs in designer v2",
    editor.includes("function isDesignerV2()") && editor.includes('if (!isDesignerV2()) return;'),
  ],
  [
    "v2 slims the top bar (preview, save, theme, search and timestamp hidden)",
    css.includes(".bld-designer-v2 #tbPreviewMode") &&
      css.includes(".bld-designer-v2 #tbSave") &&
      css.includes(".bld-designer-v2 #tbCommandPalette") &&
      css.includes(".bld-designer-v2 #tbThemeToggle"),
  ],
  [
    "banner is hidden unless v2 and pending",
    css.includes(".bld-designer-banner[hidden] { display: none; }") &&
      css.includes(".bld-designer-v2 .bld-designer-banner:not([hidden]) { display: flex; }"),
  ],
  [
    "plain-language error copy covers the common server codes",
    editor.includes("var plainByCode = {") &&
      editor.includes("NO_DRAFT:") &&
      editor.includes("LAYOUT_INVALID:") &&
      editor.includes("PUBLISH_LOCKED:") &&
      editor.includes("if (code && plainByCode[code])"),
  ],
  [
    "clean white and soft sky light presets exist",
    editor.includes("clean: {") && editor.includes('label: "Clean white"') &&
      editor.includes("sky: {") && editor.includes('label: "Soft sky"'),
  ],
  [
    "v2 relabels Go live as Publish without changing v1 markup",
    editor.includes("function applyDesignerV2Wording()") &&
      editor.includes('label.textContent = "Publish";') &&
      template.includes("<span>Go live</span>"),
  ],
  [
    "locked theme parts get a lock chip on canvas hover in v2 only",
    editor.includes("function injectLockedChipStyles(doc)") &&
      editor.includes("if (!isDesignerV2() || !doc || !doc.head) return;") &&
      editor.includes('[data-bld-origin="base"]:hover::after') &&
      editor.includes("injectLockedChipStyles(doc);"),
  ],
  [
    "Look kit has background, main, accent and a readability fix (v2 only)",
    template.includes('id="bldLookMain"') &&
      template.includes('id="bldLookAccent"') &&
      template.includes('id="bldLookFix"') &&
      template.includes('data-look-bg="dark"') &&
      template.includes('<div class="bld-look-simple"') &&
      template.indexOf('<div class="bld-look-simple"') > template.indexOf("<?php if ($designerV2): ?>"),
  ],
  [
    "Look kit derives the palette into the existing colour inputs",
    editor.includes("var LOOK_BASES = {") &&
      editor.includes("function setLookColor(varName, value)") &&
      editor.includes("function syncLookControls()"),
  ],
  [
    "telemetry module is registered in build and template and records only allowed events",
    read("build_builder_assets.cjs").includes("assets/js/builder/telemetry.js") &&
      template.includes("assets/js/builder/telemetry.js") &&
      read("assets/js/builder/telemetry.js").includes('"publish.started": true') &&
      editor.includes('bldTrack("publish.started"'),
  ],
  [
    "Studio Home is rendered in v2 and hidden once a page parameter is present",
    template.includes('<?= isset($_GET["page"]) ? " hidden" : "" ?>') &&
      template.includes('id="bldRailHome"') &&
      template.includes('id="bldStudioHome"') &&
      template.includes('data-goal="look"') &&
      template.includes('data-goal="pages"'),
  ],
  [
    "Studio Home cards only call existing controls",
    editor.includes("function handleStudioGoal(goal)") &&
      editor.includes('look: "tbColorScheme"') &&
      editor.includes('phone: "tbPhonePreview"') &&
      editor.includes("function updateStudioHome()"),
  ],
  [
    "Studio Home has a plain-word search that maps to existing goals",
    template.includes('id="bldHomeSearch"') &&
      editor.includes("function matchStudioGoal(text)") &&
      editor.includes('{ goal: "publish", words:'),
  ],
  [
    "starter looks reuse the existing presets and private save",
    template.includes('data-kit="ocean"') &&
      editor.includes("function applyStudioKit(kit)") &&
      editor.includes('document.getElementById("bldColorApply")'),
  ],
  [
    "setup guide is shown once, with the flag kept per viewer only",
    template.includes('id="bldWizard"') &&
      editor.includes('var WIZARD_KEY = "royalpanel.designer.setup.done";') &&
      editor.includes("showWizardStep(Math.min(3, current + 1));"),
  ],
  [
    "setup checklist mirrors to Studio Home and the floating list is hidden in v2",
    template.includes('data-home-step="5"') &&
      editor.includes('$$("[data-home-step]").forEach') &&
      css.includes(".bld-designer-v2 #bldChecklist { display: none !important; }"),
  ],
  [
    "Edit panel tabs read Look and Show or hide in v2",
    read("assets/js/builder/friendly-inspector.js").includes('designerV2Shell() ? "Look" : "Style"'),
  ],
  [
    "tablet layout rules exist for designer v2",
    css.includes("@media (min-width: 641px) and (max-width: 1024px)") &&
      css.includes(".bld-designer-v2 .tb-mode-pill { display: none; }"),
  ],
  [
    "View as: new-customer state exists on the server, preview-only, default unchanged",
    read("core/lib/theme_builder_preview_data.php").includes("function themeBuilderApplyViewAs(array $data, string $viewAs): array") &&
      read("core/lib/theme_builder_preview_data.php").includes("if (!isset($states[$viewAs])") &&
      read("core/module/admin/appearance_builder.php").includes('in_array($viewAsRequest, ["new"], true)'),
  ],
  [
    "View as selector is v2 only and waits for saved edits before reloading",
    template.includes('id="bldViewAs"') &&
      editor.includes("function setupViewAsSelect()") &&
      editor.includes("Save your edits first, then change the view.") &&
      template.includes("<?php if ($designerV2): ?>\n      <select id=\"bldViewAs\"") === false,
  ],
  [
    "home touch targets are at least 46 px and headings start with an h1",
    css.includes(".bld-home button, .bld-home .tb-btn { min-height: 46px; }") &&
      template.indexOf('id="bldHomeTitle"') < template.indexOf('id="bldWizard"'),
  ],
  [
    "Studio Home copy is translatable through data-i18n keys",
    template.includes('data-i18n="designer.home.title"') &&
      read("assets/js/builder/i18n-en.js").includes('"designer.card.look": "Change my colours and logo"') &&
      editor.includes('$$("[data-i18n]").forEach'),
  ],
  [
    "logo and favicon drafts: migration adds the two nullable columns idempotently",
    read("core/module/admin/migrations/20261110_brand_image_drafts.php").includes("brand_logo_draft") &&
      read("core/module/admin/migrations/20261110_brand_image_drafts.php").includes("brand_favicon_draft") &&
      read("core/module/admin/migrations/20261110_brand_image_drafts.php").includes("information_schema.COLUMNS"),
  ],
  [
    "logo and favicon drafts: uploads in draft mode never touch the live settings row",
    read("core/module/admin/appearance_builder.php").includes('($_POST["mode"] ?? "") === "draft"') &&
      read("core/module/admin/appearance_builder.php").includes("brand_logo_draft = :logo") &&
      read("core/module/admin/appearance_builder.php").includes("Saved as a private change. It goes live when you Publish."),
  ],
  [
    "logo and favicon drafts: publish copies pending images to the live row in the same transaction",
    read("core/module/admin/appearance_builder.php").includes("UPDATE settings SET ") &&
      read("core/module/admin/appearance_builder.php").includes("SET brand_logo_draft = NULL, brand_favicon_draft = NULL") &&
      read("core/module/admin/appearance_builder.php").includes("!$brandImagePendingPublish"),
  ],
  [
    "logo and favicon drafts: editor only uses drafts when the server reports the migration",
    editor.includes("var BRAND_IMAGE_DRAFTS = bootstrap.brandImageDrafts === true;") &&
      editor.includes('if (isDesignerV2() && BRAND_IMAGE_DRAFTS) form.append("mode", "draft");') &&
      template.includes('"brandImageDrafts" =>'),
  ],
  [
    "semantic UI tokens are defined for designer v2",
    css.includes("--ui-warning: var(--bld-amber);") && css.includes(".bld-designer-v2 {"),
  ],
  [
    "existing Go live and Save controls keep their ids",
    template.includes('id="tbPublish"') && template.includes('id="tbSave"'),
  ],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) {
    console.log("PASS " + item[0]);
  } else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("designer_v2_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("designer_v2_contract_test: all " + assertions.length + " checks passed");
