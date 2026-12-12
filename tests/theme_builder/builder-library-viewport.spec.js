import { test, expect } from "@playwright/test";

// Comprehensive audit Step 30: library visibility, saved sections, Makeover
// safety, Brand candidate persistence and viewport geometry. Read-only save
// interception: nothing in this spec writes server state.

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BASE = "/admin/appearance/themes/Perfect";
const DASHBOARD_URL = BASE + "/builder?page=dashboard&debug=1";
const MY_BLOCKS_KEY = "royalpanel.builder.myblocks.v1";

async function openBuilder(page, url) {
  await page.goto(url || DASHBOARD_URL);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  const checklist = page.locator("#bldChecklist");
  const minimized = await checklist.evaluate((el) =>
    el.classList.contains("is-minimized"),
  );
  if (!minimized) {
    // The toggle may sit off-screen on very small viewports; minimizing is
    // best effort there.
    await page
      .locator("#bldChecklistToggle")
      .click({ timeout: 5000 })
      .catch(() => {});
  }
}

function blockCard(page, blockId) {
  return page.locator(
    '#blocksContainer .gjs-block[data-id="' + blockId + '"]',
  );
}

function customRootCount(page) {
  return page.evaluate(
    () =>
      window._builder.DomComponents.getWrapper().find(
        '[data-bld-origin="custom"]',
      ).length,
  );
}

