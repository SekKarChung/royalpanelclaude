import { test, expect } from "@playwright/test";

// Comprehensive audit Step 27: builder state races and ownership.
// Read-only profile: no save/publish calls reach write endpoints; every
// network failure is injected through delayed or failed route fulfills.
// Draft content on the staging database is never modified by these tests.

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BASE = "/admin/appearance/themes/Perfect";
const DASHBOARD_URL = BASE + "/builder?page=dashboard&debug=1";

async function openBuilder(page, url) {
  await page.goto(url || DASHBOARD_URL);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  const checklist = page.locator("#bldChecklist");
  const minimized = await checklist.evaluate((el) =>
    el.classList.contains("is-minimized"),
  );
  if (!minimized) {
    await page.locator("#bldChecklistToggle").click();
  }
}

function blockCard(page, blockId) {
  return page.locator(
    '#blocksContainer .gjs-block[data-id="' + blockId + '"]',
  );
}

// Basic-element cards live in a collapsed category; disclose the category
// before clicking so the card is genuinely visible.
async function insertCard(page, blockId) {
  const card = blockCard(page, blockId);
  if (!(await card.isVisible().catch(() => false))) {
    await page
      .locator(
        '#blocksContainer .gjs-block-category[data-library-group="basics"] .gjs-title',
      )
      .click();
  }
  await expect(card).toBeVisible({ timeout: 8000 });
  await card.click();
  return card;
}

// Selecting through the editor API mirrors the outcome of a canvas click
// without fighting the insert-lane chrome that overlays small elements.
async function selectCanvasNode(page, selector) {
  await page.evaluate((sel) => {
    const wrapper = window._builder.DomComponents.getWrapper();
    const found = wrapper.find(sel);
    const node = found[found.length - 1];
    if (node) window._builder.select(node);
  }, selector);
}

async function delayRoute(route, delayMs) {
  await new Promise((resolve) => setTimeout(resolve, delayMs));
  try {
    await route.continue();
  } catch (error) {
    // The request was aborted by a newer page load; that is expected in
    // race scenarios and must not fail the route handler.
  }
}

async function undoStackLength(page) {
  return page.evaluate(() => {
    const um = window._builder.UndoManager;
    const stack = um && um.getStack ? um.getStack() : null;
    if (!stack) return -1;
    if (Array.isArray(stack)) return stack.length;
    // This GrapesJS build exposes the stack as an array-like object.
    return typeof stack.length === "number" ? stack.length : -1;
  });
}

async function canvasContainsText(page, text) {
  return page.evaluate((needle) => {
    const wrapper = window._builder.DomComponents.getWrapper();
    return JSON.stringify(wrapper.toJSON()).indexOf(needle) !== -1;
  }, text);
}

