const { test, expect } = require("@playwright/test");
const { randomBytes } = require("node:crypto");

test("a new customer can register, sign in, check payment limits and place a local order", async ({ page, baseURL }) => {
  await page.route("**/*", route =>
    new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort()
  );
  const failures = [];
  page.on("response", r => {
    if (r.status() >= 500) failures.push(new URL(r.url()).pathname);
  });
  for (const path of ["/health", "/admin", "/services", "/signup"]) {
    expect((await page.goto(path)).status(), path).toBe(200);
  }
  const password = "Test!" + randomBytes(12).toString("hex");
  const username = "fixturecustomer";
  const form = page.locator("form.signup-form");
  for (const [name, value] of Object.entries({
    first_name: "Fixture", last_name: "Customer", username,
    email: "customer@example.com",
    password, password_again: password,
  })) {
    await form.locator('[name="' + name + '"]').fill(value);
  }
  await form.locator('input[name="terms"]').check({ force: true });
  const registered = page.waitForResponse(r => r.url() === baseURL + "/signup" && r.request().method() === "POST");
  await form.locator('button[type="submit"]').click();
  expect((await registered).status()).toBe(200);
  await page.goto("/");
  await page.fill('input[name="username"]', username);
  await page.fill('input[name="password"]', password);
  await page.locator('form:has(input[name="username"]) button[type="submit"]').first().click();
  for (const path of ["/orders", "/tickets", "/addfunds"]) {
    expect((await page.goto(path)).status()).toBe(200);
    await expect(page).toHaveURL(baseURL + path);
  }
  await expect(page.locator("#payment_method option")).toHaveCount(1);
  await expect(page.locator("#payment_method")).toHaveValue("43");
  const csrf_token = await page.locator('#addfunds-form [name="csrf_token"]').inputValue();
  const rejected = await page.request.post("/addfunds", {
    form: { csrf_token, payment_type: "43", payment_amount: "1" }, maxRedirects: 0,
  });
  expect(rejected.status()).toBe(200);
  expect(await rejected.text()).toMatch(/minimum payment amount is 5\.00/i);
  await page.goto("/neworder");
  await expect(page.locator("#neworder_category")).toHaveValue("1");
  await expect(page.locator("#neworder_services")).toHaveValue("1");
  await page.fill('#orderForm [name="link"]', "https://example.invalid/customer-test");
  await page.fill('#orderForm [name="quantity"]', "100");
  await expect(page.locator("#chargeField")).toHaveValue(/0\.20/);
  const terms = page.locator("#terms_check");
  if (await terms.isVisible()) await terms.check();
  await page.locator('#orderForm button[type="submit"]').click();
  await expect(page).toHaveURL(/\/order\/\d+$/);
  expect(failures).toEqual([]);
});
