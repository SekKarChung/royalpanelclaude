import { defineConfig } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";

export default defineConfig({
  testDir: ".",
  // Matches every builder spec including dotted names such as
  // builder-endpoints.integration.spec.js (plan Step 36 verification:
  // --list must include all newly added behavior specs).
  testMatch: /builder-[a-z.-]+\.spec\.js/,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false,
  workers: 1,
  use: {
    baseURL:
      process.env.THEME_BUILDER_BASE_URL || "http://127.0.0.1:8080",
    storageState: storageState || undefined,
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
