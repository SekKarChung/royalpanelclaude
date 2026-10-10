const fs = require("fs");
const path = require("path");

const root = path.resolve(__dirname, "..", "..");
const template = fs.readFileSync(
  path.join(root, "core", "temp", "admin", "appearance", "themes-builder.php"),
  "utf8",
);
const editor = fs.readFileSync(
  path.join(root, "assets", "js", "builder", "editor-app.js"),
  "utf8",
);
const css = fs.readFileSync(
  path.join(root, "assets", "css", "admin", "builder.css"),
  "utf8",
);
const inspector = fs.readFileSync(
  path.join(root, "assets", "js", "builder", "friendly-inspector.js"),
  "utf8",
);
const blocks = fs.readFileSync(
  path.join(root, "assets", "js", "builder", "smm-blocks.js"),
  "utf8",
);
const i18n = fs.readFileSync(
  path.join(root, "assets", "js", "builder", "i18n-en.js"),
  "utf8",
);
const appearance = fs.readFileSync(
  path.join(root, "core", "module", "admin", "appearance.php"),
  "utf8",
);
const renderer = fs.readFileSync(
  path.join(root, "core", "lib", "layout_renderer.php"),
  "utf8",
);
const siteIndex = fs.readFileSync(path.join(root, "index.php"), "utf8");
const validator = fs.readFileSync(
  path.join(root, "core", "lib", "theme_builder_validator.php"),
  "utf8",
);
const sanitizer = fs.readFileSync(
  path.join(root, "core", "lib", "theme_builder_html_sanitizer.php"),
  "utf8",
);

