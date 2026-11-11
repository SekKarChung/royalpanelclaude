const fs = require("fs");
const path = require("path");

const root = path.resolve(__dirname, "..", "..");
const layoutRenderer = fs.readFileSync(path.join(root, "core", "lib", "layout_renderer.php"), "utf8");
const httpLib = fs.readFileSync(path.join(root, "core", "lib", "theme_builder_http.php"), "utf8");
const appearance = fs.readFileSync(path.join(root, "core", "module", "admin", "appearance.php"), "utf8") + fs.readFileSync(path.join(__dirname, "..", "..", "core", "module", "admin", "appearance_builder.php"), "utf8");
const inspector = fs.readFileSync(path.join(root, "assets", "js", "builder", "friendly-inspector.js"), "utf8");
const editorApp = fs.readFileSync(path.join(root, "assets", "js", "builder", "editor-app.js"), "utf8");
const smmBlocks = fs.readFileSync(path.join(root, "assets", "js", "builder", "smm-blocks.js"), "utf8");

const assertions = [
  ["D-1: layout_renderer.php defines array_is_list polyfill", layoutRenderer.includes('function array_is_list(array $array): bool')],
  ["D-1: theme_builder_http.php defines array_is_list polyfill", httpLib.includes('function array_is_list(array $array): bool')],
  ["D-2: editor-app.js canvas styles include bld-hide-desktop media query", editorApp.includes('.bld-hide-desktop { display: none !important; }')],
  ["D-2: editor-app.js canvas styles include bld-hide-tablet media query", editorApp.includes('.bld-hide-tablet { display: none !important; }')],
  ["D-2: editor-app.js canvas styles include bld-hide-mobile media query", editorApp.includes('.bld-hide-mobile { display: none !important; }')],
  ["D-3: editor-app.js wires handleGlobalKeydown to canvas iframe", editorApp.includes('doc.addEventListener("keydown", handleGlobalKeydown)')],
  ["D-3: editor-app.js wires handleGlobalKeydown to parent document", editorApp.includes('document.addEventListener("keydown", handleGlobalKeydown)')],
  ["D-4: smm-blocks.js addBuilderBlock pre-stamps data-id", smmBlocks.includes('"data-id": blockId')],
  ["D-4: smm-blocks.js deferred callback calls applyPageBlockRestrictions", smmBlocks.includes('applyPageBlockRestrictions(activePage)')],
  ["D-5: appearance.php migration screen references v7 migration sql", appearance.includes('20260609_theme_builder_v7.sql')],
  ["D-6: friendly-inspector.js isDeferredTextControl includes image-src and link-url", inspector.includes('action === "image-src"') && inspector.includes('action === "link-url"')],
  ["D-7: friendly-inspector.js explicit removeClass/addClass for visible-desktop", inspector.includes('component.removeClass("bld-hide-desktop")') && inspector.includes('component.addClass("bld-hide-desktop")')]
];

let failed = 0;
assertions.forEach(([name, passed]) => {
  if (passed) {
    console.log(`PASS: ${name}`);
  } else {
    console.error(`FAIL: ${name}`);
    failed++;
  }
});

if (failed > 0) {
  process.exitCode = 1;
} else {
  console.log("v6_integrity_contract_test: ALL PASSED");
}
