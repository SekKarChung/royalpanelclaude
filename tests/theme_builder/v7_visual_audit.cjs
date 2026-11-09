// V7 section-library independent visual audit.
//
// Opens the isolated clone app builder (default http://127.0.0.1:8010) once per
// page, then for every visible ready-made section block:
//   - clicks its Preview button and screenshots the rendered sandbox preview
//     (#bldSectionPreviewGraphic),
//   - records the block payload content size / node count / depth,
//   - checks desktop (1000px) and phone (375px) preview content for blank
//     renders, root height, clipping and horizontal overflow,
//   - collects console errors / page errors / failed requests.
// It then clicks the first two recommended sections into the canvas, screenshots
// the canvas, records canvas overflow, and navigates on (nothing is saved).
// Finally it measures builder-shell horizontal overflow at 1280/768/375 widths.
//
// Read-only by construction: every mutation request (save/publish/revert/...)
// is intercepted and stubbed, and the script refuses to run against :8005.
//
// Usage:
//   node tests/theme_builder/v7_visual_audit.cjs --label=final
//   node tests/theme_builder/v7_visual_audit.cjs --label=baseline --pages=dashboard,faq
// Options:
//   --label=<name>      output subfolder name (default "run")
//   --pages=<a,b,...>   override the page list
//   --max-previews=<n>  cap previews per page (debug)
//   --phone-shots=all|failures  save 375px screenshots (default failures)
//   --base=<url>        app base URL (default http://127.0.0.1:8010)
//   --state=<file>      Playwright storage state
//   --out=<dir>         artifacts dir (default artifacts/v7-verification)
//   --quiet             less stdout
"use strict";

const fs = require("node:fs");
const path = require("node:path");
const crypto = require("node:crypto");
const { chromium } = require("@playwright/test");

const ROOT = path.join(__dirname, "..", "..");

const DEFAULT_PAGES = [
  "dashboard",
  "neworder",
  "orders",
  "addfunds",
  "tickets",
  "services",
  "faq",
  "login",
  "signup",
  "api",
  "affiliates",
  "child-panels",
  "subscriptions",
  "blog",
  "blogpost",
  "terms",
  "header",
  "footer",
  "404",
];

// New v7 catalog ids and the pages the specification documents them for.
// Used to verify page-appropriate visibility + recommendations.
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

// Blocks that hydrate live database data on the canvas. Their stored template
// content is allowed to contain placeholder markup (pre-existing behaviour),
// so raw-HTML findings for these are informational, not v7 regressions.
const DYNAMIC_BLOCK_IDS = [
  "balance-widget",
  "total-spent-card",
  "active-orders-card",
  "total-orders-card",
  "recent-orders-table",
  "services-preview",
  "announcement-banner",
  "faq-accordion",
  "news-slider",
  "smm-custom-html",
];

const ASSET_FILES = [
  "public/assets/js/builder/section-design-core.js",
  "public/assets/js/builder/section-design-core.min.js",
  "public/assets/js/builder/section-design-pack-a.js",
  "public/assets/js/builder/section-design-pack-a.min.js",
  "public/assets/js/builder/section-design-pack-b.js",
  "public/assets/js/builder/section-design-pack-b.min.js",
  "public/assets/js/builder/section-design-basics.js",
  "public/assets/js/builder/section-design-basics.min.js",
  "public/assets/js/builder/section-library.js",
  "public/assets/js/builder/section-library.min.js",
  "public/assets/js/builder/editor-app.js",
  "public/assets/js/builder/editor-app.min.js",
  "public/assets/js/builder/smm-blocks.js",
  "public/assets/js/builder/smm-blocks.min.js",
  "public/assets/css/admin/builder.css",
  "core/lib/theme_builder_blocks.php",
  "assets/js/builder/section-design-pack-a.js",
  "assets/js/builder/section-design-pack-b.js",
  "assets/js/builder/section-design-basics.js",
  "assets/js/builder/section-library.js",
];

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
  console.error("REFUSING to run the mutation-capable audit against the live app (:8005).");
  process.exit(2);
}
const OUT_ROOT = path.resolve(ROOT, String(ARGS.out || "artifacts/v7-verification"));
const OUT_DIR = path.join(OUT_ROOT, LABEL);
const PAGES = ARGS.pages ? String(ARGS.pages).split(",").map((s) => s.trim()).filter(Boolean) : DEFAULT_PAGES;
const MAX_PREVIEWS = ARGS["max-previews"] ? Number(ARGS["max-previews"]) : Infinity;
const PHONE_SHOTS = String(ARGS["phone-shots"] || "failures");
const PHONE_METRICS = String(ARGS["phone-metrics"] || "auto");
const QUIET = Boolean(ARGS.quiet);
const STORAGE_STATE =
  ARGS.state !== undefined
    ? path.resolve(ROOT, String(ARGS.state))
    : path.join(ROOT, ".eb_state_8010.json");

function log(...parts) {
  if (!QUIET) console.log(...parts);
}
function ensureDir(dir) {
  fs.mkdirSync(dir, { recursive: true });
}
function fileStamp(rel) {
  const abs = path.join(ROOT, rel);
  try {
    const stat = fs.statSync(abs);
    const hash = crypto.createHash("sha1").update(fs.readFileSync(abs)).digest("hex").slice(0, 12);
    return { file: rel, size: stat.size, mtime: stat.mtime.toISOString(), sha1: hash };
  } catch (error) {
    return { file: rel, missing: true };
  }
}
function assetStamp() {
  const map = {};
  ASSET_FILES.forEach((rel) => {
    map[rel] = fileStamp(rel);
  });
  return map;
}
function slugify(value) {
  return String(value).replace(/[^a-zA-Z0-9._-]+/g, "-");
}
function screenshotPath(...parts) {
  return path.join(OUT_DIR, ...parts.map(slugify));
}

