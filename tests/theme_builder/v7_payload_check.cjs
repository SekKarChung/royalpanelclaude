// V7 payload validation for the ready-made section library.
//
// For every visible ready-made section block on every audited builder page this
// script:
//   1. reads the block content the same way the builder's own library does
//      (`window._builder.BlockManager.get(id).get("content")`),
//   2. clones it into a compact save-shaped layout payload (one section slot,
//      `before: [block]`, empty `after`),
//   3. assigns stable `bld-xxxxxxxx` instance ids to the non-section nodes and
//      `data-bld-origin: "custom"` / `data-bld-block-id` attributes exactly like
//      editor-app.js serialization does after a block is dropped,
//   4. POSTs it to the read-only builder validator endpoint
//      `/admin/appearance/themes/<theme>/builder/validate?page=<page>`.
//
// The endpoint runs themeBuilderValidateLayout() + renderBuilderSectionFragments()
// without touching the database (see core/module/admin/appearance.php).
//
// It refuses to run against the live user app (:8005) and never posts to
// /save or /publish.
//
// Usage:
//   node tests/theme_builder/v7_payload_check.cjs --label=final
// Options: --label --pages --base --state --out
"use strict";

const fs = require("node:fs");
const path = require("node:path");
const crypto = require("node:crypto");
const { chromium } = require("@playwright/test");

const ROOT = path.join(__dirname, "..", "..");
const DEFAULT_PAGES = [
  "dashboard", "neworder", "orders", "addfunds", "tickets", "services", "faq",
  "login", "signup", "api", "affiliates", "child-panels", "subscriptions",
  "blog", "blogpost", "terms", "header", "footer", "404",
];
// Blocks that hydrate live database data on the canvas (their stored template
// legitimately differs from a static design).
const DYNAMIC_BLOCK_IDS = [
  "balance-widget", "total-spent-card", "active-orders-card", "total-orders-card",
  "recent-orders-table", "services-preview", "announcement-banner",
  "faq-accordion", "news-slider",
];
// Documented v7 ids -> pages from BUILDER_V7_SECTION_LIBRARY_SPEC.md.
const EXPECTED_NEW_SECTION_PAGES = {
  "section-hero-spotlight": ["services", "dashboard", "login", "signup", "neworder", "massorder", "orders", "addfunds", "api"],
  "section-bento-features": ["services", "dashboard", "api", "child-panels", "affiliates", "subscriptions"],
  "section-testimonials": ["services", "login", "signup", "dashboard", "addfunds", "child-panels", "affiliates", "faq"],
  "section-pricing-plans": ["services", "child-panels", "affiliates", "subscriptions", "dripfeeds"],
  "section-cta-band": ["services", "faq", "blog", "blogpost", "dashboard", "neworder", "addfunds", "404", "terms", "api", "child-panels", "affiliates"],
  "section-faq-split": ["faq", "services", "addfunds", "terms", "subscriptions", "child-panels"],
  "section-article-grid": ["blog"],
  "section-article-header": ["blogpost"],
  "section-newsletter-cta": ["blog", "blogpost"],
  "section-legal-toc": ["terms"],
  "section-footer-mega": ["footer"],
  "section-error-hero": ["404"],
  "section-contact-split": ["faq", "terms", "footer", "404"],
  "section-media-checklist": ["services", "dashboard", "child-panels", "api"],
  "section-stats-ribbon": ["services", "dashboard", "login", "signup", "faq"],
  "section-trust-badges": ["login", "signup", "addfunds", "orders", "404", "faq", "dashboard"],
  "section-welcome-panel": ["dashboard"],
  "section-quick-actions": ["dashboard", "orders", "addfunds", "tickets", "api"],
  "section-order-timeline": ["neworder", "massorder", "subscriptions", "dripfeeds"],
  "section-order-format": ["massorder", "neworder"],
  "section-status-legend": ["orders", "completed-orders", "refill", "dashboard"],
  "section-payment-steps": ["addfunds", "transferfunds", "kupon"],
  "section-bonus-banner": ["addfunds", "kupon", "dashboard"],
  "section-support-sla": ["tickets", "viewticket", "faq"],
  "section-before-contact": ["tickets", "viewticket"],
  "section-help-topics": ["faq", "tickets", "viewticket"],
  "section-api-quickstart": ["api"],
  "section-api-endpoints": ["api"],
  "section-affiliate-tiers": ["affiliates"],
  "section-referral-share": ["affiliates", "dashboard"],
  "section-subscription-benefits": ["subscriptions", "dripfeeds"],
  "section-reseller-compare": ["child-panels"],
  "section-empty-orders": ["orders", "completed-orders", "tickets"],
  "section-account-highlights": ["dashboard", "affiliates"],
};
const NEW_IDS = Object.keys(EXPECTED_NEW_SECTION_PAGES);

