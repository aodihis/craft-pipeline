import vue from "@vitejs/plugin-vue";
import laravel from "laravel-vite-plugin";
import { defineConfig } from "vite";

export default defineConfig({
  plugins: [laravel({ input: ["resources/js/pipeline.ts"] }), vue()],
  build: {
    rollupOptions: {
      external: ["vue", "@inertiajs/vue3", "@craftcms/cp", "@craftcms/garnish"],
    },
  },
});
