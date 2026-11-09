// Basics contract: every basic element ships with a polished default design.
const harness = require("./design_pack_harness.js");

const BASIC_IDS = [
  "bld-section",
  "row-container",
  "column-block",
  "smm-card",
  "smm-badge",
  "smm-list",
  "smm-quote",
  "smm-text",
  "smm-heading",
  "smm-image",
  "smm-button",
  "smm-link",
  "divider",
  "spacer",
];

const { blocks } = harness.loadPack([
  "assets/js/builder/section-design-basics.js",
]);

const errors = harness.assertCatalog(blocks, BASIC_IDS, "basics");

blocks.forEach((block, id) => {
  if (BASIC_IDS.indexOf(id) === -1) {
    errors.push("basics: unexpected block id " + id);
  }
});

function content(id) {
  return harness.blockContent(blocks, id);
}

// Each basic must keep its historical tag so existing saved drafts and the
// inspector behaviours keep working.
const TAG_EXPECTATIONS = {
  "smm-heading": ["h1", "h2", "h3"],
  "smm-text": ["p"],
  "smm-button": ["a"],
  "smm-link": ["a"],
  "smm-image": ["img"],
  "smm-list": ["ul"],
  "smm-quote": ["blockquote"],
  "smm-card": ["div"],
};

Object.keys(TAG_EXPECTATIONS).forEach((id) => {
  const design = content(id);
  if (!design) return;
  const tags = new Set();
  harness.walkComponents(design, (node) => {
    tags.add(String(node.tagName || "").toLowerCase());
  });
  const hasExpected = TAG_EXPECTATIONS[id].some((tag) => tags.has(tag));
  if (!hasExpected) {
    errors.push(
      "basics: " + id + " must keep a " +
        TAG_EXPECTATIONS[id].join("/") + " root element",
    );
  }
});

// Button defaults must remain tappable (44px minimum touch target).
const button = content("smm-button");
if (button) {
  const link = harness.findTag(button, "a");
  const minHeight = link ? parseFloat(link.style["min-height"] || "0") : 0;
  if (!link || minHeight < 44) {
    errors.push("basics: smm-button must keep a 44px or taller link");
  }
  if (!link || parseFloat(link.style["border-radius"] || "0") <= 0) {
    errors.push("basics: smm-button must keep rounded corners");
  }
}

// Cards, badges, lists and quotes must carry real default copy.
["smm-card", "smm-badge", "smm-list", "smm-quote"].forEach((id) => {
  const design = content(id);
  if (!design) return;
  const text = [];
  harness.walkComponents(design, (node) => {
    if (node.content) text.push(String(node.content));
  });
  if (text.join(" ").length < 30) {
    errors.push("basics: " + id + " needs useful default copy");
  }
});

// The section and row containers must stay usable layout primitives: padding
// and a visible surface so new owners can see where content goes.
["bld-section", "row-container", "column-block"].forEach((id) => {
  const design = content(id);
  if (!design) return;
  const style = design.style || {};
  if (!style.background && !style["background-color"] && !style["background-image"]) {
    errors.push("basics: " + id + " needs a visible default surface");
  }
  if (!style.padding) {
    errors.push("basics: " + id + " needs default padding");
  }
});

harness.assertAny(errors);
console.log("section_basics_test: PASS (" + BASIC_IDS.length + " elements)");
