const fs = require("fs");
const path = require("path");

function read(rel) {
  return fs.readFileSync(path.join(__dirname, "..", "..", rel), "utf8");
}

const template = read("core/temp/admin/appearance/themes-builder.php");
const editor = read("assets/js/builder/editor-app.js");
const css = read("assets/css/admin/builder.css");
const build = read("build_builder_assets.cjs");
const pkg = read("package.json");
const moduleSource = read("assets/js/builder/comfort-kit.js");

function count(text, needle) {
  return text.split(needle).length - 1;
}

const sources = ["ftEdit", "ftDuplicate", "ftSwap", "ftMoveUp", "ftMoveDown", "ftHideDevice", "ftDelete", "tbUndo"];
const classRuleLines = css.split(/\r?\n/).filter(function (line) {
  return line.indexOf(".bld-ck-") !== -1;
});

const checks = [
  ["module tag exists once", count(template, 'assets/js/builder/comfort-kit.js") ?>"></script>') === 1],
  ["module loads after Easy Studio", template.indexOf("assets/js/builder/easy-studio.js") < template.indexOf("assets/js/builder/comfort-kit.js")],
  ["module loads before the editor", template.indexOf("assets/js/builder/comfort-kit.js") < template.indexOf('assets/js/builder/editor-app.js")')],
  ["module is in the build list once", count(build, '"assets/js/builder/comfort-kit.js"') === 1],
  ["build list keeps the editor last", build.indexOf('"assets/js/builder/comfort-kit.js"') < build.indexOf('"assets/js/builder/editor-app.js"')],
  ["editor mounts the module once", count(editor, "window.ThemeBuilderComfortKit.mount(editor, {") === 1],
  ["editor passes notices to the existing toast", editor.includes('toast(message, kind || "info", 4200);')],
  ["module only runs in Easy Studio", moduleSource.includes('document.body.classList.contains("bld-easy")')],
  ["module does not touch the network", !/fetch\(|XMLHttpRequest|sendBeacon/.test(moduleSource)],
  ["module does not store anything", !/localStorage|sessionStorage|document\.cookie/.test(moduleSource)],
  ["module does not change saved content", !/setComponents|getHtml|\.addClass\(|\.remove\(\)|\.append\(/.test(moduleSource)],
  ["every menu action forwards to a control in the template", sources.every(function (id) {
    return count(template, 'id="' + id + '"') === 1 && moduleSource.includes('source: "' + id + '"');
  })],
  ["upload controls the drop feeds still exist", template.includes('id="bldLogoInput"') && template.includes('id="bldFaviconInput"')],
  ["site style has the drop hint once", count(template, 'class="bld-ck-drop-hint"') === 1],
  ["shortcut list names the two gestures", template.includes("Open the actions menu for the selected part") && template.includes("Type new words for text on the page")],
  ["new template text is limited to Easy Studio", count(template, "<?php if ($builderEasyStudio): ?>") >= 5],
  ["there are Comfort Kit style rules", classRuleLines.length >= 20],
  ["every Comfort Kit style rule is scoped", classRuleLines.every(function (line) {
    return line.trim().indexOf("body.bld-easy") === 0;
  })],
  ["hidden bubble and menu stay hidden", css.includes("body.bld-easy .bld-ck-tip[hidden],") && css.includes("body.bld-easy .bld-ck-menu[hidden],")],
  ["guided test script runs the new tests", pkg.includes("node --check assets/js/builder/comfort-kit.js && node tests/theme_builder/comfort_kit_test.cjs && node tests/theme_builder/comfort_kit_contract_test.js")],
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
  console.error(failed + " Comfort Kit contract check(s) failed");
  process.exit(1);
}
console.log("Comfort Kit contract: " + checks.length + " of " + checks.length + " checks passed");
