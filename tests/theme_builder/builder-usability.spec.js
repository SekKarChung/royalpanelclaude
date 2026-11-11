import { test, expect } from "@playwright/test";

// Usability V2 - Direct editing and predictable placement.
// Browser regressions for the docked inspector, owner-bound text edits,
// explicit before/after insertion targets, section previews and the
// clamped floating toolbar. Every test runs against the staging draft
// and restores it before finishing.

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BUILDER_URL =
  "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";

const PROFILE_NODE = '[data-bld-node="dashboard.profile-title"]';
const NAV_PROFILE_NODE = '[data-bld-node="dashboard.nav-profile"]';

const SAVE_URL = "/builder/save?page=dashboard";
const LOAD_URL_NEWORDER = "/builder/load?page=neworder";

const HERO_ROOT = '[data-bld-block-id="hero-section"]';
const FEATURES_ROOT = '[data-bld-block-id="feature-cards-row"]';
const PRICING_ROOT = '[data-bld-block-id="template-pricing-table"]';
const KEYED_SECTION = '[data-bld-type="section"][data-bld-key]';

function isSaveRequest(request) {
  return request.url().includes(SAVE_URL) && request.method() === "POST";
}

function contentField(page) {
  return page.locator("#friendlyInspector textarea[data-fi-action='content']");
}

function blockCard(page, blockId) {
  return page.locator(
    '#blocksContainer .gjs-block[data-id="' + blockId + '"]',
  );
}

function previewButton(page, blockId) {
  return page.locator(
    '#blocksContainer .bld-card-preview[data-preview-block="' + blockId + '"]',
  );
}

// Selecting through the editor API mirrors a canvas click without racing
// the canvas views that GrapesJS is still rebuilding right after a page
// switch (a raw click can land before the node is selectable again).
async function selectCanvasNode(page, selector) {
  await page.evaluate((sel) => {
    const wrapper = window._builder.DomComponents.getWrapper();
    const found = wrapper.find(sel);
    const node = found[found.length - 1];
    if (node) window._builder.select(node);
  }, selector);
}

async function openBuilder(page) {
  await page.goto(BUILDER_URL);
  await expect(page.locator("#canvasLoader")).toBeHidden();

  // The floating checklist overlaps the canvas centre; collapse it so
  // canvas clicks always reach the element under the pointer.
  const checklist = page.locator("#bldChecklist");
  const minimized = await checklist.evaluate((el) =>
    el.classList.contains("is-minimized"),
  );
  if (!minimized) {
    await page.locator("#bldChecklistToggle").click();
  }
}

async function saveAndWait(page) {
  const responsePromise = page.waitForResponse(
    (response) =>
      response.url().includes(SAVE_URL) &&
      response.request().method() === "POST",
  );
  await page.locator("#tbSave").click();
  const response = await responsePromise;
  expect(response.status()).toBe(200);
  expect((await response.json()).success).toBe(true);
  return response;
}

// Deletes the currently selected custom component through the floating
// toolbar (Simple mode hides the panel row). Large components ask for
// confirmation first.
async function deleteSelectedWithoutSaving(page) {
  page.once("dialog", (dialog) => dialog.accept());
  await page.locator("#ftDelete").click();
  const confirm = page.locator("#bldModalConfirm");
  if (await confirm.isVisible().catch(() => false)) {
    await confirm.click();
  }
  await expect(page.locator("#bldModal")).toHaveAttribute(
    "aria-hidden",
    "true",
  );
}

async function deleteSelectedAndSave(page) {
  await deleteSelectedWithoutSaving(page);
  await saveAndWait(page);
}

