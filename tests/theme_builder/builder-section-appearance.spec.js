import { test, expect } from "@playwright/test";
import { execFileSync } from "node:child_process";

test.skip(
  !process.env.THEME_BUILDER_STORAGE_STATE ||
    !process.env.THEME_BUILDER_TEST_DSN ||
    process.env.THEME_BUILDER_MUTATION_TESTS !== "1",
  "Requires the authenticated dedicated mutation fixture",
);
const BASE = "/admin/appearance/themes/FixtureTest/builder";
const HERO = '[data-bld-block-id="hero-section"]';

test("reusable storage failure keeps the save dialog open and can be retried", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.route("**/builder/save?*", route => route.fulfill({ status: 200, contentType: "application/json", body: JSON.stringify({ success: true, checksum: "a".repeat(64) }) }));
  await page.goto(BASE + "?page=dashboard");
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('#blocksContainer [data-id="hero-section"]').click();
  await page.locator("#tbMoreToggle").click();
  await page.locator("#tbSaveMyBlock").click();
  await page.locator("#bldMyBlockName").fill("Retry saved section");
  await page.evaluate(() => {
    window._storageSetForBuilderTest = Storage.prototype.setItem;
    Storage.prototype.setItem = function (key, value) {
      if (key === "royalpanel.builder.myblocks.v1") throw new DOMException("Fixture quota exceeded", "QuotaExceededError");
      return window._storageSetForBuilderTest.call(this, key, value);
    };
  });
  await page.locator("#bldMyBlockSave").click();
  await expect(page.locator("#bldMyBlockModal")).toHaveAttribute("aria-hidden", "false");
  await expect(page.getByText(/Could not update your saved sections/)).toBeVisible();
  expect(await page.evaluate(() => localStorage.getItem("royalpanel.builder.myblocks.v1"))).toBeNull();
  await page.evaluate(() => { Storage.prototype.setItem = window._storageSetForBuilderTest; });
  await page.locator("#bldMyBlockSave").click();
  await expect(page.locator("#bldMyBlockModal")).toHaveAttribute("aria-hidden", "true");
  await expect(page.locator('#bldMyBlocksGrid [data-my-block]')).toHaveText("Retry saved section");
});

test.beforeAll(() => {
  const output = execFileSync("php", ["tests/theme_builder/fixture_database.php", "--verify"], {
    cwd: process.cwd(), encoding: "utf8",
  });
  expect(output).toContain("--verify: ok");
});

// Each test starts from a freshly seeded FixtureTest theme, so a banner saved
// by one test cannot change the design check of the next.
test.beforeEach(() => {
  for (const mode of ["--cleanup", "--seed"]) {
    execFileSync("php", ["tests/theme_builder/fixture_database.php", mode], {
      cwd: process.cwd(), encoding: "utf8",
    });
  }
});