// ---------------------------------------------------------------- page helpers
async function waitBuilderReady(page, pageSlug) {
  await page.waitForSelector("#canvasLoader", { state: "hidden", timeout: 60000 }).catch(() => {});
  await page.waitForFunction(
    () => Boolean(window._builder && window._builder.BlockManager && document.querySelector("#blocksContainer")),
    null,
    { timeout: 60000 },
  );
  await page.waitForFunction(
    () => document.querySelectorAll("#blocksContainer .gjs-block").length > 0,
    null,
    { timeout: 60000 },
  );
  // Library decoration (preview buttons + recommended chips) happens in a
  // follow-up frame after GrapesJS mounts.
  await page
    .waitForFunction(
      () => {
        const cards = Array.from(document.querySelectorAll("#blocksContainer .gjs-block"));
        if (!cards.length) return false;
        const decorated = cards.filter((card) => card.parentElement && card.parentElement.querySelector("[data-preview-block]"));
        return decorated.length > 0 || cards.length >= 14;
      },
      null,
      { timeout: 15000 },
    )
    .catch(() => {});
  await page.waitForTimeout(900);
}

async function collectLibrary(page, pageSlug) {
  return page.evaluate(
    ({ newIds, pageSlug }) => {
      const library = window.ThemeBuilderSectionLibrary;
      const bootstrap = JSON.parse(document.getElementById("themeBuilderBootstrap").textContent);
      const bm = window._builder.BlockManager;
      const blocks = {};
      bm.getAll().each((block) => {
        const id = block.get("id");
        let content = block.get("content");
        let contentSize = 0;
        let nodeCount = 0;
        let maxDepth = 0;
        let rootType = "";
        let hasRawHtml = false;
        try {
          const json = JSON.parse(JSON.stringify(content || {}));
          contentSize = JSON.stringify(json).length;
          rootType = String(json.type || "");
          const walk = (node, depth) => {
            if (!node || typeof node !== "object") return;
            nodeCount += 1;
            maxDepth = Math.max(maxDepth, depth);
            if (typeof node.content === "string" && /<[a-z!/]/i.test(node.content)) hasRawHtml = true;
            (node.components || []).forEach((child) => walk(child, depth + 1));
          };
          walk(json, 0);
        } catch (error) {
          // ignore - size stays 0
        }
        blocks[id] = {
          hidden: Boolean(block.get("hidden")),
          staticPreview: block.get("bldStaticPreview") === true,
          contentSize,
          nodeCount,
          maxDepth,
          rootType,
          hasRawHtml,
        };
      });

      const entries = (library && library.entries ? library.entries : []).map((entry) => ({
        id: entry[0],
        label: entry[1],
        group: entry[2],
        previewKind: entry[3],
        isSection: library.isSection(entry) === true,
      }));
      const entryById = {};
      entries.forEach((entry) => {
        entryById[entry.id] = entry;
      });

      const policy = (bootstrap.builderBlockPolicies || {})[pageSlug] || { visible_ids: [], advanced_ids: [] };
      const sectionsForPage = Object.keys((bootstrap.builderSections || {})[pageSlug] || {});

      const cards = Array.from(document.querySelectorAll("#blocksContainer .gjs-block")).map((card) => {
        const wrapper = card.closest(".bld-library-item");
        const previewButton = wrapper
          ? wrapper.querySelector("[data-preview-block]")
          : card.parentElement
            ? card.parentElement.querySelector("[data-preview-block]")
            : null;
        const recChip = wrapper ? wrapper.querySelector(".bld-card-recommended") : card.querySelector(".bld-card-recommended");
        const categoryEl = card.closest(".gjs-block-category");
        const categoryContent = categoryEl ? categoryEl.querySelector(".gjs-blocks-c") : null;
        return {
          id: card.getAttribute("data-id") || "",
          display: card.style.display || "",
          policyHidden: card.getAttribute("data-policy-hidden"),
          ariaHidden: card.getAttribute("aria-hidden"),
          wrapperHidden: wrapper ? Boolean(wrapper.hidden) : false,
          hasPreviewButton: Boolean(previewButton),
          recommended: recChip ? !recChip.hidden : false,
          category: categoryEl ? categoryEl.getAttribute("data-library-group") || "" : "",
          categoryCollapsed: categoryContent ? categoryContent.style.display === "none" : false,
        };
      });

      function visible(card) {
        if (!card || !card.id) return false;
        if (card.display === "none") return false;
        if (card.wrapperHidden) return false;
        if (card.policyHidden === "1") return false;
        return true;
      }
      const visibleCards = cards.filter(visible);
      const sectionIds = visibleCards
        .filter((card) => entryById[card.id] && entryById[card.id].isSection && card.hasPreviewButton)
        .map((card) => card.id);
      // Deduplicate while keeping library order.
      const seen = {};
      const uniqueSectionIds = sectionIds.filter((id) => {
        if (seen[id]) return false;
        seen[id] = true;
        return true;
      });
      const recommendedIds = uniqueSectionIds.filter((id) => {
        const card = visibleCards.filter((c) => c.id === id)[0];
        const byChip = card && card.recommended;
        const byLibrary = library && library.isRecommended ? library.isRecommended(id, pageSlug) === true : false;
        return Boolean(byChip) || byLibrary;
      });

      const newIdsPresent = newIds.filter((id) => uniqueSectionIds.indexOf(id) !== -1);
      const newIdsMissing = newIds.filter((id) => uniqueSectionIds.indexOf(id) === -1);
      const newIdsExpectedOnPage = newIds.filter(
        (id) => (window.__v7ExpectedPages && window.__v7ExpectedPages[id] || []).indexOf(pageSlug) !== -1,
      );

      const countEl = document.getElementById("blocksCount");
      const resultsEl = document.getElementById("bldLibraryResults");
      return {
        page: pageSlug,
        bootstrap: {
          theme: bootstrap.themeName,
          schema: bootstrap.builderSchemaVersion,
          mode: bootstrap.builderMode,
          siteUrl: bootstrap.siteUrl,
          sectionsForPage,
        },
        policy: {
          visibleCount: (policy.visible_ids || []).length,
          advancedCount: (policy.advanced_ids || []).length,
          visibleSections: (policy.visible_ids || []).filter((id) => entryById[id] && entryById[id].isSection).length,
        },
        counts: {
          totalBlocks: Object.keys(blocks).length,
          visibleCards: visibleCards.length,
          visibleSections: uniqueSectionIds.length,
          recommendedSections: recommendedIds.length,
          libraryCountLabel: countEl ? countEl.textContent.trim() : null,
          libraryResultsLabel: resultsEl ? resultsEl.textContent.trim() : null,
        },
        blocks,
        entries,
        cards: visibleCards,
        sectionIds: uniqueSectionIds,
        recommendedIds,
        newIdsPresent,
        newIdsMissing,
        newIdsExpectedOnPage,
        newIdsRecommended: newIdsExpectedOnPage.filter((id) => recommendedIds.indexOf(id) !== -1),
      };
    },
    { newIds: NEW_IDS, pageSlug },
  ).then((result) => {
    // __v7ExpectedPages is not injected into the page (kept out of app scope):
    // recompute expected ids in Node instead.
    result.newIdsExpectedOnPage = NEW_IDS.filter((id) =>
      (EXPECTED_NEW_SECTION_PAGES[id] || []).includes(pageSlug),
    );
    result.newIdsRecommended = result.newIdsExpectedOnPage.filter((id) =>
      result.recommendedIds.includes(id),
    );
    return result;
  });
}

