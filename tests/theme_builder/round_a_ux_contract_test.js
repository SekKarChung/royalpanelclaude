const fs = require("fs");
const path = require("path");

const root = path.resolve(__dirname, "..", "..");
function read() {
  return fs.readFileSync(path.join.apply(path, [root].concat([].slice.call(arguments))), "utf8");
}

const template = read("core", "temp", "admin", "appearance", "themes-builder.php");
const editor = read("assets", "js", "builder", "editor-app.js");
const inspector = read("assets", "js", "builder", "friendly-inspector.js");
const i18n = read("assets", "js", "builder", "i18n-en.js");
const css = read("assets", "css", "admin", "builder.css");

// Visible text of the template: drop PHP, scripts, styles, comments and tags.
const visibleText = template
  .replace(/<\?php[\s\S]*?\?>/g, " ")
  .replace(/<\?=[\s\S]*?\?>/g, " ")
  .replace(/<script[\s\S]*?<\/script>/gi, " ")
  .replace(/<style[\s\S]*?<\/style>/gi, " ")
  .replace(/<!--[\s\S]*?-->/g, " ")
  .replace(/<[^>]*>/g, " ");
const bannedWords = /\b(areas?|blocks?|layers?|outline)\b/i;
const bannedHits = visibleText
  .split(/\r?\n/)
  .map(function (line) { return line.trim(); })
  .filter(function (line) { return line && bannedWords.test(line) && !/\bPro\b/.test(line); });

const assertions = [
  ["tour has no auto-advance timer", editor.indexOf("setTimeout(advance") === -1],
  ["tour has Back button wired", template.includes('id="bldSpotlightBack"') && editor.includes("backBtn.onclick = goBack")],
  ["Escape closes the tour first", editor.includes('e.key === "Escape" && isSpotlightOpen()')],
  ["no third-party QR service", editor.indexOf("qrserver") === -1],
  ["phone preview item enabled with signed link", !/id="tbPhonePreview"[^>]*\shidden/.test(template) && editor.includes("previewLink")],
  ["Brand menu duplicate is hidden but bound", /id="tbColorScheme"[^>]*\shidden/.test(template) && editor.includes('getElementById("tbColorScheme")')],
  ["menu is grouped with labels", (template.match(/class="tb-more-menu__label/g) || []).length >= 5 && css.includes(".tb-more-menu__label")],
  ["Go live counter exists", template.includes('id="tbPublishCount"') && editor.includes("function updateGoLiveCounter") && css.includes(".tb-count")],
  ["counter refreshes from page state and server list", /updateGoLiveCounter\(\);\r?\n\s*if \(pageSlug !== activePage\) return;/.test(editor) && editor.includes("_serverDraftPages[slug]")],
  ["brand pending flag set and cleared", editor.includes("setBrandDraftPending(true)") && editor.includes("setBrandDraftPending(false)")],
  ["logo/favicon require confirmation", editor.includes("function performBrandingUpload") && editor.includes("Yes, update the live site")],
  ["brand drawer uses plain button names", template.includes("Make colours live") && template.includes("Save colours (private)") && template.includes("Discard colour changes")],
  ["only one primary button in brand drawer", !/id="bldColorApply" class="tb-btn tb-btn--primary"/.test(template)],
  ["writing suggestions are not called AI", inspector.indexOf("AI Suggestions") === -1 && inspector.indexOf("? AI") === -1 && editor.indexOf("AI headline applied") === -1],
  ["suggestions step removed from checklist", template.indexOf('id="chkStep3"') === -1 && editor.includes("if (!chk) continue;")],
  ["i18n has no 'colour draft' wording", i18n.indexOf("colour draft") === -1 && i18n.indexOf("My blocks") === -1],
  ["template visible text avoids banned words (area/block/layer/outline)", bannedHits.length === 0],
];

const failures = assertions.filter(function (a) { return !a[1]; });
assertions.forEach(function (a) { console.log((a[1] ? "PASS" : "FAIL") + ": " + a[0]); });
if (bannedHits.length) {
  console.log("Banned-word lines in template text:\n  " + bannedHits.join("\n  "));
}
if (failures.length) {
  process.exitCode = 1;
} else {
  console.log("round_a_ux_contract_test: PASS");
}