test.describe.serial("Builder state races (audit Step 27)", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  // Read-only profile: edits here are never saved to the staging database,
  // including the 20s autosave timer.
  test.beforeEach(async ({ page }) => {
    await page.route(/\/builder\/save\?page=/, (route) =>
      route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({
          success: true,
          message: "Draft saved",
          checksum: "stub-checksum",
          component_count: 1,
          warnings: [],
        }),
      }),
    );
  });

  test("page load race: the later request owns the canvas", async ({
    page,
  }) => {
    await openBuilder(page);

    // The first target (services) is slow; the second (login) completes
    // first. Only the later switch may commit.
    await page.route(/\/builder\/(preview|load)\?page=services/, (route) =>
      delayRoute(route, 1800),
    );

    await page.selectOption("#tbPageSelect", "services");
    await expect(page.locator("#tbPageSelect")).toBeDisabled();

    // Second user intent while the first load is still in flight. The
    // selector is disabled for pointer input, so dispatch it like a queued
    // keyboard change would arrive.
    await page.evaluate(() => {
      const select = document.getElementById("tbPageSelect");
      select.value = "login";
      select.dispatchEvent(new Event("change", { bubbles: true }));
    });

    await expect(page.locator("#tbPageSelect")).toHaveValue("login", {
      timeout: 15000,
    });
    await expect(page.locator("#canvasLoader")).toBeHidden();

    const frame = page.frameLocator("iframe.gjs-frame");
    await expect(
      frame.locator('[data-bld-type="section"][data-bld-key="hero-banner"]'),
    ).toHaveCount(1);
    await expect(
      frame.locator('[data-bld-type="section"][data-bld-key="info-sections"]'),
    ).toHaveCount(1);
    await expect(
      frame.locator('[data-bld-key="services-content"]'),
    ).toHaveCount(0);

    // Active page, selector and URL agree after the delayed first response
    // finally lands - it must be discarded.
    await page.waitForTimeout(2200);
    expect(page.url()).toContain("page=login");
    await expect(page.locator("#tbPageSelect")).toHaveValue("login");
    await expect(
      frame.locator('[data-bld-key="services-content"]'),
    ).toHaveCount(0);
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#tbSave")).toBeEnabled();
  });

  test("failed page preview restores the edited page completely", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    // Edit dashboard content through the inspector so the page is dirty.
    await frame
      .locator('[data-bld-node="dashboard.profile-title"]')
      .click();
    const field = page.locator(
      "#friendlyInspector textarea[data-fi-action='content']",
    );
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const typed = original + " KeepMe";
    await field.fill(typed);
    await expect(frame.getByText(typed)).toBeVisible({ timeout: 8000 });

    // The next page's preview fails outright.
    await page.route(/\/builder\/preview\?page=faq/, (route) =>
      route.fulfill({
        status: 500,
        contentType: "application/json",
        body: JSON.stringify({ success: false, message: "fixture failure" }),
      }),
    );

    await page.selectOption("#tbPageSelect", "faq");
    await expect(page.locator("#bldModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldModalConfirm").click();

    // The switch fails; the previous page, its unsaved text and the
    // selector must all be restored.
    await expect(page.locator("#tbPageSelect")).toHaveValue("dashboard", {
      timeout: 15000,
    });
    await expect(frame.getByText(typed)).toBeVisible({ timeout: 8000 });
    expect(page.url()).toContain("page=dashboard");
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#tbSave")).toBeEnabled();

    // No stale callback may flip the canvas afterwards.
    await page.waitForTimeout(1200);
    await expect(page.locator("#tbPageSelect")).toHaveValue("dashboard");
    await expect(frame.getByText(typed)).toBeVisible();
  });

  test("boot failure shows the error panel and no add loop", async ({
    page,
  }) => {
    // The initial preview returns no editable markup.
    await page.route(/\/builder\/preview\?page=dashboard/, (route) =>
      route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({ success: true, html: "", previewMode: "auth" }),
      }),
    );

    await page.goto(DASHBOARD_URL);

    const panel = page.locator("#builderErrorPanel");
    await expect(panel).toHaveClass(/is-visible/, { timeout: 20000 });

    // No ready state: Save and Go live stay disabled (audit Step 12 plan).
    await expect(page.locator("#tbSave")).toBeDisabled();
    await expect(page.locator("#tbPublish")).toBeDisabled();

    // No component-add loop: the tree and undo stack stay frozen after the
    // failed boot settles.
    const before = await page.evaluate(() => ({
      components: window._builder.getComponents().length,
      custom: window._builder.DomComponents.getWrapper().find(
        '[data-bld-origin="custom"]',
      ).length,
      undo: (() => {
        const stack = window._builder.UndoManager.getStack();
        return stack && typeof stack.length === "number" ? stack.length : -1;
      })(),
    }));
    await page.waitForTimeout(2000);
    const after = await page.evaluate(() => ({
      components: window._builder.getComponents().length,
      custom: window._builder.DomComponents.getWrapper().find(
        '[data-bld-origin="custom"]',
      ).length,
      undo: (() => {
        const stack = window._builder.UndoManager.getStack();
        return stack && typeof stack.length === "number" ? stack.length : -1;
      })(),
    }));
    expect(after).toEqual(before);
    expect(after.custom).toBe(0);
    await expect(page.locator("#canvasLoader")).toBeHidden();
  });

  test("empty page refresh x20 keeps components and undo unchanged", async ({
    page,
  }) => {
    test.setTimeout(240_000);

    // Find an untouched page whose canvas shows the empty-state helper.
    const candidates = ["api", "refill", "dripfeeds", "kupon", "updates"];
    let emptyPage = null;
    for (const slug of candidates) {
      await page.goto(BASE + "/builder?page=" + slug + "&debug=1");
      await expect(page.locator("#canvasLoader")).toBeHidden();
      const frame = page.frameLocator("iframe.gjs-frame");
      const hasChrome = await frame
        .locator("#bldEmptyCanvasChrome")
        .count()
        .catch(() => 0);
      if (hasChrome === 1) {
        emptyPage = slug;
        break;
      }
    }
    test.skip(!emptyPage, "No empty page available on this staging database");

    const url = BASE + "/builder?page=" + emptyPage + "&debug=1";
    const frame = page.frameLocator("iframe.gjs-frame");

    async function measure() {
      const metrics = await page.evaluate(() => {
        const wrapper = window._builder.DomComponents.getWrapper();
        return {
          components: window._builder.getComponents().length,
          legacy: wrapper.find(".empty-canvas-placeholder").length,
          custom: wrapper.find('[data-bld-origin="custom"]').length,
          undo: window._builder.UndoManager.getStack().length,
        };
      });
      const chrome = await frame.locator("#bldEmptyCanvasChrome").count();
      return Object.assign(metrics, { chrome });
    }

    const expected = await measure();
    expect(expected.chrome).toBe(1);
    expect(expected.legacy).toBe(0);

    for (let index = 0; index < 20; index++) {
      await page.reload();
      await expect(page.locator("#canvasLoader")).toBeHidden();
      const metrics = await measure();
      expect(metrics).toEqual(expected);
      await expect(page.locator("#tbSave")).toBeEnabled();
    }
  });
});

