// Build an authenticated Playwright storage state for the builder E2E suite.
// Usage: node tests/theme_builder/make_storage_state.cjs <baseUrl> <outFile>
// Logs in as admin, visits the builder once (dismisses the welcome tour so
// later tests are not blocked by the modal), then persists cookies + flags.
const { chromium } = require("@playwright/test");

const base = process.argv[2] || "http://127.0.0.1:8005";
const out = process.argv[3] || ".e2e_builder_storage_state.json";
const user = process.env.ADMIN_USER;
const pass = process.env.ADMIN_PASS;

if (!user || !pass) throw new Error("ADMIN_USER and ADMIN_PASS must be explicitly configured.");

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ baseURL: base });
  const page = await ctx.newPage();
  const errors = [];
  page.on("pageerror", (e) => errors.push(String(e)));
  await page.goto(base + "/admin", { waitUntil: "domcontentloaded" });
  // Only fill if we are on the login form.
  if (await page.locator('input[name="username"]').count()) {
    await page.fill('input[name="username"]', user);
    await page.fill('input[name="password"]', pass);
    await Promise.all([
      page.waitForURL(/\/admin\/(clients|dashboard|$)/, { timeout: 20000 }),
      page.click('button[name="login"]'),
    ]);
  }
  // Visit the builder once and dismiss the welcome guide if present.
  await page.goto(base + "/admin/appearance/themes/Perfect/builder?page=dashboard", {
    waitUntil: "domcontentloaded",
  });
  await page.waitForSelector("iframe.gjs-frame", { timeout: 30000 });
  await page.waitForTimeout(1500);
  // "Start editing" records the seen flag; click it once and stop.
  const start = page.locator("#bldWelcomeStart");
  if (await start.count()) {
    try { await start.click({ timeout: 2000 }); } catch (e) {}
  }
  await page.waitForTimeout(500);
  // The guided workspace does not open the welcome guide, so mark it seen here
  // so later pages in this session do not open it over the controls under test.
  await page.evaluate(() => { try { window.localStorage.setItem("royalpanel.builder.welcome.v1", "1"); } catch (error) {} });
  await ctx.storageState({ path: out });
  const state = await ctx.storageState();
  const csrfResponse = await ctx.request.get(base + "/admin/appearance/themes/Perfect/builder/csrf");
  if (!csrfResponse.ok()) throw new Error("Unable to prepare authenticated release fixture");
  const csrf = (await csrfResponse.json()).token;
  require("node:fs").writeFileSync(out + ".auth.json", JSON.stringify({
    cookie: state.cookies.map(cookie => cookie.name + "=" + cookie.value).join("; "), csrf,
  }), { mode: 0o600 });
  await browser.close();
  if (errors.length) {
    console.error("PAGE_ERRORS_DURING_LOGIN:", errors.join(" | "));
    process.exit(2);
  }
  console.log("STORAGE_STATE_WRITTEN " + out);
})().catch((e) => {
  console.error("LOGIN_HELPER_FAILED:", e && e.message ? e.message : e);
  process.exit(1);
});
