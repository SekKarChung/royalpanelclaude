// Reconstruct the pre-v7 baseline section counts for BUILDER_V7_VERIFICATION.md.
//
// The design packs were written in place (16:15-16:19) after QA captured the
// dashboard-only live baseline (16:11: 67 blocks, 29 visible sections, 4
// recommended). This script rebuilds the per-page baseline from the preserved
// pre-v7 catalog artifact (artifacts/v7-verification/baseline-catalog/
// section-library.min.js, built 16:09) plus the audited post-v7 library state:
//
//   before.visibleSections(page) = after.visibleSectionIds(page) ∩ oldCatalogSections
//   before.recommended(page)    = oldCatalog.isRecommended(id, page) for those ids
//
// Policy page lists for the pre-existing ids were not changed by the v7 work
// (spec: "Existing redesigned ids keep their current ids, status and page
// lists"), and every old catalog id had a registered block in the pre-v7
// builder, so the intersection is the exact pre-v7 library size.
//
// Usage: node tests/theme_builder/v7_baseline_reconstruct.cjs --after=<visual-audit.json> --label=after1
"use strict";

const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const ROOT = path.join(__dirname, "..", "..");
const ARGS = {};
process.argv.slice(2).forEach((raw) => {
  const match = /^--([a-z-]+)(?:=(.*))?$/.exec(raw);
  if (match) ARGS[match[1]] = match[2] === undefined ? true : match[2];
});
const LABEL = String(ARGS.label || "after1");
const AFTER =
  ARGS.after !== undefined
    ? path.resolve(ROOT, String(ARGS.after))
    : path.join(ROOT, "artifacts", "v7-verification", LABEL, "visual-audit.json");
const OLD_CATALOG = path.join(
  ROOT,
  "artifacts",
  "v7-verification",
  "baseline-catalog",
  "section-library.min.js",
);
const OUT = path.join(path.dirname(AFTER), "baseline-reconstruction.json");

function loadOldCatalog() {
  const context = { window: {}, console };
  vm.createContext(context);
  vm.runInContext(fs.readFileSync(OLD_CATALOG, "utf8"), context, {
    filename: "baseline-catalog/section-library.min.js",
  });
  const library = context.window.ThemeBuilderSectionLibrary;
  if (!library) throw new Error("old catalog did not expose ThemeBuilderSectionLibrary");
  return library;
}

function main() {
  const oldCatalog = loadOldCatalog();
  const oldEntries = oldCatalog.entries.map((entry) => ({
    id: entry[0],
    label: entry[1],
    group: entry[2],
    isSection: oldCatalog.isSection(entry) === true,
  }));
  const oldSectionIds = oldEntries.filter((entry) => entry.isSection).map((entry) => entry.id);
  const oldSectionSet = new Set(oldSectionIds);

  const after = JSON.parse(fs.readFileSync(AFTER, "utf8"));
  const pages = {};
  const totals = {
    blocksBefore: oldEntries.length,
    sectionsBefore: oldSectionIds.length,
    blocksAfter: null,
    sectionsAfter: 0,
    visibleSectionsBefore: 0,
    visibleSectionsAfter: 0,
    recommendedBefore: 0,
    recommendedAfter: 0,
  };

  after.pages.forEach((pageResult) => {
    if (!pageResult.library) return;
    const afterSections = pageResult.library.sectionIds || [];
    const afterRecommended = pageResult.library.recommendedIds || [];
    const beforeSections = afterSections.filter((id) => oldSectionSet.has(id));
    const beforeRecommended = beforeSections.filter(
      (id) => oldCatalog.isRecommended(id, pageResult.page) === true,
    );
    pages[pageResult.page] = {
      page: pageResult.page,
      blocksTotalBefore: oldEntries.length,
      blocksTotalAfter: Object.keys(pageResult.library.blocks || {}).length,
      visibleSectionsBefore: beforeSections.length,
      visibleSectionsAfter: afterSections.length,
      addedSections: afterSections.filter((id) => !oldSectionSet.has(id)),
      removedSections: beforeSections.filter((id) => afterSections.indexOf(id) === -1),
      recommendedBefore: beforeRecommended.length,
      recommendedAfter: afterRecommended.length,
      beforeSectionIds: beforeSections,
      afterSectionIds: afterSections,
      beforeRecommendedIds: beforeRecommended,
      afterRecommendedIds: afterRecommended,
    };
    totals.visibleSectionsBefore += beforeSections.length;
    totals.visibleSectionsAfter += afterSections.length;
    totals.recommendedBefore += beforeRecommended.length;
    totals.recommendedAfter += afterRecommended.length;
    totals.blocksAfter = Math.max(totals.blocksAfter || 0, pages[pageResult.page].blocksTotalAfter);
  });
  totals.sectionsAfter = after.pages
    .map((pageResult) => pageResult.library && pageResult.library.counts.totalBlocks)
    .filter(Boolean)
    .reduce((max, value) => Math.max(max, value), 0);

  const output = {
    label: LABEL,
    reconstructedAt: new Date().toISOString(),
    method:
      "after.visibleSectionIds ∩ preserved pre-v7 catalog (artifacts/v7-verification/baseline-catalog, built 16:09); old RECOMMENDED answers from the same preserved catalog",
    evidence: {
      dashboardLiveBaseline16_11: {
        totalBlocks: 67,
        visibleSections: 29,
        recommendedSections: 4,
        staticPreviewBlocks: 34,
      },
      oldCatalog: {
        entries: oldEntries.length,
        sections: oldSectionIds.length,
      },
    },
    totals,
    pages,
  };
  fs.writeFileSync(OUT, JSON.stringify(output, null, 2));

  // Truth check: the reconstructed dashboard baseline must match the live
  // pre-v7 capture (29 visible / 4 recommended).
  const dashboard = pages.dashboard;
  const check = {
    dashboardVisibleMatches:
      dashboard && dashboard.visibleSectionsBefore === 29,
    dashboardRecommendedMatches:
      dashboard && dashboard.recommendedBefore === 4,
  };
  console.log("baseline-reconstruct -> " + OUT);
  console.log(
    "totals: blocks " + totals.blocksBefore + " -> " + totals.blocksAfter +
    ", visible sections " + totals.visibleSectionsBefore + " -> " + totals.visibleSectionsAfter +
    ", recommended " + totals.recommendedBefore + " -> " + totals.recommendedAfter,
  );
  console.log(
    "dashboard before: sections=" +
    (dashboard ? dashboard.visibleSectionsBefore : "?") +
    " recommended=" + (dashboard ? dashboard.recommendedBefore : "?") +
    " | check " + JSON.stringify(check),
  );
  Object.keys(pages).forEach((slug) => {
    const page = pages[slug];
    console.log(
      "  " + slug + ": " + page.visibleSectionsBefore + " -> " + page.visibleSectionsAfter +
      " (rec " + page.recommendedBefore + " -> " + page.recommendedAfter + ")",
    );
  });
  if (!check.dashboardVisibleMatches || !check.dashboardRecommendedMatches) {
    console.error("BASELINE_RECONSTRUCTION_CHECK_FAILED");
    process.exitCode = 1;
  }
}

main();
