const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const template = read("core/temp/admin/appearance/themes-builder.php");
const editor = read("assets/js/builder/editor-app.js");
const css = read("assets/css/admin/builder.css");
const build = read("build_builder_assets.cjs");
const moduleSource = read("assets/js/builder/easy-studio.js");

function count(text, needle) {
  return text.split(needle).length - 1;
}

const checks = [
  ["body carries the Easy Studio class", template.includes('<body class="builder-active<?= $builderEasyStudio ? " bld-easy" : "" ?>">')],
  ["Easy Studio is limited to Perfect", template.includes('&& $builderTheme === "Perfect"') && template.includes('($_GET["studio"] ?? "easy") !== "guided"')],
  ["module loads before the editor", template.indexOf("assets/js/builder/easy-studio.js") < template.indexOf('assets/js/builder/editor-app.js")')],
  ["module is in the build list", build.includes('"assets/js/builder/easy-studio.js"')],
  ["page button exists once", count(template, 'id="bldEasyPageButton"') === 1],
  ["Swap design starts hidden", template.includes('aria-label="Swap design" hidden')],
  ["existing page list is kept", count(template, 'id="tbPageSelect"') === 1],
  ["existing shell class line is unchanged", template.includes('<?= $guidedWorkspace ? " bld-guided" : "" ?>"')],
  ["editor mounts the module once", count(editor, "window.ThemeBuilderEasyStudio.mount(editor, {") === 1],
  ["swap uses the existing replace control", editor.includes('document.getElementById("selectionReplace")')],
  ["module does not touch the network", !/fetch\(|XMLHttpRequest|sendBeacon/.test(moduleSource)],
  ["module does not change saved content", !/setComponents|getHtml|\.addClass\(|\.remove\(\)/.test(moduleSource)],
  ["every new layout rule is scoped", css.includes("body.bld-easy .bld-guided.builder-shell .builder-topbar")],
  ["publish rules use the body scope", css.includes("body.bld-easy #bldGoLiveModal .bld-golive-summary")],
  ["stale site style message is guided-aware", editor.includes('isGuidedWorkspace() ? "Site style saved privately.')],
];

let failed = 0;
checks.forEach(function (check) {
  if (check[1]) {
    console.log("PASS " + check[0]);
  } else {
    failed += 1;
    console.error("FAIL " + check[0]);
  }
});
if (failed) {
  console.error("easy_studio_contract_test: " + failed + " failed");
  process.exit(1);
}
console.log("easy_studio_contract_test: all " + checks.length + " checks passed");
