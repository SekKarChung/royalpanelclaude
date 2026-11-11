import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BUILDER_URL =
  "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";
const LEGACY_GUIDE_URL = BUILDER_URL + "&designer=classic";

// Discard any unsaved draft of the dashboard page before each test, so one test
// cannot leave changes that change the next test. Uses the builder's own
// "Revert to published version" action; does nothing when there is no draft.
test.beforeEach(async ({ page }) => {
  await page.goto("/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1");
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator("#tbMoreToggle").click();
  const revert = page.locator("#tbRevert");
  if (await revert.isEnabled().catch(() => false)) {
    await revert.click();
    await page.locator("#bldModalConfirm").click();
    await expect(page.locator("#canvasLoader")).toBeHidden();
  }
});

test.describe.serial("Builder UI/UX redesign smoke", () => {
  test("first-run guide returns until the user chooses how to start", async ({
    page,
  }) => {
    await page.goto(LEGACY_GUIDE_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await page.evaluate(() => {
      localStorage.removeItem("royalpanel.builder.welcome.v1");
    });
    await page.reload();

    const welcome = page.locator("#bldWelcomeModal");
    await expect(welcome).toHaveAttribute("aria-hidden", "false");
    expect(
      await page.evaluate(() =>
        localStorage.getItem("royalpanel.builder.welcome.v1"),
      ),
    ).toBeNull();

    // Dismissing a guide that was never acknowledged must not hide it forever.
    await page.keyboard.press("Escape");
    await expect(welcome).toHaveAttribute("aria-hidden", "true");
    await page.reload();
    await expect(welcome).toHaveAttribute("aria-hidden", "false");

    await page.locator("#bldWelcomeStart").click();
    await expect(welcome).toHaveAttribute("aria-hidden", "true");
    expect(
      await page.evaluate(() =>
        localStorage.getItem("royalpanel.builder.welcome.v1"),
      ),
    ).toBe("1");
    await page.reload();
    await expect(welcome).toHaveAttribute("aria-hidden", "true");
  });

  test("choosing the guided tour remembers the first-run choice", async ({
    page,
  }) => {
    await page.goto(LEGACY_GUIDE_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await page.evaluate(() => {
      localStorage.removeItem("royalpanel.builder.welcome.v1");
    });
    await page.reload();

    const welcome = page.locator("#bldWelcomeModal");
    await expect(welcome).toHaveAttribute("aria-hidden", "false");
    await page.locator("#bldWelcomeTour").click();
    await expect(welcome).toHaveAttribute("aria-hidden", "true");
    await expect(page.locator("#bldSpotlight")).toBeVisible();
    expect(
      await page.evaluate(() =>
        localStorage.getItem("royalpanel.builder.welcome.v1"),
      ),
    ).toBe("1");

    await page.locator("#bldSpotlightSkip").click();
    await expect(page.locator("#bldSpotlight")).toBeHidden();
    await page.reload();
    await expect(welcome).toHaveAttribute("aria-hidden", "true");
  });

  test("plain-language chrome: rail, mode pill, checklist, help drawer", async ({
    page,
  }) => {
    await page.goto(LEGACY_GUIDE_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();

    // Five labelled rail destinations, Add is the default.
    await expect(page.locator("#builderRail .rail-btn")).toHaveCount(5);
    await expect(
      page.locator('#builderRail [data-rail-tab="add"]'),
    ).toHaveClass(/is-active/);

    // Simple mode is the default; Pro tools is opt-in and reversible.
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
    await page.locator("#tbModeToggle").click();
    await expect(page.locator("#tbModeLabel")).toHaveText("Pro tools");
    await expect(page.locator("body")).toHaveClass(/bld-mode-pro/);
    await page.locator("#tbModeToggle").click();
    await expect(page.locator("body")).toHaveClass(/bld-mode-simple/);

    // Getting-started checklist is visible and collapsible. Round 3 / F6:
    // it starts minimized (the rail ring replaced the permanent panel).
    await expect(page.locator("#bldChecklist")).toBeVisible();
    await expect(page.locator("#bldChecklist")).toHaveClass(/is-minimized/);
    await page.locator("#bldChecklistToggle").click();
    await expect(page.locator("#bldChecklist")).not.toHaveClass(/is-minimized/);
    await page.locator("#bldChecklistToggle").click();
    await expect(page.locator("#bldChecklist")).toHaveClass(/is-minimized/);

    // Help drawer opens from the rail, answers search, and reopens the tour.
    await page.locator('#builderRail [data-rail-tab="help"]').click();
    await expect(page.locator("#bldHelpDrawer")).toHaveClass(/is-open/);
    await page.locator("#bldHelpSearch").fill("colours");
    await expect(
      page.getByText("How do I change my colours?"),
    ).toBeVisible();
    await page.locator("#bldHelpClose").click();
    await expect(page.locator("#bldHelpDrawer")).not.toHaveClass(/is-open/);
  });

  test("canvas insert lines, ghost outlines and go-live review", async ({
    page,
  }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();
    const frame = page.frameLocator("iframe.gjs-frame");

    // "+ Add section here" lines exist between areas.
    await expect(frame.locator(".bld-insert-btn").first()).toHaveCount(1);

    // Clicking a line selects the area and focuses the Add search.
    const firstInsert = frame.locator(".bld-insert-btn").first();
    await firstInsert.locator("xpath=../..").hover();
    await expect(firstInsert).toHaveCSS("opacity", "1");
    await firstInsert.click();
    await expect(page.locator("#blockSearch")).toBeFocused();

    // Phone preview keeps hidden items as dashed ghosts, still selectable.
    await page.locator('.tb-device[data-device="Mobile"]').click();
    await expect(frame.locator("body")).toHaveClass(/bld-device-mobile/);

    // Go live always shows the review screen before publishing.
    await page.locator("#tbPublish").click();
    await expect(page.locator("#bldGoLiveModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await expect(page.locator("#bldGoLivePage")).not.toBeEmpty();
    await page.locator("#bldGoLiveCancel").click();
    await expect(page.locator("#bldGoLiveModal")).toHaveAttribute(
      "aria-hidden",
      "true",
    );
  });

  test("brand drawer presets update the preview and readability check", async ({
    page,
  }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();

    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
    await expect(page.locator("#bldColorPresets .bld-color-preset")).toHaveCount(
      10,
    );

    await page.locator('#bldColorPresets [data-preset="ocean"]').click();
    await expect(page.locator("#cssPrimary")).toHaveValue("#06b6d4");
    await expect(page.locator("#bldColorReadability")).not.toBeEmpty();

    await page.locator("#bldColorCancel").click();
    await expect(page.locator("#bldColorDrawer")).not.toHaveClass(/is-open/);
  });

  test("friendly edit panel: tabs, presets and link picker", async ({
    page,
  }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await page.locator('.tb-device[data-device="Desktop"]').click();
    const frame = page.frameLocator("iframe.gjs-frame");

    // Collapse the floating checklist so it cannot cover the canvas centre.
    const checklist = page.locator("#bldChecklist");
    const minimized = await checklist.evaluate((el) =>
      el.classList.contains("is-minimized"),
    );
    if (!minimized) {
      await page.locator("#bldChecklistToggle").click();
    }

    // Establish the fixture section this test needs, so it does not depend
    // on a pre-existing custom heading in the staging draft.
    await page
      .locator('#blocksContainer .gjs-block[data-id="hero-section"]')
      .click();

    // The add centres the new section with a smooth scroll; let it settle
    // so the heading click cannot race the animation.
    await page.waitForTimeout(700);

    const heroRoots = frame.locator(
      '[data-bld-origin="custom"][data-bld-block-id="hero-section"]',
    );
    await heroRoots.last().click({ position: { x: 4, y: 4 } });
    await expect(page.locator("#friendlyInspector")).toBeVisible();

    // A section has Design and Settings tabs; text fields are covered by
    // the direct-editing tests, which select actual text components.
    await expect(page.locator("#friendlyInspector .fi-tab")).toHaveCount(2);
    await page.locator('[data-fi-tab-btn="design"]').click();
    await expect(
      page.locator('[data-fi-group="spacing"] .fi-preset-pill').first(),
    ).toBeVisible();
    await expect(
      page.getByRole("button", { name: "Comfortable" }).first(),
    ).toBeVisible();

    // Cleanup: remove the fixture section and save the restored draft.
    const countBeforeDelete = await heroRoots.count();

    await heroRoots.last().click({ position: { x: 4, y: 4 } });
    page.once("dialog", (dialog) => dialog.accept());
    await page.locator("#ftDelete").click();

    const confirmButton = page.locator("#bldModalConfirm");
    if (await confirmButton.isVisible().catch(() => false)) {
      await confirmButton.click();
    }

    await expect(heroRoots).toHaveCount(countBeforeDelete - 1);

    const restoreSave = page.waitForResponse(
      (response) =>
        response.url().includes("/builder/save?page=dashboard") &&
        response.request().method() === "POST",
    );
    await page.locator("#tbSave").click();
    expect((await restoreSave).status()).toBe(200);
  });
});

test.describe.serial("Visual section library", () => {
  test("previews, basic tools, search, and policy changes", async ({ page }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();

    const host = page.locator("#blocksContainer");
    const hero = host.locator('.gjs-block[data-id="hero-section"]');
    const basicCategory = host.locator(
      '.gjs-block-category[data-library-group="basics"]',
    );

    await expect(hero).toBeVisible();
    await expect(hero.locator("svg.bld-section-preview")).toBeVisible();
    await expect(basicCategory.locator(".gjs-title")).toHaveAttribute(
      "aria-expanded", "false",
    );
    await expect(
      host.locator('.gjs-block[data-id="smm-text"]'),
    ).toBeHidden();

    await page.locator("#blockSearch").fill("price");
    await expect(
      host.locator('.gjs-block[data-id="template-pricing-table"]'),
    ).toBeVisible();
    await expect(hero).toBeHidden();

    await page.locator("#blockSearch").fill("picture");
    await expect(
      host.locator('.gjs-block[data-id="smm-image"]'),
    ).toBeVisible();
    await expect(basicCategory.locator(".gjs-title")).toHaveAttribute(
      "aria-expanded", "true",
    );

    await page.locator("#blockSearch").fill("");
    await expect(basicCategory.locator(".gjs-title")).toHaveAttribute(
      "aria-expanded", "false",
    );

    await page.locator("#blockSearch").fill("no-such-section-xyz");
    await expect(page.locator("#blockSearchEmpty")).toBeVisible();

    await page.locator("#blockSearch").fill("questions");
    await expect(
      host.locator('.gjs-block[data-id="faq-accordion"]'),
    ).toBeVisible();
    await expect(
      host.locator('.gjs-block[data-id="template-faq-section"]'),
    ).toBeHidden();

    await page.locator("#tbPageSelect").selectOption("faq");
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#blockSearch")).toHaveValue("questions");
    await expect(
      host.locator('.gjs-block[data-id="template-faq-section"]'),
    ).toBeVisible();
    await expect(hero).toBeHidden();

    await page.locator("#blockSearch").fill("");
    await page.locator('#bldGoalChips [data-goal="basics"]').click();
    await expect(
      host.locator('.gjs-block[data-id="smm-text"]'),
    ).toBeVisible();
    await expect(hero).toBeHidden();

    await page.locator('#bldGoalChips [data-goal="all"]').click();
    await expect(hero).toBeVisible();

    await expect(
      host.locator('.gjs-block[data-id="template-neworder-form"]'),
    ).toHaveCount(0);
  });

  test("cards fit the sidebar at supported widths", async ({ page }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();

    for (const width of [1440, 1200, 1000]) {
      await page.setViewportSize({ width, height: 900 });

      const host = page.locator("#blocksContainer");
      if (await host.isHidden()) {
        await page.locator('#builderRail [data-rail-tab="add"]').click();
      }
      await expect(host).toBeVisible();
      const dimensions = await host.evaluate((element) => ({
        clientWidth: element.clientWidth,
        scrollWidth: element.scrollWidth,
      }));

      expect(dimensions.scrollWidth).toBeLessThanOrEqual(
        dimensions.clientWidth + 1,
      );

      const bounds = await host.locator(
        '.gjs-block[data-id="hero-section"] svg',
      ).boundingBox();

      expect(bounds).not.toBeNull();
      expect(bounds.width).toBeGreaterThan(80);
      expect(Math.abs(bounds.width / bounds.height - 16 / 9))
        .toBeLessThan(0.05);
    }
  });

  test("click, keyboard, and undo insertion lifecycle", async ({ page }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();

    const frame = page.frameLocator("iframe.gjs-frame");
    const heroRoots = frame.locator(
      '[data-bld-origin="custom"][data-bld-block-id="hero-section"]',
    );
    const card = page.locator(
      '#blocksContainer .gjs-block[data-id="hero-section"]',
    );

    const previousCount = await heroRoots.count();

    await card.focus();
    await page.keyboard.press("Enter");
    await expect(heroRoots).toHaveCount(previousCount + 1);

    await page.waitForTimeout(450);
    await card.focus();
    await page.keyboard.press("Space");
    await expect(heroRoots).toHaveCount(previousCount + 2);

    await page.locator("#tbUndo").click();
    await expect(heroRoots).toHaveCount(previousCount + 1);

    await page.locator("#tbUndo").click();
    await expect(heroRoots).toHaveCount(previousCount);

    await expect(card.locator("svg.bld-section-preview")).toHaveCount(1);
  });

  test("dragging a section card inserts exactly once", async ({ page }) => {
    await page.goto(BUILDER_URL);
    await expect(page.locator("#canvasLoader")).toBeHidden();

    const frame = page.frameLocator("iframe.gjs-frame");
    const heroRoots = frame.locator(
      '[data-bld-origin="custom"][data-bld-block-id="hero-section"]',
    );
    const previousCount = await heroRoots.count();

    const card = page.locator(
      '#blocksContainer .gjs-block[data-id="hero-section"]',
    );
    // The first section's bottom edge overlaps locked base content, so use
    // the existing insert lane as the drop location (per plan fallback).
    const target = frame.locator(
      '.bld-insert-line[data-bld-insert-side="after"] .bld-insert-btn',
    ).first();
    await target.locator("xpath=../..").hover();
    await expect(target).toHaveCSS("opacity", "1");

    // Real HTML5 drag with native drag events so the drop is exercised
    // exactly like a mouse drag in the browser.
    await card.dragTo(target);

    await expect(heroRoots).toHaveCount(previousCount + 1);

    await page.waitForTimeout(400);
    await expect(heroRoots).toHaveCount(previousCount + 1);

    await page.locator("#tbUndo").click();
    await expect(heroRoots).toHaveCount(previousCount);
  });
});
