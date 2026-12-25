import { defineConfig } from "@playwright/test";
import { loadCraftE2eConfig } from "./tests/e2e-craft/config.ts";

const config = loadCraftE2eConfig();

export default defineConfig({
  testDir: "tests/e2e-craft",
  testMatch: "**/*.spec.ts",
  timeout: 120_000,
  workers: 1,
  use: {
    baseURL: config.baseUrl,
    ignoreHTTPSErrors: true,
  },
  projects: [{ name: "chromium", use: { browserName: "chromium" } }],
});
