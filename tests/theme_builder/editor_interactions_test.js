import { readFileSync } from "node:fs";
import { runInNewContext } from "node:vm";
import { strict as assert } from "node:assert";

const source = readFileSync(
  "assets/js/builder/editor-interactions.js",
  "utf8",
);
const context = { window: {} };
runInNewContext(source, context);

const interactions = context.window.ThemeBuilderEditorInteractions;
assert.ok(interactions, "interaction helper must be exported");

function target(matchesEditable) {
  return {
    nodeType: 1,
    closest() {
      return matchesEditable ? this : null;
    },
  };
}

function event(key, matchesEditable, extra = {}) {
  return {
    key,
    target: target(matchesEditable),
    defaultPrevented: false,
    isComposing: false,
    ctrlKey: false,
    metaKey: false,
    altKey: false,
    ...extra,
  };
}

assert.equal(
  interactions.shouldDeleteSelectedComponent(event("Backspace", false)),
  false,
  "Backspace must never delete a builder component",
);
assert.equal(
  interactions.shouldDeleteSelectedComponent(event("Delete", true)),
  false,
  "Delete must not delete while an editable control is active",
);
assert.equal(
  interactions.shouldDeleteSelectedComponent(event("Delete", false)),
  true,
  "Delete must delete a selected custom component outside text editing",
);
assert.equal(
  interactions.shouldDeleteSelectedComponent(
    event("Delete", false, { isComposing: true }),
  ),
  false,
  "Delete must not run during IME composition",
);
assert.equal(
  interactions.shouldDeleteSelectedComponent(
    event("Delete", false, { ctrlKey: true }),
  ),
  false,
  "modified Delete shortcuts must not delete components",
);


function component(attrs, children = []) {
  const node = {
    attrs,
    children,
    owner: null,
    getAttributes() { return this.attrs; },
    parent() { return this.owner; },
    components() {
      return {
        length: thisNode.children.length,
        each(callback) { thisNode.children.forEach(callback); },
        indexOf(child) { return thisNode.children.indexOf(child); }
      };
    }
  };
  const thisNode = node;
  children.forEach((child) => { child.owner = node; });
  return node;
}

const base = component({ "data-bld-origin": "base" });
const heading = component({ "data-bld-origin": "custom" });
const custom = component({
  "data-bld-origin": "custom",
  "data-bld-type": "section"
}, [heading]);

const first = component({
  "data-bld-type": "section",
  "data-bld-key": "first"
}, [base, custom]);

const second = component({
  "data-bld-type": "section",
  "data-bld-key": "second"
}, []);

const wrapper = component({}, [first, second]);

assert.equal(interactions.isRegisteredSection(first), true);
assert.equal(interactions.isRegisteredSection(custom), false);

let placement = interactions.resolveInsertionPlacement(
  wrapper, heading, null,
);
assert.equal(placement.section, first);
assert.equal(placement.at, 2);
assert.equal(placement.source, "selection");

placement = interactions.resolveInsertionPlacement(
  wrapper, null, { section: first, side: "before" },
);
assert.equal(placement.at, 0);

placement = interactions.resolveInsertionPlacement(
  wrapper, null, { section: first, side: "after" },
);
assert.equal(placement.at, 2);

placement = interactions.resolveInsertionPlacement(
  wrapper, null, null,
);
assert.equal(placement.section, second);
assert.equal(placement.at, 0);

const detached = component({
  "data-bld-type": "section",
  "data-bld-key": "detached"
});

placement = interactions.resolveInsertionPlacement(
  wrapper, null, { section: detached, side: "before" },
);
assert.equal(placement.section, second);

assert.equal(
  interactions.resolveInsertionPlacement(component({}), null, null),
  null,
);

const bounds = { left: 100, right: 900, top: 100, bottom: 700 };
const size = { width: 240, height: 40 };

let position = interactions.placeToolbar(
  { left: 110, right: 160, top: 180, bottom: 230 },
  bounds,
  size,
);
assert.equal(position.left, 108);
assert.equal(position.top, 132);

position = interactions.placeToolbar(
  { left: 820, right: 895, top: 105, bottom: 145 },
  bounds,
  size,
);
assert.equal(position.left, 652);
assert.equal(position.top, 153);

assert.equal(interactions.placeToolbar(
  { left: 120, right: 200, top: 720, bottom: 780 },
  bounds,
  size,
), null);

// ── Comprehensive audit Step 37.2: viewport geometry + block collector ──
function near(actual, expected, label) {
  assert.ok(
    Math.abs(actual - expected) <= 1e-9,
    label + " expected " + expected + " got " + actual,
  );
}

const phonePortrait = interactions.builderViewportGeometry({
  device: "Mobile",
  landscape: false,
  availableWidth: 1000,
  availableHeight: 1000,
  zoom: 100,
});
assert.equal(phonePortrait.width, 375);
assert.equal(phonePortrait.height, 667);