test.describe.serial("Builder usability V2", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("direct editing: selecting content shows its edit control at once", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toHaveCount(1);
    await expect(field).toBeVisible();
  });

  test("inspector fields have accessible names", async ({ page }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const content = contentField(page);
    await expect(content).toHaveAttribute("aria-label", "Text");
    await expect(page.locator("#bldImportCode")).toHaveAttribute(
      "aria-label",
      "HTML to import",
    );
    await expect(page.locator("#bldMyBlockName")).toHaveAttribute(
      "aria-label",
      "Name for saved section",
    );
    await page.locator('[data-fi-tab-btn="design"]').click();

    const unnamedFields = await page
      .locator(
        "#friendlyInspector input[data-fi-action], #friendlyInspector select[data-fi-action], #friendlyInspector textarea[data-fi-action]",
      )
      .evaluateAll((fields) =>
        fields
          .filter((field) => !["hidden", "file"].includes(field.type))
          .filter(
            (field) =>
              !field.hasAttribute("aria-label") &&
              !field.hasAttribute("aria-labelledby") &&
              !(field.labels && field.labels.length),
          )
          .map((field) => field.getAttribute("data-fi-action")),
      );
    expect(unnamedFields).toEqual([]);
    await expect(
      page.locator(
        '#friendlyInspector input[type="range"][data-fi-action="font-size"]',
      ),
    ).toHaveAttribute("aria-label", /font size.*slider/i);
  });

  test("focus stability: typing keeps focus and caret in the same field", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const typed = original + "ABC";

    await field.click();
    await field.press("End");
    await field.pressSequentially("ABC", { delay: 20 });

    await expect(field).toBeFocused();
    await expect(field).toHaveValue(typed);
    expect(await field.evaluate((el) => el.selectionStart)).toBe(
      typed.length,
    );

    // The deferred canvas commit must not steal focus or reset the caret.
    await expect(frame.locator(PROFILE_NODE)).toContainText("ABC");
    await expect(field).toBeFocused();
    expect(await field.evaluate((el) => el.selectionStart)).toBe(
      typed.length,
    );

    await field.fill(original);
    await saveAndWait(page);
  });

  test("save flush: saving straight after typing keeps the full text", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const marker = "Save flush " + Date.now();

    await field.fill(marker);
    const saveResponse = await saveAndWait(page);
    expect(saveResponse.request().postData() || "").toContain(marker);

    await page.reload();
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await frame.locator(PROFILE_NODE).click();
    await expect(contentField(page)).toHaveValue(marker);

    await contentField(page).fill(original);
    await saveAndWait(page);
  });

  test("owner binding: a pending text edit commits to the item it was typed in", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const marker = "Owner " + Date.now();

    // Type into item A and switch to item B within 120ms.
    await field.fill(marker);
    await frame.locator(NAV_PROFILE_NODE).click();

    // Item B keeps its own text; item A receives the typed value.
    await expect(frame.locator(NAV_PROFILE_NODE)).not.toContainText(marker);
    await expect(frame.locator(PROFILE_NODE)).toContainText(marker);

    await frame.locator(PROFILE_NODE).click();
    await expect(contentField(page)).toHaveValue(marker);

    await contentField(page).fill(original);
    await saveAndWait(page);
  });

  test("IME protection: saving waits until the composition finishes", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const marker = "Composition " + Date.now();

    let saveRequests = 0;
    page.on("request", (request) => {
      if (isSaveRequest(request)) saveRequests += 1;
    });

    await field.click();
    await field.evaluate((el, value) => {
      el.dispatchEvent(
        new CompositionEvent("compositionstart", { bubbles: true }),
      );
      el.value = value;
      el.dispatchEvent(new Event("input", { bubbles: true }));
    }, marker);

    // Saving mid-composition must not commit or send partial text.
    await page.locator("#tbSave").click();
    await page.waitForTimeout(600);
    expect(saveRequests).toBe(0);
    await expect(frame.locator(PROFILE_NODE)).not.toContainText(marker);

    // Finishing the composition commits the text and saving works again.
    await field.evaluate((el, value) => {
      el.value = value;
      el.dispatchEvent(
        new CompositionEvent("compositionend", { bubbles: true, data: value }),
      );
    }, marker);

    await saveAndWait(page);

    await page.reload();
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await frame.locator(PROFILE_NODE).click();
    await expect(contentField(page)).toHaveValue(marker);

    await contentField(page).fill(original);
    await saveAndWait(page);
  });

  test("larger preview: previewing a section never changes the page", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const roots = frame.locator("[data-bld-block-id]");
    const countBefore = await roots.count();

    await previewButton(page, "hero-section").click();

    const modal = page.locator("#bldSectionPreviewModal");
    await expect(modal).toHaveAttribute("aria-hidden", "false");
    await expect(page.locator("#bldSectionPreviewTitle")).toHaveText(
      "Welcome banner",
    );
    // Library-authored static sections show the genuine sandboxed design
    // (an iframe); dynamic sections keep the SVG illustration fallback.
    await expect(
      page.locator("#bldSectionPreviewGraphic svg, #bldSectionPreviewGraphic iframe").first(),
    ).toBeVisible();
    await expect(page.locator("#bldSectionPreviewPurpose")).not.toBeEmpty();

    expect(await roots.count()).toBe(countBefore);

    await page.locator("#bldSectionPreviewClose").click();
    await expect(modal).toHaveAttribute("aria-hidden", "true");
  });

  test("preview add: exactly one section is added from the preview", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const heroes = frame.locator(HERO_ROOT);
    const countBefore = await heroes.count();

    await previewButton(page, "hero-section").click();
    const modal = page.locator("#bldSectionPreviewModal");
    await expect(modal).toHaveAttribute("aria-hidden", "false");

    await page.locator("#bldSectionPreviewAdd").click();

    await expect(modal).toHaveAttribute("aria-hidden", "true");
    await expect(heroes).toHaveCount(countBefore + 1);

    await heroes.last().click({ position: { x: 4, y: 4 } });
    await deleteSelectedAndSave(page);
    await expect(heroes).toHaveCount(countBefore);
  });

  test("preview cancellation: Escape closes it and returns focus", async ({
    page,
  }) => {
    await openBuilder(page);
    const opener = previewButton(page, "hero-section");
    const modal = page.locator("#bldSectionPreviewModal");

    await opener.click();
    await expect(modal).toHaveAttribute("aria-hidden", "false");

    await page.keyboard.press("Escape");
    await expect(modal).toHaveAttribute("aria-hidden", "true");
    await expect(opener).toBeFocused();
  });

  test("before insertion: the chosen section receives the block first", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const section = frame.locator(KEYED_SECTION).first();
    const heroes = frame.locator(HERO_ROOT);
    const countBefore = await heroes.count();

    const beforeInsert = frame
      .locator('.bld-insert-line[data-bld-insert-side="before"] .bld-insert-btn')
      .first();
    await beforeInsert.focus();
    await expect(beforeInsert).toHaveCSS("opacity", "1");
    await beforeInsert.press("Enter");

    await expect(page.locator("#bldInsertDestination")).toContainText(
      "Add before",
    );
    await expect(page.locator("#bldClearInsertDestination")).toBeVisible();

    await blockCard(page, "hero-section").click();
    await expect(heroes).toHaveCount(countBefore + 1);

    const firstBlockId = await section.evaluate((el) => {
      const child = Array.from(el.children).find(
        (node) => !node.classList.contains("bld-insert-line"),
      );
      return child ? child.getAttribute("data-bld-block-id") : null;
    });
    expect(firstBlockId).toBe("hero-section");

    await deleteSelectedAndSave(page);
    await expect(heroes).toHaveCount(countBefore);
  });

  test("after insertion: the block lands after the existing content", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const section = frame.locator(KEYED_SECTION).first();
    const features = frame.locator(FEATURES_ROOT);
    const countBefore = await features.count();

    const afterInsert = frame
      .locator('.bld-insert-line[data-bld-insert-side="after"] .bld-insert-btn')
      .first();
    await afterInsert.focus();
    await expect(afterInsert).toHaveCSS("opacity", "1");
    await afterInsert.press("Enter");

    await expect(page.locator("#bldInsertDestination")).toContainText(
      "Add at the end of",
    );

    await blockCard(page, "feature-cards-row").click();
    await expect(features).toHaveCount(countBefore + 1);

    const lastBlockId = await section.evaluate((el) => {
      const children = Array.from(el.children).filter(
        (node) => !node.classList.contains("bld-insert-line"),
      );
      const child = children[children.length - 1];
      return child ? child.getAttribute("data-bld-block-id") : null;
    });
    expect(lastBlockId).toBe("feature-cards-row");

    await deleteSelectedAndSave(page);
    await expect(features).toHaveCount(countBefore);
  });

  test("selection insertion: new blocks land right after the selected item", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const heroes = frame.locator(HERO_ROOT);
    const features = frame.locator(FEATURES_ROOT);
    const heroesBefore = await heroes.count();
    const featuresBefore = await features.count();

    await blockCard(page, "hero-section").click();
    await expect(heroes).toHaveCount(heroesBefore + 1);
    // Let the add's smooth scroll settle before clicking inside it.
    await page.waitForTimeout(700);

    await heroes.last().locator("h1").first().click();
    await expect(page.locator("#friendlyInspector")).toBeVisible();

    await blockCard(page, "feature-cards-row").click();
    await expect(features).toHaveCount(featuresBefore + 1);

    const nextBlockId = await frame.locator("body").evaluate((body) => {
      const doc = body.ownerDocument;
      const heroRoots = doc.querySelectorAll(
        '[data-bld-block-id="hero-section"]',
      );
      const hero = heroRoots[heroRoots.length - 1];
      const parent = hero.parentElement;
      const children = Array.from(parent.children).filter(
        (node) => !node.classList.contains("bld-insert-line"),
      );
      const next = children[children.indexOf(hero) + 1];
      return next ? next.getAttribute("data-bld-block-id") : null;
    });
    expect(nextBlockId).toBe("feature-cards-row");

    // Cleanup: features is selected; then delete the hero through a child
    // selection (delete targets the whole custom section either way).
    await deleteSelectedWithoutSaving(page);
    await heroes.last().locator("h1").first().click();
    await page.waitForTimeout(400);
    await deleteSelectedWithoutSaving(page);
    await saveAndWait(page);

    await expect(heroes).toHaveCount(heroesBefore);
    await expect(features).toHaveCount(featuresBefore);
  });

  test("template boundaries: custom templates do not capture new blocks", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const pricing = frame.locator(PRICING_ROOT);
    const heroes = frame.locator(HERO_ROOT);
    const pricingBefore = await pricing.count();
    const heroesBefore = await heroes.count();

    await blockCard(page, "template-pricing-table").click();
    await expect(pricing).toHaveCount(pricingBefore + 1);
    await page.waitForTimeout(700);

    await pricing.last().locator("h2").first().click();
    await expect(page.locator("#friendlyInspector")).toBeVisible();

    await blockCard(page, "hero-section").click();
    await expect(heroes).toHaveCount(heroesBefore + 1);

    const result = await frame.locator("body").evaluate((body) => {
      const doc = body.ownerDocument;
      const pricingRoots = doc.querySelectorAll(
        '[data-bld-block-id="template-pricing-table"]',
      );
      const pricingRoot = pricingRoots[pricingRoots.length - 1];
      const heroRoots = doc.querySelectorAll(
        '[data-bld-block-id="hero-section"]',
      );
      const hero = heroRoots[heroRoots.length - 1];
      return {
        nestedInsidePricing: pricingRoot.contains(hero),
        insideRegisteredSection: Boolean(
          hero.closest('[data-bld-type="section"][data-bld-key]'),
        ),
      };
    });
    expect(result.nestedInsidePricing).toBe(false);
    expect(result.insideRegisteredSection).toBe(true);

    // Cleanup: hero is selected; then the pricing fixture through its heading.
    await deleteSelectedWithoutSaving(page);
    await pricing.last().locator("h2").first().click();
    await page.waitForTimeout(400);
    await deleteSelectedWithoutSaving(page);
    await saveAndWait(page);

    await expect(pricing).toHaveCount(pricingBefore);
    await expect(heroes).toHaveCount(heroesBefore);
  });

  test("template actions: duplicate and delete work for custom templates", async ({
    page,
  }) => {
    const unhandledErrors = [];
    page.on("pageerror", (error) => unhandledErrors.push(error.message));
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const pricing = frame.locator(PRICING_ROOT);
    const keyedSections = frame.locator(KEYED_SECTION);
    const pricingBefore = await pricing.count();
    const keyedBefore = await keyedSections.count();

    await blockCard(page, "template-pricing-table").click();
    await expect(pricing).toHaveCount(pricingBefore + 1);

    await pricing.last().click({ position: { x: 4, y: 4 } });
    await expect(page.locator("#crumbComponentName")).toHaveText("Pricing Table");
    await expect(page.locator("#ftDuplicate")).toBeVisible();
    await page.locator("#ftDuplicate").click();
    await expect(pricing).toHaveCount(pricingBefore + 2);

    await page.locator("#ftDelete").click();
    const confirm = page.locator("#bldModalConfirm");
    await expect(confirm).toBeVisible();
    await confirm.click();
    await expect(pricing).toHaveCount(pricingBefore + 1);
    await expect(page.locator("#bldFloatingToolbar")).toBeHidden();

    // The original keyed page section stays locked and untouched.
    await expect(keyedSections).toHaveCount(keyedBefore);

    // Select the section itself to expose its floating toolbar.
    await pricing.last().click({ position: { x: 4, y: 4 } });
    await deleteSelectedAndSave(page);
    await expect(pricing).toHaveCount(pricingBefore);
    expect(unhandledErrors).toEqual([]);
  });

  test("search reset: Show all sections clears the filters and restores cards", async ({
    page,
  }) => {
    await openBuilder(page);

    const sellChip = page.locator('#bldGoalChips [data-goal="sell"]');
    await sellChip.click();
    await expect(sellChip).toHaveAttribute("aria-pressed", "true");

    await page.locator("#blockSearch").fill("zzqqxx");
    await expect(page.locator("#blockSearchEmpty")).toBeVisible();
    await expect(page.locator("#bldResetLibrary")).toBeVisible();

    await page.locator("#bldResetLibrary").click();

    await expect(page.locator("#blockSearch")).toHaveValue("");
    await expect(
      page.locator('#bldGoalChips [data-goal="all"]'),
    ).toHaveAttribute("aria-pressed", "true");
    await expect(page.locator("#blockSearchEmpty")).toBeHidden();
    await expect(blockCard(page, "hero-section")).toBeVisible();
  });

  test("narrow layout: main actions stay visible without topbar overflow", async ({
    page,
  }) => {
    await openBuilder(page);

    for (const width of [640, 720, 900, 1024, 1280, 1440]) {
      await page.setViewportSize({ width, height: 820 });

      await expect(page.locator("#tbSave")).toBeVisible();
      await expect(page.locator("#tbPublish")).toBeVisible();

      const metrics = await page.evaluate(() => {
        const topbar = document.querySelector(".builder-topbar");
        return {
          documentScrollWidth: document.documentElement.scrollWidth,
          documentClientWidth: document.documentElement.clientWidth,
          topbarScrollWidth: topbar ? topbar.scrollWidth : 0,
          topbarClientWidth: topbar ? topbar.clientWidth : 0,
        };
      });

      expect(metrics.documentScrollWidth).toBeLessThanOrEqual(
        metrics.documentClientWidth + 1,
      );
      expect(metrics.topbarScrollWidth).toBeLessThanOrEqual(
        metrics.topbarClientWidth + 1,
      );
    }

    const focusBeforeNarrow = await page.evaluate(() =>
      document.activeElement ? document.activeElement.id : "",
    );
    await page.setViewportSize({ width: 639, height: 820 });
    await expect(page.locator(".builder-shell")).toBeHidden();
    await expect(page.locator(".bld-too-small")).toBeVisible();
    await expect(page.locator(".bld-too-small")).toHaveAttribute(
      "aria-modal",
      "true",
    );
    await expect(
      page.getByRole("alertdialog", {
        name: "A larger screen is needed.",
        description: /Editing needs at least 640 px of width/,
      }),
    ).toBeVisible();
    await expect(page.locator("#tsReviewButton")).toBeFocused();
    await page.keyboard.press("Tab");
    await expect(page.locator("#tsReviewButton")).toBeFocused();
    await page.keyboard.press("Shift+Tab");
    await expect(page.locator("#tsReviewButton")).toBeFocused();

    await page.setViewportSize({ width: 720, height: 820 });
    await expect(page.locator(".bld-too-small")).toBeHidden();
    if (focusBeforeNarrow) {
      await expect(page.locator(`#${focusBeforeNarrow}`)).toBeFocused();
    }
  });

  test("toolbar clipping: the floating toolbar stays inside the canvas", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const toolbar = page.locator("#bldFloatingToolbar");
    const heroes = frame.locator(HERO_ROOT);

    // Make the preceding fixture taller than the logical device viewport,
    // so this tests an actually offscreen selection at every fit scale.
    const heroesBefore = await heroes.count();
    await blockCard(page, "hero-section").click();
    await expect(heroes).toHaveCount(heroesBefore + 1);
    await page.waitForTimeout(700);
    await blockCard(page, "hero-section").click();
    await expect(heroes).toHaveCount(heroesBefore + 2);
    await page.waitForTimeout(700);
    await heroes.nth(heroesBefore).evaluate((element) => {
      element.style.minHeight =
        element.ownerDocument.defaultView.innerHeight + 120 + "px";
    });
    await frame.locator("body").evaluate((body) => {
      body.ownerDocument.defaultView.scrollTo(0, body.scrollHeight);
    });

    // The second section stays selected; the toolbar sits inside the canvas.
    await expect(toolbar).toBeVisible();

    async function insideCanvas() {
      const bar = await toolbar.boundingBox();
      const canvas = await page.locator(".builder-canvas").boundingBox();
      if (!bar || !canvas) return false;
      return (
        bar.x >= canvas.x - 1 &&
        bar.x + bar.width <= canvas.x + canvas.width + 1 &&
        bar.y >= canvas.y - 1 &&
        bar.y + bar.height <= canvas.y + canvas.height + 1
      );
    }

    // Scroll handling positions the toolbar on the next animation frame.
    await expect.poll(insideCanvas).toBe(true);

    // Nudge the page so the selection sits close to the bottom edge.
    await frame.locator("body").evaluate((body) => {
      body.ownerDocument.defaultView.scrollTo(0, 180);
    });
    await page.waitForTimeout(600);
    if (await toolbar.isVisible()) {
      expect(await insideCanvas()).toBe(true);
    }

    // Scrolling the selection out of view hides the toolbar instead of
    // leaving it floating over the canvas or the topbar.
    await frame.locator("body").evaluate((body) => {
      body.ownerDocument.defaultView.scrollTo(0, 0);
    });
    await page.waitForTimeout(700);
    await expect(toolbar).toBeHidden();

    // Back at the bottom the toolbar returns for the same selection.
    await frame.locator("body").evaluate((body) => {
      const doc = body.ownerDocument;
      doc.defaultView.scrollTo(0, doc.body.scrollHeight);
    });
    await page.waitForTimeout(700);
    await expect(toolbar).toBeVisible();

    // Cleanup: delete both fixtures and save the restored draft.
    await deleteSelectedWithoutSaving(page);
    await heroes.last().locator("h1").first().click();
    await page.waitForTimeout(400);
    await deleteSelectedWithoutSaving(page);
    await saveAndWait(page);
    await expect(heroes).toHaveCount(heroesBefore);
  });

  test("save & switch: the save finishes before the next page loads", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const marker = "Switch " + Date.now();

    const events = [];
    let savePayload = "";
    page.on("request", (request) => {
      if (isSaveRequest(request)) {
        events.push("save");
        savePayload = request.postData() || "";
      } else if (
        request.url().includes(LOAD_URL_NEWORDER) &&
        request.method() === "GET"
      ) {
        events.push("load");
      }
    });

    await field.fill(marker);
    await expect(page.locator("#tbStatus .label")).toHaveText(
      "Unsaved changes",
    );

    await page.selectOption("#tbPageSelect", "neworder");
    const modal = page.locator("#bldModal");
    await expect(modal).toHaveAttribute("aria-hidden", "false");
    await expect(page.locator("#bldModalThird")).toHaveText("Save & switch");

    // The option is selected immediately; wait for the actual page load
    // request and the rendered New Order canvas so the ordering assertions
    // run after the switch fully completes.
    const loadRequestPromise = page.waitForRequest(
      (request) =>
        request.url().includes(LOAD_URL_NEWORDER) &&
        request.method() === "GET",
      { timeout: 20000 },
    );
    await page.locator("#bldModalThird").click();
    await loadRequestPromise;
    await expect(
      frame.locator('[data-bld-type="section"][data-bld-key="order-form"]'),
    ).toBeVisible({ timeout: 20000 });
    await expect(page.locator("#tbPageSelect")).toHaveValue("neworder", {
      timeout: 20000,
    });

    expect(events.indexOf("save")).toBeGreaterThan(-1);
    expect(events.indexOf("load")).toBeGreaterThan(-1);
    expect(events.indexOf("load")).toBeGreaterThan(events.indexOf("save"));
    expect(savePayload).toContain(marker);

    // Return to the dashboard and restore the original title. Wait for the
    // dashboard canvas to render before touching the selector again.
    await page.selectOption("#tbPageSelect", "dashboard");
    await expect(
      frame.locator(
        '[data-bld-type="section"][data-bld-key="account-dashboard"]',
      ),
    ).toBeVisible({ timeout: 20000 });
    await expect(page.locator("#tbPageSelect")).toHaveValue("dashboard", {
      timeout: 20000,
    });

    // A normal first click after the page switch must select the component;
    // owners should not need to click twice while GrapesJS rebuilds the view.
    await frame.locator(PROFILE_NODE).click();
    await expect(contentField(page)).toHaveValue(marker);

    await contentField(page).fill(original);
    await saveAndWait(page);
  });

  test("save failure: a failed switch keeps the page and the edits", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();

    const field = contentField(page);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const marker = "Resilient " + Date.now();

    await field.fill(marker);
    await expect(page.locator("#tbStatus .label")).toHaveText(
      "Unsaved changes",
    );

    await page.route("**/builder/save**", (route) => route.abort());

    await page.selectOption("#tbPageSelect", "neworder");
    await expect(page.locator("#bldModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldModalThird").click();

    // The previous page stays selected and the edit is still there.
    await expect(page.locator("#tbPageSelect")).toHaveValue("dashboard", {
      timeout: 20000,
    });
    await frame.locator(PROFILE_NODE).click();
    await expect(contentField(page)).toHaveValue(marker);

    await page.unroute("**/builder/save**");
    await contentField(page).fill(original);
    await saveAndWait(page);
  });

  test("existing restrictions: sections for other pages stay unavailable", async ({
    page,
  }) => {
    await openBuilder(page);
    const card = blockCard(page, "template-services-grid");

    await expect(card).toHaveAttribute("data-policy-hidden", "1");

    await page.locator("#blockSearch").fill("Services Grid");
    await page.waitForTimeout(400);
    await expect(card).toHaveAttribute("data-policy-hidden", "1");
    await expect(card).toBeHidden();

    await page.locator("#blockSearch").fill("");
  });

  test("accessibility: cards and preview buttons are separately focusable", async ({
    page,
  }) => {
    await openBuilder(page);
    const addRail = page.locator('#builderRail [data-rail-tab="add"]');
    const brandRail = page.locator('#builderRail [data-rail-tab="brand"]');
    await expect(addRail).toHaveAttribute("aria-current", "page");
    await brandRail.click();
    await expect(brandRail).toHaveAttribute("aria-current", "page");
    await expect(addRail).not.toHaveAttribute("aria-current", "page");

    const card = blockCard(page, "hero-section");
    const preview = previewButton(page, "hero-section");
    await expect(preview).toBeVisible();

    const cardName = await card.getAttribute("aria-label");
    const previewName = await preview.getAttribute("aria-label");
    expect(cardName).toContain("Welcome banner");
    expect(cardName).toContain("Click to add");
    expect(previewName).toBe("Preview Welcome banner");
    expect(cardName).not.toBe(previewName);

    // Use keyboard focus for the visibility checks: :focus-visible only
    // matches after keyboard interaction, not programmatic focus().
    await card.focus();
    await expect(card).toBeFocused();

    await page.keyboard.press("Tab");
    await expect(preview).toBeFocused();
    expect(
      await preview.evaluate((el) => el.matches(":focus-visible")),
    ).toBe(true);
    expect(
      await preview.evaluate((el) => getComputedStyle(el).outlineStyle),
    ).not.toBe("none");

    await page.keyboard.press("Shift+Tab");
    await expect(card).toBeFocused();
    expect(await card.evaluate((el) => el.matches(":focus-visible"))).toBe(
      true,
    );
    expect(
      await card.evaluate((el) => getComputedStyle(el).outlineStyle),
    ).not.toBe("none");
  });
});
