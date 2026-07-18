// @ts-check
const { defineConfig } = require("@playwright/test");

/**
 * Playwright configuration for Services page tests.
 * Mirrors tests/neworder/playwright.config.js.
 */
module.exports = defineConfig({
  testDir: __dirname,
  use: {
    baseURL: process.env.ROYALPANEL_BASE_URL || "http://127.0.0.1:8080",
    storageState: process.env.SERVICES_STORAGE_STATE || undefined,
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  testIgnore: "*.php",
});
