const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const inspector = read("assets/js/builder/friendly-inspector.js");
const css = read("assets/css/admin/builder.css");
const template = read("core/temp/admin/appearance/themes-builder.php");
const appearance = read("core/module/admin/appearance.php") + fs.readFileSync(path.join(__dirname, "..", "..", "core", "module", "admin", "appearance_builder.php"), "utf8");
const indexPhp = read("index.php");
const lib = read("core/lib/theme_builder_preview_link.php");

const assertions = [
  ["publishEverything exists", editor.includes("function publishEverything")],
  ["pending list helper exists", editor.includes("function listPendingPublishItems")],
  ["go live list rendered", editor.includes("function renderGoLiveList") && template.includes('id="bldGoLiveList"')],
  // Comprehensive audit Step 19: the verified batch owner reports failures
  // per item and never claims success it did not verify.
  [
    "publish batch reports verified failures",
    editor.includes("function runPublishBatch(") &&
      editor.includes("publishSingleItemVerified(item)") &&
      editor.includes("summary.failed.push({"),
  ],
  ["brand draft read from server", editor.includes("response.has_unpublished_changes === true") && editor.includes("setBrandDraftPending(")],
  ["settings-load returns status", appearance.includes('"status" => $row["status"] ?? null')],
  ["settings-load returns has_unpublished_changes", appearance.includes('"has_unpublished_changes" => $settingsHasUnpublished')],
  ["preview-link action exists", appearance.includes('$builderAction == "preview-link"')],
  ["preview-link is POST only", /preview-link[\s\S]{0,400}REQUEST_METHOD/.test(appearance)],
  ["preview token hashed", lib.includes('hash("sha256", $token)')],
  ["preview token format checked", lib.includes("[a-f0-9]{48}")],
  // Comprehensive audit Step 6: preview tokens resolve to immutable snapshots
  // in an isolated branch; the old cookie-driven $builderPreviewActive draft
  // toggle is gone on purpose.
  [
    "storefront resolves preview snapshots",
    indexPhp.includes("themeBuilderPreviewSnapshotFind") &&
      indexPhp.includes("bld_preview") &&
      !indexPhp.includes("$builderPreviewActive"),
  ],
  [
    "storefront preview branch sends strict CSP",
    indexPhp.includes("default-src 'none'") &&
      indexPhp.includes("base-uri 'none'"),
  ],
  ["storefront sends noindex for previews", indexPhp.includes("X-Robots-Tag: noindex")],
  ["no third-party QR call", !editor.includes("api.qrserver.com")],
  ["QR drawn locally", editor.includes("window.qrcode(0") && template.includes("qrcode-generator/qrcode.js")],
  ["phone item enabled", !/id="tbPhonePreview"[^>]*hidden/.test(template)],
  ["Show me buttons", editor.includes("data-fix-issue") && css.includes(".bld-golive-fix")],
  ["lock note", inspector.includes("fi-lock-note") && css.includes(".fi-lock-note")],
  ["extra quick fixes", inspector.includes('case "quick-center"') && inspector.includes('case "quick-bold"')],
  ["View menu group is Pro-only", /tb-more-menu__label tb-pro-only"[^>]*>View</.test(template)],
  ["old separate-colour toast removed", !editor.includes("Your colour changes are separate")],
];

const failures = assertions.filter(function (a) {
  return !a[1];
});
assertions.forEach(function (a) {
  console.log((a[1] ? "PASS " : "FAIL ") + a[0]);
});
if (failures.length) {
  console.error(failures.length + " Round B assertion(s) failed.");
  process.exit(1);
}
console.log("Round B UX contract: all " + assertions.length + " checks passed.");