const phoneLandscape = interactions.builderViewportGeometry({
  device: "Mobile",
  landscape: true,
  availableWidth: 1000,
  availableHeight: 1000,
  zoom: 100,
});
assert.equal(phoneLandscape.width, 667);
assert.equal(phoneLandscape.height, 375);

const tabletPortrait = interactions.builderViewportGeometry({
  device: "Tablet",
  landscape: false,
  availableWidth: 2000,
  availableHeight: 2000,
  zoom: 100,
});
assert.equal(tabletPortrait.width, 768);
assert.equal(tabletPortrait.height, 1024);

const tabletLandscape = interactions.builderViewportGeometry({
  device: "Tablet",
  landscape: true,
  availableWidth: 2000,
  availableHeight: 2000,
  zoom: 100,
});
assert.equal(tabletLandscape.width, 1024);
assert.equal(tabletLandscape.height, 768);

// Narrow host + requested 100%: scale must equal min(1, 250/375, 400/667).
const narrowHost = interactions.builderViewportGeometry({
  device: "Mobile",
  landscape: false,
  availableWidth: 250,
  availableHeight: 400,
  zoom: 100,
});
near(narrowHost.scale, Math.min(1, 250 / 375, 400 / 667), "narrow fit scale");
near(narrowHost.displayWidth, 375 * narrowHost.scale, "display width");
near(narrowHost.displayHeight, 667 * narrowHost.scale, "display height");

const shortPhone = interactions.builderViewportGeometry({
  device: "Mobile", availableWidth: 700, availableHeight: 180, zoom: 100, fitWidth: true,
});
assert.equal(shortPhone.width, 375);
assert.equal(shortPhone.scale, 1);
assert.equal(shortPhone.displayHeight, 180);
const narrowPhone = interactions.builderViewportGeometry({
  device: "Mobile", availableWidth: 288, availableHeight: 260, zoom: 100, fitWidth: true,
});
near(narrowPhone.displayWidth, 288, "phone preview fills narrow width");
assert.ok(narrowPhone.displayHeight <= 260 && narrowPhone.displayHeight > 259);

// Requested 50% fits unchanged when the host permits it.
const halfZoom = interactions.builderViewportGeometry({
  device: "Tablet",
  landscape: false,
  availableWidth: 1600,
  availableHeight: 1600,
  zoom: 50,
});
near(halfZoom.scale, 0.5, "requested 50% kept when it fits");

// Desktop retains a desktop viewport even when the editor canvas is narrower.
const desktopHost = interactions.builderViewportGeometry({
  device: "Desktop",
  landscape: false,
  availableWidth: 900,
  availableHeight: 600,
  zoom: 80,
});
assert.equal(desktopHost.width, 1280);
assert.equal(desktopHost.height, 900);
near(desktopHost.scale, 600 / 900, "desktop fits inside both host dimensions");

// Recursive block-ID collection: arrays, known nested ids and unknown
// generic children - only known catalog IDs enter the set.
const catalog = new Set([
  "template-dashboard-hero",
  "recent-orders-table",
  "balance-widget",
]);
const isKnown = (id) => catalog.has(id) || id === "bld-section";
const tree = [
  {
    type: "bld-section",
    components: [
      { type: "recent-orders-table", attributes: { "data-bld-instance": "bld-x" } },
      { type: "div", components: [{ type: "balance-widget" }] },
      { type: "unknown-generic-tag", components: [{ type: "another-unknown" }] },
    ],
  },
];
const collected = interactions.collectBlockIds(tree, new Set(), isKnown);
assert.ok(collected.has("recent-orders-table"), "nested known id collected");
assert.ok(collected.has("balance-widget"), "deep known id collected");
assert.ok(collected.has("bld-section"), "section id collected when known");
assert.ok(!collected.has("unknown-generic-tag"), "unknown ids never enter");
assert.ok(!collected.has("another-unknown"), "nested unknown ids never enter");

// A missing callback must throw rather than grant permission. The error is
// created inside the VM realm, so match by name instead of constructor.
assert.throws(
  () => interactions.collectBlockIds(tree, new Set()),
  (err) => err && err.name === "TypeError",
  "collectBlockIds requires isKnown",
);

console.log("editor_interactions_test: PASS");

const editableOwner = { getAttributes: () => ({ "data-bld-node": "header.login-button", "data-bld-can-content": "1" }), parent: () => null };
const icon = { getAttributes: () => ({}), parent: () => editableOwner };
assert.equal(interactions.editableBaseOwner(icon), editableOwner, "nested icon selects its editable button owner");
assert.equal(interactions.editableBaseOwner(editableOwner), editableOwner, "registered nodes keep their selection");
const customIcon = { getAttributes: () => ({ "data-bld-origin": "custom" }), parent: () => editableOwner };
assert.equal(interactions.editableBaseOwner(customIcon), customIcon, "custom children retain independent selection");
