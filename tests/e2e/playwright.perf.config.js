const { defineConfig } = require("@playwright/test");

module.exports = defineConfig({
  testDir: __dirname,
  timeout: 120_000,
  expect: {
    timeout: 10_000,
  },
  use: {
    baseURL: process.env.ROYALPANEL_BASE_URL || "http://127.0.0.1:8080",
    headless: true,
    screenshot: "off",
    video: "off",
  },
  projects: [
    {
      name: "performance",
      use: {
        browserName: "chromium",
        viewport: { width: 1280, height: 720 },
      },
    },
  ],
  retries: 0,
  workers: 1,
  reporter: [
    ["list"],
    ["json", { outputFile: "test-results/perf-playwright-results.json" }],
  ],
});
