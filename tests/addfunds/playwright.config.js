const { defineConfig } = require("@playwright/test");
const baseURL = process.env.CUSTOMER_FIXTURE_URL;
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(baseURL || "")) {
  throw new Error("Use the disposable fixture via npm run test:addfunds:e2e");
}
module.exports = defineConfig({
  testDir: __dirname,
  testMatch: "customer.spec.js",
  workers: 1,
  timeout: 60000,
  use: { baseURL, actionTimeout: 7000, screenshot: "only-on-failure" },
});
