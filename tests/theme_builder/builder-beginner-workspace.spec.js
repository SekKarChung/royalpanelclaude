import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the isolated fixture state");
const URL = "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";
const HOME = "/admin/appearance/themes/Perfect/builder?debug=1";

async function mockSaves(page, failFirst = false) {
  const requests = [];
  await page.route(/\/builder\/save\?page=/, async (route) => {
    requests.push(route.request().postDataJSON());
    if (failFirst && requests.length === 1) {
      await route.fulfill({ status: 500, contentType: "application/json",
        body: JSON.stringify({ success: false, message: "Fixture save failed" }) });
      return;
    }
    const slug = new globalThis.URL(route.request().url()).searchParams.get("page");
    await route.fulfill({ status: 200, contentType: "application/json",
      body: JSON.stringify({ success: true, page: slug, checksum: "guided-test-" + requests.length }) });
  });
  return requests;
}

async function open(page, url = URL) {
  await page.goto(url);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#builderShell")).toHaveClass(/bld-guided/);
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

async function addHero(page) {
  await page.locator('#builderRail [data-rail-tab="add"]').click();
  // The active Add rail can collapse its drawer; reveal through its toggle.
  if (!(await page.locator("#blockSearch").isVisible())) {
    await page.locator("#tbToggleBlocks").click();
  }
  await page.locator('#bldGoalChips [data-goal="all"]').click();
  const card = page.locator('#blocksContainer .gjs-block[data-id="hero-section"]');
  await expect(card).toBeVisible();
  await card.click();
  const hero = page.frameLocator("iframe.gjs-frame")
    .locator('[data-bld-origin="custom"][data-bld-block-id="hero-section"]').last();
  await expect(hero).toBeVisible();
  return hero;
}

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

test.describe("Perfect guided workspace", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("shows private save and review actions without competing guidance", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await expect(page.locator("#tbSave")).toBeVisible();
    await expect(page.locator("#tbSave")).toHaveText("Save");
    await expect(page.locator("#tbPublish")).toContainText("Review & publish");
    await expect(page.locator("#tbPreviewMode")).toBeVisible();
    await expect(page.locator("#canvasGuide")).toBeHidden();
    await expect(page.locator("#bldChecklist")).toBeHidden();
    await expect(page.locator("#bldQuickGuide")).toBeHidden();
    await expect(page.locator("#bldWelcomeModal")).toHaveAttribute("aria-hidden", "true");
    await expect(page.locator("#bldSampleNote")).toContainText("sample customer data");
  });

  test("Home Edit a page opens Pages and the shallow outline", async ({ page }) => {
    await mockSaves(page);
    await open(page, HOME);
    await expect(page.locator("#bldStudioHome")).toBeVisible();
    await page.locator('#bldStudioHome .bld-home__card[data-goal="pages"]').click();
    await expect(page.locator("#bldStudioHome")).toBeHidden();
    await expect(page.locator("#bldPageNavigator")).toBeVisible();
    await expect(page.locator("#bldSimpleOutline .bld-outline-row").first()).toBeVisible();
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
  });

  test("managed rows cannot be moved or selected through the outline", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await page.locator('#builderRail [data-rail-tab="pages"]').click();
    const managed = page.locator("#bldSimpleOutline .bld-outline-row")
      .filter({ hasText: "Managed page content" }).first();
    await expect(managed).toBeVisible();
    await expect(managed.locator("button")).toHaveCount(0);
  });

  test("selects an addition, moves it using a labelled button and undoes the move", async ({ page }) => {
    await mockSaves(page);
    await open(page);
    await addHero(page);
    await page.locator('#builderRail [data-rail-tab="pages"]').click();
    const row = page.locator("#bldSimpleOutline .bld-outline-row")
      .filter({ hasText: "Your addition" }).last();
    await page.getByLabel("My additions only").check();
    await expect(row).toBeVisible();
    await expect(page.locator("#bldSimpleOutline")).not.toContainText("Managed page content");
    await expect(row.locator('[data-outline-action="up"]')).toHaveCount(0);
    await page.getByLabel("My additions only").uncheck();
    await row.locator('[data-outline-action="select"]').click();
    await expect(row).toHaveClass(/is-selected/);
    await expect(page.locator("#bldEditScope")).toHaveText("This item only");
    const order = () => page.evaluate(() => {
      const section = window._builder.getSelected().parent();
      return section.components().map((model) => model.cid).join(",");
    });
    const before = await order();
    const up = row.locator('[data-outline-action="up"]');
    if (await up.isEnabled()) await up.click();
    else await row.locator('[data-outline-action="down"]').click();
    await expect.poll(order).not.toBe(before);
    await page.locator("#tbUndo").click();
    await expect.poll(order).toBe(before);
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
  });

  test("failed save keeps the edit and retry saves privately", async ({ page }) => {
    const requests = await mockSaves(page, true);
    await open(page);
    const hero = await addHero(page);
    const title = hero.locator("h1").first();
    await title.click();
    const input = page.locator('#friendlyInspector textarea[data-fi-action="content"]');
    await input.fill("A private announcement");
    await input.blur();
    await page.locator("#tbSave").click();
    await expect(page.locator("#bldSaveSummary")).toHaveText("Could not save");
    await expect(title).toContainText("A private announcement");
    await page.locator("#bldSummaryRetry").click();
    await expect(page.locator("#bldSaveSummary")).toHaveText("Saved privately");
    await expect(page.locator("#bldSaveExplanation")).toContainText("not live");
    expect(requests.length).toBeGreaterThanOrEqual(2);
    expect(JSON.stringify(requests.at(-1))).toContain("A private announcement");
  });

  test("shared Header selection exposes shared scope without switching to Pro", async ({ page }) => {
    await mockSaves(page);
    await open(page, URL.replace("page=dashboard", "page=header"));
    await page.locator('#builderRail [data-rail-tab="pages"]').click();
    await page.locator('#bldSimpleOutline [data-outline-action="select"]').first().click();
    await expect(page.locator("#bldEditScope")).toHaveText("Shared site part");
    await expect(page.locator("#bldEditScopeHelp")).toContainText("shared header");
    await expect(page.locator("#tbModeLabel")).toHaveText("Simple mode");
  });

  test("owner workflow examples preview a task before opening it", async ({ page }) => {
    const saves = await mockSaves(page);
    await open(page, HOME);
    const form = page.locator("#bldHomeSearchForm");
    const input = form.locator("#bldHomeSearch");
    const match = form.locator("#bldHomeSearchMatch");
    await form.getByRole("button", { name: "Change my logo", exact: true }).click();
    await expect(input).toHaveValue("change my logo");
    await expect(match).toHaveText("Open site colours, fonts and logo");
    await expect(match).toBeFocused();
    await expect(page.locator("#bldStudioHome")).toBeVisible();

    await form.getByRole("button", { name: "Add a banner", exact: true }).focus();
    await page.keyboard.press("Space");
    await expect(input).toHaveValue("add a banner");
    await expect(match).toHaveText("Browse sections to add");
    await expect(match).toBeFocused();
    expect(saves).toHaveLength(0);
    await page.keyboard.press("Enter");
    await expect(page.locator("#bldContentLibrary")).toBeVisible();
    await expect(page.locator("#bldStudioHome")).toBeHidden();
  });

  test("Home add button search opens Add instead of Site style", async ({ page }) => {
    await mockSaves(page);
    await open(page, HOME);
    await page.locator("#bldHomeSearch").fill("xyzzy");
    await expect(page.locator("#bldHomeSearchHint")).toContainText("No matching task");
    await page.locator("#bldHomeSearch").fill("add button");
    await expect(page.getByRole("button", { name: "Browse sections to add" })).toBeVisible();
    await page.locator("#bldHomeSearch").press("Enter");
    await expect(page.locator("#bldContentLibrary")).toBeVisible();
    await expect(page.locator("#bldColorDrawer")).not.toHaveClass(/is-open/);
  });

  test("unsaved site style is distinct from page saving and must be saved before review", async ({ page }) => {
    const pageSaves = await mockSaves(page);
    let styleSaves = 0;
    let compareRequests = 0;
    await page.route("**/builder/theme-settings-load", (route) => route.fulfill({
      status: 200, contentType: "application/json",
      body: JSON.stringify({ success: true, color_vars: {}, checksum: null,
        status: null, has_unpublished_changes: false })
    }));
    await page.route("**/builder/theme-settings-save", (route) => {
      styleSaves += 1;
      return route.fulfill({ status: 200, contentType: "application/json",
        body: JSON.stringify({ success: true, checksum: "style-test-1", draft_checksum: "style-test-1" }) });
    });
    page.on("request", (request) => {
      if (request.url().includes("/builder/compare-pages")) compareRequests += 1;
    });
    await open(page);
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await page.locator('#bldColorPresets [data-preset="ocean"]').click();
    await expect(page.locator("#bldSaveSummary")).toHaveText("Site style not saved yet");
    await expect(page.locator("#bldReviewSiteStyle")).toBeDisabled();
    await page.locator("#tbPublish").click();
    await expect(page.locator("#bldGoLiveModal")).toHaveAttribute("aria-hidden", "true");
    expect(compareRequests).toBe(0);
    await page.locator("#bldColorApply").click();
    await expect.poll(() => styleSaves).toBe(1);
    await expect(page.locator("#bldSaveSummary")).toHaveText("Saved privately");
    expect(pageSaves).toHaveLength(0);
    await page.locator('#builderRail [data-rail-tab="brand"]').click();
    await expect(page.locator("#bldReviewSiteStyle")).toBeEnabled();
    await expect(page.locator("#bldColorPublish")).toBeHidden();
  });

  test("startup failure never announces saved or enables publishing", async ({ page }) => {
    await mockSaves(page);
    await page.route(/\/builder\/load\?page=/, (route) => route.fulfill({
      status: 500, contentType: "application/json",
      body: JSON.stringify({ success: false, message: "Fixture initial load failure" })
    }));
    await page.goto(URL);
    await expect(page.locator("#bldSaveSummary")).toHaveText("Could not open this page");
    await expect(page.locator("#tbSave")).toBeDisabled();
    await expect(page.locator("#tbPublish")).toBeDisabled();
  });

  test("workspace classic opt-out omits guided additions", async ({ page }) => {
    await mockSaves(page);
    await page.goto(URL + "&workspace=classic");
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#builderShell")).not.toHaveClass(/bld-guided/);
    await expect(page.locator("#bldSimpleOutline")).toHaveCount(0);
    await expect(page.locator("#bldSaveSummary")).toHaveCount(0);
  });
});
