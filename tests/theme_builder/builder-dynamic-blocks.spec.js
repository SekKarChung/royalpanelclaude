import { test, expect } from "@playwright/test";

// Comprehensive audit Step 25: dynamic block hydration behavioral checks.
// Read-only profile: save POSTs are intercepted and fulfilled locally, and
// block-data responses are mocked. The captured layout is posted to the
// REAL validator endpoint so a failing save payload would surface here.

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BASE = "/admin/appearance/themes/Perfect";
const DASHBOARD_URL = BASE + "/builder?page=dashboard&debug=1";
const SERVICES_URL = BASE + "/builder?page=services&debug=1";
const VALIDATE_URL = BASE + "/builder/validate?page=dashboard";

function blockCard(page, blockId) {
  return page.locator(
    '#blocksContainer .gjs-block[data-id="' + blockId + '"]',
  );
}

async function openBuilder(page, url) {
  await page.goto(url);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  const checklist = page.locator("#bldChecklist");
  const minimized = await checklist.evaluate((el) =>
    el.classList.contains("is-minimized"),
  );
  if (!minimized) {
    await page.locator("#bldChecklistToggle").click();
  }
}

function mockRecentOrders(page, { delayMs = 0, items = 2 } = {}) {
  return page.route("**/builder/block-data**", async (route) => {
    if (delayMs > 0) {
      await new Promise((resolve) => setTimeout(resolve, delayMs));
    }
    const orders = [];
    for (let index = 0; index < items; index++) {
      orders.push({
        order_id: 9000 + index,
        service_name: "Fixture Service " + index,
        link: "https://example.test/post/" + index,
        quantity: 100 + index,
        status: "active",
        created_at: "2026-01-0" + (index + 1) + " 10:00:00",
      });
    }
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        type: "recent-orders-table",
        data: { items: orders },
      }),
    });
  });
}

function mockServicesPreview(page, { delayMs = 0 } = {}) {
  return page.route("**/builder/block-data**", async (route) => {
    if (delayMs > 0) {
      await new Promise((resolve) => setTimeout(resolve, delayMs));
    }
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        type: "services-preview",
        data: {
          items: [
            {
              service_name: "Fixture Instagram Followers",
              category_name: "Fixture Category",
              service_price: 0.85,
              service_min: 100,
              service_max: 1000,
            },
          ],
        },
      }),
    });
  });
}

function captureSave(page) {
  const captured = { payload: null, count: 0 };
  page.route("**/builder/save?page=**", async (route) => {
    captured.count++;
    captured.payload = JSON.parse(route.request().postData() || "{}");
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        checksum: "fixture-checksum-" + captured.count,
        page: "dashboard",
      }),
    });
  });
  return captured;
}

async function undoStackLength(page) {
  return page.evaluate(() => {
    const um = window._builder.UndoManager;
    const stack = um && um.getStack ? um.getStack() : null;
    if (!stack) return -1;
    if (Array.isArray(stack)) return stack.length;
    // This GrapesJS build exposes the stack as an array-like object.
    return typeof stack.length === "number" ? stack.length : -1;
  });
}

function collectInstanceIds(payload) {
  const ids = [];
  const seen = new Map();
  function walk(nodes, path) {
    if (!Array.isArray(nodes)) return;
    nodes.forEach((node, index) => {
      if (!node || typeof node !== "object") return;
      const nodePath = path + index;
      if (node.type !== "bld-section") {
        const instance = node.attributes && node.attributes["data-bld-instance"];
        if (typeof instance === "string") {
          ids.push({ id: instance, path: nodePath });
        }
      }
      if (Array.isArray(node.components)) {
        walk(node.components, nodePath + "/");
      }
    });
  }
  const sections = payload && payload.sections ? payload.sections : {};
  Object.keys(sections).forEach((sectionKey) => {
    walk(sections[sectionKey].before, sectionKey + "/before/");
    walk(sections[sectionKey].after, sectionKey + "/after/");
  });
  const duplicates = [];
  ids.forEach((entry) => {
    if (seen.has(entry.id)) {
      duplicates.push(entry.id);
    } else {
      seen.set(entry.id, entry.path);
    }
  });
  return { ids, duplicates };
}

