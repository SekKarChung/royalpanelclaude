import { test, expect } from "@playwright/test";
import { execFileSync } from "node:child_process";

const root = "/admin/appearance/themes/Perfect/builder";
const url = root + "?page=dashboard&debug=1";
const env = process.env;
test.skip(!env.THEME_BUILDER_STORAGE_STATE || !env.THEME_BUILDER_TEST_DSN ||
  env.THEME_BUILDER_MUTATION_TESTS !== "1", "Requires the isolated mutation fixture");

function reset() {
  execFileSync("php", ["tests/theme_builder/reset_perfect_fixture.php"]);
}
test.beforeEach(reset);
test.afterEach(reset);
test.use({ viewport: { width: 390, height: 844 }, hasTouch: true });

async function open(page) {
  await page.goto(url);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await expect(page.locator("#bldSaveSummary")).not.toHaveText("Opening your page…");
}

async function post(page, action, data) {
  const headers = { "X-CSRF-Token": await page.locator('meta[name="csrf-token"]').getAttribute("content") };
  const response = await page.request.post(root + "/" + action, { headers, data });
  expect(response.status()).toBe(200);
  return response.json();
}

async function history(page) {
  await page.locator("#tbMoreToggle").click();
  await page.locator("#tbHistory").click();
  await expect(page.locator("#bldHistoryModal")).toBeVisible();
}

async function waitForBackup(page, value) {
  await expect.poll(() => page.evaluate(text => Object.keys(localStorage).some(key =>
    key.includes(".builder.recovery.") && localStorage.getItem(key).includes(text)), value)).toBe(true);
}

test("phone page edits survive closing a tab and restore to a private draft", async ({ page, context }) => {
  await open(page);
  const selector = '[data-bld-node="dashboard.profile-title"]';
  const heading = page.frameLocator("iframe.gjs-frame").locator(selector);
  await heading.tap();
  const input = page.locator("#friendlyInspector textarea[data-fi-action='content']");
  await input.fill("Recovered mobile heading");
  await expect(heading).toContainText("Recovered mobile heading");
  await waitForBackup(page, "Recovered mobile heading");
  const reopened = await context.newPage();
  await page.close();
  await open(reopened);
  await reopened.getByRole("button", { name: "Recover privately" }).click();
  await expect(reopened.frameLocator("iframe.gjs-frame").locator(selector)).toContainText("Recovered mobile heading");
  await expect(reopened.locator("#bldRecovery")).toHaveCount(0);
  const status = await (await reopened.request.get(root + "/status?page=dashboard")).json();
  expect(status.draft.checksum).toBeTruthy();
  expect(status.published.exists).toBe(false);
  await post(reopened, "publish?page=dashboard", { expected_checksum: status.draft.checksum });
  await history(reopened);
  await reopened.locator("[data-compare-version]").first().click();
  await expect(reopened.locator(".bld-version-layout iframe")).toHaveCount(2);
  await reopened.locator("[data-preview-version]").first().click();
  await expect(reopened.locator("#bldVersionPreviewExit")).toBeInViewport();
  await expect(reopened.locator("#tbSave")).toBeDisabled();
  await reopened.locator("#bldVersionPreviewRestore").click();
  const restore = reopened.waitForResponse(r => r.url().includes("/restore-version?"));
  await reopened.locator("#bldModalConfirm").click();
  expect((await restore).status()).toBe(200);
  await expect(reopened.locator("#bldVersionPreviewBanner")).toBeHidden();
  await expect(reopened.locator("#tbSave")).toBeEnabled();
  await expect(reopened.locator("#bldHistoryModal")).toBeHidden();
  await expect(reopened.locator("body")).not.toHaveClass(/builder-is-busy/);
});

test("site style recovery, comparison and private restore preserve the live version", async ({ page, context }) => {
  await open(page);
  await page.locator('[data-rail-tab="brand"]').tap();
  await page.locator('#bldColorPresets [data-preset="ocean"]').tap();
  await waitForBackup(page, "#06b6d4");
  const reopened = await context.newPage();
  await page.close();
  await open(reopened);
  const saved = reopened.waitForResponse(r => r.url().endsWith("/theme-settings-save"));
  await reopened.getByRole("button", { name: "Recover privately" }).tap();
  const first = await (await saved).json();
  await expect(reopened.locator("#bldRecovery")).toHaveCount(0);
  const publish = draft => post(reopened, "theme-settings-publish", {
    expected_checksum: draft.checksum, expected_style_revision: draft.style_revision,
  });
  await publish(first);
  const second = await post(reopened, "theme-settings-save", {
    color_vars: { "--smm-primary": "#123456", font_pairing: "modern", button_style: "pill" },
    expected_checksum: first.checksum, expected_style_revision: first.style_revision,
  });
  await publish(second);
  await open(reopened);
  await history(reopened);
  await reopened.locator(".bld-style-history summary").click();
  await reopened.locator(".bld-style-history select").selectOption({ index: 1 });
  await expect(reopened.locator(".bld-style-sample")).toHaveCount(2);
  await expect(reopened.locator(".bld-style-sample").first()).toContainText("modern");
  await reopened.locator("#bldRestoreStyle").click();
  await reopened.locator("#bldModalConfirm").click();
  await expect(reopened.locator("#bldHistoryModal")).toBeHidden();
  const restored = await (await reopened.request.get(root + "/theme-settings-load")).json();
  expect(restored.color_vars["--smm-primary"]).toBe("#06b6d4");
  expect(restored.has_unpublished_changes).toBe(true);
  const versions = await (await reopened.request.get(root + "/history?page=dashboard")).json();
  expect(versions.styles).toHaveLength(2);
  expect(versions.styles[0].color_vars["--smm-primary"]).toBe("#123456");
  expect(versions.styles[0].branding).toHaveProperty("logo");
});

test("a stale local style cannot replace a newer draft", async ({ page }) => {
  await open(page);
  await page.locator('[data-rail-tab="brand"]').click();
  await page.locator('#bldColorPresets [data-preset="ocean"]').click();
  await waitForBackup(page, "#06b6d4");
  await post(page, "theme-settings-save", { color_vars: { "--smm-primary": "#654321" }, expected_checksum: null });
  await open(page);
  const recover = page.getByRole("button", { name: "Recover privately" });
  await recover.click();
  await expect(recover).toBeDisabled();
  await expect(page.locator("#bldRecovery")).toContainText("Download this copy");
  await page.locator("#bldRecovery").getByText("Discard", { exact: true }).click();
  await page.locator("#bldModalConfirm").click();
  await expect(page.locator("#bldRecovery")).toHaveCount(0);
  const style = await (await page.request.get(root + "/theme-settings-load")).json();
  expect(style.color_vars["--smm-primary"]).toBe("#654321");
});