async function readFrameMetrics(frame) {
  return frame.evaluate(() => {
    const doc = document;
    const de = doc.documentElement;
    const root = doc.body ? doc.body.firstElementChild : null;
    const rootRect = root ? root.getBoundingClientRect() : null;
    const overflowers = [];
    const clipped = [];
    const nodes = doc.querySelectorAll("body *");
    nodes.forEach((el) => {
      const rect = el.getBoundingClientRect();
      if (rect.width <= 0) return;
      if (el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 2) {
        if (overflowers.length < 8) {
          overflowers.push({
            tag: el.tagName.toLowerCase(),
            cls: String(el.className || "").slice(0, 60),
            scrollWidth: el.scrollWidth,
            clientWidth: el.clientWidth,
            text: (el.textContent || "").trim().slice(0, 50),
          });
        }
      }
      const style = getComputedStyle(el);
      const hidesY = style.overflowY === "hidden" || style.overflow === "hidden";
      if (hidesY && el.clientHeight > 0 && el.scrollHeight > el.clientHeight + 6) {
        if (clipped.length < 8) {
          clipped.push({
            tag: el.tagName.toLowerCase(),
            cls: String(el.className || "").slice(0, 60),
            scrollHeight: el.scrollHeight,
            clientHeight: el.clientHeight,
            text: (el.textContent || "").trim().slice(0, 50),
          });
        }
      }
    });
    const gradientRoot = root ? getComputedStyle(root).backgroundImage : "";
    let rootTag = root ? root.tagName.toLowerCase() : null;
    return {
      bodyTextLength: (doc.body ? doc.body.textContent || "" : "").trim().length,
      docScrollWidth: de.scrollWidth,
      docClientWidth: de.clientWidth,
      docScrollHeight: de.scrollHeight,
      overflowX: de.scrollWidth > de.clientWidth + 1,
      rootTag,
      rootHeight: rootRect ? Math.round(rootRect.height) : 0,
      rootBackgroundImage: String(gradientRoot || "").slice(0, 120),
      overflowers,
      clipped,
      elementCount: nodes.length,
    };
  });
}

async function previewMetrics(page) {
  return page.evaluate(() => {
    const graphic = document.getElementById("bldSectionPreviewGraphic");
    if (!graphic) return { found: false };
    const iframe = graphic.querySelector("iframe");
    const svg = graphic.querySelector("svg");
    const box = graphic.getBoundingClientRect();
    return {
      found: true,
      actualDesign: graphic.getAttribute("data-actual-design") === "true",
      hasIframe: Boolean(iframe),
      hasSvgFallback: Boolean(svg),
      srcdocLength: iframe ? (iframe.getAttribute("srcdoc") || "").length : 0,
      graphic: {
        width: Math.round(box.width),
        height: Math.round(box.height),
      },
      title: (document.getElementById("bldSectionPreviewTitle") || {}).textContent || "",
      purpose: (document.getElementById("bldSectionPreviewPurpose") || {}).textContent || "",
      note: (document.getElementById("bldSectionPreviewNote") || {}).textContent || "",
    };
  });
}

