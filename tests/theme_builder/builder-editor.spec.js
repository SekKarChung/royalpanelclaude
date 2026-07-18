import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

test.describe.serial("Perfect theme builder editor", () => {
  test("beginner workspace controls stay usable", async ({ page }) => {
    await page.goto(
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
    );
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#bldQuickAdd")).toBeVisible();
    await expect(
      page.locator('[data-quick-block="hero-section"]'),
    ).toBeVisible();

    await page.locator("#tbPreviewMode").click();
    await expect(page.locator("body")).toHaveClass(/is-preview-mode/);
    await expect(page.locator("#tbPreviewMode span")).toHaveText(
      "Back to editor",
    );
    await page.locator("#tbPreviewMode").click();
    await expect(page.locator("body")).not.toHaveClass(/is-preview-mode/);

    await page.locator("#tbCommandPalette").click();
    await expect(page.locator("#bldCommandModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldCommandInput").fill("preview");
    await expect(
      page.locator("#bldCommandResults [role='option']"),
    ).toContainText("Preview page");
    await page.locator("#bldCommandInput").press("Escape");
    await expect(page.locator("#bldCommandModal")).toHaveAttribute(
      "aria-hidden",
      "true",
    );

    await page.locator("#tbToggleBlocks").click();
    await expect(page.locator("body")).toHaveClass(/left-panel-collapsed/);
    await page.locator("#tbToggleBlocks").click();
    await expect(page.locator("body")).not.toHaveClass(
      /left-panel-collapsed/,
    );

    await page.locator("#tbMoreToggle").click();
    await expect(page.locator("#tbMoreMenu")).toBeVisible();
    await page.locator("#tbHelp").click();
    await expect(page.locator("#bldShortcutsModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldShortcutsClose").click();
    await expect(page.locator("#bldShortcutsModal")).toHaveAttribute(
      "aria-hidden",
      "true",
    );
  });

  test("Backspace edits text and save/publish persist it", async ({ page }) => {
    const marker = `Builder text ${Date.now()}`;
    const builderUrl =
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1";

    await page.goto(builderUrl);
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#tbStatus .label")).toHaveText(
      "All changes saved",
    );

    const frame = page.frameLocator("#gjs-editor iframe");
    await frame
      .locator('[data-bld-node="dashboard.profile-title"]')
      .click();

    const editableNode = page.locator(
      "#friendlyInspector textarea[data-fi-action='content']",
    );
    await expect(editableNode).toHaveCount(1);
    await expect(editableNode).toBeVisible();
    await editableNode.fill("Existing title");
    await editableNode.press("End");
    await editableNode.press("Backspace");
    await expect(editableNode).toHaveValue("Existing titl");
    await expect(
      page.getByText("Theme elements cannot be deleted."),
    ).toHaveCount(0);

    await editableNode.fill(marker);
    await expect(page.locator("#tbStatus .label")).toHaveText(
      "Unsaved changes",
    );

    const saveResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes("/builder/save?page=dashboard") &&
        response.request().method() === "POST",
    );
    await page.locator("#tbSave").click();
    const saveResponse = await saveResponsePromise;
    expect(saveResponse.status()).toBe(200);
    const savePayload = await saveResponse.json();
    expect(savePayload.success).toBe(true);
    expect(savePayload.checksum).toMatch(/^[a-f0-9]{64}$/);

    const secondSavePromise = page.waitForResponse(
      (response) =>
        response.url().includes("/builder/save?page=dashboard") &&
        response.request().method() === "POST",
    );
    await editableNode.fill(`${marker} saved twice`);
    await page.locator("#tbSave").click();
    const secondSaveResponse = await secondSavePromise;
    expect(secondSaveResponse.status()).toBe(200);
    expect((await secondSaveResponse.json()).success).toBe(true);

    await page.reload();
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await frame
      .locator('[data-bld-node="dashboard.profile-title"]')
      .click();
    await expect(editableNode).toHaveValue(`${marker} saved twice`);

    await editableNode.fill(`${marker} published`);
    await expect(page.locator("#tbStatus .label")).toHaveText(
      "Unsaved changes",
    );

    const publishRequest = page.waitForResponse(
      (response) =>
        response.url().includes("/builder/publish?page=dashboard") &&
        response.request().method() === "POST",
    );
    await page.locator("#tbPublish").click();
    await page.locator("#bldModalConfirm").click();
    const publishResponse = await publishRequest;
    expect(publishResponse.status()).toBe(200);
    const publishPayload = await publishResponse.json();
    expect(publishPayload.success).toBe(true);
    expect(publishPayload.checksum).toMatch(/^[a-f0-9]{64}$/);

    const status = await page.request.get(
      "/admin/appearance/themes/Perfect/builder/status?page=dashboard",
    );
    expect(status.status()).toBe(200);
    const statusPayload = await status.json();
    expect(statusPayload.published.checksum).toBe(
      publishPayload.checksum,
    );
  });
});
