// V7 insert -> save -> reload -> render smoke test on the isolated clone app.
//
// Unlike the visual audit (which stubs mutations), this script exercises the
// real builder save path once, on the safe clone at 127.0.0.1:8010:
//   1. opens the builder, clicks the first recommended ready-made section card,
//   2. confirms it was inserted into the canvas,
//   3. clicks Save and records the real /builder/save response,
//   4. reloads the page (builder re-loads from the saved draft) and verifies the
//      inserted block renders again from the persisted layout,
//   5. screenshots the canvas and writes artifacts/v7-verification/<label>/save-smoke.json.
// It never publishes; the live app (:8005) is refused.
//
// Usage: node tests/theme_builder/v7_save_smoke.cjs --label=final [--page=dashboard]
"use strict";

const fs = require("node:fs");
const path = require("node:path");
const { chromium } = require("@playwright/test");

const ROOT = path.join(__dirname, "..", "..");
const ARGS = {};
process.argv.slice(2).forEach((raw) => {
  const match = /^--([a-z-]+)(?:=(.*))?$/.exec(raw);
  if (match) ARGS[match[1]] = match[2] === undefined ? true : match[2];
});
const LABEL = String(ARGS.label || "final");
const PAGE_SLUG = String(ARGS.page || "dashboard");
const BASE = String(ARGS.base || "http://127.0.0.1:8010").replace(/\/+$/, "");
if (/:8005\b/.test(BASE)) {
  console.error("REFUSING to run a save smoke test against the live app (:8005).");
  process.exit(2);
}
const OUT_DIR = path.join(ROOT, "artifacts", "v7-verification", LABEL);
const STORAGE_STATE = path.join(ROOT, ".eb_state_8010.json");

async function waitBuilderReady(page) {
  await page.waitForSelector("#canvasLoader", { state: "hidden", timeout: 60000 }).catch(() => {});
  await page.waitForFunction(() => Boolean(window._builder && window._builder.BlockManager), null, { timeout: 60000 });
  await page.waitForFunction(() => document.querySelectorAll("#blocksContainer .gjs-block").length > 0, null, { timeout: 60000 });
  await page.waitForTimeout(900);
}

