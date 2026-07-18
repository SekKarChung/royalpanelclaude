// Editor serialization test — verifies normalizeStyleDeclarations and related helpers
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

// Verify normalizeStyleDeclarations exists
check(
  "1. normalizeStyleDeclarations is defined",
  source.includes("function normalizeStyleDeclarations"),
);

// Verify serializeCssRule exists
check(
  "2. serializeCssRule is defined",
  source.includes("function serializeCssRule"),
);

// Verify serializeCssRules exists
check(
  "3. serializeCssRules is defined",
  source.includes("function serializeCssRules"),
);

// Verify buildThemeColorCss exists
check(
  "4. buildThemeColorCss is defined",
  source.includes("function buildThemeColorCss"),
);

// Verify applyColorVarsToCanvas exists
check(
  "5. applyColorVarsToCanvas is defined",
  source.includes("function applyColorVarsToCanvas"),
);

// Verify colorPreviewActive exists
check(
  "6. colorPreviewActive is declared",
  source.includes("var colorPreviewActive"),
);

// Verify committedThemeColorVars exists
check(
  "7. committedThemeColorVars is declared",
  source.includes("var committedThemeColorVars"),
);

// Verify previewThemeColorVars exists
check(
  "8. previewThemeColorVars is declared",
  source.includes("var previewThemeColorVars"),
);

// Verify cancelColorPreview is exposed to window
check(
  "9. window.cancelColorPreview is assigned",
  source.includes("window.cancelColorPreview"),
);

console.log(
  `editor_serialization_test: ${pass} passed, ${fail} failed out of ${pass + fail}`,
);

if (fail > 0) {
  process.exit(1);
}

console.log("editor_serialization_test: PASS");
process.exit(0);