test.describe.serial("Library policy and saved sections (audit Step 30)", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  // Read-only profile: edits here (insertions, Makeover candidates) must not
  // reach the staging database, including the 20s autosave timer.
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

  test("readyMade templates follow the page policy after decoration", async ({
    page,
  }) => {
    await openBuilder(page);

    // The dashboard-only readyMade template is visible and decorated.
    await expect(blockCard(page, "template-dashboard-hero")).toBeVisible();
    const metadata = await page.evaluate(() => {
      const block = window._builder.BlockManager.get("template-dashboard-hero");
      return {
        readyMade: block ? block.get("readyMade") === true : false,
        libraryFlag:
          window.ThemeBuilderSectionLibrary.isReadyMade(
            "template-dashboard-hero",
          ) === true,
      };
    });
    expect(metadata.readyMade).toBe(true);
    expect(metadata.libraryFlag).toBe(true);

    // Switching to a page where the template is not allowed hides it.
    await page.selectOption("#tbPageSelect", "login");
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(blockCard(page, "template-dashboard-hero")).toBeHidden();
  });

  test("saved sections insert at the before and after positions", async ({
    page,
  }) => {
    await page.addInitScript(
      ([key, entry]) => {
        window.localStorage.setItem(key, JSON.stringify([entry]));
      },
      [
        MY_BLOCKS_KEY,
        {
          id: "my-fixture-before",
          name: "Fixture saved section",
          savedAt: 1,
          json: {
            tagName: "div",
            attributes: { "data-bld-block-id": "smm-text" },
            content: "SavedBefore",
          },
        },
      ],
    );
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    const section = frame.locator(
      '[data-bld-type="section"][data-bld-key="account-dashboard"]',
    );
    const addButton = page.locator(
      '#bldMyBlocksGrid [data-my-block="my-fixture-before"]',
    );
    await expect(addButton).toHaveCount(1);

    async function customIndexes() {
      return page.evaluate(() => {
        const wrapper = window._builder.DomComponents.getWrapper();
        const section = wrapper.find('[data-bld-key="account-dashboard"]')[0];
        const models = section.components().models;
        const indexes = [];
        models.forEach((child, index) => {
          const attrs = child.getAttributes ? child.getAttributes() : {};
          if (attrs["data-bld-origin"] === "custom") indexes.push(index);
        });
        return { indexes, total: models.length };
      });
    }

    // Before position: the new saved section is first and nothing was lost.
    const baseline = await customIndexes();
    const beforeInsert = section.locator(
      '.bld-insert-line[data-bld-insert-side="before"] .bld-insert-btn',
    );
    await section.hover();
    await expect(beforeInsert).toHaveCSS("opacity", "1");
    await beforeInsert.click();
    await addButton.click();
    await expect(frame.getByText("SavedBefore")).toHaveCount(1);
    const beforeState = await customIndexes();
    expect(beforeState.indexes[0]).toBe(0);
    expect(beforeState.indexes.length).toBe(baseline.indexes.length + 1);

    // After position: the new saved section is last.
    const afterInsert = section.locator(
      '.bld-insert-line[data-bld-insert-side="after"] .bld-insert-btn',
    );
    await section.hover();
    await expect(afterInsert).toHaveCSS("opacity", "1");
    await afterInsert.click();
    await addButton.click();
    await expect(frame.getByText("SavedBefore")).toHaveCount(2);
    const afterState = await customIndexes();
    expect(afterState.indexes[afterState.indexes.length - 1]).toBe(
      afterState.total - 1,
    );
    expect(afterState.indexes.length).toBe(baseline.indexes.length + 2);
  });

  test("a saved section with a forbidden nested block is rejected", async ({
    page,
  }) => {
    await page.addInitScript(
      ([key, entry]) => {
        window.localStorage.setItem(key, JSON.stringify([entry]));
      },
      [
        MY_BLOCKS_KEY,
        {
          id: "my-fixture-forbidden",
          name: "Fixture incompatible",
          savedAt: 1,
          json: {
            tagName: "div",
            attributes: { "data-bld-block-id": "smm-text" },
            components: [
              {
                tagName: "div",
                // Registered block, but its policy allows it on Services
                // only - a recursive insertion onto the dashboard must fail.
                attributes: { "data-bld-block-id": "template-services-grid" },
                content: "forbidden",
              },
            ],
          },
        },
      ],
    );
    await openBuilder(page);
    const before = await customRootCount(page);

    await page
      .locator('#bldMyBlocksGrid [data-my-block="my-fixture-forbidden"]')
      .click();

    await expect(
      page.locator("#toastWrap").getByText("not compatible with this page"),
    ).toBeVisible();
    await page.waitForTimeout(500);
    expect(await customRootCount(page)).toBe(before);
    await expect(
      page.frameLocator("iframe.gjs-frame").getByText("forbidden"),
    ).toHaveCount(0);
  });

  test("a rejected Makeover template preserves the prior layout", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    // Prior custom content exists.
    await blockCard(page, "hero-section").click();
    await expect(
      frame.locator('[data-bld-block-id="hero-section"]'),
    ).toHaveCount(1, { timeout: 8000 });
    await page.waitForTimeout(300);

    // Register a fixture template whose content carries a block that this
    // page may not use, then select it directly.
    await page.evaluate(() => {
      window._builder.BlockManager.add("fixture-incompatible-template", {
        label: "Fixture incompatible",
        content: {
          tagName: "div",
          attributes: { "data-bld-block-id": "template-services-grid" },
          content: "incompatible template",
        },
      });
    });

    await page.locator("#tbMakeoverMenu").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.evaluate(() => {
      const select = document.getElementById("bldMakeoverTemplate");
      const option = document.createElement("option");
      option.value = "fixture-incompatible-template";
      option.text = "Fixture incompatible";
      select.appendChild(option);
      select.value = "fixture-incompatible-template";
    });
    await page.locator('[data-easy-step-goto="4"]').click();
    await page.locator("#bldMakeoverApply").click();

    // Rejected: warn toast, no replacement happened.
    await expect(
      page.locator("#toastWrap").getByText("not compatible with this page"),
    ).toBeVisible();
    await expect(
      frame.locator('[data-bld-block-id="hero-section"]'),
    ).toHaveCount(1);
    await expect(frame.getByText("incompatible template")).toHaveCount(0);
  });

  test("a successful Makeover replaces content and one Undo restores it", async ({
    page,
  }) => {
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    // Prior content differs from the ready-made template.
    await blockCard(page, "hero-section").click();
    await expect(
      frame.locator('[data-bld-block-id="hero-section"]'),
    ).toHaveCount(1, { timeout: 8000 });
    await page.waitForTimeout(400);

    await page.locator("#tbMakeoverMenu").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator('[data-easy-step-goto="4"]').click();
    await page.selectOption("#bldMakeoverTemplate", "template-dashboard-hero");
    await page.locator('[data-easy-step-goto="4"]').click();
    await page.locator("#bldMakeoverApply").click();

    // Replace mode confirms first.
    await expect(page.locator("#bldModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldModalConfirm").click();

    // The prior custom root is replaced by the template's content.
    await expect(
      frame.locator('[data-bld-block-id="hero-section"]'),
    ).toHaveCount(0, { timeout: 8000 });
    await expect
      .poll(async () =>
        page.evaluate(() => {
          const wrapper = window._builder.DomComponents.getWrapper();
          return wrapper.find('[data-bld-label="Dashboard Hero"]').length;
        }),
      )
      .toBeGreaterThan(0);
    await expect(
      page.locator("#toastWrap").getByText("Ready-made page applied"),
    ).toBeVisible();

    // One Undo restores the previous content.
    await page.locator("#tbUndo").click();
    await expect(
      frame.locator('[data-bld-block-id="hero-section"]'),
    ).toHaveCount(1, { timeout: 8000 });
    await expect
      .poll(async () =>
        page.evaluate(() => {
          const wrapper = window._builder.DomComponents.getWrapper();
          return wrapper.find('[data-bld-label="Dashboard Hero"]').length;
        }),
      )
      .toBe(0);
  });

  test("a makeover brand candidate survives opening Brand until discarded", async ({
    page,
  }) => {
    await openBuilder(page);

    // Capture the saved server value.
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
    const serverPrimary = await page.locator("#cssPrimary").inputValue();
    await page.locator("#bldColorCancel").click();

    // Apply a Makeover palette (cyan). This is a candidate only; nothing is
    // saved or published from the wizard.
    await page.locator("#tbMakeoverMenu").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator('[data-easy-step-goto="2"]').click();
    await page.locator('.bld-palette-card:has(input[value="cyan"])').click();
    await page.locator('[data-easy-step-goto="4"]').click();
    await page.locator("#bldMakeoverApply").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute(
      "aria-hidden",
      "true",
    );

    // Opening Brand shows the candidate, not the saved server value.
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
    await expect(page.locator("#cssPrimary")).toHaveValue("#06b6d4");

    // Discard explicitly (Cancel means "Discard colour changes").
    await page.locator("#bldColorCancel").click();
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
    await expect(page.locator("#cssPrimary")).toHaveValue(serverPrimary);
    await page.locator("#bldColorCancel").click();
  });

  test("category accessibility follows open state and filtering", async ({
    page,
  }) => {
    await openBuilder(page);
    const host = page.locator("#blocksContainer");
    const heroTitle = host.locator(
      '.gjs-block-category[data-library-group="hero"] .gjs-title',
    );
    const basicsTitle = host.locator(
      '.gjs-block-category[data-library-group="basics"] .gjs-title',
    );
    const basicsCard = host.locator('.gjs-block[data-id="smm-text"]');

    // Open categories expose their cards to the keyboard.
    await expect(heroTitle).toHaveAttribute("aria-expanded", "true");
    await expect(blockCard(page, "hero-section")).toHaveAttribute(
      "tabindex",
      "0",
    );

    // Closed categories hide their cards from the keyboard.
    await expect(basicsTitle).toHaveAttribute("aria-expanded", "false");
    await expect(basicsCard).toHaveAttribute("tabindex", "-1");
    const inert = await host
      .locator('.gjs-block-category[data-library-group="basics"]')
      .evaluate((categoryEl) => {
        const card = categoryEl.querySelector(".gjs-block");
        const content = categoryEl.querySelector(".gjs-blocks-c");
        const container =
          content ||
          (card && card.parentElement.closest(".gjs-blocks-c")) ||
          (card ? card.parentElement : null);
        return container ? container.inert : "missing";
      });
    expect(inert).toBe(true);

    // Opening a category updates the state for its cards.
    await basicsTitle.click();
    await expect(basicsTitle).toHaveAttribute("aria-expanded", "true");
    await expect(basicsCard).toHaveAttribute("tabindex", "0");

    // Search filtering refreshes the tabindex policy for visible cards;
    // hidden cards leave the keyboard order even while the category state
    // itself is unchanged.
    await page.locator("#blockSearch").fill("picture");
    await expect(blockCard(page, "smm-image")).toBeVisible();
    await expect(host.locator('.gjs-block[data-id="smm-image"]')).toHaveAttribute(
      "tabindex",
      "0",
    );
    await expect(blockCard(page, "hero-section")).toHaveAttribute(
      "tabindex",
      "-1",
    );
    await page.locator("#blockSearch").fill("");
  });
});

