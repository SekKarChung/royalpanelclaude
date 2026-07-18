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

console.log("editor_interactions_test: PASS");
