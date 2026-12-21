import vue from "@vitejs/plugin-vue";
import { fileURLToPath } from "node:url";
import { vueOptions } from "./vue-options.ts";
import { defineConfig } from "vitest/config";

export default defineConfig({
  plugins: [vue(vueOptions())],
  resolve: {
    alias: {
      "@craftcms/cp": fileURLToPath(new URL("tests/js/stubs/cp.ts", import.meta.url)),
      "@inertiajs/vue3": fileURLToPath(new URL("tests/js/stubs/inertia.ts", import.meta.url)),
    },
  },
  test: {
    environment: "jsdom",
    include: ["tests/js/**/*.test.ts"],
    coverage: {
      provider: "v8",
      include: ["resources/js/**/*.{ts,vue}"],
      exclude: ["resources/js/**/*.d.ts"],
      reporter: ["text", "lcov"],
      thresholds: { lines: 90, functions: 90, branches: 90, statements: 90 },
    },
  },
});