test.describe.serial("Owner-bound writes (audit Step 27)", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  // Read-only profile: never let an edit (or the 20s autosave) reach the
  // staging database from this suite. Tests fulfil saves locally.
  test.beforeEach(async ({ page }) => {
    await page.route(/\/builder\/save\?page=/, (route) =>
      route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({
          success: true,
          message: "Draft saved",
          checksum: "stub-checksum",
          component_count: 1,
          warnings: [],
        }),
      }),
    );
  });

  const FIXTURE_URL = "https://fixture.test/bld-owner.png";
  const TINY_PNG = Buffer.from(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==",
    "base64",
  );

  function mockUpload(page, delayMs) {
    const state = { calls: 0 };
    page.route("**/builder/upload-image**", async (route) => {
      state.calls++;
      await new Promise((resolve) => setTimeout(resolve, delayMs));
      try {
        await route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ success: true, url: FIXTURE_URL }),
        });
      } catch (error) {
        // Owner page may have navigated away; aborted uploads are fine.
      }
    });
    return state;
  }

  async function insertImage(page) {
    const frame = page.frameLocator("iframe.gjs-frame");
    const before = await frame
      .locator('[data-bld-block-id="smm-image"]')
      .count();
    await insertCard(page, "smm-image");
    const root = frame.locator('[data-bld-block-id="smm-image"]').last();
    await expect(
      frame.locator('[data-bld-block-id="smm-image"]'),
    ).toHaveCount(before + 1, { timeout: 8000 });
    await page.waitForTimeout(300);
    return root;
  }

  async function startUploadOn(page, blockId) {
    await selectCanvasNode(page, '[data-bld-block-id="' + blockId + '"]');
    const upload = page.locator("#friendlyInspector [data-fi-upload]");
    await expect(upload).toHaveCount(1, { timeout: 8000 });
    await upload.setInputFiles({
      name: "owner.png",
      mimeType: "image/png",
      buffer: TINY_PNG,
    });
  }

  async function imgSrcFor(page, blockId, index) {
    return page.evaluate(
      ([id, at]) => {
        const wrapper = window._builder.DomComponents.getWrapper();
        const roots = wrapper.find('[data-bld-block-id="' + id + '"]');
        const root = roots[at];
        if (!root) return null;
        const attrs = root.getAttributes ? root.getAttributes() : {};
        if (typeof attrs.src === "string" && attrs.src !== "") {
          return attrs.src;
        }
        const images = root.find ? root.find("img") : [];
        if (!images.length) return null;
        return images[0].getAttributes().src || "";
      },
      [blockId, index],
    );
  }

  test("upload completion writes to the captured owner only", async ({
    page,
  }) => {
    await openBuilder(page);
    const uploads = mockUpload(page, 1200);
    const frame = page.frameLocator("iframe.gjs-frame");

    const imageRoot = await insertImage(page);
    await startUploadOn(page, "smm-image");

    // Select a different owner (a heading) while the upload is in flight.
    // The staging draft may already contain custom roots, so the inserted
    // heading is identified by its position and count delta.
    await page.waitForTimeout(200);
    const headingsBefore = await frame
      .locator('[data-bld-block-id="smm-heading"]')
      .count();
    await insertCard(page, "smm-heading");
    const headingRoot = frame
      .locator('[data-bld-block-id="smm-heading"]')
      .last();
    await expect(
      frame.locator('[data-bld-block-id="smm-heading"]'),
    ).toHaveCount(headingsBefore + 1, { timeout: 8000 });
    // The invisible insert lane must not steal the owner's first click on a
    // newly added heading while the image upload is still in flight.
    await headingRoot.click();
    await expect(page.locator("#friendlyInspector")).toBeVisible();

    await expect.poll(() => uploads.calls).toBe(1);
    await page.waitForTimeout(1600);

    // The image owner received the upload; the heading owner did not.
    expect(await imgSrcFor(page, "smm-image", 0)).toBe(FIXTURE_URL);
    const headingJson = await headingRoot.evaluate((el) => el.outerHTML);
    expect(headingJson).not.toContain(FIXTURE_URL);
  });

  test("removed upload owner receives no mutation", async ({ page }) => {
    await openBuilder(page);
    const uploads = mockUpload(page, 1200);
    const frame = page.frameLocator("iframe.gjs-frame");

    const imagesBaseline = await frame
      .locator('[data-bld-block-id="smm-image"]')
      .count();
    const imageRoot = await insertImage(page);
    await startUploadOn(page, "smm-image");

    // Remove the owner from the canvas while the upload is in flight. The
    // removal goes through the editor API so the test stays about the
    // upload owner's lifetime, not the deletion UX.
    await page.waitForTimeout(200);
    const removeResult = await page.evaluate(() => {
      const wrapper = window._builder.DomComponents.getWrapper();
      const nodes = wrapper.find('[data-bld-block-id="smm-image"]');
      if (!nodes.length) return "no-nodes";
      const node = nodes[nodes.length - 1];
      try {
        node.remove();
        return "removed";
      } catch (error) {
        return "error: " + (error && error.message);
      }
    });
    expect(removeResult).toBe("removed");
    await expect(
      frame.locator('[data-bld-block-id="smm-image"]'),
    ).toHaveCount(imagesBaseline);

    await expect.poll(() => uploads.calls).toBe(1);
    await page.waitForTimeout(1600);

    // The detached owner was never re-created and nothing else was written.
    await expect(
      frame.locator('[data-bld-block-id="smm-image"]'),
    ).toHaveCount(imagesBaseline);
    const wrapperJson = await page.evaluate(() =>
      JSON.stringify(window._builder.DomComponents.getWrapper().toJSON()),
    );
    expect(wrapperJson).not.toContain(FIXTURE_URL);
  });

  test("page-switched upload owner receives no mutation", async ({ page }) => {
    await openBuilder(page);
    const uploads = mockUpload(page, 1500);
    const frame = page.frameLocator("iframe.gjs-frame");

    const imageRoot = await insertImage(page);
    await startUploadOn(page, "smm-image");

    // Switch pages (accepting the discard prompt) while the upload runs.
    await page.waitForTimeout(200);
    await page.selectOption("#tbPageSelect", "terms");
    const confirm = page.locator("#bldModalConfirm");
    if (await confirm.isVisible().catch(() => false)) {
      await confirm.click();
    }
    await expect(page.locator("#tbPageSelect")).toHaveValue("terms", {
      timeout: 15000,
    });

    await expect.poll(() => uploads.calls).toBe(1);
    await page.waitForTimeout(1800);

    // The late upload must not write into the newly loaded page.
    const wrapperJson = await page.evaluate(() =>
      JSON.stringify(window._builder.DomComponents.getWrapper().toJSON()),
    );
    expect(wrapperJson).not.toContain(FIXTURE_URL);
    expect(wrapperJson).not.toContain("bld-owner.png");
    await expect(page.locator("#tbPageSelect")).toHaveValue("terms");
    await expect(
      frame.locator('[data-bld-block-id="smm-image"]'),
    ).toHaveCount(0);
  });
});

