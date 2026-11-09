// Pack A contract: marketing, content, legal, footer and 404 designs.
const harness = require("./design_pack_harness.js");

const NEW_IDS = [
  "section-hero-spotlight",
  "section-bento-features",
  "section-testimonials",
  "section-pricing-plans",
  "section-cta-band",
  "section-faq-split",
  "section-article-grid",
  "section-article-header",
  "section-newsletter-cta",
  "section-legal-toc",
  "section-footer-mega",
  "section-error-hero",
  "section-contact-split",
  "section-media-checklist",
  "section-stats-ribbon",
  "section-trust-badges",
];

const REDESIGNED_IDS = [
  "hero-section",
  "feature-cards-row",
  "template-services-grid",
  "template-faq-section",
  "template-pricing-table",
  "template-contact-section",
  "template-stats-banner",
  "template-blog-page",
  "announcement-banner",
  "section-account-help",
  "section-signup-intro",
  "section-account-security",
  "section-service-benefits",
  "section-help-intro",
  "section-terms-intro",
  "section-news-intro",
  "section-article-callout",
  "section-footer-help",
  "section-platform-showcase",
  "section-trust-guarantees",
  "section-support-channels",
  "section-header-promo",
  "section-footer-links",
  "section-reseller-benefits",
  "section-payment-methods",
  "section-reseller-guide",
];

const { blocks, core } = harness.loadPack([
  "assets/js/builder/section-design-pack-a.js",
]);

const expected = NEW_IDS.concat(REDESIGNED_IDS);
const errors = harness.assertCatalog(blocks, expected, "pack-a");

// The pack must not invent extra blocks.
blocks.forEach((block, id) => {
  if (expected.indexOf(id) === -1) {
    errors.push("pack-a: unexpected block id " + id);
  }
});

// Historical e2e contract for the welcome banner.
const hero = harness.blockContent(blocks, "hero-section");
if (hero) {
  const title = harness.findTag(hero, "h1");
  if (!title) {
    errors.push("pack-a: hero-section must keep an h1 headline");
  }
  const background = String((hero.style || {})["background-image"] || "");
  if (!/linear-gradient/.test(background)) {
    errors.push("pack-a: hero-section must keep a linear-gradient background");
  }
  if (!harness.findTag(hero, "a")) {
    errors.push("pack-a: hero-section must include an action link");
  }
}

// The pricing template is clicked through its h2 in the browser suite.
const pricing = harness.blockContent(blocks, "template-pricing-table");
if (pricing && !harness.findTag(pricing, "h2")) {
  errors.push("pack-a: template-pricing-table must contain an h2");
}

// feature-cards-row is an element row with three feature cards.
const features = harness.blockContent(blocks, "feature-cards-row");
if (features) {
  const headings = [];
  harness.walkComponents(features, (node) => {
    if (node.tagName === "h3") headings.push(node);
  });
  if (headings.length < 3) {
    errors.push("pack-a: feature-cards-row must keep three feature headings");
  }
}

// New sections must not be plain wrappers: every new design needs real copy.
NEW_IDS.forEach((id) => {
  const content = harness.blockContent(blocks, id);
  if (!content) return;
  const text = [];
  harness.walkComponents(content, (node) => {
    if (node.content) text.push(String(node.content));
  });
  if (text.join(" ").length < 120) {
    errors.push("pack-a: " + id + " needs meaningful editable copy");
  }
});

// Every new ready-made section must be a registered section envelope.
NEW_IDS.forEach((id) => {
  const content = harness.blockContent(blocks, id);
  if (!content) return;
  if (content.type !== "bld-section") {
    errors.push("pack-a: " + id + " must use type bld-section");
  }
  const attributes = content.attributes || {};
  if (attributes["data-bld-type"] !== "section") {
    errors.push("pack-a: " + id + " must expose data-bld-type=section");
  }
});

if (harness.findTag(core.hero({ title: "x" }), "h1") === null) {
  errors.push("pack-a: core hero no longer provides h1");
}

harness.assertAny(errors);
console.log(
  "section_pack_a_test: PASS (" + NEW_IDS.length + " new, " +
    REDESIGNED_IDS.length + " redesigned)",
);
