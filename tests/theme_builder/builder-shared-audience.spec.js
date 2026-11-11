import { test, expect } from "@playwright/test";
import { execFileSync } from "node:child_process";

// Real UI and persistence coverage for the two branches of shared chrome.
// All writes use the reserved fixture theme in the dedicated test database.
test.skip(
  !process.env.THEME_BUILDER_STORAGE_STATE ||
    !process.env.THEME_BUILDER_TEST_DSN ||
    process.env.THEME_BUILDER_MUTATION_TESTS !== "1",
  "Requires authenticated state and the dedicated mutation fixture",
);
const BASE = "/admin/appearance/themes/FixtureTest/builder";
const FOOTER = '[data-bld-node="footer.description"]';

test.beforeAll(() => {
  const output = execFileSync("php", ["tests/theme_builder/fixture_database.php", "--verify"], {
    cwd: process.cwd(), encoding: "utf8",
  });
  expect(output).toContain("--verify: ok");
});

async function open(page, slug) {
  await page.goto(BASE + "?page=" + slug);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#tbPageSelect")).toBeEnabled();
}

function field(page) {
  return page.locator(
    '#friendlyInspector textarea[data-fi-action="content"]:visible, #friendlyInspector input[data-fi-action="button-label"]:visible',
  ).first();
}

async function selectText(page, selector) {
  await page.frameLocator("iframe.gjs-frame").locator(selector).click();
  await expect(field(page)).toBeVisible();
  return field(page);
}

async function audience(page, value, selector) {
  const select = page.locator("#tbPreviewAudience");
  await expect(select).toBeVisible();
  await expect(select).toBeEnabled();
  await select.selectOption(value);
  await expect(select).toHaveValue(value);
  await expect(select).toBeEnabled();
  await expect(page.frameLocator("iframe.gjs-frame").locator(selector)).toHaveCount(1);
}

async function save(page, slug) {
  const pending = page.waitForResponse((response) =>
    response.url().includes("/builder/save?page=" + slug) &&
    response.request().method() === "POST",
  );
  // The guided layout hides the Save button; Ctrl+S saves the same draft.
  await page.keyboard.press("Control+s");
  const response = await pending;
  expect(response.status()).toBe(200);
  expect((await response.json()).success).toBe(true);
  return JSON.parse(response.request().postData());
}

