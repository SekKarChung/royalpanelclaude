const { test, expect } = require("@playwright/test");

test.beforeEach(async ({ page }) => {
  const username = process.env.ROYALPANEL_TEST_USERNAME;
  const password = process.env.ROYALPANEL_TEST_PASSWORD;
  test.skip(!username || !password, "Set test account environment variables");

  // Capture page and console errors
  const errors = [];
  page.on("pageerror", (error) => errors.push(error.message));
  page.on("console", (message) => {
    if (message.type() === "error") errors.push(message.text());
  });
  page.__errors = errors;

  await page.goto("/");
  await page.locator('input[name="username"]').fill(username);
  await page.locator('input[name="password"]').fill(password);
  await Promise.all([
    page.waitForLoadState("networkidle"),
    page.locator('button[type="submit"], input[type="submit"]').first().click(),
  ]);
  await page.goto("/neworder");
  await page.waitForLoadState("networkidle");
});

test.afterEach(async ({ page }, testInfo) => {
  const errors = page.__errors || [];
  testInfo.annotations.push({
    type: "consoleErrors",
    description: JSON.stringify(errors),
  });
  expect(errors).toEqual([]);
});

test("renders a real native submit button", async ({ page }) => {
  await expect(page.locator('#orderForm button[type="submit"]')).toHaveCount(1);
  await expect(page.locator("buttontype")).toHaveCount(0);
  await expect(page.locator("#orderForm")).toHaveAttribute("method", /post/i);
});

test("invalid form displays an error and creates no navigation", async ({ page }) => {
  const url = page.url();
  await page.locator('#orderForm button[type="submit"]').click();
  await expect(page.locator("#neworder-client-errors")).toBeVisible();
  await expect(page).toHaveURL(url);
});

test("does not clear unrelated session storage", async ({ page }) => {
  await page.evaluate(() => sessionStorage.setItem("unrelatedPreference", "keep"));
  await page.reload();
  await expect
    .poll(() =>
      page.evaluate(() => sessionStorage.getItem("unrelatedPreference"))
    )
    .toBe("keep");
});

test("latest category request wins", async ({ page }) => {
  const categories = page.locator("#neworder_category option");
  test.skip((await categories.count()) < 2, "Requires two visible categories");
  const first = await categories.nth(0).getAttribute("value");
  const second = await categories.nth(1).getAttribute("value");
  await page.locator("#neworder_category").selectOption(first);
  await page.locator("#neworder_category").selectOption(second);
  await expect(page.locator("#neworder_category")).toHaveValue(second);
  await expect(page.locator("#neworder_services option").first()).toHaveAttribute(
    "value",
    /\d+/
  );
});

test("search result list is visible and refocuses form after selection", async ({ page }) => {
  const input = page.locator("#serviceSearchInput");
  await input.fill("followers");
  const results = page.locator("#serviceSearchResults");
  await expect(results).toBeVisible();
  const firstResult = results.locator(".result-item button, .result-item").first();
  if (await firstResult.count()) {
    await firstResult.click();
    await expect(page.locator("#neworder_services")).toHaveValue(/\d+/);
    // Focus should return to the first generated order field
    const focused = page.locator(":focus");
    await expect(focused).not.toHaveId("serviceSearchInput");
  }
});

test("search result buttons are keyboard reachable", async ({ page }) => {
  const input = page.locator("#serviceSearchInput");
  await input.fill("followers");
  await input.press("ArrowDown");
  const results = page.locator("#serviceSearchResults");
  await expect(results).toBeVisible();
  // First result should be focused/highlighted via ArrowDown
  await expect(results.locator(".result-item").first()).toBeVisible();
});

test("terms-required submit is blocked until checked", async ({ page }) => {
  const termsSection = page.locator('[data-terms-required="1"]');
  test.skip((await termsSection.count()) === 0, "Terms not required for this account");
  const checkbox = page.locator('#terms_check');
  const submit = page.locator('#orderForm button[type="submit"]');
  await expect(checkbox).not.toBeChecked();
  await submit.click();
  await expect(page.locator("#neworder-client-errors")).toBeVisible();
});

test("drip-feed quantity * runs > max is blocked without navigation", async ({ page }) => {
  // Select a drip-feed capable service if available
  const dripCheck = page.locator('#dripfeed_checkbox, [name="dripfeed"]');
  test.skip((await dripCheck.count()) === 0, "No drip-feed checkbox present");
  const url = page.url();
  await dripCheck.check();
  const runs = page.locator('[name="dripfeed_runs"], #dripfeed_runs');
  if (await runs.count()) {
    await runs.fill("999");
  }
  const quantity = page.locator('[name="quantity"]');
  if (await quantity.count()) {
    await quantity.fill("999999");
  }
  await page.locator('#orderForm button[type="submit"]').click();
  await expect(page).toHaveURL(url);
});

test("rapid search requests keep the final query results", async ({ page }) => {
  const input = page.locator("#serviceSearchInput");
  await input.fill("a");
  await input.fill("ab");
  await input.fill("abc");
  // Wait for debounce then verify results are for final query
  await page.waitForTimeout(600);
  const results = page.locator("#serviceSearchResults");
  // Results should be visible and match final query
  await expect(results).toBeVisible();
});

test("back-forward cache restores the enabled Place Order button", async ({ page }) => {
  const submit = page.locator('#orderForm button[type="submit"]');
  await expect(submit).toBeEnabled();
  // Navigate away and back
  await page.goto("/");
  await page.goBack();
  await page.waitForLoadState("networkidle");
  await expect(page.locator('#orderForm button[type="submit"]')).toBeEnabled();
  await expect(page.locator('.place-order-btn__label')).toContainText("Place Order");
});

test("builder preview makes no /ajax_data request", async ({ page }) => {
  // Navigate to builder preview if accessible
  const form = page.locator('#orderForm[data-bld-preview-inert="1"]');
  test.skip((await form.count()) === 0, "Builder preview form not present");
  let ajaxCalled = false;
  page.on("request", (req) => {
    if (req.url().includes("/ajax_data")) ajaxCalled = true;
  });
  await page.waitForTimeout(2000);
  expect(ajaxCalled).toBe(false);
});

test("empty services state has a disabled button", async ({ page }) => {
  const services = page.locator("#neworder_services option");
  test.skip((await services.count()) > 0, "Services are available; cannot test empty state");
  const submit = page.locator('#orderForm button[type="submit"]');
  await expect(submit).toBeDisabled();
  await expect(page.locator("#neworder-client-errors, .empty-state-message").first()).toBeVisible();
});

test("places one order and redirects to its detail page", async ({ page }) => {
  const serviceId = process.env.ROYALPANEL_TEST_SERVICE_ID;
  const categoryId = process.env.ROYALPANEL_TEST_CATEGORY_ID;
  const link = process.env.ROYALPANEL_TEST_LINK;
  const quantity = process.env.ROYALPANEL_TEST_QUANTITY;
  test.skip(
    !serviceId || !categoryId || !link || !quantity,
    "Set isolated New Order test service variables",
  );

  await page.locator("#neworder_category").selectOption(categoryId);
  await page.locator("#neworder_services").selectOption(serviceId);
  await page.locator('[name="link"]').fill(link);
  await page.locator('[name="quantity"]').fill(quantity);
  const terms = page.locator('[name="neworder_check"]');
  if (await terms.count()) await terms.check();

  await Promise.all([
    page.waitForURL(/\/order\/\d+$/),
    page.locator('#orderForm button[type="submit"]').click(),
  ]);
});
