import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the isolated fixture state");

const PAGE_URL = "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";
const PROFILE_NODE = '[data-bld-node="dashboard.profile-title"]';

async function mockSaves(page) {
  await page.route(/\/builder\/save\?page=/, async (route) => {
    const slug = new globalThis.URL(route.request().url()).searchParams.get("page");
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, page: slug, checksum: "comfort-test" }),
    });
  });
}

async function open(page) {
  await page.goto(PAGE_URL);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

test.describe("Perfect Comfort Kit", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("resting on a rail button shows an explain bubble and keeps its title", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const pages = page.locator('#builderRail [data-rail-tab="pages"]');
    await pages.hover();
    const tip = page.locator("#bldCkTip");
    await expect(tip).toBeVisible();
    await expect(tip.locator(".bld-ck-tip__title")).toHaveText("Pages");
    await expect(tip.locator(".bld-ck-tip__body")).toHaveText("Choose which page to edit.");
    await page.mouse.move(720, 500);
    await expect(tip).toBeHidden();
    await expect(pages).toHaveAttribute("title", /.+/);
    await expect(pages).not.toHaveAttribute("data-bld-ck-title", /.*/);
  });

  test("right-click opens the actions menu and Escape closes only the menu", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click({ button: "right" });
    const menu = page.locator("#bldCkMenu");
    await expect(menu).toBeVisible();
    await expect(menu.locator(".bld-ck-menu__title")).not.toHaveText("");
    await expect(menu.getByRole("menuitem", { name: "Edit words and look" })).toBeEnabled();
    const selectedBefore = await page.evaluate(() => !!window._builder.getSelected());
    expect(selectedBefore).toBe(true);
    await page.keyboard.press("Escape");
    await expect(menu).toBeHidden();
    const selectedAfter = await page.evaluate(() => !!window._builder.getSelected());
    expect(selectedAfter).toBe(true);
    await expect(page).toHaveURL(/\/builder/);
  });

  test("the menu forwards Edit to the existing Edit control", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click({ button: "right" });
    await page.locator("#bldCkMenu").getByRole("menuitem", { name: "Edit words and look" }).click();
    await expect(page.locator("#bldCkMenu")).toBeHidden();
    await expect(page.locator("#friendlyInspector textarea[data-fi-action='content']")).toBeVisible();
  });

  test("the words box shows one length guide", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame.locator(PROFILE_NODE).click();
    const field = page.locator("#friendlyInspector textarea[data-fi-action='content']");
    await expect(field).toBeVisible();
    const meter = page.locator("#friendlyInspector .bld-ck-meter");
    await expect(meter).toHaveCount(1);
    await expect(meter.locator(".bld-ck-meter__text")).toContainText("character");
  });

  test("a file dropped outside a picture box does not replace the builder", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    const prevented = await page.evaluate(() => {
      const transfer = new DataTransfer();
      transfer.items.add(new File(["x"], "photo.png", { type: "image/png" }));
      const bar = document.querySelector(".builder-topbar");
      const over = new DragEvent("dragover", { bubbles: true, cancelable: true, dataTransfer: transfer });
      bar.dispatchEvent(over);
      const drop = new DragEvent("drop", { bubbles: true, cancelable: true, dataTransfer: transfer });
      bar.dispatchEvent(drop);
      return over.defaultPrevented && drop.defaultPrevented;
    });
    expect(prevented).toBe(true);
    await expect(page.locator("#toastWrap")).toContainText("Select a picture on the page first");
    await expect(page.locator("body")).not.toHaveClass(/bld-ck-dragging/);
    await expect(page).toHaveURL(/\/builder/);
  });
});
