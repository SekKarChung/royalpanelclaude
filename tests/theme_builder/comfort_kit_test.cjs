const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.resolve(__dirname, "../..");
const sandbox = { window: {} };
vm.runInNewContext(
  fs.readFileSync(path.join(root, "assets/js/builder/comfort-kit.js"), "utf8"),
  sandbox,
);
const api = sandbox.window.ThemeBuilderComfortKit;
assert.ok(api && Object.isFrozen(api));

// kindFor
assert.equal(api.kindFor("H1", ""), "headline");
assert.equal(api.kindFor("h6", ""), "headline");
assert.equal(api.kindFor("a", ""), "button");
assert.equal(api.kindFor("BUTTON", ""), "button");
assert.equal(api.kindFor("span", "smm-btn smm-btn-primary"), "button");
assert.equal(api.kindFor("div", "hero-button"), "button");
assert.equal(api.kindFor("p", "subtitle"), "text");
assert.equal(api.kindFor(undefined, undefined), "text");

// textMeter
assert.deepEqual({ ...api.textMeter(0, "headline") }, {
  state: "empty", percent: 0, message: "No words yet. Type here to fill this in.",
});
assert.deepEqual({ ...api.textMeter(1, "headline") }, {
  state: "good", percent: 2, message: "1 character. Good length for a headline.",
});
assert.deepEqual({ ...api.textMeter(60, "headline") }, {
  state: "good", percent: 100, message: "60 characters. Good length for a headline.",
});
assert.deepEqual({ ...api.textMeter(61, "headline") }, {
  state: "long", percent: 100, message: "61 characters. Long for a headline: it may take 3 lines on a phone.",
});
assert.equal(api.textMeter(11, "button").message, "11 characters. Good length for a button.");
assert.equal(api.textMeter(26, "button").state, "long");
assert.equal(api.textMeter(300, "text").state, "good");
assert.equal(api.textMeter(301, "text").message, "301 characters. Long paragraph: consider splitting it in two.");
assert.equal(api.textMeter(10, "toString").message, "10 characters. Good length for a paragraph.");
assert.equal(api.textMeter(-5, "text").state, "empty");
assert.equal(api.textMeter("abc", "text").state, "empty");

// tipFor
assert.deepEqual({ ...api.tipFor("tbSave", "ignored", "ignored") }, {
  title: "Save",
  body: "Keeps your changes private. Customers do not see them until you publish.",
  keys: "Ctrl S",
});
assert.equal(api.tipFor("rail:pages", "", "").body, "Choose which page to edit.");
assert.deepEqual({ ...api.tipFor("unknown", "  Close   panel ", "Close the Edit panel") }, {
  title: "Close panel", body: "Close the Edit panel", keys: "",
});
assert.deepEqual({ ...api.tipFor("", "", "Only a title") }, { title: "Only a title", body: "", keys: "" });
assert.deepEqual({ ...api.tipFor("", "Same", "Same") }, { title: "Same", body: "", keys: "" });
assert.equal(api.tipFor("", "", ""), null);
assert.equal(api.tipFor("toString", "", ""), null);

// menuModel
function keysOf(list) {
  return Array.from(list, (item) => (item.separator ? "-" : item.key));
}
function reader(states) {
  return function (id) {
    return states[id];
  };
}
const on = { present: true, hidden: false, disabled: false };
const off = { present: true, hidden: false, disabled: true };
const gone = { present: true, hidden: true, disabled: false };
const full = api.menuModel(reader({
  ftEdit: on, ftDuplicate: on, ftSwap: on, ftMoveUp: off, ftMoveDown: on,
  ftHideDevice: on, ftDelete: on, tbUndo: on,
}));
assert.deepEqual(
  keysOf(full),
  ["edit", "copy", "swap", "up", "down", "hide", "-", "delete", "-", "undo"],
);
assert.equal(full[3].disabled, true);
assert.equal(full[7].danger, true);
assert.equal(full[1].keys, "Ctrl D");
const themePart = api.menuModel(reader({
  ftEdit: on, ftDuplicate: off, ftSwap: gone, ftMoveUp: off, ftMoveDown: off,
  ftHideDevice: off, ftDelete: off, tbUndo: off,
}));
assert.deepEqual(
  keysOf(themePart),
  ["edit", "copy", "up", "down", "hide", "-", "delete", "-", "undo"],
);
assert.deepEqual(keysOf(api.menuModel(reader({ ftEdit: on }))), ["edit"]);
assert.deepEqual(keysOf(api.menuModel(reader({ tbUndo: on }))), ["undo"]);
assert.equal(api.menuModel(reader({})).length, 0);

// placeMenu
assert.deepEqual({ ...api.placeMenu(100, 100, 272, 300, 1440, 900) }, { left: 100, top: 100 });
assert.deepEqual({ ...api.placeMenu(1400, 100, 272, 300, 1440, 900) }, { left: 1160, top: 100 });
assert.deepEqual({ ...api.placeMenu(100, 800, 272, 300, 1440, 900) }, { left: 100, top: 500 });
assert.deepEqual({ ...api.placeMenu(-50, -50, 272, 300, 1440, 900) }, { left: 8, top: 8 });
assert.deepEqual({ ...api.placeMenu(10, 200, 272, 300, 200, 250) }, { left: 8, top: 8 });

// framePoint
assert.deepEqual(
  { ...api.framePoint({ left: 400, top: 80, width: 640, height: 400 }, 1280, 800, 100, 50) },
  { x: 450, y: 105 },
);
assert.deepEqual(
  { ...api.framePoint({ left: 10, top: 20, width: 300, height: 300 }, 0, 0, 1, 1) },
  { x: 310, y: 320 },
);

// isPictureFile
assert.equal(api.isPictureFile({ type: "image/png" }), true);
assert.equal(api.isPictureFile({ type: "IMAGE/JPEG" }), true);
assert.equal(api.isPictureFile({ type: "image/svg+xml" }), false);
assert.equal(api.isPictureFile({ type: "application/pdf" }), false);
assert.equal(api.isPictureFile({}), false);
assert.equal(api.isPictureFile(null), false);

console.log("Comfort Kit: pure helper cases passed");
