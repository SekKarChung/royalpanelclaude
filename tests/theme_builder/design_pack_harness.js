// Shared harness for the v7 design-pack contract tests.
//
// Loads section-design-core.js plus one or more pack files inside a vm context,
// runs the same install path smm-blocks uses, and exposes the resulting block
// content so each pack test can assert its catalog, node budget and design
// contracts without a browser.
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.join(__dirname, "..", "..");

function model(values) {
  return {
    values: Object.assign({}, values),
    get(key) {
      return this.values[key];
    },
    set(key, value) {
      if (typeof key === "object") {
        Object.assign(this.values, key);
      } else {
        this.values[key] = value;
      }
    },
  };
}

function loadPack(packFiles) {
  const context = { window: {}, console };
  vm.createContext(context);
  const files = ["assets/js/builder/section-design-core.js"].concat(packFiles);
  files.forEach((file) => {
    vm.runInContext(
      fs.readFileSync(path.join(root, file), "utf8"),
      context,
      { filename: file },
    );
  });
  const core = context.window.ThemeBuilderDesignCore;
  if (!core) throw new Error("ThemeBuilderDesignCore missing after load");

  const blocks = new Map();
  const editor = {
    BlockManager: {
      get(id) {
        return blocks.get(id) || null;
      },
      add(id, definition) {
        const created = model(Object.assign({ id: id }, definition));
        blocks.set(id, created);
        return created;
      },
    },
  };
  core.install(editor);
  return { core, blocks, context };
}

const FORBIDDEN_TAGS = ["script", "style", "iframe", "object", "embed"];

function validateDesign(name, component) {
  const errors = [];
  const state = { count: 0 };
  (function walk(node, depth) {
    if (!node || typeof node !== "object") {
      errors.push(name + ": component is not an object");
      return;
    }
    state.count += 1;
    if (depth > 20) errors.push(name + ": depth exceeds 20");
    if (state.count > 250) return;
    const tag = String(node.tagName || "").toLowerCase();
    if (!/^[a-z][a-z0-9-]*$/.test(tag)) {
      errors.push(name + ": invalid tag " + tag);
    }
    if (FORBIDDEN_TAGS.indexOf(tag) !== -1) {
      errors.push(name + ": forbidden tag " + tag);
    }
    const style = node.style || {};
    Object.keys(style).forEach((property) => {
      if (!/^[a-z-]+$/.test(property)) {
        errors.push(name + ": invalid style property " + property);
      }
      const value = String(style[property]);
      if (/[<>{}]|url\s*\(|expression\s*\(|@import|javascript:/i.test(value)) {
        errors.push(name + ": unsafe style value in " + property);
      }
      if (property === "position" && /^(fixed|sticky)$/i.test(value.trim())) {
        errors.push(name + ": position " + value + " is forbidden by the validator");
      }
      if (property === "z-index" && parseInt(value, 10) > 100) {
        errors.push(name + ": z-index above 100 is forbidden");
      }
    });
    if (node.content !== undefined) {
      if (typeof node.content !== "string") {
        errors.push(name + ": content must be a string");
      } else {
        if (/<[a-z!/]/i.test(node.content)) {
          errors.push(name + ": content contains raw HTML");
        }
        if (node.content.length > 20000) {
          errors.push(name + ": content is too long");
        }
      }
    }
    const attributes = node.attributes || {};
    Object.keys(attributes).forEach((attribute) => {
      if (/^on/i.test(attribute)) {
        errors.push(name + ": event handler attribute " + attribute);
      }
      if (attribute === "srcdoc" || attribute === "formaction") {
        errors.push(name + ": forbidden attribute " + attribute);
      }
      if (String(attribute).indexOf("data-bld-instance") === 0) {
        errors.push(name + ": designs must not pre-assign instance IDs");
      }
    });
    (node.components || []).forEach((child) => walk(child, depth + 1));
  })(component, 0);
  return errors;
}

function walkComponents(component, visitor) {
  if (!component || typeof component !== "object") return;
  visitor(component);
  (component.components || []).forEach((child) => walkComponents(child, visitor));
}

function findTag(component, tagName) {
  let found = null;
  walkComponents(component, (node) => {
    if (!found && String(node.tagName || "").toLowerCase() === tagName) {
      found = node;
    }
  });
  return found;
}

function blockContent(blocks, id) {
  const block = blocks.get(id);
  if (!block) return null;
  const values = block.values || {};
  if (values.content === undefined) return null;
  // The editor normalizes style strings into maps before using content; the
  // packs always author maps, so plain JSON is enough here.
  return values.content;
}

function assertCatalog(blocks, expectedIds, label) {
  const errors = [];
  expectedIds.forEach((id) => {
    const content = blockContent(blocks, id);
    if (!content) {
      errors.push(label + ": missing block design " + id);
      return;
    }
    validateDesign(label + ":" + id, content).forEach((message) => errors.push(message));
  });
  return errors;
}

function assertAny(errors, minCount) {
  if (errors.length) {
    const shown = errors.slice(0, 40).join("\n  ");
    throw new Error(
      (minCount ? "" : "") + errors.length + " design contract failure(s):\n  " + shown,
    );
  }
}

module.exports = {
  loadPack,
  validateDesign,
  walkComponents,
  findTag,
  blockContent,
  assertCatalog,
  assertAny,
};