test.describe.serial("Inspector IME and undo ownership (audit Step 27)", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  // Same read-only profile: editing marks the page dirty and the autosave
  // timer must not write to the staging database during these tests.
  test.beforeEach(async ({ page }) => {
    await page.route(/\/builder\/save\?page=/, (route) =>
      route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({
          success: true,
          message: "Draft saved",
          checksum: "stub-checksum",
          component_count: 1,
          warnings: [],
        }),
      }),
    );
  });

  const CONTENT_FIELD =
    "#friendlyInspector textarea[data-fi-action='content']";

  test("IME composition commits to the original owner after reselect", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    // Owner A: a custom text block.
    await insertCard(page, "smm-text");
    await selectCanvasNode(page, '[data-bld-block-id="smm-text"]');
    const field = page.locator(CONTENT_FIELD);
    await expect(field).toBeVisible();
    const original = await field.inputValue();
    const composed = original + "\u6f22\u5b57";
    const fieldHandle = await field.elementHandle();

    // Start a composition on A and type the composed value.
    await fieldHandle.evaluate((el) => {
      el.dispatchEvent(new CompositionEvent("compositionstart", { bubbles: true }));
    });
    await fieldHandle.evaluate((el, value) => {
      el.value = value;
      el.dispatchEvent(new Event("input", { bubbles: true }));
    }, composed);

    // The unfinished composition must not have reached the canvas yet.
    expect(await canvasContainsText(page, "\u6f22\u5b57")).toBe(false);

    // Select another component (a base node) before compositionend.
    const ownerB = frame.locator('[data-bld-node="dashboard.profile-title"]');
    const bOriginal = await ownerB.textContent();
    await selectCanvasNode(page, '[data-bld-node="dashboard.profile-title"]');

    // The composition finishes on the original field handle.
    await fieldHandle.evaluate((el) => {
      el.dispatchEvent(new CompositionEvent("compositionend", { bubbles: true }));
    });

    // Flush the pending inspector writes exactly like a save would.
    const flushResult = await page.evaluate(() => {
      try {
        window._builder.trigger("smm:commit-inspector");
        return "ok";
      } catch (error) {
        return String((error && error.message) || error);
      }
    });
    expect(flushResult).toBe("ok");

    // A owns the final composed text; B is untouched.
    await expect.poll(() => canvasContainsText(page, composed)).toBe(true);
    const bText = await ownerB.textContent();
    expect(bText).toBe(bOriginal);

    // The inspector now belongs to B and stays synchronized with it.
    await expect
      .poll(async () => {
        return page.locator(CONTENT_FIELD).evaluate((el) => el.value.trim());
      })
      .toBe(await ownerB.textContent().then((text) => text.trim()));
  });

  test("attached composition commits synchronously on compositionend", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    await insertCard(page, "smm-text");
    await selectCanvasNode(page, '[data-bld-block-id="smm-text"]');

    const field = page.locator(CONTENT_FIELD);
    const original = await field.inputValue();
    const composed = original + "\u30c6\u30b9\u30c8";

    await field.evaluate((el, value) => {
      el.dispatchEvent(new CompositionEvent("compositionstart", { bubbles: true }));
      el.value = value;
      el.dispatchEvent(new Event("input", { bubbles: true }));
      el.dispatchEvent(new CompositionEvent("compositionend", { bubbles: true }));
    }, composed);

    await expect.poll(() => canvasContainsText(page, composed)).toBe(true);
  });

  test("native field undo never reaches the canvas", async ({ page }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    await insertCard(page, "smm-text");
    await selectCanvasNode(page, '[data-bld-block-id="smm-text"]');

    await page.evaluate(() => {
      window.__canvasUndoEvents = 0;
      window._builder.on("undo", function () {
        window.__canvasUndoEvents += 1;
      });
    });

    const field = page.locator(CONTENT_FIELD);
    await field.focus();
    // Append text like typing would, then commit through the same bridge a
    // save uses so the canvas update is deterministic.
    await field.evaluate((el) => {
      el.value = (el.value || "") + "AB";
      el.dispatchEvent(new Event("input", { bubbles: true }));
    });
    await page.evaluate(() => {
      window._builder.trigger("smm:commit-inspector");
    });
    await expect.poll(() => canvasContainsText(page, "AB")).toBe(true);

    const eventsBefore = await page.evaluate(() => window.__canvasUndoEvents);

    // Ctrl+Z with focus inside the inspector field belongs to the browser's
    // native text history - the canvas must not receive it.
    await field.focus();
    await page.keyboard.press("Control+z");
    await page.waitForTimeout(500);

    expect(await page.evaluate(() => window.__canvasUndoEvents)).toBe(
      eventsBefore,
    );
    // The canvas undo did not run: the typed text is still on the canvas
    // (native field undo may only change the field's own text).
    await expect.poll(() => canvasContainsText(page, "AB")).toBe(true);
  });

  test("canvas undo reverts the model and the inspector together", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    await insertCard(page, "smm-text");
    await selectCanvasNode(page, '[data-bld-block-id="smm-text"]');

    const field = page.locator(CONTENT_FIELD);
    const original = (await field.inputValue()).trim();
    await field.fill("UndoMe");
    await expect.poll(() => canvasContainsText(page, "UndoMe")).toBe(true);
    await expect.poll(() => undoStackLength(page)).toBeGreaterThan(0);

    // Focus the canvas on the edited element, then undo from there.
    await selectCanvasNode(page, '[data-bld-block-id="smm-text"]');
    await page.keyboard.press("Control+z");

    await expect.poll(() => canvasContainsText(page, "UndoMe")).toBe(false);
    await expect(page.locator(CONTENT_FIELD)).toHaveValue(original, {
      timeout: 8000,
    });
  });

  test("revert stays busy until the delayed reload finishes", async ({
    page,
  }) => {
    await openBuilder(page);

    let revertCalls = 0;
    await page.route(/\/builder\/revert\?page=/, async (route) => {
      revertCalls += 1;
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({
          success: true,
          data: { layout: { "bld-schema-version": 7 } },
        }),
      });
    });
    await page.route(/\/builder\/(preview|load)\?page=dashboard/, (route) =>
      delayRoute(route, 1500),
    );

    await page.locator("#tbMoreToggle").click();
    await page.locator("#tbRevert").click();
    await expect(page.locator("#bldModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldModalConfirm").click();

    // While the revert response and the delayed reload are in flight the
    // whole toolbar stays locked.
    await expect(page.locator("#tbSave")).toBeDisabled({ timeout: 8000 });
    await expect(page.locator("#tbRevert")).toBeDisabled();
    expect(revertCalls).toBe(1);

    // Busy ends only after the canvas actually shows the reloaded page.
    await expect(page.locator("#tbSave")).toBeEnabled({ timeout: 15000 });
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#tbRevert")).toBeEnabled();
  });
});
