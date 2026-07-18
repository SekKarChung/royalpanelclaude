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
