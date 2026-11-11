import { test, expect } from "@playwright/test";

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
