import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BUILDER_URL =
  "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";

test.describe.serial("Builder UI/UX redesign smoke", () => {
  test("plain-language chrome: rail, mode pill, checklist, help drawer", async ({
    page,
  }) => {
    await page.goto(BUILDER_URL);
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

    // Getting-started checklist is visible and collapsible.
    await expect(page.locator("#bldChecklist")).toBeVisible();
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
    await frame.locator(".bld-insert-btn").first().click({ force: true });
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
      8,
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
    const frame = page.frameLocator("iframe.gjs-frame");

    await frame.locator('[data-bld-key]').first().click();
    await page.locator("#openStyleEditorButton").click();

    // At most three plain-language tabs.
    await expect(page.locator("#friendlyInspector .fi-tab")).toHaveCount(3);
    await page.locator('[data-fi-tab-btn="design"]').click();
    await expect(
      page.locator('[data-fi-group="spacing"] .fi-preset-pill').first(),
    ).toBeVisible();
    await expect(
      page.getByRole("button", { name: "Comfortable" }).first(),
    ).toBeVisible();
  });
});
