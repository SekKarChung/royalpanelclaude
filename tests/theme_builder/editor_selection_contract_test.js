(function () {
  "use strict";

  var fs = require("fs");
  var path = require("path");
  var assert = require("assert");
  var espree = require("espree");
  var runInNewContext = require("vm").runInNewContext;
  var inspectorSource = fs.readFileSync(path.resolve(__dirname, "../../assets/js/builder/friendly-inspector.js"), "utf8");
  var inspectorAst = espree.parse(inspectorSource, { ecmaVersion: "latest", sourceType: "script", range: true });
  var contextFunction;
  function findContext(node) {
    if (!node || typeof node !== "object") return;
    if (node.type === "FunctionDeclaration" && node.id.name === "selectedContext") contextFunction = node;
    Object.values(node).forEach(function (child) {
      if (Array.isArray(child)) child.forEach(findContext);
      else if (child && typeof child === "object") findContext(child);
    });
  }
  findContext(inspectorAst);
  assert(contextFunction, "Inspector context function exists");
  var selectedContext = runInNewContext("(" + inspectorSource.slice(contextFunction.range[0], contextFunction.range[1]) + ")", {
    window: { ThemeBuilderBaseNodeUtils: { definitionCapabilities: function () { return { content: true }; } } },
  });
  var wrapper = { getAttributes: function () { return {}; }, parent: function () { return null; } };
  var selected = { view: { el: { isConnected: false } }, getAttributes: function () { return {}; }, parent: function () { return wrapper; } };
  var fakeEditor = { getSelected: function () { return selected; }, DomComponents: { getWrapper: function () { return wrapper; } } };
  assert.strictEqual(selectedContext(fakeEditor).component, selected, "An attached model remains editable during a view replacement");
  selected.getAttributes = function () { return { "data-bld-origin": "base", "data-bld-node": "dashboard.profile-title" }; };
  selected.get = function () { return {}; };
  assert.strictEqual(selectedContext(fakeEditor).mode, "base-node", "Attached base text retains its content controls with a stale view");
  selected.parent = function () { return null; };
  selected.view.el.isConnected = true;
  assert.strictEqual(selectedContext(fakeEditor).mode, "none", "Detached models are rejected even when their old view remains connected");
  console.log("PASS: inspector selection follows model ownership during canvas replacement");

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
