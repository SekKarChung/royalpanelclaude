import { test, expect } from "@playwright/test";

test.skip(!process.env.THEME_BUILDER_STORAGE_STATE, "Requires authenticated fixture state");
const BASE = "/admin/appearance/themes/Perfect/builder?page=dashboard";

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(BASE);
  await expect(page.locator("#canvasLoader")).toBeHidden();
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