function parseArgs(argv) {
  const args = {};
  argv.slice(2).forEach((raw) => {
    const match = /^--([a-z-]+)(?:=(.*))?$/.exec(raw);
    if (!match) return;
    args[match[1]] = match[2] === undefined ? true : match[2];
  });
  return args;
}
const ARGS = parseArgs(process.argv);
const LABEL = String(ARGS.label || "run");
const BASE = String(ARGS.base || "http://127.0.0.1:8010").replace(/\/+$/, "");
if (/:8005\b/.test(BASE)) {
  console.error("REFUSING to run payload validation against the live app (:8005).");
  process.exit(2);
}
const OUT_ROOT = path.resolve(ROOT, String(ARGS.out || "artifacts/v7-verification"));
const OUT_DIR = path.join(OUT_ROOT, LABEL);
const PAGES = ARGS.pages ? String(ARGS.pages).split(",").map((s) => s.trim()).filter(Boolean) : DEFAULT_PAGES;
const STORAGE_STATE =
  ARGS.state !== undefined ? path.resolve(ROOT, String(ARGS.state)) : path.join(ROOT, ".eb_state_8010.json");

function collectSourcesStamp() {
  const files = [
    "public/assets/js/builder/section-library.min.js",
    "public/assets/js/builder/section-design-pack-a.min.js",
    "public/assets/js/builder/section-design-pack-b.min.js",
    "public/assets/js/builder/section-design-basics.min.js",
    "public/assets/js/builder/editor-app.min.js",
    "core/lib/theme_builder_blocks.php",
  ];
  const out = {};
  files.forEach((rel) => {
    const abs = path.join(ROOT, rel);
    try {
      const stat = fs.statSync(abs);
      out[rel] = {
        size: stat.size,
        mtime: stat.mtime.toISOString(),
        sha1: crypto.createHash("sha1").update(fs.readFileSync(abs)).digest("hex").slice(0, 12),
      };
    } catch (error) {
      out[rel] = { missing: true };
    }
  });
  return out;
}

function cloneJson(value) {
  return JSON.parse(JSON.stringify(value === undefined ? null : value));
}

// Stable, deterministic instance id: bld- + 8 hex chars (matches the builder's
// /^bld-[a-z0-9-]{8,64}$/ contract and is unique per node path inside a block).
function instanceIdFor(blockId, nodePath) {
  return "bld-" + crypto.createHash("sha1").update(blockId + "|" + nodePath).digest("hex").slice(0, 8);
}

function prepareBlockNodes(blockId, content, options) {
  options = options || {};
  const counters = { assigned: 0, sectionRoots: 0 };
  function walk(node, nodePath, depth) {
    if (!node || typeof node !== "object") return;
    const type = String(node.type || "");
    if (!node.attributes || typeof node.attributes !== "object" || Array.isArray(node.attributes)) {
      node.attributes = {};
    }
    node.attributes["data-bld-origin"] = "custom";
    if (!options.withoutBlockId && depth === 0) {
      node.attributes["data-bld-block-id"] = blockId;
    }
    if (type !== "bld-section") {
      node.attributes["data-bld-instance"] = instanceIdFor(blockId, nodePath);
      counters.assigned += 1;
    } else if (depth === 0) {
      counters.sectionRoots += 1;
    }
    (node.components || []).forEach((child, index) => walk(child, nodePath + "." + index, depth + 1));
  }
  const root = cloneJson(content);
  walk(root, "0", 0);
  return { root, counters };
}