test("a reusable section keeps its design after reopening and saving the inserted copy", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const savePattern = "**/builder/save?*";
  // Creating a browser-local reusable section must not persist its source
  // fixture via autosave; the inserted copy below uses the real save API.
  await page.route(savePattern, route => route.fulfill({
    status: 200, contentType: "application/json",
    body: JSON.stringify({ success: true, checksum: "a".repeat(64) }),
  }));
  await page.goto(BASE + "?page=dashboard");
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('.tb-device[data-device="Desktop"]').click();
  const banners = page.frameLocator("iframe.gjs-frame").locator(HERO);
  const before = await banners.count();
  await page.locator('#blocksContainer [data-id="hero-section"]').click();
  await banners.last().locator("h1").click();
  const sourceInstance = await banners.last().getAttribute("data-bld-instance");
  await page.locator("#tbMoreToggle").click();
  await page.locator("#tbSaveMyBlock").click();
  await page.locator("#bldMyBlockName").fill("Reusable welcome design");
  await page.locator("#bldMyBlockSave").click();
  await page.reload();
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.unroute(savePattern);
  await expect(banners).toHaveCount(before);
  await page.locator('#bldMyBlocksGrid [data-my-block]').first().click();
  await expect(banners).toHaveCount(before + 1);
  expect(await banners.last().getAttribute("data-bld-instance")).not.toBe(sourceInstance);
  // Pass when any hero banner on the page has the design, so an older banner
  // that was already on the page cannot hide the inserted one.
  async function design() {
    return banners.evaluateAll(all => all.some(el => {
      const win = el.ownerDocument.defaultView;
      return win.getComputedStyle(el).backgroundImage.includes("linear-gradient") &&
        parseFloat(win.getComputedStyle(el).paddingTop) > 0 &&
        parseFloat(win.getComputedStyle(el.querySelector("h1")).fontSize) > 16 &&
        parseFloat(win.getComputedStyle(el.querySelector("a")).paddingTop) >= 10;
    }));
  }
  await expect.poll(design).toBe(true);
  async function save() {
    const pending = page.waitForResponse(r => r.url().includes("/builder/save?page=dashboard") && r.request().method() === "POST");
    await page.keyboard.press("Control+s");
    expect((await (await pending).json()).success).toBe(true);
  }
  await save();
  await page.reload();
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect.poll(design).toBe(true);
  // The per-test fixture reset removes this copy, so no explicit cleanup is needed.
});

test("ready-made welcome banner keeps its design after save and reload", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(BASE + "?page=dashboard");
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('.tb-device[data-device="Desktop"]').click();
  const frame = page.frameLocator("iframe.gjs-frame");
  const banners = frame.locator(HERO);
  const before = await banners.count();
  await page.locator('#blocksContainer [data-id="hero-section"]').click();
  await expect(banners).toHaveCount(before + 1);

  // Same rule as design(): any hero banner on the page may carry the design.
  async function hasDesign() {
    return banners.evaluateAll((all) => all.some((element) => {
      const win = element.ownerDocument.defaultView;
      const style = win.getComputedStyle(element);
      const title = win.getComputedStyle(element.querySelector("h1"));
      const button = win.getComputedStyle(element.querySelector("a"));
      return style.backgroundImage.includes("linear-gradient") &&
        parseFloat(style.paddingTop) > 0 &&
        parseFloat(title.fontSize) > 16 &&
        parseFloat(button.paddingTop) >= 10 &&
        parseFloat(button.borderRadius) > 0;
    }));
  }
  await expect.poll(hasDesign).toBe(true);

  async function save() {
    const pending = page.waitForResponse((response) =>
      response.url().includes("/builder/save?page=dashboard") &&
      response.request().method() === "POST",
    );
    await page.keyboard.press("Control+s");
    const response = await pending;
    expect(response.status()).toBe(200);
    expect((await response.json()).success).toBe(true);
  }
  await save();
  await page.reload();
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('.tb-device[data-device="Desktop"]').click();
  await expect(banners).toHaveCount(before + 1);
  await expect.poll(hasDesign).toBe(true);

  // A duplicate must keep the original design while receiving new IDs.
  // Select the banner itself (its padding area), not its heading, so the floating toolbar appears.
  await banners.last().click({ position: { x: 4, y: 4 } });
  await page.locator("#ftDuplicate").click();
  await expect(banners).toHaveCount(before + 2);
  await expect.poll(hasDesign).toBe(true);
  await save();
  await page.reload();
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('.tb-device[data-device="Desktop"]').click();
  await expect(banners).toHaveCount(before + 2);
  await expect.poll(hasDesign).toBe(true);

  await banners.last().click({ position: { x: 4, y: 4 } });
  await expect(page.locator("#ftDelete")).toBeVisible();
  await page.locator("#ftDelete").click();
  await page.locator("#bldModalConfirm").click();
  await expect(banners).toHaveCount(before + 1);
  await banners.last().click({ position: { x: 4, y: 4 } });
  await expect(page.locator("#ftDelete")).toBeVisible();
  await page.locator("#ftDelete").click();
  await page.locator("#bldModalConfirm").click();
  await expect(banners).toHaveCount(before);
  await save();
});
