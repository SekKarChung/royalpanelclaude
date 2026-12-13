import { test, expect, devices } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the isolated fixture state");

const BASE = "/admin/appearance/themes/Perfect/builder";
const PAGE_URL = BASE + "?page=dashboard&debug=1";

async function mockSaves(page) {
  await page.route(/\/builder\/save\?page=/, async (route) => {
    const slug = new globalThis.URL(route.request().url()).searchParams.get("page");
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, page: slug, checksum: "easy-test" }),
    });
  });
}

async function open(page, url = PAGE_URL) {
  await page.goto(url);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

// Use touch and the usable screen sizes of each phone, including the shorter
// landscape viewport. Native keyboard and safe-area checks still need hardware.
for (const model of ["iPhone SE", "iPhone 15 Pro"]) {
  test.describe(model + " viewport", () => {
    const portrait = devices[model].viewport;
    test.use({ viewport: portrait, hasTouch: true });

    test("phone rotation keeps editing and section previews accessible", async ({ page }) => {
      await mockSaves(page);
      await open(page);
      const frame = page.locator("iframe.gjs-frame");
      const heading = frame.contentFrame().locator('[data-bld-node="dashboard.profile-title"]');
      await heading.tap();
      const input = page.locator("#friendlyInspector textarea[data-fi-action='content']");
      await input.fill("Heading after rotation");
      await expect(heading).toContainText("Heading after rotation");
      await page.setViewportSize(devices[model + " landscape"].viewport);
      await expect(input).toHaveValue("Heading after rotation");
      await page.locator("#bldInspectorClose").tap();
      await expect.poll(async () => (await frame.boundingBox()).width).toBeGreaterThan(300);
      await expect(page.locator("#tbMoreToggle")).toBeInViewport({ ratio: 0.95 });
      await page.locator('[data-rail-tab="add"]').tap();
      await page.locator('[data-preview-block="hero-section"]').first().tap();
      await expect(page.locator("#bldSectionPreviewModal")).toBeVisible();
      await page.locator("#bldSectionPreviewClose").tap();
      await page.locator('[data-rail-tab="brand"]').tap();
      await expect(page.locator("#bldColorApply")).toBeInViewport({ ratio: 0.95 });
      await page.locator("#bldColorDrawerClose").tap();
      await page.setViewportSize(portrait);
      await expect(heading).toContainText("Heading after rotation");
      await expect.poll(async () => (await frame.boundingBox()).width).toBeGreaterThan(portrait.width - 45);
      await expect(page.locator("#tbSave")).toBeInViewport({ ratio: 0.95 });
    });
  });
}

test.describe("Perfect Easy Studio", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("uses a single top row and moves secondary controls", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await expect(page.locator("body")).toHaveClass(/bld-easy/);
    const height = await page.locator(".builder-topbar")
      .evaluate((node) => node.getBoundingClientRect().height);
    expect(height).toBeLessThanOrEqual(72);
    await expect(page.locator("#builderRail #tbModeToggle")).toBeVisible();
    await expect(page.locator(".canvas-footer #bldSampleNote")).toContainText("sample customer data");
    await expect(page.locator("#tbBack span")).toHaveText("Exit");
    await expect(page.locator("#tbThemeToggle")).toBeHidden();
  });

  test("page button shows the page and opens Pages", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const button = page.locator("#bldEasyPageButton");
    await expect(button).toBeVisible();
    await expect(page.locator("#bldEasyPageName")).not.toHaveText("Page");
    await button.click();
    await expect(page.locator("#bldPageNavigator")).toBeVisible();
    await expect(page.locator("#bldPageSearch")).toBeVisible();
  });

  test("ready-made questions appear one at a time", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator('#builderRail [data-rail-tab="add"]').click();
    if (!(await page.locator("#tbMakeoverMenu").isVisible())) {
      await page.locator("#tbToggleBlocks").click();
    }
    await page.locator("#tbMakeoverMenu").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute("aria-hidden", "false");
    const steps = page.locator("#bldMakeoverModal .bld-makeover-step");
    await expect(steps.nth(0)).toBeVisible();
    await expect(steps.nth(1)).toBeHidden();
    await expect(page.locator("#bldMakeoverApply")).toBeHidden();
    await page.locator("#bldMakeoverModal .tb-btn--primary", { hasText: "Next" }).click();
    await expect(steps.nth(1)).toBeVisible();
    await page.locator('[data-easy-step-goto="4"]').click();
    await expect(page.locator("#bldMakeoverApply")).toBeVisible();
    await page.locator("#bldMakeoverCancel").click();
    await expect(page.locator("#bldMakeoverModal")).toHaveAttribute("aria-hidden", "true");
  });

  test("site style shows logo first and removes the old live button", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
    const order = await page.evaluate(() => ({
      logo: document.querySelector("#bldLogoInput").closest(".bld-brand-section").getBoundingClientRect().top,
      presets: document.querySelector("#bldColorPresets").getBoundingClientRect().top,
    }));
    expect(order.logo).toBeLessThan(order.presets);
    await expect(page.locator("#bldColorPublish")).toBeHidden();
    await expect(page.locator("#bldColorApply")).toHaveText("Save site style privately");
    await page.locator("#bldColorCancel").click();
  });

  test("site style restores private images and keeps preset controls in sync", async ({ page }) => {
    await page.route("**/builder/theme-settings-load", route => route.fulfill({ json: {
      success: true, status: "draft", checksum: "a".repeat(64), has_unpublished_changes: true,
      color_vars: {}, branding: { logo: "live.png", favicon: "icon.png" },
      branding_draft: { logo: "private.png", favicon: null },
    } }));
    await open(page, BASE + "?page=header");
    const headerLogo = page.frameLocator("iframe.gjs-frame")
      .locator('[data-bld-node="header.logo"] img, [data-bld-node="header.public-logo"] img').first();
    await expect(headerLogo).toHaveAttribute("src", /private\.png$/);
    await page.locator('[data-rail-tab="brand"]').click();
    await expect(page.locator("#bldLogoPreview")).toHaveAttribute("src", /private\.png$/);
    await expect(page.locator("#bldFaviconPreview")).toHaveAttribute("src", /icon\.png$/);
    const ocean = page.locator('[data-preset="ocean"]');
    await ocean.click();
    await expect(ocean).toHaveAttribute("aria-pressed", "true");
    await expect(page.locator("#bldLookMain")).toHaveValue("#06b6d4");
    await expect(page.locator("#bldLookAccent")).toHaveValue("#8b5cf6");
    await page.locator(".bld-look-advanced summary").click();
    await page.locator("#cssPrimary").fill("#123456");
    await expect(page.locator("#bldLookMain")).toHaveValue("#123456");
    await expect(ocean).toHaveAttribute("aria-pressed", "false");
    await page.locator("#cssBg").fill("#ffffff");
    await page.locator("#cssSurface").fill("#ffffff");
    await page.locator("#cssText").fill("#eeeeee");
    await page.locator("#bldLookFix").click();
    await expect(page.locator("#bldColorReadability")).toContainText("Text contrast passes");
    await expect(page.locator("#cssText")).toHaveValue("#000000");
  });

  test("a published-only site style can start a new draft without a conflict", async ({ page }) => {
    await page.route("**/builder/theme-settings-load", route => route.fulfill({ json: {
      success: true, status: "published", checksum: "b".repeat(64), color_vars: {},
      has_unpublished_changes: false,
    } }));
    await page.route("**/builder/pages-status**", route => route.fulfill({ json: { success: true, pages: {} } }));
    let saved;
    await page.route("**/builder/theme-settings-save", route => {
      saved = route.request().postDataJSON();
      return route.fulfill({ json: { success: true, draft_checksum: "c".repeat(64), has_unpublished_changes: false } });
    });
    await open(page);
    await page.locator('[data-rail-tab="brand"]').click();
    await page.locator("#bldColorApply").click();
    await expect(page.locator("#bldColorDrawer")).toBeHidden();
    expect(saved.expected_checksum).toBeNull();
    await expect(page.locator("#tbPublishCount")).toBeHidden();
  });

  test("the toolbar never overflows at supported widths", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    for (const width of [640, 720, 900, 1024, 1180, 1280, 1440, 1600]) {
      await page.setViewportSize({ width, height: 820 });
      await expect(page.locator("#tbPublish")).toBeVisible();
      const metrics = await page.evaluate(() => {
        const bar = document.querySelector(".builder-topbar");
        const foot = document.querySelector(".canvas-footer");
        return {
          bar: bar.scrollWidth - bar.clientWidth,
          foot: foot.scrollWidth - foot.clientWidth,
          doc: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        };
      });
      expect(metrics.bar, "top bar at " + width).toBeLessThanOrEqual(1);
      expect(metrics.foot, "footer at " + width).toBeLessThanOrEqual(1);
      expect(metrics.doc, "document at " + width).toBeLessThanOrEqual(1);
    }
  });

  test("home palette saves privately and updates the next step without leaving home", async ({ page }) => {
    const saves = [];
    await page.route("**/builder/pages-status**", route => route.fulfill({ json: { success: true, pages: {} } }));
    await page.route("**/builder/theme-settings-load", route => route.fulfill({ json: {
      success: true, status: null, color_vars: {}, style_revision: "first",
    } }));
    await page.route("**/builder/theme-settings-save", route => {
      saves.push(route.request().postDataJSON());
      return route.fulfill({ json: {
        success: true, draft_checksum: "b".repeat(64), style_revision: "second", has_unpublished_changes: true,
      } });
    });
    await open(page, BASE);
    const kit = page.locator("#bldWizard [data-kit=ocean]");
    await kit.click();
    await expect(kit).toHaveAttribute("aria-pressed", "true");
    await expect(page.locator("#bldHomeStatus")).toHaveAttribute("data-state", "draft");
    await expect(page.locator("#bldHomeStatusText")).toContainText("Saved privately");
    await expect(page.locator("#bldHomeNextBtn")).toHaveAttribute("data-goal", "publish");
    expect(saves).toHaveLength(1);
    expect(saves[0].expected_style_revision).toBe("first");
    expect(saves[0].color_vars["--smm-primary"]).toBe("#06b6d4");
    for (const width of [1440, 1024, 900, 720, 640]) {
      await page.setViewportSize({ width, height: 820 });
      const overflow = await page.locator("#bldStudioHome").evaluate(node => node.scrollWidth - node.clientWidth);
      expect(overflow, "home overflow at " + width).toBeLessThanOrEqual(1);
    }
    await page.locator("#bldHomeContinue").click();
    await expect(page.locator("#bldStudioHome")).toBeHidden();
    await expect(page.locator("#bldEasyPageButton")).toBeFocused();
  });

  test("site style survives closing and switching pages until explicitly cancelled", async ({ page }) => {
    await page.route("**/builder/theme-settings-load", route => route.fulfill({ json: {
      success: true, status: null, color_vars: {}, has_unpublished_changes: false,
    } }));
    await open(page);
    const style = page.locator('[data-rail-tab="brand"]');
    await style.click();
    await expect(page.locator("#bldColorRevert")).toBeHidden();
    await page.locator('[data-preset="ocean"]').click();
    await page.locator('[data-pair="elegant"]').click();
    await page.keyboard.press("Escape");
    await expect(page.locator("#bldColorDrawer")).toBeHidden();
    await page.locator("#bldEasyPageButton").click();
    await page.locator('#bldPageList [data-page="orders"]').click();
    await expect(page.locator("#bldEasyPageName")).toHaveText("Orders");
    await expect(page.locator("#bldSaveSummary")).toHaveText("Site style not saved yet");
    await style.click();
    await expect(page.locator("#bldLookMain")).toHaveValue("#06b6d4");
    await expect(page.locator('[data-pair="elegant"]')).toHaveAttribute("aria-pressed", "true");
    await page.locator("#bldColorCancel").click();
    await expect(page.locator("#bldSaveSummary")).not.toHaveText("Site style not saved yet");
    await style.click();
    await expect(page.locator("#bldLookMain")).toHaveValue("#ffd700");
    await expect(page.locator('[data-pair="elegant"]')).toHaveAttribute("aria-pressed", "false");
  });

  test("discarding site style requires confirmation and sends the reviewed revision", async ({ page }) => {
    const checksum = "a".repeat(64);
    const requests = [];
    await page.route("**/builder/theme-settings-load", route => route.fulfill({ json: {
      success: true, status: "draft", checksum, style_revision: "saved", has_unpublished_changes: true,
      color_vars: { "--smm-primary": "#123456" },
    } }));
    await page.route("**/builder/theme-settings-revert", route => {
      requests.push(route.request().postDataJSON());
      return route.fulfill({ json: { success: true, data: { color_vars: {} }, style_revision: "reset" } });
    });
    await open(page);
    await page.locator('[data-rail-tab="brand"]').click();
    const discard = page.locator("#bldColorRevert");
    await discard.click();
    await expect(page.locator("#bldModalCancel")).toBeFocused();
    await page.keyboard.press("Escape");
    expect(requests).toHaveLength(0);
    await expect(page.locator("#bldLookMain")).toHaveValue("#123456");
    await discard.click();
    await page.locator("#bldModalConfirm").click();
    await expect(page.locator("#bldColorDrawer")).toBeHidden();
    expect(requests).toEqual([{ expected_checksum: checksum, expected_style_revision: "saved" }]);
    await page.locator('[data-rail-tab="brand"]').click();
    await expect(discard).toBeHidden();
    await expect(page.locator("#bldLookMain")).toHaveValue("#ffd700");
  });

  test("phone editing keeps the canvas and touch controls available", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page);
    for (const width of [320, 375, 430, 639]) {
      await page.setViewportSize({ width, height: 844 });
      await expect(page.locator(".builder-shell")).toBeVisible();
      await expect(page.locator(".bld-too-small")).toBeHidden();
      await expect(page.locator("#tbMoreToggle")).toBeInViewport({ ratio: 0.95 });
      await expect(page.locator("#tbPublish")).toBeInViewport({ ratio: 0.95 });
    }
    await page.locator('[data-rail-tab="add"]').click();
    await expect(page.locator("#blockSearch")).toBeVisible();
    await page.locator("#bldPhoneEdit").click();
    await expect(page.locator("#bldInspectorClose")).toBeVisible();
    await expect(page.locator("#blockSearch")).toBeHidden();
    await page.locator("#bldInspectorClose").click();
    await page.locator("#tbMoreToggle").click();
    await expect(page.locator("#tbPreviewTab")).toBeVisible();
  });

  test("Escape closes the menu and never leaves the editor", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator("#tbMoreToggle").click();
    await expect(page.locator("#tbMoreMenu")).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(page.locator("#tbMoreMenu")).toBeHidden();
    await page.keyboard.press("Escape");
    await page.waitForTimeout(300);
    await expect(page).toHaveURL(/\/builder/);
    await expect(page.locator("#builderShell")).toBeVisible();
  });

  test("the preview fills the canvas and phone view is centred", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const measure = () => page.evaluate(() => {
      const f = document.querySelector("iframe.gjs-frame").getBoundingClientRect();
      const h = document.getElementById("gjs-editor").getBoundingClientRect();
      return { gap: h.bottom - f.bottom, centre: Math.abs((f.left + f.right) / 2 - (h.left + h.right) / 2) };
    });
    await page.locator('.tb-device[data-device="Desktop"]').click();
    await page.waitForTimeout(400);
    expect((await measure()).gap).toBeLessThanOrEqual(48);
    await page.locator('.tb-device[data-device="Mobile"]').click();
    await page.waitForTimeout(400);
    expect((await measure()).centre).toBeLessThanOrEqual(16);
  });

  test("the opt-out keeps the previous guided workspace", async ({ page }) => {
    await mockSaves(page);
    await open(page, PAGE_URL + "&studio=guided");
    await expect(page.locator("body")).not.toHaveClass(/bld-easy/);
    await expect(page.locator("#builderShell")).toHaveClass(/bld-guided/);
    await expect(page.locator("#bldEasyPageButton")).toHaveCount(0);
    await expect(page.locator("#tbSave")).toContainText("Save page privately");
  });
});
