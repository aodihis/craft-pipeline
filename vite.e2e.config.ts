import vue from "@vitejs/plugin-vue";
import { fileURLToPath } from "node:url";
import { vueOptions } from "./vue-options.ts";
import { defineConfig } from "vite";

export default defineConfig({
  root: "tests/e2e/harness",
  plugins: [vue(vueOptions())],
  server: { port: 4173, strictPort: true },
  resolve: {
    alias: {
      "@craftcms/cp": fileURLToPath(new URL("tests/js/stubs/cp.ts", import.meta.url)),
      "@inertiajs/vue3": fileURLToPath(new URL("tests/js/stubs/inertia.ts", import.meta.url)),
    },
  },
});
