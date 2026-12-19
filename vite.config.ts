import vue from "@vitejs/plugin-vue";
import laravel from "laravel-vite-plugin";
import { vueOptions } from "./vue-options.ts";
import { defineConfig } from "vite";

export default defineConfig({
  plugins: [laravel({ input: ["resources/js/pipeline.ts"] }), vue(vueOptions())],
  build: {
    rollupOptions: {
      external: ["vue", "@inertiajs/vue3", "@craftcms/cp", "@craftcms/garnish"],
    },
  },
});
