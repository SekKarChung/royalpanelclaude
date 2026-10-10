import { defineConfig } from "@playwright/test";

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";

export default defineConfig({
  testDir: ".",
  testMatch: /builder-(editor|redesign)\.spec\.js/,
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
