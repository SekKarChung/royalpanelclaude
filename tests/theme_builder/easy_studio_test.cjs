const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.resolve(__dirname, "../..");
const sandbox = { window: {} };
vm.runInNewContext(
  fs.readFileSync(path.join(root, "assets/js/builder/easy-studio.js"), "utf8"),
  sandbox,
);
const api = sandbox.window.ThemeBuilderEasyStudio;
assert.ok(api && Object.isFrozen(api));

assert.equal(api.clampStep(-1, 4), 0);
assert.equal(api.clampStep(0, 4), 0);
assert.equal(api.clampStep(3, 4), 3);
assert.equal(api.clampStep(9, 4), 3);
assert.equal(api.clampStep("2", 4), 2);
assert.equal(api.clampStep(Number.NaN, 4), 0);
assert.equal(api.clampStep(1, 0), 0);

assert.deepEqual({ ...api.stepState(0, 4) }, { current: 0, isFirst: true, isLast: false });
assert.deepEqual({ ...api.stepState(2, 4) }, { current: 2, isFirst: false, isLast: false });
assert.deepEqual({ ...api.stepState(3, 4) }, { current: 3, isFirst: false, isLast: true });
assert.deepEqual({ ...api.stepState(0, 1) }, { current: 0, isFirst: true, isLast: true });

assert.equal(api.pageStateCopy("unsaved"), "Not saved yet");
assert.equal(api.pageStateCopy("draft"), "Saved privately");
assert.equal(api.pageStateCopy("live"), "No private edits");
assert.equal(api.pageStateCopy("toString"), "No private edits");
assert.equal(api.pageStateCopy(undefined), "No private edits");

assert.equal(
  api.pageButtonLabel("New order", "draft"),
  "Change page. Now editing New order. Saved privately.",
);

console.log("Easy Studio: step and page status cases passed");