function validateUrl(pageSlug) {
  return (
    BASE +
    "/admin/appearance/themes/" +
    encodeURIComponent("Perfect") +
    "/builder/validate?page=" +
    encodeURIComponent(pageSlug)
  );
}

(async () => {
  if (!fs.existsSync(STORAGE_STATE)) {
    console.error("STORAGE_STATE_MISSING " + STORAGE_STATE);
    process.exit(2);
  }
  fs.mkdirSync(OUT_DIR, { recursive: true });
  const result = {
    label: LABEL,
    base: BASE,
    validatePath: "/admin/appearance/themes/Perfect/builder/validate?page=<page>",
    startedAt: new Date().toISOString(),
    sourcesStamp: collectSourcesStamp(),
    pagesRequested: PAGES,
    catalogs: null,
    policyCoverage: [],
    blockResults: [],
    failures: [],
    passes: [],
    skipped: [],
    errorCodeCounts: {},
    dynamicBlocks: [],
    summary: null,
  };

  const browser = await chromium.launch();
  const context = await browser.newContext({
    storageState: STORAGE_STATE,
    viewport: { width: 1440, height: 900 },
    baseURL: BASE,
  });
  // Safety: stub any accidental mutation request; only /validate is performed.
  let unexpectedMutations = 0;
  const blockedMutations = [];
  await context.route(/\/admin\/appearance\/themes\/[^/]+\/builder\//, async (route) => {
    const request = route.request();
    if (["POST", "PUT", "PATCH", "DELETE"].includes(request.method())) {
      if (!/\/builder\/validate\?page=/.test(request.url())) {
        unexpectedMutations += 1;
        blockedMutations.push(request.method() + " " + request.url());
        await route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ success: true, message: "payload-check: mutation stubbed", checksum: "stub", warnings: [] }),
        });
        return;
      }
    }
    await route.continue();
  });

  const page = await context.newPage();
  await page.goto(BASE + "/admin/appearance/themes/Perfect/builder?page=dashboard", {
    waitUntil: "domcontentloaded",
    timeout: 60000,
  });
  await page.waitForSelector("#canvasLoader", { state: "hidden", timeout: 60000 }).catch(() => {});
  await page.waitForFunction(
    () => Boolean(window._builder && window._builder.BlockManager && window.ThemeBuilderSectionLibrary),
    null,
    { timeout: 60000 },
  );
  await page.waitForTimeout(1200);
  // Reload once so the CSRF token in the bootstrap JSON is definitely current.
  await page.reload({ waitUntil: "domcontentloaded" });
  await page.waitForSelector("#canvasLoader", { state: "hidden", timeout: 60000 }).catch(() => {});
  await page.waitForFunction(
    () => Boolean(window._builder && window._builder.BlockManager && window.ThemeBuilderSectionLibrary),
    null,
    { timeout: 60000 },
  );
  await page.waitForTimeout(900);

  const collected = await page.evaluate(() => {
    const bootstrap = JSON.parse(document.getElementById("themeBuilderBootstrap").textContent);
    const library = window.ThemeBuilderSectionLibrary;
    const bm = window._builder.BlockManager;
    const blocks = {};
    bm.getAll().each((block) => {
      const id = block.get("id");
      let content = null;
      try {
        content = JSON.parse(JSON.stringify(block.get("content")));
      } catch (error) {
        content = null;
      }
      blocks[id] = {
        id,
        hidden: Boolean(block.get("hidden")),
        staticPreview: block.get("bldStaticPreview") === true,
        content,
      };
    });
    const entries = library.entries.map((entry) => ({
      id: entry[0],
      label: entry[1],
      group: entry[2],
      isSection: library.isSection(entry) === true,
    }));
    return {
      bootstrap: {
        theme: bootstrap.themeName,
        schema: bootstrap.builderSchemaVersion,
        mode: bootstrap.builderMode,
        sectionsByPage: bootstrap.builderSections || {},
        policies: bootstrap.builderBlockPolicies || {},
        csrf: bootstrap.csrf,
      },
      entries,
      blocks,
    };
  });

  result.catalogs = {
    theme: collected.bootstrap.theme,
    schema: collected.bootstrap.schema,
    mode: collected.bootstrap.mode,
    blockCount: Object.keys(collected.blocks).length,
    entryCount: collected.entries.length,
    sectionEntryCount: collected.entries.filter((entry) => entry.isSection).length,
  };
  const entryById = {};
  collected.entries.forEach((entry) => {
    entryById[entry.id] = entry;
  });

  // ---------------------------------------------------------------- pairs
  const pairs = [];
  const pairKeys = {};
  const coverageByPage = {};
  PAGES.forEach((pageSlug) => {
    const policy = collected.bootstrap.policies[pageSlug] || { visible_ids: [], advanced_ids: [] };
    const visibleSections = (policy.visible_ids || []).filter((id) => {
      const entry = entryById[id];
      return Boolean(entry && entry.isSection && collected.blocks[id]);
    });
    coverageByPage[pageSlug] = {
      page: pageSlug,
      policyVisibleIds: (policy.visible_ids || []).length,
      visibleSections,
      expectedNewIds: NEW_IDS.filter((id) => (EXPECTED_NEW_SECTION_PAGES[id] || []).includes(pageSlug)),
    };
    visibleSections.forEach((blockId) => {
      const key = pageSlug + "::" + blockId;
      if (pairKeys[key]) return;
      pairKeys[key] = true;
      pairs.push({ page: pageSlug, blockId });
    });
  });

  // Policy / catalog coverage for the documented v7 ids.
  result.policyCoverage = PAGES.map((pageSlug) => {
    const expected = NEW_IDS.filter((id) => (EXPECTED_NEW_SECTION_PAGES[id] || []).includes(pageSlug));
    const policy = collected.bootstrap.policies[pageSlug] || { visible_ids: [] };
    const visible = coverageByPage[pageSlug].visibleSections;
    return {
      page: pageSlug,
      expected,
      missingFromPolicy: expected.filter((id) => !(policy.visible_ids || []).includes(id)),
      missingFromCatalog: expected.filter((id) => !entryById[id] || !entryById[id].isSection),
      missingBlockContent: expected.filter((id) => collected.blocks[id] && !collected.blocks[id].content),
      missingBlockRegistration: expected.filter((id) => !collected.blocks[id]),
    };
  });

  // ---------------------------------------------------------------- payloads
  const requests = [];
  const preparation = [];
  pairs.forEach((pair) => {
    const block = collected.blocks[pair.blockId];
    if (!block || !block.content) {
      result.skipped.push({ page: pair.page, blockId: pair.blockId, reason: "block content missing" });
      return;
    }
    const prepared = prepareBlockNodes(pair.blockId, block.content, {});
    const sectionsForPage = Object.keys(collected.bootstrap.sectionsByPage[pair.page] || {});
    const sectionKey = sectionsForPage[0];
    if (!sectionKey) {
      result.skipped.push({ page: pair.page, blockId: pair.blockId, reason: "page has no registered section slot" });
      return;
    }
    const payload = {};
    payload["bld-schema-version"] = collected.bootstrap.schema;
    payload["bld-mode"] = collected.bootstrap.mode;
    payload["bld-page"] = pair.page;
    payload["bld-theme"] = collected.bootstrap.theme;
    payload.sections = {};
    payload.sections[sectionKey] = { before: [prepared.root], after: [] };
    payload["base-overrides"] = {};
    payload["gjs-styles"] = [];
    requests.push({
      key: pair.page + "::" + pair.blockId,
      page: pair.page,
      blockId: pair.blockId,
      url: validateUrl(pair.page),
      sectionKey,
      payload,
      withoutBlockId: false,
    });
    preparation.push({
      page: pair.page,
      blockId: pair.blockId,
      sectionKey,
      assignedInstanceIds: prepared.counters.assigned,
      sectionRoots: prepared.counters.sectionRoots,
      contentBytes: JSON.stringify(block.content).length,
      payloadBytes: JSON.stringify(payload).length,
    });
  });

  async function postAll(batch) {
    return page.evaluate(
      async ({ items, csrf }) => {
        const results = [];
        for (const item of items) {
          const started = Date.now();
          try {
            const response = await fetch(item.url, {
              method: "POST",
              credentials: "same-origin",
              headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf },
              body: JSON.stringify(item.payload),
            });
            let body = null;
            let text = "";
            try {
              text = await response.text();
              body = JSON.parse(text);
            } catch (parseError) {
              body = { parseError: String(parseError && parseError.message), raw: text.slice(0, 400) };
            }
            results.push({
              key: item.key,
              page: item.page,
              blockId: item.blockId,
              status: response.status,
              ok: response.ok && body && body.success === true,
              body,
              ms: Date.now() - started,
            });
          } catch (error) {
            results.push({
              key: item.key,
              page: item.page,
              blockId: item.blockId,
              status: 0,
              ok: false,
              error: String((error && error.message) || error),
              ms: Date.now() - started,
            });
          }
        }
        return results;
      },
      { items: batch, csrf: collected.bootstrap.csrf },
    );
  }

  console.log(
    "payload-check: " + pairs.length + " block/page pair(s) across " + PAGES.length +
    " pages, " + requests.length + " validate request(s)",
  );
  const firstResults = requests.length ? await postAll(requests) : [];
  const resultByKey = {};
  firstResults.forEach((item) => {
    resultByKey[item.key] = item;
  });

  // Retry failures whose only problem is the block policy, without
  // data-bld-block-id: this distinguishes "backend page policy mismatch" from
  // "the design payload itself is invalid".
  const retryRequests = [];
  firstResults.forEach((item) => {
    if (item.ok) return;
    const errors = (item.body && Array.isArray(item.body.errors)) ? item.body.errors : [];
    if (errors.some((error) => error && error.code === "BLOCK_NOT_ALLOWED")) {
      const original = requests.filter((request) => request.key === item.key)[0];
      if (!original) return;
      const prepared = prepareBlockNodes(item.blockId, collected.blocks[item.blockId].content, { withoutBlockId: true });
      const payload = cloneJson(original.payload);
      payload.sections[original.sectionKey] = { before: [prepared.root], after: [] };
      retryRequests.push({ key: item.key + "::noblockid", page: item.page, blockId: item.blockId, url: original.url, payload, withoutBlockId: true });
    }
  });
  let retryResults = [];
  if (retryRequests.length) {
    console.log("payload-check: retrying " + retryRequests.length + " policy failure(s) without data-bld-block-id");
    retryResults = await postAll(retryRequests);
  }
  const retryByKey = {};
  retryResults.forEach((item) => {
    retryByKey[item.key] = item;
  });

  // ---------------------------------------------------------------- classify
  const blockStats = {};
  firstResults.forEach((item) => {
    const stats = blockStats[item.blockId] || {
      blockId: item.blockId,
      label: (entryById[item.blockId] || {}).label || "",
      group: (entryById[item.blockId] || {}).group || "",
      dynamic: DYNAMIC_BLOCK_IDS.indexOf(item.blockId) !== -1,
      pages: [],
      passCount: 0,
      failCount: 0,
    };
    const entry = {
      page: item.page,
      status: item.status,
      ok: item.ok,
      errors: item.ok ? [] : ((item.body && item.body.errors) || []),
      warnings: (item.body && item.body.warnings) || [],
      message: item.body && item.body.message,
      ms: item.ms,
    };
    if (!item.ok) {
      const retry = retryByKey[item.key + "::noblockid"];
      if (retry && retry.ok) {
        entry.classification = "PAGE_POLICY_MISMATCH";
        entry.retryWithoutBlockId = { status: retry.status, ok: retry.ok };
      } else if (retry) {
        entry.classification = "CONTENT_INVALID";
        entry.retryWithoutBlockId = {
          status: retry.status,
          ok: retry.ok,
          errors: (retry.body && retry.body.errors) || [],
        };
      } else {
        entry.classification = "INVALID";
      }
    }
    stats.pages.push(entry);
    if (item.ok) stats.passCount += 1;
    else stats.failCount += 1;
    blockStats[item.blockId] = stats;
    if (!item.ok) {
      entry.errors.forEach((error) => {
        const code = (error && error.code) || "UNKNOWN";
        result.errorCodeCounts[code] = (result.errorCodeCounts[code] || 0) + 1;
      });
    }
  });

  result.blockResults = Object.keys(blockStats).sort().map((blockId) => blockStats[blockId]);
  result.blockResults.forEach((stats) => {
    if (stats.failCount === 0) {
      result.passes.push(stats.blockId);
    } else {
      const failedPages = stats.pages.filter((entry) => !entry.ok);
      result.failures.push({
        blockId: stats.blockId,
        label: stats.label,
        group: stats.group,
        dynamic: stats.dynamic,
        failCount: stats.failCount,
        passCount: stats.passCount,
        failedPages,
        classification: failedPages.every((entry) => entry.classification === "PAGE_POLICY_MISMATCH")
          ? "PAGE_POLICY_MISMATCH"
          : failedPages.some((entry) => entry.classification === "CONTENT_INVALID")
            ? "CONTENT_INVALID"
            : "INVALID",
      });
    }
  });
  result.dynamicBlocks = result.blockResults
    .filter((stats) => stats.dynamic)
    .map((stats) => ({ blockId: stats.blockId, passCount: stats.passCount, failCount: stats.failCount }));
  result.preparation = preparation;
  result.validationMeta = {
    totalRequests: firstResults.length,
    retryRequests: retryRequests.length,
    unexpectedMutations,
    blockedMutations: Array.from(new Set(blockedMutations)),
    requestMsTotal: firstResults.reduce((sum, item) => sum + (item.ms || 0), 0) + retryResults.reduce((sum, item) => sum + (item.ms || 0), 0),
    requestMsMax: firstResults.reduce((max, item) => Math.max(max, item.ms || 0), 0),
  };
  result.summary = {
    pages: PAGES.length,
    pairs: firstResults.length,
    uniqueBlocks: result.blockResults.length,
    blocksPassingAllPages: result.passes.length,
    blocksWithFailures: result.failures.length,
    validationRequestsFailed: firstResults.filter((item) => !item.ok).length,
    invalidRequests: firstResults.filter((item) => item.status === 422).length,
    errorCodeCounts: result.errorCodeCounts,
    dynamicBlocks: result.dynamicBlocks.length,
    coverageGaps: result.policyCoverage.filter(
      (item) =>
        item.missingFromPolicy.length ||
        item.missingFromCatalog.length ||
        item.missingBlockRegistration.length ||
        item.missingBlockContent.length,
    ).length,
  };
  result.finishedAt = new Date().toISOString();

  const outFile = path.join(OUT_DIR, "payload-check.json");
  fs.writeFileSync(outFile, JSON.stringify(result, null, 2));
  console.log("payload-check: " + LABEL + " -> " + outFile);
  console.log(
    "summary: pairs=" + result.summary.pairs +
    " blocks=" + result.summary.uniqueBlocks +
    " passing=" + result.summary.blocksPassingAllPages +
    " failing=" + result.summary.blocksWithFailures +
    " invalidRequests=" + result.summary.invalidRequests +
    " coverageGaps=" + result.summary.coverageGaps,
  );
  if (result.failures.length) {
    console.log("FAILURES:");
    result.failures.slice(0, 40).forEach((failure) => {
      const first = failure.failedPages[0] || {};
      const errors = (first.errors || []).slice(0, 3).map((error) => (error.code || "?") + " @ " + (error.path || ""));
      console.log(
        "  " + failure.blockId + " [" + failure.classification + "] pages=" +
        failure.failedPages.map((entry) => entry.page).join(",") + " :: " + errors.join("; "),
      );
    });
  }
  await browser.close();
  process.exit(0);
})().catch((error) => {
  console.error("payload-check FAILED:", error);
  process.exit(1);
});