const assertions = [
  ["beginner quick-start guide", template.includes('id="bldQuickGuide"')],
  ["click-to-add block library", editor.includes("function addBlockById(blockId)")],
  ["keyboard accessible block cards", editor.includes('block.setAttribute("tabindex", "0")')],
  ["distraction-free preview", template.includes('id="tbPreviewMode"') && css.includes("body.is-preview-mode")],
  ["collapsible side panels", template.includes('id="tbToggleBlocks"') && template.includes('id="tbToggleInspector"')],
  ["publish-time interaction lock", editor.includes('document.body.classList.toggle("builder-is-busy", busy)')],
  ["accessible modal state", editor.includes('element.setAttribute("aria-hidden", "false")')],
  ["topmost stacked modal handling", editor.includes("openModals[openModals.length - 1]")],
  ["working Help action", editor.includes('on(helpButton, "click"')],
  ["search empty state", template.includes('id="blockSearchEmpty"')],
  ["universal command palette", template.includes('id="bldCommandModal"') && editor.includes("function openCommandPalette()")],
  ["contextual element controls", template.includes('id="selectionActions"') && editor.includes("function moveSelectedComponent(direction)")],
  ["live draft state badge", template.includes('id="tbPageState"') && editor.includes("function updatePageStateBadge(pageSlug)")],
  ["visible autosave countdown", editor.includes('"Autosave in " + remaining + "s"')],
  ["one-click popular sections", template.includes('id="bldQuickAdd"') && editor.includes("function setupQuickAddSections()")],
  ["page switch state synchronization", editor.includes("activePage = pageSlug;\n          replaceBuilderPageInUrl(pageSlug);\n          toggleAudienceSelect();")],
  ["duplicate stable-class cleanup", editor.includes("typeof component.removeClass === \"function\"")],
  ["recursive duplicate instances", editor.includes("node.components().each(refreshInstance)")],
  ["failed page-switch recovery", editor.includes("the previous page was restored") && editor.includes("loader.hidden = true")],
  ["one-click delete recovery", editor.includes('toast("Element deleted."') && editor.includes('label: "Undo"')],
  // ── UI/UX redesign (phases 1-8) ─────────────────────────────
  ["left icon rail with five destinations", template.includes('id="builderRail"') && template.includes('data-rail-tab="brand"') && template.includes('data-rail-tab="help"')],
  ["plain-language mode pill", template.includes('id="tbModeToggle"') && editor.includes('isSimple ? "Simple mode" : "Pro tools"')],
  ["go live wording and review modal", template.includes("<span>Go live</span>") && template.includes('id="bldGoLiveModal"') && template.includes('id="bldGoLivePage"')],
  ["restore points wording", template.includes("Restore points")],
  ["floating canvas toolbar", template.includes('id="bldFloatingToolbar"') && editor.includes("function positionFloatingToolbar(selected)")],
  ["clickable breadcrumb path", template.includes('id="bldBreadcrumbPath"') && editor.includes("function updateBreadcrumbs(selected)")],
  ["getting-started checklist", template.includes('id="bldChecklist"') && editor.includes("function checkChecklistStep(stepNum)")],
  ["checklist marked by block adds", editor.includes("window.checkChecklistStep(1)")],
  ["help drawer with search", template.includes('id="bldHelpDrawer"') && editor.includes("function openHelpDrawer()")],
  ["spotlight guided tour", template.includes('id="bldSpotlight"') && editor.includes("function startSpotlightTour()")],
  ["plain-language error rewriting", editor.includes("function friendlyBuilderErrorMessage(error)") && editor.includes("Your session expired while you were editing")],
  ["session-expiry refresh action", editor.includes('label: "Refresh"')],
  ["ghost outlines for hidden items", editor.includes("body:not(.bld-preview-on).bld-device-mobile .bld-hide-mobile") && editor.includes('content: "Hidden on phone"')],
  ["add-section insertion lines", editor.includes("function installSectionInsertLines()") && editor.includes(".bld-insert-btn")],
  ["no silent hiding note", template.includes('id="bldHiddenNote"') && editor.includes("function updateHiddenBlocksNote()")],
  ["brand presets with readability check", template.includes('id="bldColorPresets"') && editor.includes("function updateColorReadability()") && editor.includes("COLOR_PRESETS")],
  ["ready-made page promo", template.includes('id="tbMakeoverMenu"') && template.includes('id="bldMakeoverModal"')],
  ["edit panel tabs (content/design/show hide)", inspector.includes('"fi-tabs"') && inspector.includes("data-fi-tab-btn")],
  ["link picker with validation", inspector.includes('data-fi-action="link-kind"') && inspector.includes("function validateHelperMessage(control)")],
  ["picture description guidance", inspector.includes("Describe this picture for visitors")],
  ["readability warning for text colour", inspector.includes("function contrastHint(textColor, background)") && inspector.includes("data-fi-contrast")],
  ["simple mode hides exact values", css.includes("body.bld-mode-simple .fi-pro-only") && inspector.includes("fi-slider-row fi-pro-only")],
  ["help drawer + spotlight styles", css.includes(".bld-help-drawer") && css.includes(".bld-spotlight")],
  ["reduced motion support", css.includes("prefers-reduced-motion")],
  ["pre-publish checks in go-live review", template.includes('id="bldGoLiveChecks"') && editor.includes("function collectPrePublishIssues()") && editor.includes("function renderGoLiveChecks()")],
  ["pre-publish checks cover alt, links and placeholders", editor.includes("pictures have no description") && editor.includes("links have no destination") && editor.includes("looks like a placeholder")],
  ["go-live checks are suggestions not blockers", editor.includes("you can still go live and fix them later")],
  ["one-time first-selection tip", editor.includes("royalpanel.builder.tip-select.v1") && editor.includes("Use the toolbar above the element")],
  ["unregistered theme elements are locked, not trapped", inspector.includes("This part comes from your theme and cannot be changed from here") && inspector.includes('"open-registered-ancestor"')],
  ["locked element offers the editable part above", inspector.includes("findRegisteredBaseAncestor") && inspector.includes("the editable part above")],
  ["save guard exempts registered theme nodes", editor.includes("Registered nodes (data-bld-node) are exempt") && editor.includes('if (componentAttrs["data-bld-node"]) return;')],
  ["first selection does not mark the page dirty", editor.includes("function isViewOnlyComponentChange(component)") && editor.includes("VIEW_ONLY_CHANGE_KEYS") && editor.includes("bldBaseContentOverride: true")],
  ["style edits mark the page dirty", editor.includes("component:styleUpdate styleable:change")],
  ["hidden-on-device banner", template.includes('id="bldHiddenBanner"') && editor.includes("function updateHiddenDeviceBanner()") && css.includes(".bld-hidden-banner")],
  ["add scrolls to and flashes the new element", editor.includes('newEl.scrollIntoView({ behavior: "smooth", block: "center" })') && editor.includes("bld-added-flash")],
  ["friendly block placement messages", editor.includes("Try it on") && editor.includes("This section isn't designed for this page") && blocks.includes("Drop it inside a highlighted area of the page.")],
  ["per-group reset controls", inspector.includes("fi-group-reset") && inspector.includes('groupResetButton("spacing", "padding,margin")') && inspector.includes('data-fi-action="reset-group"')],
  ["brand colour swatches in colour pickers", inspector.includes("fi-swatch-row") && inspector.includes('data-fi-action="swatch-color"') && css.includes(".fi-swatch")],
  ["rail Add icon toggles the drawer and remembers it", editor.includes("royalpanel.builder.left-collapsed") && editor.includes("wasCollapsed")],
  ["panel layout remembered between visits", editor.includes('"royalpanel.builder." + side + "-collapsed"')],
  ["simple mode hides the palette button", css.includes("body.bld-mode-simple #tbCommandPalette")],
  // ── Completing the recommendations (uploads, brand, safety, i18n) ──
  ["picture upload endpoint for the builder", appearance.includes('$builderAction == "upload-image"') && appearance.includes('uploads/builder')],
  ["my uploads list endpoint", appearance.includes('$builderAction == "list-uploads"') && appearance.includes('"items"')],
  ["version layout preview endpoint", appearance.includes('$builderAction == "version-layout"') && appearance.includes("theme_layout_versions")],
  ["logo and favicon save endpoint", appearance.includes('$builderAction == "save-branding"') && appearance.includes("site_logo") && appearance.includes("favicon")],
  ["font pairing and button style validation", appearance.includes('"font_pairing"') && appearance.includes('"button_style"') && appearance.includes('"STYLE_VALUE_INVALID"')],
  ["live css honours font pairing and button style", renderer.includes("function renderBuilderThemeStyleExtras") && renderer.includes("font_pairing") && renderer.includes("button_style") && siteIndex.includes("renderBuilderThemeStyleExtras")],
  ["picture uploader inside the edit panel", inspector.includes("fi-upload-row") && inspector.includes("data-fi-upload") && inspector.includes('data-fi-action="open-uploads"') && inspector.includes("data-fi-pick-url")],
  ["browser-side image compression before upload", editor.includes("function compressImageFile") && editor.includes("window.builderUploadImage") && editor.includes("window.builderListUploads")],
  ["brand drawer font pairing and button style", template.includes('id="bldFontPairing"') && template.includes('id="bldButtonStyle"') && editor.includes("function setBrandStyleControls")],
  ["brand drawer logo and favicon upload", template.includes('id="bldLogoInput"') && template.includes('id="bldFaviconInput"') && editor.includes("function uploadBranding")],
  ["restore points preview before restore", template.includes('id="bldVersionPreviewBanner"') && editor.includes("function previewRestorePoint") && editor.includes("function exitVersionPreview")],
  ["version preview pauses saving", editor.includes("function setPreviewPaused") && editor.includes("if (versionPreview) return;")],
  ["my blocks reuse saved areas", template.includes('id="bldMyBlocks"') && template.includes('id="bldMyBlockModal"') && editor.includes('MY_BLOCKS_KEY') && editor.includes("function insertMyBlock")],
  ["gentle per-page nudges", editor.includes("function runPageNudges") && editor.includes('"royalpanel.builder.nudge."')],
  ["rotate device preview toggle", template.includes('id="tbRotateDevice"') && editor.includes("var deviceRotated") && editor.includes("? 1024 : 768") && editor.includes("? 667 : 375")],
  ["bigger text and light chrome toggles", editor.includes("bld-text-large") && editor.includes("bld-chrome-light") && css.includes("body.bld-chrome-light") && css.includes("body.bld-text-large")],
  ["hover chip names elements on the canvas", editor.includes("function installHoverChip") && editor.includes('chip.className = "bld-hover-chip"')],
  ["empty-state buttons add first sections", editor.includes("bld-empty-add-btn") && editor.includes('class="bld-empty-actions"')],
  ["ready-made layout replace or append", template.includes('id="bldMakeoverTemplate"') && template.includes('name="mkTemplateMode"') && editor.includes("function populateMakeoverTemplates") && editor.includes("function applyReadyMadeTemplate")],
  ["leave guard offers save and leave", editor.includes('I18N.t("leave.saveAndLeave", "Save & leave")') && editor.includes('I18N.t("leave.withoutSaving", "Leave without saving")') && editor.includes('I18N.t("leave.stay", "Stay here")')],
  ["conflict recovery offers reload latest", editor.includes('label: "Reload latest"') && editor.includes("CHECKSUM_MISMATCH")],
  ["go-live review summarises the changes", editor.includes("This update includes") && editor.includes("bld-golive-check--summary")],
  ["page outline rename", editor.includes("function setupLayerRename") && editor.includes('data-bld-custom-label')],
  ["help drawer replays the tour and links support", template.includes('id="bldHelpTour"') && template.includes('id="bldHelpSupport"')],
  ["modals support a third plain-language choice", template.includes('id="bldModalThird"') && editor.includes('closeModal("third")')],
  ["i18n dictionary wired into both editors", i18n.includes("window.BuilderI18n") && i18n.includes('"upload.pickedPicture"') && editor.includes("window.BuilderI18n") && inspector.includes("window.BuilderI18n")],
  ["url validation helpers do not collide across loader paths", validator.includes("function themeBuilderIsValidUrl") && sanitizer.includes("function themeBuilderIsSafeHrefUrl") && !sanitizer.includes("function themeBuilderIsValidUrl")],
  ["image block placeholder saves cleanly", blocks.includes("data:image/png;base64,") && !blocks.includes("data:image/svg+xml")],
  // ── Second completion pass (compare, QR, quick fixes, dots) ──
  ["published uploads are served through the front controller", siteIndex.includes('stripos((string) $_SERVER["REQUEST_URI"], "/uploads/") === 0') && siteIndex.includes('"image/webp"')],
  ["page status dots endpoint", appearance.includes('$builderAction == "pages-status"') && editor.includes("function applyPageStatusDots")],
  ["before / after comparison endpoint", appearance.includes('$builderAction == "compare-pages"') && appearance.includes("renderBuilderSectionFragments(")],
  ["go-live review shows before and after panes", template.includes('id="bldGoLiveCompare"') && template.includes('id="bldGoLiveFrameLive"') && template.includes('id="bldGoLiveFrameDraft"') && editor.includes("function loadGoLiveCompare") && css.includes(".bld-golive-compare")],
  ["go-live compare has desktop and phone tabs", template.includes('data-cmp-device="desktop"') && template.includes('data-cmp-device="phone"') && editor.includes("function setupGoLiveCompare")],
  ["go-live review explains other pages are untouched", template.includes("every other page stays exactly as it is")],
  ["preview in a new tab", template.includes('id="tbPreviewTab"') && editor.includes("function setupPreviewTools") && editor.includes("Preparing your preview")],
  ["phone preview modal stays offline (no third-party QR)", template.includes('id="bldPhoneModal"') && template.includes('id="bldPhoneQr"') && template.includes('id="bldPhoneCopy"') && !editor.includes("qrserver") && css.includes(".bld-phone-qr")],
  ["quiet autosave wording in simple mode", editor.includes('"Saving automatically soon"') && editor.includes('"Autosave in " + remaining + "s"')],
  ["width presets include narrow", inspector.includes(">Narrow</option>") && inspector.includes('val === "narrow"') && inspector.includes('"max-width", "720px"')],
  ["exact width and height values are pro only", inspector.includes('fi-row fi-pro-only"><label class="fi-label">Custom Width') && inspector.includes('fi-row fi-pro-only"><label class="fi-label">Custom Height') && css.includes('option[value="custom"]')],
  ["quick fixes stack columns and enlarge text", inspector.includes('data-fi-action="quick-stack"') && inspector.includes('data-fi-action="quick-text-larger"') && inspector.includes('"grid-template-columns", "1fr"') && css.includes(".fi-quickfix")],
  // ── Third completion pass (thumbnails, recent colours, video slots) ──
  ["restore point thumbnails endpoint", appearance.includes('$builderAction == "version-preview"') && appearance.includes("theme_layout_versions")],
  ["restore rows render lazy thumbnails", editor.includes("function loadHistoryThumbnails") && editor.includes('data-thumb-version') && editor.includes("function fetchVersionPreview") && css.includes(".bld-history-thumb")],
  ["recent colours row in colour pickers", inspector.includes("recent-colors.v1") && inspector.includes("function recentColorRow") && inspector.includes("function rememberRecentColor") && css.includes(".fi-swatch--recent")],
  ["help drawer lists video guides", template.includes('id="bldHelpVideos"') && template.includes("assets/videos/builder/") && template.includes('"change-your-headline"') && editor.includes("function setupHelpVideos") && css.includes(".bld-help-video")],
];

const failures = assertions.filter(([, passed]) => !passed);
assertions.forEach(([name, passed]) => {
  console.log(`${passed ? "PASS" : "FAIL"}: ${name}`);
});

if (failures.length) {
  process.exitCode = 1;
} else {
  console.log("editor_ux_contract_test: PASS");
}
