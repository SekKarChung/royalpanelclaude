(function () {
  "use strict";

  var fs = require("fs");
  var path = require("path");
  var assert = require("assert");

  var editorPath = path.resolve(
    __dirname,
    "../../assets/js/builder/editor-app.js",
  );
  var code = fs.readFileSync(editorPath, "utf-8");

  // Assert required patterns exist
  var requiredPatterns = [
    'if (def.preview_selector === ":scope")',
    "baseNodeComponents(section, nodeId)",
    "bldBaseInitialState",
    "bldBaseContentOverride",
  ];

  requiredPatterns.forEach(function (pattern) {
    if (code.indexOf(pattern) === -1) {
      throw new Error(
        "Required pattern not found in editor-app.js: " + pattern,
      );
    }
    console.log("PASS: Found required pattern: " + pattern);
  });

  // Assert the old skip pattern does NOT exist
  var forbiddenPattern =
    'if (!def || def.preview_selector === ":scope") return;';
  if (code.indexOf(forbiddenPattern) !== -1) {
    throw new Error(
      "Forbidden old pattern still present in editor-app.js: " +
        forbiddenPattern,
    );
  }
  console.log("PASS: Old skip pattern removed: " + forbiddenPattern);

  // Assert BaseNodeUtils is loaded
  if (code.indexOf("window.ThemeBuilderBaseNodeUtils") === -1) {
    throw new Error(
      "editor-app.js must reference ThemeBuilderBaseNodeUtils",
    );
  }
  console.log("PASS: ThemeBuilderBaseNodeUtils referenced");

  console.log("\nAll editor_selection_contract_test.js tests passed.");
})();