test.describe.serial("Shared audience editing", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  for (const [slug, node, section, authSelector] of [
    ["header", "header.login-button", "header-main", '[data-bld-node="header.sidebar"]'],
    ["footer", "footer.description", "footer-main", '[data-bld-node="footer.mobile-nav"]'],
  ]) {
    test(slug + ": saving the signed-in branch preserves guest edits", async ({ page }) => {
      await open(page, slug);
      const selector = '[data-bld-node="' + node + '"]';
      await audience(page, "guest", selector);
      const text = await selectText(page, selector);
      const original = await text.inputValue();
      const marker = "Guest " + slug + " saved across audiences";
      await text.fill(marker);
      const guestSave = await save(page, slug);
      expect(guestSave["base-overrides"][section][node].content).toBe(marker);

      await audience(page, "auth", authSelector);
      const authSave = await save(page, slug);
      expect(authSave["base-overrides"][section][node].content).toBe(marker);
      await page.reload();
      await expect(page.locator("#canvasLoader")).toBeHidden();
      await audience(page, "guest", selector);
      const restored = await selectText(page, selector);
      await expect(restored).toHaveValue(marker);

      // Returning a rendered node to its default removes the old override;
      // preserving the other branch must not make reset impossible.
      await restored.fill(original);
      const resetSave = await save(page, slug);
      expect(resetSave["base-overrides"][section] || {}).not.toHaveProperty(node);
    });
  }

  test("footer: failed audience load restores edits, then Save & switch persists them", async ({ page }) => {
    const unhandledErrors = [];
    page.on("pageerror", (error) => unhandledErrors.push(error.message));
    await open(page, "footer");
    await audience(page, "guest", FOOTER);
    const text = await selectText(page, FOOTER);
    const original = await text.inputValue();
    const marker = "Footer changes survive a failed audience request";
    await text.fill(marker);
    const select = page.locator("#tbPreviewAudience");

    await select.selectOption("auth");
    await expect(page.locator("#bldModal")).toHaveAttribute("aria-hidden", "false");
    await page.locator("#bldModalCancel").click();
    await expect(select).toHaveValue("guest");
    await expect(text).toHaveValue(marker);

    await page.route(/\/builder\/preview\?page=footer&audience=auth/, (route) =>
      route.fulfill({ status: 503, contentType: "application/json", body: '{"success":false}' }),
    );
    await select.selectOption("auth");
    await page.locator("#bldModalConfirm").click();
    await expect(select).toBeEnabled();
    await expect(select).toHaveValue("guest");
    await expect(page.frameLocator("iframe.gjs-frame").locator(FOOTER)).toContainText(marker);
    await page.unroute(/\/builder\/preview\?page=footer&audience=auth/);

    await select.selectOption("auth");
    const saving = page.waitForResponse((response) => response.url().includes("/builder/save?page=footer") && response.request().method() === "POST");
    await page.locator("#bldModalThird").click();
    expect((await saving).status()).toBe(200);
    await expect(select).toHaveValue("auth");
    await expect(select).toBeEnabled();
    await audience(page, "guest", FOOTER);
    const restored = await selectText(page, FOOTER);
    await expect(restored).toHaveValue(marker);
    await restored.fill(original);
    await save(page, "footer");
    expect(unhandledErrors).toEqual([]);
  });

  test("guest footer review and phone snapshot match the editor audience", async ({ page }) => {
    await open(page, "footer");
    await audience(page, "guest", FOOTER);
    const text = await selectText(page, FOOTER);
    const original = await text.inputValue();
    const marker = "Guest footer preview matches my edits";
    await text.fill(marker);

    await page.locator("#tbMoreToggle").click();
    const snapshot = page.waitForResponse((response) => response.url().includes("/builder/preview-link") && response.request().method() === "POST");
    await page.locator("#tbPhonePreview").click();
    const snapshotResponse = await snapshot;
    expect(snapshotResponse.status()).toBe(200);
    expect(JSON.parse(snapshotResponse.request().postData()).audience).toBe("guest");
    const snapshotData = await snapshotResponse.json();
    expect(snapshotData.audience).toBe("guest");
    const preview = await page.request.get(snapshotData.url);
    expect(preview.status()).toBe(200);
    expect(await preview.text()).toContain(marker);
    await page.locator("#bldPhoneClose").click();

    const comparison = page.waitForResponse((response) => response.url().includes("/builder/compare-pages?page=footer"));
    await page.locator("#tbPublish").click();
    const compareResponse = await comparison;
    expect(new URL(compareResponse.url()).searchParams.get("audience")).toBe("guest");
    await expect(page.frameLocator("#bldGoLiveFrameDraft").locator(FOOTER)).toContainText(marker);
    await expect(page.frameLocator("#bldGoLiveFrameDraft").locator('[data-bld-node="footer.mobile-nav"]')).toHaveCount(0);
    await page.locator("#bldGoLiveCancel").click();
    const restored = await selectText(page, FOOTER);
    await restored.fill(original);
    await save(page, "footer");
  });

  test("login phone preview uses the guest audience", async ({ page }) => {
    await open(page, "login");
    await page.locator("#tbMoreToggle").click();
    const snapshot = page.waitForResponse((response) => response.url().includes("/builder/preview-link") && response.request().method() === "POST");
    await page.locator("#tbPhonePreview").click();
    const response = await snapshot;
    expect(response.status()).toBe(200);
    expect(JSON.parse(response.request().postData()).audience).toBe("guest");
    expect((await response.json()).audience).toBe("guest");
  });
});