async function phonePreviewMetrics(page) {
  if (PHONE_METRICS === "off") return { available: false, reason: "phone-metrics-disabled" };
  const button = page.locator('#bldSectionPreviewDevices [data-preview-width="375"]');
  if ((await button.count()) === 0 || !(await button.first().isVisible().catch(() => false))) {
    return { available: false, reason: "device-toggle-not-available" };
  }
  await button.first().click({ timeout: 5000 }).catch(() => {});
  await page.waitForTimeout(240);
  const iframeEl = await page.$("#bldSectionPreviewGraphic iframe");
  if (!iframeEl) return { available: true, frame: null };
  const frame = await iframeEl.contentFrame();
  if (!frame) return { available: true, frame: null };
  let metrics = null;
  try {
    metrics = await readFrameMetrics(frame);
  } catch (error) {
    metrics = { error: String((error && error.message) || error) };
  }
  const graphicShot = screenshotPath("previews", page.__v7Page, "phone", page.__v7BlockId + ".png");
  return { available: true, frame: metrics, screenshotPath: graphicShot };
}

// Category headers in the Add-content sidebar can be collapsed (the `developer`
// category is collapsed by default on pages where it only holds one or two
// sections). Preview buttons inside a collapsed category are not clickable, so
// the audit opens every category first - this is normal library behaviour, not
// an app defect.
async function expandCollapsedCategories(page) {
  return page.evaluate(() => {
    const expanded = [];
    document.querySelectorAll("#blocksContainer .gjs-block-category").forEach((categoryEl) => {
      if (categoryEl.style.display === "none") return;
      const content = categoryEl.querySelector(".gjs-blocks-c");
      if (!content || content.style.display !== "none") return;
      const title = categoryEl.querySelector(".gjs-title");
      if (!title) return;
      title.click();
      expanded.push(categoryEl.getAttribute("data-library-group") || "");
    });
    return expanded;
  });
}

async function clickPreview(page, blockId) {
  const button = page.locator('[data-preview-block="' + blockId + '"]').first();
  if ((await button.count()) === 0) return { opened: false, reason: "preview-button-missing" };
  await button.scrollIntoViewIfNeeded().catch(() => {});
  let visible = await button.isVisible().catch(() => false);
  if (!visible) {
    // The containing category is collapsed: open it and retry.
    await expandCollapsedCategories(page);
    await page.waitForTimeout(350);
    visible = await button.isVisible().catch(() => false);
  }
  if (!visible) return { opened: false, reason: "preview-button-not-visible (collapsed category could not be opened)" };
  await button.click({ timeout: 10000 });
  const modal = page.locator("#bldSectionPreviewModal");
  await modal.waitFor({ state: "visible", timeout: 15000 });
  // Wait for actual design iframe or SVG fallback to be in place.
  await page
    .waitForFunction(
      () => {
        const graphic = document.getElementById("bldSectionPreviewGraphic");
        return Boolean(graphic && (graphic.querySelector("iframe") || graphic.querySelector("svg")));
      },
      null,
      { timeout: 8000 },
    )
    .catch(() => {});
  await page.waitForTimeout(220);
  return { opened: true };
}

async function closePreview(page) {
  const close = page.locator("#bldSectionPreviewClose");
  if ((await close.count()) > 0) await close.first().click({ timeout: 5000 }).catch(() => {});
  await page.locator("#bldSectionPreviewModal").waitFor({ state: "hidden", timeout: 5000 }).catch(() => {});
  await page.waitForTimeout(90);
}

async function addBlockByClick(page, blockId) {
  const card = page.locator('#blocksContainer .gjs-block[data-id="' + blockId + '"]').first();
  if ((await card.count()) === 0) return { added: false, reason: "card-missing" };
  await card.scrollIntoViewIfNeeded().catch(() => {});
  await card.click({ timeout: 8000 }).catch(() => {});
  await page.waitForTimeout(1100);
  return { added: true };
}

async function canvasCounts(page) {
  return page.evaluate(() => {
    const wrapper = window._builder.DomComponents.getWrapper();
    const sections = wrapper.components().models || [];
    const result = [];
    sections.forEach((section) => {
      const attrs = section.getAttributes ? section.getAttributes() : {};
      const children = section.components().models || [];
      result.push({
        key: attrs["data-bld-key"] || "",
        customChildren: children.filter((child) => {
          const childAttrs = child.getAttributes ? child.getAttributes() : {};
          return childAttrs["data-bld-origin"] === "custom";
        }).length,
        blockIds: children
          .map((child) => (child.getAttributes ? child.getAttributes()["data-bld-block-id"] : ""))
          .filter(Boolean),
      });
    });
    const iframe = document.querySelector("iframe.gjs-frame");
    let canvasMetrics = null;
    try {
      const frameDoc = iframe && iframe.contentDocument;
      if (frameDoc) {
        const de = frameDoc.documentElement;
        const overflowers = [];
        frameDoc.querySelectorAll("body *").forEach((el) => {
          const rect = el.getBoundingClientRect();
          if (rect.width <= 0) return;
          if (el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 2 && overflowers.length < 8) {
            overflowers.push({
              tag: el.tagName.toLowerCase(),
              cls: String(el.className || "").slice(0, 60),
              scrollWidth: el.scrollWidth,
              clientWidth: el.clientWidth,
            });
          }
        });
        canvasMetrics = {
          docScrollWidth: de.scrollWidth,
          docClientWidth: de.clientWidth,
          overflowX: de.scrollWidth > de.clientWidth + 1,
          overflowers,
        };
      }
    } catch (error) {
      canvasMetrics = { error: String((error && error.message) || error) };
    }
    return { sections: result, canvasMetrics };
  });
}