test.describe.serial("Viewport geometry (audit Step 30)", () => {
  async function frameGeometry(page) {
    const handle = await page.locator("iframe.gjs-frame").elementHandle();
    const frame = await handle.contentFrame();
    return frame.evaluate(() => ({
      innerWidth: window.innerWidth || document.documentElement.clientWidth,
      innerHeight: window.innerHeight || document.documentElement.clientHeight,
    }));
  }

  async function frameStyles(page) {
    return page.locator("iframe.gjs-frame").evaluate((el) => ({
      width: el.style.width,
      height: el.style.height,
      transform: el.style.transform,
      transformOrigin: el.style.transformOrigin,
    }));
  }

  test("landscape reflows upright without any rotation", async ({ page }) => {
    // The builder shell itself needs a >=640px window (below that it shows a
    // "larger screen is needed" notice); the phone/landscape geometry is the
    // CANVAS device, not the browser window.
    await page.setViewportSize({ width: 1000, height: 800 });
    await openBuilder(page);

    // Device controls may be hidden at narrow widths; activating them through
    // the DOM fires the same handlers as a real click.
    await page.evaluate(() => {
      document
        .querySelector('.tb-device[data-device="Mobile"]')
        .click();
    });
    await page.evaluate(() => {
      document.getElementById("tbRotateDevice").click();
    });
    await expect(page.locator("#tbRotateDevice")).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    await page.waitForTimeout(700);

    // The iframe's CSS box is the landscape logical viewport itself.
    const styles = await frameStyles(page);
    expect(styles.width).toBe("667px");
    expect(styles.height).toBe("375px");

    // The canvas document really reflowed to those logical dimensions.
    await expect
      .poll(async () => (await frameGeometry(page)).innerWidth, {
        timeout: 10000,
      })
      .toBe(667);
    const geometry = await frameGeometry(page);
    expect(geometry.innerHeight).toBe(375);

    // Upright: scale only, never a rotate transform.
    expect(styles.transform).toContain("scale(");
    expect(styles.transform).not.toContain("rotate");
  });

  test("toolbar stays clamped inside the canvas at fitted zoom levels", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 900, height: 900 });
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    const canvasBox = async () =>
      page.locator(".builder-canvas").boundingBox();
    const toolbar = page.locator("#bldFloatingToolbar");

    // The logical Desktop viewport remains 1280px at this narrow editor width.
    await expect(page.locator('.tb-device[data-device="Mobile"]')).toHaveAttribute("aria-pressed", "true");
    await page.locator('.tb-device[data-device="Desktop"]').click();
    await expect.poll(() => frame.locator("body").evaluate((body) =>
      body.ownerDocument.defaultView.innerWidth,
    )).toBe(1280);
    await expect(page.locator("#tbRotateDevice")).toBeHidden();
    await frame.locator('[data-bld-node="dashboard.profile-title"]').click();
    await expect(toolbar).toBeVisible();
    let box = await toolbar.boundingBox();
    let canvas = await canvasBox();
    expect(box.x).toBeGreaterThanOrEqual(canvas.x - 1);
    expect(box.x + box.width).toBeLessThanOrEqual(canvas.x + canvas.width + 1);

    // Fitted (<100%) mobile zoom: zoom crumb reports the applied scale and
    // the toolbar remains fully inside the visible canvas.
    await page.locator('.tb-device[data-device="Mobile"]').click();
    await expect(page.locator("#tbRotateDevice")).toBeVisible();
    const zoomText = await page.locator("#crumbZoom").textContent();
    const zoom = parseInt(zoomText || "100", 10);
    expect(zoom).toBeLessThanOrEqual(100);
    await page.waitForTimeout(600);

    await frame.locator('[data-bld-node="dashboard.profile-title"]').click();
    await expect(toolbar).toBeVisible();
    box = await toolbar.boundingBox();
    canvas = await canvasBox();
    expect(box.x).toBeGreaterThanOrEqual(canvas.x - 1);
    expect(box.x + box.width).toBeLessThanOrEqual(canvas.x + canvas.width + 1);
    expect(box.y).toBeGreaterThanOrEqual(canvas.y - 1);
    expect(box.y + box.height).toBeLessThanOrEqual(
      canvas.y + canvas.height + 1,
    );
  });

  test("inspector overlay keeps usable widths at 900/1280/1440", async ({
    page,
  }) => {
    await openBuilder(page);

    async function panelMetrics() {
      return page.locator(".builder-panel--right").evaluate((el) => {
        const style = window.getComputedStyle(el);
        return {
          width: Math.round(el.getBoundingClientRect().width),
          position: style.position,
          cssWidth: style.width,
        };
      });
    }

    // 1440: docked panel.
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.waitForTimeout(400);
    let metrics = await panelMetrics();
    expect(metrics.position).not.toBe("absolute");
    expect(metrics.width).toBeGreaterThanOrEqual(240);

    // 1280 and 900: overlay mode, clamped to min(320, viewport - 72).
    for (const width of [1280, 900]) {
      await page.setViewportSize({ width, height: 900 });
      await page.waitForTimeout(400);
      // Empty panels collapse when crossing responsive breakpoints. Open
      // the inspector explicitly to measure its usable overlay width.
      if (await page.locator(".builder-panel--right").isHidden()) {
        await page.locator("#tbToggleInspector").click();
      }
      metrics = await panelMetrics();
      expect(metrics.position).toBe("absolute");
      expect(metrics.width).toBeLessThanOrEqual(
        Math.min(320, width - 72),
      );
      expect(metrics.width).toBeGreaterThanOrEqual(200);
    }

    // The panel can be hidden on small screens and then must not intercept
    // pointer events.
    await page.locator("#tbToggleInspector").click();
    await expect(page.locator(".builder-panel--right")).toBeHidden();
    const collapsed = await page.evaluate(() => ({
      bodyClass: document.body.classList.contains("right-panel-collapsed"),
      display: window.getComputedStyle(
        document.querySelector(".builder-panel--right"),
      ).display,
    }));
    expect(collapsed.bodyClass).toBe(true);
    expect(collapsed.display).toBe("none");

    // The canvas remains visible with the panel closed.
    const canvas = await page.locator(".builder-canvas").boundingBox();
    expect(canvas.width).toBeGreaterThan(400);
  });
});
