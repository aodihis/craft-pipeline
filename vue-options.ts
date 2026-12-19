import type { Options } from "@vitejs/plugin-vue";

/**
 * Returns Vue plugin options that treat `craft-*` web components as custom elements.
 */
export function vueOptions(): Options {
  return {
    template: { compilerOptions: { isCustomElement: (tag) => tag.startsWith("craft-") } },
  };
}