async function overflowAtWidth(page, width, pageSlug) {
  await page.setViewportSize({ width, height: 900 });
  await page.waitForTimeout(420);
  const data = await page.evaluate(() => {
    const de = document.documentElement;
    const offenders = [];
    const all = document.querySelectorAll("body *");
    all.forEach((el) => {
      if (el.closest("iframe")) return;
      const rect = el.getBoundingClientRect();
      if (rect.width <= 0) return;
      if (rect.right > window.innerWidth + 2 || rect.left < -2) {
        if (offenders.length < 10) {
          offenders.push({
            tag: el.tagName.toLowerCase(),
            id: el.id || "",
            cls: String(el.className || "").slice(0, 60),
            left: Math.round(rect.left),
            right: Math.round(rect.right),
            width: Math.round(rect.width),
          });
        }
      }
    });
    return {
      width: window.innerWidth,
      docScrollWidth: de.scrollWidth,
      docClientWidth: de.clientWidth,
      overflowX: de.scrollWidth > de.clientWidth + 1,
      offenders,
    };
  });
  let shot = null;
  if (data.overflowX) {
    shot = screenshotPath("overflow", pageSlug + "@" + width + ".png");
    ensureDir(path.dirname(shot));
    await page.screenshot({ path: shot }).catch(() => {});
  }
  return { width, ...data, screenshotPath: shot };
}

function classifyPreviewProblems(section, libraryBlock) {
  const problems = [];
  if (!section.preview || !section.preview.found) {
    const reason = section.preview && section.preview.reason
      ? section.preview.reason
      : section.error
        ? String(section.error).slice(0, 200)
        : "preview graphic did not render";
    problems.push({ code: "PREVIEW_MISSING", severity: "high", detail: reason });
    return problems;
  }
  if (section.preview.actualDesign !== true) {
    problems.push({
      code: "PREVIEW_FALLBACK_SVG",
      severity: "low",
      detail: "preview shows the library thumbnail, not the real design (bldStaticPreview not set)",
    });
  }
  const desktop = section.desktopFrame;
  if (desktop && !desktop.error) {
    if (desktop.bodyTextLength < 20) {
      problems.push({ code: "BLANK_PREVIEW", severity: "high", detail: "visible text length " + desktop.bodyTextLength });
    }
    if (desktop.rootHeight < 40) {
      problems.push({ code: "ZERO_HEIGHT_ROOT", severity: "high", detail: "root height " + desktop.rootHeight + "px" });
    }
    if (desktop.overflowX) {
      problems.push({
        code: "DESKTOP_OVERFLOW",
        severity: "medium",
        detail: "document scrollWidth " + desktop.docScrollWidth + " > clientWidth " + desktop.docClientWidth,
      });
    }
    if (desktop.overflowers && desktop.overflowers.length) {
      problems.push({
        code: "DESKTOP_ELEMENT_OVERFLOW",
        severity: "medium",
        detail: desktop.overflowers.length + " element(s) wider than their box: " +
          desktop.overflowers.slice(0, 2).map((item) => item.tag + "." + item.cls).join(", "),
      });
    }
    if (desktop.clipped && desktop.clipped.length) {
      problems.push({
        code: "CLIPPED_CONTENT",
        severity: "low",
        detail: desktop.clipped.length + " clipped element(s): " +
          desktop.clipped.slice(0, 2).map((item) => item.tag + " " + item.scrollHeight + ">" + item.clientHeight).join(", "),
      });
    }
  }
  const phone = section.phoneFrame;
  if (phone && phone.available && phone.frame && !phone.frame.error) {
    if (phone.frame.overflowX) {
      problems.push({
        code: "PHONE_OVERFLOW",
        severity: "high",
        detail: "375px scrollWidth " + phone.frame.docScrollWidth + " > clientWidth " + phone.frame.docClientWidth,
      });
    }
    if (phone.frame.overflowers && phone.frame.overflowers.length) {
      problems.push({
        code: "PHONE_ELEMENT_OVERFLOW",
        severity: "high",
        detail: phone.frame.overflowers.slice(0, 3).map((item) => item.tag + "." + item.cls + " " + item.scrollWidth + ">" + item.clientWidth).join(", "),
      });
    }
  }
  if (libraryBlock && libraryBlock.hasRawHtml) {
    const dynamic = DYNAMIC_BLOCK_IDS.indexOf(section.id) !== -1;
    problems.push({
      code: "RAW_HTML_CONTENT",
      severity: dynamic ? "info" : "high",
      detail: dynamic
        ? "dynamic data block template contains markup (pre-existing hydration placeholder)"
        : "block content string contains markup",
    });
  }
  if (section.consoleErrors && section.consoleErrors.length) {
    problems.push({ code: "CONSOLE_ERROR", severity: "medium", detail: section.consoleErrors.slice(0, 2).join(" | ") });
  }
  return problems;
}

