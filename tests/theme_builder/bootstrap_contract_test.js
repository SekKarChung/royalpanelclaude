// Bootstrap contract test — verifies JavaScript invariants in editor-app.js
import { readFileSync } from "node:fs";
import { strict as assert } from "node:assert";

const source = readFileSync("assets/js/builder/editor-app.js", "utf-8");

let pass = 0;
let fail = 0;

function check(label, condition) {
  if (condition) {
    pass++;
  } else {
    fail++;
    console.error("FAIL: " + label);
  }
}

// 1. Exactly one 'var activePage'
const activePageMatches = source.match(/\bvar activePage\b/g);
check(
  "1. Exactly one var activePage declaration",
  activePageMatches && activePageMatches.length === 1,
);

// 2. resetBuilderColorControlsToDefaults has a function definition
check(
  "2. resetBuilderColorControlsToDefaults is defined",
  source.includes("function resetBuilderColorControlsToDefaults("),
);

// 3. loadPreviewHtml does not return null in catch
const previewFunc = source.match(/function loadPreviewHtml[\s\S]*?^ {2}\}/m);
const previewHasReturnNull =
  previewFunc && /\.catch[\s\S]*?return null/.test(previewFunc[0]);
check("3. loadPreviewHtml catch does not return null", !previewHasReturnNull);

// 4. toggleAudienceSelect() called in switchToPage
const switchToPageContent = source.match(
  /function switchToPage[\s\S]*?^ {2}\}/m,
);
check(
  "4. toggleAudienceSelect() called in switchToPage",
  switchToPageContent &&
    switchToPageContent[0].includes("toggleAudienceSelect()"),
);

// 5. ThemeBuilderBoot.markReady() exists
check(
  "5. ThemeBuilderBoot.markReady() called",
  source.includes("ThemeBuilderBoot.markReady()"),
);

// 6. Does not apply layout['bld-color-vars']
check(
  "6. No bld-color-vars application",
  !source.includes("layout['bld-color-vars']") &&
    !source.includes('layout["bld-color-vars"]'),
);

// 7. saveDraft() captures payload before appending work to the page queue
const saveDraftContent = source.match(/function saveDraft[\s\S]*?^ {2}\}/m);
if (saveDraftContent) {
  const saveDraftBody = saveDraftContent[0];
  const snapshotIndex = saveDraftBody.indexOf("var snapshot");
  const savePromiseIndex = saveDraftBody.indexOf(
    "st.savePromise = st.savePromise",
  );
  check(
    "7. saveDraft() snapshot captured before queue assignment",
    snapshotIndex > -1 &&
      savePromiseIndex > -1 &&
      snapshotIndex < savePromiseIndex,
  );
} else {
  check("7. saveDraft() snapshot captured before queue assignment", false);
}

// 8. bootstrap.initialPage is consumed
check(
  "8. bootstrap.initialPage is consumed",
  source.includes("bootstrap.initialPage"),
);

// 9. replaceBuilderPageInUrl exists
check(
  "9. replaceBuilderPageInUrl exists",
  source.includes("function replaceBuilderPageInUrl"),
);

// 10. history.replaceState is used
check(
  "10. history.replaceState is used",
  source.includes("history.replaceState"),
);

// 11. Raw rules.toJSON() is not assigned directly to gjs-styles
check(
  "11. No raw rules.toJSON() in buildSavePayload",
  !/rules\.toJSON\(\)/.test(source),
);

// 12. serializeCssRules() exists
check(
  "12. serializeCssRules() exists",
  source.includes("function serializeCssRules"),
);

// 13. saveThemeColorSettings(vars) accepts explicit vars
check(
  "13. saveThemeColorSettings(vars) accepts vars argument",
  source.includes("function saveThemeColorSettings(vars)"),
);

// 14. Color cancel restores committedThemeColorVars
check(
  "14. Color cancel restores committedThemeColorVars",
  source.includes("committedThemeColorVars"),
);

console.log(
  `bootstrap_contract_test: ${pass} passed, ${fail} failed out of ${pass + fail}`,
);

if (fail > 0) {
  process.exit(1);
}

console.log("bootstrap_contract_test: PASS");
process.exit(0);
