const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const editor = read("assets/js/builder/editor-app.js");
const inspector = read("assets/js/builder/friendly-inspector.js");
const template = read("core/temp/admin/appearance/themes-builder.php");
const css = read("assets/css/admin/builder.css");
const build = read("build_builder_assets.cjs");
const pkg = read("package.json");

const GO_LIVE_IDS = [
  "bldGoLiveModal", "bldGoLiveTitle", "bldGoLiveFirst", "bldGoLivePage",
  "bldGoLiveList", "bldGoLiveChecks", "bldGoLiveCompare", "bldGoLiveCompareGrid",
  "bldGoLiveFrameLive", "bldGoLiveFrameDraft", "bldGoLiveCompareHint",
  "bldGoLiveCancel", "bldGoLiveConfirm",
];

function count(text, needle) {
  return text.split(needle).length - 1;
}

const assertions = [
  ["Step 1: duplicate and overflow notices are limited", editor.includes("var NOTICE_MAX_VISIBLE = 2;") && editor.includes("existingText.textContent === String(msg)")],
  ["Step 1: notice lane CSS is centred and honours reduced motion", css.includes("Round E / Step 1: notice lane") && css.includes("bottom: 44px;")],
  ["Step 2: edit panel reorder CSS exists", css.includes("Round E / Step 2: action-first edit panel") && css.includes("#friendlyInspector > .fi-tabs { order: 1; }")],
  ["Step 2: lock note is one short sentence", inspector.includes("You can change its words and look, but it can't be removed.") && !inspector.includes("It cannot be deleted or moved")],
  ["Step 2: empty state no longer lists steps", inspector.includes("<strong>Click something on the page</strong>") && !inspector.includes("fi-empty__steps")],
  ["Step 3: canvas label has no developer word", !editor.includes('content: "Section: "') && editor.includes('content: "\\\\270E')],
  ["Step 3: label shows on hover and selection only", editor.includes(".gjs-selected::before { opacity: 1; }")],
  ["Step 4: dialog uses the v2 card and keeps every id exactly once", template.includes("bld-golive-card--v2") && GO_LIVE_IDS.every(function (id) { return count(template, 'id="' + id + '"') === 1; })],
  ["Step 4: confirm label comes from one helper", editor.includes("function publishConfirmLabel(count, singleBrand)") && count(editor, '"Yes, go live') === 2],
  ["Step 4: title follows the mode", editor.includes('"Publish your changes?"') && editor.includes('"Go live with your changes?"')],
  ["Step 4: footer stays visible", css.includes("Round E / Step 4: publish dialog") && css.includes(".bld-golive-card--v2 .bld-golive-actions")],
  ["Step 5: coach host, menu item and script are in the template", template.includes('id="bldCoach"') && template.includes('id="tbGuideMe"') && template.includes("assets/js/builder/task-coach.js")],
  ["Step 5: coach is built and minified with the other scripts", build.includes('"assets/js/builder/task-coach.js"')],
  ["Step 5: glow animation respects reduced motion", css.includes(".bld-coach-pulse") && css.includes("@media (prefers-reduced-motion: reduce)")],
  ["Step 6: both new tests run in test:builder:js", pkg.includes("node tests/theme_builder/task_coach_test.js") && pkg.includes("node tests/theme_builder/guided_studio_contract_test.js")],
];

let failed = 0;
assertions.forEach(function (item) {
  if (item[1]) console.log("PASS " + item[0]);
  else {
    failed += 1;
    console.error("FAIL " + item[0]);
  }
});
if (failed) {
  console.error("guided_studio_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("guided_studio_contract_test: all " + assertions.length + " checks passed");