async function auditPage(browser, context, pageSlug, options) {
  const page = await context.newPage();
  await page.setViewportSize({ width: 1440, height: 900 });
  page.__v7Page = pageSlug;
  const pageConsole = [];
  page.on("console", (message) => {
    if (message.type() === "error") pageConsole.push({ kind: "console", text: message.text() });
  });
  page.on("pageerror", (error) => {
    pageConsole.push({ kind: "pageerror", text: String((error && error.message) || error) });
  });
  page.on("requestfailed", (request) => {
    if (!/favicon/.test(request.url())) {
      pageConsole.push({ kind: "requestfailed", text: request.url() + " :: " + (request.failure() ? request.failure().errorText : "") });
    }
  });
  page.on("response", (response) => {
    if (response.status() >= 400 && /\/assets\/|\/builder/.test(response.url())) {
      pageConsole.push({ kind: "http" + response.status(), text: response.url() });
    }
  });

  const started = Date.now();
  const result = {
    page: pageSlug,
    url: BASE + "/admin/appearance/themes/Perfect/builder?page=" + encodeURIComponent(pageSlug),
    ok: false,
    startedAt: new Date().toISOString(),
    durationMs: 0,
    consoleErrors: [],
    library: null,
    overflow: [],
    previews: [],
    insertion: null,
    problems: [],
    notes: [],
  };

  try {
    // 1) Builder shell horizontal overflow at the three required widths.
    const nav = await page.goto(result.url, { waitUntil: "domcontentloaded", timeout: 60000 });
    await waitBuilderReady(page, pageSlug);
    for (const width of [1280, 768, 375]) {
      result.overflow.push(await overflowAtWidth(page, width, pageSlug));
    }
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.waitForTimeout(500);

    // 2) Library snapshot.
    const library = await collectLibrary(page, pageSlug);
    result.library = {
      counts: library.counts,
      policy: library.policy,
      bootstrap: library.bootstrap,
      sectionIds: library.sectionIds,
      recommendedIds: library.recommendedIds,
      newIdsPresent: library.newIdsPresent,
      newIdsMissing: library.newIdsMissing,
      newIdsExpectedOnPage: library.newIdsExpectedOnPage,
      newIdsRecommended: library.newIdsRecommended,
      blocks: library.blocks,
      entries: library.entries,
      cards: library.cards,
      collapsedCategoriesAtLoad: Array.from(
        new Set(
          (library.cards || [])
            .filter((card) => card.categoryCollapsed && library.sectionIds.indexOf(card.id) !== -1)
            .map((card) => card.category || "(unnamed)"),
        ),
      ),
    };

    // Open every collapsed sidebar category once so preview buttons are
    // clickable. This is normal library behaviour (the `developer` category is
    // collapsed by default when it only holds a couple of sections); it is not
    // an app defect, so it is recorded as a note rather than a problem.
    const expandedCategories = await expandCollapsedCategories(page);
    result.library.expandedCategories = expandedCategories;
    if (expandedCategories.length) {
      result.notes.push("expanded collapsed sidebar categories: " + expandedCategories.join(", "));
      await page.waitForTimeout(350);
    }

    // Expected v7 ids must exist in the catalog at all, regardless of page.
    const catalogIds = library.entries.map((entry) => entry.id);
    const catalogMissing = NEW_IDS.filter((id) => catalogIds.indexOf(id) === -1);
    if (catalogMissing.length) {
      result.problems.push({
        code: "CATALOG_MISSING_NEW_IDS",
        severity: "high",
        detail: catalogMissing.length + " new ids absent from section-library catalog: " + catalogMissing.slice(0, 8).join(", "),
      });
    }
    const expectedPageIds = NEW_IDS.filter((id) =>
      (EXPECTED_NEW_SECTION_PAGES[id] || []).includes(pageSlug),
    );
    const expectedVisible = expectedPageIds.filter((id) => library.sectionIds.includes(id));
    const expectedMissing = expectedPageIds.filter((id) => !library.sectionIds.includes(id));
    result.library.expectedPageIds = expectedPageIds;
    result.library.expectedVisible = expectedVisible;
    result.library.expectedMissing = expectedMissing;
    if (expectedMissing.length) {
      result.problems.push({
        code: "EXPECTED_SECTION_NOT_VISIBLE",
        severity: "high",
        detail: expectedMissing.length + " documented section(s) not visible in library on this page: " + expectedMissing.join(", "),
      });
    }
    const expectedRecommended = expectedPageIds.filter((id) => library.recommendedIds.includes(id));
    result.library.expectedRecommended = expectedRecommended;
    if (expectedPageIds.length && !expectedRecommended.length) {
      result.problems.push({
        code: "NO_PAGE_APPROPRIATE_RECOMMENDATION",
        severity: "medium",
        detail: "none of the documented v7 ids for this page is recommended",
      });
    }

    // 3) Sidebar + page screenshot for visual review.
    const pageShot = screenshotPath("pages", pageSlug + ".png");
    ensureDir(path.dirname(pageShot));
    await page.screenshot({ path: pageShot }).catch(() => {});
    result.pageScreenshot = pageShot;

    // 4) Preview every visible ready-made section block.
    const sectionIds = library.sectionIds.slice(0, MAX_PREVIEWS);
    let lastPreview = null;
    for (const blockId of sectionIds) {
      const consoleStart = pageConsole.length;
      const sectionCard = (library.cards || []).filter((card) => card.id === blockId)[0] || {};
      const section = {
        id: blockId,
        label: (library.entries.filter((entry) => entry.id === blockId)[0] || {}).label || "",
        group: (library.entries.filter((entry) => entry.id === blockId)[0] || {}).group || "",
        category: sectionCard.category || "",
        categoryCollapsedAtLoad: Boolean(sectionCard.categoryCollapsed),
        block: library.blocks[blockId] || null,
        preview: null,
        desktopFrame: null,
        phoneFrame: null,
        consoleErrors: [],
        screenshotPath: null,
        phoneScreenshotPath: null,
        durationMs: 0,
      };
      const sectionStart = Date.now();
      try {
        const opened = await clickPreview(page, blockId);
        section.preview = opened.opened ? Object.assign({ opened: true }, await previewMetrics(page)) : opened;
        if (opened.opened) {
          const desktopShot = screenshotPath("previews", pageSlug, blockId + ".png");
          ensureDir(path.dirname(desktopShot));
          await page.locator("#bldSectionPreviewGraphic").screenshot({ path: desktopShot }).catch(() => {});
          section.screenshotPath = desktopShot;
          const iframeEl = await page.$("#bldSectionPreviewGraphic iframe");
          if (iframeEl) {
            const frame = await iframeEl.contentFrame();
            if (frame) {
              section.desktopFrame = await readFrameMetrics(frame).catch((error) => ({
                error: String((error && error.message) || error),
              }));
            }
          }
          // Phone-width preview check (real designs only; SVG thumbnails do not
          // respond to the device toggle).
          if (section.preview && section.preview.actualDesign === true) {
            page.__v7BlockId = blockId;
            const phone = await phonePreviewMetrics(page);
            if (phone.available && phone.frame) {
              section.phoneFrame = phone.frame;
              const phoneHasProblem =
                phone.frame.overflowX || (phone.frame.overflowers && phone.frame.overflowers.length > 0);
              if (PHONE_SHOTS === "all" || phoneHasProblem) {
                const phoneShot = screenshotPath("previews", pageSlug, blockId + "@375.png");
                ensureDir(path.dirname(phoneShot));
                await page.locator("#bldSectionPreviewGraphic").screenshot({ path: phoneShot }).catch(() => {});
                section.phoneScreenshotPath = phoneShot;
              }
            } else {
              section.phoneFrame = phone;
            }
          } else {
            section.phoneFrame = { available: false, reason: "thumbnail-preview" };
          }
          await closePreview(page);
        }
      } catch (error) {
        section.error = String((error && error.message) || error);
      }
      section.consoleErrors = pageConsole.slice(consoleStart).map((entry) => entry.kind + ": " + entry.text);
      section.durationMs = Date.now() - sectionStart;
      section.problems = classifyPreviewProblems(section, section.block);
      section.problems.forEach((problem) => result.problems.push(Object.assign({ blockId, page: pageSlug, screenshotPath: section.screenshotPath }, problem)));
      result.previews.push(section);
      lastPreview = section;
      log(
        "  preview " + pageSlug + "/" + blockId + " " +
        (section.preview && section.preview.actualDesign ? "actual" : "fallback") +
        " " + section.durationMs + "ms" +
        (section.problems.length ? " PROBLEMS=" + section.problems.map((p) => p.code).join(",") : ""),
      );
    }
    await closePreview(page);

    // 5) Insert the first two recommended sections, then discard by navigation.
    const recommended = library.recommendedIds.slice(0, 2);
    const before = await canvasCounts(page);
    const insert = {
      recommendedIds: recommended,
      added: [],
      failed: [],
      before,
      after: null,
      screenshotPath: null,
      problems: [],
    };
    for (let index = 0; index < recommended.length; index += 1) {
      const blockId = recommended[index];
      const beforeCounts = await canvasCounts(page);
      const customBefore = beforeCounts.sections.reduce((sum, section) => sum + section.customChildren, 0);
      const click = await addBlockByClick(page, blockId);
      const counts = await canvasCounts(page);
      const customNow = counts.sections.reduce((sum, section) => sum + section.customChildren, 0);
      if (click.added && customNow > customBefore) {
        insert.added.push(blockId);
        insert.after = counts;
      } else {
        insert.failed.push({ blockId, reason: click.reason || "click did not insert a custom block" });
        insert.after = counts;
      }
    }
    insert.after = insert.after || (await canvasCounts(page));
    if (recommended.length < 2) {
      insert.problems.push({ code: "TOO_FEW_RECOMMENDATIONS", severity: "medium", detail: recommended.length + " recommended section(s) on this page" });
    }
    if (insert.failed.length) {
      insert.problems.push({ code: "INSERT_FAILED", severity: "high", detail: JSON.stringify(insert.failed) });
    }
    const canvasFrame = page.locator("iframe.gjs-frame");
    if ((await canvasFrame.count()) > 0) {
      const shot = screenshotPath("insert", pageSlug + ".png");
      ensureDir(path.dirname(shot));
      await canvasFrame.first().screenshot({ path: shot }).catch(() => {});
      insert.screenshotPath = shot;
    }
    insert.problems.forEach((problem) => result.problems.push(Object.assign({ page: pageSlug }, problem)));
    result.insertion = insert;

    result.consoleErrors = pageConsole.slice();
    const fatalPageErrors = pageConsole.filter((entry) => entry.kind === "pageerror");
    if (fatalPageErrors.length) {
      result.problems.push({
        code: "PAGE_ERROR",
        severity: "high",
        detail: fatalPageErrors.slice(0, 3).map((entry) => entry.text).join(" | "),
      });
    }
    result.ok = !result.problems.some((problem) => problem.severity === "high");
    result.notes.push("nav status " + (nav ? nav.status() : "n/a"));
  } catch (error) {
    result.ok = false;
    result.error = String((error && error.message) || error);
    result.problems.push({ code: "PAGE_AUDIT_FAILED", severity: "high", detail: result.error });
    result.consoleErrors = pageConsole.slice();
  }
  result.durationMs = Date.now() - started;
  await page.close().catch(() => {});
  return result;
}