test.describe.serial("Builder dynamic blocks (audit Step 25)", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("recent orders hydration saves a validator-clean payload", async ({
    page,
  }) => {
    await openBuilder(page, DASHBOARD_URL);
    await mockRecentOrders(page, { delayMs: 900 });
    const saved = captureSave(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    await expect(
      frame.locator('[data-bld-type="section"][data-bld-key="account-dashboard"]'),
    ).toHaveCount(1);

    const undoBeforeInsertion = await undoStackLength(page);
    await blockCard(page, "recent-orders-table").click();

    // The insertion itself is one user edit.
    await expect(
      frame.locator('[data-bld-block-id="recent-orders-table"]'),
    ).toHaveCount(1);

    // Capture the undo length after the insertion settles but BEFORE the
    // mocked hydration rows arrive (the response is delayed 900ms).
    await page.waitForTimeout(250);
    const undoAfterInsertion = await undoStackLength(page);

    // Hydration arrives; new rows appear.
    await expect(
      frame.locator('[data-bld-block-id="recent-orders-table"]').getByText("#9000"),
    ).toBeVisible({ timeout: 8000 });

    // Hydration must not add undo entries (preview-only mutation).
    const undoAfterHydration = await undoStackLength(page);
    expect(undoAfterHydration).toBe(undoAfterInsertion);

    // Save is intercepted; the payload is validated against the REAL
    // validator endpoint.
    await page.locator("#tbSave").click();
    await expect.poll(() => saved.count).toBeGreaterThan(0);
    expect(saved.payload).toBeTruthy();

    const csrf = await page.evaluate(() => {
      const boot = JSON.parse(
        document.getElementById("themeBuilderBootstrap").textContent,
      );
      return boot.csrf;
    });
    const validation = await page.request.post(VALIDATE_URL, {
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": csrf,
      },
      data: saved.payload,
    });
    expect(validation.status()).toBe(200);
    const validationBody = await validation.json();
    expect(validationBody.success).toBe(true);
    expect(validationBody.errors || []).toHaveLength(0);

    // Live data-list rows are preview-only: the storefront renders them from
    // the database and the server ignores saved children, so the save payload
    // must keep only the block root.
    const findBlockRoots = (payload, blockId) => {
      const found = [];
      const sections = payload && payload.sections ? payload.sections : {};
      const walkNodes = (nodes) => {
        (nodes || []).forEach((node) => {
          if (!node || typeof node !== "object") return;
          const attrs = node.attributes || {};
          if (attrs["data-bld-block-id"] === blockId) found.push(node);
          walkNodes(node.components);
        });
      };
      Object.keys(sections).forEach((key) => {
        walkNodes(sections[key].before);
        walkNodes(sections[key].after);
      });
      return found;
    };
    const recentRoots = findBlockRoots(saved.payload, "recent-orders-table");
    expect(recentRoots).toHaveLength(1);
    recentRoots.forEach((root) => {
      expect(root.components || []).toHaveLength(0);
      expect(JSON.stringify(root)).not.toContain("#9000");
    });

    // Every custom descendant carries a unique valid instance ID.
    const { ids, duplicates } = collectInstanceIds(saved.payload);
    expect(ids.length).toBeGreaterThan(0);
    expect(duplicates).toHaveLength(0);
    ids.forEach((entry) => {
      expect(entry.id).toMatch(/^bld-[a-z0-9-]{8,64}$/);
    });

    // Two copies stay unique and validator-clean.
    await blockCard(page, "recent-orders-table").click();
    await expect(
      frame.locator('[data-bld-block-id="recent-orders-table"]'),
    ).toHaveCount(2, { timeout: 8000 });
    await page.locator("#tbSave").click();
    await expect.poll(() => saved.count).toBeGreaterThan(1);

    const secondValidation = await page.request.post(VALIDATE_URL, {
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": csrf,
      },
      data: saved.payload,
    });
    expect(secondValidation.status()).toBe(200);
    const secondBody = await secondValidation.json();
    expect(secondBody.success).toBe(true);
    expect(secondBody.errors || []).toHaveLength(0);
    const secondIds = collectInstanceIds(saved.payload);
    expect(secondIds.duplicates).toHaveLength(0);
    expect(secondIds.ids.length).toBeGreaterThanOrEqual(ids.length);
  });

  test("late hydration response after a page switch makes no mutation", async ({
    page,
  }) => {
    await openBuilder(page, DASHBOARD_URL);
    await mockRecentOrders(page, { delayMs: 1600 });

    await blockCard(page, "recent-orders-table").click();
    // The inserted block marks the page dirty; switching now asks to
    // discard the unsaved change (the test only cares about the stale
    // hydration response).
    await page.selectOption("#tbPageSelect", "services");
    const discard = page.locator("#bldModalConfirm");
    if (await discard.isVisible().catch(() => false)) {
      await discard.click();
    }
    await expect(page.locator("#tbPageSelect")).toHaveValue("services");
    await page.waitForTimeout(2500);

    const lateMutation = await page.evaluate(() => {
      const wrapper = window._builder.DomComponents.getWrapper();
      return {
        recentRows: wrapper.find('[data-bld-block-id="recent-orders-table"]')
          .length,
        previewError: wrapper.find("[data-bld-preview-error]").length,
        page: window._builder.getSelected()
          ? "has-selection"
          : "no-selection",
      };
    });
    expect(lateMutation.recentRows).toBe(0);
    expect(lateMutation.previewError).toBe(0);
  });

  test("services preview hydration creates stamped descendants", async ({
    page,
  }) => {
    await openBuilder(page, SERVICES_URL);
    await mockServicesPreview(page, { delayMs: 600 });
    const saved = captureSave(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    await blockCard(page, "services-preview").click();
    await expect(
      frame.locator('[data-bld-block-id="services-preview"]'),
    ).toHaveCount(1);
    await expect(
      frame
        .locator('[data-bld-block-id="services-preview"]')
        .getByText("Fixture Instagram Followers"),
    ).toBeVisible({ timeout: 8000 });

    await page.locator("#tbSave").click();
    await expect.poll(() => saved.count).toBeGreaterThan(0);

    const csrf = await page.evaluate(() => {
      const boot = JSON.parse(
        document.getElementById("themeBuilderBootstrap").textContent,
      );
      return boot.csrf;
    });
    const validation = await page.request.post(
      BASE + "/builder/validate?page=services",
      {
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrf,
        },
        data: saved.payload,
      },
    );
    expect(validation.status()).toBe(200);
    const body = await validation.json();
    expect(body.success).toBe(true);
    expect(body.errors || []).toHaveLength(0);

    // Hydrated descendants (rows) carry valid unique instance IDs.
    const { ids, duplicates } = collectInstanceIds(saved.payload);
    expect(ids.length).toBeGreaterThan(0);
    expect(duplicates).toHaveLength(0);
    ids.forEach((entry) => {
      expect(entry.id).toMatch(/^bld-[a-z0-9-]{8,64}$/);
    });
  });
});