function canvasState(page) {
  return page.evaluate(() => {
    const wrapper = window._builder.DomComponents.getWrapper();
    const sections = wrapper.components().models || [];
    const sectionBlocks = [];
    sections.forEach((section) => {
      const attrs = section.getAttributes ? section.getAttributes() : {};
      section.components().models.forEach((child) => {
        const childAttrs = child.getAttributes ? child.getAttributes() : {};
        if (childAttrs["data-bld-origin"] === "custom") {
          sectionBlocks.push({
            section: attrs["data-bld-key"] || "",
            blockId: childAttrs["data-bld-block-id"] || "",
            previewText: (child.getEl && child.getEl() ? child.getEl().textContent || "" : "").trim().slice(0, 80),
          });
        }
      });
    });
    return {
      sections: sections.length,
      customBlocks: sectionBlocks,
      saveErrorBannerVisible: (() => {
        const banner = document.getElementById("bldSaveErrorBanner");
        return Boolean(banner && !banner.hidden);
      })(),
      validationPanelVisible: (() => {
        const panel = document.getElementById("bldBuilderErrorPanel") || document.getElementById("builderErrorPanel");
        return Boolean(panel && !panel.hidden && panel.offsetParent !== null);
      })(),
      statusText: (() => {
        const el = document.getElementById("tbStatus") || document.querySelector(".bld-status-text");
        return el ? (el.textContent || "").trim() : "";
      })(),
    };
  });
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
    page: PAGE_SLUG,
    startedAt: new Date().toISOString(),
    steps: [],
    ok: false,
  };
  const browser = await chromium.launch();
  const context = await browser.newContext({
    storageState: STORAGE_STATE,
    viewport: { width: 1440, height: 900 },
    baseURL: BASE,
  });
  const page = await context.newPage();
  const consoleErrors = [];
  page.on("console", (message) => {
    if (message.type() === "error") consoleErrors.push(message.text());
  });
  page.on("pageerror", (error) => consoleErrors.push("PAGEERROR " + error.message));

  const url = BASE + "/admin/appearance/themes/Perfect/builder?page=" + encodeURIComponent(PAGE_SLUG);
  await page.goto(url, { waitUntil: "domcontentloaded", timeout: 60000 });
  await waitBuilderReady(page);
  result.steps.push({ step: "open-builder", ok: true, url: url });

  // Expand collapsed categories so recommended cards are clickable.
  const expanded = await page.evaluate(() => {
    const out = [];
    document.querySelectorAll("#blocksContainer .gjs-block-category").forEach((categoryEl) => {
      const content = categoryEl.querySelector(".gjs-blocks-c");
      if (content && content.style.display === "none") {
        const title = categoryEl.querySelector(".gjs-title");
        if (title) {
          title.click();
          out.push(categoryEl.getAttribute("data-library-group") || "");
        }
      }
    });
    return out;
  });
  if (expanded.length) await page.waitForTimeout(400);
  result.steps.push({ step: "expand-categories", expanded });

  // Pick the first recommended section for this page.
  const recommended = await page.evaluate(() => {
    const library = window.ThemeBuilderSectionLibrary;
    const pageSlug = new URLSearchParams(window.location.search).get("page") || "dashboard";
    const bm = window._builder.BlockManager;
    const ids = library.entries
      .filter((entry) => library.isSection(entry) && library.isRecommended(entry[0], pageSlug))
      .map((entry) => entry[0])
      .filter((id) => bm.get(id) && !bm.get(id).get("hidden"));
    return ids;
  });
  const blockId = recommended[0];
  result.recommendedIds = recommended.slice(0, 3);
  if (!blockId) {
    result.steps.push({ step: "pick-recommended", ok: false, reason: "no recommended section visible on this page" });
    fs.writeFileSync(path.join(OUT_DIR, "save-smoke.json"), JSON.stringify(result, null, 2));
    await browser.close();
    process.exit(1);
  }
  result.blockId = blockId;

  const before = await canvasState(page);
  const card = page.locator('#blocksContainer .gjs-block[data-id="' + blockId + '"]').first();
  await card.scrollIntoViewIfNeeded().catch(() => {});
  await card.click({ timeout: 10000 });
  await page.waitForTimeout(1400);
  const afterInsert = await canvasState(page);
  const insertedOk =
    afterInsert.customBlocks.length > before.customBlocks.length &&
    afterInsert.customBlocks.some((block) => block.blockId === blockId);
  result.steps.push({
    step: "insert-section",
    ok: insertedOk,
    blockId: blockId,
    beforeCount: before.customBlocks.length,
    afterCount: afterInsert.customBlocks.length,
  });
  result.insertedBlocks = afterInsert.customBlocks;

  // Real save (only mutation the smoke test performs; never publish).
  const saveButton = page.locator("#tbSave").first();
  const responsePromise = page
    .waitForResponse((response) => /\/builder\/save\?page=/.test(response.url()) && response.request().method() === "POST", { timeout: 30000 })
    .catch(() => null);
  await saveButton.click({ timeout: 10000 });
  const response = await responsePromise;
  if (response) {
    let body = null;
    try {
      body = await response.json();
    } catch (error) {
      body = { parseError: String(error && error.message) };
    }
    result.save = {
      status: response.status(),
      ok: response.status() === 200 && body && body.success === true,
      checksum: body && body.checksum,
      componentCount: body && body.component_count,
      warnings: (body && body.warnings) || [],
      message: body && body.message,
    };
  } else {
    result.save = { status: 0, ok: false, error: "no save response observed" };
  }
  await page.waitForTimeout(900);
  const afterSave = await canvasState(page);
  result.steps.push({
    step: "save",
    ok: Boolean(result.save.ok),
    status: result.save.status,
    checksum: result.save.checksum,
    componentCount: result.save.componentCount,
    warnings: result.save.warnings,
    statusText: afterSave.statusText,
    saveErrorBannerVisible: afterSave.saveErrorBannerVisible,
    validationPanelVisible: afterSave.validationPanelVisible,
  });
  result.consoleErrorsDuringSave = consoleErrors.slice();

  // Reload: the saved draft must render the inserted block again.
  await page.reload({ waitUntil: "domcontentloaded", timeout: 60000 });
  await waitBuilderReady(page);
  const afterReload = await canvasState(page);
  const persistedOk =
    afterReload.customBlocks.some((block) => block.blockId === blockId) &&
    !afterReload.saveErrorBannerVisible;
  result.steps.push({
    step: "reload-and-render-saved-draft",
    ok: persistedOk,
    customBlocks: afterReload.customBlocks,
    saveErrorBannerVisible: afterReload.saveErrorBannerVisible,
  });
  const canvasShot = path.join(OUT_DIR, "save-smoke-after-reload.png");
  const canvasFrame = page.locator("iframe.gjs-frame");
  if ((await canvasFrame.count()) > 0) {
    await canvasFrame.first().screenshot({ path: canvasShot }).catch(() => {});
  }
  result.screenshotPath = canvasShot;
  result.consoleErrorsAfterReload = consoleErrors.slice();
  result.ok = Boolean(
    insertedOk &&
    result.save.ok &&
    persistedOk &&
    !result.save.warnings.length,
  );
  result.finishedAt = new Date().toISOString();
  fs.writeFileSync(path.join(OUT_DIR, "save-smoke.json"), JSON.stringify(result, null, 2));
  console.log("save-smoke: " + LABEL + " page=" + PAGE_SLUG + " block=" + blockId);
  result.steps.forEach((step) => {
    console.log("  " + (step.ok === false ? "FAIL" : step.ok ? "PASS" : "-") + " " + step.step + (step.reason ? " :: " + step.reason : ""));
  });
  console.log("  save: status=" + result.save.status + " checksum=" + (result.save.checksum || "-") + " components=" + (result.save.componentCount || "-") + " warnings=" + (result.save.warnings || []).length);
  console.log("  persisted after reload: " + persistedOk);
  console.log("save-smoke " + (result.ok ? "PASS" : "FAIL"));
  await browser.close();
  process.exit(result.ok ? 0 : 1);
})().catch(async (error) => {
  console.error("save-smoke FAILED:", error);
  try {
    fs.writeFileSync(path.join(OUT_DIR, "save-smoke.json"), JSON.stringify({ fatal: String(error && error.message) }, null, 2));
  } catch (writeError) {
    // ignore
  }
  process.exit(1);
});
