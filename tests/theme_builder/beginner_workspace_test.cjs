const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const root = path.resolve(__dirname, "../..");
const sandbox = { window: {} };
vm.runInNewContext(fs.readFileSync(path.join(root,
  "assets/js/builder/beginner-workspace.js"), "utf8"), sandbox);
const api = sandbox.window.ThemeBuilderBeginnerWorkspace;
assert.ok(api && Object.isFrozen(api));

const base = { ready: true, bootFailed: false, dirty: false, brandDirty: false,
  pendingCount: 0, saveState: "idle" };
function status(changes) { return Array.from(api.saveCopy({ ...base, ...changes })); }

assert.equal(status({ ready: false })[0], "Opening your page…");
assert.equal(status({ ready: false, bootFailed: true })[0], "Could not open this page");
assert.equal(status({ saveState: "error", dirty: true })[0], "Could not save");
assert.equal(status({ saveState: "saving", dirty: true })[0], "Saving…");
assert.equal(status({ saveState: "publishing" })[0], "Publishing…");
assert.equal(status({ dirty: true, pendingCount: 2 })[0], "Changes not saved yet");
assert.equal(status({ brandDirty: true, dirty: true })[0], "Site style not saved yet");
assert.equal(status({ pendingCount: 1 })[0], "Saved privately");
assert.match(status({ pendingCount: 1 })[1], /^1 item not live/);
assert.match(status({ pendingCount: 3 })[1], /^3 items not live/);
assert.equal(status({})[0], "No unpublished changes");
assert.equal(status({ pendingCount: -5 })[0], "No unpublished changes");
assert.ok(!status({}).join(" ").includes("already live"));

for (const [query, goal] of [
  ["add button", "add"], ["add a logo", "look"], ["change my logo", "look"],
  ["Undo", "undo"], ["redo", "redo"], ["restore saved version", "history"],
  ["preview on phone", "phone"], ["go live", "publish"],
  ["change a picture", "pages"], ["my footer", "pages"], ["pricing", "add"],
  ["save my draft", "save"], ["view my live site", "view"],
  ["edit page text", "pages"], ["template", "makeover"],
  ["html", "pro"], ["help", "help"], ["", null],
  ["rediscover", null], ["undone", null], ["promotion", null]
]) assert.equal(api.matchGoal(query), goal, query);

assert.equal(api.scopeCopy("dashboard", { mode: "none" })[0], "Choose an item");
assert.equal(api.scopeCopy("dashboard", { mode: "custom" })[0], "This item only");
assert.equal(api.scopeCopy("dashboard", { mode: "section" })[0], "This section");
assert.equal(api.scopeCopy("dashboard", { mode: "base-unregistered" })[0], "Managed by your panel");
assert.equal(api.scopeCopy("dashboard", { mode: "base-node", multiple: true })[0], "Matching items on this page");
assert.equal(api.scopeCopy("header", { mode: "custom" })[0], "Shared site part");
assert.match(api.scopeCopy("footer", { mode: "section" })[1], /shared footer/);
assert.match(api.publishScope({ kind: "brand" }), /Across your website/);
assert.match(api.publishScope({ kind: "page", slug: "header", label: "Header" }), /Shared header/);
assert.equal(api.publishScope({ kind: "page", slug: "orders", label: "Orders" }), "Page layout: Orders.");
console.log("Guided workspace: status, task routing and scope cases passed");
