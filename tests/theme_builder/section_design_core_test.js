const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const root = path.join(__dirname, "..", "..");
const context = { window: {}, console };
vm.runInNewContext(
  fs.readFileSync(path.join(root, "assets/js/builder/section-design-core.js"), "utf8"),
  context,
);

const core = context.window.ThemeBuilderDesignCore;
assert.ok(core, "design core must expose window.ThemeBuilderDesignCore");
assert.equal(typeof core.install, "function");
assert.equal(typeof core.register, "function");
assert.equal(typeof core.applyBlock, "function");
assert.ok(core.T && core.T.accent.includes("--smm-primary"));

const COMPOSERS = [
  "hero", "featureGrid", "bento", "guide", "pricing", "testimonials",
  "ctaBand", "metrics", "faqSplit", "logoStrip", "mediaChecklist",
  "articleGrid", "articleHeader", "newsletter", "toc", "megaFooter",
  "footerBar", "errorHero", "trustStrip", "welcomePanel", "actionGrid",
  "statusLegend", "formatCard", "paymentSteps", "promoBanner", "slaCards",
  "checklist", "topicCards", "endpointRows", "tierCards", "benefitsList",
  "compareRows", "authPanel", "emptyState", "highlights",
];

const SAMPLE = {
  label: "Test section",
  eyebrow: "Eyebrow",
  title: "A useful section title",
  description: "A helpful description of what this section does.",
  items: [
    { icon: "A", title: "First item", text: "First explanation." },
    { icon: "B", title: "Second item", text: "Second explanation." },
  ],
  plans: [
    { name: "Starter", price: "$10", features: ["One thing", "Two things"], ctaHref: "/x" },
    { name: "Growth", price: "$30", features: ["More"], featured: true, ctaHref: "/y" },
  ],
  chips: [{ label: "Fast start" }],
  columns: [{ title: "Company", links: [{ label: "About" }] }],
  rows: [{ method: "POST", path: "/api/v2", text: "Does a thing." }],
  tiers: [{ value: "10%", label: "Level one", keep: "90%" }],
  lines: ["Line one", "Line two"],
  links: ["Dashboard", "FAQ"],
  methods: [{ glyph: "$", label: "Cards" }],
};

function walk(component, depth, state) {
  state.count += 1;
  assert.ok(state.count <= 250, "design exceeds the 250 component budget");
  assert.ok(depth <= 20, "design exceeds the 20 level depth budget");
  assert.equal(typeof component, "object");
  const tag = String(component.tagName || "").toLowerCase();
  assert.match(tag, /^[a-z][a-z0-9-]*$/, "invalid tag: " + tag);
  assert.ok(!["script", "style", "iframe", "object", "embed"].includes(tag));
  const style = component.style || {};
  Object.keys(style).forEach((property) => {
    assert.match(property, /^[a-z-]+$/, "invalid style property: " + property);
    const value = String(style[property]);
    assert.ok(!/[<>{}]/.test(value), "unsafe style value in " + property);
    assert.ok(!/url\(/i.test(value), "image urls are not allowed: " + property);
    assert.ok(!/expression\(|@import|javascript:/i.test(value));
  });
  if (component.content !== undefined) {
    assert.equal(typeof component.content, "string");
    assert.ok(component.content.length < 20000);
    // Section copy must stay plain text so the server never parses it as HTML.
    assert.ok(!/<[a-z!/]/i.test(component.content), "content must not contain raw HTML");
    // Catch argument-order mistakes (an attributes object leaking into content).
    assert.ok(
      !/\[object Object\]/.test(component.content),
      "content must not stringify an options object",
    );
  }
  if (tag === "a" && state.requireLinks !== false) {
    assert.ok(
      component.attributes && typeof component.attributes.href === "string",
      "anchor nodes must carry an href attribute",
    );
  }
  const attributes = component.attributes || {};
  Object.keys(attributes).forEach((name) => {
    assert.ok(!/^on/i.test(name), "event handlers are forbidden");
    assert.ok(name !== "srcdoc" && name !== "formaction");
  });
  (component.components || []).forEach((child) => walk(child, depth + 1, state));
}

const SPECIAL = {
  toc: { items: ["Getting started", "Ordering", "Payments", "Support"] },
  compareRows: {
    title: "Compare",
    columns: ["Standard", "Child panel"],
    rows: [
      { label: "Own domain", values: ["\u2014", "\u2713"] },
      { label: "API access", values: ["\u2713", "\u2713"] },
    ],
  },
};

COMPOSERS.forEach((name) => {
  assert.equal(typeof core[name], "function", name + " must be exported");
  const result = core[name](Object.assign({}, SAMPLE, SPECIAL[name] || {}));
  assert.ok(result, name + " must return a component");
  const state = { count: 0 };
  walk(result, 0, state);
  assert.ok(state.count > 1, name + " must produce a real composition");
  // The serialized block content must round-trip as plain JSON.
  assert.doesNotThrow(() => JSON.stringify(result));
});

// The welcome hero must keep the historical e2e contract: h1, gradient
// background, large padding and a real anchor button.
const hero = core.hero({ title: "Welcome", description: "Hello" });
assert.equal(hero.type, "bld-section");
assert.match(hero.style["background-image"], /linear-gradient|radial-gradient/);
assert.ok(parseFloat(String(hero.style.padding).replace(/[^0-9.]/g, "")) >= 20);
let heroTitle = null;
let heroButton = null;
(function find(node) {
  if (!node || typeof node !== "object") return;
  if (node.tagName === "h1") heroTitle = node;
  if (node.tagName === "a" && /Explore services|Get started/.test(node.content || "")) heroButton = node;
  (node.components || []).forEach(find);
})(hero);
assert.ok(heroTitle, "hero must include an h1");
assert.ok(heroButton, "hero must include an action anchor");
assert.ok(parseFloat(heroButton.style["min-height"]) >= 44);

const welcome = core.welcomePanel({});
assert.ok(JSON.stringify(welcome).includes("bld-section"));

// Instance IDs are added by the editor, so designs must not ship them.
assert.ok(!JSON.stringify(hero).includes("data-bld-instance"));

console.log("section_design_core_test: PASS (" + COMPOSERS.length + " composers)");
