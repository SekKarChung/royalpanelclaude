import { test, expect } from "@playwright/test";

test.skip(!process.env.THEME_BUILDER_STORAGE_STATE, "Requires authenticated fixture state");
const BASE = "/admin/appearance/themes/Perfect/builder?page=dashboard";

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(BASE);
  await expect(page.locator("#canvasLoader")).toBeHidden();
});

test("owner workflow filters private pages and leaves the outline on the active page", async ({ page }) => {
  await page.route("**/builder/pages-status**", route => route.fulfill({
    json: { success: true, pages: {
      dashboard: { published: true, draft: true, has_unpublished_changes: false },
      orders: { published: true, draft: true, has_unpublished_changes: true }
    } }
  }));
  await page.goto(BASE);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('[data-rail-tab="pages"]').click();
  const list = page.locator("#bldPageList");
  const filter = page.getByLabel("Private changes only", { exact: true });
  const search = page.locator("#bldPageSearch");
  await expect(list.locator('[data-page="orders"] small')).toHaveText("Saved privately");
  await expect(list.locator('[data-page="dashboard"] small')).toHaveText("No private edits");
  await filter.check();
  await expect(list.locator("[data-page]")).toHaveCount(1);
  await search.fill("dashboard");
  await expect(list.locator("[data-page]")).toHaveCount(0);
  await expect(page.locator("#bldPageSearchEmpty")).toContainText("Clear the search");
  await expect(page.locator("#bldOutlinePage")).toContainText("Dashboard");
  await expect(page.locator("#bldOnlyAdditions")).not.toBeChecked();
  await page.getByRole("button", { name: "Show all pages" }).click();
  await expect(search).toBeFocused();
  await expect(search).toHaveValue("");
  await expect(filter).not.toBeChecked();
  await search.fill("kupon");
  await expect(list.locator('[data-page="kupon"]')).toContainText("Coupons");
  await search.fill("");
  await expect(list.locator('[data-page="dashboard"]')).toHaveAttribute("aria-current", "page");
  await search.fill("");
  await page.frameLocator("iframe.gjs-frame").locator('[data-bld-node="dashboard.profile-title"]').click();
  const field = page.locator('#friendlyInspector textarea[data-fi-action="content"]');
  await field.fill((await field.inputValue()) + " local edit");
  await field.blur();
  await expect(list.locator('[data-page="dashboard"] small')).toHaveText("Unsaved edits");
});

test("page navigator groups and searches pages, then opens shared audience controls", async ({ page }) => {
  const errors = [];
  page.on("pageerror", error => errors.push(error.message));
  await page.locator('[data-rail-tab="pages"]').click();
  const navigator = page.locator("#bldPageNavigator");
  await expect(navigator).toBeVisible();
  await expect(page.locator("#bldContentLibrary")).toBeHidden();
  await expect(navigator.locator("h3")).toHaveText(["Across your site", "Public pages", "Member pages"]);
  await expect(navigator.locator('[aria-current="page"]')).toHaveAttribute("data-page", "dashboard");
  await page.locator("#bldPageSearch").fill("does not exist");
  await expect(page.locator("#bldPageSearchEmpty")).toBeVisible();
  await page.locator("#bldPageSearch").fill("Footer");
  await expect(navigator.locator("[data-page]")).toHaveCount(1);
  await navigator.locator('[data-page="footer"]').click();
  await expect(page.locator("#tbPreviewAudience")).toBeVisible();
  await expect(navigator.locator('[aria-current="page"]')).toHaveAttribute("data-page", "footer");
  await page.locator('[data-rail-tab="add"]').click();
  await expect(page.locator("#bldContentLibrary")).toBeVisible();
  await expect(navigator).toBeHidden();
  expect(errors).toEqual([]);
});

test("page search supports arrow navigation, Escape and opening a single match", async ({ page }) => {
  await page.locator("#bldEasyPageButton").click();
  const search = page.locator("#bldPageSearch");
  await search.press("ArrowDown");
  await expect(page.locator('#bldPageList [data-page="header"]')).toBeFocused();
  await page.keyboard.press("ArrowDown");
  await expect(page.locator('#bldPageList [data-page="footer"]')).toBeFocused();
  await page.keyboard.press("Escape");
  await expect(search).toBeFocused();
  await search.fill("login");
  await search.press("Enter");
  await expect(page.locator("#bldEasyPageName")).toHaveText("Login");
});

test("the empty inspector opens existing layout and site style workflows", async ({ page }) => {
  await page.locator('[data-builder-shortcut="layout"]').click();
  await expect(page.locator("#bldMakeoverModal")).toHaveAttribute("aria-hidden", "false");
  await page.keyboard.press("Escape");
  await expect(page.locator("#bldMakeoverModal")).toHaveAttribute("aria-hidden", "true");
  await page.locator('[data-builder-shortcut="brand"]').click();
  await expect(page.locator("#bldColorDrawer")).toHaveClass(/is-open/);
});

test("resizing releases the canvas and the edit panel has a local close action", async ({ page }) => {
  await page.setViewportSize({ width: 720, height: 900 });
  await expect(page.locator("body")).toHaveClass(/left-panel-collapsed/);
  await expect(page.locator("body")).toHaveClass(/right-panel-collapsed/);
  await expect(page.locator("#tbSave")).toBeVisible();
  await expect(page.locator("#tbPublish")).toBeVisible();
  await page.locator("#tbToggleInspector").click();
  await expect(page.locator("#bldInspectorClose")).toBeVisible();
  await page.locator("#bldInspectorClose").click();
  await expect(page.locator("body")).toHaveClass(/right-panel-collapsed/);
  await expect(page.locator("#tbToggleInspector")).toBeFocused();
  expect(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)).toBe(false);
});

test("resizing preserves controls for an item being edited", async ({ page }) => {
  await page.frameLocator("iframe.gjs-frame").locator('[data-bld-node="dashboard.profile-title"]').click();
  await expect(page.locator('#friendlyInspector textarea[data-fi-action="content"]')).toBeVisible();
  await page.setViewportSize({ width: 900, height: 900 });
  await expect(page.locator(".builder-panel--right")).toBeVisible();
  await expect(page.locator('#friendlyInspector textarea[data-fi-action="content"]')).toBeVisible();
  await page.locator("#bldInspectorClose").click();
  await expect(page.locator(".builder-panel--right")).toBeHidden();
});

test("validation errors show plain feedback before technical details", async ({ page }) => {
  await page.route("**/builder/save?*", route => route.fulfill({
    status: 422, contentType: "application/json",
    body: JSON.stringify({ success: false, code: "VALIDATION_FAILED", message: "One setting could not be saved. Review it and try again.", errors: [{ path: "sections.account-dashboard", message: "Fixture technical diagnostic", code: "STYLE_VALUE_INVALID" }] }),
  }));
  await page.locator("#tbSave").click();
  await expect(page.locator("#builderErrorPanel")).toHaveClass(/is-visible/);
  await expect(page.locator("#builderErrorDetails")).toBeHidden();
  await expect(page.locator("#builderErrorToggle")).toHaveAttribute("aria-expanded", "false");
  await page.locator("#builderErrorToggle").click();
  await expect(page.locator("#builderErrorDetails")).toBeVisible();
  await expect(page.locator("#builderErrorDetails")).toContainText("Fixture technical diagnostic");
  await page.locator("#builderErrorToggle").click();
  await expect(page.locator("#builderErrorDetails")).toBeHidden();
});
