import vue from "@vitejs/plugin-vue";
import { fileURLToPath } from "node:url";
import { defineConfig } from "vite";

export default defineConfig({
  root: "tests/e2e/harness",
  plugins: [vue()],
  server: { port: 4173, strictPort: true },
  resolve: {
    alias: {
      "@craftcms/cp": fileURLToPath(new URL("tests/js/stubs/cp.ts", import.meta.url)),
    },
  },
});
