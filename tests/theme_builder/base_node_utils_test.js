(function () {
  "use strict";

  var fs = require("fs");
  var vm = require("vm");
  var path = require("path");
  var assert = require("assert");

  var scriptPath = path.resolve(
    __dirname,
    "../../assets/js/builder/base-node-utils.js",
  );
  var code = fs.readFileSync(scriptPath, "utf-8");

  var window = {};
  vm.runInNewContext(code, { window: window });
  var utils = window.ThemeBuilderBaseNodeUtils;

  var sampleDef = {
    allowed_properties: ["color", "font-size", "background-color"],
    capabilities: {
      content: true,
      attributes: ["href", "title"],
    },
    multiple: false,
  };

  // Test 1: Unchanged node returns {}
  var empty = utils.diffNodeOverride(
    sampleDef,
    {
      styles: { color: "#fff", "font-size": "16px" },
      content: "Hello",
      attributes: { href: "/home", title: "Home" },
    },
    {
      styles: { color: "#fff", "font-size": "16px" },
      content: "Hello",
      attributes: { href: "/home", title: "Home" },
    },
  );
  assert.equal(Object.keys(empty).length, 0, "Unchanged node should return {}");
  console.log("PASS: Unchanged node returns {}");

  // Test 2: Allowed style change is saved
  var result = utils.diffNodeOverride(
    sampleDef,
    { styles: { color: "#fff" }, content: "", attributes: {} },
    {
      styles: { color: "#000", "font-size": "16px" },
      content: "",
      attributes: {},
    },
  );
  assert.ok(result.styles);
  assert.strictEqual(result.styles.color, "#000");
  console.log("PASS: Allowed style change is saved");

  // Test 3: Disallowed style change is omitted
  var result = utils.diffNodeOverride(
    { allowed_properties: ["color"], capabilities: {} },
    { styles: { color: "#fff" }, content: "", attributes: {} },
    {
      styles: { color: "#000", "font-size": "99px" },
      content: "",
      attributes: {},
    },
  );
  assert.ok(result.styles);
  assert.strictEqual(result.styles.color, "#000");
  assert.strictEqual(result.styles["font-size"], undefined);
  console.log("PASS: Disallowed style change is omitted");

  // Test 4: Content change is saved only when capability is true
  var defContentTrue = {
    allowed_properties: [],
    capabilities: { content: true, attributes: [] },
  };
  var result = utils.diffNodeOverride(
    defContentTrue,
    { content: "Old", attributes: {} },
    { content: "New", attributes: {} },
  );
  assert.strictEqual(result.content, "New");
  console.log("PASS: Content change saved when content capability is true");

  var defContentFalse = {
    allowed_properties: [],
    capabilities: { content: false, attributes: [] },
  };
  var result = utils.diffNodeOverride(
    defContentFalse,
    { content: "Old", attributes: {} },
    { content: "New", attributes: {} },
  );
  assert.strictEqual(result.content, undefined);
  console.log("PASS: Content change omitted when content capability is false");

  // Test 5: Allowed attribute change is saved
  var defWithAttrs = {
    allowed_properties: [],
    capabilities: { content: false, attributes: ["href", "title"] },
  };
  var result = utils.diffNodeOverride(
    defWithAttrs,
    { attributes: { href: "/old", title: "Old" } },
    { attributes: { href: "/new", title: "New" } },
  );
  assert.strictEqual(result.attributes.href, "/new");
  assert.strictEqual(result.attributes.title, "New");
  console.log("PASS: Allowed attribute change is saved");

  // Test 6: Unlisted attribute change is omitted
  var result = utils.diffNodeOverride(
    defWithAttrs,
    { attributes: { href: "/old" } },
    { attributes: { href: "/new", onclick: "evil()" } },
  );
  assert.strictEqual(result.attributes.href, "/new");
  assert.strictEqual(result.attributes.onclick, undefined);
  console.log("PASS: Unlisted attribute change is omitted");

  // Test 7: Empty strings are retained when they intentionally differ
  var result = utils.diffNodeOverride(
    defWithAttrs,
    { attributes: { href: "/old", title: "Old" } },
    { attributes: { href: "", title: "" } },
  );
  assert.strictEqual(result.attributes.href, "");
  assert.strictEqual(result.attributes.title, "");
  console.log("PASS: Empty attribute strings are retained");

  // Test definitionCapabilities
  var caps = utils.definitionCapabilities(sampleDef);
  assert.strictEqual(caps.content, true);
  assert.deepStrictEqual(caps.attributes, ["href", "title"]);
  assert.strictEqual(caps.multiple, false);
  console.log("PASS: definitionCapabilities returns correct values");

  // Test isEmptyOverride
  assert.ok(utils.isEmptyOverride({}));
  assert.ok(utils.isEmptyOverride(null));
  assert.ok(!utils.isEmptyOverride({ content: "x" }));
  console.log("PASS: isEmptyOverride works correctly");

  console.log("\nAll base_node_utils_test.js tests passed.");
})();
