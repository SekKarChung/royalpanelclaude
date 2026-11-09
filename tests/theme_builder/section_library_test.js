const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");

const context = { window: {} };

vm.runInNewContext(
  fs.readFileSync("assets/js/builder/section-library.js", "utf8"),
  context,
);

const library = context.window.ThemeBuilderSectionLibrary;
assert.ok(library);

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
    }
  };
}

const categories = new Map();
const blocks = new Map();

library.entries.forEach((entry) => {
  blocks.set(entry[0], model({
    id: entry[0],
    label: "Original label",
    media: "original-icon",
    attributes: { "data-original": "keep" },
    content: {
      type: entry[0],
      components: [{ tagName: "p", content: "Keep this content" }]
    }
  }));
});

const editor = {
  BlockManager: {
    get(id) {
      return blocks.get(id);
    },
    getCategories() {
      return {
        get(id) {
          return categories.get(id);
        },
        add(values) {
          const category = model(values);
          categories.set(values.id, category);
          return category;
        }
      };
    },
    getAll() {
      return {
        each(callback) {
          Array.from(blocks.values()).forEach(callback);
        }
      };
    }
  }
};

const originalContents = new Map();
blocks.forEach((block, id) => {
  originalContents.set(id, block.get("content"));
});

library.decorate(editor);

assert.equal(
  new Set(library.entries.map((entry) => entry[0])).size,
  library.entries.length,
  "Catalog IDs must be unique",
);

blocks.forEach((block, id) => {
  assert.equal(block.get("content"), originalContents.get(id));
  assert.equal(block.get("attributes")["data-original"], "keep");
  assert.equal(block.get("attributes")["data-id"], id);
});

library.entries.filter(library.isSection).forEach((entry) => {
  const svg = library.previewSvg(entry[3]);
  assert.ok(svg.includes('viewBox="0 0 320 180"'));
  assert.ok(svg.includes('aria-hidden="true"'));
  assert.ok(svg.includes("<rect"));
  assert.ok(!/<script|<foreignObject|<image|\son[a-z]+\s*=/i.test(svg));
});

assert.equal(
  categories.get("library-basics").get("open"),
  false,
);
assert.equal(
  categories.get("library-developer").get("open"),
  false,
);
assert.equal(
  categories.get("library-hero").get("open"),
  true,
);

categories.get("library-basics").set("open", true);
library.decorate(editor);
assert.equal(
  categories.get("library-basics").get("open"),
  true,
  "Repeated decoration preserves category expansion",
);

assert.equal(blocks.get("smm-text").get("media"), "original-icon");
assert.ok(
  blocks.get("hero-section").get("media").includes("<svg"),
);

assert.ok(library.matchesQuery(
  library.entryById("template-pricing-table"), "price",
));
assert.ok(library.matchesQuery(
  library.entryById("template-pricing-table"), "pricing plans",
));
assert.ok(library.matchesQuery(
  library.entryById("faq-accordion"), "questions",
));
assert.ok(library.matchesQuery(
  library.entryById("smm-image"), "picture",
));
assert.equal(library.matchesQuery(
  library.entryById("hero-section"), "pricing",
), false);
assert.equal(library.matchesQuery(
  library.entryById("hero-section"), "welcome pricing",
), false);

assert.ok(library.matchesGoal(
  library.entryById("faq-accordion"), "help",
));
assert.ok(library.matchesGoal(
  library.entryById("faq-accordion"), "trust",
));
assert.equal(library.matchesGoal(
  library.entryById("hero-section"), "basics",
), false);

const ordered = library.orderedBlocks(editor);
assert.equal(ordered[0].get("id"), "hero-section");
assert.equal(
  ordered[ordered.length - 1].get("id"),
  "smm-custom-html",
);

blocks.delete("news-slider");
assert.doesNotThrow(() => library.decorate(editor));

const disabledIds = [
  "quick-order-form",
  "mass-order-textarea",
  "template-neworder-form",
  "template-login-page",
  "template-signup-page",
  "template-orders-page",
  "template-api-page",
  "template-addfunds-page",
  "template-tickets-page",
  "template-affiliates-page",
  "template-child-panels-page"
];

disabledIds.forEach((id) => {
  assert.equal(library.entryById(id), undefined);
});

library.entries.filter(library.isSection).forEach((entry) => {
  const details = library.detailsById(entry[0]);
  assert.ok(details);
  assert.equal(details.id, entry[0]);
  assert.ok(details.purpose.length > 15);
  assert.equal(details.previewKind, entry[3]);
});

assert.match(
  library.detailsById("template-contact-section").note,
  /does not connect/,
);

assert.equal(library.detailsById("unknown-section"), null);

console.log("section_library_test: PASS");
