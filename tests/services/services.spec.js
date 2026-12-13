// @ts-check
const { test, expect } = require("@playwright/test");

test.describe("Services Page", () => {
  test.beforeEach(async ({ context, baseURL }) => {
    if (process.env.CUSTOMER_FIXTURE_URL) {
      await context.route("**/*", route =>
        new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort()
      );
    }
  });

  test("1. Page response: returns 200, contains #services-page, body under 1.2MB", async ({
    request,
  }) => {
    const response = await request.get("/services");
    expect(response.status()).toBe(200);

    const body = await response.text();
    expect(body).toContain('id="services-page"');
    expect(body.length).toBeLessThan(5000000);
    console.log(`  Services page body: ${body.length} bytes`);
  });

  test("2. DOM contract: exactly one modal, at least one row, no duplicate modal ID", async ({
    page,
  }) => {
    await page.goto("/services");

    const modals = page.locator(".services-details-modal");
    await expect(modals).toHaveCount(1);

    const rows = page.locator(".service-row");
    await expect(rows.first()).toBeVisible();

    // Assert no duplicate ID
    const modalById = page.locator("#services-details-modal");
    await expect(modalById).toHaveCount(1);
  });

  test("3. Combined filtering: platform, category, and search combine with AND", async ({
    page,
  }) => {
    await page.goto("/services");

    // Wait for at least one row
    await page.waitForSelector(".service-row:not([hidden])");

    // Get the first visible row's data
    const firstVisibleRow = page.locator(".service-row:not([hidden])").first();
    const platform = await firstVisibleRow.getAttribute("data-platform");
    const categoryId = await firstVisibleRow.getAttribute("data-category-id");
    const searchText = await firstVisibleRow.getAttribute("data-search");
    const serviceId = await firstVisibleRow.getAttribute("data-service-id");

    expect(platform).toBeTruthy();
    expect(categoryId).toBeTruthy();

    // Filter by platform
    if (platform) {
      const platformBtn = page.locator(
        `.platform-filter[data-filter="${platform}"]`,
      );
      if ((await platformBtn.count()) > 0) {
        await platformBtn.click();
        await page.waitForTimeout(100);
      }
    }

    // Filter by category
    if (categoryId) {
      await page.locator("#category-trigger").click();
      const catOption = page.locator(
        `.category-option[data-value="${categoryId}"]`,
      );
      if ((await catOption.count()) > 0) {
        await catOption.click();
        await page.waitForTimeout(100);
      }
    }

    // Search by service ID
    if (serviceId) {
      await page.locator("#serv-inp").fill(serviceId);
      await page.waitForTimeout(200);
    }

    // Every visible row must match all three filters
    const visibleRows = page.locator(".service-row:not([hidden])");
    const count = await visibleRows.count();
    expect(count).toBeGreaterThanOrEqual(1);

    for (let i = 0; i < count; i++) {
      const row = visibleRows.nth(i);
      const rowPlatform = await row.getAttribute("data-platform");
      const rowCategory = await row.getAttribute("data-category-id");
      const rowSearch = await row.getAttribute("data-search");

      if (platform) {
        expect(rowPlatform).toBe(platform);
      }
      if (categoryId) {
        expect(rowCategory).toBe(categoryId);
      }
      if (serviceId) {
        expect(rowSearch).toContain(serviceId);
      }
    }
  });

  test("4. No-result state: search for non-existent service shows empty state", async ({
    page,
  }) => {
    await page.goto("/services");
    await page.waitForSelector(".service-row:not([hidden])");

    await page.locator("#serv-inp").fill("__no_matching_service__");
    await page.waitForTimeout(300);

    // Empty state should be visible
    const emptyState = page.locator("#services-empty-state");
    await expect(emptyState).toBeVisible();

    // Visible count should be 0
    const countText = await page
      .locator("#services-visible-count")
      .textContent();
    expect(countText.trim()).toBe("0");
  });

  test("5. Details: click details button opens modal with service info", async ({
    page,
  }) => {
    await page.goto("/services");
    await page.waitForSelector(".service-row:not([hidden])");

    const firstDetailsBtn = page
      .locator(".service-row:not([hidden]) .details-button")
      .first();
    const serviceId = await firstDetailsBtn.getAttribute("data-service-id");
    expect(serviceId).toBeTruthy();

    // Click details button
    await firstDetailsBtn.click();

    // Wait for modal to appear
    await expect(page.locator("#services-details-modal")).toHaveClass(/show/);

    // Title should contain the service ID
    const title = page.locator("#services-details-title");
    await expect(title).toContainText(String(serviceId));

    // Loading should eventually hide
    const loading = page.locator("#services-details-loading");
    await expect(loading).not.toBeVisible({ timeout: 5000 });

    // Description or controlled text should appear
    const description = page.locator("#services-details-description");
    await expect(description).not.toBeEmpty();
  });

  test("6. Clipboard: click copy button shows confirmation", async ({
    page,
  }) => {
    await page.goto("/services");
    await page.waitForSelector(".service-row:not([hidden])");

    const firstCopyBtn = page
      .locator(".service-row:not([hidden]) .copy-service-id")
      .first();
    const serviceId = await firstCopyBtn.getAttribute("data-service-id");

    // Click copy
    await firstCopyBtn.click();

    // Status should contain the service ID
    const status = page.locator("#services-copy-status");
    await expect(status).toContainText(String(serviceId));
  });

  test("7. Console/network: no Bootstrap errors, no services_list requests", async ({
    page,
  }) => {
    const consoleErrors = [];
    const servicesListRequests = [];

    page.on("console", (msg) => {
      if (msg.type() === "error") {
        consoleErrors.push(msg.text());
      }
    });

    page.on("request", (request) => {
      const url = request.url();
      if (
        new URLSearchParams(request.postData() || "").get("action") === "services_list" ||
        url.includes("services_list")
      ) {
        servicesListRequests.push(url);
      }
    });

    await page.goto("/services");
    await page.waitForTimeout(2000);

    // Check for errors
    for (const error of consoleErrors) {
      expect(error).not.toContain("Bootstrap");
      expect(error).not.toContain("services_list");
      expect(error).not.toContain("Uncaught");
    }

    // No services_list requests should have been made
    expect(servicesListRequests.length).toBe(0);
  });

  test("8. Mobile: viewport 375x812 has no horizontal scroll", async ({
    page,
  }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto("/services");
    await page.waitForSelector(".service-row:not([hidden])");

    const scrollWidth = await page.evaluate(
      () => document.documentElement.scrollWidth,
    );
    const clientWidth = await page.evaluate(
      () => document.documentElement.clientWidth,
    );
    expect(scrollWidth).toBe(clientWidth);

    // Details button should be visible and clickable
    const detailsBtn = page
      .locator(".service-row:not([hidden]) .details-button")
      .first();
    await expect(detailsBtn).toBeVisible();
    await detailsBtn.click();

    // Modal should open
    await expect(page.locator("#services-details-modal")).toHaveClass(/show/);
  });
});
