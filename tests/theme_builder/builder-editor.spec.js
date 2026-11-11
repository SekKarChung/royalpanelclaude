import { test, expect } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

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

test.describe.serial("Perfect theme builder editor", () => {
  test("beginner workspace controls stay usable", async ({ page }) => {
    await page.goto(
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
    );
    await expect(page.locator("#canvasLoader")).toBeHidden();
    const addRail = page.locator('#builderRail [data-rail-tab="add"]');
    if (!(await page.locator("#blockSearch").isVisible())) await addRail.click();
    const welcomeCard = page.locator(
      '#blocksContainer .gjs-block[data-id="hero-section"]',
    );
    await expect(welcomeCard).toBeVisible();
    await expect(
      welcomeCard.locator("svg.bld-section-preview"),
    ).toBeVisible();
    await expect(welcomeCard).toHaveAttribute("role", "button");
    await expect(page.locator("#bldQuickAdd")).toHaveCount(0);

    await page.locator("#tbPreviewMode").click();
    await expect(page.locator("body")).toHaveClass(/is-preview-mode/);
    await expect(page.locator("#tbPreviewMode span")).toHaveText(
      "Back to editor",
    );
    await page.locator("#tbPreviewMode").click();
    await expect(page.locator("body")).not.toHaveClass(/is-preview-mode/);

    // The command palette is a Pro-mode tool; enable it first.
    // The command palette trigger is hidden in the guided layout; use the classic route for this step.
    await page.goto("/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1&designer=classic");
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await page.locator("#tbModeToggle").click();
    await expect(page.locator("#tbModeLabel")).toHaveText("Pro tools");
    await page.locator("#tbCommandPalette").click();
    await expect(page.locator("#bldCommandModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldCommandInput").fill("preview");
    await expect(
      page.locator("#bldCommandResults [role='option']").first(),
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
    await expect(page.locator("#bldHelpDrawer")).toHaveClass(/is-open/);
    await page.locator("#bldHelpShortcuts").click();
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
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await expect(page.locator("#tbStatus .label")).toHaveText(
      "All changes saved",
    );

    const frame = page.frameLocator("iframe.gjs-frame");
    await frame
      .locator('[data-bld-node="dashboard.profile-title"]')
      .click();
    await expect(
      page.locator("#friendlyInspector textarea[data-fi-action='content']"),
    ).toBeVisible();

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
    await expect(
      page.locator("#friendlyInspector textarea[data-fi-action='content']"),
    ).toBeVisible();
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
    await expect(page.locator("#bldGoLiveModal")).toHaveAttribute(
      "aria-hidden",
      "false",
    );
    await page.locator("#bldGoLiveConfirm").click();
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

  test("locked theme elements stay locked after the Done shortcut", async ({
    page,
  }) => {
    await page.goto(
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
    );
    await expect(page.locator("#canvasLoader")).toBeHidden();

    const target = await page.evaluate(() => {
      const wrapper = window._builder.DomComponents.getWrapper();
      const candidate = wrapper
        .find('[data-bld-origin="base"]')
        .filter((component) => {
          const attrs = component.getAttributes ? component.getAttributes() : {};
          return !attrs["data-bld-node"];
        })[0];
      if (!candidate) return null;
      window._builder.select(candidate);
      return { cid: candidate.cid };
    });
    expect(
      target,
      "fixture page must contain an unregistered theme element",
    ).not.toBeNull();

    await expect(
      page.getByText("This part comes from your theme"),
    ).toBeVisible();
    await page
      .locator('#friendlyInspector [data-fi-action="deselect"]')
      .click();
    await expect(page.locator("#friendlyInspector .fi-empty")).toBeVisible();

    const afterShortcut = await page.evaluate((cid) => {
      const wrapper = window._builder.DomComponents.getWrapper();
      const element = wrapper.find("*").find((component) => component.cid === cid);
      if (!element) return { found: false };
      const attrs = element.getAttributes ? element.getAttributes() : {};
      window._builder.select(element);
      return { found: true, node: attrs["data-bld-node"] || null };
    }, target.cid);
    expect(afterShortcut.found).toBe(true);
    // Regression: the old auto-register path stamped a client-only
    // data-bld-node here, so edits for it were silently dropped on save.
    expect(afterShortcut.node).toBeNull();
    await expect(
      page.getByText("This part comes from your theme"),
    ).toBeVisible();
    await expect(
      page.locator("#friendlyInspector textarea[data-fi-action='content']"),
    ).toHaveCount(0);
  });

  test("hover label stays anchored to the hovered element", async ({ page }) => {
    await page.goto(
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
    );
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await page.locator('.tb-device[data-device="Desktop"]').click();
    const frame = page.frameLocator("iframe.gjs-frame");
    const fields = frame.locator('input[data-bld-node="dashboard.fields"]');
    const fieldCount = await fields.count();
    expect(fieldCount).toBeGreaterThan(0);
    const field = fields.nth(Math.min(2, fieldCount - 1));
    await field.scrollIntoViewIfNeeded();
    await field.hover();

    // GrapesJS marks the hovered field and shows its chip asynchronously; wait for that state.
    await expect.poll(() =>
      page.evaluate(() => {
        const frameEl = document.querySelector("iframe.gjs-frame");
        const doc = frameEl && frameEl.contentDocument;
        return Boolean(doc && doc.querySelector('input[data-bld-node="dashboard.fields"].gjs-hovered') && doc.getElementById("bld-hover-chip"));
      }),
    ).toBe(true);

    // The builder's own hover chip lives inside the canvas iframe, so it
    // scales with the field; it must sit just above the field's top-left.
    const hover = await page.evaluate(() => {
      const frameEl = document.querySelector("iframe.gjs-frame");
      const doc = frameEl && frameEl.contentDocument;
      if (!doc) return null;
      const input = doc.querySelector(
        'input[data-bld-node="dashboard.fields"].gjs-hovered',
      );
      const chip = doc.getElementById("bld-hover-chip");
      if (!input || !chip) return null;
      const inputRect = input.getBoundingClientRect();
      const chipRect = chip.getBoundingClientRect();
      return {
        chipText: chip.textContent.trim(),
        chipDisplay: chip.style.display,
        chipVisible: chipRect.width > 0 && chipRect.height > 0,
        gapAboveField: Math.round(inputRect.top - chipRect.top),
        leftDelta: Math.round(chipRect.left - inputRect.left),
      };
    });
    expect(hover).not.toBeNull();
    expect(hover.chipText).toBe("Form fields");
    expect(hover.chipDisplay).toBe("block");
    expect(hover.chipVisible).toBe(true);
    expect(hover.leftDelta).toBeGreaterThanOrEqual(-1);
    expect(hover.leftDelta).toBeLessThanOrEqual(2);
    expect(hover.gapAboveField).toBeGreaterThanOrEqual(14);
    expect(hover.gapAboveField).toBeLessThanOrEqual(22);

    // Regression: GrapesJS's parent-layer component badge is positioned with
    // unscaled coordinates when the canvas is CSS-scaled, so it drifted far
    // away from the hovered element (the "FORM FIELDS" badge below the form).
    // It must stay suppressed; the in-iframe chip above is the visible label.
    const parentBadgeDisplay = await page.evaluate(() => {
      const badge = document.querySelector(".gjs-badge");
      return badge ? getComputedStyle(badge).display : "absent";
    });
    expect(["none", "absent"]).toContain(parentBadgeDisplay);
  });

  test("link and picture addresses normalize to save-safe values", async ({
    page,
  }) => {
    await page.goto(
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
    );
    await expect(page.locator("#canvasLoader")).toBeHidden();
    await page.evaluate(() => {
      document.querySelectorAll("#blocksContainer .gjs-title").forEach((title) => {
        if (title.getAttribute("aria-expanded") === "false") title.click();
      });
    });

    await page.locator('#blocksContainer .gjs-block[data-id="smm-button"]').click();
    await expect
      .poll(() =>
        page.evaluate(() => {
          const wrapper = window._builder.DomComponents.getWrapper();
          const anchors = wrapper.find("a").filter((component) => {
            const attrs = component.getAttributes ? component.getAttributes() : {};
            return attrs["data-bld-origin"] === "custom";
          });
          if (!anchors.length) return false;
          window._builder.select(anchors[anchors.length - 1]);
          return true;
        }),
      )
      .toBe(true);

    await page
      .locator(
        '#friendlyInspector [data-fi-action="link-kind"][data-kind="website"]',
      )
      .click();
    const hrefInput = page.locator(
      '#friendlyInspector input[data-fi-action="href"]',
    );
    await expect(hrefInput).toBeVisible();
    await hrefInput.fill("www.example.com");
    // The builder prefixes the scheme before saving so the server URL
    // whitelist accepts it.
    await expect(hrefInput).toHaveValue("https://www.example.com", {
      timeout: 5000,
    });

    await page.locator('#blocksContainer .gjs-block[data-id="smm-image"]').click();
    await expect
      .poll(() =>
        page.evaluate(() => {
          const wrapper = window._builder.DomComponents.getWrapper();
          const images = wrapper.find("img").filter((component) => {
            const attrs = component.getAttributes ? component.getAttributes() : {};
            return attrs["data-bld-origin"] === "custom";
          });
          if (!images.length) return false;
          window._builder.select(images[images.length - 1]);
          return true;
        }),
      )
      .toBe(true);
    const imageInput = page.locator(
      '#friendlyInspector input[data-fi-action="image-src"]',
    );
    await expect(imageInput).toBeVisible();
    await imageInput.fill("holiday-photo.png");
    await expect(imageInput).toHaveValue("/uploads/builder/holiday-photo.png", {
      timeout: 5000,
    });

    let payload = null;
    await page.route("**/builder/save?page=**", async (route) => {
      payload = JSON.parse(route.request().postData() || "{}");
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({
          success: true,
          checksum: "x",
          page: "dashboard",
        }),
      });
    });
    await page.locator("#tbSave").click();
    await expect.poll(() => Boolean(payload)).toBe(true);
    const payloadJson = JSON.stringify(payload);
    expect(payloadJson).toContain("https://www.example.com");
    expect(payloadJson).toContain("/uploads/builder/holiday-photo.png");
  });

  test("theme text strips HTML characters instead of failing at save", async ({
    page,
  }) => {
    await page.goto(
      "/admin/appearance/themes/Perfect/builder?page=dashboard&debug=1",
    );
    await expect(page.locator("#canvasLoader")).toBeHidden();
    const frame = page.frameLocator("iframe.gjs-frame");
    await frame
      .locator('[data-bld-node="dashboard.profile-title"]')
      .click();
    const textarea = page.locator(
      "#friendlyInspector textarea[data-fi-action='content']",
    );
    await expect(textarea).toBeVisible();
    await textarea.fill("Price < $5 and 2 > 1");
    await expect
      .poll(() => textarea.inputValue(), { timeout: 5000 })
      .toBe("Price  $5 and 2  1");
    await expect(
      page.locator("#friendlyInspector [data-fi-field-msg]"),
    ).toContainText("cannot include");

    const saveResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes("/builder/save?page=dashboard") &&
        response.request().method() === "POST",
    );
    await page.locator("#tbSave").click();
    const saveResponse = await saveResponsePromise;
    expect(saveResponse.status()).toBe(200);
    const requestData = saveResponse.request().postDataJSON();
    const serialized = JSON.stringify(requestData["base-overrides"] || {});
    expect(serialized).not.toContain("<");
    expect(serialized).not.toContain(">");
  });
});
