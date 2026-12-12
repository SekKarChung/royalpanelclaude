import { test, expect } from "@playwright/test";
import { execFileSync } from "node:child_process";

// A visible-controls journey that represents a first-time owner. It covers
// the simple path from the welcome guide through editing, section insertion,
// brand presets, device previews, saving, and publishing on the fixture app.
// Keep it last: publishing changes the Perfect fixture theme.
const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
const fixtureDsn = process.env.THEME_BUILDER_TEST_DSN || "";
const mutationTests = process.env.THEME_BUILDER_MUTATION_TESTS === "1";
test.skip(
  !storageState || !fixtureDsn || !mutationTests,
  "Set authenticated state and the dedicated mutation fixture",
);

function resetPerfectFixture() {
  if (!storageState || !fixtureDsn || !mutationTests) return;
  execFileSync("php", ["tests/theme_builder/reset_perfect_fixture.php"], {
    cwd: process.cwd(),
    stdio: "inherit",
  });
}

// Earlier specs may save or publish Perfect layouts. Start the journey from
// the same clean fixture it leaves behind, even when the full suite runs.
test.beforeAll(resetPerfectFixture);
test.afterAll(resetPerfectFixture);

test("first-time owner customizes, previews, saves, and publishes a page", async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(
    "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
  );
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('.tb-device[data-device="Desktop"]').click();
  await page.evaluate(() => {
    localStorage.removeItem("royalpanel.builder.welcome.v1");
  });
  await page.reload();

  await expect(page.locator("#builderShell")).toHaveClass(/bld-guided/);
  await expect(page.locator("#bldWelcomeModal")).toHaveAttribute("aria-hidden", "true");
  await expect(page.locator("#tbSave")).toHaveText("Save");
  await expect(page.locator("#tbPublish")).toContainText("Review & publish");

  const frame = page.frameLocator("iframe.gjs-frame");
  const profileTitle = frame.locator(
    '[data-bld-node="dashboard.profile-title"]',
  );
  await profileTitle.click();
  const content = page.locator(
    "#friendlyInspector textarea[data-fi-action='content']",
  );
  await expect(content).toBeVisible();
  await content.fill("Your account at a glance");
  await expect(profileTitle).toContainText("Your account at a glance");

  // Add a ready-made section by clicking its named card in the Add drawer.
  const addRail = page.locator('#builderRail [data-rail-tab="add"]');
  if (!(await page.locator("#blockSearch").isVisible())) await addRail.click();
  await page.locator('#bldGoalChips [data-goal="all"]').click();
  const heroCard = page.locator(
    '#blocksContainer .gjs-block[data-id="hero-section"]',
  );
  await expect(heroCard).toBeVisible();
  await heroCard.click();
  const hero = frame.locator('[data-bld-block-id="hero-section"] h1').last();
  await expect(hero).toBeVisible();
  await hero.click();
  await expect(content).toBeVisible();
  await content.fill("Grow your social presence");
  await expect(hero).toContainText("Grow your social presence");

  // Change the visual theme with a named preset and inspect every viewport.
  await page.locator('#builderRail [data-rail-tab="brand"]').click();
  await page.locator('#bldColorPresets [data-preset="ocean"]').click();
  await expect(page.locator("#cssPrimary")).toHaveValue("#06b6d4");
  for (const [device, className] of [
    ["Tablet", "bld-device-tablet"],
    ["Mobile", "bld-device-mobile"],
    ["Desktop", "bld-device-desktop"],
  ]) {
    await page.locator(`.tb-device[data-device="${device}"]`).click();
    await expect(frame.locator("body")).toHaveClass(new RegExp(className));
  }

  // Keep Brand open while saving: the global actions must remain usable when
  // the responsive toolbar wraps onto multiple rows.
  const toolbarBottom = await page
    .locator(".builder-topbar")
    .evaluate((toolbar) => toolbar.getBoundingClientRect().bottom);
  const drawerTop = await page
    .locator("#bldColorDrawer")
    .evaluate((drawer) => parseFloat(getComputedStyle(drawer).top));
  expect(drawerTop).toBeGreaterThanOrEqual(toolbarBottom);
  await page.setViewportSize({ width: 1280, height: 900 });
  await expect
    .poll(async () =>
      page.evaluate(() => {
        const toolbar = document.querySelector(".builder-topbar");
        const drawer = document.querySelector("#bldColorDrawer");
        return (
          parseFloat(getComputedStyle(drawer).top) -
          toolbar.getBoundingClientRect().bottom
        );
      }),
    )
    .toBeGreaterThanOrEqual(0);
  await page.setViewportSize({ width: 720, height: 900 });
  await expect(page.locator(".builder-shell")).toBeVisible();
  await expect(page.locator(".bld-too-small")).toBeHidden();
  await expect(page.locator("#tbSave")).toBeVisible();
  await expect(page.locator("#bldBreadcrumbPath")).toBeVisible();
  const footerMetrics = await page.locator(".canvas-footer").evaluate((footer) => ({
    clientHeight: footer.clientHeight,
    scrollHeight: footer.scrollHeight,
    clientWidth: footer.clientWidth,
    scrollWidth: footer.scrollWidth,
  }));
  expect(footerMetrics.scrollHeight).toBeLessThanOrEqual(
    footerMetrics.clientHeight + 1,
  );
  expect(footerMetrics.scrollWidth).toBeLessThanOrEqual(
    footerMetrics.clientWidth + 1,
  );
  await page.setViewportSize({ width: 1440, height: 900 });

  // Guided review stays closed while a site-style change is unsaved; save it privately first.
  const styleSave = page.waitForResponse(response =>
    response.url().endsWith("/builder/theme-settings-save") && response.request().method() === "POST",
  );
  await page.locator("#bldColorApply").click();
  const styleDraft = await (await styleSave).json();
  expect(styleDraft.success).toBe(true);
  expect(styleDraft.style_revision).toMatch(/^[a-f0-9]{64}$/);
  await expect(page.locator("#bldColorDrawer")).toBeHidden();
  await expect(page.locator("#bldSummaryStyle")).toBeHidden();
  const saveResponsePromise = page.waitForResponse(
    (response) =>
      response.url().includes("/builder/save?page=dashboard") &&
      response.request().method() === "POST",
  );
  await page.locator("#tbSave").click();
  const saveResponse = await saveResponsePromise;
  expect(saveResponse.status()).toBe(200);
  expect((await saveResponse.json()).success).toBe(true);

  const publishResponsePromise = page.waitForResponse(
    (response) =>
      response.url().includes("/builder/publish?page=dashboard") &&
      response.request().method() === "POST",
  );
  await page.locator("#tbPublish").click();
  await expect(page.locator("#bldGoLiveModal")).toHaveAttribute(
    "aria-hidden",
    "false",
  );
  await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled();
  await expect(page.locator("#bldGoLiveList")).toContainText("Site style");
  const stylePublish = page.waitForResponse(response =>
    response.url().endsWith("/builder/theme-settings-publish") && response.request().method() === "POST",
  );
  await page.locator("#bldGoLiveConfirm").click();
  const publishResponse = await publishResponsePromise;
  expect(publishResponse.status()).toBe(200);
  const publishResult = await publishResponse.json();
  expect(publishResult.success).toBe(true);
  const styleResponse = await stylePublish;
  expect(styleResponse.request().postDataJSON().expected_style_revision).toBe(styleDraft.style_revision);
  expect(styleResponse.status()).toBe(200);
  const liveStyle = await page.request.get("/admin/appearance/themes/Perfect/builder/theme-settings-load");
  const style = await liveStyle.json();
  expect(style.has_unpublished_changes).toBe(false);
  expect(style.color_vars["--smm-primary"]).toBe("#06b6d4");

  const status = await page.request.get(
    "/admin/appearance/themes/Perfect/builder/status?page=dashboard",
  );
  expect(status.status()).toBe(200);
  const statusResult = await status.json();
  expect(statusResult.published.checksum).toBe(publishResult.checksum);
});