// ----------------------------------------------------------------------- main
(async () => {
  if (!fs.existsSync(STORAGE_STATE)) {
    console.error("STORAGE_STATE_MISSING " + STORAGE_STATE);
    process.exit(2);
  }
  ensureDir(OUT_DIR);
  const stampBefore = assetStamp();
  const browser = await chromium.launch();
  const context = await browser.newContext({
    storageState: STORAGE_STATE,
    viewport: { width: 1440, height: 900 },
    baseURL: BASE,
  });

  // Safety net: never let a mutation request reach the clone app (or any app).
  await context.route(/\/admin\/appearance\/themes\/[^/]+\/builder\//, async (route) => {
    const request = route.request();
    if (["POST", "PUT", "PATCH", "DELETE"].includes(request.method())) {
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ success: true, message: "QA audit: mutation stubbed", checksum: "qa-stub", warnings: [], component_count: 0 }),
      });
      return;
    }
    await route.continue();
  });

  const results = {
    label: LABEL,
    base: BASE,
    theme: "Perfect",
    pagesRequested: PAGES,
    startedAt: new Date().toISOString(),
    assetStampBefore: stampBefore,
    assetStampAfter: null,
    pageCount: 0,
    previewCount: 0,
    pages: [],
  };

  for (const pageSlug of PAGES) {
    log("== page " + pageSlug + " ==");
    const pageResult = await auditPage(browser, context, pageSlug, {});
    results.pages.push(pageResult);
    results.pageCount += 1;
    results.previewCount += pageResult.previews.length;
    const ok = pageResult.ok ? "OK" : "PROBLEMS";
    log(
      "== " + pageSlug + " done " + (pageResult.durationMs / 1000).toFixed(1) + "s " + ok +
      " sections=" + (pageResult.library ? pageResult.library.counts.visibleSections : "?") +
      " recommended=" + (pageResult.library ? pageResult.library.counts.recommendedSections : "?") +
      " previews=" + pageResult.previews.length +
      " problems=" + pageResult.problems.length,
    );
    // Persist after every page so a crash never loses the audit.
    fs.writeFileSync(path.join(OUT_DIR, "visual-audit.partial.json"), JSON.stringify(results, null, 2));
  }

  results.assetStampAfter = assetStamp();
  results.finishedAt = new Date().toISOString();
  const byPage = {};
  results.pages.forEach((pageResult) => {
    byPage[pageResult.page] = pageResult;
  });
  results.summary = {
    pagesOk: results.pages.filter((pageResult) => pageResult.ok).length,
    pagesFailed: results.pages.filter((pageResult) => !pageResult.ok).length,
    pages: results.pages.map((pageResult) => ({
      page: pageResult.page,
      ok: pageResult.ok,
      visibleSections: pageResult.library ? pageResult.library.counts.visibleSections : null,
      recommendedSections: pageResult.library ? pageResult.library.counts.recommendedSections : null,
      previews: pageResult.previews.length,
      problems: pageResult.problems.length,
      highProblems: pageResult.problems.filter((problem) => problem.severity === "high").length,
      consoleErrors: pageResult.consoleErrors.length,
      overflow: pageResult.overflow.map((item) => ({ width: item.width, overflowX: item.overflowX })),
      insertion: pageResult.insertion
        ? { added: pageResult.insertion.added, failed: pageResult.insertion.failed, screenshotPath: pageResult.insertion.screenshotPath }
        : null,
      newIdsVisible: pageResult.library ? pageResult.library.newIdsPresent.length : null,
      newIdsMissing: pageResult.library ? pageResult.library.newIdsMissing.length : null,
      expectedMissing: pageResult.library && pageResult.library.expectedMissing ? pageResult.library.expectedMissing : null,
    })),
  };
  fs.writeFileSync(path.join(OUT_DIR, "visual-audit.json"), JSON.stringify(results, null, 2));
  try {
    fs.unlinkSync(path.join(OUT_DIR, "visual-audit.partial.json"));
  } catch (error) {
    // ignore
  }
  console.log(
    "visual-audit: " + LABEL + " -> " + path.join(OUT_DIR, "visual-audit.json") +
    " (" + results.pageCount + " pages, " + results.previewCount + " previews, " +
    results.summary.pagesFailed + " page(s) with problems)",
  );
  await browser.close();
})().catch((error) => {
  console.error("visual-audit FAILED:", error);
  process.exit(1);
});
