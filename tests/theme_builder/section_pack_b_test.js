// Pack B contract: account, ordering, support and developer designs.
const harness = require("./design_pack_harness.js");

const NEW_IDS = [
  "section-welcome-panel",
  "section-quick-actions",
  "section-order-timeline",
  "section-order-format",
  "section-status-legend",
  "section-payment-steps",
  "section-bonus-banner",
  "section-support-sla",
  "section-before-contact",
  "section-help-topics",
  "section-api-quickstart",
  "section-api-endpoints",
  "section-affiliate-tiers",
  "section-referral-share",
  "section-subscription-benefits",
  "section-reseller-compare",
  "section-empty-orders",
  "section-account-highlights",
];

const REDESIGNED_IDS = [
  "template-dashboard-hero",
  "full-dashboard-preset",
  "stats-row-preset",
  "section-getting-started",
  "section-order-guide",
  "section-order-status-guide",
  "section-funds-guide",
  "section-support-guide",
  "section-api-guide",
  "section-referral-guide",
  "section-subscription-guide",
  "section-coupon-guide",
  "section-how-it-works",
];

const { blocks } = harness.loadPack([
  "assets/js/builder/section-design-pack-b.js",
]);

const expected = NEW_IDS.concat(REDESIGNED_IDS);
const errors = harness.assertCatalog(blocks, expected, "pack-b");

blocks.forEach((block, id) => {
  if (expected.indexOf(id) === -1) {
    errors.push("pack-b: unexpected block id " + id);
  }
});

// The old stats-row-preset rendered invisible text on the dark palette. Its
// redesign must include a readable metric value and a label.
const statsRow = harness.blockContent(blocks, "stats-row-preset");
if (statsRow) {
  const values = [];
  harness.walkComponents(statsRow, (node) => {
    if (node.content) values.push(String(node.content));
  });
  if (values.join(" ").length < 24) {
    errors.push("pack-b: stats-row-preset must show readable metric content");
  }
}

// The dashboard hero must keep live-looking welcome copy and an action link.
const dashboardHero = harness.blockContent(blocks, "template-dashboard-hero");
if (dashboardHero && !harness.findTag(dashboardHero, "a")) {
  errors.push("pack-b: template-dashboard-hero must include an action link");
}

NEW_IDS.forEach((id) => {
  const content = harness.blockContent(blocks, id);
  if (!content) return;
  if (content.type !== "bld-section") {
    errors.push("pack-b: " + id + " must use type bld-section");
  }
  const attributes = content.attributes || {};
  if (attributes["data-bld-type"] !== "section") {
    errors.push("pack-b: " + id + " must expose data-bld-type=section");
  }
  const text = [];
  harness.walkComponents(content, (node) => {
    if (node.content) text.push(String(node.content));
  });
  if (text.join(" ").length < 120) {
    errors.push("pack-b: " + id + " needs meaningful editable copy");
  }
});

harness.assertAny(errors);
console.log(
  "section_pack_b_test: PASS (" + NEW_IDS.length + " new, " +
    REDESIGNED_IDS.length + " redesigned)",
);
