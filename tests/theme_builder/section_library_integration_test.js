// Cross-cutting integration test for the v7 section library:
// the catalog (section-library.js) and the design packs must agree.
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");
const harness = require("./design_pack_harness.js");

const root = path.join(__dirname, "..", "..");
const libraryContext = { window: {}, console };
vm.runInNewContext(
  fs.readFileSync(
    path.join(root, "assets/js/builder/section-library.js"),
    "utf8",
  ),
  libraryContext,
);
const library = libraryContext.window.ThemeBuilderSectionLibrary;
assert.ok(library, "ThemeBuilderSectionLibrary must load");

const { blocks } = harness.loadPack([
  "assets/js/builder/section-design-pack-a.js",
  "assets/js/builder/section-design-pack-b.js",
  "assets/js/builder/section-design-basics.js",
]);

const packSectionIds = [];
blocks.forEach((block, id) => {
  const content = block.values.content;
  if (content && content.type === "bld-section") {
    // Basic layout primitives (group "basics") legitimately use the
    // bld-section container type without being ready-made sections.
    const entry = library.entryById(id);
    if (entry && library.isSection(entry)) packSectionIds.push(id);
  }
});

const entryIds = new Set(library.entries.map((entry) => entry[0]));
assert.equal(
  entryIds.size,
  library.entries.length,
  "catalog entry ids must be unique",
);

const failures = [];

// Every packed section must be in the catalog, and the catalog must not claim
// ids the packs did not author for this release (existing base block ids are
// covered by the catalog too; only packed ids are checked here).
packSectionIds.forEach((id) => {
  const entry = library.entryById(id);
  if (!entry) {
    failures.push("catalog missing entry for packed section " + id);
    return;
  }
  if (!library.isSection(entry)) {
    failures.push("catalog must treat " + id + " as a section");
  }
  const details = library.detailsById(id);
  if (!details || details.purpose.length <= 15) {
    failures.push("catalog needs a friendly purpose for " + id);
  }
  const svg = library.previewSvg(entry[3]);
  if (!svg.includes("<svg")) {
    failures.push("catalog preview kind for " + id + " must render svg");
  }
});

const groups = new Set(library.groups.map((group) => group.id));
if (!groups.has("proof")) {
  failures.push("catalog needs the new proof group");
}
library.entries.forEach((entry) => {
  if (!groups.has(entry[2])) {
    failures.push("catalog entry " + entry[0] + " uses unknown group " + entry[2]);
  }
  if (entry[2] !== "basics" && entry[2] !== "developer") {
    const svg = library.previewSvg(entry[3]);
    if (!svg.includes("<svg")) {
      failures.push("preview kind " + entry[3] + " for " + entry[0] + " must render svg");
    }
    const details = library.detailsById(entry[0]);
    if (!details || !details.purpose) {
      failures.push("missing purpose for section " + entry[0]);
    }
  }
});

// Ready-made coverage for the new designs.
const NEW_SECTION_IDS = [
  "section-hero-spotlight", "section-bento-features", "section-testimonials",
  "section-pricing-plans", "section-cta-band", "section-faq-split",
  "section-article-grid", "section-article-header", "section-newsletter-cta",
  "section-legal-toc", "section-footer-mega", "section-error-hero",
  "section-contact-split", "section-media-checklist", "section-stats-ribbon",
  "section-trust-badges", "section-welcome-panel", "section-quick-actions",
  "section-order-timeline", "section-order-format", "section-status-legend",
  "section-payment-steps", "section-bonus-banner", "section-support-sla",
  "section-before-contact", "section-help-topics", "section-api-quickstart",
  "section-api-endpoints", "section-affiliate-tiers", "section-referral-share",
  "section-subscription-benefits", "section-reseller-compare",
  "section-empty-orders", "section-account-highlights",
];
NEW_SECTION_IDS.forEach((id) => {
  if (!entryIds.has(id)) failures.push("catalog missing new section " + id);
  if (!library.isReadyMade(id)) {
    failures.push("new section must be ready-made: " + id);
  }
  const details = library.detailsById(id);
  if (details && !details.readyMade) {
    failures.push("details for " + id + " must report readyMade");
  }
});

// Page recommendations must surface page-appropriate designs.
const PAGE_EXPECTATIONS = {
  dashboard: [["section-welcome-panel", "section-quick-actions"]],
  neworder: [["section-order-timeline", "section-order-guide"]],
  massorder: [["section-order-format"]],
  orders: [["section-status-legend", "section-empty-orders"]],
  addfunds: [["section-payment-steps", "section-bonus-banner"]],
  tickets: [["section-support-sla", "section-before-contact"]],
  faq: [["section-faq-split", "section-help-topics"]],
  services: [["section-pricing-plans", "section-bento-features"]],
  login: [["section-account-help", "section-trust-badges"]],
  signup: [["section-signup-intro"]],
  api: [["section-api-quickstart", "section-api-endpoints"]],
  affiliates: [["section-affiliate-tiers"]],
  "child-panels": [["section-reseller-compare"]],
  subscriptions: [["section-subscription-benefits"]],
  blog: [["section-article-grid"]],
  blogpost: [["section-article-header"]],
  terms: [["section-legal-toc"]],
  footer: [["section-footer-mega"]],
  "404": [["section-error-hero"]],
};
Object.keys(PAGE_EXPECTATIONS).forEach((page) => {
  PAGE_EXPECTATIONS[page].forEach((ids) => {
    ids.forEach((id) => {
      if (!library.isRecommended(id, page)) {
        failures.push(id + " must be recommended for page " + page);
      }
    });
  });
});

// Everyday search must find the new design families.
const SEARCH_EXPECTATIONS = [
  ["testimonial", "section-testimonials"],
  ["reviews", "section-testimonials"],
  ["pricing", "section-pricing-plans"],
  ["footer", "section-footer-mega"],
  ["code", "section-api-quickstart"],
  ["endpoint", "section-api-endpoints"],
  ["newsletter", "section-newsletter-cta"],
  ["404", "section-error-hero"],
  ["timeline", "section-order-timeline"],
  ["bonus", "section-bonus-banner"],
  ["empty", "section-empty-orders"],
];
SEARCH_EXPECTATIONS.forEach((pair) => {
  const entry = library.entryById(pair[1]);
  if (!entry) return;
  if (!library.matchesQuery(entry, pair[0])) {
    failures.push(pair[1] + " must match search for '" + pair[0] + "'");
  }
});

// Catalog size must reflect the expansion (baseline before v7 was 67 blocks).
if (library.entries.length < 90) {
  failures.push("catalog should contain at least 90 entries after v7, found " +
    library.entries.length);
}

if (failures.length) {
  console.error(
    failures.length + " catalog/pack integration failure(s):\n  " +
      failures.slice(0, 50).join("\n  "),
  );
  process.exit(1);
}

console.log(
  "section_library_integration_test: PASS (" + library.entries.length +
    " catalog entries, " + packSectionIds.length + " packed sections)",
);
